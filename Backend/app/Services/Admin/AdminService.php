<?php

namespace App\Services\Admin;

use PDO;
use Exception;
use Throwable;
use App\Http\Sesi;
use App\Repositories\Admin\AdminRepository;
use App\Repositories\Akses\AksesRepository;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Akses\PaketService;
use App\Services\Akses\PenurunanPaketService;

/**
 * Aturan area admin: PIN admin, ubah paket + periode owner (termasuk paket custom + halamannya), dan tombol
 * uji "jadi owner enterprise" / "kembali jadi admin".
 *
 * Setiap perubahan wajib PIN admin (users.pin_transaksi, disimpan ter-hash). PIN yang salah dihitung
 * per sesi: 5 salah beruntun mengunci 5 menit (Sesi::catatPinGagal).
 *
 * Semua metode melempar Exception berisi pesan siap tampil bila gagal.
 */
class AdminService
{
    public const BATAS_TOKO_CUSTOM_MAKS = 100;

    private PDO $pdo;
    private UserRepository $user;
    private AdminRepository $admin;
    private string $root;

    public function __construct(PDO $pdo, string $rootProyek)
    {
        $this->pdo = $pdo;
        $this->root = $rootProyek;
        $this->user = new UserRepository($pdo);
        $this->admin = new AdminRepository($pdo);
    }

    /** PIN pertama admin (hanya bila belum ada). 4-8 digit angka. */
    public function aturPin(int $adminId, string $pin, string $pin2): void
    {
        $profil = $this->profilAdmin($adminId, 'super_admin');

        if ($profil['punya_pin']) {
            throw new Exception('PIN sudah diatur.');
        }

        $this->pastikanFormatPin($pin);

        if ($pin !== $pin2) {
            throw new Exception('Konfirmasi PIN tidak sama.');
        }

        $this->user->simpanPin($adminId, password_hash($pin, PASSWORD_DEFAULT));
    }

    /**
     * Cocokkan PIN admin. Dipanggil sebelum setiap perubahan.
     *
     * @throws Exception bila terkunci, belum ada PIN, atau PIN salah
     */
    public function verifikasiPin(int $userId, string $pin): void
    {
        $kunci = Sesi::pinTerkunci();

        if ($kunci > 0) {
            throw new Exception('Terlalu banyak PIN salah. Coba lagi dalam ' . (int)ceil($kunci / 60) . ' menit.');
        }

        $hash = $this->user->hashPin($userId);

        if ($hash === null) {
            throw new Exception('PIN belum diatur. Muat ulang halaman untuk mengaturnya.');
        }

        if ($pin === '' || !password_verify($pin, $hash)) {
            $sisa = Sesi::catatPinGagal();

            throw new Exception($sisa > 0
                ? 'PIN salah. Sisa percobaan: ' . $sisa . '.'
                : 'PIN salah 5 kali. Dikunci 5 menit.');
        }

        Sesi::resetPinGagal();
    }

