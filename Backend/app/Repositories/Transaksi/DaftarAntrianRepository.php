<?php

namespace App\Repositories\Transaksi;

use PDO;

/**
 * Pembacaan KHUSUS halaman Antrian Pesanan (hanya baca). Terpisah dari PemesananRepository (yang mengelola antrean).
 * Nama + telepon pelanggan dibaca lewat JOIN pelanggan (antrian_pesanan.pelanggan_id).
 */
class DaftarAntrianRepository
{
    public const BATAS = 300;

    /** Tab => status antrian_pesanan. */
    public const TAB = [
        'proses' => ['antri', 'diproses'],
        'berhasil' => ['berhasil'],
        'gagal' => ['gagal']
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @param string $mulai  YYYY-MM-DD (tanggal masuk, termasuk)
     * @param string $akhir  YYYY-MM-DD (termasuk)
     * @return array<int,array<string,mixed>>
     */
    public function daftar(int $tokoId, string $tab, string $mulai, string $akhir, string $cari): array
    {
        $status = self::TAB[$tab] ?? self::TAB['proses'];
        [$where, $param] = $this->saring($tokoId, $mulai, $akhir, $cari);

        $in = [];
        foreach ($status as $i => $s) {
            $in[] = ':s' . $i;
            $param[':s' . $i] = $s;
        }

        // Tab Proses: yang paling lama menunggu dulu; tab lain: terbaru dulu.
        $urut = $tab === 'proses' ? 'ASC' : 'DESC';

        $st = $this->pdo->prepare(
            "SELECT a.id, a.kode_lacak, a.isi_pesanan, a.jumlah_item, a.status, a.pemesanan_id, a.pesan,
                    a.dibuat_pada, a.diambil_pada, a.selesai_pada,
                    pl.nama AS nama_pelanggan, pl.nomor_telepon AS nomor_telepon,
                    pm.nomor_antrian
             FROM antrian_pesanan a
             JOIN pelanggan pl ON pl.id = a.pelanggan_id
             LEFT JOIN pemesanan pm ON pm.id = a.pemesanan_id
             WHERE $where AND a.status IN (" . implode(',', $in) . ")
             ORDER BY a.dibuat_pada $urut, a.id $urut
             LIMIT " . self::BATAS
        );
        $st->execute($param);

        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Jumlah per tab dengan filter tanggal + cari yang sama.
     *
     * @return array{proses:int,berhasil:int,gagal:int}
     */
    public function hitung(int $tokoId, string $mulai, string $akhir, string $cari): array
    {
        [$where, $param] = $this->saring($tokoId, $mulai, $akhir, $cari);

        $st = $this->pdo->prepare(
            "SELECT a.status, COUNT(*) AS n
             FROM antrian_pesanan a
             JOIN pelanggan pl ON pl.id = a.pelanggan_id
             WHERE $where
             GROUP BY a.status"
        );
        $st->execute($param);

        $per = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $per[$r['status']] = (int)$r['n'];
        }

        return [
            'proses' => ($per['antri'] ?? 0) + ($per['diproses'] ?? 0),
            'berhasil' => $per['berhasil'] ?? 0,
            'gagal' => $per['gagal'] ?? 0
        ];
    }

    /** Nama produk (milik toko) untuk id-id yang disebut isi pesanan. @return array<int,string> */
    public function namaProduk(int $tokoId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($v) => $v > 0)));

        if (!$ids) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT id, nama_produk FROM produk WHERE toko_id = ? AND id IN ($in)");
        $st->execute(array_merge([$tokoId], $ids));

        $peta = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $peta[(int)$r['id']] = (string)$r['nama_produk'];
        }

        return $peta;
    }

    /** Nama meja (milik toko). @return array<int,string> */
    public function namaMeja(int $tokoId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($v) => $v > 0)));

        if (!$ids) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT id, nama_meja FROM meja WHERE toko_id = ? AND id IN ($in)");
        $st->execute(array_merge([$tokoId], $ids));

        $peta = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $peta[(int)$r['id']] = (string)$r['nama_meja'];
        }

        return $peta;
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function saring(int $tokoId, string $mulai, string $akhir, string $cari): array
    {
        $where = 'a.toko_id = :toko AND a.dibuat_pada >= :mulai AND a.dibuat_pada < DATE_ADD(:akhir, INTERVAL 1 DAY)';
        $param = [':toko' => $tokoId, ':mulai' => $mulai, ':akhir' => $akhir];

        if ($cari !== '') {
            $like = '%' . addcslashes($cari, '%_\\') . '%';
            $where .= ' AND (pl.nama LIKE :c1 OR a.kode_lacak LIKE :c2 OR pl.nomor_telepon LIKE :c3)';
            $param[':c1'] = $param[':c2'] = $param[':c3'] = $like;
        }

        return [$where, $param];
    }
}
