<?php

namespace App\Services\Transaksi;

use PDO;

/**
 * "Tanda perubahan" satu toko untuk polling ringan (tanpa WebSocket, cocok untuk hosting biasa).
 *
 * Browser menyimpan tanda terakhir dan menanyakannya tiap beberapa detik. Server menghitung tanda
 * dengan SATU query ringan; hanya bila tanda berbeda, data lengkap (stok, daftar pesanan) dihitung
 * dan dikirim. Tanda dihitung dari data aslinya (stok bahan & produk, status / isi pesanan,
 * pembayaran, antrean), jadi perubahan dari halaman mana pun (kasir, dapur, edit stok manual) ikut terdeteksi
 * tanpa perlu kolom "versi" atau trigger.
 */
class SinyalService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // h, i (09-11-2026): feedback dikirim / rating ditutup kasir mengubah tanda, supaya daftar "Lunas, Menunggu Dipanggil"
    // di semua perangkat kasir ikut segar.
    public function tandaToko(int $tokoId): string
    {
        $stmt = $this->pdo->prepare("
            SELECT
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, '|', stok, '|', aktif))), 0)
                   FROM bahan_baku WHERE toko_id = :t1) AS a,
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, '|', stok, '|', aktif, '|', harga_jual, '|', mode_stok))), 0)
                   FROM produk WHERE toko_id = :t2) AS b,
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, '|', status_pesanan))), 0)
                   FROM pemesanan
                  WHERE toko_id = :t3
                    AND (status_pesanan IN ('menunggu', 'diproses') OR tanggal >= (NOW() - INTERVAL 1 DAY))) AS c,
                (SELECT COALESCE(SUM(CRC32(CONCAT(d.id, '|', d.jumlah, '|', d.status_item))), 0)
                   FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
                  WHERE p.toko_id = :t4 AND p.status_pesanan IN ('menunggu', 'diproses')) AS d,
                (SELECT COUNT(*) + COALESCE(MAX(tr.id), 0) FROM transaksi tr JOIN pemesanan p5 ON p5.id = tr.pemesanan_id WHERE p5.toko_id = :t5) AS e,
                (SELECT COUNT(*) FROM antrian_pesanan WHERE toko_id = :t6 AND status IN ('antri', 'diproses')) AS f,
                (SELECT COALESCE(SUM(CRC32(CONCAT(o.id, '|', o.jumlah_pakai))), 0)
                   FROM detail_pemesanan_bahan o
                   JOIN detail_pemesanan d2 ON d2.id = o.detail_pemesanan_id
                   JOIN pemesanan p2 ON p2.id = d2.pemesanan_id
                  WHERE p2.toko_id = :t7 AND p2.status_pesanan IN ('menunggu', 'diproses')) AS g,
                (SELECT COUNT(*) FROM ulasan_pelanggan ul JOIN pemesanan p8 ON p8.id = ul.pemesanan_id WHERE p8.toko_id = :t8) AS h,
                (SELECT COUNT(*) FROM riwayat_pemesanan rp JOIN pemesanan p9 ON p9.id = rp.pemesanan_id WHERE p9.toko_id = :t9 AND rp.aksi = 'rating_dilewati') AS i,
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, '|', sisa_nominal, '|', status))), 0) FROM tagihan WHERE toko_id = :t10) AS j
        ");
        $stmt->execute([
            ':t1' => $tokoId, ':t2' => $tokoId, ':t3' => $tokoId, ':t4' => $tokoId,
            ':t5' => $tokoId, ':t6' => $tokoId, ':t7' => $tokoId, ':t8' => $tokoId, ':t9' => $tokoId, ':t10' => $tokoId
        ]);

        return md5(implode('|', $stmt->fetch(PDO::FETCH_NUM) ?: []));
    }

    /**
     * Tanda untuk satu pesanan pelanggan (halaman pelacakan): kombinasi status antrean + pesanan + pembayaran.
     *
     * @return array{0: string, 1: bool} [tanda, masihAntri]; masihAntri = kirimannya belum menjadi pesanan,
     *         jadi posisi antreannya bisa berubah tanpa mengubah tanda (halaman harus tetap bertanya penuh).
     */
    public function tandaPesanan(string $kode): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                (SELECT CONCAT(status, '|', COALESCE(pemesanan_id, 0)) FROM antrian_pesanan WHERE kode_lacak = :k1 LIMIT 1) AS a,
                (SELECT CONCAT(id, '|', status_pesanan) FROM pemesanan WHERE kode_lacak = :k2 LIMIT 1) AS b,
                (SELECT COUNT(*) FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id WHERE p.kode_lacak = :k3) AS c,
                (SELECT COALESCE(SUM(CRC32(CONCAT(d.id, '|', d.status_item))), 0)
                   FROM detail_pemesanan d JOIN pemesanan p2 ON p2.id = d.pemesanan_id WHERE p2.kode_lacak = :k4) AS d
        ");
        $stmt->execute([':k1' => $kode, ':k2' => $kode, ':k3' => $kode, ':k4' => $kode]);
        $baris = $stmt->fetch(PDO::FETCH_NUM) ?: [];

        $tahapAntrian = explode('|', (string)($baris[0] ?? ''))[0];

        return [
            md5(implode('|', array_map('strval', $baris))),
            in_array($tahapAntrian, ['antri', 'diproses'], true)
        ];
    }
}
