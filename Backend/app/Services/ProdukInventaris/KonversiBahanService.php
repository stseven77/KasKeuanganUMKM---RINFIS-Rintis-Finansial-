<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use App\Repositories\ProdukInventaris\BahanBakuRepository;
use App\Repositories\ProdukInventaris\KonversiBahanRepository;

class KonversiBahanService
{
    private BahanBakuRepository $bahan;
    private KonversiBahanRepository $konversi;

    public function __construct(PDO $pdo)
    {
        $this->bahan = new BahanBakuRepository($pdo);
        $this->konversi = new KonversiBahanRepository($pdo);
    }

    public function tangani(string $aksi, int $tokoId, array $in): string
    {
        return match ($aksi) {
            'tambah' => $this->tambah($tokoId, $in),
            'edit' => $this->ubah($tokoId, $in),
            'hapus' => $this->hapus($tokoId, $in),
            default => throw new Exception('Aksi tidak dikenal.')
        };
    }

    private function tambah(int $tokoId, array $in): string
    {
        $bahanId = (int)($in['bahan_baku_id'] ?? 0);
        $jumlahAsalMentah = $this->angkaMentah($in, 'jumlah_asal');
        $jumlahTujuanMentah = $this->angkaMentah($in, 'jumlah_tujuan');
        $satuanTujuan = strtolower(trim((string)($in['satuan_tujuan'] ?? '')));

        if ($bahanId <= 0) {
            throw new Exception('Bahan baku wajib dipilih.');
        }

        if ($jumlahAsalMentah === '' || !is_numeric($jumlahAsalMentah)) {
            throw new Exception('Jumlah asal wajib diisi dengan angka.');
        }

        if ($jumlahTujuanMentah === '' || !is_numeric($jumlahTujuanMentah)) {
            throw new Exception('Jumlah tujuan wajib diisi dengan angka.');
        }

        $jumlahAsal = (float)$jumlahAsalMentah;
        $jumlahTujuan = (float)$jumlahTujuanMentah;

        if ($jumlahAsal <= 0) {
            throw new Exception('Jumlah asal harus lebih dari 0.');
        }

        if ($jumlahTujuan <= 0) {
            throw new Exception('Jumlah tujuan harus lebih dari 0.');
        }

        if ($satuanTujuan === '') {
            throw new Exception('Satuan tujuan wajib dipilih.');
        }

        $bahan = $this->bahan->cariAktif($bahanId, $tokoId);

        if (!$bahan) {
            throw new Exception('Bahan baku tidak ditemukan atau tidak aktif.');
        }

        // Satuan asal SELALU dari bahan baku; pengguna tidak dapat menentukannya sendiri.
        $satuanAsal = strtolower(trim((string)$bahan['satuan']));

        if ($satuanAsal === '') {
            throw new Exception('Satuan bahan baku belum tersedia.');
        }

        if ($satuanAsal === $satuanTujuan) {
            throw new Exception('Satuan asal dan satuan tujuan tidak boleh sama.');
        }
        if ($this->konversi->cariByTujuan($bahanId, $satuanTujuan)) {
            throw new Exception('Konversi untuk satuan tujuan tersebut sudah ada. Silakan edit konversi yang lama.');
        }

        $this->konversi->tambah($bahanId, $satuanAsal, $satuanTujuan, $jumlahAsal, $jumlahTujuan);

        return 'Konversi berhasil ditambahkan.';
    }

