<?php

namespace App\Services\Autentifikasi;

/**
 * Normalisasi nomor seluler Indonesia. Nomor disimpan di users.no_telepon dengan format
 * yang diketik pengguna (mis. "0812-3456-7890", "+62 812..."), jadi pencarian selalu
 * membandingkan bentuk pokok (tanpa 0 / 62 di depan, tanpa tanda baca).
 */
final class NomorTelepon
{
    /**
     * "0812-3456-7890", "+62 812 3456 7890", "628123456789" -> "81234567890".
     * Null bila isian bukan nomor seluler Indonesia (harus diawali 8 setelah kode negara / 0).
     */
    public static function pokok(string $masukan): ?string
    {
        $digit = preg_replace('/\D+/', '', $masukan);

        if ($digit === null || $digit === '') {
            return null;
        }

        if (strncmp($digit, '62', 2) === 0) {
            $digit = substr($digit, 2);
        } elseif (strncmp($digit, '0', 1) === 0) {
            $digit = substr($digit, 1);
        }

        return preg_match('/^8\d{7,11}$/', $digit) === 1 ? $digit : null;
    }

    /**
     * Bentuk yang mungkin tersimpan di database, tanpa tanda "+" (kolom dibandingkan
     * setelah REPLACE di UserRepository::daftarByTelepon).
     *
     * @return string[]
     */
    public static function variasi(string $pokok): array
    {
        return ['0' . $pokok, '62' . $pokok];
    }

    /** Bentuk internasional tanpa "+", untuk tujuan pengiriman WhatsApp. */
    public static function internasional(string $pokok): string
    {
        return '62' . $pokok;
    }
}
