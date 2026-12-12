<?php

namespace App\Repositories\Operasional;

use PDO;

/**
 * Akses data ulasan pelanggan: tabel ulasan_pelanggan (dulu feedback_pelanggan_usaha) + baca pemesanan dan transaksi untuk keterangan
 * tiap baris. Hanya SQL; aturan bisnis ada di Services/Operasional/FeedbackService.
 *
 * Skema (normalisasi 02-12-2026): id, pemesanan_id (NOT NULL, UNIK: satu pesanan dinilai sekali), bintang tinyint, komentar (NULL),
 * dibuat_pada. Toko, nama pelanggan, dan transaksi TIDAK disimpan lagi: semuanya dibaca lewat pesanannya (pemesanan.toko_id,
 * pelanggan.nama lewat pemesanan.pelanggan_id, transaksi.pemesanan_id).
 *
 * Semua baca daftar WAJIB membatasi pemesanan.toko_id: ulasan toko lain tidak pernah ikut terbaca.
 */
class FeedbackRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Ulasan yang sudah ada untuk sebuah pesanan (null bila belum). Dipakai agar satu pesanan hanya dinilai sekali (kolom pemesanan_id
     * juga punya indeks unik sebagai pagar terakhir).
     *
     * @return array{id:int, bintang:int, komentar:?string}|null
     */
    public function cariUntuk(int $pemesananId): ?array
    {
        if ($pemesananId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT id, bintang, komentar FROM ulasan_pelanggan WHERE pemesanan_id = :pemesanan_id LIMIT 1');
        $stmt->execute([':pemesanan_id' => $pemesananId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * Transaksi toko ini menurut nomor invoice (nomor_invoice unik). Kasir mengirim invoice dari struk,
     * server yang menurunkan pemesanan_id, jadi kasir tidak bisa menunjuk transaksi toko lain.
     *
     * @return array{id:int, pemesanan_id:int}|null
     */
    public function cariTransaksiByInvoice(int $tokoId, string $invoice): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.pemesanan_id
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko_id AND t.nomor_invoice = :invoice LIMIT 1'
        );
        $stmt->execute([':toko_id' => $tokoId, ':invoice' => $invoice]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Pesanan ini sudah ditandai "tidak ada rating" oleh kasir? (riwayat_pemesanan aksi rating_dilewati) */
    public function sudahDilewati(int $pemesananId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM riwayat_pemesanan WHERE pemesanan_id = :id AND aksi = 'rating_dilewati' LIMIT 1"
        );
        $stmt->execute([':id' => $pemesananId]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Daftar kasir "Lunas, menunggu dipanggil / rating": pesanan KASIR yang sudah dibayar, belum dibatalkan, belum
     * dinilai dan belum ditandai "tidak ada rating", dibuat dalam $jam jam terakhir. Yang sudah selesai (siap dinilai)
     * di atas, paling lama menunggu dulu; sisanya menunggu / diproses menurut nomor antrean.
     *
     * Pesanan QR Order tidak ada di sini: penilaiannya hanya dari halaman pesan pelanggan.
     */
    public function daftarMenungguRating(int $tokoId, int $jam = 12, int $batas = 60): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.nomor_antrian, pl.nama AS nama_pelanggan, p.status_pesanan, p.tanggal, p.selesai_pada,
                    t.nomor_invoice, t.total_belanja
             FROM pemesanan p
             LEFT JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
             INNER JOIN transaksi t ON t.pemesanan_id = p.id
             WHERE p.toko_id = :toko_id
               AND p.sumber_pesanan = 'kasir'
               AND p.status_pesanan IN ('menunggu', 'diproses', 'selesai')
               AND p.tanggal >= (NOW() - INTERVAL " . (int)$jam . " HOUR)
               AND NOT EXISTS (SELECT 1 FROM ulasan_pelanggan f WHERE f.pemesanan_id = p.id)
               AND NOT EXISTS (SELECT 1 FROM riwayat_pemesanan r WHERE r.pemesanan_id = p.id AND r.aksi = 'rating_dilewati')
             ORDER BY (p.status_pesanan = 'selesai') DESC, COALESCE(p.selesai_pada, p.tanggal) ASC, p.id ASC
             LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Ulasan milik pesanan berkode lacak tertentu (halaman pelanggan); null bila belum ada. */
    public function cariByKodeLacak(string $kode): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.bintang, f.komentar
             FROM ulasan_pelanggan f
             INNER JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE p.kode_lacak = :kode
             LIMIT 1'
        );
        $stmt->execute([':kode' => $kode]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** @return int id baris baru */
    public function tambah(int $pemesananId, int $bintang, ?string $komentar): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ulasan_pelanggan (pemesanan_id, bintang, komentar)
             VALUES (:pemesanan_id, :bintang, :komentar)'
        );
        $stmt->bindValue(':pemesanan_id', $pemesananId, PDO::PARAM_INT);
        $stmt->bindValue(':bintang', $bintang, PDO::PARAM_INT);
        $stmt->bindValue(':komentar', $komentar, $komentar === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Satu halaman ulasan toko (terbaru di atas) + jumlah seluruh baris yang cocok filter.
     *
     * @param array $f q (cari nama / komentar / invoice), bintang (1-5, 0 = semua)
     * @return array{baris: array, total: int}
     */
    public function daftar(int $tokoId, array $f, int $halaman, int $perHalaman): array
    {
        $param = [':toko_id' => $tokoId];
        $where = ['p.toko_id = :toko_id'];

        $bintang = (int)($f['bintang'] ?? 0);

        if ($bintang >= 1 && $bintang <= 5) {
            $where[] = 'f.bintang = :bintang';
            $param[':bintang'] = $bintang;
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            // % dan _ yang diketik pengguna dicari apa adanya, bukan sebagai pola.
            $pola = '%' . addcslashes($q, '%_\\') . '%';

            // Placeholder bernama tidak boleh dipakai dua kali (ATTR_EMULATE_PREPARES = false).
            $where[] = '(pl.nama LIKE :q1 OR f.komentar LIKE :q2 OR t.nomor_invoice LIKE :q3)';
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
        }

        $dasar = '
            FROM ulasan_pelanggan f
            JOIN pemesanan p ON p.id = f.pemesanan_id
            LEFT JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
            LEFT JOIN transaksi t ON t.pemesanan_id = f.pemesanan_id
            WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare('
            SELECT
                f.id, t.id AS transaksi_id, f.pemesanan_id, pl.nama AS nama_pelanggan, f.bintang, f.komentar, f.dibuat_pada,
                p.nomor_antrian, p.sumber_pesanan,
                t.nomor_invoice
            ' . $dasar . '
            ORDER BY f.dibuat_pada DESC, f.id DESC
            LIMIT ' . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * Ringkasan seluruh ulasan toko (tanpa filter): jumlah per bintang 1-5, jumlah yang memakai komentar.
     *
     * @return array{per_bintang: array<int,int>, dengan_komentar: int}
     */
    public function ringkasan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.bintang, COUNT(*) AS n
             FROM ulasan_pelanggan f
             JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE p.toko_id = :toko_id
             GROUP BY f.bintang'
        );
        $stmt->execute([':toko_id' => $tokoId]);

        $per = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $b = (int)$r['bintang'];

            if (isset($per[$b])) {
                $per[$b] = (int)$r['n'];
            }
        }

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM ulasan_pelanggan f
             JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE p.toko_id = :toko_id AND f.komentar IS NOT NULL AND f.komentar <> ''"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return ['per_bintang' => $per, 'dengan_komentar' => (int)$stmt->fetchColumn()];
    }

    /* ================================================================
       BANYAK TOKO (halaman-multicabang/feedback.php, 11-11-2026)
       Pemanggil memberi daftar toko_id yang SUDAH divalidasi milik owner itu; daftar kosong = hasil kosong.
       ================================================================ */

    /**
     * Potongan SQL "kolom IN (:tk0, :tk1, ...)" + isi parameternya (placeholder bernama unik).
     *
     * @param int[] $tokoIds tidak boleh kosong
     */
    private function sqlDalamToko(string $kolom, array $tokoIds, array &$param): string
    {
        $nama = [];

        foreach (array_values($tokoIds) as $i => $id) {
            $kunci = ':tk' . $i;
            $param[$kunci] = (int)$id;
            $nama[] = $kunci;
        }

        return $kolom . ' IN (' . implode(', ', $nama) . ')';
    }

    /**
     * Satu halaman ulasan dari beberapa toko (terbaru di atas) + nama tokonya.
     *
     * @param int[] $tokoIds
     * @param array $f q, bintang (1-5, 0 = semua)
     * @return array{baris: array, total: int}
     */
    public function daftarSemuaToko(array $tokoIds, array $f, int $halaman, int $perHalaman): array
    {
        if (!$tokoIds) {
            return ['baris' => [], 'total' => 0];
        }

        $param = [];
        $where = [$this->sqlDalamToko('p.toko_id', $tokoIds, $param)];

        $bintang = (int)($f['bintang'] ?? 0);

        if ($bintang >= 1 && $bintang <= 5) {
            $where[] = 'f.bintang = :bintang';
            $param[':bintang'] = $bintang;
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            $pola = '%' . addcslashes($q, '%_\\') . '%';

            $where[] = '(pl.nama LIKE :q1 OR f.komentar LIKE :q2 OR t.nomor_invoice LIKE :q3)';
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
        }

        $dasar = '
            FROM ulasan_pelanggan f
            JOIN pemesanan p ON p.id = f.pemesanan_id
            JOIN toko tk ON tk.id = p.toko_id
            LEFT JOIN pelanggan AS pl ON pl.id = p.pelanggan_id
            LEFT JOIN transaksi t ON t.pemesanan_id = f.pemesanan_id
            WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare('
            SELECT
                f.id, p.toko_id, t.id AS transaksi_id, f.pemesanan_id, pl.nama AS nama_pelanggan, f.bintang, f.komentar, f.dibuat_pada,
                tk.nama_toko,
                p.nomor_antrian, p.sumber_pesanan,
                t.nomor_invoice
            ' . $dasar . '
            ORDER BY f.dibuat_pada DESC, f.id DESC
            LIMIT ' . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * Ringkasan ulasan gabungan beberapa toko (tanpa filter cari / bintang).
     *
     * @param int[] $tokoIds
     * @return array{per_bintang: array<int,int>, dengan_komentar: int}
     */
    public function ringkasanSemuaToko(array $tokoIds): array
    {
        $per = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

        if (!$tokoIds) {
            return ['per_bintang' => $per, 'dengan_komentar' => 0];
        }

        $param = [];
        $dalam = $this->sqlDalamToko('p.toko_id', $tokoIds, $param);

        $stmt = $this->pdo->prepare(
            'SELECT f.bintang, COUNT(*) AS n
             FROM ulasan_pelanggan f
             JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE ' . $dalam . ' GROUP BY f.bintang'
        );
        $stmt->execute($param);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $b = (int)$r['bintang'];

            if (isset($per[$b])) {
                $per[$b] = (int)$r['n'];
            }
        }

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM ulasan_pelanggan f
             JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE " . $dalam . " AND f.komentar IS NOT NULL AND f.komentar <> ''"
        );
        $stmt->execute($param);

        return ['per_bintang' => $per, 'dengan_komentar' => (int)$stmt->fetchColumn()];
    }

    /**
     * Jumlah, rata-rata bintang, dan jumlah penilaian rendah (1-2 bintang) PER toko.
     *
     * @param int[] $tokoIds
     * @return array<int, array{total: int, rata: float, rendah: int}> kunci = toko_id; toko tanpa ulasan tidak ada
     */
    public function ringkasanPerToko(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $param = [];
        $dalam = $this->sqlDalamToko('p.toko_id', $tokoIds, $param);

        $stmt = $this->pdo->prepare(
            'SELECT p.toko_id, COUNT(*) AS n, AVG(f.bintang) AS rata,
                    SUM(CASE WHEN f.bintang <= 2 THEN 1 ELSE 0 END) AS rendah
             FROM ulasan_pelanggan f
             JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE ' . $dalam . '
             GROUP BY p.toko_id'
        );
        $stmt->execute($param);

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['toko_id']] = [
                'total' => (int)$r['n'],
                'rata' => (float)$r['rata'],
                'rendah' => (int)$r['rendah']
            ];
        }

        return $hasil;
    }
}
