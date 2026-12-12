<?php

namespace App\Repositories\Admin;

use PDO;

/**
 * Akses data Mutasi Kas ADMIN. Hanya SQL; aturan ada di Services/Admin/MutasiKasAdminService.
 *
 * Sejak normalisasi 02-12-2026 kas admin tidak punya tabel sendiri (mutasi_kas_admin sudah digabung): ia adalah baris mutasi_kas dengan
 * akun_pembayaran_id NULL. Kas admin tidak punya "akun / dompet"; saldonya = SUM(nominal_masuk) - SUM(nominal_keluar) dari semua baris
 * kas admin (kas bersama seluruh admin). Baris mutasi_kas yang berakun toko (akun_pembayaran_id terisi) TIDAK pernah ikut di sini.
 *
 * Dua macam baris kas admin:
 *   pelunasan_id IS NOT NULL -> berasal dari pelunasan Tagihan Admin (ditulis TagihanAdminService), TERKUNCI di halaman Mutasi Kas Admin
 *   pelunasan_id IS NULL     -> mutasi manual, ditulis / diubah lewat kelas ini
 *
 * Catatan PDO: ATTR_EMULATE_PREPARES = false, jadi setiap placeholder bernama harus unik per query.
 */
class MutasiKasAdminRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Kunci semua baris admin (FOR UPDATE, urut id) supaya dua penulis kas yang berjalan bersamaan tidak sama-sama lolos
     * pemeriksaan saldo. Harus dipanggil di dalam transaksi database, sebelum membaca saldo().
     */
    public function kunciKas(): void
    {
        $this->pdo->query("SELECT id FROM pengguna WHERE peran = 'super_admin' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Saldo kas admin dalam sen (bilangan bulat; dihitung dari seluruh mutasi kas admin). */
    public function saldoSen(): int
    {
        $stmt = $this->pdo->query(
            'SELECT COALESCE(SUM(ROUND(nominal_masuk * 100)), 0) - COALESCE(SUM(ROUND(nominal_keluar * 100)), 0)
             FROM mutasi_kas WHERE akun_pembayaran_id IS NULL'
        );

        return (int)round((float)$stmt->fetchColumn());
    }

    /**
     * Satu halaman riwayat mutasi (terbaru di atas) + jumlah seluruh baris yang cocok filter.
     *
     * @param array $f q (cari: keterangan, nama tagihan, nama pencatat, MKA-id), jenis ('masuk'|'keluar'|'' = semua)
     * @return array{baris: array, total: int}
     */
    public function daftar(array $f, int $halaman, int $perHalaman): array
    {
        $param = [];
        $where = ['m.akun_pembayaran_id IS NULL'];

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

            $where[] = "(m.keterangan LIKE :q1 OR tg.nama_tagihan LIKE :q2 OR u.nama LIKE :q3 OR CONCAT('MKA-', LPAD(m.id, 4, '0')) LIKE :q4)";
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
            $param[':q4'] = $pola;
        }

        $dasar = '
            FROM mutasi_kas m
            LEFT JOIN pengguna u ON u.id = m.pengguna_id
            LEFT JOIN pelunasan_tagihan pl ON pl.id = m.pelunasan_id
            LEFT JOIN tagihan tg ON tg.id = pl.tagihan_id
            WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare('
            SELECT m.id, m.pelunasan_id, pl.tagihan_id, m.nominal_masuk, m.nominal_keluar, m.tanggal, m.keterangan,
                   u.nama AS oleh, tg.nama_tagihan, tg.jenis AS jenis_tagihan, tg.pihak AS pihak_tagihan, tg.sumber AS sumber_tagihan
            ' . $dasar . '
            ORDER BY m.tanggal DESC, m.id DESC
            LIMIT ' . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Tiga kartu: saldo kas admin, uang masuk hari ini, uang keluar hari ini. */
    public function ringkasan(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                COALESCE(SUM(nominal_masuk), 0) - COALESCE(SUM(nominal_keluar), 0) AS total_saldo,
                COALESCE(SUM(CASE WHEN DATE(tanggal) = CURDATE() THEN nominal_masuk ELSE 0 END), 0) AS masuk_hari_ini,
                COALESCE(SUM(CASE WHEN DATE(tanggal) = CURDATE() THEN nominal_keluar ELSE 0 END), 0) AS keluar_hari_ini
            FROM mutasi_kas
            WHERE akun_pembayaran_id IS NULL
        ");

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Satu baris mutasi kas admin. $kunci = true memakai FOR UPDATE (harus di dalam transaksi database). */
    public function cari(int $id, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, pengguna_id, pelunasan_id, nominal_masuk, nominal_keluar
             FROM mutasi_kas WHERE id = :id AND akun_pembayaran_id IS NULL LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * Tambah satu mutasi kas admin. $pelunasanId null = mutasi manual. Nominal berupa teks desimal ("150000.00").
     * Dipakai juga TagihanAdminService untuk uang yang bergerak karena pelunasan (di dalam transaksi miliknya).
     */
    public function tambah(?int $userId, ?int $pelunasanId, string $masuk, string $keluar, string $keterangan): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mutasi_kas (pengguna_id, pelunasan_id, akun_pembayaran_id, nominal_masuk, nominal_keluar, keterangan)
             VALUES (:pengguna_id, :pelunasan_id, NULL, :masuk, :keluar, :keterangan)'
        );
        $stmt->execute([
            ':pengguna_id' => $userId,
            ':pelunasan_id' => $pelunasanId,
            ':masuk' => $masuk,
            ':keluar' => $keluar,
            ':keterangan' => function_exists('mb_substr') ? mb_substr($keterangan, 0, 255) : substr($keterangan, 0, 255)
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Ubah mutasi manual. `pelunasan_id IS NULL` dan `akun_pembayaran_id IS NULL` ikut dipasang di WHERE sebagai pagar terakhir: baris yang
     * berasal dari pelunasan atau milik toko tidak akan pernah berubah lewat metode ini. Waktu mutasi (tanggal) dan pencatat tidak diubah.
     */
    public function perbarui(int $id, string $masuk, string $keluar, string $keterangan): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE mutasi_kas
             SET nominal_masuk = :masuk, nominal_keluar = :keluar, keterangan = :keterangan
             WHERE id = :id AND pelunasan_id IS NULL AND akun_pembayaran_id IS NULL'
        );
        $stmt->execute([':masuk' => $masuk, ':keluar' => $keluar, ':keterangan' => $keterangan, ':id' => $id]);
    }
}
