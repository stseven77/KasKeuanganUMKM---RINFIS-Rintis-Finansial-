<?php

namespace App\Controllers\Keuangan;

use App\Controllers\Transaksi\DasarTransaksiController;
use App\Services\Keuangan\TagihanService;
use App\Services\Toko\AksesService;

/**
 * Endpoint JSON halaman Tagihan (process/keuangan/tagihan_process.php).
 *
 *   Baca : daftar  (filter jenis / status / tenggat / q) -> tagihan + ringkasan + akun + hak kelola
 *          detail  (id)                                   -> satu tagihan + riwayat pembayarannya
 *   Tulis: simpan  (id = 0 buat, id > 0 ubah)  -> hanya pemilik (owner / owner cabang)
 *          hapus   (id)                        -> hanya pemilik
 *          bayar   (tagihan_id, nominal, ...)  -> siapa pun yang boleh membuka halaman Tagihan (mis. kasir menerima cicilan)
 *
 * Hutang / piutang / biaya + aturan kas ada di TagihanService. Halaman Tagihan masuk HALAMAN_KARYAWAN, jadi endpoint
 * juga memeriksa hak halamannya (halamanSyarat).
 */
class TagihanController extends DasarTransaksiController
{
    protected function halamanSyarat(): ?string
    {
        return 'tagihan.php';
    }

    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.';
    }

    public function tangani(): void
    {
        $aksi = $this->param('aksi');

        if (!in_array($aksi, ['daftar', 'detail', 'simpan', 'hapus', 'bayar'], true)) {
            $this->tidakDikenal();
        }

        $menulis = in_array($aksi, ['simpan', 'hapus', 'bayar'], true);
        [$userId, $tokoId] = $this->gerbang($menulis);

        $service = new TagihanService($this->pdo);

        // Kelola penuh (buat / ubah / hapus) khusus pemilik; menerima / membayar cicilan terbuka untuk staf berhak.
        $alasan = (new AksesService($this->pdo))->alasanKelolaKeuanganDitolak($userId, 'mengelola tagihan');

        if (in_array($aksi, ['simpan', 'hapus'], true) && $alasan !== null) {
            $this->gagal($alasan, 403);
        }

        if ($aksi !== 'daftar' && !$service->skemaSiap()) {
            $this->gagal($this->pesanGalatDatabase());
        }

        switch ($aksi) {
            case 'daftar':
                $this->kirim(function () use ($service, $tokoId, $alasan) {
                    if (!$service->skemaSiap()) {
                        return ['skema_siap' => false, 'bisa_kelola' => false, 'tagihan' => [], 'akun' => [], 'ringkasan' => []];
                    }

                    return ['skema_siap' => true, 'bisa_kelola' => $alasan === null] + $service->daftar($tokoId, [
                        'jenis' => $this->param('jenis'),
                        'status' => $this->param('status'),
                        'tenggat' => $this->param('tenggat'),
                        'q' => $this->param('q')
                    ]);
                });
                break;

            case 'detail':
                $this->kirim(fn () => $service->detail($tokoId, (int)$this->param('id')));
                break;

            case 'simpan':
                $this->kirim(fn () => ['pesan' => $service->simpan($tokoId, $userId, $_POST)]);
                break;

            case 'hapus':
                $this->kirim(fn () => ['pesan' => $service->hapus($tokoId, $userId, (int)$this->param('id'))]);
                break;

            case 'bayar':
                $this->kirim(fn () => ['pesan' => $service->bayar($tokoId, $userId, $_POST)]);
                break;
        }
    }
}
