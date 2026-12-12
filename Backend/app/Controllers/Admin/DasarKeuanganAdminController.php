<?php

namespace App\Controllers\Admin;

use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Admin\AdminService;
use App\Services\Admin\SkemaKeuanganAdminService;

/**
 * Dasar endpoint JSON Keuangan Admin (Tagihan Admin dan Mutasi Kas Admin), 30-11-2026.
 * Jawaban selalu JSON {success, message, ...data}. Semua aksi memakai POST + token CSRF admin (Sesi::tokenAksesValid),
 * sama seperti process/admin/admin_process.php.
 *
 * Gerbang berlapis: POST -> token CSRF -> login -> peran DIBACA DARI DATABASE (bukan sesi; admin yang sedang
 * "uji sebagai owner" berperan owner, jadi ditolak) -> akun aktif -> migrasi 30-11-2026 sudah jalan.
 * Aksi menulis wajib PIN admin (AdminService::verifikasiPin: 5 salah beruntun = terkunci 5 menit per sesi).
 */
class DasarKeuanganAdminController
{
    protected PDO $pdo;

    /** Aksi yang hanya membaca; semua aksi lain dianggap menulis dan wajib PIN. */
    protected const AKSI_BACA = ['daftar', 'detail'];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Daftar aksi yang dikenali controller turunan (wajib ditimpa). */
    protected function aksiDikenal(): array
    {
        return [];
    }

    /** Jalankan aksi yang sudah lolos gerbang. $adminId = id admin yang login. Turunan wajib menimpa dan mengakhiri dengan $this->sukses(). */
    protected function jalankan(string $aksi, int $adminId): void
    {
        $this->gagal('Aksi tidak dikenali.');
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->gagal('Permintaan tidak valid.');
        }

        if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
            $this->gagal('Sesi formulir kedaluwarsa. Muat ulang halaman.');
        }

        $aksi = trim((string)($_POST['aksi'] ?? ''));

        if (!in_array($aksi, $this->aksiDikenal(), true)) {
            $this->gagal('Aksi tidak dikenali.');
        }

        $adminId = Sesi::userId();
        $profil = $adminId > 0 ? (new UserRepository($this->pdo))->profilAkses($adminId) : null;

        if (!$profil || $profil['status_akun'] === 'nonaktif') {
            $this->gagal('Sesi berakhir. Silakan login ulang.');
        }

        if ($profil['role'] !== 'super_admin') {
            $this->gagal('Hanya admin yang dapat melakukan ini.');
        }

        try {
            $kurang = (new SkemaKeuanganAdminService($this->pdo))->pesanKurang();

            if ($kurang !== null) {
                throw new \Exception($kurang);
            }

            if (!in_array($aksi, self::AKSI_BACA, true)) {
                (new AdminService($this->pdo, dirname(__DIR__, 3)))->verifikasiPin($adminId, trim((string)($_POST['pin'] ?? '')));
            }

            $this->jalankan($aksi, $adminId);
        } catch (PDOException $e) {
            error_log(static::class . ': ' . $e->getMessage());
            $this->gagal('Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.');
        } catch (Throwable $e) {
            $this->gagal($e->getMessage());
        }
    }

    protected function param(string $nama, string $bawaan = ''): string
    {
        return trim((string)($_POST[$nama] ?? $bawaan));
    }

    protected function sukses(string $pesan, array $data = []): void
    {
        Respon::json(['success' => true, 'message' => $pesan] + $data);
    }

    protected function gagal(string $pesan): void
    {
        Respon::json(['success' => false, 'message' => $pesan]);
    }
}
