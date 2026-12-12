<?php

namespace App\Controllers\Toko;

use PDO;
use Exception;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Toko\AksesService;
use App\Services\Toko\DashboardService;

/**
 * Pintu masuk data grafik dashboard toko (process/toko/dashboard_process.php), hanya membaca.
 *
 *   GET aksi=grafik  toko_id  rentang=hari_ini|7_hari|30_hari|1_tahun  -> JSON {success, rentang, labels[], omzet[], profit[],
 *                                                                        pengeluaran[], transaksi[], produk_terjual[]}
 *
 * Gerbang: login; toko harus boleh diakses user (AksesService::alasanDitolak); akun tidak nonaktif; dan user harus
 * boleh membuka halaman dashboard.php (HalamanService::boleh), sama dengan gerbang halamannya.
 */
class DashboardController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        Sesi::tutupTulis();

        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || trim((string)($_GET['aksi'] ?? '')) !== 'grafik') {
                throw new Exception('Permintaan tidak valid.');
            }

            $userId = Sesi::userId();
            $tokoId = (int)($_GET['toko_id'] ?? 0);
            $alasan = (new AksesService($this->pdo))->alasanDitolak($userId, $tokoId);

            if ($alasan !== null) {
                throw new Exception($alasan);
            }

            $profil = (new UserRepository($this->pdo))->profilAkses($userId);

            if (!$profil || $profil['status_akun'] === 'nonaktif'
                || !(new HalamanService($this->pdo, dirname(__DIR__, 3)))->boleh($profil, 'dashboard.php')) {
                throw new Exception('Akun Anda tidak diizinkan membuka dashboard.');
            }

            $rentang = (string)($_GET['rentang'] ?? '7_hari');

            if (!DashboardService::rentangSah($rentang)) {
                throw new Exception('Rentang grafik tidak valid.');
            }

            Respon::json(['success' => true] + (new DashboardService($this->pdo))->grafik($tokoId, $rentang));
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
