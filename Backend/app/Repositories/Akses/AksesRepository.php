<?php

namespace App\Repositories\Akses;

use PDO;

/**
 * Akses data katalog fitur (fitur, dulu akses_halaman) dan hak akses fitur per pengguna (pengguna_fitur, dulu user_akses_halaman).
 * Kolom urutan dan aktif sudah dibuang dari fitur (02-12-2026): urutan tampil = urutan id (urutan baris katalog).
 */
class AksesRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Fitur untuk daftar centang admin, urut tampil (urutan id).
     *
     * @return array<int, array{id:int, nama_fitur:string, path_berkas:string, kategori:string}>
     */
    public function katalogAktif(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, nama_fitur, path_berkas, kategori
             FROM fitur
             ORDER BY id ASC'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nama berkas (path_berkas) fitur yang diizinkan untuk $userId. @return string[] */
    public function berkasUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.path_berkas
             FROM pengguna_fitur pf
             JOIN fitur f ON f.id = pf.fitur_id
             WHERE pf.pengguna_id = ?'
        );
        $stmt->execute([$userId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * ID halaman yang diizinkan untuk BANYAK user sekaligus (daftar Data Pengguna).
     *
     * @param int[] $userIds
     * @return array<int, int[]> kunci = pengguna_id; pengguna tanpa baris tidak ada di hasil
     */
    public function idHalamanBanyakUser(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $this->pdo->prepare("SELECT pengguna_id, fitur_id FROM pengguna_fitur WHERE pengguna_id IN ($in)");
        $stmt->execute(array_values($userIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['pengguna_id']][] = (int)$r['fitur_id'];
        }

        return $hasil;
    }

    /**
     * Ganti seluruh halaman yang diizinkan untuk $userId dengan $idHalaman. Pemanggil membuka
     * transaksi database; hanya id yang ada di katalog yang diterima.
     *
     * @param int[] $idHalaman
     */
    public function gantiHalamanUser(int $userId, array $idHalaman): void
    {
        $hapus = $this->pdo->prepare('DELETE FROM pengguna_fitur WHERE pengguna_id = ?');
        $hapus->execute([$userId]);

        if (!$idHalaman) {
            return;
        }

        $sah = array_map(static fn(array $h): int => (int)$h['id'], $this->katalogAktif());
        $tambah = $this->pdo->prepare('INSERT INTO pengguna_fitur (pengguna_id, fitur_id) VALUES (?, ?)');

        foreach (array_unique(array_map('intval', $idHalaman)) as $id) {
            if (in_array($id, $sah, true)) {
                $tambah->execute([$userId, $id]);
            }
        }
    }

    /**
     * Nama berkas (path_berkas) fitur yang diizinkan untuk BANYAK pengguna sekaligus (daftar Staf).
     *
     * @param int[] $userIds
     * @return array<int, string[]> kunci = pengguna_id; pengguna tanpa baris tidak ada di hasil
     */
    public function berkasBanyakUser(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT pf.pengguna_id, f.path_berkas
             FROM pengguna_fitur pf
             JOIN fitur f ON f.id = pf.fitur_id
             WHERE pf.pengguna_id IN ($in)
             ORDER BY f.id ASC"
        );
        $stmt->execute(array_values($userIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['pengguna_id']][] = (string)$r['path_berkas'];
        }

        return $hasil;
    }

    /**
     * Ganti seluruh fitur yang diizinkan untuk $userId dengan fitur bernama berkas $berkas (mis. 'kasir.php').
     * Daftar kosong = hapus semua (kembali ke halaman bawaan peran). Berkas yang tidak ada di katalog dilewati.
     * Pemanggil membuka transaksi database.
     *
     * @param string[] $berkas
     */
    public function gantiBerkasUser(int $userId, array $berkas): void
    {
        $peta = [];

        foreach ($this->katalogAktif() as $h) {
            $peta[(string)$h['path_berkas']] = (int)$h['id'];
        }

        $id = [];

        foreach (array_unique(array_map('strval', $berkas)) as $b) {
            if (isset($peta[$b])) {
                $id[] = $peta[$b];
            }
        }

        $this->gantiHalamanUser($userId, $id);
    }
}
