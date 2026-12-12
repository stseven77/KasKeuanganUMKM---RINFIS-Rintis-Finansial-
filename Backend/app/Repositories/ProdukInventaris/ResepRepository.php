<?php

namespace App\Repositories\ProdukInventaris;

use PDO;

/**
 * Akses data resep universal (19-11-2026): tabel `resep` (satu resep untuk satu target: produk jual ATAU
 * bahan baku) dan `resep_item` (komponen bahan baku resep itu). Hanya SQL; aturan bisnis ada di ResepService.
 *
 * Target ditulis sebagai 'produk' (kolom resep.produk_id) atau 'bahan_baku' (kolom resep.bahan_baku_id).
 * Kolom target TIDAK pernah dirangkai dari input: lihat kolomTarget().
 */
class ResepRepository
{
    public const TARGET_PRODUK = 'produk';
    public const TARGET_BAHAN = 'bahan_baku';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Nama kolom target di tabel resep; null bila jenis target tidak dikenal. */
    public static function kolomTarget(string $tipe): ?string
    {
        return match ($tipe) {
            self::TARGET_PRODUK => 'produk_id',
            self::TARGET_BAHAN => 'bahan_baku_id',
            default => null
        };
    }

    /** Resep milik satu target (id, hasil_per_produksi), atau null bila target tidak punya resep. */
    public function cariByTarget(string $tipe, int $targetId, bool $kunci = false): ?array
    {
        $kolom = self::kolomTarget($tipe);

        if ($kolom === null) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT id, produk_id, bahan_baku_id, hasil_per_produksi
            FROM resep
            WHERE {$kolom} = :target
            LIMIT 1
            " . ($kunci ? 'FOR UPDATE' : '') . "
        ");

        $stmt->execute([':target' => $targetId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Buat baris resep; HANYA satu kolom target yang diisi (aturan XOR). */
    public function buat(string $tipe, int $targetId, float $hasilPerBatch): int
    {
        $kolom = self::kolomTarget($tipe);

        if ($kolom === null) {
            throw new \InvalidArgumentException('Jenis target resep tidak dikenal.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO resep ({$kolom}, hasil_per_produksi)
            VALUES (:target, :hasil)
        ");

        $stmt->execute([':target' => $targetId, ':hasil' => $hasilPerBatch]);

        return (int)$this->pdo->lastInsertId();
    }

    public function ubahHasil(int $resepId, float $hasilPerBatch): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE resep
            SET hasil_per_produksi = :hasil
            WHERE id = :id
        ");

        $stmt->execute([':hasil' => $hasilPerBatch, ':id' => $resepId]);
    }

    /** Hapus semua komponen satu resep beserta catatan konversi pemakaiannya (urutan eksplisit, tidak bergantung CASCADE). */
    public function hapusItem(int $resepId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM konversi_pemakaian_resep
            WHERE resep_item_id IN (SELECT id FROM item_resep WHERE resep_id = :id)
        ");
        $stmt->execute([':id' => $resepId]);

        $stmt = $this->pdo->prepare("DELETE FROM item_resep WHERE resep_id = :id");
        $stmt->execute([':id' => $resepId]);
    }

    /** Hapus resep sebuah target (komponen + konversi ikut). Tidak menyentuh produk / bahan baku / stok. */
    public function hapusByTarget(string $tipe, int $targetId): void
    {
        $resep = $this->cariByTarget($tipe, $targetId);

        if (!$resep) {
            return;
        }

        $this->hapusItem((int)$resep['id']);

        $stmt = $this->pdo->prepare("DELETE FROM resep WHERE id = :id");
        $stmt->execute([':id' => (int)$resep['id']]);
    }

    public function tambahItem(int $resepId, int $bahanId, float $jumlah): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO item_resep (resep_id, bahan_baku_id, jumlah_pakai)
            VALUES (:resep_id, :bahan_id, :jumlah)
        ");

        $stmt->execute([
            ':resep_id' => $resepId,
            ':bahan_id' => $bahanId,
            ':jumlah' => $jumlah
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Satu catatan konversi pemakaian untuk satu komponen (item_resep). Hanya aturan konversi dan jumlahnya yang disimpan:
     * satuan konversi = konversi_bahan_baku.satuan_tujuan, satuan dasar = bahan_baku.satuan, jumlah dasar = item_resep.jumlah_pakai
     * (kolom satuan_konversi, jumlah_dasar, satuan_dasar sudah dibuang pada normalisasi 02-12-2026; dibaca ulang lewat JOIN).
     */
    public function tambahPemakaianKonversi(int $itemId, array $k): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO konversi_pemakaian_resep
                (resep_item_id, bahan_baku_konversi_id, jumlah_konversi)
            VALUES
                (:item, :konversi, :jumlah_konversi)
        ");

        $stmt->execute([
            ':item' => $itemId,
            ':konversi' => $k['bahan_baku_konversi_id'],
            ':jumlah_konversi' => $k['jumlah_konversi']
        ]);
    }

    /** Id komponen resep sebuah BAHAN BAKU (kosong bila bahan itu tidak punya resep). Dipakai penelusuran siklus. */
    public function komponenIdsBahan(int $bahanId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT i.bahan_baku_id
            FROM resep r
            JOIN item_resep i ON i.resep_id = r.id
            WHERE r.bahan_baku_id = :id
        ");

        $stmt->execute([':id' => $bahanId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Komponen resep sebuah produk: bahan_baku_id, jumlah_pakai (urut input). */
    public function itemProduk(int $produkId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT i.bahan_baku_id, i.jumlah_pakai
            FROM resep r
            JOIN item_resep i ON i.resep_id = r.id
            WHERE r.produk_id = :id
            ORDER BY i.id ASC
        ");

        $stmt->execute([':id' => $produkId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
