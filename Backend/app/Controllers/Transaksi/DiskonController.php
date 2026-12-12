<?php

namespace App\Controllers\Transaksi;

use App\Services\Transaksi\DiskonService;

/**
 * Endpoint JSON halaman Diskon & Promo (process/transaksi/diskon_process.php), 23-11-2026. Semua aksi POST + token CSRF
 * (token halaman Transaksi) + toko yang boleh diakses akun (AksesService) + halaman diskon.php diizinkan peran / paket akun
 * (halamanSyarat, diperiksa dari database).
 *
 *   simpan  id (kosong = baru), nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari[], item_json
 *   aktif   id, aktif (1 / 0)   -> nyalakan / matikan promo
 *   hapus   id                  -> hapus promo yang belum pernah dipakai (yang sudah dipakai hanya bisa dimatikan)
 *
 * Pratinjau diskon untuk keranjang Kasir ada di KasirController (aksi diskon_pratinjau), bukan di sini, supaya karyawan kasir yang
 * tidak diberi halaman Diskon tetap melihat potongan yang berlaku.
 */
class DiskonController extends DasarTransaksiController
{
    public function tangani(): void
    {
        $aksi = $this->param('aksi');

        if (!in_array($aksi, ['simpan', 'aktif', 'hapus'], true)) {
            $this->tidakDikenal();
        }

        [, $tokoId] = $this->gerbang(true);
        $diskon = new DiskonService($this->pdo);
        $id = (int)$this->param('id');

        switch ($aksi) {
            case 'simpan':
                $this->kirim(function () use ($diskon, $tokoId, $id) {
                    $baru = $diskon->simpan($tokoId, $_POST, $id > 0 ? $id : null);

                    return ['id' => $baru, 'pesan' => $id > 0 ? 'Diskon diperbarui.' : 'Diskon dibuat dan langsung aktif.'];
                });
                break;

            case 'aktif':
                $this->kirim(function () use ($diskon, $tokoId, $id) {
                    $nyala = $this->param('aktif') === '1';
                    $diskon->ubahAktif($tokoId, $id, $nyala);

                    return ['pesan' => $nyala ? 'Diskon diaktifkan.' : 'Diskon dimatikan.'];
                });
                break;

            case 'hapus':
                $this->kirim(fn () => ['pesan' => $diskon->hapus($tokoId, $id)]);
                break;
        }
    }

    protected function halamanSyarat(): ?string
    {
        return 'diskon.php';
    }

    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.';
    }
}
