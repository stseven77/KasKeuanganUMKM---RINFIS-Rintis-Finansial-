<?php

namespace App\Controllers\Toko;

use PDO;
use Exception;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Services\Toko\AksesService;
use App\Services\Toko\TokoService;

/**
 * Pintu masuk form pengelolaan toko di modal header halaman owner
 * (process/toko/toko_process.php): tambah_toko dan edit_toko.
 *
 * Form mengirim `kembali` (alamat halaman yang sedang dibuka). Setelah selesai, browser
 * dialihkan ke sana dengan ?status=success|error&msg=... (halaman yang punya pesan
 * akan menampilkannya). Alamat `kembali` hanya diterima bila menuju halaman owner di
 * situs ini; selain itu dialihkan ke Dashboard.
 *
 * Gerbang: tambah_toko wajib owner utama berpaket multi toko dan belum mencapai batas toko
 * (AksesService::alasanTambahTokoDitolak); edit_toko wajib toko yang boleh diakses user
 * (AksesService::alasanDitolak) dan peran owner / owner cabang (alasanUbahTokoDitolak).
 */
class TokoController
{
    private const HALAMAN_BAWAAN = '../../pages/halaman-owner/halaman-toko/dashboard.php';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Respon::alihkan(self::HALAMAN_BAWAAN);
        }

        $aksi = trim((string)($_POST['action_toko'] ?? ''));
        $kembali = $this->alamatKembali((string)($_POST['kembali'] ?? ''));
        $userId = Sesi::userId();
        $akses = new AksesService($this->pdo);

        try {
            if ($aksi === 'tambah_toko') {
                $alasan = $akses->alasanTambahTokoDitolak($userId);

                if ($alasan !== null) {
                    throw new Exception($alasan);
                }

                $tokoId = (new TokoService($this->pdo))->tambah($userId, $_POST);

                Sesi::aktifkanToko($tokoId);

                // Header lebih mengutamakan ?toko_id= di alamat daripada sesi; dilepas
                // supaya toko baru benar-benar menjadi toko aktif.
                Respon::alihkanDenganPesan(
                    $this->tanpaParameter($kembali, ['status', 'msg', 'toko_id']),
                    'success',
                    'Toko baru berhasil ditambahkan.'
                );
            }

            if ($aksi === 'edit_toko') {
                $tokoId = (int)($_POST['toko_id'] ?? 0);
                $alasan = $akses->alasanDitolak($userId, $tokoId) ?? $akses->alasanUbahTokoDitolak($userId);

                if ($alasan !== null) {
                    throw new Exception($alasan);
                }

                (new TokoService($this->pdo))->ubah($tokoId, $_POST);

                Respon::alihkanDenganPesan(
                    $this->tanpaParameter($kembali, ['status', 'msg']),
                    'success',
                    'Data toko berhasil diperbarui.'
                );
            }

            throw new Exception('Aksi toko tidak dikenali.');
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(
                $this->tanpaParameter($kembali, ['status', 'msg']),
                'error',
                $e->getMessage()
            );
        }
    }

    /**
     * Alamat tujuan setelah selesai: hanya jalur di situs ini menuju /pages/halaman-owner/ (termasuk halaman-toko/ dan halaman-multicabang/ di dalamnya)
     * (diawali satu "/", tanpa "//" atau "\" di awal, tanpa baris baru); selain itu Dashboard.
     */
    private function alamatKembali(string $alamat): string
    {
        $alamat = trim($alamat);

        if (preg_match('#^(?:/(?!/)[^\\\\\r\n]*)?/pages/halaman-owner/[^\\\\\r\n]*$#', $alamat)) {
            return $alamat;
        }

        return self::HALAMAN_BAWAAN;
    }

    /**
     * Buang parameter query bernama $nama dari $alamat (mis. pesan lama dan toko_id).
     *
     * @param string[] $nama
     */
    private function tanpaParameter(string $alamat, array $nama): string
    {
        $posisi = strpos($alamat, '?');

        if ($posisi === false) {
            return $alamat;
        }

        $sisa = array_filter(
            explode('&', substr($alamat, $posisi + 1)),
            fn(string $bagian): bool => $bagian !== ''
                && !in_array(urldecode(explode('=', $bagian, 2)[0]), $nama, true)
        );

        return substr($alamat, 0, $posisi) . ($sisa ? '?' . implode('&', $sisa) : '');
    }
}
