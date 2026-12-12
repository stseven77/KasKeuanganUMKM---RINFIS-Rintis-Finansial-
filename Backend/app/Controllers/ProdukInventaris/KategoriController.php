<?php

namespace App\Controllers\ProdukInventaris;

use PDO;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\ProdukInventaris\KategoriService;

/**
 * Pintu masuk form halaman Kategori Produk (process/produk-inventaris/kategori_process.php):
 * tambah, edit, hapus. Selalu mengalihkan kembali ke halaman Kategori Produk dengan
 * ?status=success|error&msg=...
 */
class KategoriController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/produk-inventaris/kategori_produk.php';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Respon::alihkan(self::HALAMAN);
        }

        $aksi = trim((string)($_POST['action_kategori'] ?? ''));
        $tokoId = (int)($_POST['toko_id'] ?? 0);

        $alasan = (new AksesService($this->pdo))->alasanDitolak(Sesi::userId(), $tokoId);

        if ($alasan !== null) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $alasan);
        }

        try {
            $pesan = (new KategoriService($this->pdo))->tangani($aksi, $tokoId, $_POST);

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', $pesan);
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $e->getMessage());
        }
    }
}
