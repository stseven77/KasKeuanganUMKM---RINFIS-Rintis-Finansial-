<?php

namespace App\Controllers\Bantuan;

use Exception;
use App\Controllers\Transaksi\DasarTransaksiController;
use App\Services\Bantuan\RifaService;

/**
 * Endpoint JSON RIFA (process/bantuan/rifa_process.php): POST aksi=tanya, pesan, konteks_niat, konteks_periode.
 * Hanya-baca: memakai gerbang yang sama dengan halaman transaksi (login, CSRF, toko milik akun). Jawabannya dibatasi
 * oleh peran, akses halaman, dan batas paket di RifaService.
 */
class RifaController extends DasarTransaksiController
{
    public function tangani(): void
    {
        if ($this->param('aksi') !== 'tanya') {
            $this->tidakDikenal();
        }

        [$userId, $tokoId] = $this->gerbang(true);

        $this->kirim(function () use ($userId, $tokoId) {
            try {
                $hasil = (new RifaService($this->pdo, dirname(__DIR__, 3)))->jawab($userId, $tokoId, $this->param('pesan'), [
                    'niat' => $this->param('konteks_niat'),
                    'periode' => $this->param('konteks_periode')
                ]);
            } catch (Exception $e) {
                throw $e;
            }

            return $hasil;
        });
    }
}
