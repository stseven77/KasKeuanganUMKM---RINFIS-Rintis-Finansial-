<?php

namespace App\Controllers\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\ProdukInventaris\BahanBakuService;

/**
 * Pintu masuk form halaman Bahan Baku (process/produk-inventaris/bahan_baku_process.php):
 * tambah, edit (keduanya boleh membawa resep bahan baku), dan hapus. Stok bertambah hanya lewat Transaksi Bahan Baku (10-12-2026).
 * Aksi biasa selalu mengalihkan (303) kembali ke halaman Bahan Baku dengan ?status=success|error&msg=...
 * Satu aksi JSON: action_bahan=tambah_cepat (tombol "+ Bahan Baru" di baris resep modal Bahan Baku).
 */
class BahanBakuController
{
    private const HALAMAN = '../../pages/halaman-owner/halaman-toko/produk-inventaris/bahan_baku.php';

    /** Pesan sukses menurut kode yang dikembalikan BahanBakuService::tangani(). */
    private const PESAN = [
        'tambah' => 'Bahan baku berhasil ditambahkan dan stok awal dicatat.',
        'edit' => 'Data bahan baku berhasil diperbarui.',
        'hapus' => 'Bahan baku berhasil dihapus dari daftar dan riwayat stok tetap disimpan.'
    ];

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

        $aksi = trim((string)($_POST['action_bahan'] ?? ''));
        $tokoId = (int)($_POST['toko_id'] ?? 0);

        $json = $aksi === 'tambah_cepat';
        $alasan = (new AksesService($this->pdo))->alasanDitolak(Sesi::userId(), $tokoId);

        if ($alasan !== null) {
            if ($json) {
                Respon::json(['status' => 'error', 'message' => $alasan]);
            }

            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $alasan, 303);
        }

        try {
            if ($json) {
                Respon::json([
                    'status' => 'success',
                    'data' => (new BahanBakuService($this->pdo))->tambahCepat($tokoId, $_POST)
                ]);
            }

            $kode = (new BahanBakuService($this->pdo))->tangani($aksi, $tokoId, $_POST);

            if ($kode === '') {
                throw new Exception('Aksi bahan baku tidak dikenal.');
            }

            Respon::alihkanDenganPesan(self::HALAMAN, 'success', self::PESAN[$kode], 303);
        } catch (Throwable $e) {
            if ($json) {
                Respon::json(['status' => 'error', 'message' => $e->getMessage()]);
            }

            Respon::alihkanDenganPesan(self::HALAMAN, 'error', $e->getMessage(), 303);
        }
    }
}
