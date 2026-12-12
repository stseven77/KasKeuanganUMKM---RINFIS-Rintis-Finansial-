<?php

namespace App\Services\Pengguna;

use PDO;
use Exception;
use App\Repositories\Autentifikasi\OtpRepository;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Autentifikasi\LupaSandiService;

/**
 * Aturan halaman Profil (pages/halaman-owner/profil.php) untuk semua peran toko:
 *  - ubah nama dan nomor telepon (email TIDAK bisa diubah di sini: email adalah identitas login dan tujuan kode OTP,
 *    jadi mengubahnya tanpa verifikasi akan membuka jalan pengambilalihan akun);
 *  - ganti kata sandi: wajib kata sandi lama + kode OTP yang dikirim ke email akun. Kode memakai tabel dan aturan
 *    yang sama dengan lupa sandi (LupaSandiService): 6 digit, berlaku 5 menit, jeda 45 detik, dikunci setelah 5 salah.
 *
 * Semua metode melempar Exception berisi pesan yang siap ditampilkan.
 */
class ProfilService
{
    private const SANDI_MIN = 6;

    /** Batas bcrypt (PASSWORD_DEFAULT): lebih dari 72 byte terpotong diam-diam. */
    private const SANDI_MAKS = 72;

    private UserRepository $user;
    private OtpRepository $otp;
    private LupaSandiService $kode;

    public function __construct(PDO $pdo)
    {
        $this->user = new UserRepository($pdo);
        $this->otp = new OtpRepository($pdo);
        $this->kode = new LupaSandiService($pdo);
    }

    /** @return array|null id, nama, email, no_telepon, dibuat_pada */
    public function ambil(int $userId): ?array
    {
        return $this->user->profilLengkap($userId);
    }

    /** @throws Exception bila nama kosong / terlalu panjang atau nomor telepon tidak valid */
    public function simpan(int $userId, string $nama, string $telepon): void
    {
        $nama = trim($nama);
        $telepon = trim($telepon);

        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new Exception('Nama lengkap wajib diisi (maksimal 255 huruf).');
        }

        if ($telepon !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $telepon)) {
            throw new Exception('Nomor telepon tidak valid.');
        }

        $this->user->ubahProfil($userId, $nama, $telepon);
    }

    /**
     * Kirim kode OTP ganti sandi ke email akun.
     *
     * @return array{sisa:int, tersamar:string} sisa > 0 = kode belum dikirim karena masih dalam jeda (detik)
     * @throws Exception bila akun tidak ditemukan atau pengiriman email gagal
     */
    public function kirimKode(int $userId): array
    {
        $profil = $this->user->profilLengkap($userId);

        if ($profil === null || trim((string)$profil['email']) === '') {
            throw new Exception('Akun tidak ditemukan. Silakan login ulang.');
        }

        $email = (string)$profil['email'];

        return [
            'sisa' => $this->kode->kirimKeAkun($userId, $email),
            'tersamar' => LupaSandiService::samarEmail($email)
        ];
    }

    /**
     * Ganti kata sandi. Urutan pemeriksaan sengaja: isian -> sandi lama -> kode OTP, supaya sandi lama yang
     * salah tidak menghabiskan kode (kode hanya diperiksa setelah semua yang lain benar).
     *
     * @throws Exception bila ada yang tidak memenuhi aturan
     */
    public function gantiSandi(int $userId, string $lama, string $baru, string $konfirmasi, string $kodeOtp): void
    {
        if ($lama === '' || $baru === '' || trim($kodeOtp) === '') {
            throw new Exception('Kata sandi lama, kata sandi baru, dan kode OTP wajib diisi.');
        }

        if (strlen($baru) < self::SANDI_MIN) {
            throw new Exception('Kata sandi baru minimal ' . self::SANDI_MIN . ' karakter.');
        }

        if (strlen($baru) > self::SANDI_MAKS) {
            throw new Exception('Kata sandi baru maksimal ' . self::SANDI_MAKS . ' karakter.');
        }

        if ($baru !== $konfirmasi) {
            throw new Exception('Konfirmasi kata sandi baru tidak cocok.');
        }

        $hash = $this->user->hashPassword($userId);

        if ($hash === null || !password_verify($lama, $hash)) {
            throw new Exception('Kata sandi lama salah.');
        }

        if ($lama === $baru) {
            throw new Exception('Kata sandi baru harus berbeda dari kata sandi lama.');
        }

        // Kode benar -> token ditandai terpakai (tidak bisa dipakai dua kali); salah / kedaluwarsa -> Exception.
        $this->kode->verifikasi($userId, $kodeOtp);

        $this->user->ubahPassword($userId, password_hash($baru, PASSWORD_DEFAULT));
        $this->otp->nonaktifkanAktif($userId);
    }
}
