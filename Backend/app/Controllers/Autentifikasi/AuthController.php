<?php

namespace App\Controllers\Autentifikasi;

use PDO;
use PDOException;
use Exception;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Autentifikasi\AuthService;
use App\Services\Autentifikasi\LupaSandiService;
use App\Services\Toko\TokoService;
use App\Services\Akses\HalamanService;
use App\Repositories\Autentifikasi\UserRepository;

/**
 * Pintu masuk autentikasi dan onboarding (process/autentifikasi/login_process.php,
 * register_process.php, setup_process.php, forgot_password_process.php, verify_otp_process.php, logout.php).
 * Jawaban login / daftar / setup / lupa sandi berupa JSON {success, message, redirect}; redirect relatif
 * terhadap halaman di pages/halaman-autentifikasi/.
 */
class AuthController
{
    private const URL_LOGIN = 'http://rinfis.infinityfreeapp.com/pages/halaman-autentifikasi/login.php';

    /** Jawaban seragam permintaan kode: sama untuk email terdaftar maupun tidak (anti penebakan akun). */
    private const PESAN_KODE_TERKIRIM = 'Jika email terdaftar, kode verifikasi sudah dikirim. Cek juga folder Spam.';

    private const PESAN_GANGGUAN = 'Terjadi gangguan pada server. Coba lagi beberapa saat.';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function masuk(): void
    {
        try {
            $user = (new AuthService($this->pdo))->masuk(
                trim($_POST['identity'] ?? ''),
                $_POST['password'] ?? ''
            );

            // Tujuan masuk ditentukan peran + paket (HalamanService::beranda), dihitung SEBELUM sesi
            // dibuat: akun tanpa halaman yang bisa dibuka ditolak tanpa sempat login.
            $tujuan = $this->tujuanSetelahMasuk((int)$user['id']);

            Sesi::simpanLogin($user);

            Respon::json([
                'success' => true,
                'message' => 'Login berhasil!',
                'redirect' => $tujuan
            ]);
        } catch (PDOException $e) {
            Respon::json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        } catch (Exception $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Alamat tujuan setelah login / setup, relatif terhadap pages/halaman-autentifikasi/:
     *   super_admin                          -> halaman admin
     *   owner belum punya toko               -> setup.php
     *   owner free..premium                  -> halaman-owner/halaman-toko/dashboard.php
     *   owner bisnis / enterprise / custom   -> halaman-owner/halaman-multicabang/dashboard.php (dashboard Multi Cabang)
     *   penjaga pusat / owner cabang / karyawan -> halaman PERTAMA yang boleh dibuka menurut urutan menu
     *                                          (HalamanService::beranda; tidak ada lagi tujuan tetap per peran, 23-11-2026)
     *
     * @throws Exception bila akun tidak punya halaman yang boleh dibuka
     */
    private function tujuanSetelahMasuk(int $userId): string
    {
        $profil = (new UserRepository($this->pdo))->profilAkses($userId);

        if (!$profil) {
            throw new Exception('Akun tidak ditemukan.');
        }

        if ($profil['role'] === 'owner' && empty($profil['toko_id'])) {
            return 'setup.php';
        }

        $path = (new HalamanService($this->pdo, dirname(__DIR__, 3)))->beranda($profil);

        if ($path === null) {
            throw new Exception('Akun Anda belum punya halaman yang bisa dibuka. Hubungi owner toko Anda.');
        }

        return '../' . $path;
    }

    public function daftar(): void
    {
        try {
            $user = (new AuthService($this->pdo))->daftar(
                trim($_POST['nama_lengkap'] ?? ($_POST['nama'] ?? '')),
                trim($_POST['email'] ?? ($_POST['identity'] ?? '')),
                trim($_POST['telepon'] ?? ''),
                $_POST['password'] ?? ''
            );

            // Sesi login otomatis; selesai mendaftar dipaksa ke setup toko.
            Sesi::simpanLogin($user);

            Respon::json([
                'success' => true,
                'message' => 'Pendaftaran berhasil! Mengalihkan ke konfigurasi toko...',
                'redirect' => 'setup.php'
            ]);
        } catch (PDOException $e) {
            Respon::json(['success' => false, 'message' => 'Gagal mendaftar: ' . $e->getMessage()]);
        } catch (Exception $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function setupToko(): void
    {
        $userId = Sesi::userId();

        if ($userId <= 0) {
            Respon::json(['success' => false, 'message' => 'Sesi berakhir, silakan login kembali!']);
        }

        try {
            $tokoId = (new TokoService($this->pdo))->buatTokoAwal($userId, $_POST);

            Sesi::simpanToko($tokoId);

            // Setelah setup selesai -> tujuan owner sesuai paketnya (dashboard / multi cabang).
            Respon::json([
                'success' => true,
                'message' => 'Setup toko berhasil!',
                'redirect' => $this->tujuanSetelahMasuk($userId)
            ]);
        } catch (PDOException $e) {
            Respon::json(['success' => false, 'message' => 'Gagal menyimpan data toko: ' . $e->getMessage()]);
        } catch (Exception $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Lupa sandi langkah 1 (forgot_password_process.php): minta kode OTP lewat email.
     * Jawaban untuk email terdaftar dan tidak terdaftar SAMA; tahap disimpan di sesi server.
     */
    public function lupaSandi(): void
    {
        try {
            $tahap = (new LupaSandiService($this->pdo))->mintaKode($this->teksPost('identity'));

            Sesi::simpanLupaSandi($tahap);

            Respon::json([
                'success' => true,
                'message' => self::PESAN_KODE_TERKIRIM,
                'redirect' => 'verify_otp.php'
            ]);
        } catch (PDOException $e) {
            error_log('Lupa sandi (database): ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => self::PESAN_GANGGUAN]);
        } catch (Exception $e) {
            // Hanya galat validasi isian (kosong / bukan email) yang sampai ke sini; pesannya aman ditampilkan.
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Kirim ulang kode untuk tahap yang sedang berjalan (forgot_password_process.php, aksi=ulang).
     * Jeda 45 detik dijaga di LupaSandiService; jawabannya tetap seragam.
     */
    public function lupaSandiUlang(): void
    {
        $tahap = Sesi::lupaSandi();

        if ($tahap === []) {
            Respon::json(['success' => false, 'message' => 'Permintaan lupa sandi sudah berakhir. Mulai dari awal.']);
        }

        // Lepas kunci sesi sebelum pengiriman email yang bisa berjalan beberapa detik.
        Sesi::tutupTulis();

        try {
            (new LupaSandiService($this->pdo))->kirimUlang($tahap);
        } catch (Exception $e) {
            error_log('Lupa sandi ulang: ' . $e->getMessage());
        }

        Respon::json(['success' => true, 'message' => self::PESAN_KODE_TERKIRIM]);
    }

    /**
     * Lupa sandi langkah 2 (verify_otp_process.php): periksa kode OTP. Satu pesan untuk semua kegagalan.
     * Kode benar menandai token terpakai dan mencatat id user di sesi (titik sambung langkah atur sandi baru).
     */
    public function verifikasiOtp(): void
    {
        $tahap = Sesi::lupaSandi();
        $userId = (int)($tahap['user_id'] ?? 0);

        try {
            (new LupaSandiService($this->pdo))->verifikasi($userId, $this->teksPost('kode'));

            Sesi::tandaiOtpTerverifikasi($userId);

            Respon::json(['success' => true, 'message' => 'Kode OTP benar.', 'redirect' => 'reset-password.php']);
        } catch (PDOException $e) {
            error_log('Verifikasi OTP (database): ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => self::PESAN_GANGGUAN]);
        } catch (Exception $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Lupa sandi langkah 3 (reset_password_process.php): simpan sandi baru. Hanya untuk user yang kodenya sudah
     * dibenarkan (Sesi::userLupaSandiTerverifikasi, berlaku 10 menit) dan hanya sekali: sesudah berhasil tahapnya ditutup.
     */
    public function aturSandiBaru(): void
    {
        $userId = Sesi::userLupaSandiTerverifikasi();

        if ($userId <= 0) {
            Respon::json([
                'success' => false,
                'message' => 'Sesi atur sandi sudah berakhir. Ulangi dari Lupa Sandi.',
                'redirect' => 'forgot_password.php'
            ]);
        }

        try {
            (new LupaSandiService($this->pdo))->aturSandiBaru($userId, $this->teksMentah('password'), $this->teksMentah('konfirmasi'));

            Sesi::tutupLupaSandiTerverifikasi();

            Respon::json([
                'success' => true,
                'message' => 'Kata sandi berhasil diubah! Mengarahkan ke halaman login...',
                'redirect' => 'login.php'
            ]);
        } catch (PDOException $e) {
            error_log('Atur sandi baru (database): ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => self::PESAN_GANGGUAN]);
        } catch (Exception $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Isian POST apa adanya (TANPA dipangkas, untuk kata sandi: spasi di tepi boleh bagian dari sandi). */
    private function teksMentah(string $kunci): string
    {
        $nilai = $_POST[$kunci] ?? '';

        return is_string($nilai) ? $nilai : '';
    }

    /** Isian POST berupa teks (dipangkas); nilai yang bukan teks (mis. array) dianggap kosong. */
    private function teksPost(string $kunci): string
    {
        $nilai = $_POST[$kunci] ?? '';

        return is_string($nilai) ? trim($nilai) : '';
    }

    /**
     * Logout. Static karena tidak butuh database (process/autentifikasi/logout.php tidak memuat koneksi).
     * Pengalihan memakai URL tetap + cadangan JavaScript / meta refresh bila header diblokir hosting.
     */
    public static function keluar(): void
    {
        Sesi::hancurkan();

        header('Location: ' . self::URL_LOGIN);

        echo "<script type='text/javascript'>window.location.href = '" . self::URL_LOGIN . "';</script>";
        echo "<noscript><meta http-equiv='refresh' content='0;url=" . self::URL_LOGIN . "'></noscript>";
        exit;
    }
}
