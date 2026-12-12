<?php

namespace App\Services\Staf;

use PDO;
use Exception;
use Throwable;
use App\Repositories\Akses\AksesRepository;
use App\Repositories\Staf\StafRepository;
use App\Services\Akses\HalamanService;
use App\Services\Akses\PaketService;

/**
 * Aturan akun staf (halaman Operasional > Staf dan Multi Cabang > Staf Semua Cabang).
 *
 * SIAPA BOLEH MENGELOLA SIAPA (23-11-2026) - hanya peran yang LEBIH RENDAH dari pelakunya, jadi tidak ada yang bisa menambah
 * / mengubah rekan sederajat maupun atasannya, dan tidak ada yang bisa menaikkan hak aksesnya sendiri:
 *
 *    owner          -> penjaga_pusat, owner_cabang, karyawan   (di semua toko perusahaannya)
 *    penjaga_pusat  -> owner_cabang, karyawan                  (di semua toko perusahaannya; BUKAN penjaga pusat lain)
 *    owner_cabang   -> karyawan                                (hanya di tokonya sendiri; BUKAN owner cabang lain / penjaga pusat)
 *    karyawan       -> tidak ada
 *
 *  - peran staf: 'penjaga_pusat' (tanpa toko; melayani seluruh perusahaan), 'owner_cabang', 'karyawan';
 *  - PENJAGA PUSAT hanya untuk perusahaan berpaket Enterprise / Custom (PaketService::bolehPenjagaPusat). Paket BISNIS (dan Free,
 *    Starter, Premium) TIDAK dapat menambah maupun memiliki penjaga pusat: tambah ditolak, dan penjaga pusat lama (mis. setelah
 *    turun paket) tidak boleh tetap aktif; ia hanya bisa dinonaktifkan atau diganti perannya;
 *  - owner_cabang / karyawan WAJIB ditugaskan ke satu toko milik perusahaan pelaku (users.toko_id); penjaga_pusat tidak;
 *  - staf ikut perusahaan pelaku (users.perusahaan_id);
 *  - login memakai email (kolom users.email, unik); email tidak bisa diubah setelah dibuat;
 *  - akun bisa dinonaktifkan (status_akun) tanpa dihapus: riwayat transaksi tetap utuh;
 *  - owner boleh mengatur ulang kata sandi staf, tetapi tidak bisa melihatnya (hanya hash di database);
 *  - AKSES HALAMAN (13-11-2026): per staf, owner memilih "bawaan peran" atau "atur sendiri" (daftar halaman seperti paket
 *    custom). Halaman Multi Cabang dan Staf tidak pernah bisa diberikan. Disimpan di user_akses_halaman (users_id = staf).
 *
 * Semua metode melempar Exception berisi pesan siap tampil bila gagal.
 */
class StafService
{
    public const PERAN = ['penjaga_pusat', 'owner_cabang', 'karyawan'];

    /** Peran pelaku => peran yang boleh ia kelola (tambah, ubah, nonaktifkan, atur ulang sandi). */
    public const BISA_DIKELOLA = [
        'owner' => ['penjaga_pusat', 'owner_cabang', 'karyawan'],
        'penjaga_pusat' => ['owner_cabang', 'karyawan'],
        'owner_cabang' => ['karyawan']
    ];

    public const LABEL_PERAN = ['penjaga_pusat' => 'Penjaga Pusat', 'owner_cabang' => 'Owner Cabang', 'karyawan' => 'Karyawan'];

    public const STATUS = ['aktif', 'nonaktif'];
    private const SANDI_MIN = 8;

