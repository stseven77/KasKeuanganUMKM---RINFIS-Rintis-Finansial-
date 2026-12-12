<?php

namespace App\Repositories\Pengguna;

use PDO;

/**
 * Akses tabel masukan_website (dulu feedback_website): masukan pengguna (owner, owner cabang, karyawan) untuk WEBSITE Rinfis, bukan
 * ulasan pelanggan toko (itu tabel ulasan_pelanggan, FeedbackRepository).
 *
 * Kolom: id, pengguna_id, kategori, bintang, komentar, status, ditinjau_pada, dibuat_pada (normalisasi 02-12-2026).
 *
 * Semua nilai masuk lewat placeholder (PDO::ATTR_EMULATE_PREPARES = false, jadi setiap nama placeholder dipakai sekali).
 * Angka LIMIT / OFFSET dipaksa int lalu ditulis langsung (pola yang sama dengan repository lain).
 */
class FeedbackWebsiteRepository
{
    public const KATEGORI = ['saran_fitur', 'laporan_bug', 'performa', 'pujian', 'lainnya'];
    public const STATUS = ['baru', 'dibaca', 'selesai'];

    private PDO $pdo;
    private ?bool $skemaSiap = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Apakah tabel masukan_website dengan kolom kategori, status, dan ditinjau_pada sudah ada. */
    public function skemaSiap(): bool
    {
        if ($this->skemaSiap !== null) {
            return $this->skemaSiap;
        }

        $ada = [];

        foreach ($this->pdo->query('SHOW COLUMNS FROM masukan_website')->fetchAll(PDO::FETCH_ASSOC) as $kolom) {
            $ada[(string)$kolom['Field']] = true;
        }

        $this->skemaSiap = isset($ada['kategori'], $ada['status'], $ada['ditinjau_pada']);

        return $this->skemaSiap;
    }

    /* ================================================================
       PENGGUNA
       ================================================================ */

