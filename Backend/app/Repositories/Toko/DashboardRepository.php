<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Query dashboard toko (pages/halaman-owner/halaman-toko/dashboard.php). Hanya membaca, dibatasi pada SATU toko.
 * Semua "hari ini" memakai tanggal server MySQL (CURDATE()), sama dengan Multi Cabang dan Riwayat Transaksi.
 *
 * Definisi angka (disamakan dengan halaman yang sudah ada):
 *   Omzet / transaksi : tabel transaksi dari pesanan yang TIDAK dibatalkan (pemesanan.status_pesanan <> 'batal'),
 *                       sama dengan ringkasan Riwayat Transaksi.
 *   Pengeluaran       : mutasi_kas.nominal_keluar yang BUKAN pembalikan penjualan (transaksi_id IS NULL): mutasi manual
 *                       dan pembayaran tagihan. Pembalikan karena pesanan dibatalkan tidak dihitung, sebab omzetnya sudah
 *                       tidak mengandung pesanan itu (kalau dihitung lagi, pembatalan terpotong dua kali).
 *   Uang masuk bersih : mutasi_kas.nominal_masuk dikurangi pembalikan penjualan (nominal_keluar dengan transaksi_id terisi).
 *   Laba bersih       : omzet dikurangi pengeluaran. Database belum punya harga pokok (HPP), jadi ini laba KAS, bukan laba akuntansi.
 *
 * Catatan placeholder: ATTR_EMULATE_PREPARES = false, satu nama placeholder tidak boleh dipakai dua kali dalam satu query.
 */
class DashboardRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Tanggal dan jam saat ini menurut server MySQL: ['tanggal' => 'YYYY-MM-DD', 'jam' => 0..23]. */
    public function sekarangDb(): array
    {
        $r = $this->pdo->query('SELECT CURDATE() AS tanggal, HOUR(NOW()) AS jam')->fetch(PDO::FETCH_ASSOC);

        return ['tanggal' => (string)$r['tanggal'], 'jam' => (int)$r['jam']];
    }

    /**
     * Omzet dan jumlah transaksi pada satu tanggal.
     *
     * @return array{omzet: float, transaksi: int}
     */
    public function penjualanHari(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS omzet
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND DATE(t.tanggal_transaksi) = :tanggal"
        );
        $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'omzet' => 0];

        return ['omzet' => (float)$r['omzet'], 'transaksi' => (int)$r['n']];
    }

    /**
     * Arus kas pada satu tanggal (lihat definisi di kepala kelas).
     *
     * @return array{masuk: float, keluar_operasional: float, pembalikan: float, jumlah_keluar: int}
     */
    public function arusKasHari(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(m.nominal_masuk), 0) AS masuk,
                COALESCE(SUM(CASE WHEN m.transaksi_id IS NULL THEN m.nominal_keluar ELSE 0 END), 0) AS keluar_operasional,
                COALESCE(SUM(CASE WHEN m.transaksi_id IS NOT NULL THEN m.nominal_keluar ELSE 0 END), 0) AS pembalikan,
                COALESCE(SUM(CASE WHEN m.transaksi_id IS NULL AND m.nominal_keluar > 0 THEN 1 ELSE 0 END), 0) AS jumlah_keluar
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE a.toko_id = :toko_id AND DATE(m.tanggal) = :tanggal"
        );
        $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'masuk' => (float)($r['masuk'] ?? 0),
            'keluar_operasional' => (float)($r['keluar_operasional'] ?? 0),
            'pembalikan' => (float)($r['pembalikan'] ?? 0),
            'jumlah_keluar' => (int)($r['jumlah_keluar'] ?? 0)
        ];
    }

    /** Total saldo semua akun pembayaran toko dan jumlah akunnya. @return array{saldo: float, akun: int} */
    public function saldoKas(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(saldo), 0) AS saldo, COUNT(*) AS akun FROM akun_pembayaran WHERE toko_id = :toko_id');
        $stmt->execute([':toko_id' => $tokoId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['saldo' => 0, 'akun' => 0];

        return ['saldo' => (float)$r['saldo'], 'akun' => (int)$r['akun']];
    }

    /**
     * Komposisi penjualan satu tanggal menurut jenis akun pembayaran: tunai vs non-tunai (bank + e-wallet / QRIS).
     *
     * @return array{tunai: float, non_tunai: float, n_tunai: int, n_non_tunai: int}
     */
    public function komposisiBayarHari(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN a.jenis = 'tunai' THEN t.total_belanja ELSE 0 END), 0) AS tunai,
                COALESCE(SUM(CASE WHEN a.jenis = 'tunai' THEN 0 ELSE t.total_belanja END), 0) AS non_tunai,
                COALESCE(SUM(CASE WHEN a.jenis = 'tunai' THEN 1 ELSE 0 END), 0) AS n_tunai,
                COALESCE(SUM(CASE WHEN a.jenis = 'tunai' THEN 0 ELSE 1 END), 0) AS n_non_tunai
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND DATE(t.tanggal_transaksi) = :tanggal"
        );
        $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'tunai' => (float)($r['tunai'] ?? 0),
            'non_tunai' => (float)($r['non_tunai'] ?? 0),
            'n_tunai' => (int)($r['n_tunai'] ?? 0),
            'n_non_tunai' => (int)($r['n_non_tunai'] ?? 0)
        ];
    }

    /**
     * Pelanggan hari ini: jumlah pesanan (tidak dibatalkan) yang sudah dibayar hari ini, dan dari pelanggan yang dikenali
     * (nama bukan "Pelanggan Umum") berapa yang sudah pernah memesan sebelum hari ini (kunci pelanggan = nomor telepon bila
     * ada, kalau tidak nama huruf kecil; sama dengan analisis pelanggan RIFA).
     *
     * @return array{pesanan: int, dikenal: int, kembali: int}
     */
    public function pelangganHari(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, pl.nama AS nama_pelanggan, pl.nomor_telepon AS nomor_telepon
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             LEFT JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND DATE(t.tanggal_transaksi) = :tanggal"
        );
        $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal]);
        $baris = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $kunci = [];

        foreach ($baris as $b) {
            $nama = strtolower(trim((string)$b['nama_pelanggan']));

            if (in_array($nama, ['', 'umum', 'pelanggan umum'], true)) {
                continue;
            }

            $telp = trim((string)($b['nomor_telepon'] ?? ''));
            $kunci[$telp !== '' ? 'telp:' . $telp : 'nama:' . $nama] = ['nama' => $nama, 'telp' => $telp];
        }

        $kembali = 0;

        foreach ($kunci as $k) {
            if ($k['telp'] !== '') {
                $stmt = $this->pdo->prepare(
                    "SELECT 1 FROM pemesanan AS p JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
                     WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND DATE(p.tanggal) < :tanggal
                       AND pl.nomor_telepon = :telp LIMIT 1"
                );
                $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal, ':telp' => $k['telp']]);
            } else {
                $stmt = $this->pdo->prepare(
                    "SELECT 1 FROM pemesanan AS p JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
                     WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND DATE(p.tanggal) < :tanggal
                       AND LOWER(TRIM(pl.nama)) = :nama LIMIT 1"
                );
                $stmt->execute([':toko_id' => $tokoId, ':tanggal' => $tanggal, ':nama' => $k['nama']]);
            }

            if ($stmt->fetchColumn() !== false) {
                $kembali++;
            }
        }

        return ['pesanan' => count($baris), 'dikenal' => count($kunci), 'kembali' => $kembali];
    }

    /**
     * Jam teramai: jam dalam sehari dengan transaksi terbanyak pada $hari hari terakhir sampai $tanggal (inklusif).
     *
     * @return array{jam: int, jumlah: int}|null null bila tidak ada transaksi
     */
    public function jamTeramai(int $tokoId, string $dari, string $sampai): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT HOUR(t.tanggal_transaksi) AS jam, COUNT(*) AS n
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal'
               AND DATE(t.tanggal_transaksi) >= :dari AND DATE(t.tanggal_transaksi) <= :sampai
             GROUP BY HOUR(t.tanggal_transaksi)
             ORDER BY n DESC, jam ASC
             LIMIT 1"
        );
        $stmt->execute([':toko_id' => $tokoId, ':dari' => $dari, ':sampai' => $sampai]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        return $r ? ['jam' => (int)$r['jam'], 'jumlah' => (int)$r['n']] : null;
    }

    /**
     * Produk terlaris pada rentang tanggal (inklusif): jumlah porsi terjual terbanyak.
     *
     * @return array<int, array{nama: string, kategori: ?string, terjual: int}>
     */
    public function produkTerlaris(int $tokoId, string $dari, string $sampai, int $batas = 3): array
    {
        $batas = max(1, min(20, $batas));
        $stmt = $this->pdo->prepare(
            "SELECT d.nama_produk AS nama, k.nama_kategori AS kategori, SUM(d.jumlah) AS terjual
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             JOIN detail_pemesanan d ON d.pemesanan_id = p.id
             LEFT JOIN produk pr ON pr.id = d.produk_id
             LEFT JOIN kategori k ON k.id = pr.kategori_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND d.status_item <> 'batal'
               AND DATE(t.tanggal_transaksi) >= :dari AND DATE(t.tanggal_transaksi) <= :sampai
             GROUP BY d.produk_id, d.nama_produk, k.nama_kategori
             ORDER BY terjual DESC, nama ASC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId, ':dari' => $dari, ':sampai' => $sampai]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[] = [
                'nama' => (string)($r['nama'] ?? '-'),
                'kategori' => $r['kategori'] !== null ? (string)$r['kategori'] : null,
                'terjual' => (int)$r['terjual']
            ];
        }

        return $hasil;
    }

    /**
     * Transaksi terbaru (termasuk yang pesanannya dibatalkan, ditandai).
     *
     * @return array<int, array{nomor_invoice: string, total: float, waktu: string, akun: ?string, jenis_akun: ?string, batal: bool}>
     */
    public function transaksiTerbaru(int $tokoId, int $batas = 5): array
    {
        $batas = max(1, min(20, $batas));
        $stmt = $this->pdo->prepare(
            "SELECT t.nomor_invoice, t.total_belanja, t.tanggal_transaksi, a.nama_akun, a.jenis AS jenis_akun, p.status_pesanan
             FROM transaksi t
             LEFT JOIN pemesanan p ON p.id = t.pemesanan_id
             LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
             WHERE p.toko_id = :toko_id
             ORDER BY t.tanggal_transaksi DESC, t.id DESC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[] = [
                'nomor_invoice' => (string)$r['nomor_invoice'],
                'total' => (float)$r['total_belanja'],
                'waktu' => (string)$r['tanggal_transaksi'],
                'akun' => $r['nama_akun'] !== null ? (string)$r['nama_akun'] : null,
                'jenis_akun' => $r['jenis_akun'] !== null ? (string)$r['jenis_akun'] : null,
                'batal' => (string)($r['status_pesanan'] ?? '') === 'batal'
            ];
        }

        return $hasil;
    }

    /**
     * Bahan untuk "Aktivitas Terbaru": tiga sumber (riwayat pesanan, riwayat stok, transaksi), masing-masing paling banyak
     * $batas baris terbaru; penggabungan dan pengurutan dilakukan DashboardService.
     *
     * @return array{pesanan: array, stok: array, transaksi: array}
     */
    public function aktivitas(int $tokoId, int $batas = 5): array
    {
        $batas = max(1, min(20, $batas));

        $stmt = $this->pdo->prepare(
            "SELECT r.aksi, r.status_baru, r.keterangan, r.dibuat_pada, p.nomor_antrian, u.nama AS pelaku
             FROM riwayat_pemesanan r
             JOIN pemesanan p ON p.id = r.pemesanan_id
             LEFT JOIN pengguna u ON u.id = r.pengguna_id
             WHERE p.toko_id = :toko_id
             ORDER BY r.dibuat_pada DESC, r.id DESC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $pesanan = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->pdo->prepare(
            "SELECT rs.jenis_pergerakan, rs.jumlah, rs.keterangan, rs.dibuat_pada,
                    bb.nama_item AS nama_item, bb.satuan AS satuan
             FROM riwayat_stok rs
             JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             WHERE bb.toko_id = :toko_id
             ORDER BY rs.dibuat_pada DESC, rs.id DESC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $stok = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->pdo->prepare(
            "SELECT t.nomor_invoice, t.total_belanja, t.tanggal_transaksi
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko_id
             ORDER BY t.tanggal_transaksi DESC, t.id DESC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $transaksi = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return ['pesanan' => $pesanan, 'stok' => $stok, 'transaksi' => $transaksi];
    }

    /**
     * Staf yang ditugaskan di toko (owner cabang dan karyawan) beserta jumlah pesanan yang mereka input hari ini
     * (pemesanan.pengguna_id = kasir yang membuat pesanan; pesanan QR Order tidak punya kasir). Database tidak mencatat shift
     * atau jam masuk, jadi tidak ada status "sedang bertugas".
     *
     * @return array<int, array{id: int, nama: string, role: string, status_akun: string, pesanan_hari_ini: int}>
     */
    public function stafToko(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.nama, u.peran AS role, u.status_akun,
                    (SELECT COUNT(*) FROM pemesanan p
                      WHERE p.pengguna_id = u.id AND p.toko_id = :toko_p AND p.status_pesanan <> 'batal'
                        AND DATE(p.tanggal) = :tanggal) AS pesanan_hari_ini
             FROM pengguna u
             WHERE u.toko_id = :toko_u AND u.peran IN ('owner_cabang', 'karyawan')
             ORDER BY (u.status_akun = 'aktif') DESC, (u.peran = 'owner_cabang') DESC, u.nama ASC
             LIMIT 20"
        );
        $stmt->execute([':toko_p' => $tokoId, ':tanggal' => $tanggal, ':toko_u' => $tokoId]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[] = [
                'id' => (int)$r['id'],
                'nama' => (string)$r['nama'],
                'role' => (string)$r['role'],
                'status_akun' => (string)$r['status_akun'],
                'pesanan_hari_ini' => (int)$r['pesanan_hari_ini']
            ];
        }

        return $hasil;
    }

    /** Pesanan yang masih menunggu / diproses (belum selesai dan belum dibatalkan). @return array{menunggu: int, diproses: int} */
    public function pesananAktif(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status_pesanan = 'menunggu' THEN 1 ELSE 0 END), 0) AS menunggu,
                COALESCE(SUM(CASE WHEN status_pesanan = 'diproses' THEN 1 ELSE 0 END), 0) AS diproses
             FROM pemesanan
             WHERE toko_id = :toko_id AND status_pesanan IN ('menunggu', 'diproses')"
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['menunggu' => 0, 'diproses' => 0];

        return ['menunggu' => (int)$r['menunggu'], 'diproses' => (int)$r['diproses']];
    }

    /** Produk aktif toko (kolom yang dibutuhkan KetersediaanService::stokProdukTersedia). */
    public function produkAktif(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_produk, stok, bahan_baku_id, mode_stok FROM produk WHERE toko_id = :toko_id AND aktif = 1 ORDER BY nama_produk ASC'
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ================================================================
       GRAFIK
       ================================================================ */

    /**
     * Penjualan per kelompok waktu. $ekspresi = ekspresi SQL pengelompok atas $kolom (mis. "DATE(t.tanggal_transaksi)"),
     * dipilih dari daftar tetap oleh pemanggil (TIDAK PERNAH dari input pengguna).
     *
     * @return array<string, array{omzet: float, transaksi: int}> kunci = nilai kelompok sebagai teks
     */
    public function penjualanKelompok(int $tokoId, string $ekspresi, string $dari, string $sebelum): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT $ekspresi AS k, COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS omzet
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal'
               AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :sebelum
             GROUP BY $ekspresi"
        );
        $stmt->execute([':toko_id' => $tokoId, ':dari' => $dari, ':sebelum' => $sebelum]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(string)$r['k']] = ['omzet' => (float)$r['omzet'], 'transaksi' => (int)$r['n']];
        }

        return $hasil;
    }

    /** Porsi terjual per kelompok waktu. @return array<string, int> */
    public function terjualKelompok(int $tokoId, string $ekspresi, string $dari, string $sebelum): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT $ekspresi AS k, COALESCE(SUM(d.jumlah), 0) AS jumlah
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             JOIN detail_pemesanan d ON d.pemesanan_id = p.id
             WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND d.status_item <> 'batal'
               AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :sebelum
             GROUP BY $ekspresi"
        );
        $stmt->execute([':toko_id' => $tokoId, ':dari' => $dari, ':sebelum' => $sebelum]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(string)$r['k']] = (int)$r['jumlah'];
        }

        return $hasil;
    }

    /** Pengeluaran operasional per kelompok waktu (ekspresi atas m.tanggal). @return array<string, float> */
    public function pengeluaranKelompok(int $tokoId, string $ekspresi, string $dari, string $sebelum): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT $ekspresi AS k, COALESCE(SUM(m.nominal_keluar), 0) AS keluar
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE a.toko_id = :toko_id AND m.transaksi_id IS NULL
               AND m.tanggal >= :dari AND m.tanggal < :sebelum
             GROUP BY $ekspresi"
        );
        $stmt->execute([':toko_id' => $tokoId, ':dari' => $dari, ':sebelum' => $sebelum]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(string)$r['k']] = (float)$r['keluar'];
        }

        return $hasil;
    }
}
