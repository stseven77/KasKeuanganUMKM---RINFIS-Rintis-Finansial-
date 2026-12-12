<?php

namespace App\Controllers\HalamanPublik;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Toko\TokoRepository;
use App\Repositories\Transaksi\PemesananRepository;
use App\Services\Operasional\FeedbackService;
use App\Services\Toko\PelangganService;
use App\Services\Transaksi\AntrianPesananService;
use App\Services\Transaksi\DiskonService;
use App\Services\Transaksi\PembayaranService;
use App\Services\Transaksi\ReservasiStokService;
use App\Services\Transaksi\SinyalService;

/**
 * Endpoint JSON halaman pelanggan (process/halaman-publik/pesan_process.php), TANPA login.
 *
 *  kirim  (POST) : masukkan pesanan ke antrean -> kode pelacakan
 *  status (GET)  : tahap pesanan (antri / menunggu / diproses / selesai / batal / gagal) + struk digital bila sudah dibayar
 *  stok   (GET)  : stok tampil semua menu toko (sudah dikurangi pesanan yang menunggu)
 *  feedback (POST): bintang 1-5 + komentar untuk pesanan sendiri (hanya setelah pesanan selesai; sekali per pesanan)
 *  diskon (POST) : pratinjau diskon untuk isi keranjang (hanya membaca; harga dari database)
 *  struk_kasir (GET): struk pesanan KASIR yang sudah dibayar (dibuka dari QR di layar kasir; hanya membaca, 07-12-2026)
 *
 * Perlindungan: toko harus aktif; kode pelacakan 32 heksa acak (tidak bisa ditebak) dan hanya membuka
 * data pesanannya sendiri; batas kiriman per IP; antrean penuh ditolak; kolom jebakan "website";
 * permintaan lintas situs (Origin berbeda) ditolak. Feedback dikenali dari kode pelacakan yang sama: toko, pesanan,
 * dan nama pelanggan diturunkan server dari kode itu, tidak pernah dari kiriman.
 */
