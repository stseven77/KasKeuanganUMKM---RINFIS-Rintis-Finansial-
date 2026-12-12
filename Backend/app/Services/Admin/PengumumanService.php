<?php

namespace App\Services\Admin;

use PDO;
use Exception;
use App\Http\Sesi;
use App\Repositories\Admin\AdminRepository;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Email\PengirimEmail;
use App\Services\Email\TemplateEmail;

require_once __DIR__ . '/../../../config/baca_env.php';

/**
 * Pengumuman email dari admin ke pengguna, digolongkan menurut PERAN (24-11-2026).
 *
 * Alur (halaman pages/halaman-admin/pengumuman_admin.php + assets/js/halaman-admin/pengumuman.js):
 *   1. kirimUji()   email contoh ke alamat admin sendiri (tanpa PIN) untuk melihat tampilannya.
 *   2. mulai()      admin memilih peran + subjek + isi + PIN. Server memvalidasi, memeriksa PIN, membuat DAFTAR
 *                   PENERIMA (akun aktif beralamat email yang perannya dipilih) dan menyimpannya di sesi SERVER.
 *   3. kirimBatch() dipanggil berulang oleh browser; tiap panggilan mengirim sekelompok kecil penerima dari
 *                   daftar di sesi. Browser tidak pernah mengirim alamat / id penerima, jadi tidak bisa
 *                   menambah penerima di luar yang dihitung langkah 2. Setiap penerima diperiksa ULANG
 *                   (masih aktif, perannya masih dipilih) tepat sebelum dikirimi.
 *   4. batal()      menghentikan sebelum selesai.
 *
 * Kenapa bertahap: hosting membatasi waktu satu permintaan, dan satu email lewat SMTP Gmail makan sekitar
 * 1-2 detik. Satu permintaan paling lama ANGGARAN_DETIK (+ satu email); sisanya dilanjutkan permintaan berikut.
 *
 * Batas penting:
 *   - Setiap penerima mendapat emailnya sendiri (alamat penerima lain tidak terlihat), dengan sapaan namanya.
 *   - Kuota Gmail gratis sekitar 500 penerima / 24 jam, DIPAKAI BERSAMA kode OTP dan pemberitahuan perubahan
 *     paket. Tidak ada pencatatan "sudah berapa terkirim hari ini" (belum ada tabelnya), jadi batas per pengumuman
 *     dipasang rendah: 400 (ubah lewat EMAIL_MAKS_PENERIMA di config/.env).
 *   - Isi pesan adalah TEKS BIASA. Dijadikan HTML dengan escape penuh (TemplateEmail), jadi tag HTML yang
 *     diketik admin tampil apa adanya, tidak dijalankan.
 *   - Bila 3 pengiriman pertama gagal semuanya (sebelum ada satu pun yang berhasil), pengiriman dihentikan:
 *     hampir pasti penyebabnya pengaturan Gmail, bukan alamat penerima.
 */
class PengumumanService
{
    /** Urutan peran di halaman (juga daftar peran yang sah). */
    public const URUTAN_PERAN = ['owner', 'owner_cabang', 'penjaga_pusat', 'karyawan', 'super_admin'];

    /** Label peran untuk halaman (peran yang tidak ada di PemberitahuanAkunService::LABEL_PERAN dilengkapi di sini). */
    private const LABEL_TAMBAHAN = ['penjaga_pusat' => 'Penjaga Pusat'];

    public const MAKS_SUBJEK = 150;
    public const MAKS_ISI = 5000;
    public const BAWAAN_MAKS_PENERIMA = 400;

    private const UKURAN_BATCH = 10;
    private const ANGGARAN_DETIK = 15;
    private const GAGAL_AWAL_MAKS = 3;
    private const MASA_BERLAKU_DETIK = 7200;
    private const MAKS_GAGAL_DICATAT = 50;

    private AdminService $admin;
    private AdminRepository $repo;
    private UserRepository $user;
    private PengirimEmail $pengirim;

    public function __construct(PDO $pdo, AdminService $admin, ?PengirimEmail $pengirim = null)
    {
        $this->admin = $admin;
        $this->repo = new AdminRepository($pdo);
        $this->user = new UserRepository($pdo);
        $this->pengirim = $pengirim ?? new PengirimEmail();
    }

