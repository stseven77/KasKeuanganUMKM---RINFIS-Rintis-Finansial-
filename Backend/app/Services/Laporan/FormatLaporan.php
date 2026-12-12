<?php

namespace App\Services\Laporan;

/**
 * Pemformat angka dan tanggal untuk laporan PDF / Excel. Murni string: tidak memakai zona waktu PHP (tanggal dari database
 * dipotong apa adanya), sehingga yang tercetak sama dengan yang tampil di halaman riwayat.
 */
final class FormatLaporan
{
    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** 1234567.5 -> "1.234.568" (rupiah, tanpa desimal); negatif diawali "-". */
    public static function uang(float $n): string
    {
        return ($n < 0 ? '-' : '') . number_format(abs($n), 0, ',', '.');
    }

    /** 12.5 -> "12,5"; 12 -> "12"; 0.125 -> "0,13" (paling banyak 2 desimal, nol di belakang dibuang). */
    public static function angka(float $n): string
    {
        $teks = number_format($n, 2, ',', '.');

        if (strpos($teks, ',') !== false) {
            $teks = rtrim(rtrim($teks, '0'), ',');
        }

        return $teks === '-0' ? '0' : $teks;
    }

    /** "2026-11-18" atau "2026-11-18 14:05:33" -> "18/11/2026". Kosong / tidak sah -> "-". */
    public static function tanggal(?string $nilai): string
    {
        if ($nilai === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $nilai, $m)) {
            return '-';
        }

        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }

    /** "2026-11-18 14:05:33" -> "18/11/2026 14:05". Tanpa jam -> hanya tanggal. */
    public static function tanggalWaktu(?string $nilai): string
    {
        if ($nilai === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $nilai, $m)) {
            return '-';
        }

        return $m[3] . '/' . $m[2] . '/' . $m[1] . (isset($m[4]) ? ' ' . $m[4] . ':' . $m[5] : '');
    }

    /** "2026-11-18" -> "18 Nov 2026" (untuk judul / periode). */
    public static function tanggalPanjang(string $ymd): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m)) {
            return $ymd;
        }

        return (int)$m[3] . ' ' . self::BULAN[(int)$m[2] - 1] . ' ' . $m[1];
    }

    /**
     * Nomor seri tanggal Excel ("2026-11-18 14:05:33" -> 46344.58...). Hari sejak 1899-12-30 ditambah pecahan hari;
     * dihitung dari komponen tanggal sebagai UTC (bebas zona waktu server). Tidak sah -> null.
     */
    public static function serialExcel(?string $nilai): ?float
    {
        if ($nilai === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $nilai, $m)) {
            return null;
        }

        if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }

        $detik = gmmktime((int)($m[4] ?? 0), (int)($m[5] ?? 0), (int)($m[6] ?? 0), (int)$m[2], (int)$m[3], (int)$m[1]);

        return $detik / 86400 + 25569;
    }

    /** Teks sel menurut tipe kolom: teks | uang | angka | tanggal | tanggalwaktu. Kosong -> "". */
    public static function sel($nilai, string $tipe): string
    {
        if ($nilai === null || $nilai === '') {
            return '';
        }

        switch ($tipe) {
            case 'uang':
                return self::uang((float)$nilai);
            case 'angka':
                return self::angka((float)$nilai);
            case 'tanggal':
                return self::tanggal((string)$nilai);
            case 'tanggalwaktu':
                return self::tanggalWaktu((string)$nilai);
            default:
                return (string)$nilai;
        }
    }
}
