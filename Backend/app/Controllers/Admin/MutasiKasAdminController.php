<?php

namespace App\Controllers\Admin;

use App\Repositories\Admin\MutasiKasAdminRepository;
use App\Services\Admin\MutasiKasAdminService;

/**
 * Endpoint JSON halaman Mutasi Kas Admin (process/admin/mutasi_kas_admin_process.php). Gerbang dan format jawaban: lihat
 * DasarKeuanganAdminController. Aksi (semua POST + csrf):
 *
 *   Baca : daftar (q, jenis, halaman) -> {baris, total, halaman, total_halaman, per_halaman, ringkasan}
 *   Tulis (wajib pin): simpan (id = 0 catat, id > 0 ubah; mutasi MANUAL saja; jenis, nominal, keterangan)
 *
 * Mutasi yang berasal dari Tagihan Admin tampil terkunci dan ditolak MutasiKasAdminService bila coba diubah.
 */
class MutasiKasAdminController extends DasarKeuanganAdminController
{
    private const PER_HALAMAN = 15;

    protected function aksiDikenal(): array
    {
        return ['daftar', 'simpan'];
    }

    protected function jalankan(string $aksi, int $adminId): void
    {
        if ($aksi === 'simpan') {
            $this->sukses((new MutasiKasAdminService($this->pdo))->simpan(
                $adminId,
                (int)$this->param('id', '0'),
                $this->param('jenis'),
                $this->param('nominal'),
                $this->param('keterangan')
            ));

            return;
        }

        $this->sukses('', $this->daftar());
    }

    private function daftar(): array
    {
        $repo = new MutasiKasAdminRepository($this->pdo);
        $halaman = max(1, (int)$this->param('halaman', '1'));

        $hasil = $repo->daftar(['q' => $this->param('q'), 'jenis' => $this->param('jenis')], $halaman, self::PER_HALAMAN);
        $baris = [];

        foreach ($hasil['baris'] as $b) {
            $masuk = (float)$b['nominal_masuk'];
            $keluar = (float)$b['nominal_keluar'];
            $dariTagihan = !empty($b['pelunasan_id']);
            $sub = '';

            if ($dariTagihan) {
                // Mutasi dari Tagihan Admin: terkunci. Keterangan disusun dari tagihannya bila masih ada.
                $label = ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Biaya'][(string)($b['jenis_tagihan'] ?? '')] ?? '';
                $nama = trim((string)($b['nama_tagihan'] ?? ''));
                $catatan = trim((string)($b['keterangan'] ?? ''));

                if ($nama !== '') {
                    $keterangan = $catatan !== '' ? $catatan : ($label !== '' ? $label . ': ' : '') . $nama;
                    $sub = ($b['sumber_tagihan'] ?? '') === 'paket' ? 'Langganan paket' : trim((string)($b['pihak_tagihan'] ?? ''));
                } else {
                    $keterangan = $catatan !== '' ? $catatan : 'Pelunasan tagihan admin';
                    $sub = 'Tagihan sudah dihapus';
                }
            } else {
                $keterangan = trim((string)($b['keterangan'] ?? ''));
            }

            $baris[] = [
                'id' => (int)$b['id'],
                'kode' => 'MKA-' . str_pad((string)(int)$b['id'], 4, '0', STR_PAD_LEFT),
                'tanggal' => (string)$b['tanggal'],
                'keterangan' => $keterangan,
                'sub' => $sub,
                'oleh' => (string)($b['oleh'] ?? ''),
                'jenis' => $keluar > $masuk ? 'keluar' : 'masuk',
                'nominal' => abs($masuk - $keluar),
                'dari_tagihan' => $dariTagihan,
                'bisa_ubah' => !$dariTagihan
            ];
        }

        $r = $repo->ringkasan();

        return [
            'baris' => $baris,
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'total_halaman' => max(1, (int)ceil($hasil['total'] / self::PER_HALAMAN)),
            'per_halaman' => self::PER_HALAMAN,
            'ringkasan' => [
                'total_saldo' => (float)($r['total_saldo'] ?? 0),
                'masuk_hari_ini' => (float)($r['masuk_hari_ini'] ?? 0),
                'keluar_hari_ini' => (float)($r['keluar_hari_ini'] ?? 0)
            ]
        ];
    }
}
