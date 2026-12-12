<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Akses data tabel toko.
 */
class TokoRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Tambah toko utama (aktif) milik sebuah PERUSAHAAN (sejak 23-11-2026; sebelumnya milik seorang user). */
    public function tambahUtama(
        int $perusahaanId,
        string $nama,
        string $alamat,
        string $jamBuka,
        string $jamTutup,
        string $telepon
    ): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO toko (perusahaan_id, nama_toko, tipe, status_operasional, alamat, jam_buka, jam_tutup, telepon)
             VALUES (?, ?, 'utama', 'aktif', ?, ?, ?, ?)"
        );
        $stmt->execute([$perusahaanId, $nama, $alamat, $jamBuka, $jamTutup, $telepon]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Tambah toko aktif milik sebuah perusahaan dengan tipe tertentu ('utama' | 'cabang'). */
    public function tambah(
        int $perusahaanId,
        string $nama,
        string $tipe,
        string $alamat,
        string $telepon,
        string $jamBuka,
        string $jamTutup
    ): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO toko (perusahaan_id, nama_toko, tipe, status_operasional, alamat, telepon, jam_buka, jam_tutup)
             VALUES (?, ?, ?, 'aktif', ?, ?, ?, ?)"
        );
        $stmt->execute([$perusahaanId, $nama, $tipe, $alamat, $telepon, $jamBuka, $jamTutup]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Ubah data toko. Pemeriksaan siapa yang boleh mengubah dilakukan pemanggil (AksesService). */
    public function perbarui(
        int $id,
        string $nama,
        string $alamat,
        string $telepon,
        string $jamBuka,
        string $jamTutup,
        string $statusOperasional
    ): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE toko
             SET nama_toko = :nama_toko, alamat = :alamat, telepon = :telepon,
                 jam_buka = :jam_buka, jam_tutup = :jam_tutup, status_operasional = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':nama_toko' => $nama,
            ':alamat' => $alamat,
            ':telepon' => $telepon,
            ':jam_buka' => $jamBuka,
            ':jam_tutup' => $jamTutup,
            ':status' => $statusOperasional,
            ':id' => $id
        ]);
    }

    /**
     * Data toko yang boleh dilihat PELANGGAN (halaman publik QR Order, tanpa login):
     * hanya nama, status operasional, dan jam buka / tutup. Sengaja tidak mengambil alamat,
     * telepon, maupun pemilik toko. Menyembunyikan toko nonaktif adalah keputusan pemanggil
     * (MenuPublikService), bukan query ini.
     */
    /** Data toko untuk struk: nama, alamat, telepon, dan perusahaannya (sumber logo). */
    public function untukStruk(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_toko, alamat, telepon, perusahaan_id FROM toko WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function cariPublik(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_toko, status_operasional, jam_buka, jam_tutup
             FROM toko
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /* ================================================================
       MULTI CABANG (halaman-multicabang/multicabang.php)
       ================================================================ */

    /** Semua toko milik sebuah perusahaan (owner utama / penjaga pusat), toko utama lebih dulu. */
    public function milikPerusahaan(int $perusahaanId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_toko, tipe, status_operasional, alamat, jam_buka, jam_tutup, telepon, dibuat_pada
             FROM toko
             WHERE perusahaan_id = :p
             ORDER BY tipe ASC, id ASC'
        );
        $stmt->execute([':p' => $perusahaanId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Omzet dan jumlah transaksi HARI INI (tanggal server MySQL) per toko.
     *
     * @param int[] $tokoIds
     * @return array<int, array{omzet: float, transaksi: int}> kunci = toko_id; toko tanpa transaksi tidak ada
     */
    public function omzetHariIni(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($tokoIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT p.toko_id, COALESCE(SUM(t.total_belanja), 0) AS omzet, COUNT(*) AS jumlah
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id IN ($in) AND DATE(t.tanggal_transaksi) = CURDATE()
             GROUP BY p.toko_id"
        );
        $stmt->execute(array_values($tokoIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = ['omzet' => (float)$r['omzet'], 'transaksi' => (int)$r['jumlah']];
        }

        return $hasil;
    }

    /**
     * Kesehatan stok per toko: dari bahan baku aktif, berapa yang stoknya masih di atas 0.
     *
     * @param int[] $tokoIds
     * @return array<int, array{total: int, aman: int}> kunci = toko_id
     */
    public function stokAman(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($tokoIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT toko_id, COUNT(*) AS total, SUM(CASE WHEN stok > 0 THEN 1 ELSE 0 END) AS aman
             FROM bahan_baku
             WHERE toko_id IN ($in) AND aktif = 1
             GROUP BY toko_id"
        );
        $stmt->execute(array_values($tokoIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = ['total' => (int)$r['total'], 'aman' => (int)$r['aman']];
        }

        return $hasil;
    }

    /**
     * Jumlah staf yang ditugaskan di tiap toko.
     *
     * @param int[] $tokoIds
     * @return array<int, array{karyawan: int, owner_cabang: int}> kunci = toko_id
     */
    public function jumlahStaf(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($tokoIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT toko_id,
                    SUM(CASE WHEN peran = 'karyawan' THEN 1 ELSE 0 END) AS karyawan,
                    SUM(CASE WHEN peran = 'owner_cabang' THEN 1 ELSE 0 END) AS owner_cabang
             FROM pengguna
             WHERE toko_id IN ($in) AND peran IN ('karyawan', 'owner_cabang')
             GROUP BY toko_id"
        );
        $stmt->execute(array_values($tokoIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = ['karyawan' => (int)$r['karyawan'], 'owner_cabang' => (int)$r['owner_cabang']];
        }

        return $hasil;
    }

    /**
     * Omzet per toko per hari untuk $hari hari terakhir (termasuk hari ini), menurut tanggal server MySQL.
     * 'lalu' = berapa hari yang lalu (0 = hari ini).
     *
     * @param int[] $tokoIds
     * @return array<int, array{toko_id: int, lalu: int, omzet: float, transaksi: int}> hanya hari yang ada transaksinya
     */
    public function omzetHarian(array $tokoIds, int $hari = 7): array
    {
        if (!$tokoIds) {
            return [];
        }

        $hari = max(1, min(31, $hari));
        $in = implode(',', array_fill(0, count($tokoIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT p.toko_id, DATEDIFF(CURDATE(), DATE(t.tanggal_transaksi)) AS lalu,
                    COALESCE(SUM(t.total_belanja), 0) AS omzet, COUNT(*) AS jumlah
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id IN ($in)
               AND DATE(t.tanggal_transaksi) > DATE_SUB(CURDATE(), INTERVAL $hari DAY)
               AND DATE(t.tanggal_transaksi) <= CURDATE()
             GROUP BY p.toko_id, DATE(t.tanggal_transaksi)"
        );
        $stmt->execute(array_values($tokoIds));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[] = [
                'toko_id' => (int)$r['toko_id'],
                'lalu' => (int)$r['lalu'],
                'omzet' => (float)$r['omzet'],
                'transaksi' => (int)$r['jumlah']
            ];
        }

        return $hasil;
    }
}