    /** Batas penerima per pengumuman (EMAIL_MAKS_PENERIMA di config/.env, 1 sampai 5000; selain itu bawaan). */
    public function maksPenerima(): int
    {
        $n = (int)env('EMAIL_MAKS_PENERIMA', (string)self::BAWAAN_MAKS_PENERIMA);

        return ($n >= 1 && $n <= 5000) ? $n : self::BAWAAN_MAKS_PENERIMA;
    }

    /** Label peran untuk tampilan. */
    public static function labelPeran(string $kode): string
    {
        return self::LABEL_TAMBAHAN[$kode] ?? PemberitahuanAkunService::labelPeran($kode);
    }

    /**
     * Jumlah penerima per peran (akun AKTIF beralamat email), opsional hanya satu perusahaan.
     *
     * @return array<string, array{label:string, jumlah:int}>
     */
    public function jumlahPerPeran(?int $perusahaanId = null): array
    {
        $jumlah = $this->repo->jumlahPenerimaPerPeran($perusahaanId);
        $per = [];

        foreach (self::URUTAN_PERAN as $kode) {
            $per[$kode] = ['label' => self::labelPeran($kode), 'jumlah' => (int)($jumlah[$kode] ?? 0)];
        }

        return $per;
    }

    /**
     * Aksi 'hitung_penerima': jumlah penerima per peran untuk perusahaan terpilih (kosong/0 = semua perusahaan).
     *
     * @return array{jumlah: array<string,int>, perusahaan_id:int}
     * @throws Exception bila perusahaan tidak ada
     */
    public function hitung(int $adminId, int $perusahaanId): array
    {
        $this->profilAdmin($adminId);
        $pid = $this->validasiPerusahaan($perusahaanId);

        return [
            'jumlah' => array_map(static fn (array $p): int => (int)$p['jumlah'], $this->jumlahPerPeran($pid)),
            'perusahaan_id' => (int)$pid
        ];
    }

    /**
     * Data untuk halaman: jumlah penerima per peran (semua perusahaan), daftar perusahaan, token kirim, batas,
     * dan alasan email belum siap.
     *
     * @return array{per_peran: array<string, array{label:string, jumlah:int}>, perusahaan: array, token:string, maks_penerima:int, belum_siap:?string}
     */
    public function ringkasan(): array
    {
        return [
            'per_peran' => $this->jumlahPerPeran(null),
            'perusahaan' => $this->repo->daftarPerusahaan(),
            'token' => Sesi::tokenPengumuman(),
            'maks_penerima' => $this->maksPenerima(),
            'belum_siap' => PengirimEmail::pesanBelumSiap()
        ];
    }

    /** 0 / null = semua perusahaan (null). @throws Exception bila id tidak ada */
    private function validasiPerusahaan(?int $id): ?int
    {
        if ($id === null || $id <= 0) {
            return null;
        }

        if ($this->repo->namaPerusahaan($id) === null) {
            throw new Exception('Perusahaan yang dipilih tidak ditemukan.');
        }

        return $id;
    }

    /**
     * Pengiriman yang masih tertinggal di sesi admin ini (mis. halaman dimuat ulang di tengah jalan), atau null.
     *
     * @return array{tanda:string, total:int, diproses:int, terkirim:int, gagal:int, dilewati:int, subjek:string, peran:string[]}|null
     */
    public function berjalan(int $adminId): ?array
    {
        $k = Sesi::pengumuman();

        if (!$k || (int)($k['admin_id'] ?? 0) !== $adminId || $this->kedaluwarsa($k)) {
            return null;
        }

        return [
            'tanda' => (string)$k['tanda'],
            'total' => count((array)$k['ids']),
            'diproses' => (int)$k['posisi'],
            'terkirim' => (int)$k['terkirim'],
            'gagal' => (int)$k['jumlah_gagal'],
            'dilewati' => (int)$k['dilewati'],
            'subjek' => (string)$k['subjek'],
            'peran' => array_map(static fn (string $p): string => self::labelPeran($p), (array)$k['peran']),
            'perusahaan' => isset($k['perusahaan_id']) && $k['perusahaan_id'] ? (string)$this->repo->namaPerusahaan((int)$k['perusahaan_id']) : ''
        ];
    }

