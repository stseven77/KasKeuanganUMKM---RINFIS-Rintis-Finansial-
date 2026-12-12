<?php

namespace App\Services\Akses;

use PDO;
use Throwable;

/**
 * Penurunan paket yang MENGUNCI, tidak menghapus (05-12-2026).
 *
 * Saat paket sebuah perusahaan berubah (admin: AdminService::ubahPaket), selaraskan() menyamakan keadaan toko dan staf
 * dengan paket yang berlaku SEKARANG. Tidak ada data yang dihapus, dan hasilnya selalu bisa dibalik dengan upgrade:
 *
 *  1. TOKO melebihi batas paket (PaketService::maksToko) -> terkunci (toko.terkunci_paket = 1): hanya-baca, tidak bisa
 *     transaksi / pesanan baru (BatasPaketService, PemesananService::buat). Yang tetap aktif: toko bertipe 'utama' lebih dulu,
 *     lalu yang tertua (id terkecil). Saat batas naik, toko terkunci dibuka lagi (yang tertua lebih dulu).
 *  2. STAF yang tidak lagi didukung paket -> status_akun 'nonaktif' + pengguna.dinonaktifkan_paket = 1:
 *       - penjaga_pusat      : hanya Enterprise / Custom (PaketService::bolehPenjagaPusat)
 *       - owner_cabang, karyawan : hanya paket yang punya fitur multi kasir & staf (Bisnis ke atas) atau Custom (PaketService::bolehStaf)
 *       - staf yang ditugaskan di toko TERKUNCI (tidak ada pekerjaan yang bisa dilakukannya)
 *     Akun yang dinonaktifkan karena paket ditandai, sehingga saat paket naik lagi HANYA akun bertanda itu yang diaktifkan
 *     kembali. Akun yang dinonaktifkan owner secara manual (tanda 0) tidak pernah diaktifkan otomatis.
 *  3. Owner utama dan super admin tidak pernah disentuh. Data transaksi, produk, stok, dan riwayat tidak diubah.
 *
 * Metode ini IDEMPOTEN (aman dipanggil berulang) dan tidak memakai transaksi sendiri selain yang dibukanya di dalam.
 * Sebelum migrasi 05-12-2026 (kolom belum ada), selaraskan() mencatat galat dan mengembalikan ringkasan kosong: ubah paket
 * tidak pernah gagal karenanya.
 */
