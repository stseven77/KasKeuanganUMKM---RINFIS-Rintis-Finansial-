<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Repositories\ProdukInventaris\BahanBakuRepository;
use App\Repositories\ProdukInventaris\ResepRepository;

/**
 * Aturan bisnis bahan baku (19-11-2026): hanya ADA SATU jenis bahan baku. Yang membedakan hanya apakah
 * bahan itu punya resep (tabel resep, target bahan_baku_id) atau tidak. Bahan beresep membuat sendiri batch
 * yang kurang dari komponennya saat dipakai (StokService); bahan tanpa resep hanya memakai stok tercatat.
 * Bahan baku boleh juga dijual langsung (Produk Jadi di halaman Produk) dan dipakai sebagai komponen resep lain.
 */
class BahanBakuService
{
    private PDO $pdo;
    private BahanBakuRepository $bahan;
    private StokService $stok;
    private BahanService $pakai;
    private ResepService $resep;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->bahan = new BahanBakuRepository($pdo);
        $this->stok = new StokService($pdo);
        $this->pakai = new BahanService($pdo);
        $this->resep = new ResepService($pdo);
    }


    public function tangani(string $aksi, int $tokoId, array $in): string
    {
        if (!in_array($aksi, ['tambah', 'edit', 'hapus'], true)) {
            return '';
        }

        try {
            match ($aksi) {
                'tambah' => $this->tambah($tokoId, $in),
                'edit' => $this->edit($tokoId, $in),
                'hapus' => $this->hapus($tokoId, $in)
            };
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        return $aksi;
    }

    /** Huruf kecil untuk membandingkan nama (mbstring bisa tidak ada di hosting gratis). */
    private static function kecil(string $teks): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($teks, 'UTF-8') : strtolower($teks);
    }

    /** Apakah form mengirim resep: kotak "Bahan baku ini punya resep" dicentang. */
    private function adaResepDiForm(array $in): bool
    {
        return !empty($in['punya_resep']);
    }

    private function tambah(int $tokoId, array $in): void
    {
        $nama = trim($in['nama_item'] ?? '');
        $stok = max(0, round((float)($in['stok'] ?? 0), 2));
        $satuan = trim($in['satuan'] ?? '');
        $aktif = 1;

        if ($nama === '') {
            throw new Exception('Nama bahan baku wajib diisi.');
        }

        if ($satuan === '') {
            throw new Exception('Satuan wajib diisi.');
        }

        if ($this->bahan->namaAda($tokoId, $nama, 0, true)) {
            throw new Exception('Bahan baku dengan nama tersebut sudah ada.');
        }

        $this->pdo->beginTransaction();

        $id = $this->bahan->tambah($tokoId, $nama, $stok, $satuan, $aktif);

        if ($stok > 0) {
            $this->stok->catatRiwayatBahan($id, 'masuk', $stok, 0, $stok, 'Stok awal bahan baku');
        }

        if ($this->adaResepDiForm($in)) {
            $baris = $this->resep->siapkanBaris($tokoId, $in, $id);
            $this->resep->simpan($tokoId, ResepRepository::TARGET_BAHAN, $id, (float)($in['hasil_per_produksi'] ?? 0), $baris);
        }

        $this->pdo->commit();
    }

    private function edit(int $tokoId, array $in): void
    {
        $id = (int)($in['id'] ?? 0);
        $nama = trim($in['nama_item'] ?? '');
        $stokBaru = max(0, round((float)($in['stok'] ?? 0), 2));
        $satuan = trim($in['satuan'] ?? '');

        if ($id <= 0) {
            throw new Exception('ID bahan tidak valid.');
        }

        if ($nama === '') {
            throw new Exception('Nama bahan baku wajib diisi.');
        }

        if ($satuan === '') {
            throw new Exception('Satuan wajib diisi.');
        }

        $this->pdo->beginTransaction();

        $lama = $this->bahan->cari($id, $tokoId, true);

        if (!$lama) {
            throw new Exception('Bahan baku tidak ditemukan pada toko aktif.');
        }

        $stokLama = (float)$lama['stok'];
        $aktif = (int)$lama['aktif'];

        // Nama baru tidak boleh sama dengan bahan aktif lain (data lama yang sudah dobel tidak ikut terkunci bila namanya tidak diganti).
        if (
            self::kecil($nama) !== self::kecil((string)$lama['nama_item']) &&
            $this->bahan->namaAda($tokoId, $nama, $id, true)
        ) {
            throw new Exception('Bahan baku dengan nama tersebut sudah ada.');
        }

        // Satuan bahan yang punya resep terkunci: hasil per batch dan stoknya ditulis dalam satuan itu.
        $resepRepo = new ResepRepository($this->pdo);
        $resepLama = $resepRepo->cariByTarget(ResepRepository::TARGET_BAHAN, $id, true);

        if (
            $resepLama &&
            SatuanService::normalisasiSatuan($satuan) !== SatuanService::normalisasiSatuan((string)$lama['satuan'])
        ) {
            throw new Exception('Satuan bahan baku yang punya resep tidak bisa diubah. Hapus resepnya dulu bila memang perlu.');
        }

        $this->bahan->perbarui($id, $tokoId, $nama, $stokBaru, $satuan, $aktif);

        if (abs($stokBaru - $stokLama) > 0.0000001) {
            $this->stok->catatRiwayatBahan(
                $id,
                'penyesuaian',
                abs($stokBaru - $stokLama),
                $stokLama,
                $stokBaru,
                'Penyesuaian stok melalui edit bahan baku'
            );
        }

        if ($this->adaResepDiForm($in)) {
            $baris = $this->resep->siapkanBaris($tokoId, $in, $id);
            $this->resep->simpan($tokoId, ResepRepository::TARGET_BAHAN, $id, (float)($in['hasil_per_produksi'] ?? 0), $baris);
        } elseif ($resepLama) {
            // Kotak resep dimatikan: resepnya dihapus. Stok, riwayat, dan produk yang menjual bahan ini tidak berubah.
            $this->resep->hapus($tokoId, ResepRepository::TARGET_BAHAN, $id);
        }

        $this->pdo->commit();
    }

    private function hapus(int $tokoId, array $in): void
    {
        $id = (int)($in['id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('ID bahan tidak valid.');
        }

        $this->pdo->beginTransaction();

        $item = $this->bahan->cari($id, $tokoId, true);

        if (!$item) {
            throw new Exception('Bahan baku tidak ditemukan.');
        }

        $stokLama = (float)$item['stok'];

        $pesan = BahanService::pesanPemakaianBahan(
            $this->pakai->cariPemakaianBahan($tokoId, $id),
            'dihapus'
        );

        if ($pesan !== '') {
            throw new Exception($pesan);
        }

        if ($stokLama > 0) {
            $this->stok->catatRiwayatBahan(
                $id,
                'penyesuaian',
                $stokLama,
                $stokLama,
                0,
                'Bahan baku dihapus/nonaktifkan'
            );
        }

        $this->bahan->nonaktifkanDanKosongkan($id, $tokoId);

        $this->pdo->commit();
    }

    /**
     * Tambah bahan baku cepat (JSON): dari form Produk (Produk Jadi / Resep) dan dari baris resep di modal Bahan Baku.
     * Bahan langsung aktif dan TANPA resep; resepnya bisa ditambahkan lewat Edit di halaman Bahan Baku.
     */
    public function tambahCepat(int $tokoId, array $in): array
    {
        $nama = trim($in['nama_item'] ?? '');
        $stok = max(0, round((float)($in['stok'] ?? 0), 2));
        $satuan = SatuanService::normalisasiSatuan($in['satuan'] ?? 'pcs');

        if ($tokoId <= 0 || $nama === '') {
            throw new Exception('Nama bahan baku wajib diisi.');
        }

        if ($satuan === '') {
            $satuan = 'pcs';
        }

        if ($this->bahan->namaAda($tokoId, $nama, 0, true)) {
            throw new Exception('Bahan baku dengan nama tersebut sudah ada. Pilih dari daftar bahan.');
        }

        try {
            $this->pdo->beginTransaction();

            $id = $this->bahan->tambah($tokoId, $nama, $stok, $satuan);

            if ($stok > 0) {
                $this->stok->catatRiwayatBahan($id, 'masuk', $stok, 0, $stok, 'Stok awal bahan baku');
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        return [
            'id' => $id,
            'nama_item' => $nama,
            'satuan' => $satuan,
            'stok' => $stok,
            'punya_resep' => false
        ];
    }

    /**
     * Simpan resep untuk bahan baku yang baru dibuat lewat tambahCepat (JSON, modal resep di form Produk).
     * Hanya untuk bahan aktif milik toko ini. Komponen dan jumlahnya diperiksa ResepService::siapkanBaris
     * (termasuk larangan memakai diri sendiri) dan ResepService::simpan (termasuk resep melingkar).
     * Stok bahan tidak diubah.
     */
    public function simpanResepCepat(int $tokoId, array $in): array
    {
        $id = (int)($in['id'] ?? 0);
        $hasil = round((float)($in['hasil_per_produksi'] ?? 0), 2);

        if ($tokoId <= 0 || $id <= 0) {
            throw new Exception('ID bahan tidak valid.');
        }

        if (!$this->bahan->cariAktif($id, $tokoId)) {
            throw new Exception('Bahan baku tidak ditemukan atau tidak aktif.');
        }

        $baris = [];

        try {
            $this->pdo->beginTransaction();

            $baris = $this->resep->siapkanBaris($tokoId, $in, $id);
            $this->resep->simpan($tokoId, ResepRepository::TARGET_BAHAN, $id, $hasil, $baris);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        return [
            'id' => $id,
            'punya_resep' => true,
            'jumlah_komponen' => count($baris)
        ];
    }
}