    private PDO $pdo;
    private StafRepository $staf;
    private AksesRepository $akses;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->staf = new StafRepository($pdo);
        $this->akses = new AksesRepository($pdo);
    }

    /**
     * Peran yang boleh dikelola $peranAktor (kosong bila tidak boleh mengelola siapa pun).
     *
     * @param string|null $paket paket perusahaan pelaku. Bila diisi dan paket itu tidak boleh punya penjaga pusat (mis. Bisnis),
     *                           'penjaga_pusat' dibuang dari daftar (untuk pilihan "peran baru" di formulir). Null = tanpa
     *                           penyaringan paket (dipakai untuk mengenali staf yang SUDAH ada, mis. daftar & ubah).
     * @return string[]
     */
    public static function peranBisaDikelola(string $peranAktor, ?string $paket = null): array
    {
        $peran = self::BISA_DIKELOLA[$peranAktor] ?? [];

        if ($paket !== null && !PaketService::bolehPenjagaPusat($paket)) {
            $peran = array_values(array_diff($peran, ['penjaga_pusat']));
        }

        return $peran;
    }

    /**
     * Gerbang peran penjaga pusat menurut PAKET perusahaan pelaku.
     *
     * @param string $status status akun yang akan disimpan; penjaga pusat yang akan dinonaktifkan tetap diizinkan
     *                       supaya perusahaan yang turun paket bisa merapikan akun lamanya
     * @throws Exception paket (mis. Bisnis) tidak boleh menambah / memiliki penjaga pusat aktif
     */
    private function periksaPaketPenjagaPusat(array $aktor, string $role, string $status = 'aktif'): void
    {
        if ($role !== 'penjaga_pusat' || $status === 'nonaktif') {
            return;
        }

        $paket = $aktor['paket'] ?? null;

        if (!PaketService::bolehPenjagaPusat($paket)) {
            throw new Exception(PaketService::pesanPenjagaPusatDitolak($paket));
        }
    }

    /**
     * Staf yang boleh dikelola $aktor.
     *
     * @param array $aktor profil pelaku (UserRepository::profilAkses): id, role, toko_id, perusahaan_id
     * @param int|null $tokoId null = staf SEMUA toko perusahaan (halaman Multi Cabang); angka = hanya staf di toko itu
     *                         (pemanggil sudah memastikan toko itu milik perusahaan pelaku). Owner cabang SELALU dibatasi ke
     *                         tokonya sendiri, berapa pun $tokoId yang dikirim.
     */
    public function daftar(array $aktor, ?int $tokoId = null): array
    {
        $perusahaanId = (int)($aktor['perusahaan_id'] ?? 0);

        if ($perusahaanId <= 0) {
            return [];
        }

        if ($aktor['role'] === 'owner_cabang') {
            $tokoId = (int)($aktor['toko_id'] ?? 0) ?: -1;
        }

        $daftar = $this->staf->daftarUntukPerusahaan($perusahaanId, self::peranBisaDikelola((string)$aktor['role']), $tokoId);
        $kustom = [];

        try {
            $kustom = $this->akses->berkasBanyakUser(array_map(static fn (array $s): int => (int)$s['id'], $daftar));
        } catch (Throwable $e) {
            // Tabel akses belum ada (migrasi 11-11-2026): semua staf tampil sebagai "bawaan peran".
            error_log('StafService::daftar akses: ' . $e->getMessage());
        }

        foreach ($daftar as &$baris) {
            $baris['akses_berkas'] = $kustom[(int)$baris['id']] ?? [];
        }
        unset($baris);

        return $daftar;
    }

    /**
     * @param array $aktor profil pelaku (owner / penjaga_pusat / owner_cabang)
     * @param array $in nama, email, no_telepon, password, role, toko_id, (akses_mode, akses_halaman)
     * @param string[] $berkasBoleh halaman yang boleh diberikan pelaku (HalamanService::berkasBisaDiberikan)
     */
    public function tambah(array $aktor, array $in, array $berkasBoleh = []): void
    {
        $nama = trim((string)($in['nama'] ?? ''));
        $email = strtolower(trim((string)($in['email'] ?? '')));
        $telepon = trim((string)($in['no_telepon'] ?? ''));
        $sandi = (string)($in['password'] ?? '');
        $role = trim((string)($in['role'] ?? ''));
        $tokoId = (int)($in['toko_id'] ?? 0);

        $this->periksaNama($nama);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            throw new Exception('Email tidak valid.');
        }

        $this->periksaTelepon($telepon);
        $this->periksaSandi($sandi, true);
        $perusahaanId = $this->perusahaanAktor($aktor);
        $tokoId = $this->periksaPeranToko($aktor, $role, $tokoId, $perusahaanId);
        $this->periksaPaketPenjagaPusat($aktor, $role);
        $akses = $this->bacaAkses($in, $berkasBoleh, $role);

        if ($this->staf->emailDipakai($email)) {
            throw new Exception('Email sudah terdaftar, gunakan email lain.');
        }

        $this->denganTransaksi(function () use ($nama, $email, $telepon, $sandi, $role, $tokoId, $akses, $perusahaanId): void {
            $id = $this->staf->tambah($nama, $email, $telepon, password_hash($sandi, PASSWORD_DEFAULT), $role, $tokoId, $perusahaanId);

            if ($akses) {
                $this->akses->gantiBerkasUser($id, $akses);
            }
        });
    }

    /**
     * @param array $aktor profil pelaku (owner / penjaga_pusat / owner_cabang)
     * @param array $in id, nama, no_telepon, password (opsional), role, toko_id, status, (akses_mode, akses_halaman)
     * @param string[] $berkasBoleh halaman yang boleh diberikan pelaku
     */
    public function ubah(array $aktor, array $in, array $berkasBoleh = []): void
    {
        $id = (int)($in['id'] ?? 0);
        $nama = trim((string)($in['nama'] ?? ''));
        $telepon = trim((string)($in['no_telepon'] ?? ''));
        $sandi = (string)($in['password'] ?? '');
        $role = trim((string)($in['role'] ?? ''));
        $tokoId = (int)($in['toko_id'] ?? 0);
        $status = trim((string)($in['status'] ?? ''));

        $perusahaanId = $this->perusahaanAktor($aktor);
        $lama = $id > 0 ? $this->staf->cariDalamPerusahaan($id, $perusahaanId) : null;

        // Yang boleh diubah: staf berperan LEBIH RENDAH dari pelaku (dan, untuk owner cabang, hanya di tokonya sendiri).
        if ($lama === null
            || !in_array($lama['role'], self::peranBisaDikelola((string)$aktor['role']), true)
            || ($aktor['role'] === 'owner_cabang' && (int)$lama['toko_id'] !== (int)$aktor['toko_id'])) {
            throw new Exception('Staf tidak ditemukan atau peran Anda tidak boleh mengubahnya.');
        }

        $this->periksaNama($nama);
        $this->periksaTelepon($telepon);
        $this->periksaSandi($sandi, false);
        $tokoId = $this->periksaPeranToko($aktor, $role, $tokoId, $perusahaanId);

        if (!in_array($status, self::STATUS, true)) {
            throw new Exception('Status akun tidak valid.');
        }

        $this->periksaPaketPenjagaPusat($aktor, $role, $status);
        $akses = $this->bacaAkses($in, $berkasBoleh, $role);

        $this->denganTransaksi(function () use ($id, $nama, $telepon, $role, $tokoId, $status, $sandi, $akses): void {
            $this->staf->perbarui(
                $id,
                $nama,
                $telepon,
                $role,
                $tokoId,
                $status,
                $sandi === '' ? null : password_hash($sandi, PASSWORD_DEFAULT)
            );

            // null = permintaan tidak membawa pilihan akses: biarkan seperti sekarang. [] = kembali ke bawaan peran.
            if ($akses !== null) {
                $this->akses->gantiBerkasUser($id, $akses);
            }
        });
    }

    /**
     * Baca pilihan akses halaman dari permintaan.
     *
     * @param string[] $berkasBoleh halaman yang boleh diberikan
     * @param string $role peran staf yang diberi akses (karyawan tidak pernah boleh mendapat halaman Staf)
     * @return string[]|null null = permintaan tidak membawa pilihan (jangan diubah); [] = bawaan peran;
     *                       daftar = akses kustom (sudah divalidasi, urut seperti $berkasBoleh)
     * @throws Exception mode tidak sah, daftar kosong, atau ada halaman yang tidak boleh diberikan
     */
    private function bacaAkses(array $in, array $berkasBoleh, string $role = 'owner_cabang'): ?array
    {
        if (!array_key_exists('akses_mode', $in)) {
            return null;
        }

        // Halaman Multi Cabang hanya untuk penjaga pusat (26-11-2026); Staf tidak untuk karyawan.
        if ($role !== 'penjaga_pusat') {
            $berkasBoleh = array_values(array_diff($berkasBoleh, HalamanService::HALAMAN_MULTI));
        }

        if ($role === 'karyawan') {
            $berkasBoleh = array_values(array_diff($berkasBoleh, HalamanService::TIDAK_UNTUK_KARYAWAN));
        }

        $mode = trim((string)$in['akses_mode']);

        if ($mode === 'bawaan') {
            return [];
        }

        if ($mode !== 'kustom') {
            throw new Exception('Mode akses halaman tidak valid.');
        }

        $mentah = json_decode((string)($in['akses_halaman'] ?? '[]'), true);

        if (!is_array($mentah)) {
            throw new Exception('Daftar halaman akses tidak valid.');
        }

        $pilih = [];

        foreach ($mentah as $berkas) {
            $berkas = (string)$berkas;

            if (!in_array($berkas, $berkasBoleh, true)) {
                throw new Exception('Halaman ' . $berkas . ' tidak bisa diberikan ke staf ini (Multi Cabang khusus owner, Staf tidak untuk karyawan, atau paket / peran Anda tidak memuatnya).');
            }

            $pilih[$berkas] = true;
        }

        if (!$pilih) {
            throw new Exception('Akses atur sendiri: pilih minimal satu halaman.');
        }

        return array_values(array_filter($berkasBoleh, static fn (string $b): bool => isset($pilih[$b])));
    }

    /** Jalankan $kerja dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
    private function denganTransaksi(callable $kerja): void
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $kerja();

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    private function periksaNama(string $nama): void
    {
        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new Exception('Nama lengkap wajib diisi (maksimal 255 huruf).');
        }
    }

    private function periksaTelepon(string $telepon): void
    {
        if ($telepon !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $telepon)) {
            throw new Exception('Nomor telepon tidak valid.');
        }
    }

    private function periksaSandi(string $sandi, bool $wajib): void
    {
        if ($sandi === '' && !$wajib) {
            return;
        }

        if (strlen($sandi) < self::SANDI_MIN) {
            throw new Exception('Kata sandi minimal ' . self::SANDI_MIN . ' karakter.');
        }
    }

    /** Id perusahaan pelaku; pelaku tanpa perusahaan tidak boleh mengelola staf. */
    private function perusahaanAktor(array $aktor): int
    {
        $id = (int)($aktor['perusahaan_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Akun Anda belum punya perusahaan.');
        }

        if (!isset(self::BISA_DIKELOLA[$aktor['role'] ?? ''])) {
            throw new Exception('Peran Anda tidak boleh mengelola staf.');
        }

        return $id;
    }

    /**
     * Periksa peran + toko penugasan terhadap pelaku, lalu kembalikan toko_id yang akan disimpan (null untuk penjaga pusat).
     *
     * @throws Exception peran di luar wewenang pelaku, atau toko bukan milik perusahaan / (untuk owner cabang) bukan tokonya
     */
    private function periksaPeranToko(array $aktor, string $role, int $tokoId, int $perusahaanId): ?int
    {
        if (!in_array($role, self::PERAN, true)) {
            throw new Exception('Peran harus Penjaga Pusat, Owner Cabang, atau Karyawan.');
        }

        $boleh = self::peranBisaDikelola((string)$aktor['role']);

        if (!in_array($role, $boleh, true)) {
            $daftar = implode(' dan ', array_map(static fn (string $r): string => self::LABEL_PERAN[$r], $boleh));

            throw new Exception(
                (self::LABEL_PERAN[$aktor['role']] ?? 'Peran Anda') . ' hanya dapat mengelola ' . $daftar
                . ' (tidak rekan sederajat maupun atasannya).'
            );
        }

        // Penjaga pusat melayani seluruh perusahaan: tanpa toko penugasan.
        if ($role === 'penjaga_pusat') {
            return null;
        }

        if ($aktor['role'] === 'owner_cabang') {
            // Owner cabang hanya menugaskan karyawan ke tokonya sendiri (isian toko dari formulir diabaikan).
            $tokoId = (int)($aktor['toko_id'] ?? 0);
        }

        if ($tokoId <= 0 || !$this->staf->tokoDalamPerusahaan($tokoId, $perusahaanId)) {
            throw new Exception('Pilih toko / cabang penugasan yang valid.');
        }

        return $tokoId;
    }
}
