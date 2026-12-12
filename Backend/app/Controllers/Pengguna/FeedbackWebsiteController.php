<?php

namespace App\Controllers\Pengguna;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Pengguna\FeedbackWebsiteService;

/**
 * Pintu masuk AJAX Feedback Website (process/pengguna/feedback_website_process.php). Jawaban JSON {success, message, ...}.
 *
 *   kirim        kategori, bintang, pesan     siapa pun yang login dan akunnya aktif (id pengirim dari sesi)
 *   ubah_status  id, status                   HANYA super_admin (peran dibaca dari database, bukan sesi)
 *
 * Gerbang: POST + token CSRF (Sesi::tokenAksesValid) + login + akun aktif. Admin yang sedang "menguji sebagai owner"
 * berperan owner di database, jadi tidak bisa mengubah status; ia kembali ke admin dulu.
 */
class FeedbackWebsiteController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Respon::json(['success' => false, 'message' => 'Permintaan tidak valid.']);
        }

        if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
            Respon::json(['success' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.']);
        }

        $userId = Sesi::userId();

        try {
            $akun = $userId > 0 ? (new UserRepository($this->pdo))->profilAkses($userId) : null;

            if ($akun === null || $akun['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            $service = new FeedbackWebsiteService($this->pdo);
            $aksi = $this->teks('aksi');

            if ($aksi === 'kirim') {
                $service->kirim($userId, [
                    'kategori' => $this->teks('kategori'),
                    'bintang' => $this->teks('bintang'),
                    'pesan' => $this->teks('pesan')
                ]);

                Respon::json(['success' => true, 'message' => 'Feedback berhasil dikirim. Terima kasih!']);
            }

            if ($aksi === 'ubah_status') {
                if ($akun['role'] !== 'super_admin') {
                    Respon::json(['success' => false, 'message' => 'Hanya admin yang boleh mengubah status masukan.']);
                }

                $status = $this->teks('status');
                $service->ubahStatus((int)$this->teks('id'), $status);

                Respon::json([
                    'success' => true,
                    'message' => 'Status diubah menjadi ' . (FeedbackWebsiteService::LABEL_STATUS[$status] ?? $status) . '.',
                    'status' => $status
                ]);
            }

            throw new Exception('Aksi tidak dikenali.');
        } catch (PDOException $e) {
            error_log('feedback_website_process: ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.']);
        } catch (Throwable $e) {
            // Pesan Exception service sudah aman ditampilkan (aturan isian, batas harian).
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Isian POST berupa teks (dipangkas); nilai yang bukan teks dianggap kosong. */
    private function teks(string $kunci): string
    {
        $nilai = $_POST[$kunci] ?? '';

        return is_string($nilai) ? trim($nilai) : '';
    }
}
