<?php

namespace App\Repositories\ProdukInventaris;

use PDO;

class BahanBakuRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_item, stok, satuan, aktif
            FROM bahan_baku
            WHERE id = :id
              AND toko_id = :toko_id
            LIMIT 1
            " . ($kunci ? 'FOR UPDATE' : '') . "
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Bahan baku milik toko yang masih aktif (jenis bahan sudah tidak dibedakan sejak 19-11-2026). */
    public function cariAktif(int $id, int $tokoId): ?array
    {
        $row = $this->cari($id, $tokoId);

        if (!$row || (int)$row['aktif'] !== 1) {
            return null;
        }

        return $row;
    }

    public function namaAda(int $tokoId, string $nama, int $kecualiId = 0, bool $hanyaAktif = false): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM bahan_baku
            WHERE toko_id = :toko_id
              AND LOWER(nama_item) = LOWER(:nama)
              AND id <> :kecuali
              " . ($hanyaAktif ? 'AND aktif = 1' : '') . "
            LIMIT 1
        ");

        $stmt->execute([
            ':toko_id' => $tokoId,
            ':nama' => $nama,
            ':kecuali' => $kecualiId
        ]);

        return (bool)$stmt->fetch();
    }

    public function tambah(int $tokoId, string $nama, float $stok, string $satuan, int $aktif = 1): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO bahan_baku (toko_id, nama_item, stok, satuan, aktif)
            VALUES (:toko_id, :nama, :stok, :satuan, :aktif)
        ");

        $stmt->execute([
            ':toko_id' => $tokoId,
            ':nama' => $nama,
            ':stok' => $stok,
            ':satuan' => $satuan,
            ':aktif' => $aktif
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function perbarui(int $id, int $tokoId, string $nama, float $stok, string $satuan, int $aktif): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE bahan_baku
            SET
                nama_item = :nama,
                stok      = :stok,
                satuan    = :satuan,
                aktif     = :aktif
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute([
            ':nama' => $nama,
            ':stok' => $stok,
            ':satuan' => $satuan,
            ':aktif' => $aktif,
            ':id' => $id,
            ':toko_id' => $tokoId
        ]);
    }

    public function setStok(int $id, int $tokoId, float $stok): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE bahan_baku
            SET stok = :stok
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute([':stok' => $stok, ':id' => $id, ':toko_id' => $tokoId]);
    }

    public function nonaktifkanDanKosongkan(int $id, int $tokoId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE bahan_baku
            SET
                aktif = 0,
                stok = 0
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
    }
}
