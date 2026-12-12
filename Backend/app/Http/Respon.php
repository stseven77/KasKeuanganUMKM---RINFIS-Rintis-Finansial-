<?php

namespace App\Http;

/**
 * Keluaran HTTP yang dipakai Controller. Semuanya mengakhiri permintaan (exit).
 */
class Respon
{
    /** Kirim JSON (UTF-8) lalu akhiri permintaan. */
    public static function json(array $data): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Alihkan browser ke $url lalu akhiri permintaan ($kode 303 = jawaban atas POST, jadi dibuka dengan GET). */
    public static function alihkan(string $url, int $kode = 302): void
    {
        header('Location: ' . $url, true, $kode);
        exit;
    }

    /**
     * Alihkan ke $halaman membawa pesan hasil dalam format baku semua halaman:
     * ?status=success|error&msg=<pesan>. Halaman membaca keduanya untuk menampilkan pesan.
     */
    public static function alihkanDenganPesan(string $halaman, string $status, string $pesan, int $kode = 302): void
    {
        $sambung = strpos($halaman, '?') === false ? '?' : '&';

        self::alihkan($halaman . $sambung . 'status=' . $status . '&msg=' . urlencode($pesan), $kode);
    }
}
