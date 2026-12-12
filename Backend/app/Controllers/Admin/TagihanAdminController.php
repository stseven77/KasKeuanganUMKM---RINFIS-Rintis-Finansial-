<?php

namespace App\Controllers\Admin;

use App\Services\Admin\TagihanAdminService;

/**
 * Endpoint JSON halaman Tagihan Admin (process/admin/tagihan_admin_process.php). Gerbang dan format jawaban: lihat
 * DasarKeuanganAdminController. Aksi (semua POST + csrf):
 *
 *   Baca : daftar (jenis, status, sumber, tenggat, q) -> {tagihan, ringkasan, saldo_kas}
 *          detail (id)                                 -> {tagihan, pembayaran}
 *   Tulis (wajib pin): simpan (id = 0 buat, id > 0 ubah; tagihan MANUAL saja)
 *                      hapus  (id)
 *                      bayar  (tagihan_id, nominal, tanggal, keterangan, catat_kas)
 *
 * Tagihan langganan paket (sumber = paket) tidak bisa diubah / dihapus; hanya bayar (terima) dan detail.
 */
class TagihanAdminController extends DasarKeuanganAdminController
{
    protected function aksiDikenal(): array
    {
        return ['daftar', 'detail', 'simpan', 'hapus', 'bayar'];
    }

    protected function jalankan(string $aksi, int $adminId): void
    {
        $service = new TagihanAdminService($this->pdo);

        switch ($aksi) {
            case 'daftar':
                $this->sukses('', $service->daftar([
                    'jenis' => $this->param('jenis'),
                    'status' => $this->param('status'),
                    'sumber' => $this->param('sumber'),
                    'tenggat' => $this->param('tenggat'),
                    'q' => $this->param('q')
                ]));
                break;

            case 'detail':
                $this->sukses('', $service->detail((int)$this->param('id')));
                break;

            case 'simpan':
                $this->sukses($service->simpan($adminId, $_POST));
                break;

            case 'hapus':
                $this->sukses($service->hapus($adminId, (int)$this->param('id')));
                break;

            case 'bayar':
                $this->sukses($service->bayar($adminId, $_POST));
                break;
        }
    }
}
