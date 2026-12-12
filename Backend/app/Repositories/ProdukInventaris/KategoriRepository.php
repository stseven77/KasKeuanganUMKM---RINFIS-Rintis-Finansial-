<?php

namespace App\Repositories\ProdukInventaris;

use PDO;

class KategoriRepository
{
    private PDO $pdo;
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function milikToko(int $id, int $tokoId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM kategori
            WHERE id = :id
              AND toko_id = :toko_id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return (bool)$stmt->fetch();
    }

    public function namaAda(int $tokoId, string $nama): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM kategori
            WHERE toko_id = :toko_id
              AND LOWER(nama_kategori) = LOWER(:nama)
            LIMIT 1
        ");

        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama]);

        return (bool)$stmt->fetch();
    }

    public function cari(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_kategori
            FROM kategori
            WHERE id = :id
              AND toko_id = :toko_id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function namaAdaSelain(int $tokoId, string $nama, int $kecualiId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM kategori
            WHERE toko_id = :toko_id
              AND LOWER(nama_kategori) = LOWER(:nama)
              AND id <> :kecuali
            LIMIT 1
        ");

        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama, ':kecuali' => $kecualiId]);

        return (bool)$stmt->fetch();
    }

    /** Kolom ikon dan warna sudah dibuang dari tabel kategori (normalisasi 02-12-2026): kategori hanya punya nama. */
    public function tambah(int $tokoId, string $nama): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO kategori (toko_id, nama_kategori)
            VALUES (:toko_id, :nama)
        ");

        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama]);

        return (int)$this->pdo->lastInsertId();
    }

    public function perbarui(int $id, int $tokoId, string $nama): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE kategori
            SET nama_kategori = :nama
            WHERE id = :id
              AND toko_id = :toko_id
        ");

        $stmt->execute([':nama' => $nama, ':id' => $id, ':toko_id' => $tokoId]);
    }

    public function hapus(int $id, int $tokoId): int
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM kategori
            WHERE
                id = :id
                AND toko_id = :toko_id
        ");

        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }
}
