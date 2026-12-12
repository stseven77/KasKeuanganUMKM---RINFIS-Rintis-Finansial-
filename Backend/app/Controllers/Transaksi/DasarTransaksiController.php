<?php

namespace App\Controllers\Transaksi;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Toko\AksesService;

/**
 * Dasar semua endpoint JSON halaman Transaksi (kasir, daftar pesanan, riwayat transaksi).
 * Gerbang berlapis: login + toko boleh diakses (AksesService); aksi menulis juga wajib token CSRF.
 * Keluaran selalu JSON: {ok: true, ...data} atau {ok: false, pesan: "..."}.
 */
abstract class DasarTransaksiController
{
    protected PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    protected function gagal(string $pesan, int $kode = 200): void
    {
        http_response_code($kode);
        Respon::json(['ok' => false, 'pesan' => $pesan]);
    }

    /** Parameter permintaan: aksi menulis memakai POST, aksi membaca memakai GET. */
    protected function param(string $nama, string $bawaan = ''): string
    {
        $sumber = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $_POST : $_GET;

        return trim((string)($sumber[$nama] ?? $bawaan));
    }

    /**
     * Pastikan permintaan boleh jalan. $menulis = POST + CSRF. Sesi dilepas begitu selesai dibaca
     * (data user dibaca dari database, bukan dari sesi).
     *
     * @return array{0:int,1:int} [userId, tokoId]
     */
    protected function gerbang(bool $menulis): array
    {
        header('Cache-Control: no-store');

        $metode = $_SERVER['REQUEST_METHOD'] ?? '';

        if ($menulis && $metode !== 'POST') {
            $this->gagal('Metode permintaan tidak valid.', 405);
        }

        if ($menulis) {
            $token = Sesi::tokenCsrf();
            $kirim = (string)($_POST['csrf_token'] ?? '');

            if ($token === '' || !hash_equals($token, $kirim)) {
                Sesi::tutupTulis();
                $this->gagal('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.', 403);
            }
        }

        $userId = Sesi::userId();
        $tokoId = (int)$this->param('toko_id', '0');
        Sesi::tutupTulis();

        $alasan = (new AksesService($this->pdo))->alasanDitolak($userId, $tokoId);

        if ($alasan !== null) {
            $this->gagal($alasan, $userId > 0 ? 403 : 401);
        }

        // Halaman yang dibatasi paket / hak akses (mis. halaman riwayat, premium ke atas) ikut dijaga di endpoint-nya,
        // bukan hanya disembunyikan dari menu: permintaan langsung dari akun yang tidak berhak ditolak.
        $syarat = $this->halamanSyarat();

        if ($syarat !== null) {
            $profil = (new UserRepository($this->pdo))->profilAkses($userId);

            if (!$profil || !(new HalamanService($this->pdo, dirname(__DIR__, 3)))->boleh($profil, $syarat)) {
                $this->gagal('Paket atau hak akses akun Anda tidak mengizinkan fitur ini.', 403);
            }
        }

        return [$userId, $tokoId];
    }

    /**
     * Berkas halaman (kunci HalamanService::KATALOG, mis. 'riwayat_transaksi.php') yang wajib boleh dibuka akun ini
     * agar endpoint-nya jalan; null = tidak ada syarat tambahan. Diganti controller turunan yang halamannya dibatasi paket.
     */
    protected function halamanSyarat(): ?string
    {
        return null;
    }

    /** Jalankan $kerja (mengembalikan array data) dan kirim sebagai JSON; galat diubah jadi pesan. */
    protected function kirim(callable $kerja): void
    {
        try {
            $data = $kerja();
            Respon::json(['ok' => true] + (is_array($data) ? $data : []));
        } catch (PDOException $e) {
            error_log(static::class . ': ' . $e->getMessage());
            $this->gagal($this->pesanGalatDatabase());
        } catch (Throwable $e) {
            $this->gagal($e->getMessage());
        }
    }

    /**
     * Pesan ke pengguna bila query gagal (pesan SQL-nya hanya ke error_log). Controller turunan
     * mengganti ini bila migrasi yang disarankan berbeda (mis. Mutasi Kas).
     */
    protected function pesanGalatDatabase(): string
    {
        return 'Terjadi kesalahan database. Pastikan migrasi normalisasi 02-12-2026 + 03-12-2026 (database/migrations/normalisasi) sudah dijalankan.';
    }

    /** Daftar item dari POST (dikirim sebagai JSON di kolom "items"); kosong -> null. */
    protected function itemPost(): ?array
    {
        $mentah = (string)($_POST['items'] ?? '');

        if ($mentah === '') {
            return null;
        }

        $data = json_decode($mentah, true);

        return is_array($data) ? $data : null;
    }

    protected function tidakDikenal(): void
    {
        $this->gagal('Aksi tidak dikenal.', 400);
    }
}
