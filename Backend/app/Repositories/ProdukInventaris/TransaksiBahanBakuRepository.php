<?php

namespace App\Repositories\ProdukInventaris;

use PDO;
use App\Repositories\Pelaku;

/**
 * Akses data transaksi_bahan_baku dan detail_transaksi_bahan_baku (pembelian / masuk bahan baku, 10-12-2026).
 * Hanya SQL; aturan bisnis ada di Services/ProdukInventaris/TransaksiBahanBakuService.
 *
 * Stok bahan ditulis lewat BahanBakuRepository + StokService, mutasi kas lewat MutasiKasService.
 * Transaksi TIDAK punya edit / hapus pada tahap ini.
 */
class TransaksiBahanBakuRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Satu halaman nota (terbaru di atas) + jumlah seluruh nota yang cocok filter.
     * Akun diambil dari mutasi kas keluar nota itu (satu nota paling banyak satu mutasi).
     *
     * @param array $f q (nomor nota / pihak), dari, sampai (Y-m-d; kosong = tanpa batas)
     * @return array{baris: array, total: int}
     */
    public function daftar(int $tokoId, array $f, int $halaman, int $perHalaman): array
    {
        $param = [':toko_id' => $tokoId];
        $where = ['t.toko_id = :toko_id'];

        if (($f['dari'] ?? '') !== '') {
            $where[] = 't.tanggal >= :dari';
            $param[':dari'] = $f['dari'];
        }

        if (($f['sampai'] ?? '') !== '') {
            $where[] = 't.tanggal <= :sampai';
            $param[':sampai'] = $f['sampai'];
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            // % dan _ yang diketik pengguna dicari apa adanya. Placeholder tidak dipakai dua kali (ATTR_EMULATE_PREPARES = false).
            $pola = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(t.nomor_nota LIKE :q1 OR t.pihak LIKE :q2)';
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
        }

        $dasar = '
            FROM transaksi_bahan_baku t
            LEFT JOIN mutasi_kas m ON m.transaksi_bahan_baku_id = t.id
            LEFT JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
            WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) ' . $dasar);
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.nomor_nota, t.tanggal, t.pihak, t.total_biaya, t.status_stok, t.masuk_stok_pada,
                    a.nama_akun AS akun_nama,
                    (SELECT COUNT(*) FROM detail_transaksi_bahan_baku d WHERE d.transaksi_bahan_baku_id = t.id) AS jumlah_baris
             ' . $dasar . '
             ORDER BY t.tanggal DESC, t.id DESC
             LIMIT ' . (int)$perHalaman . ' OFFSET ' . (int)$offset
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** Satu nota milik toko beserta akun pembayarannya (untuk tampilan detail; tanpa kunci). */
    public function headerDenganAkun(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.nomor_nota, t.pihak, t.tanggal, t.total_biaya, t.catatan, t.status_stok, t.masuk_stok_pada,
                    a.nama_akun AS akun_nama
             FROM transaksi_bahan_baku t
             LEFT JOIN mutasi_kas m ON m.transaksi_bahan_baku_id = t.id
             LEFT JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             WHERE t.id = :id AND t.toko_id = :toko_id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Satu nota milik toko. $kunci = true memakai FOR UPDATE (harus di dalam transaksi database). Tanpa join agar kunci tidak meluas. */
    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, nomor_nota, pihak, tanggal, total_biaya, catatan, status_stok, masuk_stok_pada
             FROM transaksi_bahan_baku
             WHERE id = :id AND toko_id = :toko_id
             LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Baris detail satu nota, urut masuknya. */
    public function detailBaris(int $transaksiId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, bahan_baku_id, isi, jumlah_input, harga_satuan
             FROM detail_transaksi_bahan_baku
             WHERE transaksi_bahan_baku_id = :id
             ORDER BY id ASC'
        );
        $stmt->execute([':id' => $transaksiId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Apakah toko sudah punya nota dengan nomor itu. */
    public function nomorNotaAda(int $tokoId, string $nomor): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM transaksi_bahan_baku
             WHERE toko_id = :toko_id AND nomor_nota = :nomor
             LIMIT 1'
        );
        $stmt->execute([':toko_id' => $tokoId, ':nomor' => $nomor]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Tambah header nota. $sudahMasuk = true -> status sudah_masuk dan masuk_stok_pada = sekarang; false -> belum_masuk.
     * Total dihitung service dari baris (teks desimal, mis. "150000.00"). pengguna_id dari sesi.
     */
    public function tambahNota(int $tokoId, string $nomor, ?string $pihak, string $tanggal, string $total, ?string $catatan, bool $sudahMasuk): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO transaksi_bahan_baku (toko_id, nomor_nota, pihak, tanggal, total_biaya, catatan, status_stok, masuk_stok_pada, pengguna_id)
             VALUES (:toko_id, :nomor, :pihak, :tanggal, :total, :catatan, :status, ' . ($sudahMasuk ? 'NOW()' : 'NULL') . ', :pengguna_id)'
        );
        $stmt->execute([
            ':toko_id' => $tokoId,
            ':nomor' => $nomor,
            ':pihak' => $pihak,
            ':tanggal' => $tanggal,
            ':total' => $total,
            ':catatan' => $catatan,
            ':status' => $sudahMasuk ? 'sudah_masuk' : 'belum_masuk',
            ':pengguna_id' => Pelaku::id()
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Tambah satu baris detail. $isi = JSON snapshot {"nama","satuan","jumlah","harga_satuan"} (nama tetap tampil bila bahan dihapus).
     * $bahanId boleh null bila bahan sudah tidak ada (FK SET NULL).
     */
    public function tambahDetail(int $transaksiId, ?int $bahanId, string $isi, string $jumlah, string $harga): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO detail_transaksi_bahan_baku (transaksi_bahan_baku_id, bahan_baku_id, isi, jumlah_input, harga_satuan)
             VALUES (:transaksi_id, :bahan_id, :isi, :jumlah, :harga)'
        );
        $stmt->execute([
            ':transaksi_id' => $transaksiId,
            ':bahan_id' => $bahanId,
            ':isi' => $isi,
            ':jumlah' => $jumlah,
            ':harga' => $harga
        ]);
    }

    /**
     * Tandai nota sudah masuk stok. Hanya berhasil bila statusnya masih belum_masuk (cegah ganda).
     * @return bool true bila tepat satu baris berubah
     */
    public function tandaiSudahMasuk(int $id, int $tokoId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE transaksi_bahan_baku
             SET status_stok = 'sudah_masuk', masuk_stok_pada = NOW()
             WHERE id = :id AND toko_id = :toko_id AND status_stok = 'belum_masuk'"
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount() === 1;
    }

    /** Bahan baku aktif milik toko untuk pilihan baris di form. */
    public function bahanAktif(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_item, satuan
             FROM bahan_baku
             WHERE toko_id = :toko_id AND aktif = 1
             ORDER BY nama_item ASC, id ASC'
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
