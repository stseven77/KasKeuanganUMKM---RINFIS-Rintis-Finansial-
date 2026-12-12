<?php

namespace App\Controllers\Transaksi;

use App\Repositories\Transaksi\DaftarAntrianRepository;

/**
 * Endpoint JSON halaman Antrian Pesanan (process/transaksi/antrian_pesanan_process.php). Hanya baca: aksi 'daftar'.
 */
class DaftarAntrianController extends DasarTransaksiController
{
    private const LABEL = ['antri' => 'Menunggu', 'diproses' => 'Diproses', 'berhasil' => 'Berhasil', 'gagal' => 'Gagal'];

    protected function halamanSyarat(): ?string
    {
        return 'antrian_pesanan.php';
    }

    public function tangani(): void
    {
        if ($this->param('aksi') !== 'daftar') {
            $this->tidakDikenal();
        }

        [, $tokoId] = $this->gerbang(false);

        $this->kirim(function () use ($tokoId) {
            $repo = new DaftarAntrianRepository($this->pdo);
            $tab = $this->param('tab', 'proses');
            $tab = isset(DaftarAntrianRepository::TAB[$tab]) ? $tab : 'proses';
            $mulai = $this->tanggal($this->param('mulai'));
            $akhir = $this->tanggal($this->param('akhir'));

            if ($akhir < $mulai) {
                [$mulai, $akhir] = [$akhir, $mulai];
            }

            $cari = mb_substr($this->param('q'), 0, 100);
            $data = $repo->daftar($tokoId, $tab, $mulai, $akhir, $cari);

            // Isi pesanan: daftar polos ATAU {"meja_id":N,"items":[...]}; nama produk / meja dicari sekali untuk semua baris.
            $isi = [];
            $idProduk = [];
            $idMeja = [];

            foreach ($data as $i => $b) {
                $j = json_decode((string)$b['isi_pesanan'], true);
                $meja = 0;

                if (is_array($j) && isset($j['items']) && is_array($j['items'])) {
                    $meja = (int)($j['meja_id'] ?? 0);
                    $j = $j['items'];
                }

                $isi[$i] = ['meja' => $meja, 'items' => is_array($j) ? $j : []];

                if ($meja > 0) {
                    $idMeja[] = $meja;
                }

                foreach ($isi[$i]['items'] as $it) {
                    if (is_array($it)) {
                        $idProduk[] = (int)($it['produk_id'] ?? 0);
                    }
                }
            }

            $namaProduk = $repo->namaProduk($tokoId, $idProduk);
            $namaMeja = $repo->namaMeja($tokoId, $idMeja);
            $baris = [];

            foreach ($data as $i => $b) {
                $bagian = [];

                foreach ($isi[$i]['items'] as $it) {
                    if (!is_array($it)) {
                        continue;
                    }

                    $pid = (int)($it['produk_id'] ?? 0);
                    $jml = (int)($it['jumlah'] ?? 0);

                    if ($pid > 0 && $jml > 0) {
                        $bagian[] = $jml . 'x ' . ($namaProduk[$pid] ?? ('Produk #' . $pid));
                    }
                }

                $meja = $isi[$i]['meja'];
                $kode = (string)$b['kode_lacak'];

                $baris[] = [
                    'id' => (int)$b['id'],
                    'waktu' => (string)$b['dibuat_pada'],
                    'kode' => substr($kode, 0, 8),
                    'nama' => (string)$b['nama_pelanggan'],
                    'telepon' => (string)($b['nomor_telepon'] ?? ''),
                    'jumlah_item' => (int)$b['jumlah_item'],
                    'isi' => $bagian ? implode(', ', $bagian) : '-',
                    'meja' => $meja > 0 ? ($namaMeja[$meja] ?? ('#' . $meja)) : '',
                    'status' => (string)$b['status'],
                    'label_status' => self::LABEL[$b['status']] ?? (string)$b['status'],
                    'pesan' => (string)($b['pesan'] ?? ''),
                    'pemesanan_id' => $b['pemesanan_id'] !== null ? (int)$b['pemesanan_id'] : 0,
                    'nomor_antrian' => $b['nomor_antrian'] !== null ? (int)$b['nomor_antrian'] : 0
                ];
            }

            return [
                'tab' => $tab,
                'baris' => $baris,
                'terpotong' => count($baris) >= DaftarAntrianRepository::BATAS,
                'jumlah' => $repo->hitung($tokoId, $mulai, $akhir, $cari),
                'mulai' => $mulai,
                'akhir' => $akhir
            ];
        });
    }

    /** YYYY-MM-DD yang sah, selain itu hari ini. */
    private function tanggal(string $v): string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $v);

        return $d && $d->format('Y-m-d') === $v ? $v : date('Y-m-d');
    }
}