    /**
     * Ubah paket (dan periode langganan) seorang owner.
     *
     * 30-11-2026: `periode` (bulanan | enam_bulan | tahunan; opsional, kosong = periode tidak diubah) ikut disimpan ke
     * perusahaan.periode_paket (paket milik perusahaan, bukan pengguna). Sesudah tersimpan, tagihan langganan perusahaan itu di
     * Tagihan Admin disamakan dengan data baru (TagihanAdminService::sinkronkanPerusahaan). Kegagalan sinkronisasi TIDAK
     * membatalkan perubahan paket; ia hanya dicatat di error log dan akan diulang saat halaman Tagihan Admin dibuka.
     *
     * @param array $in user_id, paket, periode, batas_toko (custom), halaman (array id akses_halaman; custom), pin
     * @return string pesan sukses
     * @throws Exception
     */
    public function ubahPaket(int $adminId, array $in): string
    {
        $this->profilAdmin($adminId, 'super_admin');
        $this->verifikasiPin($adminId, trim((string)($in['pin'] ?? '')));

        $targetId = (int)($in['user_id'] ?? 0);
        $paket = strtolower(trim((string)($in['paket'] ?? '')));

        $target = $targetId > 0 ? $this->user->profilAkses($targetId) : null;

        if (!$target) {
            throw new Exception('Pengguna tidak ditemukan.');
        }

        if ($target['role'] !== 'owner') {
            throw new Exception('Paket hanya bisa diubah untuk owner. Staf mengikuti paket owner tokonya.');
        }

        if ($target['id'] === $adminId) {
            throw new Exception('Paket akun admin sendiri tidak diubah di sini.');
        }

        if (!PaketService::sah($paket)) {
            throw new Exception('Paket tidak valid.');
        }

        $periode = null;

        if (array_key_exists('periode', $in) && trim((string)$in['periode']) !== '') {
            $periode = strtolower(trim((string)$in['periode']));

            if (!PaketService::periodeSah($periode)) {
                throw new Exception('Periode paket tidak valid.');
            }
        }

        $batasToko = null;
        $halaman = [];

        if ($paket === 'custom') {
            $batasToko = (int)($in['batas_toko'] ?? 0);

            if ($batasToko < 1 || $batasToko > self::BATAS_TOKO_CUSTOM_MAKS) {
                throw new Exception('Batas toko custom harus 1 sampai ' . self::BATAS_TOKO_CUSTOM_MAKS . '.');
            }

            $halaman = $in['halaman'] ?? [];
            $halaman = is_array($halaman) ? array_map('intval', $halaman) : [];

            if (!$halaman) {
                throw new Exception('Paket custom harus memilih minimal satu halaman.');
            }
        }

        try {
            $this->pdo->beginTransaction();

            $this->admin->setPaket($targetId, $paket, $batasToko, $periode);

            if ($paket === 'custom') {
                (new AksesRepository($this->pdo))->gantiHalamanUser($targetId, $halaman);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        $pesan = 'Paket ' . $target['nama'] . ' diubah menjadi ' . PaketService::label($paket);

        if ($periode !== null && PaketService::ditagih($paket)) {
            $pesan .= ' (' . PaketService::labelPeriode($periode) . ')';
        }

        $pesan .= '.';

        // Penurunan paket yang MENGUNCI, tidak menghapus (05-12-2026): toko di luar batas dikunci hanya-baca, staf yang tidak
        // lagi didukung dinonaktifkan; naik paket membuka / mengaktifkannya kembali. Gagal di sini tidak membatalkan paket baru.
        try {
            $r = (new PenurunanPaketService($this->pdo))->selaraskan((int)$target['perusahaan_id']);
            $ringkas = [];

            if ($r['toko_terkunci'] > 0) {
                $ringkas[] = $r['toko_terkunci'] . ' toko dikunci (hanya-baca)';
            }

            if ($r['staf_dinonaktifkan'] > 0) {
                $ringkas[] = $r['staf_dinonaktifkan'] . ' akun staf dinonaktifkan';
            }

            if ($r['toko_dibuka'] > 0) {
                $ringkas[] = $r['toko_dibuka'] . ' toko dibuka kembali';
            }

            if ($r['staf_diaktifkan'] > 0) {
                $ringkas[] = $r['staf_diaktifkan'] . ' akun staf diaktifkan kembali';
            }

            if ($ringkas) {
                $pesan .= ' Penyesuaian otomatis: ' . implode(', ', $ringkas) . ' (data tidak dihapus).';
            }
        } catch (Throwable $e) {
            error_log('AdminService::ubahPaket selaraskan: ' . $e->getMessage());
        }

        // Samakan tagihan langganan di Tagihan Admin dengan paket + periode baru.
        try {
            if ((new SkemaKeuanganAdminService($this->pdo))->siap()) {
                $tagihan = (new TagihanAdminService($this->pdo))->sinkronkanPerusahaan((int)$target['perusahaan_id'], $adminId);

                if ($tagihan !== '') {
                    $pesan .= ' ' . $tagihan;
                }
            }
        } catch (Throwable $e) {
            error_log('AdminService::ubahPaket sinkron tagihan: ' . $e->getMessage());
        }

        return $pesan;
    }

    /**
     * Tombol uji: admin menjadi owner utama berpaket enterprise. Disimpan di database
     * (peran = owner, paket perusahaan internal = enterprise, peran_asli = super_admin) supaya penanda "aslinya admin"
     * tidak hilang bersama sesi.
     *
     * @return string tujuan, path relatif terhadap pages/
     */
    public function ujiSebagaiOwner(int $adminId, string $pin): string
    {
        $profil = $this->profilAdmin($adminId, 'super_admin');
        $this->verifikasiPin($adminId, $pin);

        $this->user->setPeran($adminId, 'owner', 'enterprise', 'super_admin');
        Sesi::setPeran('owner');

        // Belum punya toko -> setup toko dulu (sama seperti owner baru).
        if (empty($profil['toko_id'])) {
            return 'halaman-autentifikasi/setup.php';
        }

        $baru = $this->user->profilAkses($adminId);

        return (new HalamanService($this->pdo, $this->root))->beranda($baru)
            ?? 'halaman-owner/halaman-toko/dashboard.php';
    }

    /**
     * Kembali menjadi admin: peran = super_admin, peran_asli dikosongkan. Hanya akun
     * yang peran_asli-nya (di database) super_admin yang bisa.
     *
     * @return string tujuan, path relatif terhadap pages/
     */
    public function kembaliKeAdmin(int $userId, string $pin): string
    {
        $profil = $this->user->profilAkses($userId);

        if (!$profil || $profil['role_asli'] !== 'super_admin') {
            throw new Exception('Akun ini bukan admin yang sedang menguji.');
        }

        $this->verifikasiPin($userId, $pin);

        $this->user->setPeran($userId, 'super_admin', null, null);
        Sesi::setPeran('super_admin');

        return HalamanService::PATH_ADMIN;
    }

    /** @throws Exception bila $adminId bukan user berperan $peran */
    private function profilAdmin(int $adminId, string $peran): array
    {
        $profil = $adminId > 0 ? $this->user->profilAkses($adminId) : null;

        if (!$profil) {
            throw new Exception('Sesi berakhir. Silakan login ulang.');
        }

        if ($profil['role'] !== $peran) {
            throw new Exception('Hanya admin yang dapat melakukan ini.');
        }

        return $profil;
    }

    private function pastikanFormatPin(string $pin): void
    {
        if (!preg_match('/^\d{4,8}$/', $pin)) {
            throw new Exception('PIN harus 4 sampai 8 digit angka.');
        }
    }
}
