<?php

namespace App\Services\ProdukInventaris;

use PDO;

class BahanService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Siapa yang masih memakai bahan ini (hanya yang AKTIF dihitung):
     *   'produk'      : produk aktif yang memakainya sebagai komponen resep, atau menjualnya langsung (Produk Jadi)
     *   'bahan_resep' : bahan baku aktif lain yang memakainya sebagai komponen resep
     */
    public function cariPemakaianBahan(int $tokoId, int $bahanId): array
    {
        $hasil = ['produk' => [], 'bahan_resep' => []];

        $stmt = $this->pdo->prepare("
            SELECT p.nama_produk AS nama
            FROM item_resep i
            JOIN resep r
                ON r.id = i.resep_id
            JOIN produk p
                ON p.id = r.produk_id
            WHERE i.bahan_baku_id = :id
              AND p.toko_id = :toko_id
              AND p.aktif = 1

            UNION

            SELECT p.nama_produk AS nama
            FROM produk p
            WHERE p.bahan_baku_id = :id2
              AND p.toko_id = :toko_id2
              AND p.aktif = 1

            ORDER BY nama ASC
        ");
        $stmt->execute([
            ':id' => $bahanId,
            ':toko_id' => $tokoId,
            ':id2' => $bahanId,
            ':toko_id2' => $tokoId
        ]);
        $hasil['produk'] = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $this->pdo->prepare("
            SELECT DISTINCT b.nama_item AS nama
            FROM item_resep i
            JOIN resep r
                ON r.id = i.resep_id
            JOIN bahan_baku b
                ON b.id = r.bahan_baku_id
            WHERE i.bahan_baku_id = :id
              AND b.toko_id = :toko_id
              AND b.aktif = 1
            ORDER BY b.nama_item ASC
        ");
        $stmt->execute([':id' => $bahanId, ':toko_id' => $tokoId]);
        $hasil['bahan_resep'] = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return $hasil;
    }

    public static function pesanPemakaianBahan(array $pakai, string $tindakan = 'dihapus'): string
    {
        $daftar = function (array $nama): string {
            $tampil = array_slice($nama, 0, 5);
            $sisa = count($nama) - count($tampil);

            return implode(', ', $tampil) . ($sisa > 0 ? " (+{$sisa} lainnya)" : '');
        };

        $bagian = [];

        if (!empty($pakai['produk'])) {
            $bagian[] = 'dipakai produk aktif: ' . $daftar($pakai['produk']);
        }

        if (!empty($pakai['bahan_resep'])) {
            $bagian[] = 'dipakai resep bahan baku aktif: ' . $daftar($pakai['bahan_resep']);
        }

        if (!$bagian) {
            return '';
        }

        return "Tidak bisa {$tindakan}: bahan ini masih " . implode('; ', $bagian) .
            '. Ubah resepnya atau nonaktifkan produk / bahan baku tersebut dulu.';
    }
}
