<?php

namespace App\Services\Transaksi;

use Exception;
use PDO;
use App\Services\ProdukInventaris\KetersediaanService;
use App\Services\ProdukInventaris\SatuanService;

/**
 * STOK DITAHAN (hanya membaca, tidak mengubah database).
 *
 * Pesanan berstatus "menunggu" BELUM mengurangi stok (stok baru berkurang saat dapur menekan
 * "Proses"), tetapi porsinya sudah "dipegang" supaya tidak terjual dua kali. Kelas ini menghitung
 * stok TAMPIL = stok tersedia (KetersediaanService) dikurangi porsi yang dipegang pesanan menunggu.
 *
 * Caranya: graf stok toko dimuat ke memori, lalu setiap baris pesanan menunggu "dimasak" di
 * dalam graf itu dengan aturan yang SAMA dengan StokService::kurangiStokProduk (resep produk ->
 * bahan; bahan baku beresep otomatis diproduksi bila stok siap kurang; Produk Jadi; catat manual).
 * Jadi bahan yang dipakai bersama (mis. telur untuk dua menu) ikut mengurangi stok KEDUA menu.
 *
 * Dipakai: kasir.php, halaman pelanggan, endpoint polling, dan validasi saat pesanan dibuat.
 */
class ReservasiStokService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Simulasi murni (tanpa database) dari StokService::kurangiStokBahan: kurangi $jumlah bahan
     * $id di graf. Bahan baku beresep yang stoknya kurang "diproduksi" dulu (komponen
     * ikut berkurang). Stok boleh menjadi negatif di sini (= kekurangan); pembaca stok memakai max(0, ...).
     */
    public static function kurangiBahanSim(array &$g, int $id, float $jumlah, int $dalam = 0): void
    {
        if ($jumlah <= 0 || $dalam > 8 || !isset($g['bahan'][$id])) {
            return;
        }

        $b = $g['bahan'][$id];
        $stok = (float)$b['stok'];

        if (
            $stok + 0.00001 < $jumlah &&
            (float)($b['hasil_per_produksi'] ?? 0) > 0 &&
            !empty($b['komponen'])
        ) {
            $batch = ceil(round(($jumlah - $stok) / (float)$b['hasil_per_produksi'], 6));

            foreach ($b['komponen'] as $k) {
                self::kurangiBahanSim($g, (int)$k['id'], (float)$k['jumlah'] * $batch, $dalam + 1);
            }

            $stok += $batch * (float)$b['hasil_per_produksi'];
        }

        $g['bahan'][$id]['stok'] = $stok - $jumlah;
    }

    /**
     * Simulasi murni dari StokService::kurangiStokProduk (urutan cabang SAMA): catat manual ->
     * resep -> Produk Jadi -> produk.stok. Pemakaian produk.stok dicatat di $pakaiProduk[id].
     *
     * @param array $p id, stok, bahan_baku_id, mode_stok
     */
    public static function kurangiProdukSim(array &$g, array $p, int $jumlah, array &$pakaiProduk): void
    {
        $id = (int)$p['id'];

        if (($p['mode_stok'] ?? 'otomatis') === 'catat_sendiri') {
            $pakaiProduk[$id] = ($pakaiProduk[$id] ?? 0) + $jumlah;
            return;
        }

        $resep = $g['resep_produk'][$id] ?? [];

        if ($resep) {
            foreach ($resep as $r) {
                self::kurangiBahanSim($g, (int)$r['bahan_baku_id'], (float)$r['jumlah_pakai'] * $jumlah);
            }

            return;
        }

        if (!empty($p['bahan_baku_id'])) {
            self::kurangiBahanSim($g, (int)$p['bahan_baku_id'], (float)$jumlah);
            return;
        }

        $pakaiProduk[$id] = ($pakaiProduk[$id] ?? 0) + $jumlah;
    }

    /** Produk aktif satu toko: id => baris minimal untuk hitungan stok. */
    private function muatProduk(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_produk, stok, bahan_baku_id, mode_stok
            FROM produk
            WHERE toko_id = :toko_id AND aktif = 1
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $hasil[(int)$b['id']] = $b;
        }

        return $hasil;
    }

    /**
     * Baris pesanan yang MENAHAN stok: ITEM berstatus menunggu dan stok item itu belum dipotong (13-11-2026: per item;
     * pesanan yang sebagian itemnya sudah diproses tetap menahan sisa item yang masih menunggu).
     * $kecualiPemesananId = satu pesanan yang dilepas dari hitungan (saat pesanan itu sedang diedit).
     */
    private function muatTertahan(int $tokoId, ?int $kecualiPemesananId): array
    {
        $kecuali = $kecualiPemesananId ? ' AND p.id <> :kecuali' : '';
        $param = [':toko_id' => $tokoId];

        if ($kecualiPemesananId) {
            $param[':kecuali'] = $kecualiPemesananId;
        }

        // Yang dipegang = belum mengurangi stok (stok_terpotong = 0) DAN:
        //  (a) item dapur yang masih menunggu, atau
        //  (b) produk langsung (bahan baku / produk jadi / kelontong) pesanan QR yang belum dipotong kasir.
        // Produk langsung dari kasir sudah terpotong saat pesanan dibuat, jadi tidak dipegang lagi.
        $syarat = "d.stok_terpotong = 0 AND (
              (p.status_pesanan IN ('menunggu', 'diproses') AND d.status_item = 'menunggu')
              OR (p.sumber_pesanan = 'qr_order' AND p.status_pesanan <> 'batal' AND EXISTS (
                    SELECT 1 FROM produk pl
                    WHERE pl.id = d.produk_id AND pl.mode_stok = 'otomatis' AND pl.bahan_baku_id IS NOT NULL
                      AND NOT EXISTS (SELECT 1 FROM resep rl WHERE rl.produk_id = pl.id)
                ))
            )";

        $stmt = $this->pdo->prepare("
            SELECT d.id AS detail_id, d.produk_id, d.jumlah
            FROM detail_pemesanan d
            JOIN pemesanan p ON p.id = d.pemesanan_id
            WHERE p.toko_id = :toko_id
              AND $syarat
              $kecuali
            ORDER BY p.id ASC, d.id ASC
        ");
        $stmt->execute($param);
        $baris = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->pdo->prepare("
            SELECT o.detail_pemesanan_id, o.bahan_baku_id, o.jumlah_pakai
            FROM detail_pemesanan_bahan o
            JOIN detail_pemesanan d ON d.id = o.detail_pemesanan_id
            JOIN pemesanan p ON p.id = d.pemesanan_id
            WHERE p.toko_id = :toko_id
              AND $syarat
              $kecuali
        ");
        $stmt->execute($param);

        $ubahan = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $ubahan[(int)$o['detail_pemesanan_id']][] = [
                'bahan_baku_id' => (int)$o['bahan_baku_id'],
                'jumlah_pakai' => (float)$o['jumlah_pakai']
            ];
        }

        return ['baris' => $baris, 'ubahan' => $ubahan];
    }

    /** Terapkan semua pesanan menunggu ke graf $g; hasilnya pemakaian produk.stok per produk. */
    private function terapkanTertahan(array &$g, array $produk, array $tertahan): array
    {
        $pakai = [];

        foreach ($tertahan['baris'] as $b) {
            $p = $produk[(int)$b['produk_id']] ?? null;

            if (!$p) {
                continue;
            }

            $ubahan = $tertahan['ubahan'][(int)$b['detail_id']] ?? null;

            if ($ubahan) {
                // Dapur sudah menetapkan takaran sendiri untuk baris ini: itu yang dipegang.
                foreach ($ubahan as $o) {
                    self::kurangiBahanSim($g, $o['bahan_baku_id'], $o['jumlah_pakai']);
                }

                continue;
            }

            self::kurangiProdukSim($g, $p, (int)$b['jumlah'], $pakai);
        }

        return $pakai;
    }

    /**
     * Stok setiap produk aktif toko.
     *
     * @return array<int, array{stok: float, fisik: float, tertahan: float}>
     *   stok     = yang boleh dipesan sekarang (fisik dikurangi yang dipegang pesanan menunggu)
     *   fisik    = stok tersedia menurut mesin stok (belum memperhitungkan pesanan menunggu)
     *   tertahan = fisik - stok
     */
    public function hitung(int $tokoId, ?int $kecualiPemesananId = null): array
    {
        $g0 = (new KetersediaanService($this->pdo))->muatGrafStok($tokoId);
        $produk = $this->muatProduk($tokoId);

        $g1 = $g0;
        $pakai = $this->terapkanTertahan($g1, $produk, $this->muatTertahan($tokoId, $kecualiPemesananId));

        $hasil = [];

        foreach ($produk as $id => $p) {
            $fisik = max(0.0, KetersediaanService::stokProdukTersedia($g0, $p));

            $p1 = $p;
            $p1['stok'] = (float)$p['stok'] - ($pakai[$id] ?? 0);

            $tampil = min($fisik, max(0.0, KetersediaanService::stokProdukTersedia($g1, $p1)));

            $hasil[$id] = [
                'stok' => round($tampil, 2),
                'fisik' => round($fisik, 2),
                'tertahan' => round(max(0.0, $fisik - $tampil), 2)
            ];
        }

        return $hasil;
    }

    /**
     * Pastikan seluruh $items (produk_id, jumlah) muat di stok tampil. Baris dihitung berurutan
     * di graf yang sama, jadi dua menu yang berbagi bahan tidak saling menimpa.
     * Harus dipanggil di dalam kunci toko (lihat PemesananService) agar hasilnya tidak basi.
     *
     * @throws Exception bila ada produk tidak ditemukan / stok kurang
     */
    public function pastikanCukup(int $tokoId, array $items, ?int $kecualiPemesananId = null): void
    {
        $g = (new KetersediaanService($this->pdo))->muatGrafStok($tokoId);
        $produk = $this->muatProduk($tokoId);
        $pakai = $this->terapkanTertahan($g, $produk, $this->muatTertahan($tokoId, $kecualiPemesananId));

        $gabung = [];

        foreach ($items as $i) {
            $pid = (int)$i['produk_id'];
            $gabung[$pid] = ($gabung[$pid] ?? 0) + (int)$i['jumlah'];
        }

        foreach ($gabung as $pid => $jumlah) {
            $p = $produk[$pid] ?? null;

            if (!$p) {
                throw new Exception('Produk #' . $pid . ' tidak ditemukan atau tidak aktif.');
            }

            $p1 = $p;
            $p1['stok'] = (float)$p['stok'] - ($pakai[$pid] ?? 0);

            $tersedia = max(0.0, KetersediaanService::stokProdukTersedia($g, $p1));

            if ($jumlah > $tersedia + 0.00001) {
                throw new Exception(sprintf(
                    'Stok %s hanya tersedia %s (sebagian mungkin sedang dipesan pelanggan lain).',
                    $p['nama_produk'],
                    SatuanService::formatJumlah($tersedia)
                ));
            }

            self::kurangiProdukSim($g, $p, $jumlah, $pakai);
        }
    }
}