class PesananPublikController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function keluar(array $data, int $kode = 200): void
    {
        http_response_code($kode);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        Respon::json($data);
    }

    private function gagal(string $pesan, int $kode = 200): void
    {
        $this->keluar(['ok' => false, 'pesan' => $pesan], $kode);
    }

    /** Toko untuk pelanggan: harus ada dan berstatus aktif (sama dengan halaman menu). */
    private function tokoAktif(int $tokoId): bool
    {
        $toko = $tokoId > 0 ? (new TokoRepository($this->pdo))->cariPublik($tokoId) : null;

        return $toko && ($toko['status_operasional'] ?? '') === 'aktif';
    }

    /** IP pengunjung; di belakang proxy hosting dipakai header penerusan bila ada (hanya untuk pembatasan kecepatan). */
    private static function ipPengunjung(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $kunci) {
            $nilai = trim(explode(',', (string)($_SERVER[$kunci] ?? ''))[0]);

            if ($nilai !== '' && filter_var($nilai, FILTER_VALIDATE_IP)) {
                return $nilai;
            }
        }

        return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function tangani(): void
    {
        // Pelanggan tidak memakai sesi; lepas kunci berkasnya sebelum apa pun.
        Sesi::tutupTulis();

        $metode = $_SERVER['REQUEST_METHOD'] ?? '';
        $aksi = trim((string)($metode === 'POST' ? ($_POST['aksi'] ?? '') : ($_GET['aksi'] ?? '')));

        try {
            switch ($aksi) {
                case 'kirim':
                    $this->kirim($metode);
                    break;
                case 'status':
                    $this->status();
                    break;
                case 'stok':
                    $this->stok();
                    break;
                case 'feedback':
                    $this->feedback($metode);
                    break;
                case 'diskon':
                    $this->diskon($metode);
                    break;
                case 'cek_member':
                    $this->cekMember();
                    break;
                case 'struk_kasir':
                    $this->strukKasir();
                    break;
                default:
                    $this->gagal('Aksi tidak dikenal.', 400);
            }
        } catch (PDOException $e) {
            error_log('pesan_process (publik): ' . $e->getMessage());
            $this->gagal('Terjadi gangguan. Silakan coba lagi beberapa saat lagi.', 500);
        } catch (Throwable $e) {
            $this->gagal($e->getMessage());
        }
    }

    /** Tolak permintaan POST yang berasal dari situs lain (header Origin berbeda dengan host halaman ini). */
    private function tolakLintasSitus(): void
    {
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');

        if ($origin !== '' && strcasecmp((string)parse_url($origin, PHP_URL_HOST), (string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))) !== 0) {
            $this->gagal('Permintaan ditolak.', 403);
        }
    }

    /**
     * Pratinjau diskon untuk keranjang pelanggan (23-11-2026): hanya membaca. Harga dan aturan dari database (pelanggan tidak bisa
     * mengirim harga); isi pesanan yang sebenarnya tetap dihitung ulang server saat dibuat (PemesananService::buat).
     */
    private function diskon(string $metode): void
    {
        if ($metode !== 'POST') {
            $this->gagal('Metode permintaan tidak valid.', 405);
        }

        $this->tolakLintasSitus();
        $tokoId = (int)($_POST['toko_id'] ?? 0);

        if (!$this->tokoAktif($tokoId)) {
            $this->gagal('Toko tidak ditemukan atau sedang tidak aktif.', 404);
        }

        $items = json_decode((string)($_POST['items'] ?? ''), true);
        $items = is_array($items) ? array_slice($items, 0, 60) : [];

        $this->keluar(['ok' => true] + (new DiskonService($this->pdo))->pratinjau($tokoId, $items));
    }

    /**
     * Status member untuk nomor telepon yang sedang diketik pelanggan (hanya membaca). Yang dikirim hanya nama depan dan
     * poin; nomor telepon, kode member, dan data lain pelanggan tidak pernah dikirim.
     * status: 'member' | 'belum' (belum terdaftar atau bukan member) | 'kosong' (nomor belum lengkap).
     */
    private function cekMember(): void
    {
        $tokoId = (int)($_GET['toko_id'] ?? 0);

        if (!$this->tokoAktif($tokoId)) {
            $this->gagal('Toko tidak ditemukan atau sedang tidak aktif.', 404);
            return;
        }

        $telepon = trim((string)($_GET['telepon'] ?? ''));

        if (!preg_match('/^[0-9+\s()-]{3,20}$/', $telepon)) {
            $this->keluar(['ok' => true, 'status' => 'kosong']);
            return;
        }

        $cek = (new PelangganService($this->pdo))->cekTelepon($tokoId, $telepon);

        if ($cek === null) {
            $this->keluar(['ok' => true, 'status' => 'kosong']);
            return;
        }

        if (!$cek['ada'] || $cek['jenis'] !== 'member') {
            $this->keluar(['ok' => true, 'status' => 'belum']);
            return;
        }

        $depan = trim((string)preg_split('/\s+/', trim((string)$cek['nama']))[0]);

        $this->keluar([
            'ok' => true,
            'status' => 'member',
            'nama_depan' => $depan !== '' ? $depan : 'Pelanggan',
            'poin' => (int)$cek['poin']
        ]);
    }

    private function kirim(string $metode): void
    {
        if ($metode !== 'POST') {
            $this->gagal('Metode permintaan tidak valid.', 405);
        }

        $this->tolakLintasSitus();

        // Kolom jebakan untuk bot: manusia tidak melihat / mengisinya.
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            $this->gagal('Pesanan tidak dapat diproses.', 400);
        }

        $tokoId = (int)($_POST['toko_id'] ?? 0);

        if (!$this->tokoAktif($tokoId)) {
            $this->gagal('Toko tidak ditemukan atau sedang tidak aktif.', 404);
        }

        $items = json_decode((string)($_POST['items'] ?? ''), true);

        $antrian = new AntrianPesananService($this->pdo);

        $kode = $antrian->masuk($tokoId, [
            'nama' => $_POST['nama'] ?? '',
            'telepon' => $_POST['telepon'] ?? '',
            'meja_id' => $_POST['meja_id'] ?? 0,
            'items' => is_array($items) ? $items : []
        ], self::ipPengunjung());

        // Coba giliran sekarang; bila pengurus lain sedang bekerja, kiriman ini akan diambilnya.
        $antrian->kuras($tokoId, 6);

        $this->keluar([
            'ok' => true,
            'kode' => $kode,
            'status' => $antrian->status($kode, new PembayaranService($this->pdo))
        ]);
    }

    /**
     * Struk pesanan KASIR yang sudah dibayar (07-12-2026). Dibuka pelanggan dari QR di layar kasir.
     * Hanya sumber 'kasir' (pesanan QR Order punya halamannya sendiri); pesanan batal tidak ditampilkan.
     * Kode pelacakan 32 heksa acak adalah kunci aksesnya, sama seperti halaman status.
     */
    private function strukKasir(): void
    {
        $kode = trim((string)($_GET['kode'] ?? ''));

        if (!preg_match('/^[a-f0-9]{32}$/', $kode)) {
            $this->gagal('Kode struk tidak valid.', 404);
        }

        $p = (new PemesananRepository($this->pdo))->cariByKode($kode);

        if (!$p || ($p['sumber_pesanan'] ?? '') !== 'kasir' || ($p['status_pesanan'] ?? '') === 'batal') {
            $this->gagal('Struk tidak ditemukan.', 404);
        }

        $struk = (new PembayaranService($this->pdo))->struk((int)$p['toko_id'], (int)$p['id']);

        if (!$struk) {
            $this->gagal('Struk belum tersedia. Pembayaran belum tercatat.', 404);
        }

        $this->keluar(['ok' => true, 'struk' => $struk]);
    }

    private function status(): void
    {
        $kode = trim((string)($_GET['kode'] ?? ''));

        if (!preg_match('/^[a-f0-9]{32}$/', $kode)) {
            $this->gagal('Kode pesanan tidak valid.', 404);
        }

        [$tanda, $masihAntri] = (new SinyalService($this->pdo))->tandaPesanan($kode);

        if (!$masihAntri && (string)($_GET['tanda'] ?? '') === $tanda) {
            $this->keluar(['ok' => true, 'berubah' => false, 'tanda' => $tanda]);
        }

        $antrian = new AntrianPesananService($this->pdo);
        $bayar = new PembayaranService($this->pdo);
        $status = $antrian->status($kode, $bayar);

        if ($status === null) {
            $this->gagal('Pesanan tidak ditemukan.', 404);
        }

        // Pelanggan menunggu giliran: tiap pertanyaan status sekaligus membantu menjalankan antrean.
        if ($status['tahap'] === 'antri') {
            $antrian->kuras((int)$status['toko_id'], 4);
            $status = $antrian->status($kode, $bayar) ?? $status;
            [$tanda] = (new SinyalService($this->pdo))->tandaPesanan($kode);
        }

        // Pesanan selesai: beri tahu halaman apakah sudah dinilai (supaya formulir tidak muncul lagi setelah halaman dimuat ulang).
        if (($status['tahap'] ?? '') === 'selesai') {
            $status['feedback'] = $this->feedbackSudahAda($kode);
        }

        unset($status['toko_id']);

        $this->keluar(['ok' => true, 'berubah' => true, 'tanda' => $tanda, 'status' => $status]);
    }

    /** Feedback yang sudah ada untuk kode ini; galat database tidak boleh merusak pelacakan, jadi dianggap belum ada. */
    private function feedbackSudahAda(string $kode): ?array
    {
        try {
            return (new FeedbackService($this->pdo))->ringkasByKode($kode);
        } catch (Throwable $e) {
            error_log('pesan_process (feedback status): ' . $e->getMessage());

            return null;
        }
    }

    private function feedback(string $metode): void
    {
        if ($metode !== 'POST') {
            $this->gagal('Metode permintaan tidak valid.', 405);
        }

        $this->tolakLintasSitus();

        // Kolom jebakan untuk bot (sama dengan kirim pesanan).
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            $this->gagal('Penilaian tidak dapat diproses.', 400);
        }

        $simpan = (new FeedbackService($this->pdo))->kirimDariPelanggan(
            trim((string)($_POST['kode'] ?? '')),
            (int)($_POST['bintang'] ?? 0),
            (string)($_POST['komentar'] ?? '')
        );

        $this->keluar(['ok' => true, 'pesan' => 'Terima kasih atas penilaian Anda!', 'feedback' => $simpan]);
    }

    private function stok(): void
    {
        $tokoId = (int)($_GET['toko_id'] ?? 0);

        if (!$this->tokoAktif($tokoId)) {
            $this->gagal('Toko tidak ditemukan atau sedang tidak aktif.', 404);
        }

        $tanda = (new SinyalService($this->pdo))->tandaToko($tokoId);

        if ((string)($_GET['tanda'] ?? '') === $tanda) {
            $this->keluar(['ok' => true, 'berubah' => false, 'tanda' => $tanda]);
        }

        $stok = [];

        foreach ((new ReservasiStokService($this->pdo))->hitung($tokoId) as $id => $s) {
            $stok[$id] = $s['stok'];
        }

        $this->keluar(['ok' => true, 'berubah' => true, 'tanda' => $tanda, 'stok' => $stok]);
    }
}
