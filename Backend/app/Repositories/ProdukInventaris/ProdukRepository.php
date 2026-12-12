<?php

namespace App\Repositories\ProdukInventaris;

use PDO;

/**
 * Akses data tabel produk. Hanya SQL; aturan bisnis ada di ProdukService.
 */
class ProdukRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Cari produk milik toko. $kunci = true memakai FOR UPDATE (harus di dalam transaksi). */
    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM produk
            WHERE id = :id
              AND toko_id = :toko_id
            LIMIT 1
            " . ($kunci ? 'FOR UPDATE' : '') . "
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @param array $d toko_id, kategori_id, bahan_baku_id, nama_produk, harga_jual, stok,
     *                 foto_produk, deskripsi, satuan, mode_stok
     */
    public function tambah(array $d): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO produk
            (
                toko_id,
                kategori_id,
                bahan_baku_id,
                nama_produk,
                harga_jual,
                stok,
                foto_produk,
                deskripsi,
                satuan,
                mode_stok,
                aktif
            )
            VALUES
            (
                :toko_id,
                :kategori_id,
                :bahan_baku_id,
                :nama_produk,
                :harga_jual,
                :stok,
                :foto_produk,
                :deskripsi,
                :satuan,
                :mode_stok,
                1
            )
        ");

        $stmt->execute([
            ':toko_id' => $d['toko_id'],
            ':kategori_id' => $d['kategori_id'],
            ':bahan_baku_id' => $d['bahan_baku_id'],
            ':nama_produk' => $d['nama_produk'],
            ':harga_jual' => $d['harga_jual'],
            ':stok' => $d['stok'],
            ':foto_produk' => $d['foto_produk'],
            ':deskripsi' => $d['deskripsi'],
            ':satuan' => $d['satuan'],
            ':mode_stok' => $d['mode_stok']
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Perbarui produk. $d: kategori_id, bahan_baku_id, nama_produk, harga_jual, deskripsi,
     * satuan, mode_stok, aktif. $fotoBaru (bila ada) menggantikan foto lama; $stok (bila
     * tidak null) menimpa produk.stok.
     */
    /** K9: nama_produk dan harga_jual sengaja tidak ikut di-UPDATE (tidak bisa diubah setelah produk dibuat). */
    public function perbarui(int $id, int $tokoId, array $d, ?string $fotoBaru = null, ?int $stok = null): void
    {
        $tambahan = '';
        $params = [
            ':kategori_id' => $d['kategori_id'],
            ':bahan_baku_id' => $d['bahan_baku_id'],
            ':deskripsi' => $d['deskripsi'],
            ':satuan' => $d['satuan'],
            ':mode_stok' => $d['mode_stok'],
            ':aktif' => $d['aktif'],
            ':id' => $id,
            ':toko_id' => $tokoId
        ];

        if ($fotoBaru !== null) {
            $tambahan .= ', foto_produk = :foto_produk';
            $params[':foto_produk'] = $fotoBaru;
        }

        if ($stok !== null) {
            $tambahan .= ', stok = :stok';
            $params[':stok'] = $stok;
        }

        $stmt = $this->pdo->prepare("
            UPDATE produk
            SET
                kategori_id = :kategori_id,
                bahan_baku_id = :bahan_baku_id,
                deskripsi = :deskripsi,
                satuan = :satuan,
                mode_stok = :mode_stok,
                aktif = :aktif
                {$tambahan}
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute($params);
    }

    public function hapus(int $id, int $tokoId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM produk
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
    }

    /**
     * Produk AKTIF milik toko beserta nama kategorinya, untuk daftar menu. Isinya sama dengan
     * query daftar produk di kasir.php (query di halaman itu belum dipindah ke sini), kecuali
     * urutannya: produk tanpa kategori ditaruh paling akhir.
     *
     * Kolom stok, bahan_baku_id, dan mode_stok ikut diambil karena stok TERSEDIA dihitung
     * KetersediaanService (resep, bahan baku beresep), bukan dibaca langsung dari produk.stok.
     */
    public function daftarAktifByToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                p.id,
                p.nama_produk,
                p.harga_jual,
                p.foto_produk,
                p.deskripsi,
                p.stok,
                p.bahan_baku_id,
                p.mode_stok,
                k.nama_kategori
            FROM produk p
            LEFT JOIN kategori k
                ON k.id = p.kategori_id
            WHERE p.toko_id = :toko_id
              AND p.aktif = 1
            ORDER BY
                (k.nama_kategori IS NULL) ASC,
                k.nama_kategori ASC,
                p.nama_produk ASC
        ");

        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
