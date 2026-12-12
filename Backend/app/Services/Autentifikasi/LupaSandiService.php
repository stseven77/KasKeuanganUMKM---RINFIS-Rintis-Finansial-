<?php

namespace App\Services\Autentifikasi;

use PDO;
use Exception;
use App\Repositories\Autentifikasi\UserRepository;
use App\Repositories\Autentifikasi\OtpRepository;

/**
 * Lupa sandi lewat EMAIL: kirim kode OTP 6 digit ke email akun (lewat PengirimOtp: PHPMailer + SMTP Gmail),
 * simpan HASH-nya ke otp_tokens, lalu verifikasi.
 *
 * Semua akun punya email (users.email NOT NULL dan unik), jadi semua akun bisa memakai jalur ini.
 * Jawabannya dibuat seragam: email tidak terdaftar, akun nonaktif, jeda belum lewat, dan pengiriman gagal
 * menghasilkan pesan yang sama. Galat teknis hanya masuk ke log server, sehingga halaman ini tidak bisa
 * dipakai untuk mencari tahu email yang terdaftar. Isian yang bukan email (mis. nomor telepon) ditolak dengan
 * pesan yang sama untuk semua isian, tanpa mencari akun.
 */
class LupaSandiService
{
    /** Jeda minimal antar kode, dalam detik (sama dengan hitung mundur di verify_otp.php). */
    private const JEDA_DETIK = 45;

    /** Jumlah salah sebelum kode dikunci. */
    private const MAKS_SALAH = 5;

    /** Satu pesan untuk semua kegagalan verifikasi (tidak membedakan salah, kedaluwarsa, dikunci). */
    private const PESAN_SALAH = 'Kode OTP salah atau sudah kedaluwarsa. Minta kode baru.';

    /** Batas panjang sandi baru. 72 byte = batas bcrypt (PASSWORD_DEFAULT); lebih dari itu terpotong diam-diam. */
    private const SANDI_MIN = 6;

    private const SANDI_MAKS = 72;

    private const PESAN_SESI_SANDI = 'Sesi atur sandi sudah berakhir. Ulangi dari Lupa Sandi.';

    private const PESAN_BUKAN_EMAIL = 'Lupa sandi sekarang lewat email. Masukkan email akun Anda, misalnya nama@email.com.';

    private UserRepository $user;
    private OtpRepository $otp;
    private PengirimOtp $pengirim;

    public function __construct(PDO $pdo)
    {
        $this->user = new UserRepository($pdo);
        $this->otp = new OtpRepository($pdo);
        $this->pengirim = new PengirimOtp();
    }

    /**
     * Minta kode untuk sebuah email. Hasilnya disimpan di sesi oleh pemanggil.
     *
     * @return array{user_id:int, tujuan:string, tersamar:string}
     *         user_id 0 = email tidak terdaftar / akun nonaktif (tidak ada yang dikirim)
     * @throws Exception bila isian kosong, bukan email, atau formatnya tidak valid
     */
    public function mintaKode(string $identitas): array
    {
        // Dicari persis seperti yang diketik (sama dengan login); hasil pencarian tidak peka huruf besar-kecil.
        $email = trim($identitas);

        if ($email === '') {
            throw new Exception('Masukkan email akun Anda.');
        }

        if (!str_contains($email, '@')) {
            throw new Exception(self::PESAN_BUKAN_EMAIL);
        }

        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new Exception('Masukkan alamat email yang valid, misalnya nama@email.com.');
        }

        // Disamarkan dari isian pengguna (bukan dari database), jadi bentuknya sama untuk email terdaftar atau tidak.
        $tersamar = self::samarEmail($email);
        $akun = $this->akunAktifByEmail($email);

        if ($akun === null) {
            return ['user_id' => 0, 'tujuan' => '', 'tersamar' => $tersamar];
        }

        $userId = (int)$akun['id'];
        $tujuan = (string)$akun['email'];

        // Masih dalam jeda: kode terakhir masih berlaku, jadi tidak dikirim lagi.
        if ($this->sisaJeda($userId) === 0) {
            $this->kirimAman($userId, $tujuan);
        }

