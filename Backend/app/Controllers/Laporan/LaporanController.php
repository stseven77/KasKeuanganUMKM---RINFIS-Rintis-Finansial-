<?php

namespace App\Controllers\Laporan;

use PDO;
use Exception;
use Throwable;
use PDOException;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Repositories\Toko\TokoRepository;
use App\Services\Akses\HalamanService;
use App\Services\Laporan\LaporanService;
use App\Services\Laporan\PdfLaporan;
use App\Services\Laporan\XlsxLaporan;
use App\Services\Toko\AksesService;

/**
 * Pintu masuk unduhan laporan (process/laporan/laporan_process.php). Hanya membaca; tidak mengubah data.
 *
 *   GET format=pdf|xlsx  dari=YYYY-MM-DD  sampai=YYYY-MM-DD  mode=toko|semua  [toko_id=N]  [bagian[]=riwayat_stok ...]
 *     -> berkas (Content-Disposition: attachment), atau JSON {success:false, message} bila ditolak / tidak sah.
 *
 * Gerbang berlapis:
 *   1. Login dan akun tidak nonaktif.
 *   2. mode=toko  : toko harus boleh diakses user (AksesService::alasanDitolak: owner = tokonya, staf = toko penugasannya).
 *      mode=semua : hanya owner utama atau penjaga pusat (26-11-2026) yang boleh membuka halaman Multi Cabang (multicabang.php atau multicabang/dashboard.php);
 *                   tokonya = SEMUA toko milik owner itu (id toko dari klien tidak dipakai).
 *   3. Tiap topik hanya boleh diunduh bila user boleh membuka halaman riwayatnya (HalamanService::boleh):
 *      riwayat_stok -> riwayat_stok.php, riwayat_transaksi -> riwayat_transaksi.php, mutasi_kas -> mutasi_kas.php,
 *      tagihan -> tagihan.php; 10-12-2026: antrian_pesanan -> antrian_pesanan.php, pelanggan_member -> pelanggan_member.php,
 *      transaksi_bahan_baku -> transaksi_bahan_baku.php, pemesanan -> daftar_pesanan.php, ulasan_pelanggan -> feedback.php. Dengan begitu paket yang belum punya riwayat (Free) dan staf yang tidak diberi halaman itu
 *      tidak bisa mengambilnya lewat unduhan. Topik yang diminta tetapi tidak diizinkan MENOLAK permintaan (tidak dibuang diam-diam).
 *      Tanpa parameter bagian = semua topik yang diizinkan.
 */
class LaporanController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        Sesi::tutupTulis();
        @set_time_limit(120);
        @ini_set('memory_limit', '256M');

        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                throw new Exception('Permintaan tidak valid.');
            }

            $format = strtolower(trim((string)($_GET['format'] ?? '')));

            if (!in_array($format, ['pdf', 'xlsx'], true)) {
                throw new Exception('Format laporan harus PDF atau Excel.');
            }

            $dari = trim((string)($_GET['dari'] ?? ''));
            $sampai = trim((string)($_GET['sampai'] ?? ''));
            LaporanService::periksaPeriode($dari, $sampai);

            $userId = Sesi::userId();
            $profil = (new UserRepository($this->pdo))->profilAkses($userId);

            if (!$profil || $profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));
            $tokoList = $this->tokoDiminta($profil, $halaman);
            $bagian = $this->bagianDiizinkan($profil, $halaman);

            $laporan = (new LaporanService($this->pdo))->susun($tokoList, $dari, $sampai, $bagian, (string)$profil['nama']);
            $nama = LaporanService::namaBerkas($laporan['toko_label'], $dari, $sampai);

            if ($format === 'xlsx') {
                $isi = (new XlsxLaporan())->bangun($laporan);
                $this->kirim($isi, $nama . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            }

            $this->kirim((new PdfLaporan())->bangun($laporan), $nama . '.pdf', 'application/pdf');
        } catch (PDOException $e) {
            error_log('laporan: ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => 'Data laporan gagal dibaca dari database. Coba lagi sebentar.']);
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Daftar toko yang akan dilaporkan, sudah lolos pemeriksaan akses.
     *
     * @return array<int, array{id: int|string, nama_toko: string}>
     * @throws Exception
     */
    private function tokoDiminta(array $profil, HalamanService $halaman): array
    {
        $mode = strtolower(trim((string)($_GET['mode'] ?? 'toko')));
        $tokoRepo = new TokoRepository($this->pdo);

        if ($mode === 'semua') {
            if (!in_array($profil['role'], ['owner', 'penjaga_pusat'], true)
                || !($halaman->boleh($profil, 'multicabang/dashboard.php') || $halaman->boleh($profil, 'multicabang.php'))) {
                throw new Exception('Laporan semua cabang hanya untuk owner utama atau penjaga pusat yang memiliki akses Multi Cabang.');
            }

            $toko = $tokoRepo->milikPerusahaan((int)($profil['perusahaan_id'] ?? 0));

            if (!$toko) {
                throw new Exception('Belum ada toko yang dapat dilaporkan.');
            }

            return $toko;
        }

        if ($mode !== 'toko') {
            throw new Exception('Mode laporan tidak valid.');
        }

        $tokoId = (int)($_GET['toko_id'] ?? 0);
        $alasan = (new AksesService($this->pdo))->alasanDitolak((int)$profil['id'], $tokoId);

        if ($alasan !== null) {
            throw new Exception($alasan);
        }

        $toko = $tokoRepo->cariPublik($tokoId);

        if ($toko === null) {
            throw new Exception('Toko tidak ditemukan.');
        }

        return [$toko];
    }

    /**
     * Topik yang akan dimuat. Yang diminta tetapi tidak diizinkan menolak seluruh permintaan.
     *
     * @return string[] kunci topik (LaporanService::BAGIAN)
     * @throws Exception
     */
    private function bagianDiizinkan(array $profil, HalamanService $halaman): array
    {
        $diizinkan = [];

        foreach (LaporanService::BAGIAN as $kunci => $info) {
            if ($halaman->boleh($profil, $info[1])) {
                $diizinkan[] = $kunci;
            }
        }

        if (!$diizinkan) {
            throw new Exception('Akun Anda belum memiliki akses ke halaman mana pun yang laporannya bisa diunduh (riwayat, keuangan, pemesanan, pelanggan, antrian, transaksi bahan baku, atau ulasan), sehingga belum ada laporan yang bisa diunduh.');
        }

        if (!isset($_GET['bagian']) || $_GET['bagian'] === '' || $_GET['bagian'] === []) {
            return $diizinkan;
        }

        $diminta = is_array($_GET['bagian']) ? $_GET['bagian'] : explode(',', (string)$_GET['bagian']);
        $hasil = [];

        foreach ($diminta as $k) {
            $k = trim((string)$k);

            if (!isset(LaporanService::BAGIAN[$k])) {
                throw new Exception('Topik laporan tidak dikenal.');
            }

            if (!in_array($k, $diizinkan, true)) {
                throw new Exception('Akun Anda tidak memiliki akses ke topik ' . LaporanService::BAGIAN[$k][0] . '.');
            }

            $hasil[] = $k;
        }

        return $hasil;
    }

    /** Kirim berkas sebagai unduhan lalu akhiri permintaan. */
    private function kirim(string $isi, string $namaBerkas, string $jenis): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . $jenis);
        header('Content-Disposition: attachment; filename="' . $namaBerkas . '"; filename*=UTF-8\'\'' . rawurlencode($namaBerkas));
        header('Content-Length: ' . strlen($isi));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $isi;
        exit;
    }
}
