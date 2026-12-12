<?php

namespace App\Repositories\Keuangan;

use PDO;
use App\Repositories\Pelaku;

/**
 * Akses data halaman Keuangan > Mutasi Kas: tabel mutasi_kas (+ baca akun_pembayaran, transaksi, pemesanan, pelunasan_tagihan, tagihan
 * untuk keterangan). Hanya SQL; aturan bisnis ada di Services/Keuangan/MutasiKasService.
 *
 * SEJAK NORMALISASI 02-12-2026 mutasi_kas TIDAK punya toko_id: toko sebuah mutasi = toko akunnya (akun_pembayaran.toko_id). Karena itu
 * semua query toko memakai JOIN akun_pembayaran a ... WHERE a.toko_id = ?. Mutasi dengan akun_pembayaran_id NULL adalah KAS ADMIN
 * (lihat Repositories/Admin/MutasiKasAdminRepository) dan tidak pernah muncul di sini.
 *
 * Tiga macam baris mutasi_kas:
 *   transaksi_id IS NOT NULL -> dari penjualan (pembayaran / pembatalan), ditulis TransaksiRepository, TERKUNCI
 *   pelunasan_id IS NOT NULL -> dari PELUNASAN tagihan (hutang / piutang / biaya), ditulis TagihanRepository, TERKUNCI
 *   keduanya NULL            -> mutasi manual, ditulis / diubah lewat kelas ini
 */
class MutasiKasRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Satu halaman riwayat mutasi (terbaru di atas) + jumlah seluruh baris yang cocok filter.
     *
     * @param array $f q (cari: keterangan, akun, invoice, pelanggan, MUT-id), jenis ('masuk'|'keluar'|'' = semua)
     * @return array{baris: array, total: int}
     */
    public function daftar(int $tokoId, array $f, int $halaman, int $perHalaman): array
    {
        $param = [':toko_id' => $tokoId];
        $where = ['a.toko_id = :toko_id'];

        $jenis = (string)($f['jenis'] ?? '');

        if ($jenis === 'masuk') {
            $where[] = 'm.nominal_masuk > 0';
        } elseif ($jenis === 'keluar') {
            $where[] = 'm.nominal_keluar > 0';
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            // % dan _ yang diketik pengguna dicari apa adanya, bukan sebagai pola.
            $pola = '%' . addcslashes($q, '%_\\') . '%';

            // Placeholder bernama tidak boleh dipakai dua kali (ATTR_EMULATE_PREPARES = false).
            $where[] = "(a.nama_akun LIKE :q1 OR t.nomor_invoice LIKE :q2 OR pl_p.nama LIKE :q3"
                . " OR CONCAT('MUT-', LPAD(m.id, 4, '0')) LIKE :q4 OR m.keterangan LIKE :q5)";
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
            $param[':q4'] = $pola;
            $param[':q5'] = $pola;
        }

        // Pelaku: pengguna yang mencatat mutasi (mutasi_kas.pengguna_id). Baris penjualan tanpa pelaku memakai kasir pembayaran pesanannya.
        $kasirPesanan = "(SELECT ku.nama FROM riwayat_pemesanan kr JOIN pengguna ku ON ku.id = kr.pengguna_id
                           WHERE kr.pemesanan_id = t.pemesanan_id AND kr.aksi IN ('dibayar', 'piutang_lunas') ORDER BY kr.id DESC LIMIT 1)";

        $dasar = '
            FROM mutasi_kas m
            JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
            LEFT JOIN transaksi t ON t.id = m.transaksi_id
            LEFT JOIN pemesanan p ON p.id = t.pemesanan_id
            LEFT JOIN pelanggan AS pl_p ON pl_p.id = p.pelanggan_id
            LEFT JOIN pelunasan_tagihan pl ON pl.id = m.pelunasan_id
            LEFT JOIN tagihan tg ON tg.id = pl.tagihan_id
            LEFT JOIN pengguna mu ON mu.id = m.pengguna_id
            WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare("
            SELECT
                m.id, m.transaksi_id, m.pelunasan_id, m.akun_pembayaran_id, m.nominal_masuk, m.nominal_keluar, m.tanggal,
                m.keterangan,
                pl.tagihan_id, tg.nama_tagihan, tg.jenis AS jenis_tagihan, tg.pihak AS pihak_tagihan,
                COALESCE(mu.nama, $kasirPesanan) AS pelaku_nama,
                a.nama_akun, a.jenis AS jenis_akun,
                t.nomor_invoice, pl_p.nama AS nama_pelanggan, p.sumber_pesanan
            $dasar
            ORDER BY m.tanggal DESC, m.id DESC
            LIMIT " . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Tiga kartu: total saldo semua akun toko, uang masuk hari ini, uang keluar hari ini. */
    public function ringkasan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                (SELECT COALESCE(SUM(saldo), 0) FROM akun_pembayaran WHERE toko_id = :toko_akun) AS total_saldo,
                COALESCE(SUM(CASE WHEN DATE(m.tanggal) = CURDATE() THEN m.nominal_masuk ELSE 0 END), 0) AS masuk_hari_ini,
                COALESCE(SUM(CASE WHEN DATE(m.tanggal) = CURDATE() THEN m.nominal_keluar ELSE 0 END), 0) AS keluar_hari_ini
            FROM mutasi_kas m
            JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
            WHERE a.toko_id = :toko_mutasi
        ");
        $stmt->execute([':toko_akun' => $tokoId, ':toko_mutasi' => $tokoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Akun milik toko untuk pilihan di form dan hitungan saldo: utama dulu, lalu urut nama. */
    public function akunToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_akun, jenis, saldo
            FROM akun_pembayaran
            WHERE toko_id = :toko_id
            ORDER BY (utama = 'iya') DESC, nama_akun ASC, id ASC
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Satu baris mutasi milik toko (lewat akunnya). $kunci = true memakai FOR UPDATE (harus di dalam transaksi database). */
    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.transaksi_id, m.pelunasan_id, m.akun_pembayaran_id, m.nominal_masuk, m.nominal_keluar
             FROM mutasi_kas m
             JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE m.id = :id AND a.toko_id = :toko_id
             LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * Tambah mutasi manual (transaksi_id dan pelunasan_id NULL). Nominal berupa teks desimal ("150000.00").
     * Saldo akun TIDAK digeser di sini; MutasiKasService memanggil AkunPembayaranRepository::ubahSaldo.
     * $tokoId tidak disimpan (mutasi_kas tidak punya toko_id); service sudah memastikan akunnya milik toko ini.
     */
    public function tambah(int $tokoId, int $akunId, string $masuk, string $keluar, string $keterangan): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mutasi_kas (transaksi_id, pelunasan_id, akun_pembayaran_id, nominal_masuk, nominal_keluar, keterangan, pengguna_id)
             VALUES (NULL, NULL, :akun_id, :masuk, :keluar, :keterangan, :pengguna_id)'
        );
        $stmt->execute([
            ':akun_id' => $akunId,
            ':masuk' => $masuk,
            ':keluar' => $keluar,
            ':keterangan' => $keterangan,
            ':pengguna_id' => Pelaku::id()
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Ubah mutasi manual. `transaksi_id IS NULL AND pelunasan_id IS NULL` ikut dipasang di WHERE sebagai pagar terakhir:
     * baris dari penjualan / tagihan tidak akan pernah berubah lewat metode ini, apa pun yang dikirim pemanggil.
     * Waktu mutasi (tanggal) tidak diubah. Hanya mutasi yang akunnya milik toko ini.
     */
    public function perbarui(int $id, int $tokoId, int $akunId, string $masuk, string $keluar, string $keterangan): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE mutasi_kas
             SET akun_pembayaran_id = :akun_id, nominal_masuk = :masuk, nominal_keluar = :keluar, keterangan = :keterangan
             WHERE id = :id AND transaksi_id IS NULL AND pelunasan_id IS NULL
               AND akun_pembayaran_id IN (SELECT id FROM akun_pembayaran WHERE toko_id = :toko_id)'
        );
        $stmt->execute([
            ':akun_id' => $akunId,
            ':masuk' => $masuk,
            ':keluar' => $keluar,
            ':keterangan' => $keterangan,
            ':id' => $id,
            ':toko_id' => $tokoId
        ]);
    }
}
