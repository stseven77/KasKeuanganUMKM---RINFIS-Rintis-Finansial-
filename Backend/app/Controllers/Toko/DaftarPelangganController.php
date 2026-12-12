<?php

namespace App\Controllers\Toko;

use App\Controllers\Transaksi\DasarTransaksiController;
use App\Repositories\Toko\DaftarPelangganRepository;

/**
 * Endpoint JSON halaman Pelanggan Member (process/transaksi/pelanggan_member_process.php). Hanya baca: aksi 'daftar'.
 */
class DaftarPelangganController extends DasarTransaksiController
{
    protected function halamanSyarat(): ?string
    {
        return 'pelanggan_member.php';
    }

    public function tangani(): void
    {
        if ($this->param('aksi') !== 'daftar') {
            $this->tidakDikenal();
        }

        [, $tokoId] = $this->gerbang(false);

        $this->kirim(function () use ($tokoId) {
            $repo = new DaftarPelangganRepository($this->pdo);
            $baris = [];

            foreach ($repo->daftar($tokoId, mb_substr($this->param('q'), 0, 100), $this->param('urut', 'pembelian')) as $b) {
                $baris[] = [
                    'id' => (int)$b['id'],
                    'kode_member' => (string)($b['kode_member'] ?? ''),
                    'nama' => (string)$b['nama'],
                    'nomor_telepon' => (string)($b['nomor_telepon'] ?? ''),
                    'tanggal_daftar' => (string)($b['tanggal_daftar'] ?? ''),
                    'poin' => (int)$b['poin'],
                    'jumlah_pembelian' => (int)$b['jumlah_pembelian'],
                    'total_belanja' => (float)$b['total_belanja'],
                    'terakhir_belanja' => (string)($b['terakhir_belanja'] ?? '')
                ];
            }

            return [
                'baris' => $baris,
                'terpotong' => count($baris) >= DaftarPelangganRepository::BATAS,
                'ringkasan' => $repo->ringkasan($tokoId)
            ];
        });
    }
}
