<?php

namespace App\Services\Autentifikasi;

use Exception;
use PHPMailer\PHPMailer\PHPMailer;
use App\Repositories\Autentifikasi\OtpRepository;

require_once __DIR__ . '/../../../config/baca_env.php';

/**
 * Mengirim kode OTP lewat EMAIL memakai PHPMailer + SMTP Gmail (akun rinfismanagemen@gmail.com).
 *
 * Hosting (InfinityFree) praktis menolak fungsi mail(), jadi kode ini SELALU memakai SMTP
 * (isSMTP()) ke smtp.gmail.com. Kode OTP tidak pernah ditulis ke log. Kata sandi akun Gmail
 * tidak ada di kode: dibaca dari config/.env.
 *
 * Konfigurasi di config/.env:
 *   GMAIL_key    WAJIB. "App Password" Gmail 16 huruf (bukan kata sandi login Gmail). Spasi boleh.
 *   GMAIL_user   opsional. Alamat Gmail pengirim. Bawaan: rinfismanagemen@gmail.com
 *   GMAIL_port   opsional. 587 (bawaan, STARTTLS) atau 465 (SSL), bila salah satunya tidak tersambung.
 *
 * Pustaka PHPMailer diunggah manual (tanpa Composer) ke app/Pustaka/PHPMailer/ ; lihat BACA-SAYA.txt di folder itu.
 */
class PengirimOtp
{
    private const FOLDER_PHPMAILER = __DIR__ . '/../../Pustaka/PHPMailer';

    private const PENGIRIM_BAWAAN = 'rinfismanagemen@gmail.com';

    private const NAMA_PENGIRIM = 'RINFIS';

    /** Keperluan kode: lupa sandi (belum login) atau ganti sandi dari halaman Profil (sudah login). */
    public const LUPA_SANDI = 'lupa_sandi';

    public const GANTI_SANDI = 'ganti_sandi';

    /**
     * @param string $email alamat email tujuan (sudah divalidasi pemanggil)
     * @throws Exception bila pengiriman gagal atau belum dikonfigurasi; pesannya aman ditampilkan
     *                   (rincian teknis hanya masuk ke log server)
     */
    public function kirim(string $email, string $kode, string $keperluan = self::LUPA_SANDI): void
    {
        $akun = (string)env('GMAIL_user', self::PENGIRIM_BAWAAN);
        // Google menampilkan App Password dalam 4 kelompok dipisah spasi; spasinya tidak ikut dipakai.
        $kunci = str_replace(' ', '', (string)env('GMAIL_key', ''));

        if ($kunci === '') {
            error_log('PengirimOtp: GMAIL_key di config/.env belum diisi.');
            throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
        }

        $this->muatPhpMailer();

        $surat = new PHPMailer(true);

        try {
            // Wajib SMTP. Tanpa baris ini PHPMailer memakai mail(), yang ditolak hosting.
            $surat->isSMTP();
            $surat->Host = 'smtp.gmail.com';
            $surat->SMTPAuth = true;
            $surat->Username = $akun;
            $surat->Password = $kunci;

            if ((int)env('GMAIL_port', 587) === 465) {
                $surat->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $surat->Port = 465;
            } else {
                $surat->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $surat->Port = 587;
            }

            $surat->Timeout = 10;
            $surat->CharSet = PHPMailer::CHARSET_UTF8;

            // Gmail hanya mengizinkan pengirim yang sama dengan akun yang login.
            $surat->setFrom($akun, self::NAMA_PENGIRIM);
            $surat->addAddress($email);

            $surat->isHTML(true);
            $ganti = $keperluan === self::GANTI_SANDI;
            $surat->Subject = $ganti ? 'Kode verifikasi ganti sandi RINFIS' : 'Kode verifikasi lupa sandi RINFIS';
            $surat->Body = $this->badanHtml($kode, $ganti);
            $surat->AltBody = $this->badanTeks($kode, $ganti);

            $surat->send();
        } catch (\Throwable $e) {
            // Isi galat PHPMailer (mis. "SMTP Error: Could not authenticate.") tidak memuat sandi maupun kode.
            error_log('PengirimOtp: gagal kirim email (' . get_class($e) . '): ' . $e->getMessage());
            throw new Exception('Kode belum bisa dikirim lewat email. Coba lagi beberapa saat.');
        }
    }

    /**
     * Muat 3 berkas PHPMailer. Diterima dua susunan folder: berkas langsung di
     * app/Pustaka/PHPMailer/ atau di app/Pustaka/PHPMailer/src/ (folder src hasil unduhan utuh).
     *
     * @throws Exception bila pustaka belum diunggah
     */
    private function muatPhpMailer(): void
    {
        if (class_exists(PHPMailer::class, false)) {
            return;
        }

        foreach ([self::FOLDER_PHPMAILER, self::FOLDER_PHPMAILER . '/src'] as $folder) {
            if (!is_file($folder . '/PHPMailer.php')) {
                continue;
            }

            foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $berkas) {
                if (!is_file($folder . '/' . $berkas)) {
                    error_log('PengirimOtp: berkas PHPMailer tidak ada: ' . $berkas);
                    throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
                }

                require_once $folder . '/' . $berkas;
            }

            return;
        }

        error_log('PengirimOtp: PHPMailer belum diunggah ke app/Pustaka/PHPMailer/.');
        throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
    }

    private function badanHtml(string $kode, bool $ganti = false): string
    {
        $menit = OtpRepository::MASA_BERLAKU_MENIT;
        $tujuan = $ganti ? 'mengganti kata sandi akun Anda' : 'mengatur ulang kata sandi Anda';

        return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:480px;margin:0 auto;padding:24px;color:#1e293b">'
            . '<h2 style="margin:0 0 8px;color:#4f46e5">RINFIS</h2>'
            . '<p style="margin:0 0 16px">Gunakan kode berikut untuk ' . $tujuan . ':</p>'
            . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:0 0 16px;padding:16px;background:#eef2ff;border-radius:12px">'
            . $kode . '</p>'
            . '<p style="margin:0 0 8px">Kode berlaku ' . $menit . ' menit. Jangan bagikan kode ini kepada siapa pun, termasuk yang mengaku dari RINFIS.</p>'
            . '<p style="margin:0;color:#64748b;font-size:13px">Jika Anda tidak meminta kode ini, abaikan email ini. Kata sandi Anda tidak berubah.</p>'
            . '</div>';
    }

    private function badanTeks(string $kode, bool $ganti = false): string
    {
        return 'Kode verifikasi RINFIS untuk ' . ($ganti ? 'mengganti kata sandi' : 'mengatur ulang kata sandi') . ": {$kode}\n"
            . 'Berlaku ' . OtpRepository::MASA_BERLAKU_MENIT . " menit.\n"
            . "Jangan bagikan kode ini kepada siapa pun, termasuk yang mengaku dari RINFIS.\n"
            . 'Jika Anda tidak meminta kode ini, abaikan email ini. Kata sandi Anda tidak berubah.';
    }
}
