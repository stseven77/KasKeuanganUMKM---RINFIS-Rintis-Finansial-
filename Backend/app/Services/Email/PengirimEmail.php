<?php

namespace App\Services\Email;

use Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../../../config/baca_env.php';

/**
 * Pengirim email umum (pemberitahuan akun, pengumuman admin) lewat PHPMailer + SMTP Gmail.
 *
 * Konfigurasi SAMA dengan PengirimOtp (config/.env: GMAIL_key, GMAIL_user, GMAIL_port; PHPMailer di
 * app/Pustaka/PHPMailer/). Bedanya: satu objek PHPMailer dipakai berulang dengan SMTPKeepAlive, jadi
 * mengirim banyak email tidak membuka sambungan baru ke Gmail untuk tiap penerima. Setiap email tetap
 * dikirim ke SATU penerima (alamat penerima lain tidak terlihat).
 *
 * Kuota: akun Gmail gratis sekitar 500 penerima per 24 jam, DIPAKAI BERSAMA dengan email kode OTP.
 *
 * Pemakaian:
 *   $pengirim = new PengirimEmail();
 *   $pengirim->kirim('a@b.com', 'Nama', 'Subjek', '<p>html</p>', 'teks biasa');
 *   $pengirim->tutup();   // setelah selesai mengirim banyak email
 *
 * kirim() melempar Exception berpesan aman (rincian teknis hanya ke log server; sandi tidak pernah dicatat).
 */
class PengirimEmail
{
    private const FOLDER_PHPMAILER = __DIR__ . '/../../Pustaka/PHPMailer';

    private const PENGIRIM_BAWAAN = 'rinfismanagemen@gmail.com';

    private const NAMA_PENGIRIM = 'RINFIS';

    private ?PHPMailer $surat = null;

    /**
     * Alasan email belum bisa dikirim (untuk spanduk peringatan di halaman admin), atau null bila siap.
     * Hanya memeriksa konfigurasi dan berkas; tidak membuka sambungan dan tidak menulis log.
     */
    public static function pesanBelumSiap(): ?string
    {
        if (str_replace(' ', '', (string)env('GMAIL_key', '')) === '') {
            return 'Pengiriman email belum dikonfigurasi: GMAIL_key di config/.env masih kosong.';
        }

        foreach ([self::FOLDER_PHPMAILER, self::FOLDER_PHPMAILER . '/src'] as $folder) {
            if (is_file($folder . '/PHPMailer.php') && is_file($folder . '/SMTP.php') && is_file($folder . '/Exception.php')) {
                return null;
            }
        }

        return 'Pengiriman email belum siap: PHPMailer belum diunggah ke app/Pustaka/PHPMailer/.';
    }

    /**
     * Kirim satu email ke satu penerima.
     *
     * @param string $ke    alamat tujuan (pemanggil sudah memvalidasi formatnya)
     * @param string $nama  nama penerima untuk kolom "Kepada" (boleh kosong)
     * @param string $html  isi HTML
     * @param string $teks  isi teks biasa (untuk klien email tanpa HTML)
     * @throws Exception bila belum dikonfigurasi atau pengiriman gagal
     */
    public function kirim(string $ke, string $nama, string $subjek, string $html, string $teks): void
    {
        // Di luar try: pesan "belum dikonfigurasi" dari siapkan() sudah aman ditampilkan apa adanya.
        $surat = $this->siapkan();

        try {
            $surat->clearAllRecipients();
            $surat->addAddress($ke, $nama);
            $surat->isHTML(true);
            $surat->Subject = $subjek;
            $surat->Body = $html;
            $surat->AltBody = $teks;
            $surat->send();
        } catch (\Throwable $e) {
            // Galat PHPMailer (mis. "SMTP Error: Could not authenticate.") tidak memuat sandi.
            error_log('PengirimEmail: gagal kirim (' . get_class($e) . '): ' . $e->getMessage());
            // Sambungan mungkin rusak; tutup supaya email berikutnya membuka sambungan baru.
            $this->tutup();

            // Galat asli ikut sebagai 'previous' (hanya dibaca layar admin yang menyebut penyebab; pengumuman tetap pesan umum).
            throw new Exception('Email belum bisa dikirim. Coba lagi beberapa saat.', 0, $e);
        }
    }

    /** Tutup sambungan SMTP yang dibiarkan terbuka (aman dipanggil berulang atau saat belum ada sambungan). */
    public function tutup(): void
    {
        if ($this->surat !== null) {
            try {
                $this->surat->smtpClose();
            } catch (\Throwable $e) {
                // Penutupan gagal tidak penting: sambungan akan dibuang saat skrip berakhir.
            }
        }
    }

    /** Buat objek PHPMailer sekali, lalu pakai ulang. @throws Exception bila belum dikonfigurasi */
    private function siapkan(): PHPMailer
    {
        if ($this->surat !== null) {
            return $this->surat;
        }

        $akun = (string)env('GMAIL_user', self::PENGIRIM_BAWAAN);
        // Google menampilkan App Password dalam 4 kelompok dipisah spasi; spasinya tidak ikut dipakai.
        $kunci = str_replace(' ', '', (string)env('GMAIL_key', ''));

        if ($kunci === '') {
            error_log('PengirimEmail: GMAIL_key di config/.env belum diisi.');
            throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
        }

        $this->muatPhpMailer();

        $surat = new PHPMailer(true);

        // Wajib SMTP. Tanpa baris ini PHPMailer memakai mail(), yang ditolak hosting.
        $surat->isSMTP();
        $surat->Host = 'smtp.gmail.com';
        $surat->SMTPAuth = true;
        $surat->Username = $akun;
        $surat->Password = $kunci;
        $surat->SMTPKeepAlive = true;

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

        $this->surat = $surat;

        return $surat;
    }

    /**
     * Muat 3 berkas PHPMailer. Diterima dua susunan folder: berkas langsung di app/Pustaka/PHPMailer/
     * atau di app/Pustaka/PHPMailer/src/ (folder src hasil unduhan utuh).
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
                    error_log('PengirimEmail: berkas PHPMailer tidak ada: ' . $berkas);
                    throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
                }

                require_once $folder . '/' . $berkas;
            }

            return;
        }

        error_log('PengirimEmail: PHPMailer belum diunggah ke app/Pustaka/PHPMailer/.');
        throw new Exception('Pengiriman email belum dikonfigurasi. Hubungi admin RINFIS.');
    }
}
