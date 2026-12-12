<?php

namespace App\Services\Email;

/**
 * Kerangka tampilan email RINFIS (gaya sama dengan email kode OTP) dan pembantu mengubah teks biasa
 * menjadi HTML yang AMAN: semua teks dari pengguna / admin di-escape, tidak ada HTML mentah yang lolos.
 */
final class TemplateEmail
{
    /** Escape untuk HTML. */
    public static function h(string $teks): string
    {
        return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Teks biasa -> paragraf HTML. Baris kosong memisahkan paragraf, baris tunggal menjadi <br>.
     * Teks di-escape lebih dulu, jadi tag HTML yang diketik admin tampil apa adanya, tidak dijalankan.
     */
    public static function teksKeHtml(string $teks): string
    {
        $teks = trim(str_replace(["\r\n", "\r"], "\n", $teks));

        if ($teks === '') {
            return '';
        }

        $hasil = '';

        foreach (preg_split('/\n{2,}/', $teks) as $paragraf) {
            $hasil .= '<p style="margin:0 0 14px;line-height:1.6">' . nl2br(self::h($paragraf), false) . '</p>';
        }

        return $hasil;
    }

    /**
     * Bungkus isi (HTML yang SUDAH aman) dengan kepala RINFIS, judul, dan kaki email.
     *
     * @param string $judul     judul di dalam email (di-escape di sini)
     * @param string $isiHtml   isi; pemanggil bertanggung jawab atas escape-nya (pakai h() / teksKeHtml())
     * @param string $catatanKaki teks kecil di bawah (di-escape di sini)
     */
    public static function bungkus(string $judul, string $isiHtml, string $catatanKaki = ''): string
    {
        $kaki = $catatanKaki !== ''
            ? '<p style="margin:16px 0 0;color:#64748b;font-size:13px;line-height:1.5">' . self::h($catatanKaki) . '</p>'
            : '';

        return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:0 auto;padding:24px;color:#1e293b">'
            . '<h2 style="margin:0 0 4px;color:#4f46e5">RINFIS</h2>'
            . '<h3 style="margin:0 0 16px;font-size:17px;color:#0f172a">' . self::h($judul) . '</h3>'
            . $isiHtml
            . $kaki
            . '</div>';
    }

    /**
     * Tabel dua kolom (label, nilai) untuk rincian perubahan. Label dan nilai di-escape di sini.
     *
     * @param array<int, array{0:string, 1:string}> $baris
     */
    public static function tabel(array $baris): string
    {
        $html = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 16px;font-size:14px">';

        foreach ($baris as $b) {
            $html .= '<tr>'
                . '<td style="padding:8px 12px;background:#f1f5f9;border:1px solid #e2e8f0;width:38%;vertical-align:top;font-weight:bold">' . self::h($b[0]) . '</td>'
                . '<td style="padding:8px 12px;border:1px solid #e2e8f0;vertical-align:top">' . nl2br(self::h($b[1]), false) . '</td>'
                . '</tr>';
        }

        return $html . '</table>';
    }
}
