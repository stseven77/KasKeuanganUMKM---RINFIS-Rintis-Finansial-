<?php

namespace App\Controllers\Keuangan;

use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\Keuangan\AkunPembayaranService;

/**
 * Pintu masuk form halaman Akun Pembayaran (process/keuangan/akun_pembayaran_process.php):
 * tambah, ubah, hapus, jadikan_utama. Selalu mengalihkan kembali ke halaman Akun Pembayaran
 * dengan ?status=success|error&msg=...
 *
 * Gerbang berlapis: login + toko boleh diakses (AksesService::alasanDitolak), lalu peran pemilik
 * (AksesService::alasanKelolaKeuanganDitolak). Karyawan hanya bisa melihat halamannya.
 */
class AkunPembayaranController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/keuangan/akun_pembayaran.php';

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

        // Unggahan lebih besar dari post_max_size membuat PHP mengosongkan seluruh $_POST dan $_FILES.
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Respon::alihkanDenganPesan(
                self::HALAMAN,
                'error',
                'Ukuran unggahan melebihi batas server. Gunakan foto QRIS yang lebih kecil (maksimal 2 MB).'
            );
        }

        $aksi = trim((string)($_POST['action_akun'] ?? ''));
        $tokoId = (int)($_POST['toko_id'] ?? 0);
        $userId = Sesi::userId();

        $akses = new AksesService($this->pdo);
        $alasan = $akses->alasanDitolak($userId, $tokoId) ?? $akses->alasanKelolaKeuanganDitolak($userId);

        if ($alasan !== null) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $alasan);
        }

        try {
            $pesan = (new AkunPembayaranService($this->pdo))->tangani($aksi, $tokoId, $_POST, $_FILES);

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', $pesan);
        } catch (PDOException $e) {
            // Pesan SQL tidak ditampilkan ke pengguna; cukup dicatat di log server.
            error_log('akun_pembayaran: ' . $e->getMessage());

            Respon::alihkanDenganPesan(
                self::HALAMAN,
                'error',
                'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.'
            );
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $e->getMessage());
        }
    }
}
