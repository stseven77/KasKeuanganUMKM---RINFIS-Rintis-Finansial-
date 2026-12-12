<?php

namespace App\Services\ProdukInventaris;

/**
 * Hitungan satuan & format angka (tanpa database): daftar satuan resep, normalisasi, faktor
 * konversi gram/kg dan ml/liter, konversi resep, dan format jumlah.
 */
class SatuanService
{
    public static function satuanResepList(): array
    {
        return [
            'gram' => 'Gram',
            'kg' => 'Kilogram',
            'ml' => 'Mililiter',
            'liter' => 'Liter',
            'pcs' => 'Pcs',
            'butir' => 'Butir',
            'buah' => 'Buah',
            'lembar' => 'Lembar',
            'batang' => 'Batang',
            'ikat' => 'Ikat',
            'potong' => 'Potong',
            'iris' => 'Iris',
            'sendok_teh' => 'Sendok Teh',
            'sendok_makan' => 'Sendok Makan',
            'sendok_nasi' => 'Sendok Nasi',
            'sendok_sayur' => 'Sendok Sayur',
            'gelas' => 'Gelas',
            'cangkir' => 'Cangkir',
            'pinch' => 'Sejumput'
        ];
    }

    public static function normalisasiSatuan(string $satuan): string
    {
        $satuan = strtolower(trim($satuan));

        $map = [
            'g' => 'gram',
            'gr' => 'gram',
            'gram' => 'gram',
            'kg' => 'kg',
            'kilogram' => 'kg',
            'ml' => 'ml',
            'mililiter' => 'ml',
            'l' => 'liter',
            'liter' => 'liter',
            'pcs' => 'pcs',
            'pc' => 'pcs',
            'buah' => 'buah',
            'butir' => 'butir',
            'lembar' => 'lembar',
            'batang' => 'batang',
            'ikat' => 'ikat',
            'potong' => 'potong',
            'iris' => 'iris',
            'sendok_teh' => 'sendok_teh',
            'sendok_makan' => 'sendok_makan',
            'sendok_nasi' => 'sendok_nasi',
            'sendok_sayur' => 'sendok_sayur',
            'gelas' => 'gelas',
            'cangkir' => 'cangkir',
            'pinch' => 'pinch'
        ];

        return $map[$satuan] ?? $satuan;
    }

    public static function faktorSatuan(string $satuan): ?float
    {
        return match (self::normalisasiSatuan($satuan)) {
            'gram' => 1,
            'kg' => 1000,
            'ml' => 1,
            'liter' => 1000,
            default => null
        };
    }

    public static function hitungKonversiResep(float $jumlah, string $satuanResep, string $satuanStok): ?float
    {
        $satuanResep = self::normalisasiSatuan($satuanResep);
        $satuanStok = self::normalisasiSatuan($satuanStok);

        if ($jumlah <= 0) {
            return null;
        }

        if ($satuanResep === $satuanStok) {
            return $jumlah;
        }

        $faktorResep = self::faktorSatuan($satuanResep);
        $faktorStok = self::faktorSatuan($satuanStok);

        if ($faktorResep !== null && $faktorStok !== null) {
            return ($jumlah * $faktorResep) / $faktorStok;
        }

        return null;
    }

    public static function formatJumlah(float $jumlah): string
    {
        return rtrim(
            rtrim(
                number_format($jumlah, 4, '.', ''),
                '0'
            ),
            '.'
        );
    }

    public static function hitungDariKonversiBahan(float $jumlahKonversi, float $jumlahAsal, float $jumlahTujuan): ?float
    {
        if (
            $jumlahKonversi <= 0 ||
            $jumlahAsal <= 0 ||
            $jumlahTujuan <= 0
        ) {
            return null;
        }

        return ($jumlahKonversi * $jumlahAsal) / $jumlahTujuan;
    }
}
