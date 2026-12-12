<?php

namespace App\Services\HalamanPublik;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use App\Repositories\ProdukInventaris\ProdukRepository;
use App\Repositories\Toko\TokoRepository;
use Throwable;
use App\Services\ProdukInventaris\KetersediaanService;
use App\Services\Transaksi\ReservasiStokService;

/**
 * Menu toko untuk halaman PUBLIK (pelanggan memindai QR, tanpa login). Hanya membaca.
 *
 * Aturan:
 *  - toko harus ada DAN berstatus operasional 'aktif'; selain itu dianggap tidak ada (null),
 *    sehingga pelanggan tidak bisa membedakan "toko tidak ada" dari "toko dinonaktifkan";
 *  - produk = produk aktif milik toko itu (produk.toko_id = toko.id);
 *  - stok tersedia dihitung KetersediaanService, mesin yang sama dengan kasir;
 *  - hanya kolom yang perlu ditampilkan yang dikembalikan (tanpa resep, mode stok, id bahan, dst.).
 */
class MenuPublikService
{
    /** Jam buka / tutup di tabel toko tidak menyimpan zona waktu; diasumsikan WIB. */
    private const ZONA_WAKTU = 'Asia/Jakarta';

    private const PATH_HALAMAN = '/pages/halaman-publik/pesan_makanan.php';