    public function simpan(int $userId, string $kategori, int $bintang, string $komentar): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO masukan_website (pengguna_id, kategori, bintang, komentar)
             VALUES (:pengguna_id, :kategori, :bintang, :komentar)'
        );
        $stmt->execute([
            ':pengguna_id' => $userId,
            ':kategori' => $kategori,
            ':bintang' => $bintang,
            ':komentar' => $komentar
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Jumlah masukan yang sudah dikirim user hari ini (tanggal server MySQL), untuk batas harian anti-spam. */
    public function jumlahHariIni(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM masukan_website WHERE pengguna_id = :pengguna_id AND dibuat_pada >= CURDATE()');
        $stmt->execute([':pengguna_id' => $userId]);

        return (int)$stmt->fetchColumn();
    }

    /** Masukan milik satu user (terbaru dulu), untuk daftar "Riwayat masukan Anda". */
    public function riwayatUser(int $userId, int $batas = 10): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kategori, bintang, komentar, status, dibuat_pada
             FROM masukan_website
             WHERE pengguna_id = :pengguna_id
             ORDER BY dibuat_pada DESC, id DESC
             LIMIT ' . (int)$batas
        );
        $stmt->execute([':pengguna_id' => $userId]);

        return $stmt->fetchAll();
    }

    /* ================================================================
       ADMIN
       ================================================================ */

    /**
     * Susun WHERE + parameter dari filter admin.
     *   kelompok : 'perbaikan' (semua kategori selain pujian) | 'pujian'
     *   kategori : salah satu KATEGORI
     *   status   : salah satu STATUS
     *   bintang  : 1-5
     *   q        : kata kunci pada komentar, nama, atau email pengirim
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    private function saring(array $filter): array
    {
        $syarat = [];
        $param = [];

        $kelompok = (string)($filter['kelompok'] ?? '');

        if ($kelompok === 'pujian') {
            $syarat[] = "f.kategori = 'pujian'";
        } elseif ($kelompok === 'perbaikan') {
            $syarat[] = "f.kategori <> 'pujian'";
        }

        $kategori = (string)($filter['kategori'] ?? '');

        if (in_array($kategori, self::KATEGORI, true)) {
            $syarat[] = 'f.kategori = :kategori';
            $param[':kategori'] = $kategori;
        }

        $status = (string)($filter['status'] ?? '');

        if (in_array($status, self::STATUS, true)) {
            $syarat[] = 'f.status = :status';
            $param[':status'] = $status;
        }

        $bintang = (int)($filter['bintang'] ?? 0);

        if ($bintang >= 1 && $bintang <= 5) {
            $syarat[] = 'f.bintang = :bintang';
            $param[':bintang'] = $bintang;
        }

        $q = trim((string)($filter['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $syarat[] = '(f.komentar LIKE :q1 OR u.nama LIKE :q2 OR u.email LIKE :q3)';
            $param[':q1'] = $like;
            $param[':q2'] = $like;
            $param[':q3'] = $like;
        }

        return [$syarat ? ' WHERE ' . implode(' AND ', $syarat) : '', $param];
    }

    public function hitung(array $filter): int
    {
        [$where, $param] = $this->saring($filter);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM masukan_website f LEFT JOIN pengguna u ON u.id = f.pengguna_id' . $where);
        $stmt->execute($param);

        return (int)$stmt->fetchColumn();
    }

    /** Satu halaman masukan beserta pengirimnya (terbaru dulu). */
    public function daftar(array $filter, int $perHalaman, int $offset): array
    {
        [$where, $param] = $this->saring($filter);

        $stmt = $this->pdo->prepare(
            'SELECT f.id, f.pengguna_id, f.kategori, f.bintang, f.komentar, f.status, f.ditinjau_pada, f.dibuat_pada,
                    u.nama, u.email, u.peran AS role, pr.paket
             FROM masukan_website f
             LEFT JOIN pengguna u ON u.id = f.pengguna_id
             LEFT JOIN perusahaan pr ON pr.id = u.perusahaan_id' . $where . '
             ORDER BY f.dibuat_pada DESC, f.id DESC
             LIMIT ' . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return $stmt->fetchAll();
    }

    /**
     * Angka ringkasan seluruh masukan (tidak ikut filter):
     * total, rata-rata bintang, baru, pujian, perbaikan, perbaikan_terbuka (belum 'selesai'),
     * per_bintang [1..5 => jumlah], per_kategori [kategori => jumlah].
     */
    public function ringkasan(): array
    {
        $a = $this->pdo->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(AVG(bintang), 0) AS rata,
                    COALESCE(SUM(CASE WHEN status = 'baru' THEN 1 ELSE 0 END), 0) AS baru,
                    COALESCE(SUM(CASE WHEN kategori = 'pujian' THEN 1 ELSE 0 END), 0) AS pujian,
                    COALESCE(SUM(CASE WHEN kategori <> 'pujian' THEN 1 ELSE 0 END), 0) AS perbaikan,
                    COALESCE(SUM(CASE WHEN kategori <> 'pujian' AND status <> 'selesai' THEN 1 ELSE 0 END), 0) AS perbaikan_terbuka
             FROM masukan_website"
        )->fetch() ?: [];

        $perBintang = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

        foreach ($this->pdo->query('SELECT bintang, COUNT(*) AS n FROM masukan_website GROUP BY bintang')->fetchAll() as $b) {
            $k = (int)$b['bintang'];

            if (isset($perBintang[$k])) {
                $perBintang[$k] = (int)$b['n'];
            }
        }

        $perKategori = array_fill_keys(self::KATEGORI, 0);

        foreach ($this->pdo->query('SELECT kategori, COUNT(*) AS n FROM masukan_website GROUP BY kategori')->fetchAll() as $k) {
            if (isset($perKategori[$k['kategori']])) {
                $perKategori[$k['kategori']] = (int)$k['n'];
            }
        }

        return [
            'total' => (int)($a['total'] ?? 0),
            'rata' => round((float)($a['rata'] ?? 0), 1),
            'baru' => (int)($a['baru'] ?? 0),
            'pujian' => (int)($a['pujian'] ?? 0),
            'perbaikan' => (int)($a['perbaikan'] ?? 0),
            'perbaikan_terbuka' => (int)($a['perbaikan_terbuka'] ?? 0),
            'per_bintang' => $perBintang,
            'per_kategori' => $perKategori
        ];
    }

    /** Ubah status satu masukan. 'baru' mengosongkan waktu tinjau; status lain mencatat waktu sekarang. true bila barisnya ada. */
    public function ubahStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE masukan_website
             SET status = :status, ditinjau_pada = ' . ($status === 'baru' ? 'NULL' : 'NOW()') . '
             WHERE id = :id'
        );
        $stmt->execute([':status' => $status, ':id' => $id]);

        // rowCount 0 juga terjadi bila statusnya sudah sama; cek keberadaan baris agar tidak salah lapor.
        if ($stmt->rowCount() > 0) {
            return true;
        }

        $cek = $this->pdo->prepare('SELECT COUNT(*) FROM masukan_website WHERE id = :id');
        $cek->execute([':id' => $id]);

        return (int)$cek->fetchColumn() > 0;
    }
}
