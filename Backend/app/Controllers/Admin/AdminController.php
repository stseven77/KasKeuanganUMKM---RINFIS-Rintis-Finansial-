<?php

namespace App\Controllers\Admin;

use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Admin\AdminService;
use App\Services\Admin\PengumumanService;
use App\Services\Akses\SkemaAksesService;

/**
 * Pintu masuk AJAX area admin (process/admin/admin_process.php). Jawaban selalu JSON
 * {success, message, redirect?}. Aksi:
 *
 *   atur_pin      pin, pin2                         PIN pertama admin
 *   ubah_paket    user_id, paket, batas_toko, halaman[], pin
 *   uji_owner     pin                               admin -> owner enterprise (uji coba)
 *   kembali_admin pin                               owner hasil uji -> admin lagi
 *
 * Pengumuman email (halaman pengumuman_admin.php; layanan: PengumumanService):
 *   hitung_penerima   perusahaan_id (0 = semua)      jumlah penerima aktif per peran
 *   kirim_uji         subjek, isi                    email contoh ke email admin yang login saja
 *   mulai_pengumuman  subjek, isi, peran[], perusahaan_id, token, pin   siapkan daftar penerima (token sekali pakai)
 *   kirim_batch       tanda                          kirim kelompok berikutnya
 *   batal_pengumuman                                 hentikan
 *
 * Gerbang: POST + token CSRF (Sesi::tokenAksesValid) + login. Peran dicek lagi di AdminService dari
 * database (bukan dari sesi), jadi sesi lama tidak bisa dipakai setelah peran berubah.
 */
class AdminController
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
        $aksi = trim((string)($_POST['aksi'] ?? ''));
        $service = new AdminService($this->pdo, dirname(__DIR__, 3));

        try {
            // Aksi di bawah memakai kolom / tabel migrasi 11-11-2026.
            $kurang = (new SkemaAksesService($this->pdo))->pesanKurang();

            if ($kurang !== null) {
                throw new \Exception($kurang);
            }

            switch ($aksi) {
                case 'atur_pin':
                    $service->aturPin($userId, trim((string)($_POST['pin'] ?? '')), trim((string)($_POST['pin2'] ?? '')));
                    Respon::json(['success' => true, 'message' => 'PIN admin tersimpan.']);
                    break;

                case 'ubah_paket':
                    $pesan = $service->ubahPaket($userId, $_POST);
                    Respon::json(['success' => true, 'message' => $pesan]);
                    break;

                case 'uji_owner':
                    $tujuan = $service->ujiSebagaiOwner($userId, trim((string)($_POST['pin'] ?? '')));
                    Respon::json([
                        'success' => true,
                        'message' => 'Sekarang Anda menguji sebagai owner Enterprise.',
                        'redirect' => $this->urlPages($tujuan)
                    ]);
                    break;

                case 'kembali_admin':
                    $tujuan = $service->kembaliKeAdmin($userId, trim((string)($_POST['pin'] ?? '')));
                    Respon::json([
                        'success' => true,
                        'message' => 'Kembali menjadi admin.',
                        'redirect' => $this->urlPages($tujuan)
                    ]);
                    break;

                case 'hitung_penerima':
                    $hasil = $this->pengumuman($service)->hitung($userId, (int)($_POST['perusahaan_id'] ?? 0));
                    Respon::json(['success' => true, 'message' => ''] + $hasil);
                    break;

                case 'kirim_uji':
                    $pesan = $this->pengumuman($service)->kirimUji($userId, [
                        'subjek' => (string)($_POST['subjek'] ?? ''),
                        'isi' => (string)($_POST['isi'] ?? '')
                    ]);
                    Respon::json(['success' => true, 'message' => $pesan]);
                    break;

                case 'mulai_pengumuman':
                    $hasil = $this->pengumuman($service)->mulai($userId, [
                        'subjek' => (string)($_POST['subjek'] ?? ''),
                        'isi' => (string)($_POST['isi'] ?? ''),
                        'peran' => $_POST['peran'] ?? [],
                        'perusahaan_id' => (int)($_POST['perusahaan_id'] ?? 0),
                        'token' => (string)($_POST['token'] ?? ''),
                        'pin' => (string)($_POST['pin'] ?? '')
                    ]);
                    Respon::json(['success' => true, 'message' => 'Pengiriman dimulai.'] + $hasil);
                    break;

                case 'kirim_batch':
                    $hasil = $this->pengumuman($service)->kirimBatch($userId, trim((string)($_POST['tanda'] ?? '')));
                    Respon::json(['success' => true, 'message' => (string)$hasil['pesan']] + $hasil);
                    break;

                case 'batal_pengumuman':
                    $this->pengumuman($service)->batal($userId);
                    Respon::json(['success' => true, 'message' => 'Pengiriman dibatalkan. Email yang sudah terkirim tidak bisa ditarik kembali.']);
                    break;

                default:
                    throw new \Exception('Aksi tidak dikenali.');
            }
        } catch (PDOException $e) {
            error_log('admin_process: ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => 'Terjadi kesalahan database. Coba lagi.']);
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    private function pengumuman(AdminService $service): PengumumanService
    {
        return new PengumumanService($this->pdo, $service);
    }

    /** Alamat dari akar situs ('/pages/...'), dibentuk dari lokasi endpoint ini (…/process/admin/admin_process.php). */
    private function urlPages(string $pathDiBawahPages): string
    {
        $dasar = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '', 3)), '/');

        return $dasar . '/pages/' . ltrim($pathDiBawahPages, '/');
    }
}
