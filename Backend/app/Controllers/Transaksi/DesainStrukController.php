<?php

namespace App\Controllers\Transaksi;

use App\Services\Transaksi\PengaturanStrukService;

/**
 * Endpoint JSON halaman Desain Struk (process/transaksi/desain_struk_process.php), 26-11-2026. POST + token CSRF (token halaman Transaksi) +
 * toko yang boleh diakses akun + halaman desain_struk.php diizinkan peran / paket akun (halamanSyarat, diperiksa dari database).
 *
 *   simpan  tampil_* ('1' / '0'), judul, teks_atas, teks_bawah, lebar_kertas, ukuran_huruf, perataan, gaya_garis   -> simpan desain toko
 *   reset   -                                                                                                      -> kembali ke desain bawaan
 *
 * Desain berlaku untuk TOKO aktif saja (toko_id dari permintaan divalidasi AksesService): satu toko tidak bisa mengubah struk toko lain.
 */
class DesainStrukController extends DasarTransaksiController
{
    public function tangani(): void
    {
        $aksi = $this->param('aksi');

        if (!in_array($aksi, ['simpan', 'reset'], true)) {
            $this->tidakDikenal();
        }

        [, $tokoId] = $this->gerbang(true);
        $layanan = new PengaturanStrukService($this->pdo);

        if ($aksi === 'simpan') {
            $this->kirim(function () use ($layanan, $tokoId) {
                $layanan->simpan($tokoId, $_POST);

                return ['pesan' => 'Desain struk disimpan. Berlaku untuk struk berikutnya.'];
            });
        }

        $this->kirim(function () use ($layanan, $tokoId) {
            $layanan->reset($tokoId);

            return ['pesan' => 'Desain struk dikembalikan ke bawaan.'];
        });
    }

    protected function halamanSyarat(): ?string
    {
        return 'desain_struk.php';
    }

    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.';
    }
}
