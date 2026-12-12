<?php

namespace App\Repositories\Transaksi;

use PDO;
use App\Repositories\Pelaku;
use App\Repositories\Toko\AkunPembayaranRepository;

/**
 * Akses data pembayaran: tabel transaksi, mutasi_kas (+ baca akun_pembayaran, detail_pemesanan;
 * tambahMutasi juga menggeser akun_pembayaran.saldo). Isi pesanan hanya ada di detail_pemesanan
 * (detail_transaksi dilepas 08-11-2026); transaksi hanya mencatat pembayarannya.
 * Hanya SQL; aturan bisnis ada di Services/Transaksi/PembayaranService.
 */
class TransaksiRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function akun(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_akun, jenis FROM akun_pembayaran WHERE id = :id AND toko_id = :toko_id LIMIT 1
        ");
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * Catat transaksi pembayaran sebuah pesanan. transaksi tidak punya toko_id (toko = toko pesanannya) dan tidak menyimpan
     * kembalian (dihitung dari jumlah_bayar - total_belanja saat dibaca).
     */
    public function tambah(
        int $pemesananId,
        int $akunId,
        string $invoice,
        float $total,
        float $jumlahBayar
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO transaksi
                (pemesanan_id, akun_pembayaran_id, nomor_invoice, total_belanja, jumlah_bayar)
            VALUES
                (:pemesanan_id, :akun_id, :invoice, :total, :bayar)
        ");
        $stmt->execute([
            ':pemesanan_id' => $pemesananId,
            ':akun_id' => $akunId,
            ':invoice' => $invoice,
            ':total' => $total,
            ':bayar' => $jumlahBayar
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Catat satu baris mutasi_kas milik sebuah transaksi (masuk = pembayaran, keluar = pembalik saat
     * dibatalkan) DAN geser saldo akunnya sebesar yang sama. Keduanya sengaja dijadikan satu titik:
     * setiap jalur yang mencatat mutasi otomatis menambah / mengurangi saldo, tanpa ada yang lupa.
     * Pemanggil wajib sudah berada di dalam transaksi database (PemesananService::denganTransaksi),
     * sehingga gagal di salah satunya membatalkan keduanya.
     */
    public function tambahMutasi(int $tokoId, int $transaksiId, int $akunId, float $masuk, float $keluar): void
    {
        // Pelaku: kasir yang sedang login. mutasi_kas tidak punya toko_id: tokonya = toko akunnya.
        $stmt = $this->pdo->prepare("
            INSERT INTO mutasi_kas (transaksi_id, akun_pembayaran_id, nominal_masuk, nominal_keluar, pengguna_id)
            VALUES (:transaksi_id, :akun_id, :masuk, :keluar, :pengguna_id)
        ");
        $stmt->execute([
            ':transaksi_id' => $transaksiId,
            ':akun_id' => $akunId,
            ':masuk' => $masuk,
            ':keluar' => $keluar,
            ':pengguna_id' => Pelaku::id()
        ]);

        // Dihitung dalam sen (bilangan bulat) agar selisihnya tidak terkena pembulatan pecahan.
        $sen = (int)round($masuk * 100) - (int)round($keluar * 100);
        $selisih = ($sen < 0 ? '-' : '') . intdiv(abs($sen), 100) . '.' . str_pad((string)(abs($sen) % 100), 2, '0', STR_PAD_LEFT);

        (new AkunPembayaranRepository($this->pdo))->ubahSaldo($akunId, $tokoId, $selisih);
    }

    /** Nama kasir yang membayar (atau melunasi piutang) pesanan $pemesananId, atau null (QR Order tanpa kasir / data lama). */
    public function namaKasir(int $pemesananId): ?string
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.nama FROM riwayat_pemesanan r JOIN pengguna u ON u.id = r.pengguna_id
             WHERE r.pemesanan_id = :id AND r.aksi IN ('dibayar', 'piutang_lunas') ORDER BY r.id DESC LIMIT 1"
        );
        $stmt->execute([':id' => $pemesananId]);
        $nama = $stmt->fetchColumn();

        return ($nama !== false && $nama !== null && $nama !== '') ? (string)$nama : null;
    }

    /** Transaksi sebuah pemesanan (null bila belum dibayar), lengkap dengan akun pembayarannya. */
    public function byPemesanan(int $pemesananId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.id, p.toko_id, t.pemesanan_id, t.akun_pembayaran_id, t.nomor_invoice, t.total_belanja,
                   t.jumlah_bayar, CASE WHEN t.jumlah_bayar > t.total_belanja THEN t.jumlah_bayar - t.total_belanja ELSE 0 END AS kembalian, t.tanggal_transaksi, a.nama_akun, a.jenis AS jenis_akun
            FROM transaksi t
            JOIN pemesanan p ON p.id = t.pemesanan_id
            LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
            WHERE t.pemesanan_id = :id
            LIMIT 1" . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $pemesananId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /* ================================================================
       RIWAYAT TRANSAKSI
       ================================================================ */

    private function kondisiRiwayat(int $tokoId, array $f, array &$param): array
    {
        $where = ['p.toko_id = :toko_id'];
        $param[':toko_id'] = $tokoId;

        switch ($f['tanggal'] ?? 'semua') {
            case 'hari_ini':
                $where[] = 'DATE(t.tanggal_transaksi) = CURDATE()';
                break;
            case 'kemarin':
                $where[] = 'DATE(t.tanggal_transaksi) = (CURDATE() - INTERVAL 1 DAY)';
                break;
            case '7_hari':
                $where[] = 't.tanggal_transaksi >= (CURDATE() - INTERVAL 6 DAY)';
                break;
            case '30_hari':
                $where[] = 't.tanggal_transaksi >= (CURDATE() - INTERVAL 29 DAY)';
                break;
            case 'custom':
                $mulai = (string)($f['mulai'] ?? '');
                $akhir = (string)($f['akhir'] ?? '');

                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai)) {
                    $where[] = 'DATE(t.tanggal_transaksi) >= :mulai';
                    $param[':mulai'] = $mulai;
                }

                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir)) {
                    $where[] = 'DATE(t.tanggal_transaksi) <= :akhir';
                    $param[':akhir'] = $akhir;
                }
                break;
            default:
        }

        $akun = (int)($f['akun'] ?? 0);

        if ($akun > 0) {
            $where[] = 't.akun_pembayaran_id = :akun';
            $param[':akun'] = $akun;
        }

        if (($f['status'] ?? '') === 'berhasil') {
            $where[] = "p.status_pesanan <> 'batal'";
        } elseif (($f['status'] ?? '') === 'dibatalkan') {
            $where[] = "p.status_pesanan = 'batal'";
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            $where[] = "(t.nomor_invoice LIKE :q1 OR pl.nama LIKE :q2 OR EXISTS (
                SELECT 1 FROM detail_pemesanan dq LEFT JOIN produk pq ON pq.id = dq.produk_id
                WHERE dq.pemesanan_id = t.pemesanan_id AND COALESCE(dq.nama_produk, pq.nama_produk) LIKE :q3))";
            $param[':q1'] = '%' . $q . '%';
            $param[':q2'] = '%' . $q . '%';
            $param[':q3'] = '%' . $q . '%';
        }

        return $where;
    }

    /** @return array{baris: array, total: int} satu halaman riwayat + jumlah seluruh baris yang cocok. */
    public function daftarRiwayat(int $tokoId, array $f, int $halaman, int $perHalaman): array
    {
        $param = [];
        $where = implode(' AND ', $this->kondisiRiwayat($tokoId, $f, $param));

        $dasar = "
            FROM transaksi t
            JOIN pemesanan p ON p.id = t.pemesanan_id
            LEFT JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
            LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
            WHERE $where
        ";

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $urut = [
            'terlama' => 't.id ASC',
            'terbesar' => 't.total_belanja DESC, t.id DESC',
            'terkecil' => 't.total_belanja ASC, t.id DESC'
        ][$f['urut'] ?? ''] ?? 't.id DESC';

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare("
            SELECT
                t.id, t.nomor_invoice, t.total_belanja, t.jumlah_bayar, CASE WHEN t.jumlah_bayar > t.total_belanja THEN t.jumlah_bayar - t.total_belanja ELSE 0 END AS kembalian, t.tanggal_transaksi,
                a.nama_akun, a.jenis AS jenis_akun,
                p.id AS pemesanan_id, pl.nama AS nama_pelanggan, p.sumber_pesanan, p.nomor_antrian, p.status_pesanan,
                (SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_pemesanan d WHERE d.pemesanan_id = p.id) AS jumlah_item,
                (SELECT u.nama FROM riwayat_pemesanan r JOIN pengguna u ON u.id = r.pengguna_id
                  WHERE r.pemesanan_id = p.id AND r.aksi IN ('dibayar', 'piutang_lunas') ORDER BY r.id DESC LIMIT 1) AS kasir
            $dasar
            ORDER BY $urut
            LIMIT " . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Ringkasan 4 kartu: total transaksi, total penjualan (tidak termasuk batal), hari ini, tunai. */
    public function ringkasan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) AS total_trx,
                COALESCE(SUM(CASE WHEN p.status_pesanan <> 'batal' THEN t.total_belanja ELSE 0 END), 0) AS total_penjualan,
                COALESCE(SUM(CASE WHEN p.status_pesanan <> 'batal' AND DATE(t.tanggal_transaksi) = CURDATE() THEN 1 ELSE 0 END), 0) AS trx_hari_ini,
                COALESCE(SUM(CASE WHEN p.status_pesanan <> 'batal' AND a.jenis = 'tunai' THEN 1 ELSE 0 END), 0) AS trx_tunai
            FROM transaksi t
            JOIN pemesanan p ON p.id = t.pemesanan_id
            LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
            WHERE p.toko_id = :toko_id
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function akunToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("SELECT id, nama_akun, jenis FROM akun_pembayaran WHERE toko_id = :toko_id ORDER BY nama_akun ASC");
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Siapa yang mencatat pembayaran sebuah pemesanan (dari riwayat_pemesanan), atau null. */
    public function kasirPembayaran(int $pemesananId): ?string
    {
        $stmt = $this->pdo->prepare("
            SELECT u.nama FROM riwayat_pemesanan r JOIN pengguna u ON u.id = r.pengguna_id
            WHERE r.pemesanan_id = :id AND r.aksi IN ('dibayar', 'piutang_lunas') ORDER BY r.id DESC LIMIT 1
        ");
        $stmt->execute([':id' => $pemesananId]);
        $nama = $stmt->fetchColumn();

        return $nama === false ? null : (string)$nama;
    }
}
