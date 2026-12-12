<?php

namespace App\Repositories\ProdukInventaris;

use PDO;

class KonversiBahanRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function cariByTujuan(int $bahanId, string $satuanTujuan): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM konversi_bahan_baku
            WHERE bahan_baku_id = :bahan_baku_id
              AND LOWER(satuan_tujuan) = LOWER(:satuan_tujuan)
            ORDER BY id ASC
            LIMIT 1
        ");

        $stmt->execute([
            ':bahan_baku_id' => $bahanId,
            ':satuan_tujuan' => $satuanTujuan
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function cari(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, bahan_baku_id, satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan
            FROM konversi_bahan_baku
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function tambah(int $bahanId, string $satuanAsal, string $satuanTujuan, float $jumlahAsal, float $jumlahTujuan): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO konversi_bahan_baku
            (bahan_baku_id, satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan)
            VALUES
            (:bahan_baku_id, :satuan_asal, :satuan_tujuan, :jumlah_asal, :jumlah_tujuan)
        ");

        $stmt->execute([
            ':bahan_baku_id' => $bahanId,
            ':satuan_asal' => $satuanAsal,
            ':satuan_tujuan' => $satuanTujuan,
            ':jumlah_asal' => $jumlahAsal,
            ':jumlah_tujuan' => $jumlahTujuan
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function bentrokTujuan(int $bahanId, string $satuanTujuan, int $kecualiId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM konversi_bahan_baku
            WHERE bahan_baku_id = :bahan_baku_id
              AND satuan_tujuan = :satuan_tujuan
              AND id <> :id
            LIMIT 1
        ");

        $stmt->execute([
            ':bahan_baku_id' => $bahanId,
            ':satuan_tujuan' => $satuanTujuan,
            ':id' => $kecualiId
        ]);

        return (bool)$stmt->fetch();
    }

    public function cariMilikToko(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                bkc.id,
                bkc.bahan_baku_id,
                bb.satuan
            FROM konversi_bahan_baku bkc
            INNER JOIN bahan_baku bb
                ON bb.id = bkc.bahan_baku_id
            WHERE bkc.id = :id
              AND bb.toko_id = :toko_id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function perbaruiLengkap(int $id, string $satuanAsal, string $satuanTujuan, float $jumlahAsal, float $jumlahTujuan): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE konversi_bahan_baku
            SET
                satuan_asal = :satuan_asal,
                satuan_tujuan = :satuan_tujuan,
                jumlah_asal = :jumlah_asal,
                jumlah_tujuan = :jumlah_tujuan
            WHERE id = :id
        ");

        $stmt->execute([
            ':satuan_asal' => $satuanAsal,
            ':satuan_tujuan' => $satuanTujuan,
            ':jumlah_asal' => $jumlahAsal,
            ':jumlah_tujuan' => $jumlahTujuan,
            ':id' => $id
        ]);
    }

    public function hapusMilikToko(int $id, int $tokoId): int
    {
        $stmt = $this->pdo->prepare("
            DELETE bkc
            FROM konversi_bahan_baku bkc
            INNER JOIN bahan_baku bb
                ON bb.id = bkc.bahan_baku_id
            WHERE bkc.id = :id
              AND bb.toko_id = :toko_id
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    public function perbarui(int $id, string $satuanAsal, float $jumlahAsal, float $jumlahTujuan): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE konversi_bahan_baku
            SET satuan_asal = :satuan_asal,
                jumlah_asal = :jumlah_asal,
                jumlah_tujuan = :jumlah_tujuan
            WHERE id = :id
        ");

        $stmt->execute([
            ':satuan_asal' => $satuanAsal,
            ':jumlah_asal' => $jumlahAsal,
            ':jumlah_tujuan' => $jumlahTujuan,
            ':id' => $id
        ]);
    }
}