    /**
     * Kirim email UJI ke alamat admin sendiri (subjek diberi awalan [UJI]). Tanpa PIN: hanya ke diri sendiri.
     *
     * @param array $in subjek, isi
     * @return string pesan sukses
     * @throws Exception
     */
    public function kirimUji(int $adminId, array $in): string
    {
        $admin = $this->profilAdmin($adminId);
        [$subjek, $isi] = $this->validasiPesan($in);
        $this->pastikanSiap();

        $pesan = $this->susunPesan('[UJI] ' . $subjek, $isi, (string)$admin['nama']);

        try {
            $this->pengirim->kirim((string)$admin['email'], (string)$admin['nama'], $pesan['subjek'], $pesan['html'], $pesan['teks']);
        } finally {
            $this->pengirim->tutup();
        }

        return 'Email uji dikirim ke ' . $admin['email'] . '. Periksa kotak masuk (dan folder Spam).';
    }

    /**
     * Mulai pengiriman: validasi, PIN, hitung penerima, simpan keadaan di sesi. Belum ada email yang dikirim.
     *
     * @param array $in subjek, isi, peran (array kode peran), perusahaan_id (opsional), token (token kirim dari halaman), pin
     * @return array{tanda:string, total:int, dilewati:int, token_baru:string}
     * @throws Exception
     */
    public function mulai(int $adminId, array $in): array
    {
        $this->profilAdmin($adminId);
        [$subjek, $isi] = $this->validasiPesan($in);
        $peran = $this->validasiPeran($in['peran'] ?? []);
        $perusahaanId = $this->validasiPerusahaan((int)($in['perusahaan_id'] ?? 0));
        $this->pastikanSiap();
        $this->admin->verifikasiPin($adminId, trim((string)($in['pin'] ?? '')));

        $ids = [];
        $dilewati = 0;

        foreach ($this->repo->penerimaByPeran($peran, $perusahaanId) as $p) {
            if (filter_var((string)$p['email'], FILTER_VALIDATE_EMAIL) === false) {
                $dilewati++;
                continue;
            }

            $ids[] = (int)$p['id'];
        }

        if (!$ids) {
            throw new Exception('Tidak ada penerima yang bisa dikirimi pada peran yang dipilih.');
        }

        $maks = $this->maksPenerima();

        if (count($ids) > $maks) {
            throw new Exception('Jumlah penerima (' . count($ids) . ') melebihi batas ' . $maks
                . ' per pengumuman, demi kuota harian Gmail. Pilih lebih sedikit peran lalu kirim bertahap.');
        }

        // Token satu permintaan: dipakai SEKALI. Klik ganda / permintaan diulang membawa token yang sudah terpakai -> ditolak.
        // Dipakai paling akhir (setelah semua validasi dan PIN) agar kesalahan isian tidak menghanguskan token.
        if (!Sesi::pakaiTokenPengumuman(trim((string)($in['token'] ?? '')))) {
            throw new Exception('Permintaan kirim ini sudah diproses atau kedaluwarsa. Muat ulang halaman sebelum mengirim lagi.');
        }

        $tanda = bin2hex(random_bytes(8));

        // Pengumuman baru menggantikan yang tertinggal (bila ada).
        Sesi::simpanPengumuman([
            'tanda' => $tanda,
            'admin_id' => $adminId,
            'subjek' => $subjek,
            'isi' => $isi,
            'peran' => $peran,
            'perusahaan_id' => $perusahaanId,
            'ids' => $ids,
            'posisi' => 0,
            'terkirim' => 0,
            'jumlah_gagal' => 0,
            'gagal' => [],
            'dilewati' => $dilewati,
            'mulai' => time()
        ]);

        return ['tanda' => $tanda, 'total' => count($ids), 'dilewati' => $dilewati, 'token_baru' => Sesi::tokenPengumuman()];
    }

