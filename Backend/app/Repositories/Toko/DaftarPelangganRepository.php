<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Pembacaan KHUSUS halaman Pelanggan Member (hanya baca). Terpisah dari PelangganRepository (penulisan / pencarian inti).
 * "Pembelian" = pemesanan berstatus 'selesai' milik pelanggan itu; total belanja = jumlah transaksi.total_belanja
 * dari pemesanan tersebut.
 */
class DaftarPelangganRepository
{
    /** Batas baris yang dikirim ke halaman (daftar member sangat besar dicari lewat kolom cari). */
    public const BATAS = 500;

    /** Kunci urutan => ORDER BY (nilai tetap, bukan masukan pengguna). */
    private const URUTAN = [
        'pembelian' => 'jumlah_pembelian DESC, total_belanja DESC, p.nama ASC',
        'belanja' => 'total_belanja DESC, jumlah_pembelian DESC, p.nama ASC',
        'poin' => 'p.poin DESC, p.nama ASC',
        'terbaru' => 'p.tanggal_daftar DESC, p.id DESC',
        'terakhir' => 'terakhir_belanja IS NULL, terakhir_belanja DESC, p.nama ASC',
        'nama' => 'p.nama ASC'
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Member toko + agregat pembelian.
     *
     * @return array<int,array<string,mixed>>
     */
    public function daftar(int $tokoId, string $cari, string $urut): array
    {
        $orderBy = self::URUTAN[$urut] ?? self::URUTAN['pembelian'];

        $sql = "SELECT p.id, p.kode_member, p.nama, p.nomor_telepon, p.tanggal_daftar, p.poin,
                       COALESCE(b.jumlah_pembelian, 0) AS jumlah_pembelian,
                       COALESCE(b.total_belanja, 0) AS total_belanja,
                       b.terakhir_belanja
                FROM pelanggan p
                LEFT JOIN (
                    SELECT pm.pelanggan_id,
                           COUNT(DISTINCT pm.id) AS jumlah_pembelian,
                           COALESCE(SUM(t.total_belanja), 0) AS total_belanja,
                           MAX(COALESCE(t.tanggal_transaksi, pm.selesai_pada, pm.tanggal)) AS terakhir_belanja
                    FROM pemesanan pm
                    LEFT JOIN transaksi t ON t.pemesanan_id = pm.id
                    WHERE pm.toko_id = :toko_pm AND pm.status_pesanan = 'selesai'
                    GROUP BY pm.pelanggan_id
                ) b ON b.pelanggan_id = p.id
                WHERE p.toko_id = :toko AND p.jenis = 'member'";

        $param = [':toko_pm' => $tokoId, ':toko' => $tokoId];

        if ($cari !== '') {
            $like = '%' . addcslashes($cari, '%_\\') . '%';
            $sql .= ' AND (p.nama LIKE :c1 OR p.nomor_telepon LIKE :c2 OR p.kode_member LIKE :c3)';
            $param[':c1'] = $param[':c2'] = $param[':c3'] = $like;
        }

        $sql .= ' ORDER BY ' . $orderBy . ' LIMIT ' . self::BATAS;

        $st = $this->pdo->prepare($sql);
        $st->execute($param);

        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ringkasan SELURUH member toko (tidak terpengaruh pencarian): jumlah member, total poin, total pembelian.
     *
     * @return array{jumlah_member:int,total_poin:int,total_pembelian:int}
     */
    public function ringkasan(int $tokoId): array
    {
        $st = $this->pdo->prepare(
            "SELECT COUNT(*) AS jumlah_member, COALESCE(SUM(poin), 0) AS total_poin
             FROM pelanggan WHERE toko_id = :toko AND jenis = 'member'"
        );
        $st->execute([':toko' => $tokoId]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $st = $this->pdo->prepare(
            "SELECT COUNT(*) FROM pemesanan pm
             JOIN pelanggan p ON p.id = pm.pelanggan_id
             WHERE pm.toko_id = :toko AND p.toko_id = :toko_p AND p.jenis = 'member' AND pm.status_pesanan = 'selesai'"
        );
        $st->execute([':toko' => $tokoId, ':toko_p' => $tokoId]);

        return [
            'jumlah_member' => (int)($r['jumlah_member'] ?? 0),
            'total_poin' => (int)($r['total_poin'] ?? 0),
            'total_pembelian' => (int)$st->fetchColumn()
        ];
    }
}
