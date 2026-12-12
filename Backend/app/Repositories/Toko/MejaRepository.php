<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Akses data tabel meja (meja per toko; baru pada normalisasi 02-12-2026). Hanya SQL; aturan bisnis ada di Services/Toko/MejaService.
 *
 * Kolom: id, toko_id, nama_meja (unik per toko), kapasitas (NULL = tidak diisi), aktif, dibuat_pada.
 * pemesanan.meja_id menunjuk ke sini (ON DELETE SET NULL): menghapus meja tidak menghapus pesanannya, hanya melepas tautannya.
 */
class MejaRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Apakah tabel meja sudah ada (migrasi normalisasi). */
    public function skemaSiap(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM meja LIMIT 1')->fetchAll();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Semua meja satu toko (urut nama alami: "Meja 2" sebelum "Meja 10"), beserta jumlah pesanan yang pernah memakainya.
     *
     * @return array<int, array{id:int, toko_id:int, nama_meja:string, kapasitas:?int, aktif:int, jumlah_pesanan:int}>
     */
    public function daftar(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.toko_id, m.nama_meja, m.kapasitas, m.aktif,
                    (SELECT COUNT(*) FROM pemesanan p WHERE p.meja_id = m.id) AS jumlah_pesanan
             FROM meja m
             WHERE m.toko_id = :toko_id
             ORDER BY CHAR_LENGTH(m.nama_meja) ASC, m.nama_meja ASC, m.id ASC'
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cari(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, toko_id, nama_meja, kapasitas, aktif FROM meja WHERE id = :id AND toko_id = :toko_id LIMIT 1');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Id meja milik toko dengan nama ini (tanpa membedakan huruf besar / kecil), $kecuali = id yang dikecualikan (saat ubah). */
    public function idByNama(int $tokoId, string $nama, int $kecuali = 0): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM meja WHERE toko_id = :toko_id AND LOWER(nama_meja) = LOWER(:nama) AND id <> :kecuali LIMIT 1');
        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama, ':kecuali' => $kecuali]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    public function jumlah(int $tokoId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM meja WHERE toko_id = :toko_id');
        $stmt->execute([':toko_id' => $tokoId]);

        return (int)$stmt->fetchColumn();
    }

    public function tambah(int $tokoId, string $nama, ?int $kapasitas): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO meja (toko_id, nama_meja, kapasitas, aktif) VALUES (:toko_id, :nama, :kapasitas, 1)');
        $stmt->bindValue(':toko_id', $tokoId, PDO::PARAM_INT);
        $stmt->bindValue(':nama', $nama);
        $stmt->bindValue(':kapasitas', $kapasitas, $kapasitas === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();

        return (int)$this->pdo->lastInsertId();
    }

    public function perbarui(int $id, int $tokoId, string $nama, ?int $kapasitas, bool $aktif): void
    {
        $stmt = $this->pdo->prepare('UPDATE meja SET nama_meja = :nama, kapasitas = :kapasitas, aktif = :aktif WHERE id = :id AND toko_id = :toko_id');
        $stmt->bindValue(':nama', $nama);
        $stmt->bindValue(':kapasitas', $kapasitas, $kapasitas === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':aktif', $aktif ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':toko_id', $tokoId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function hapus(int $id, int $tokoId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM meja WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }
}