    /**
     * Kirim kelompok berikutnya dari daftar di sesi. Dipanggil berulang sampai 'selesai' bernilai true.
     *
     * @return array{selesai:bool, dihentikan:bool, total:int, diproses:int, terkirim:int, gagal:int,
     *               dilewati:int, daftar_gagal:string[], pesan:string}
     * @throws Exception bila tidak ada pengiriman yang berjalan / bukan milik admin ini
     */
    public function kirimBatch(int $adminId, string $tanda): array
    {
        $this->profilAdmin($adminId);

        $k = Sesi::pengumuman();

        if (!$k || (int)($k['admin_id'] ?? 0) !== $adminId || !hash_equals((string)($k['tanda'] ?? ''), $tanda) || $this->kedaluwarsa($k)) {
            throw new Exception('Tidak ada pengiriman yang berjalan (mungkin sudah selesai atau kedaluwarsa). Mulai lagi dari awal.');
        }

        $ids = array_map('intval', (array)$k['ids']);
        $total = count($ids);
        $posisi = (int)$k['posisi'];
        $kelompok = array_slice($ids, $posisi, self::UKURAN_BATCH);
        $peran = array_map('strval', (array)$k['peran']);

        $ada = [];

        $perusahaanId = !empty($k['perusahaan_id']) ? (int)$k['perusahaan_id'] : null;

        foreach ($this->repo->penerimaByIds($kelompok, $peran, $perusahaanId) as $p) {
            $ada[(int)$p['id']] = $p;
        }

        $mulai = microtime(true);
        $sudah = 0;
        $dihentikan = false;

        foreach ($kelompok as $id) {
            // Anggaran waktu habis: sisanya dikerjakan permintaan berikutnya (minimal satu email per permintaan).
            if ($sudah > 0 && (microtime(true) - $mulai) >= self::ANGGARAN_DETIK) {
                break;
            }

            $sudah++;
            $posisi++;

            $p = $ada[$id] ?? null;

            if ($p === null) {
                // Dinonaktifkan / dihapus / berganti peran sejak daftar dibuat.
                $k['dilewati'] = (int)$k['dilewati'] + 1;
                continue;
            }

            try {
                $pesan = $this->susunPesan((string)$k['subjek'], (string)$k['isi'], (string)$p['nama']);
                $this->pengirim->kirim((string)$p['email'], (string)$p['nama'], $pesan['subjek'], $pesan['html'], $pesan['teks']);
                $k['terkirim'] = (int)$k['terkirim'] + 1;
            } catch (\Throwable $e) {
                $k['jumlah_gagal'] = (int)$k['jumlah_gagal'] + 1;

                if (count((array)$k['gagal']) < self::MAKS_GAGAL_DICATAT) {
                    $k['gagal'][] = (string)$p['email'];
                }

                // Belum ada satu pun yang berhasil dan sudah 3 gagal: penyebabnya hampir pasti Gmail, bukan penerima.
                if ((int)$k['terkirim'] === 0 && (int)$k['jumlah_gagal'] >= self::GAGAL_AWAL_MAKS) {
                    $dihentikan = true;
                    break;
                }
            }
        }

        $this->pengirim->tutup();

        $k['posisi'] = $posisi;

        $hasil = [
            'selesai' => false,
            'dihentikan' => $dihentikan,
            'total' => $total,
            'diproses' => $posisi,
            'terkirim' => (int)$k['terkirim'],
            'gagal' => (int)$k['jumlah_gagal'],
            'dilewati' => (int)$k['dilewati'],
            'daftar_gagal' => [],
            'pesan' => ''
        ];

        if ($dihentikan) {
            $hasil['selesai'] = true;
            $hasil['daftar_gagal'] = array_map('strval', (array)$k['gagal']);
            $hasil['pesan'] = 'Pengiriman dihentikan: ' . self::GAGAL_AWAL_MAKS . ' email pertama gagal semua. Periksa pengaturan Gmail (GMAIL_key di config/.env) lalu coba lagi.';
            Sesi::hapusPengumuman();

            return $hasil;
        }

        if ($posisi >= $total) {
            $hasil['selesai'] = true;
            $hasil['daftar_gagal'] = array_map('strval', (array)$k['gagal']);
            $hasil['pesan'] = 'Pengiriman selesai: ' . (int)$k['terkirim'] . ' berhasil, ' . (int)$k['jumlah_gagal'] . ' gagal, ' . (int)$k['dilewati'] . ' dilewati.';
            Sesi::hapusPengumuman();

            return $hasil;
        }

        Sesi::simpanPengumuman($k);

        return $hasil;
    }