    private function ubah(int $tokoId, array $in): string
    {
        $id = (int)($in['id'] ?? 0);
        $jumlahAsalMentah = $this->angkaMentah($in, 'jumlah_asal');
        $jumlahTujuanMentah = $this->angkaMentah($in, 'jumlah_tujuan');
        $satuanTujuan = strtolower(trim((string)($in['satuan_tujuan'] ?? '')));

        if ($id <= 0) {
            throw new Exception('Data konversi tidak valid.');
        }

        if ($jumlahAsalMentah === '' || !is_numeric($jumlahAsalMentah)) {
            throw new Exception('Jumlah asal wajib diisi.');
        }

        if ($jumlahTujuanMentah === '' || !is_numeric($jumlahTujuanMentah)) {
            throw new Exception('Jumlah tujuan wajib diisi.');
        }

        $jumlahAsal = (float)$jumlahAsalMentah;
        $jumlahTujuan = (float)$jumlahTujuanMentah;

        if ($jumlahAsal <= 0) {
            throw new Exception('Jumlah asal harus lebih dari 0.');
        }

        if ($jumlahTujuan <= 0) {
            throw new Exception('Jumlah tujuan harus lebih dari 0.');
        }

        if ($satuanTujuan === '') {
            throw new Exception('Satuan tujuan wajib dipilih.');
        }

        $lama = $this->konversi->cariMilikToko($id, $tokoId);

        if (!$lama) {
            throw new Exception('Data konversi tidak ditemukan.');
        }

        $satuanAsal = strtolower(trim((string)$lama['satuan']));

        if ($satuanAsal === $satuanTujuan) {
            throw new Exception('Satuan asal dan satuan tujuan tidak boleh sama.');
        }

        if ($this->konversi->bentrokTujuan((int)$lama['bahan_baku_id'], $satuanTujuan, $id)) {
            throw new Exception('Satuan tujuan tersebut sudah digunakan oleh konversi lain.');
        }

        $this->konversi->perbaruiLengkap($id, $satuanAsal, $satuanTujuan, $jumlahAsal, $jumlahTujuan);

        return 'Konversi berhasil diperbarui.';
    }

    private function hapus(int $tokoId, array $in): string
    {
        $id = (int)($in['id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Data konversi tidak valid.');
        }

        if ($this->konversi->hapusMilikToko($id, $tokoId) <= 0) {
            throw new Exception('Data konversi tidak ditemukan.');
        }

        return 'Konversi berhasil dihapus.';
    }

    private function angkaMentah(array $in, string $kunci): string
    {
        return str_replace(',', '.', trim((string)($in[$kunci] ?? '')));
    }

    public function simpan(int $tokoId, array $in): array
    {
        $bahanId = (int)($in['bahan_baku_id'] ?? 0);
        $jumlahAsal = (float)($in['jumlah_asal'] ?? 0);
        $jumlahTujuan = (float)($in['jumlah_tujuan'] ?? 0);
        $satuanTujuan = SatuanService::normalisasiSatuan($in['satuan_tujuan'] ?? '');

        if ($tokoId <= 0 || $bahanId <= 0 || $jumlahAsal <= 0 || $jumlahTujuan <= 0 || $satuanTujuan === '') {
            throw new Exception('Data konversi belum lengkap.');
        }

        $bahan = $this->bahan->cariAktif($bahanId, $tokoId);

        if (!$bahan) {
            throw new Exception('Bahan baku tidak ditemukan.');
        }

        $satuanAsal = SatuanService::normalisasiSatuan($bahan['satuan']);

        if (!in_array($satuanTujuan, array_keys(SatuanService::satuanResepList()), true)) {
            throw new Exception('Satuan tujuan tidak tersedia.');
        }

        if ($satuanTujuan === $satuanAsal) {
            throw new Exception('Satuan tujuan harus berbeda dari satuan dasar.');
        }

        $ada = $this->konversi->cariByTujuan($bahanId, $satuanTujuan);

        if ($ada) {
            $id = (int)$ada['id'];
            $this->konversi->perbarui($id, $satuanAsal, $jumlahAsal, $jumlahTujuan);
        } else {
            $id = $this->konversi->tambah($bahanId, $satuanAsal, $satuanTujuan, $jumlahAsal, $jumlahTujuan);
        }

        return $this->konversi->cari($id);
    }
}
