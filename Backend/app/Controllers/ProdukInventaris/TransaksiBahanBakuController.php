<?php

namespace App\Controllers\ProdukInventaris;

use App\Controllers\Transaksi\DasarTransaksiController;
use App\Services\ProdukInventaris\TransaksiBahanBakuService;
use App\Services\Toko\AksesService;

/**
 * Endpoint JSON halaman Produk & Inventaris > Transaksi Bahan Baku (process/produk-inventaris/transaksi_bahan_baku_process.php).
 * Gerbang: login + toko boleh diakses + halaman boleh dibuka (katalog 'transaksi_bahan_baku.php'); aksi menulis juga
 * wajib POST + token CSRF dan peran yang boleh mencatat uang keluar (owner, owner cabang, penjaga pusat).
 *
 *   Baca : daftar  (semua yang boleh membuka halaman) -> baris nota + akun + bahan aktif + hak kelola
 *          detail  (semua yang boleh membuka halaman) -> header nota + baris
 *   Tulis: simpan (pembelian baru), masuk_stok (nota belum_masuk -> sudah_masuk)
 */
class TransaksiBahanBakuController extends DasarTransaksiController
{
    private const PER_HALAMAN = 15;

    /** Halaman ini ikut menjaga endpoint-nya (katalog HalamanService). */
    protected function halamanSyarat(): ?string
    {
        return 'transaksi_bahan_baku.php';
    }

    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 10-12-2026 (database/migrations/normalisasi) sudah dijalankan.';
    }

    public function tangani(): void
    {
        $aksi = $this->param('aksi');

        if (!in_array($aksi, ['daftar', 'detail', 'simpan', 'masuk_stok'], true)) {
            $this->tidakDikenal();
        }

        $menulis = in_array($aksi, ['simpan', 'masuk_stok'], true);
        [$userId, $tokoId] = $this->gerbang($menulis);

        $alasan = (new AksesService($this->pdo))
            ->alasanKelolaKeuanganDitolak($userId, 'mencatat pembelian bahan baku');

        if ($menulis) {
            if ($alasan !== null) {
                $this->gagal($alasan, 403);
            }

            $this->kirim(fn () => $this->tulis($aksi, $tokoId));

            return;
        }

        if ($aksi === 'detail') {
            $this->kirim(fn () => (new TransaksiBahanBakuService($this->pdo))
                ->detail($tokoId, (int)$this->param('id', '0')));

            return;
        }

        $this->kirim(fn () => $this->daftar($tokoId, $alasan === null));
    }

    /** Aksi tulis: simpan nota baru atau masukkan stok nota yang belum masuk. */
    private function tulis(string $aksi, int $tokoId): array
    {
        $svc = new TransaksiBahanBakuService($this->pdo);

        if ($aksi === 'masuk_stok') {
            return ['pesan' => $svc->masukkanKeStok($tokoId, (int)$this->param('id', '0'))];
        }

        $hasil = $svc->simpan($tokoId, $_POST);

        return ['pesan' => $hasil['pesan'], 'id' => $hasil['id']];
    }

    private function daftar(int $tokoId, bool $bisaKelola): array
    {
        $svc = new TransaksiBahanBakuService($this->pdo);
        $halaman = max(1, (int)$this->param('halaman', '1'));
        $rentang = TransaksiBahanBakuService::rentangPeriode($this->param('periode'));

        $hasil = $svc->daftar(
            $tokoId,
            ['q' => $this->param('q'), 'dari' => $rentang['dari'], 'sampai' => $rentang['sampai']],
            $halaman,
            self::PER_HALAMAN
        );

        $baris = [];

        foreach ($hasil['baris'] as $b) {
            $baris[] = [
                'id' => (int)$b['id'],
                'nomor_nota' => (string)$b['nomor_nota'],
                'tanggal' => (string)$b['tanggal'],
                'pihak' => (string)($b['pihak'] ?? ''),
                'total' => (float)$b['total_biaya'],
                'jumlah_baris' => (int)$b['jumlah_baris'],
                'akun' => $b['akun_nama'] !== null ? (string)$b['akun_nama'] : '',
                'status_stok' => (string)$b['status_stok'],
                'masuk_stok_pada' => $b['masuk_stok_pada'] !== null ? (string)$b['masuk_stok_pada'] : null
            ];
        }

        return [
            'baris' => $baris,
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'total_halaman' => max(1, (int)ceil($hasil['total'] / self::PER_HALAMAN)),
            'per_halaman' => self::PER_HALAMAN,
            'bisa_kelola' => $bisaKelola,
            'hari_ini' => date('Y-m-d'),
            'akun' => $svc->akunToko($tokoId),
            'bahan' => $svc->bahanAktif($tokoId)
        ];
    }
}
