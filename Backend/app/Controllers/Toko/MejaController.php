<?php

namespace App\Controllers\Toko;

use Exception;
use PDO;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Toko\AksesService;
use App\Services\Toko\MejaService;

/**
 * Pintu masuk form meja pada halaman QR Order (process/toko/meja_process.php): tambah, tambah banyak, ubah, hapus.
 * Selalu mengalihkan kembali ke halaman QR Order dengan ?status=success|error&msg=...
 *
 * Gerbang berlapis: sesi + token formulir (csrf), akses ke toko itu (AksesService), dan hak membuka halaman QR Order
 * (qr_order.php; ikut batas paket). Satu-satunya data yang ditulis adalah tabel meja milik toko itu.
 */
class MejaController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/transaksi/qr_order.php';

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

        try {
            if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
                throw new Exception('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
            }

            $tokoId = (int)($_POST['toko_id'] ?? 0);
            $userId = Sesi::userId();
            $alasan = (new AksesService($this->pdo))->alasanDitolak($userId, $tokoId);

            if ($alasan !== null) {
                throw new Exception($alasan);
            }

            $profil = (new UserRepository($this->pdo))->profilAkses($userId);

            if (!$profil || $profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            if (!(new HalamanService($this->pdo, dirname(__DIR__, 3)))->boleh($profil, 'qr_order.php')) {
                throw new Exception('Akun Anda tidak diizinkan mengatur meja dan QR Order.');
            }

            $pesan = (new MejaService($this->pdo))->tangani(trim((string)($_POST['aksi_meja'] ?? '')), $tokoId, $_POST);

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', $pesan);
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $e->getMessage());
        }
    }
}