    private PDO $pdo;
    private TokoRepository $toko;
    private ProdukRepository $produk;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->toko = new TokoRepository($pdo);
        $this->produk = new ProdukRepository($pdo);
    }

    /**
     * $mejaId: meja dari QR meja (?meja=). Hanya meja AKTIF milik toko itu yang diterima; selain itu 'meja' bernilai null dan
     * 'meja_diminta' true (halaman memberi catatan dan pesanan dianggap bawa pulang).
     *
     * @return array{
     *   toko: array{id:int, nama:string, jam_buka:?string, jam_tutup:?string, buka:?bool},
     *   meja: ?array{id:int, nama:string},
     *   meja_diminta: bool,
     *   kategori: string[],
     *   produk: array<int, array{id:int, nama:string, harga:float, foto:string, deskripsi:string, kategori:string, stok:float}>
     * }|null null bila toko tidak ada atau tidak aktif
     */
    public function muat(int $tokoId, ?int $mejaId = null): ?array
    {
        if ($tokoId <= 0) {
            return null;
        }

        $toko = $this->toko->cariPublik($tokoId);

        if (!$toko || ($toko['status_operasional'] ?? '') !== 'aktif') {
            return null;
        }

        $baris = $this->produk->daftarAktifByToko($tokoId);
        $grafStok = (new KetersediaanService($this->pdo))->muatGrafStok($tokoId);

        // 06-11-2026: stok yang dilihat pelanggan = stok tersedia dikurangi pesanan yang masih menunggu
        // (stok asli baru berkurang saat dapur memproses). Bila tabel pemesanan baru belum ada
        // (migrasi belum dijalankan), kembali ke stok tersedia biasa.
        $stokTampil = null;

        try {
            $stokTampil = (new ReservasiStokService($this->pdo))->hitung($tokoId);
        } catch (Throwable $e) {
            error_log('menu publik (stok tampil): ' . $e->getMessage());
        }

        $produk = [];
        $kategori = [];

        foreach ($baris as $b) {
            $namaKategori = trim((string)($b['nama_kategori'] ?? ''));

            if ($namaKategori !== '') {
                $kategori[mb_strtolower($namaKategori)] = $namaKategori;
            }

            $produk[] = [
                'id' => (int)$b['id'],
                'nama' => (string)$b['nama_produk'],
                'harga' => (float)$b['harga_jual'],
                'foto' => trim((string)($b['foto_produk'] ?? '')),
                'deskripsi' => trim((string)($b['deskripsi'] ?? '')),
                'kategori' => $namaKategori !== '' ? $namaKategori : 'Lainnya',
                'stok' => $stokTampil !== null
                    ? (float)($stokTampil[(int)$b['id']]['stok'] ?? 0)
                    : KetersediaanService::stokProdukTersedia($grafStok, $b)
            ];
        }

        natcasesort($kategori);

        $jamBuka = self::formatJam($toko['jam_buka'] ?? null);
        $jamTutup = self::formatJam($toko['jam_tutup'] ?? null);

        $meja = null;

        if ($mejaId !== null && $mejaId > 0) {
            $m = (new \App\Repositories\Transaksi\PemesananRepository($this->pdo))->mejaAktif($mejaId, $tokoId);
            $meja = $m ? ['id' => (int)$m['id'], 'nama' => (string)$m['nama_meja']] : null;
        }

        return [
            'toko' => [
                'id' => $tokoId,
                'nama' => (string)$toko['nama_toko'],
                'jam_buka' => $jamBuka,
                'jam_tutup' => $jamTutup,
                'buka' => self::sedangBuka(
                    $jamBuka,
                    $jamTutup,
                    new DateTimeImmutable('now', new DateTimeZone(self::ZONA_WAKTU))
                )
            ],
            'meja' => $meja,
            'meja_diminta' => $mejaId !== null && $mejaId > 0,
            'kategori' => array_values($kategori),
            'produk' => $produk
        ];
    }

    /**
     * Alamat lengkap halaman menu publik sebuah toko, mis.
     * https://situs.com/pages/halaman-publik/pesan_makanan.php?toko_id=12
     * Dipakai halaman QR Order untuk mengisi data-url QR Code.
     */
    public static function tautanMenu(string $situs, int $tokoId, ?int $mejaId = null): string
    {
        $tautan = rtrim($situs, '/') . self::PATH_HALAMAN . '?toko_id=' . $tokoId;

        // QR per meja: ?meja=<id> membuat pesanan yang masuk tahu meja pelanggannya.
        if ($mejaId !== null && $mejaId > 0) {
            $tautan .= '&meja=' . $mejaId;
        }

        return $tautan;
    }

    /**
     * Jam operasional untuk ditampilkan, mis. "08.00 - 21.00"; null bila jam belum diisi,
     * tidak valid, atau buka = tutup (tidak bisa dipastikan maksudnya).
     */
    public static function ringkasJam(?string $buka, ?string $tutup): ?string
    {
        $b = self::formatJam($buka);
        $t = self::formatJam($tutup);

        if ($b === null || $t === null || $b === $t) {
            return null;
        }

        return str_replace(':', '.', $b) . ' - ' . str_replace(':', '.', $t);
    }

    /** "08:00:00" -> "08:00"; null bila bukan format jam yang valid. */
    private static function formatJam(?string $jam): ?string
    {
        $menit = self::menitDalamHari($jam);

        if ($menit === null) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($menit, 60), $menit % 60);
    }

    private static function menitDalamHari(?string $jam): ?int
    {
        if (!is_string($jam) || !preg_match('/^(\d{1,2}):(\d{2})/', trim($jam), $m)) {
            return null;
        }

        $jamAngka = (int)$m[1];
        $menitAngka = (int)$m[2];

        if ($jamAngka > 23 || $menitAngka > 59) {
            return null;
        }

        return $jamAngka * 60 + $menitAngka;
    }

    /**
     * Apakah toko sedang buka pada $sekarang. Mendukung jam lewat tengah malam
     * (mis. buka 18:00, tutup 02:00). null bila jam tidak valid atau buka = tutup.
     */
    private static function sedangBuka(?string $buka, ?string $tutup, DateTimeImmutable $sekarang): ?bool
    {
        $b = self::menitDalamHari($buka);
        $t = self::menitDalamHari($tutup);

        if ($b === null || $t === null || $b === $t) {
            return null;
        }

        $m = ((int)$sekarang->format('G')) * 60 + (int)$sekarang->format('i');

        return $b < $t
            ? ($m >= $b && $m < $t)
            : ($m >= $b || $m < $t);
    }
}
