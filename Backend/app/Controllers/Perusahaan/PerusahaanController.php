<?php

namespace App\Controllers\Perusahaan;

use PDO;
use Throwable;
use Exception;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Akses\PaketService;
use App\Services\Perusahaan\PerusahaanService;

/**
 * Pintu masuk halaman Perusahaan (process/perusahaan/perusahaan_process.php). Jawaban JSON {success, message}.
 *
 *   POST aksi=simpan         nama_perusahaan, alamat_pusat, telepon, email_bisnis, [logo (berkas), hapus_logo=1], csrf  -> simpan detail perusahaan + logo
 *   POST aksi=tutup          csrf                                                        -> sembunyikan modal "isi data" sampai login berikutnya
 *
 * Gerbang (server, bukan hanya tampilan): POST + token CSRF + login; akun tidak nonaktif; peran DARI DATABASE harus owner utama atau penjaga pusat.
 *   - simpan / tutup : paket owner Enterprise / Custom (PaketService::punyaDataPerusahaan)
 * Perusahaan dan daftar cabang yang diubah SELALU milik user yang login (id dari database, bukan dari permintaan).
 */
class PerusahaanController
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
            $profil = (new UserRepository($this->pdo))->profilAkses(Sesi::userId());

            if (!$profil || $profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            // Owner dan penjaga pusat (26-11-2026: penjaga pusat boleh membuka halaman Multi Cabang). Perusahaan selalu dari akun yang login.
            if (!in_array($profil['role'], ['owner', 'penjaga_pusat'], true)) {
                throw new Exception('Hanya owner utama atau penjaga pusat yang dapat mengelola perusahaan.');
            }

            $aksi = trim((string)($_POST['aksi'] ?? ''));
            $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));
            $service = new PerusahaanService($this->pdo);
            $perusahaanId = $service->pastikanUntuk($profil);

            if ($perusahaanId === null) {
                throw new Exception('Akun Anda belum punya perusahaan.');
            }

            if ($aksi === 'simpan' || $aksi === 'tutup') {
                $paket = $halaman->paketBerlaku($profil)['paket'];

                if (!PaketService::punyaDataPerusahaan($paket)) {
                    throw new Exception('Data perusahaan hanya untuk paket Enterprise atau Custom.');
                }

                if ($aksi === 'tutup') {
                    $_SESSION['modal_perusahaan_ditutup'] = 1;
                    Sesi::tutupTulis();
                    Respon::json(['success' => true, 'message' => 'Modal ditutup sampai login berikutnya.']);
                }

                $service->simpan($perusahaanId, $_POST, isset($_FILES['logo']) && is_array($_FILES['logo']) ? $_FILES['logo'] : null);
                $_SESSION['modal_perusahaan_ditutup'] = 1;
                Sesi::tutupTulis();

                Respon::json(['success' => true, 'message' => 'Data perusahaan berhasil disimpan.']);
            }

            throw new Exception('Aksi tidak dikenali.');
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
