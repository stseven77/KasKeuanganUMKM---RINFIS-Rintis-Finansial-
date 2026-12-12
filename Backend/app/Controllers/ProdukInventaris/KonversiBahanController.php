<?php

namespace App\Controllers\ProdukInventaris;

use PDO;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\ProdukInventaris\KonversiBahanService;

/**
 * Pintu masuk form halaman Konversi Bahan (process/produk-inventaris/konversi_process.php):
 * tambah, edit, hapus. Selalu mengalihkan (303) kembali ke halaman Konversi Bahan dengan
 * ?status=success|error&msg=...
 */
class KonversiBahanController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/produk-inventaris/konversi_bahan.php';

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

        $aksi = trim((string)($_POST['action_konversi'] ?? ''));
        $tokoId = (int)($_POST['toko_id'] ?? 0);

        $alasan = (new AksesService($this->pdo))->alasanDitolak(Sesi::userId(), $tokoId);

        if ($alasan !== null) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $alasan, 303);
        }

        try {
            $pesan = (new KonversiBahanService($this->pdo))->tangani($aksi, $tokoId, $_POST);

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', $pesan, 303);
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $e->getMessage(), 303);
        }
    }
}
