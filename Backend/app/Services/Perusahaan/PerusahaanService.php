<?php

namespace App\Services\Perusahaan;

use PDO;
use Exception;
use Throwable;
use App\Repositories\Autentifikasi\UserRepository;
use App\Repositories\Perusahaan\PerusahaanRepository;
use App\Services\Akses\PaketService;

/**
 * Aturan perusahaan (23-11-2026).
 *
 * Model: perusahaan 1 --- N toko, perusahaan 1 --- N users. Setiap OWNER punya tepat satu perusahaan; owner cabang, karyawan, dan
 * penjaga pusat ikut perusahaan owner-nya. Semua isian perusahaan awalnya '-' (PerusahaanRepository::TANDA_KOSONG).
 *
 * Yang boleh mengisi / mengubah data perusahaan: OWNER utama berpaket Enterprise atau Custom (PaketService::punyaDataPerusahaan).
 * Paket lain tidak diminta mengisinya dan tidak melihat bagian itu (barisnya tetap ada, isinya '-').
 *
 * Modal "isi data perusahaan" muncul saat owner Enterprise / Custom masuk selama nama perusahaan masih '-'. Menutup modal
 * ("Nanti saja") hanya menyembunyikannya sampai login berikutnya (penanda di sesi, bukan di database).
 */
class PerusahaanService
{
    public const MAKS_NAMA = 255;
    public const MAKS_ALAMAT = 1000;
    public const MAKS_TELEPON = 20;
    public const MAKS_EMAIL = 255;

