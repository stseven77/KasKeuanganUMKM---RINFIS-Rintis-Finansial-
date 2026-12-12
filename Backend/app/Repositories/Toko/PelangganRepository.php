<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Akses data tabel pelanggan (entitas pelanggan per toko; baru pada normalisasi 10-12-2026).
 * Hanya SQL; aturan bisnis (normalisasi telepon, dedup, kode member, poin) ada di Services/Toko/PelangganService.
 *
 * Kolom: id, toko_id, jenis ('umum' | 'member'), nama, nomor_telepon (unik per toko; NULL boleh banyak),
 * kode_member (unik global), tanggal_daftar, poin, dibuat_pada.
 *
 * Catatan PDO: ATTR_EMULATE_PREPARES = false, jadi setiap placeholder bernama harus unik per query.
 */
class PelangganRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Satu pelanggan milik toko (null bila bukan milik toko itu). $kunci = FOR UPDATE. */
    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, jenis, nama, nomor_telepon, kode_member, tanggal_daftar, poin
             FROM pelanggan WHERE id = :id AND toko_id = :toko_id LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Pelanggan toko dengan nomor telepon ini (nomor sudah dinormalisasi). $kunci = FOR UPDATE. */
    public function cariByTelepon(int $tokoId, string $telepon, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, jenis, nama, nomor_telepon, kode_member, tanggal_daftar, poin
             FROM pelanggan WHERE toko_id = :toko_id AND nomor_telepon = :telepon LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':toko_id' => $tokoId, ':telepon' => $telepon]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Tambah pelanggan biasa (jenis 'umum'). Melempar PDOException SQLSTATE 23000 bila nomor sudah ada di toko itu. */
    public function tambahUmum(int $tokoId, string $nama, ?string $telepon): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO pelanggan (toko_id, jenis, nama, nomor_telepon)
            VALUES (:toko_id, 'umum', :nama, :telepon)
        ");
        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama, ':telepon' => $telepon]);

        return (int)$this->pdo->lastInsertId();
    }

    public function kodeMemberAda(string $kode): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM pelanggan WHERE kode_member = :kode LIMIT 1');
        $stmt->execute([':kode' => $kode]);

        return (bool)$stmt->fetchColumn();
    }

    /** Ubah pelanggan 'umum' menjadi member. Mengembalikan jumlah baris yang berubah (0 bila syarat tidak terpenuhi). */
    public function jadikanMember(int $id, int $tokoId, string $kode): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE pelanggan
            SET jenis = 'member', kode_member = :kode, tanggal_daftar = CURDATE()
            WHERE id = :id AND toko_id = :toko_id AND jenis = 'umum'
        ");
        $stmt->execute([':kode' => $kode, ':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    /** Tambah poin member. Hanya baris member milik toko itu yang berubah. */
    public function tambahPoin(int $id, int $tokoId, int $poin): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE pelanggan SET poin = poin + :poin
            WHERE id = :id AND toko_id = :toko_id AND jenis = 'member'
        ");
        $stmt->execute([':poin' => $poin, ':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    /** Kurangi poin member, tidak pernah di bawah 0. */
    public function kurangiPoin(int $id, int $tokoId, int $poin): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE pelanggan SET poin = GREATEST(0, poin - :poin)
            WHERE id = :id AND toko_id = :toko_id AND jenis = 'member'
        ");
        $stmt->execute([':poin' => $poin, ':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }
}
