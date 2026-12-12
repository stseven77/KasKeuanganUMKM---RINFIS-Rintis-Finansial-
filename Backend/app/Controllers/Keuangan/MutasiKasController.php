<?php

namespace App\Controllers\Keuangan;

use App\Controllers\Transaksi\DasarTransaksiController;
use App\Repositories\Keuangan\MutasiKasRepository;
use App\Services\Keuangan\MutasiKasService;
use App\Services\Toko\AksesService;

/**
 * Endpoint JSON halaman Keuangan > Mutasi Kas (process/keuangan/mutasi_kas_process.php).
 * Memakai gerbang yang sama dengan halaman Transaksi (DasarTransaksiController): login + toko boleh
 * diakses; aksi menulis juga wajib POST + token CSRF.
 *
 *   Baca : daftar  (semua peran)  -> baris + ringkasan + akun + hak ubah
 *   Tulis: simpan  (hanya owner)  -> catat (id = 0) atau ubah (id > 0) mutasi MANUAL; mutasi dari
 *                                    penjualan ditolak oleh MutasiKasService
 */
class MutasiKasController extends DasarTransaksiController
{
    private const PER_HALAMAN = 15;

    /** Halaman ini hanya untuk paket Premium ke atas (PaketService::FITUR_RIWAYAT); endpoint ikut dijaga. */
    protected function halamanSyarat(): ?string
    {
        return 'mutasi_kas.php';
    }

    public function tangani(): void
    {
        $aksi = $this->param('aksi');

        if (!in_array($aksi, ['daftar', 'simpan'], true)) {
            $this->tidakDikenal();
        }

        $menulis = $aksi === 'simpan';
        [$userId, $tokoId] = $this->gerbang($menulis);

        $alasan = (new AksesService($this->pdo))
            ->alasanKelolaKeuanganDitolak($userId, 'mencatat atau mengubah mutasi kas');

        if ($menulis) {
            if ($alasan !== null) {
                $this->gagal($alasan, 403);
            }

            $this->kirim(fn () => [
                'pesan' => (new MutasiKasService($this->pdo))->simpan(
                    $tokoId,
                    (int)$this->param('id', '0'),
                    (int)$this->param('akun_id', '0'),
                    $this->param('jenis'),
                    $this->param('nominal'),
                    $this->param('keterangan')
                )
            ]);

            return;
        }

        $this->kirim(fn () => $this->daftar($tokoId, $alasan === null));
    }

    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 sudah dijalankan.';
    }

    private function daftar(int $tokoId, bool $bisaKelola): array
    {
        $repo = new MutasiKasRepository($this->pdo);
        $halaman = max(1, (int)$this->param('halaman', '1'));

        $filter = [
            'q' => $this->param('q'),
            'jenis' => $this->param('jenis')
        ];

        $hasil = $repo->daftar($tokoId, $filter, $halaman, self::PER_HALAMAN);
        $baris = [];

        foreach ($hasil['baris'] as $b) {
            $masuk = (float)$b['nominal_masuk'];
            $keluar = (float)$b['nominal_keluar'];
            $dariTagihan = !empty($b['pelunasan_id']);
            $dariTransaksi = $b['transaksi_id'] !== null;
            $jenis = $keluar > $masuk ? 'keluar' : 'masuk';

            if ($dariTagihan) {
                // Mutasi dari Tagihan (13-11-2026): terkunci; keterangan disusun dari jenis & nama tagihannya.
                $label = ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Biaya'][(string)($b['jenis_tagihan'] ?? '')] ?? 'Tagihan';
                $nama = trim((string)($b['nama_tagihan'] ?? ''));
                $pihak = trim((string)($b['pihak_tagihan'] ?? ''));
                $catatan = trim((string)($b['keterangan'] ?? ''));

                if ($nama !== '') {
                    $keterangan = $label . ': ' . $nama;
                    $sub = trim(($pihak !== '' ? $pihak : ''));
                } else {
                    // Tagihannya sudah dihapus: pakai keterangan yang tersimpan di mutasi itu sendiri.
                    $keterangan = $catatan !== '' ? $catatan : 'Pelunasan tagihan';
                    $sub = 'Tagihan sudah dihapus';
                }
            } elseif ($dariTransaksi) {
                // Keterangan baris penjualan tidak disimpan; disusun dari invoice dan pelanggannya.
                $invoice = trim((string)($b['nomor_invoice'] ?? ''));
                $rujukan = $invoice !== '' ? $invoice : '#' . (int)$b['transaksi_id'];
                $qr = ($b['sumber_pesanan'] ?? '') === 'qr_order';
                $pelanggan = trim((string)($b['nama_pelanggan'] ?? ''));

                $keterangan = ($jenis === 'masuk' ? 'Pembayaran Pesanan ' : 'Pembatalan Pesanan ')
                    . $rujukan . ($qr ? ' (QR Order)' : '');
                $sub = ($jenis === 'keluar' ? 'Pembayaran dikembalikan. ' : '')
                    . ($pelanggan !== '' ? 'Pelanggan: ' . $pelanggan : '');
            } else {
                $keterangan = trim((string)($b['keterangan'] ?? ''));
                $sub = '';
            }

            $baris[] = [
                'id' => (int)$b['id'],
                'kode' => 'MUT-' . str_pad((string)(int)$b['id'], 4, '0', STR_PAD_LEFT),
                'tanggal' => (string)$b['tanggal'],
                'akun_id' => (int)$b['akun_pembayaran_id'],
                'akun' => $b['nama_akun'] !== null ? (string)$b['nama_akun'] : 'Akun dihapus',
                'jenis_akun' => (string)($b['jenis_akun'] ?? ''),
                'pelaku' => (string)($b['pelaku_nama'] ?? ''),
                'keterangan' => $keterangan,
                'sub' => trim($sub),
                'jenis' => $jenis,
                'nominal' => abs($masuk - $keluar),
                // Dari penjualan = terkunci. Mutasi manual hanya boleh diubah owner.
                'dari_transaksi' => $dariTransaksi || $dariTagihan,
                'dari_tagihan' => $dariTagihan,
                'bisa_ubah' => !$dariTransaksi && !$dariTagihan && $bisaKelola
            ];
        }

        $akun = [];

        foreach ($repo->akunToko($tokoId) as $a) {
            $akun[] = [
                'id' => (int)$a['id'],
                'nama' => (string)$a['nama_akun'],
                'jenis' => (string)$a['jenis'],
                'saldo' => (float)$a['saldo']
            ];
        }

        $r = $repo->ringkasan($tokoId);

        return [
            'baris' => $baris,
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'total_halaman' => max(1, (int)ceil($hasil['total'] / self::PER_HALAMAN)),
            'per_halaman' => self::PER_HALAMAN,
            'akun' => $akun,
            'bisa_kelola' => $bisaKelola,
            'kolom_keterangan' => true,
            'ringkasan' => [
                'total_saldo' => (float)($r['total_saldo'] ?? 0),
                'masuk_hari_ini' => (float)($r['masuk_hari_ini'] ?? 0),
                'keluar_hari_ini' => (float)($r['keluar_hari_ini'] ?? 0)
            ]
        ];
    }
}