    private PDO $pdo;
    private PerusahaanRepository $repo;
    private UserRepository $user;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new PerusahaanRepository($pdo);
        $this->user = new UserRepository($pdo);
    }

    /** Apakah $nilai sudah diisi (bukan kosong dan bukan '-'). */
    public static function terisi(?string $nilai): bool
    {
        $v = trim((string)$nilai);

        return $v !== '' && $v !== PerusahaanRepository::TANDA_KOSONG;
    }

    /** Teks untuk ditampilkan / diisi ke formulir: '-' dan kosong menjadi ''. */
    public static function tampil(?string $nilai): string
    {
        return self::terisi($nilai) ? trim((string)$nilai) : '';
    }

    /**
     * Id perusahaan sebuah user. Owner yang belum punya (akun lama sebelum migrasi, atau admin yang menguji sebagai owner)
     * dibuatkan perusahaan kosong dan ditautkan saat itu juga. Staf memakai perusahaan dari users.perusahaan_id, atau dari
     * perusahaan tokonya bila kolom itu kosong. Null untuk akun yang memang tanpa perusahaan (super_admin tanpa toko).
     *
     * @param array $profil hasil UserRepository::profilAkses()
     */
    public function pastikanUntuk(array $profil): ?int
    {
        if (!empty($profil['perusahaan_id'])) {
            return (int)$profil['perusahaan_id'];
        }

        if ($profil['role'] === 'owner') {
            $id = $this->repo->buatKosong();
            $this->user->setPerusahaan((int)$profil['id'], $id);

            return $id;
        }

        if (!empty($profil['toko_id'])) {
            $stmt = $this->pdo->prepare('SELECT perusahaan_id FROM toko WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$profil['toko_id']]);
            $id = (int)$stmt->fetchColumn();

            return $id > 0 ? $id : null;
        }

        return null;
    }

    /** Detail perusahaan, atau null. */
    public function ambil(int $id): ?array
    {
        return $this->repo->cari($id);
    }

    /** Apakah data perusahaan sudah diisi (cukup namanya). */
    public function sudahDiisi(?array $perusahaan): bool
    {
        return $perusahaan !== null && self::terisi($perusahaan['nama_perusahaan'] ?? null);
    }

    /**
     * Perlukah modal "isi data perusahaan" ditampilkan untuk $profil sekarang: owner utama, paket Enterprise / Custom, nama
     * perusahaan masih '-', dan belum ditutup pada sesi ini. Gagal membaca = tidak ditampilkan (halaman tidak boleh rusak).
     *
     * @param string $paket paket yang berlaku untuk user (PaketService::normalisasi)
     */
    public function perluModalIsi(array $profil, string $paket): bool
    {
        if ($profil['role'] !== 'owner' || !PaketService::punyaDataPerusahaan($paket)) {
            return false;
        }

        if (!empty($_SESSION['modal_perusahaan_ditutup'])) {
            return false;
        }

        try {
            $id = $this->pastikanUntuk($profil);

            return $id !== null && !$this->sudahDiisi($this->repo->cari($id));
        } catch (Throwable $e) {
            error_log('perusahaan modal: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Simpan detail perusahaan milik $perusahaanId. Isian kosong menjadi '-'. Nama wajib diisi (itu tanda data sudah lengkap).
     *
     * LOGO (26-11-2026): $berkasLogo = $_FILES['logo'] (opsional; unggahan baru menggantikan yang lama) dan $in['hapus_logo'] = '1' untuk
     * menghapus logo. Berkas diperiksa FotoLogoService; berkas lama dihapus setelah database berhasil diperbarui, dan berkas baru dibuang
     * bila penyimpanan gagal, jadi tidak ada berkas yatim.
     *
     * @param array $in nama_perusahaan, alamat_pusat, telepon, email_bisnis, (hapus_logo)
     * @param array|null $berkasLogo elemen $_FILES['logo']
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    public function simpan(int $perusahaanId, array $in, ?array $berkasLogo = null): void
    {
        $nama = $this->teks($in['nama_perusahaan'] ?? '');
        $alamat = $this->teks($in['alamat_pusat'] ?? '');
        $telepon = $this->teks($in['telepon'] ?? '');
        $email = $this->teks($in['email_bisnis'] ?? '');

        if ($nama === '' || $nama === PerusahaanRepository::TANDA_KOSONG) {
            throw new Exception('Nama perusahaan wajib diisi.');
        }

        if ($this->panjang($nama) > self::MAKS_NAMA) {
            throw new Exception('Nama perusahaan paling panjang ' . self::MAKS_NAMA . ' karakter.');
        }

        if ($this->panjang($alamat) > self::MAKS_ALAMAT) {
            throw new Exception('Alamat pusat paling panjang ' . self::MAKS_ALAMAT . ' karakter.');
        }

        if ($telepon !== '' && !preg_match('/^[0-9+\-\s()]{5,' . self::MAKS_TELEPON . '}$/', $telepon)) {
            throw new Exception('Nomor telepon perusahaan tidak valid (angka, 5 sampai ' . self::MAKS_TELEPON . ' karakter).');
        }

        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || $this->panjang($email) > self::MAKS_EMAIL)) {
            throw new Exception('Email bisnis tidak valid.');
        }

        if ($this->repo->cari($perusahaanId) === null) {
            throw new Exception('Perusahaan tidak ditemukan.');
        }

        $kosong = PerusahaanRepository::TANDA_KOSONG;
        $foto = new FotoLogoService();
        $logoLama = $this->repo->logoDari($perusahaanId);
        $logoBaru = $foto->simpan($berkasLogo, $perusahaanId);   // melempar Exception bila berkasnya tidak sah (sebelum apa pun disimpan)

        try {
            $this->repo->perbarui(
                $perusahaanId,
                $nama,
                $alamat === '' ? $kosong : $alamat,
                $telepon === '' ? $kosong : $telepon,
                $email === '' ? $kosong : $email
            );

            if ($logoBaru !== null) {
                $this->repo->setLogo($perusahaanId, $logoBaru);
                $foto->hapus($logoLama);
            } elseif (($in['hapus_logo'] ?? '') === '1' && $logoLama !== null) {
                $this->repo->setLogo($perusahaanId, null);
                $foto->hapus($logoLama);
            }
        } catch (Throwable $e) {
            $foto->hapus($logoBaru);

            throw $e;
        }
    }

    /** Nama berkas logo yang SAH dan sudah ada di server untuk perusahaan $id, atau null (tidak ada logo / berkas hilang). */
    public function logoTersedia(?int $perusahaanId): ?string
    {
        if (!$perusahaanId) {
            return null;
        }

        $nama = $this->repo->logoDari($perusahaanId);

        return (FotoLogoService::namaSah($nama) && is_file(FotoLogoService::folder() . $nama)) ? $nama : null;
    }

    private function teks($nilai): string
    {
        return trim((string)$nilai);
    }

    private function panjang(string $teks): int
    {
        return function_exists('mb_strlen') ? mb_strlen($teks) : strlen($teks);
    }
}
