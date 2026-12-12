<?php

namespace App\Controllers\ProdukInventaris;

use Exception;
use PDO;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Perusahaan\SalinInventarisService;
use App\Services\Toko\AksesService;

/**
 * Impor produk & inventaris dari TOKO LAIN satu perusahaan (process/produk-inventaris/impor_process.php). Jawaban JSON.
 *
 *   GET  aksi=sumber  toko_id (tujuan), sumber_id                      -> {success, katalog:{kategori[], bahan_baku[], produk[]}}
 *                                                                          (tiap baris ditandai sudah_ada bila namanya sudah ada di toko tujuan)
 *   POST aksi=impor   toko_id, sumber_id, kategori[], bahan_baku[], produk[], [perbarui=1], csrf -> {success, message, catatan[]}
 *
 * Stok hasil impor SELALU nol. Aturan lengkapnya ada di Services/Perusahaan/SalinInventarisService.
 *
 * Gerbang (server): login; akun tidak nonaktif; peran dari database owner / penjaga pusat / owner cabang (karyawan tidak boleh); akses ke toko
 * tujuan (AksesService); hak membuka salah satu halaman produk / kategori / bahan baku; toko sumber harus milik PERUSAHAAN YANG SAMA dengan toko tujuan.
 */
class ImporInventarisController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        try {
            $metode = (string)($_SERVER['REQUEST_METHOD'] ?? '');
            $sumber = $metode === 'POST' ? $_POST : $_GET;

            if ($metode === 'POST' && !Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
                throw new Exception('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
            }

            $userId = Sesi::userId();
            $tokoId = (int)($sumber['toko_id'] ?? 0);
            $sumberId = (int)($sumber['sumber_id'] ?? 0);
            $alasan = (new AksesService($this->pdo))->alasanDitolak($userId, $tokoId);

            if ($alasan !== null) {
                throw new Exception($alasan);
            }

            $profil = (new UserRepository($this->pdo))->profilAkses($userId);

            if (!$profil || $profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            if (!in_array($profil['role'], ['owner', 'penjaga_pusat', 'owner_cabang'], true)) {
                throw new Exception('Impor dari toko lain hanya untuk owner, penjaga pusat, atau owner cabang.');
            }

            $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));

            if (!($halaman->boleh($profil, 'produk.php') || $halaman->boleh($profil, 'kategori_produk.php') || $halaman->boleh($profil, 'bahan_baku.php'))) {
                throw new Exception('Akun Anda tidak diizinkan mengelola produk dan inventaris.');
            }

            // Kedua toko harus milik perusahaan yang sama.
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) FROM toko a JOIN toko b ON b.perusahaan_id = a.perusahaan_id WHERE a.id = :tujuan AND b.id = :sumber'
            );
            $stmt->execute([':tujuan' => $tokoId, ':sumber' => $sumberId]);

            if ($sumberId <= 0 || $sumberId === $tokoId || (int)$stmt->fetchColumn() === 0) {
                throw new Exception('Toko sumber tidak valid. Pilih toko lain milik perusahaan yang sama.');
            }

            $layanan = new SalinInventarisService($this->pdo);

            if ($metode !== 'POST') {
                Respon::json(['success' => true, 'katalog' => $layanan->katalog($sumberId, $tokoId)]);
            }

            $hasil = $layanan->salin($sumberId, $tokoId, [
                'kategori' => (array)($_POST['kategori'] ?? []),
                'bahan_baku' => (array)($_POST['bahan_baku'] ?? []),
                'produk' => (array)($_POST['produk'] ?? []),
            ], !empty($_POST['perbarui']));

            Respon::json(['success' => true, 'message' => $hasil['pesan'], 'catatan' => $hasil['catatan']]);
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
