<?php

namespace App\Controllers\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\ProdukInventaris\BahanBakuService;
use App\Services\ProdukInventaris\KategoriService;
use App\Services\ProdukInventaris\KonversiBahanService;
use App\Services\ProdukInventaris\ProdukService;


class ProdukController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/produk-inventaris/produk.php';
    private const HALAMAN_DASHBOARD = '../../pages/halaman-owner/halaman-toko/dashboard.php';
    private const AKSI_JSON = ['simpan_konversi_bahan', 'tambah_kategori_quick', 'tambah_bahan_quick', 'simpan_resep_bahan'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Respon::alihkan(self::HALAMAN_DASHBOARD);
        }

        $aksi = $_POST['action'] ?? '';
        $json = in_array($aksi, self::AKSI_JSON, true);
        $tokoId = (int)($_POST['toko_id'] ?? 0);

        $alasan = (new AksesService($this->pdo))->alasanDitolak(Sesi::userId(), $tokoId);

        if ($alasan !== null) {
            $this->gagal($json, $alasan);
        }

        try {
            if ($json) {
                Respon::json(['status' => 'success', 'data' => $this->aksiJson($aksi, $tokoId)]);
            }

            $pesan = (new ProdukService($this->pdo))->tangani($aksi, $_POST, $_FILES);

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', $pesan);
        } catch (Throwable $e) {
            $this->gagal($json, $e->getMessage());
        }
    }

    private function aksiJson(string $aksi, int $tokoId): array
    {
        return match ($aksi) {
            'simpan_konversi_bahan' => (new KonversiBahanService($this->pdo))->simpan($tokoId, $_POST),
            'tambah_kategori_quick' => (new KategoriService($this->pdo))->tambahCepat(
                $tokoId,
                (string)($_POST['nama_kategori'] ?? '')
            ),
            'tambah_bahan_quick' => (new BahanBakuService($this->pdo))->tambahCepat($tokoId, $_POST),
            'simpan_resep_bahan' => (new BahanBakuService($this->pdo))->simpanResepCepat($tokoId, $_POST),
            default => throw new Exception('Aksi tidak dikenali.')
        };
    }

    private function gagal(bool $json, string $pesan): void
    {
        if ($json) {
            Respon::json(['status' => 'error', 'message' => $pesan]);
        }

        Respon::alihkanDenganPesan(self::HALAMAN, 'error', $pesan);
    }
}
