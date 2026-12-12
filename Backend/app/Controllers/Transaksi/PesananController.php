<?php

namespace App\Controllers\Transaksi;

use Exception;
use App\Services\Transaksi\AntrianPesananService;
use App\Services\Transaksi\PemesananService;
use App\Services\Transaksi\SinyalService;

/**
 * Endpoint JSON halaman Daftar Pesanan / dapur (process/transaksi/pesanan_process.php).
 *
 *  Baca : daftar (+ denyut ringan lewat parameter tanda), detail (riwayat + takaran bahan)
 *  Tulis: per ITEM (13-11-2026): proses_item (stok item itu berkurang), selesai_item
 *         per PESANAN: proses (semua item menunggu), selesai (semua item diproses), batalkan
 *         takaran bahan: simpan_takaran, reset_takaran
 *
 * Aksi tulis berjalan lewat AntrianPesananService::sebagaiKasir (prioritas atas kiriman pelanggan).
 */
class PesananController extends DasarTransaksiController
{
    public function tangani(): void
    {
        $aksi = $this->param('aksi');
        $menulis = in_array($aksi, ['proses', 'selesai', 'proses_item', 'selesai_item', 'batalkan', 'simpan_takaran', 'reset_takaran', 'potong_stok_langsung', 'tukar_poin'], true);

        if (!$menulis && !in_array($aksi, ['daftar', 'detail', 'cek_stok_langsung', 'tukar_opsi'], true)) {
            $this->tidakDikenal();
        }

        [$userId, $tokoId] = $this->gerbang($menulis);

        $antrian = new AntrianPesananService($this->pdo);
        $pesan = new PemesananService($this->pdo);
        $id = (int)$this->param('pemesanan_id');

        switch ($aksi) {
            case 'daftar':
                $this->kirim(function () use ($pesan, $tokoId) {
                    $tanda = (new SinyalService($this->pdo))->tandaToko($tokoId);

                    // Filter ikut dipadukan ke tanda, supaya pindah tab / filter selalu mendapat data baru.
                    $kunci = md5($tanda . '|' . $this->param('tab') . '|' . $this->param('sumber') . '|' . $this->param('q') . '|' . $this->param('rentang'));

                    if ($this->param('tanda') === $kunci) {
                        return ['berubah' => false, 'tanda' => $kunci];
                    }

                    return ['berubah' => true, 'tanda' => $kunci] + $pesan->daftarDapur($tokoId, [
                        'tab' => $this->param('tab', 'aktif'),
                        'sumber' => $this->param('sumber'),
                        'q' => $this->param('q'),
                        'rentang' => $this->param('rentang', 'hari_ini')
                    ]);
                });
                break;

            case 'detail':
                $this->kirim(fn () => [
                    'riwayat' => $pesan->riwayat($tokoId, $id),
                    'takaran' => $pesan->dataTakaran($tokoId, $id)
                ]);
                break;

            case 'proses':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($pesan, $tokoId, $id, $userId) {
                    $pesan->proses($tokoId, $id, $userId);

                    return ['pesan' => 'Semua item diproses. Bahan baku sudah dikurangi dan tercatat di Riwayat Stok.'];
                }));
                break;

            case 'proses_item':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->prosesItem($tokoId, (int)$this->param('detail_id'), $userId)
                ]));
                break;

            case 'selesai_item':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->selesaiItem($tokoId, (int)$this->param('detail_id'), $userId)
                ]));
                break;

            case 'tukar_opsi':
                $this->kirim(fn () => $pesan->tukarOpsi($tokoId, $id));
                break;

            case 'tukar_poin':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->pakaiTukarPoin($tokoId, $id, (int)$this->param('diskon_id'), $userId)
                ]));
                break;

            case 'cek_stok_langsung':
                $this->kirim(fn () => $pesan->cekStokLangsung($tokoId, $id));
                break;

            case 'potong_stok_langsung':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->potongStokLangsung($tokoId, $id, $userId)
                ]));
                break;

            case 'selesai':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($pesan, $tokoId, $id, $userId) {
                    $pesan->selesai($tokoId, $id, $userId);

                    return ['pesan' => 'Semua item yang diproses sudah selesai. Pelanggan mendapat pembaruan status.'];
                }));
                break;

            case 'batalkan':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->batalkan($tokoId, $id, $userId, $this->param('alasan'))
                ]));
                break;

            case 'simpan_takaran':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($pesan, $tokoId, $userId) {
                    $bahan = json_decode((string)($_POST['bahan'] ?? '[]'), true);

                    if (!is_array($bahan)) {
                        throw new Exception('Data takaran tidak valid.');
                    }

                    return ['pesan' => $pesan->simpanTakaran($tokoId, (int)$this->param('detail_id'), $bahan, $userId)];
                }));
                break;

            case 'reset_takaran':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->simpanTakaran($tokoId, (int)$this->param('detail_id'), [], $userId)
                ]));
                break;
        }
    }
}
