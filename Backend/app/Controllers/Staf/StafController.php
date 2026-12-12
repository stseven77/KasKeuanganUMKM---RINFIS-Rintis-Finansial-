<?php

namespace App\Controllers\Staf;

use PDO;
use PDOException;
use Throwable;
use Exception;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Akses\SkemaAksesService;
use App\Services\Staf\StafService;

/**
 * Pintu masuk AJAX halaman Staf (process/staf/staf_process.php). Jawaban JSON {success, message}.
 * Aksi: tambah, ubah (keduanya boleh membawa pilihan akses halaman: akses_mode = bawaan | kustom, akses_halaman = JSON daftar berkas).
 *
 * Gerbang berlapis: POST + token CSRF + login, lalu peran DARI DATABASE harus owner, penjaga pusat, atau owner cabang, dan
 * paket / hak aksesnya harus mengizinkan halaman staf.php (owner: atau multicabang/staf.php) lewat HalamanService::boleh.
 * Karyawan ditolak di sini meskipun mengirim permintaan langsung; setiap peran hanya mengelola peran di bawahnya (StafService).
 */
class StafController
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

        try {
            $kurang = (new SkemaAksesService($this->pdo))->pesanKurang();

            if ($kurang !== null) {
                throw new Exception($kurang);
            }

            $profil = (new UserRepository($this->pdo))->profilAkses(Sesi::userId());

            if (!$profil) {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            // Dua halaman staf memakai endpoint ini: staf.php (satu toko, di dalam dashboard toko) dan
            // multicabang/staf.php (semua cabang, hanya owner). Pelaku: owner, penjaga pusat, atau owner cabang (23-11-2026);
            // masing-masing hanya boleh mengelola peran yang lebih rendah (StafService::BISA_DIKELOLA). Hak halaman Staf
            // diperiksa dari database, jadi owner yang mencabutnya dari seorang penjaga pusat / owner cabang langsung berlaku.
            $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));
            $bolehHalaman = $halaman->boleh($profil, 'staf.php')
                || $halaman->boleh($profil, 'multicabang/staf.php');

            if (StafService::peranBisaDikelola((string)$profil['role']) === [] || !$bolehHalaman) {
                throw new Exception('Paket atau peran Anda tidak mengizinkan pengelolaan staf.');
            }

            if ($profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            $service = new StafService($this->pdo);
            $aksi = trim((string)($_POST['aksi'] ?? ''));

            // Halaman yang boleh diberikan ke staf (HalamanService::berkasBisaDiberikan): tanpa Multi Cabang, dan bagi owner cabang
            // hanya halaman yang ia punya sendiri. Staf (staf.php) tidak untuk karyawan: disaring lagi di StafService.
            // Owner mendapat daftar lengkap (termasuk halaman Multi Cabang, khusus untuk penjaga pusat); StafService menyaring menurut peran
            // staf yang dibuat / diubah.
            $berkasBoleh = $halaman->berkasBisaDiberikan($profil, 'penjaga_pusat');

            if ($aksi === 'tambah') {
                $service->tambah($profil, $_POST, $berkasBoleh);
                Respon::json(['success' => true, 'message' => 'Akun staf berhasil dibuat.']);
            }

            if ($aksi === 'ubah') {
                $service->ubah($profil, $_POST, $berkasBoleh);
                Respon::json(['success' => true, 'message' => 'Data staf berhasil diperbarui.']);
            }

            throw new Exception('Aksi tidak dikenali.');
        } catch (PDOException $e) {
            error_log('staf_process: ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => 'Terjadi kesalahan database. Coba lagi.']);
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