    /** Hentikan pengiriman yang sedang berjalan (email yang sudah terkirim tidak bisa ditarik kembali). */
    public function batal(int $adminId): void
    {
        $this->profilAdmin($adminId);
        Sesi::hapusPengumuman();
    }

    /** @param array $k keadaan di sesi */
    private function kedaluwarsa(array $k): bool
    {
        return (time() - (int)($k['mulai'] ?? 0)) > self::MASA_BERLAKU_DETIK;
    }

    /** @throws Exception bila $adminId bukan super_admin aktif */
    private function profilAdmin(int $adminId): array
    {
        $profil = $adminId > 0 ? $this->user->profilAkses($adminId) : null;

        if (!$profil || $profil['status_akun'] === 'nonaktif') {
            throw new Exception('Sesi berakhir. Silakan login ulang.');
        }

        if ($profil['role'] !== 'super_admin') {
            throw new Exception('Hanya admin yang dapat melakukan ini.');
        }

        return $profil;
    }

    /** @throws Exception bila email belum dikonfigurasi */
    private function pastikanSiap(): void
    {
        $pesan = PengirimEmail::pesanBelumSiap();

        if ($pesan !== null) {
            throw new Exception($pesan);
        }
    }

    /**
     * @return array{0:string, 1:string} [subjek, isi] yang sudah dirapikan
     * @throws Exception
     */
    private function validasiPesan(array $in): array
    {
        $subjek = trim((string)($in['subjek'] ?? ''));
        $isi = trim((string)($in['isi'] ?? ''));

        if ($subjek === '') {
            throw new Exception('Subjek wajib diisi.');
        }

        if (preg_match('/[\r\n]/', $subjek)) {
            throw new Exception('Subjek harus satu baris.');
        }

        if (mb_strlen($subjek, 'UTF-8') > self::MAKS_SUBJEK) {
            throw new Exception('Subjek paling panjang ' . self::MAKS_SUBJEK . ' karakter.');
        }

        if ($isi === '') {
            throw new Exception('Isi pesan wajib diisi.');
        }

        if (mb_strlen($isi, 'UTF-8') > self::MAKS_ISI) {
            throw new Exception('Isi pesan paling panjang ' . self::MAKS_ISI . ' karakter.');
        }

        return [$subjek, $isi];
    }

    /**
     * @param mixed $nilai kiriman klien (diharapkan array kode peran)
     * @return string[] kode peran sah, tanpa duplikat
     * @throws Exception bila tidak ada satu pun yang sah
     */
    private function validasiPeran($nilai): array
    {
        $sah = [];
        $daftar = is_array($nilai) ? $nilai : [];

        foreach ($daftar as $p) {
            if (is_string($p) && in_array($p, self::URUTAN_PERAN, true) && !in_array($p, $sah, true)) {
                $sah[] = $p;
            }
        }

        if (!$sah) {
            throw new Exception('Pilih minimal satu peran penerima.');
        }

        return $sah;
    }

    /**
     * Susun satu email untuk satu penerima: sapaan nama + isi admin.
     *
     * @return array{subjek:string, html:string, teks:string}
     */
    private function susunPesan(string $subjek, string $isi, string $nama): array
    {
        $nama = trim($nama);
        $sapaan = 'Halo, ' . ($nama !== '' ? $nama : 'pengguna RINFIS') . '.';
        $kaki = 'Email ini dikirim oleh administrator RINFIS kepada pengguna terdaftar.';

        return [
            'subjek' => $subjek,
            'html' => TemplateEmail::bungkus(
                $subjek,
                '<p style="margin:0 0 14px;line-height:1.6">' . TemplateEmail::h($sapaan) . '</p>' . TemplateEmail::teksKeHtml($isi),
                $kaki
            ),
            'teks' => $sapaan . "\n\n" . $isi . "\n\n-- \nRINFIS. " . $kaki
        ];
    }
}
