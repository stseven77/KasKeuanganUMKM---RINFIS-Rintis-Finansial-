<?php

namespace App\Repositories\Laporan;

use PDO;

/**
 * Query laporan (unduh PDF / Excel). Hanya membaca. Setiap query menerima DAFTAR id toko (satu toko untuk laporan toko,
 * beberapa untuk laporan semua cabang Multi Cabang) dan rentang tanggal inklusif ($dari .. $sampai, Y-m-d, tanggal server MySQL).
 * Daftar id toko HARUS sudah disaring hak aksesnya oleh pemanggil (LaporanController); di sini hanya dipakai sebagai kondisi.
 *
 * Yang dimuat dibatasi $batas baris per topik (diminta $batas + 1 untuk mengetahui ada sisanya); jumlah sebenarnya dan
 * total dihitung query ringkasan terpisah tanpa batas.
 *
 * Urutan baris: nama toko, lalu waktu naik (yang terlama di atas) supaya laporan terbaca seperti buku catatan.
 * Placeholder berposisi (?) dipakai semua: daftar id toko panjangnya berubah.
 *
 * 10-12-2026: nama + telepon pelanggan dibaca lewat JOIN pelanggan (pemesanan.pelanggan_id / antrian_pesanan.pelanggan_id); lima topik baru
 * (antrian pesanan, pelanggan member, transaksi bahan baku, pemesanan, ulasan pelanggan) ada di bagian bawah berkas ini.
 *
 * Normalisasi 02-12-2026: transaksi, mutasi_kas, riwayat_stok dan riwayat_pemesanan tidak punya toko_id. Tokonya dicari lewat
 * pemesanan (transaksi), akun_pembayaran (mutasi_kas) dan bahan_baku (riwayat_stok).
 */
class LaporanRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** "?,?,?" untuk $n id. */
    private function tanda(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /** Id toko menjadi int murni dan unik. @return int[] */
    private function bersih(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /* ================================================================
       RIWAYAT STOK
       ================================================================ */

    /** @return array<int, array> baris: nama_toko, dibuat_pada, nama_item, jenis_pergerakan, jumlah, satuan, stok_sebelum, stok_sesudah, keterangan */
    public function riwayatStok(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, rs.dibuat_pada, bb.nama_item AS nama_item, rs.jenis_pergerakan,
                    rs.jumlah, bb.satuan AS satuan, rs.stok_sebelum, rs.stok_sesudah, rs.keterangan
             FROM riwayat_stok rs
             JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             JOIN toko tk ON tk.id = bb.toko_id
             WHERE bb.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(rs.dibuat_pada) >= ? AND DATE(rs.dibuat_pada) <= ?
             ORDER BY tk.nama_toko ASC, rs.dibuat_pada ASC, rs.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, masuk: int, keluar: int, penyesuaian: int, retur: int} jumlah kejadian per jenis */
    public function ringkasStok(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT rs.jenis_pergerakan, COUNT(*) AS n
             FROM riwayat_stok rs
             JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             WHERE bb.toko_id IN (" . $this->tanda($ids) . ") AND DATE(rs.dibuat_pada) >= ? AND DATE(rs.dibuat_pada) <= ?
             GROUP BY rs.jenis_pergerakan"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $hasil = ['total' => 0, 'masuk' => 0, 'keluar' => 0, 'penyesuaian' => 0, 'retur' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $jenis = (string)$r['jenis_pergerakan'];
            $hasil['total'] += (int)$r['n'];

            if (isset($hasil[$jenis])) {
                $hasil[$jenis] = (int)$r['n'];
            }
        }

        return $hasil;
    }

    /* ================================================================
       RIWAYAT TRANSAKSI
       ================================================================ */

    /**
     * @return array<int, array> baris: nama_toko, tanggal_transaksi, nomor_invoice, nama_pelanggan, sumber_pesanan, nama_akun,
     *                           jumlah_item, total_belanja, jumlah_bayar, kembalian, status_pesanan, kasir
     */
    public function riwayatTransaksi(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, t.tanggal_transaksi, t.nomor_invoice, pl.nama AS nama_pelanggan, p.sumber_pesanan, a.nama_akun,
                    (SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_pemesanan d WHERE d.pemesanan_id = t.pemesanan_id AND d.status_item <> 'batal') AS jumlah_item,
                    t.total_belanja, t.jumlah_bayar, CASE WHEN t.jumlah_bayar > t.total_belanja THEN t.jumlah_bayar - t.total_belanja ELSE 0 END AS kembalian, p.status_pesanan, u.nama AS kasir
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             JOIN pelanggan pl ON pl.id = p.pelanggan_id
             JOIN toko tk ON tk.id = p.toko_id
             LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
             LEFT JOIN pengguna u ON u.id = p.pengguna_id
             WHERE p.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(t.tanggal_transaksi) >= ? AND DATE(t.tanggal_transaksi) <= ?
             ORDER BY tk.nama_toko ASC, t.tanggal_transaksi ASC, t.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, berhasil: int, batal: int, omzet: float} omzet = pesanan tidak dibatalkan (sama dengan Riwayat Transaksi) */
    public function ringkasTransaksi(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN p.status_pesanan = 'batal' THEN 0 ELSE 1 END), 0) AS berhasil,
                    COALESCE(SUM(CASE WHEN p.status_pesanan = 'batal' THEN 1 ELSE 0 END), 0) AS batal,
                    COALESCE(SUM(CASE WHEN p.status_pesanan = 'batal' THEN 0 ELSE t.total_belanja END), 0) AS omzet
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id IN (" . $this->tanda($ids) . ") AND DATE(t.tanggal_transaksi) >= ? AND DATE(t.tanggal_transaksi) <= ?"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int)($r['total'] ?? 0),
            'berhasil' => (int)($r['berhasil'] ?? 0),
            'batal' => (int)($r['batal'] ?? 0),
            'omzet' => (float)($r['omzet'] ?? 0)
        ];
    }

    /** Transaksi berhasil dan omzet per toko. @return array<int, array{transaksi: int, omzet: float}> kunci = toko_id */
    public function transaksiPerToko(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT p.toko_id, COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS omzet
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id IN (" . $this->tanda($ids) . ") AND p.status_pesanan <> 'batal'
               AND DATE(t.tanggal_transaksi) >= ? AND DATE(t.tanggal_transaksi) <= ?
             GROUP BY p.toko_id"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = ['transaksi' => (int)$r['n'], 'omzet' => (float)$r['omzet']];
        }

        return $hasil;
    }

    /* ================================================================
       MUTASI KAS
       ================================================================ */

    /**
     * @return array<int, array> baris: nama_toko, tanggal, nama_akun, nominal_masuk, nominal_keluar, nomor_invoice, nama_tagihan, keterangan
     *                           (nomor_invoice terisi bila mutasi berasal dari transaksi; nama_tagihan bila dari pelunasan tagihan)
     */
    public function mutasiKas(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);

        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, m.tanggal, a.nama_akun, m.nominal_masuk, m.nominal_keluar, t.nomor_invoice,
                    tg.nama_tagihan AS nama_tagihan, m.keterangan AS keterangan
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             JOIN toko tk ON tk.id = a.toko_id
             LEFT JOIN transaksi t ON t.id = m.transaksi_id
             LEFT JOIN pelunasan_tagihan pl ON pl.id = m.pelunasan_id
             LEFT JOIN tagihan tg ON tg.id = pl.tagihan_id
             WHERE a.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(m.tanggal) >= ? AND DATE(m.tanggal) <= ?
             ORDER BY tk.nama_toko ASC, m.tanggal ASC, m.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, masuk: float, keluar: float} */
    public function ringkasMutasi(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(m.nominal_masuk), 0) AS masuk, COALESCE(SUM(m.nominal_keluar), 0) AS keluar
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE a.toko_id IN (" . $this->tanda($ids) . ") AND DATE(m.tanggal) >= ? AND DATE(m.tanggal) <= ?"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return ['total' => (int)($r['total'] ?? 0), 'masuk' => (float)($r['masuk'] ?? 0), 'keluar' => (float)($r['keluar'] ?? 0)];
    }

    /** Kas masuk dan keluar per toko. @return array<int, array{masuk: float, keluar: float}> kunci = toko_id */
    public function mutasiPerToko(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT a.toko_id, COALESCE(SUM(m.nominal_masuk), 0) AS masuk, COALESCE(SUM(m.nominal_keluar), 0) AS keluar
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE a.toko_id IN (" . $this->tanda($ids) . ") AND DATE(m.tanggal) >= ? AND DATE(m.tanggal) <= ?
             GROUP BY a.toko_id"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = ['masuk' => (float)$r['masuk'], 'keluar' => (float)$r['keluar']];
        }

        return $hasil;
    }

    /* ================================================================
       TAGIHAN
       ================================================================ */

    /**
     * Tagihan toko (tagihan admin, toko_id NULL, tidak ikut) yang DIBUAT atau JATUH TEMPO dalam periode.
     *
     * @return array<int, array> baris: nama_toko, dibuat_pada, nama_tagihan, jenis, pihak, total_nominal, sisa_nominal,
     *                           bunga_persen, tenggat_waktu, status, keterangan
     */
    public function tagihan(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, tg.dibuat_pada, tg.nama_tagihan, tg.jenis, tg.pihak, tg.total_nominal, tg.sisa_nominal,
                    tg.bunga_persen, tg.tenggat_waktu, tg.status, tg.keterangan
             FROM tagihan tg
             JOIN toko tk ON tk.id = tg.toko_id
             WHERE tg.toko_id IN (" . $this->tanda($ids) . ")
               AND ((DATE(tg.dibuat_pada) >= ? AND DATE(tg.dibuat_pada) <= ?) OR (tg.tenggat_waktu >= ? AND tg.tenggat_waktu <= ?))
             ORDER BY tk.nama_toko ASC, tg.tenggat_waktu ASC, tg.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai, $dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ringkasan tagihan periode (kriteria sama dengan tagihan()), per jenis: hutang dan piutang tidak dijumlahkan jadi satu.
     * lewat_tenggat = belum lunas dan tenggat sebelum hari ini (tanggal server).
     *
     * @return array{total: int, per_jenis: array<string, array{n: int, nominal: float, sisa: float}>, lewat_tenggat: int}
     */
    public function ringkasTagihan(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT jenis, COUNT(*) AS n, COALESCE(SUM(total_nominal), 0) AS nominal, COALESCE(SUM(sisa_nominal), 0) AS sisa,
                    COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat
             FROM tagihan
             WHERE toko_id IN (" . $this->tanda($ids) . ")
               AND ((DATE(dibuat_pada) >= ? AND DATE(dibuat_pada) <= ?) OR (tenggat_waktu >= ? AND tenggat_waktu <= ?))
             GROUP BY jenis"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai, $dari, $sampai]));
        $hasil = ['total' => 0, 'per_jenis' => [], 'lewat_tenggat' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil['total'] += (int)$r['n'];
            $hasil['lewat_tenggat'] += (int)$r['lewat'];
            $hasil['per_jenis'][(string)$r['jenis']] = ['n' => (int)$r['n'], 'nominal' => (float)$r['nominal'], 'sisa' => (float)$r['sisa']];
        }

        return $hasil;
    }

    /* ================================================================
       ANTRIAN PESANAN (10-12-2026)
       ================================================================ */

    /**
     * Antrian pesanan yang MASUK pada periode (antrian_pesanan.dibuat_pada).
     *
     * @return array<int, array> baris: nama_toko, kode_lacak, dibuat_pada, nama_pelanggan, nomor_telepon, jumlah_item, status, pesan,
     *                           pemesanan_id, nomor_antrian (dua terakhir NULL bila belum menjadi pemesanan)
     */
    public function antrianPesanan(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, a.kode_lacak, a.dibuat_pada, pl.nama AS nama_pelanggan, pl.nomor_telepon AS nomor_telepon,
                    a.jumlah_item, a.status, a.pesan, a.pemesanan_id, pm.nomor_antrian
             FROM antrian_pesanan a
             JOIN pelanggan pl ON pl.id = a.pelanggan_id
             JOIN toko tk ON tk.id = a.toko_id
             LEFT JOIN pemesanan pm ON pm.id = a.pemesanan_id
             WHERE a.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(a.dibuat_pada) >= ? AND DATE(a.dibuat_pada) <= ?
             ORDER BY tk.nama_toko ASC, a.dibuat_pada ASC, a.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, antri: int, diproses: int, berhasil: int, gagal: int} */
    public function ringkasAntrian(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT a.status, COUNT(*) AS n
             FROM antrian_pesanan a
             WHERE a.toko_id IN (" . $this->tanda($ids) . ") AND DATE(a.dibuat_pada) >= ? AND DATE(a.dibuat_pada) <= ?
             GROUP BY a.status"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $hasil = ['total' => 0, 'antri' => 0, 'diproses' => 0, 'berhasil' => 0, 'gagal' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil['total'] += (int)$r['n'];

            if (isset($hasil[(string)$r['status']])) {
                $hasil[(string)$r['status']] = (int)$r['n'];
            }
        }

        return $hasil;
    }

    /* ================================================================
       PELANGGAN MEMBER + PEMBELIAN (10-12-2026)
       ================================================================ */

    /**
     * Potongan FROM + WHERE bersama daftar member dan ringkasannya. "Pembelian" = pemesanan berstatus 'selesai' milik pelanggan
     * (sama dengan halaman Pelanggan Member / DaftarPelangganRepository); total belanja = SUM(transaksi.total_belanja) atas
     * pemesanan itu. Pembelian dihitung hanya yang jatuh pada periode (tanggal transaksi; bila tanpa transaksi: selesai_pada /
     * tanggal pemesanan). Semua member toko tetap dimuat (yang tidak membeli pada periode: 0).
     * Urutan parameter: ids (sub-query), dari, sampai, ids (member).
     */
    private function dasarMember(array $ids): string
    {
        return "FROM pelanggan p
             JOIN toko tk ON tk.id = p.toko_id
             LEFT JOIN (
                 SELECT pm.pelanggan_id,
                        COUNT(DISTINCT pm.id) AS jumlah_pembelian,
                        COALESCE(SUM(t.total_belanja), 0) AS total_belanja,
                        MAX(COALESCE(t.tanggal_transaksi, pm.selesai_pada, pm.tanggal)) AS terakhir_belanja
                 FROM pemesanan pm
                 LEFT JOIN transaksi t ON t.pemesanan_id = pm.id
                 WHERE pm.toko_id IN (" . $this->tanda($ids) . ") AND pm.status_pesanan = 'selesai'
                   AND DATE(COALESCE(t.tanggal_transaksi, pm.selesai_pada, pm.tanggal)) >= ?
                   AND DATE(COALESCE(t.tanggal_transaksi, pm.selesai_pada, pm.tanggal)) <= ?
                 GROUP BY pm.pelanggan_id
             ) b ON b.pelanggan_id = p.id
             WHERE p.toko_id IN (" . $this->tanda($ids) . ") AND p.jenis = 'member'";
    }

    /**
     * @return array<int, array> baris: nama_toko, kode_member, nama, nomor_telepon, tanggal_daftar, poin, jumlah_pembelian,
     *                           total_belanja, terakhir_belanja
     */
    public function pelangganMember(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, p.kode_member, p.nama, p.nomor_telepon, p.tanggal_daftar, p.poin,
                    COALESCE(b.jumlah_pembelian, 0) AS jumlah_pembelian, COALESCE(b.total_belanja, 0) AS total_belanja,
                    b.terakhir_belanja
             " . $this->dasarMember($ids) . "
             ORDER BY tk.nama_toko ASC, jumlah_pembelian DESC, total_belanja DESC, p.nama ASC, p.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai], $ids));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, poin: int, pembelian: int, belanja: float} total = jumlah member */
    public function ringkasMember(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(p.poin), 0) AS poin,
                    COALESCE(SUM(COALESCE(b.jumlah_pembelian, 0)), 0) AS pembelian,
                    COALESCE(SUM(COALESCE(b.total_belanja, 0)), 0) AS belanja
             " . $this->dasarMember($ids)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai], $ids));
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int)($r['total'] ?? 0),
            'poin' => (int)($r['poin'] ?? 0),
            'pembelian' => (int)($r['pembelian'] ?? 0),
            'belanja' => (float)($r['belanja'] ?? 0)
        ];
    }

    /* ================================================================
       TRANSAKSI BAHAN BAKU (10-12-2026)
       ================================================================ */

    /**
     * Nota pembelian bahan baku pada periode (transaksi_bahan_baku.tanggal). nama_akun = akun pembayaran dari mutasi kas yang
     * menunjuk nota itu (NULL bila tidak ada).
     *
     * @return array<int, array> baris: nama_toko, nomor_nota, tanggal, pihak, total_biaya, status_stok, catatan, nama_akun
     */
    public function transaksiBahanBaku(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, tb.nomor_nota, tb.tanggal, tb.pihak, tb.total_biaya, tb.status_stok, tb.catatan,
                    (SELECT ap.nama_akun FROM mutasi_kas m
                     JOIN akun_pembayaran ap ON ap.id = m.akun_pembayaran_id
                     WHERE m.transaksi_bahan_baku_id = tb.id ORDER BY m.id ASC LIMIT 1) AS nama_akun
             FROM transaksi_bahan_baku tb
             JOIN toko tk ON tk.id = tb.toko_id
             WHERE tb.toko_id IN (" . $this->tanda($ids) . ") AND tb.tanggal >= ? AND tb.tanggal <= ?
             ORDER BY tk.nama_toko ASC, tb.tanggal ASC, tb.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Baris rincian semua nota pada periode (urutan sama dengan transaksiBahanBaku()). Nama bahan diambil dari snapshot JSON
     * `isi` (kunci nama, satuan); bahan_baku dipakai sebagai cadangan bila JSON tidak terbaca.
     *
     * @return array<int, array> baris: nama_toko, nomor_nota, tanggal, isi, nama_item, satuan, jumlah_input, harga_satuan
     */
    public function rincianBahanBaku(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, tb.nomor_nota, tb.tanggal, d.isi, bb.nama_item AS nama_item, bb.satuan AS satuan,
                    d.jumlah_input, d.harga_satuan
             FROM detail_transaksi_bahan_baku d
             JOIN transaksi_bahan_baku tb ON tb.id = d.transaksi_bahan_baku_id
             JOIN toko tk ON tk.id = tb.toko_id
             LEFT JOIN bahan_baku bb ON bb.id = d.bahan_baku_id
             WHERE tb.toko_id IN (" . $this->tanda($ids) . ") AND tb.tanggal >= ? AND tb.tanggal <= ?
             ORDER BY tk.nama_toko ASC, tb.tanggal ASC, tb.id ASC, d.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, biaya: float, belum_masuk: int, sudah_masuk: int, baris: int} baris = jumlah baris rincian */
    public function ringkasBahanBaku(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(tb.total_biaya), 0) AS biaya,
                    COALESCE(SUM(CASE WHEN tb.status_stok = 'sudah_masuk' THEN 1 ELSE 0 END), 0) AS sudah_masuk,
                    COALESCE(SUM(CASE WHEN tb.status_stok = 'sudah_masuk' THEN 0 ELSE 1 END), 0) AS belum_masuk
             FROM transaksi_bahan_baku tb
             WHERE tb.toko_id IN (" . $this->tanda($ids) . ") AND tb.tanggal >= ? AND tb.tanggal <= ?"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM detail_transaksi_bahan_baku d
             JOIN transaksi_bahan_baku tb ON tb.id = d.transaksi_bahan_baku_id
             WHERE tb.toko_id IN (" . $this->tanda($ids) . ") AND tb.tanggal >= ? AND tb.tanggal <= ?"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return [
            'total' => (int)($r['total'] ?? 0),
            'biaya' => (float)($r['biaya'] ?? 0),
            'belum_masuk' => (int)($r['belum_masuk'] ?? 0),
            'sudah_masuk' => (int)($r['sudah_masuk'] ?? 0),
            'baris' => (int)$stmt->fetchColumn()
        ];
    }

    /* ================================================================
       PEMESANAN (10-12-2026)
       ================================================================ */

    /**
     * Pemesanan pada periode (pemesanan.tanggal). total = jumlah x harga - diskon dari detail_pemesanan, tanpa item batal.
     *
     * @return array<int, array> baris: nama_toko, tanggal, kode_lacak, nomor_antrian, nama_pelanggan, nomor_telepon, sumber_pesanan,
     *                           status_pesanan, nama_meja, total
     */
    public function pemesanan(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, pm.tanggal, pm.kode_lacak, pm.nomor_antrian, pl.nama AS nama_pelanggan,
                    pl.nomor_telepon AS nomor_telepon, pm.sumber_pesanan, pm.status_pesanan, mj.nama_meja,
                    (SELECT COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) FROM detail_pemesanan d
                     WHERE d.pemesanan_id = pm.id AND d.status_item <> 'batal') AS total
             FROM pemesanan pm
             JOIN pelanggan pl ON pl.id = pm.pelanggan_id
             JOIN toko tk ON tk.id = pm.toko_id
             LEFT JOIN meja mj ON mj.id = pm.meja_id
             WHERE pm.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(pm.tanggal) >= ? AND DATE(pm.tanggal) <= ?
             ORDER BY tk.nama_toko ASC, pm.tanggal ASC, pm.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, menunggu: int, diproses: int, selesai: int, batal: int, nilai: float} nilai = total pesanan tidak batal */
    public function ringkasPemesanan(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT pm.status_pesanan, COUNT(*) AS n,
                    COALESCE(SUM((SELECT COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) FROM detail_pemesanan d
                                  WHERE d.pemesanan_id = pm.id AND d.status_item <> 'batal')), 0) AS nilai
             FROM pemesanan pm
             WHERE pm.toko_id IN (" . $this->tanda($ids) . ") AND DATE(pm.tanggal) >= ? AND DATE(pm.tanggal) <= ?
             GROUP BY pm.status_pesanan"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $hasil = ['total' => 0, 'menunggu' => 0, 'diproses' => 0, 'selesai' => 0, 'batal' => 0, 'nilai' => 0.0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $s = (string)$r['status_pesanan'];
            $hasil['total'] += (int)$r['n'];

            if (isset($hasil[$s])) {
                $hasil[$s] = (int)$r['n'];
            }

            if ($s !== 'batal') {
                $hasil['nilai'] += (float)$r['nilai'];
            }
        }

        return $hasil;
    }

    /* ================================================================
       ULASAN PELANGGAN (10-12-2026)
       ================================================================ */

    /**
     * Ulasan yang dibuat pada periode (ulasan_pelanggan.dibuat_pada).
     *
     * @return array<int, array> baris: nama_toko, dibuat_pada, pemesanan_id, nomor_antrian, nama_pelanggan, bintang, komentar
     */
    public function ulasanPelanggan(array $tokoIds, string $dari, string $sampai, int $batas): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT tk.nama_toko, u.dibuat_pada, pm.id AS pemesanan_id, pm.nomor_antrian, pl.nama AS nama_pelanggan, u.bintang, u.komentar
             FROM ulasan_pelanggan u
             JOIN pemesanan pm ON pm.id = u.pemesanan_id
             JOIN pelanggan pl ON pl.id = pm.pelanggan_id
             JOIN toko tk ON tk.id = pm.toko_id
             WHERE pm.toko_id IN (" . $this->tanda($ids) . ")
               AND DATE(u.dibuat_pada) >= ? AND DATE(u.dibuat_pada) <= ?
             ORDER BY tk.nama_toko ASC, u.dibuat_pada ASC, u.id ASC
             LIMIT " . (int)($batas + 1)
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{total: int, rata: float} */
    public function ringkasUlasan(array $tokoIds, string $dari, string $sampai): array
    {
        $ids = $this->bersih($tokoIds);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(AVG(u.bintang), 0) AS rata
             FROM ulasan_pelanggan u
             JOIN pemesanan pm ON pm.id = u.pemesanan_id
             WHERE pm.toko_id IN (" . $this->tanda($ids) . ") AND DATE(u.dibuat_pada) >= ? AND DATE(u.dibuat_pada) <= ?"
        );
        $stmt->execute(array_merge($ids, [$dari, $sampai]));
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return ['total' => (int)($r['total'] ?? 0), 'rata' => (float)($r['rata'] ?? 0)];
    }
}
