<?php

namespace App\Controllers\Transaksi;

use Exception;
use App\Repositories\Transaksi\TransaksiRepository;
use App\Services\Transaksi\AntrianPesananService;
use App\Services\Transaksi\PembayaranService;
use App\Services\Transaksi\PemesananService;

/**
 * Endpoint JSON halaman Riwayat Transaksi (process/transaksi/riwayat_process.php).
 * Baca : daftar (filter + halaman + ringkasan), detail.   Tulis: batalkan.
 */
class RiwayatTransaksiController extends DasarTransaksiController
{
    private const PER_HALAMAN = 10;

    /** Halaman ini hanya untuk paket Premium ke atas (PaketService::FITUR_RIWAYAT); endpoint ikut dijaga. */
    protected function halamanSyarat(): ?string
    {
        return 'riwayat_transaksi.php';
    }

    public function tangani(): void
    {
        $aksi = $this->param('aksi');
        $menulis = $aksi === 'batalkan';

        if (!$menulis && !in_array($aksi, ['daftar', 'detail'], true)) {
            $this->tidakDikenal();
        }

        [$userId, $tokoId] = $this->gerbang($menulis);

        switch ($aksi) {
            case 'daftar':
                $this->kirim(fn () => $this->daftar($tokoId));
                break;

            case 'detail':
                $this->kirim(function () use ($tokoId) {
                    $id = (int)$this->param('pemesanan_id');
                    $struk = (new PembayaranService($this->pdo))->struk($tokoId, $id);

                    if (!$struk) {
                        throw new Exception('Transaksi tidak ditemukan.');
                    }

                    $pesan = new PemesananService($this->pdo);

                    return [
                        'struk' => $struk,
                        'riwayat' => $pesan->riwayat($tokoId, $id),
                        'kasir' => (new TransaksiRepository($this->pdo))->kasirPembayaran($id),
                        'bisa_batal' => $struk['status'] === 'menunggu'
                    ];
                });
                break;

            case 'batalkan':
                $this->kirim(fn () => (new AntrianPesananService($this->pdo))->sebagaiKasir($tokoId, fn () => [
                    'pesan' => (new PemesananService($this->pdo))->batalkan(
                        $tokoId,
                        (int)$this->param('pemesanan_id'),
                        $userId,
                        $this->param('alasan', 'Dibatalkan dari Riwayat Transaksi')
                    )
                ]));
                break;
        }
    }

    private function daftar(int $tokoId): array
    {
        $repo = new TransaksiRepository($this->pdo);
        $halaman = max(1, (int)$this->param('halaman', '1'));

        $filter = [
            'q' => $this->param('q'),
            'tanggal' => $this->param('tanggal', 'hari_ini'),
            'mulai' => $this->param('mulai'),
            'akhir' => $this->param('akhir'),
            'akun' => $this->param('akun'),
            'status' => $this->param('status'),
            'urut' => $this->param('urut')
        ];

        $hasil = $repo->daftarRiwayat($tokoId, $filter, $halaman, self::PER_HALAMAN);
        $baris = [];

        foreach ($hasil['baris'] as $b) {
            $baris[] = [
                'pemesanan_id' => (int)$b['pemesanan_id'],
                'invoice' => (string)$b['nomor_invoice'],
                'tanggal' => (string)$b['tanggal_transaksi'],
                'item' => (int)$b['jumlah_item'],
                'total' => (float)$b['total_belanja'],
                'metode' => (string)($b['nama_akun'] ?? '-'),
                'jenis' => (string)($b['jenis_akun'] ?? ''),
                'kasir' => $b['kasir'] !== null ? (string)$b['kasir'] : ($b['sumber_pesanan'] === 'qr_order' ? 'QR Order' : '-'),
                'pelanggan' => (string)$b['nama_pelanggan'],
                'antrian' => (int)$b['nomor_antrian'],
                'status' => $b['status_pesanan'] === 'batal' ? 'dibatalkan' : 'berhasil',
                'status_pesanan' => (string)$b['status_pesanan']
            ];
        }

        $r = $repo->ringkasan($tokoId);

        return [
            'baris' => $baris,
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'total_halaman' => max(1, (int)ceil($hasil['total'] / self::PER_HALAMAN)),
            'per_halaman' => self::PER_HALAMAN,
            'ringkasan' => [
                'total_trx' => (int)($r['total_trx'] ?? 0),
                'total_penjualan' => (float)($r['total_penjualan'] ?? 0),
                'trx_hari_ini' => (int)($r['trx_hari_ini'] ?? 0),
                'trx_tunai' => (int)($r['trx_tunai'] ?? 0)
            ]
        ];
    }
}