        return ['user_id' => $userId, 'tujuan' => $tujuan, 'tersamar' => $tersamar];
    }

    /**
     * Kirim ulang kode untuk tahap yang sedang berjalan (data sesi dari mintaKode).
     * Tidak pernah melempar galat yang membedakan akun: jawabannya selalu seragam.
     *
     * @param array $sesi data yang disimpan mintaKode; kosong = tidak ada tahap aktif
     */
    public function kirimUlang(array $sesi): void
    {
        $userId = (int)($sesi['user_id'] ?? 0);

        if ($userId <= 0 || $this->sisaJeda($userId) > 0) {
            return;
        }

        $this->kirimAman($userId, (string)($sesi['tujuan'] ?? ''));
    }

    /**
     * Periksa kode yang dimasukkan. Kode benar menandai token 'terpakai'; setiap salah ditambah
     * hitungannya, dan pada percobaan ke-MAKS_SALAH token dikunci.
     *
     * @throws Exception bila kode salah, sudah kedaluwarsa, atau dikunci
     */
    public function verifikasi(int $userId, string $kode): void
    {
        $kode = trim($kode);

        if ($userId <= 0 || preg_match('/^\d{6}$/', $kode) !== 1) {
            throw new Exception(self::PESAN_SALAH);
        }

        $token = $this->otp->aktifTerbaru($userId);

        if ($token === null) {
            throw new Exception(self::PESAN_SALAH);
        }

        $idToken = (int)$token['id'];

        if (!password_verify($kode, (string)$token['kode'])) {
            // Pada percobaan ke-MAKS_SALAH kode dikunci. Pesannya tetap sama dengan kode salah biasa.
            if ($this->otp->catatSalah($idToken) >= self::MAKS_SALAH) {
                $this->otp->tandai($idToken, 'kadaluarsa');
            }

            throw new Exception(self::PESAN_SALAH);
        }

        if (!$this->otp->tandai($idToken, 'terpakai')) {
            throw new Exception(self::PESAN_SALAH);
        }
    }

    /**
     * Kirim kode ke akun yang SUDAH login (halaman Profil, ganti sandi). Berbeda dari lupa sandi, jawabannya
     * tidak perlu seragam: pemanggil sudah terotentikasi, jadi galat pengiriman boleh dilihat.
     *
     * @return int detik jeda yang masih tersisa (kode TIDAK dikirim); 0 = kode terkirim
     * @throws Exception bila pengiriman gagal (pesannya aman ditampilkan)
     */
    public function kirimKeAkun(int $userId, string $tujuan): int
    {
        $sisa = $this->sisaJeda($userId);

        if ($sisa > 0) {
            return $sisa;
        }

        $this->kirimBaru($userId, $tujuan, PengirimOtp::GANTI_SANDI);

        return 0;
    }

    /**
     * Langkah terakhir lupa sandi (reset-password.php): simpan sandi baru untuk user yang kodenya sudah
     * dibenarkan. Pemanggil memastikan userId berasal dari Sesi::userLupaSandiTerverifikasi().
     *
     * @throws Exception bila sandi tidak memenuhi aturan atau akun sudah tidak aktif
     */
    public function aturSandiBaru(int $userId, string $sandi, string $konfirmasi): void
    {
        if ($userId <= 0) {
            throw new Exception(self::PESAN_SESI_SANDI);
        }

        if (strlen($sandi) < self::SANDI_MIN) {
            throw new Exception('Kata sandi minimal ' . self::SANDI_MIN . ' karakter.');
        }

        if (strlen($sandi) > self::SANDI_MAKS) {
            throw new Exception('Kata sandi maksimal ' . self::SANDI_MAKS . ' karakter.');
        }

        if ($sandi !== $konfirmasi) {
            throw new Exception('Konfirmasi kata sandi tidak cocok.');
        }

        $akun = $this->user->profilAkses($userId);

        if ($akun === null || $akun['status_akun'] === 'nonaktif') {
            throw new Exception(self::PESAN_SESI_SANDI);
        }

        $this->user->ubahPassword($userId, password_hash($sandi, PASSWORD_DEFAULT));

        // Kode lain yang masih aktif tidak boleh dipakai lagi.
        $this->otp->nonaktifkanAktif($userId);
    }

    /** Kirim kode, tetapi galat pengiriman / database hanya dicatat ke log (jawaban tetap seragam). */
    private function kirimAman(int $userId, string $tujuan): void
    {
        try {
            $this->kirimBaru($userId, $tujuan);
        } catch (Exception $e) {
            error_log('LupaSandi user ' . $userId . ': ' . $e->getMessage());
        }
    }

    /**
     * Buat kode baru dan kirim. Kode lama dinonaktifkan hanya SETELAH pengiriman berhasil,
     * supaya kegagalan kirim tidak membuat kode yang masih valid ikut hangus.
     * Pemanggil memeriksa jeda lebih dulu (sisaJeda).
     */
    private function kirimBaru(int $userId, string $tujuan, string $keperluan = PengirimOtp::LUPA_SANDI): void
    {
        $kode = (string)random_int(100000, 999999);

        $this->pengirim->kirim($tujuan, $kode, $keperluan);

        $this->otp->nonaktifkanAktif($userId);
        $this->otp->simpan($userId, password_hash($kode, PASSWORD_DEFAULT));
    }

    private function sisaJeda(int $userId): int
    {
        $lalu = $this->otp->detikSejakTerakhir($userId);

        return $lalu === null ? 0 : max(0, self::JEDA_DETIK - $lalu);
    }

    /** Akun dengan email tersebut; null bila tidak ada atau nonaktif. */
    private function akunAktifByEmail(string $email): ?array
    {
        $akun = $this->user->cariByEmail($email);

        if ($akun === null || ($akun['status_akun'] ?? 'aktif') === 'nonaktif') {
            return null;
        }

        return $akun;
    }

    /** "budi.santoso@gmail.com" -> "b**********o@gmail.com" (huruf pertama dan terakhir nama saja yang terlihat) */
    public static function samarEmail(string $email): string
    {
        $pos = (int)strrpos($email, '@');
        $lokal = substr($email, 0, $pos);
        $domain = substr($email, $pos);
        $panjang = strlen($lokal);

        if ($panjang <= 2) {
            return substr($lokal, 0, 1) . '*' . $domain;
        }

        return $lokal[0] . str_repeat('*', $panjang - 2) . $lokal[$panjang - 1] . $domain;
    }
}