class PenurunanPaketService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Samakan toko dan staf perusahaan $perusahaanId dengan paketnya sekarang.
     *
     * @return array{toko_terkunci:int, toko_dibuka:int, staf_dinonaktifkan:int, staf_diaktifkan:int}
     */
    public function selaraskan(int $perusahaanId): array
    {
        $hasil = ['toko_terkunci' => 0, 'toko_dibuka' => 0, 'staf_dinonaktifkan' => 0, 'staf_diaktifkan' => 0];

        $stmt = $this->pdo->prepare('SELECT paket, batas_toko FROM perusahaan WHERE id = ? LIMIT 1');
        $stmt->execute([$perusahaanId]);
        $pr = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pr) {
            return $hasil;
        }

        $paket = PaketService::normalisasi($pr['paket'] ?? null);
        $maks = PaketService::maksToko($paket, isset($pr['batas_toko']) ? (int)$pr['batas_toko'] : null);

        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $terkunciBaru = $this->selaraskanToko($perusahaanId, $maks, $hasil);
            $this->selaraskanStaf($perusahaanId, $paket, $terkunciBaru, $hasil);

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            // Kolom migrasi belum ada, dll.: jangan menggagalkan perubahan paket.
            error_log('PenurunanPaketService::selaraskan: ' . $e->getMessage());

            return ['toko_terkunci' => 0, 'toko_dibuka' => 0, 'staf_dinonaktifkan' => 0, 'staf_diaktifkan' => 0];
        }

        return $hasil;
    }

    /**
     * Selaraskan semua perusahaan (sekali jalan, mis. untuk data yang sudah di paket rendah sebelum fitur ini ada).
     *
     * @return array<int, array{toko_terkunci:int, toko_dibuka:int, staf_dinonaktifkan:int, staf_diaktifkan:int}> per perusahaan_id
     */
    public function selaraskanSemua(): array
    {
        $hasil = [];

        foreach ($this->pdo->query('SELECT id FROM perusahaan ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $hasil[(int)$id] = $this->selaraskan((int)$id);
        }

        return $hasil;
    }

    /** Apakah toko ini terkunci karena melebihi batas toko paket. Kolom belum ada / galat: false (tidak memblokir apa pun). */
    public function tokoTerkunci(int $tokoId): bool
    {
        try {
            $stmt = $this->pdo->prepare('SELECT terkunci_paket FROM toko WHERE id = ? LIMIT 1');
            $stmt->execute([$tokoId]);

            return (int)$stmt->fetchColumn() === 1;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Pesan baku untuk pemilik / kasir bila toko terkunci. */
    public static function pesanTokoTerkunci(): string
    {
        return 'Toko ini dikunci (hanya-baca) karena jumlah toko melebihi batas paket Anda. '
            . 'Data tetap aman. Upgrade paket untuk membukanya kembali.';
    }

    /**
     * Kunci toko di luar batas, buka yang masuk batas.
     *
     * @return int[] id toko yang terkunci SETELAH penyelarasan
     */
    private function selaraskanToko(int $perusahaanId, int $maks, array &$hasil): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, terkunci_paket FROM toko WHERE perusahaan_id = ? ORDER BY (tipe = 'utama') DESC, id ASC"
        );
        $stmt->execute([$perusahaanId]);
        $daftar = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $terkunci = [];

        foreach ($daftar as $i => $t) {
            $harusKunci = $i >= $maks ? 1 : 0;

            if ($harusKunci === 1) {
                $terkunci[] = (int)$t['id'];
            }

            if ((int)$t['terkunci_paket'] === $harusKunci) {
                continue;
            }

            $this->pdo->prepare('UPDATE toko SET terkunci_paket = ? WHERE id = ?')->execute([$harusKunci, (int)$t['id']]);
            $hasil[$harusKunci === 1 ? 'toko_terkunci' : 'toko_dibuka']++;
        }

        return $terkunci;
    }

    /**
     * Nonaktifkan staf yang tidak didukung paket, aktifkan kembali yang tadinya dinonaktifkan paket tetapi kini didukung.
     *
     * @param int[] $tokoTerkunci id toko terkunci
     */
    private function selaraskanStaf(int $perusahaanId, string $paket, array $tokoTerkunci, array &$hasil): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, peran, toko_id, status_akun, dinonaktifkan_paket FROM pengguna
             WHERE perusahaan_id = ? AND peran IN ('penjaga_pusat', 'owner_cabang', 'karyawan')"
        );
        $stmt->execute([$perusahaanId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $didukung = $this->stafDidukung($paket, (string)$s['peran'], $s['toko_id'] !== null ? (int)$s['toko_id'] : null, $tokoTerkunci);
            $aktif = $s['status_akun'] === 'aktif';
            $oleh = (int)$s['dinonaktifkan_paket'] === 1;

            if ($aktif && !$didukung) {
                $this->pdo->prepare("UPDATE pengguna SET status_akun = 'nonaktif', dinonaktifkan_paket = 1 WHERE id = ?")->execute([(int)$s['id']]);
                $hasil['staf_dinonaktifkan']++;
            } elseif (!$aktif && $oleh && $didukung) {
                $this->pdo->prepare("UPDATE pengguna SET status_akun = 'aktif', dinonaktifkan_paket = 0 WHERE id = ?")->execute([(int)$s['id']]);
                $hasil['staf_diaktifkan']++;
            } elseif ($aktif && $oleh) {
                // Diaktifkan lagi tangan (atau sisa tanda lama) dan memang didukung: bersihkan tandanya.
                $this->pdo->prepare('UPDATE pengguna SET dinonaktifkan_paket = 0 WHERE id = ?')->execute([(int)$s['id']]);
            }
        }
    }

    /** Apakah staf berperan $peran (ditugaskan di $tokoId) masih didukung paket $paket dan toko yang tidak terkunci. */
    private function stafDidukung(string $paket, string $peran, ?int $tokoId, array $tokoTerkunci): bool
    {
        if ($peran === 'penjaga_pusat') {
            return PaketService::bolehPenjagaPusat($paket);
        }

        if (!PaketService::bolehStaf($paket)) {
            return false;
        }

        return $tokoId === null || !in_array($tokoId, $tokoTerkunci, true);
    }
}
