<?php

namespace App\Services\ProdukInventaris;

use PDO;

/**
 * Stok TERSEDIA (hanya membaca): memuat graf stok satu toko ke memori lalu menghitung stok
 * bahan & produk. Bahan baku yang punya resep (tabel resep / resep_item) dianggap bisa DIPRODUKSI
 * otomatis, jadi stok tersedianya = stok siap + yang bisa dibuat dari komponennya (kelipatan batch utuh).
 * Bahan tanpa resep hanya memakai stok yang tercatat.
 *
 * Bentuk graf ($g):
 *   $g['bahan'][id]        = [id, nama_item, stok, satuan, aktif, hasil_per_produksi|null, komponen => [[id, jumlah], ...]]
 *   $g['resep_produk'][id] = [[bahan_baku_id, jumlah_pakai], ...]   (resep produk jual; kunci = produk_id)
 */
class KetersediaanService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Muat seluruh data stok satu toko ke memori (3 query), supaya stok tersedia
     * semua produk bisa dihitung tanpa query per produk, termasuk resep bahan baku bersarang.
     */
    public function muatGrafStok(int $tokoId): array
    {
        $g = ['bahan' => [], 'resep_produk' => []];

        $stmt = $this->pdo->prepare("
            SELECT
                bb.id, bb.nama_item, bb.stok, bb.satuan, bb.aktif,
                r.hasil_per_produksi
            FROM bahan_baku bb
            LEFT JOIN resep r
                ON r.bahan_baku_id = bb.id
            WHERE bb.toko_id = :toko_id
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $b['komponen'] = [];
            $g['bahan'][(int)$b['id']] = $b;
        }

        // Komponen resep bahan baku (resep.bahan_baku_id terisi)
        $stmt = $this->pdo->prepare("
            SELECT
                r.bahan_baku_id AS target_id,
                i.bahan_baku_id AS komponen_id,
                i.jumlah_pakai
            FROM item_resep i
            JOIN resep r
                ON r.id = i.resep_id
            JOIN bahan_baku bb
                ON bb.id = r.bahan_baku_id
            WHERE bb.toko_id = :toko_id
            ORDER BY i.id ASC
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $i) {
            $targetId = (int)$i['target_id'];

            if (isset($g['bahan'][$targetId])) {
                $g['bahan'][$targetId]['komponen'][] = [
                    'id' => (int)$i['komponen_id'],
                    'jumlah' => (float)$i['jumlah_pakai']
                ];
            }
        }

        // Komponen resep produk jual (resep.produk_id terisi)
        $stmt = $this->pdo->prepare("
            SELECT r.produk_id, i.bahan_baku_id, i.jumlah_pakai
            FROM item_resep i
            JOIN resep r
                ON r.id = i.resep_id
            JOIN produk p
                ON p.id = r.produk_id
            WHERE p.toko_id = :toko_id
            ORDER BY i.id ASC
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $g['resep_produk'][(int)$r['produk_id']][] = [
                'bahan_baku_id' => (int)$r['bahan_baku_id'],
                'jumlah_pakai' => (float)$r['jumlah_pakai']
            ];
        }

        return $g;
    }

    /** Apakah bahan di graf punya resep yang bisa memproduksinya (>= 1 komponen dan hasil per batch > 0). */
    public static function bisaDiproduksi(array $b): bool
    {
        return !empty($b['komponen']) && (float)($b['hasil_per_produksi'] ?? 0) > 0;
    }

    /**
     * Stok yang tersedia untuk dipakai dari satu bahan. Bahan beresep = stok siap + yang bisa
     * dibuat dari komponennya (kelipatan batch utuh). Bahan nonaktif dianggap 0.
     */
    public static function stokBahanTersedia(array $g, int $id, int $kedalaman = 0): float
    {
        $b = $g['bahan'][$id] ?? null;

        if (!$b || (int)$b['aktif'] !== 1 || $kedalaman > 8) {
            return 0.0;
        }

        $stok = max(0.0, (float)$b['stok']);

        if (self::bisaDiproduksi($b)) {
            $batch = null;

            foreach ($b['komponen'] as $k) {
                if ($k['jumlah'] <= 0) {
                    continue;
                }

                $bisa = floor(round(
                    self::stokBahanTersedia($g, $k['id'], $kedalaman + 1) / $k['jumlah'],
                    6
                ));

                $batch = $batch === null ? $bisa : min($batch, $bisa);
            }

            if ($batch !== null && $batch > 0) {
                $stok += $batch * (float)$b['hasil_per_produksi'];
            }
        }

        return round($stok, 2);
    }

    /**
     * Stok tersedia sebuah produk:
     *   catat manual (mode_stok catat_sendiri)  -> produk.stok
     *   punya resep                             -> min(stok tersedia komponen / jumlah pakai)
     *   Produk Jadi (bahan_baku_id)            -> stok tersedia bahan baku yang dijual (bahan beresep ikut dihitung)
     *   lainnya                                 -> produk.stok
     * $p minimal berisi: id, stok, bahan_baku_id, mode_stok
     */
    public static function stokProdukTersedia(array $g, array $p): float
    {
        // Produk "Catat Manual": stok = angka yang dicatat sendiri, tidak terhubung ke bahan.
        if (($p['mode_stok'] ?? 'otomatis') === 'catat_sendiri') {
            return (float)$p['stok'];
        }

        $rows = $g['resep_produk'][(int)$p['id']] ?? [];

        if ($rows) {
            $min = null;

            foreach ($rows as $r) {
                if ($r['jumlah_pakai'] <= 0) {
                    continue;
                }

                $bisa = floor(round(
                    self::stokBahanTersedia($g, $r['bahan_baku_id']) / $r['jumlah_pakai'],
                    6
                ));

                $min = $min === null ? $bisa : min($min, $bisa);
            }

            return $min === null ? 0.0 : max(0.0, (float)$min);
        }

        if (!empty($p['bahan_baku_id'])) {
            return self::stokBahanTersedia($g, (int)$p['bahan_baku_id']);
        }

        return (float)$p['stok'];
    }

    /**
     * Susun rincian resep sebuah bahan baku untuk ditampilkan di Resep Produk:
     * komposisi per batch + takaran setara untuk $takaran (dalam satuan bahan itu),
     * rekursif untuk komponen yang juga punya resep. Null bila bahan tidak punya resep.
     */
    public static function susunDetailResepBahan(array $g, int $bahanId, float $takaran, int $kedalaman = 0): ?array
    {
        $b = $g['bahan'][$bahanId] ?? null;

        if (!$b || $kedalaman > 6 || !self::bisaDiproduksi($b)) {
            return null;
        }

        $hasil = (float)$b['hasil_per_produksi'];
        $rasio = $takaran / $hasil;
        $komponen = [];

        foreach ($b['komponen'] as $k) {
            $kb = $g['bahan'][$k['id']] ?? null;

            if (!$kb) {
                continue;
            }

            $perTakaran = (float)$k['jumlah'] * $rasio;

            $komponen[] = [
                'nama' => $kb['nama_item'],
                'satuan' => $kb['satuan'],
                'per_batch' => (float)$k['jumlah'],
                'per_takaran' => $perTakaran,
                'stok' => (float)$kb['stok'],
                'anak' => self::susunDetailResepBahan($g, (int)$k['id'], $perTakaran, $kedalaman + 1)
            ];
        }

        return [
            'nama' => $b['nama_item'],
            'satuan' => $b['satuan'],
            'hasil_per_produksi' => $hasil,
            'takaran' => $takaran,
            'komponen' => $komponen
        ];
    }

    /**
     * Ringkasan resep sebuah bahan baku, untuk halaman Bahan Baku. Angkanya memakai fungsi yang SAMA
     * dengan mesin stok (stokBahanTersedia), jadi tampilan selalu sama dengan yang dipakai kasir.
     *
     *   punya_resep      : bahan ini punya resep (>= 1 komponen)
     *   stok_siap        : stok yang tercatat di bahan_baku
     *   batch_kapasitas  : berapa batch utuh yang bisa dibuat dari komponen sekarang
     *   jumlah_kapasitas : batch_kapasitas x hasil per batch
     *   tersedia         : stok yang benar-benar bisa dipakai (stok siap + kapasitas)
     *   pembatas         : komponen yang paling membatasi jumlah batch
     *   komponen         : per komponen: kebutuhan per batch, tersedia, cukup untuk berapa batch
     *
     * Dihitung langsung setiap halaman dibuka (tidak disimpan di database), karena angkanya berubah
     * setiap stok komponen berubah.
     */
    public static function ringkasanResepBahan(array $g, int $bahanId): ?array
    {
        $b = $g['bahan'][$bahanId] ?? null;

        if (!$b) {
            return null;
        }

        $hasil = (float)($b['hasil_per_produksi'] ?? 0);
        $stokSiap = max(0.0, (float)$b['stok']);

        $komponen = [];
        $batchMin = null;
        $pembatas = null;
        $pembatasId = null;

        foreach ($b['komponen'] as $k) {
            $kb = $g['bahan'][$k['id']] ?? null;

            if (!$kb) {
                continue;
            }

            $tersediaK = self::stokBahanTersedia($g, (int)$k['id']);

            $batchBisa = $k['jumlah'] > 0
                ? (int)floor(round($tersediaK / $k['jumlah'], 6))
                : null;

            $komponen[] = [
                'id' => (int)$k['id'],
                'nama' => $kb['nama_item'],
                'satuan' => $kb['satuan'],
                'butuh_per_batch' => (float)$k['jumlah'],
                'stok' => (float)$kb['stok'],
                'tersedia' => $tersediaK,
                'batch_bisa' => $batchBisa
            ];

            if ($batchBisa !== null && ($batchMin === null || $batchBisa < $batchMin)) {
                $batchMin = $batchBisa;
                $pembatas = $kb['nama_item'];
                $pembatasId = (int)$k['id'];
            }
        }

        $batchMin = max(0, (int)($batchMin ?? 0));
        $jumlahKapasitas = $hasil > 0 ? round($batchMin * $hasil, 2) : 0.0;

        return [
            'punya_resep' => !empty($b['komponen']),
            'satuan' => $b['satuan'],
            'hasil_per_produksi' => $hasil,
            'stok_siap' => $stokSiap,
            'batch_kapasitas' => $batchMin,
            'jumlah_kapasitas' => $jumlahKapasitas,
            'tersedia' => self::stokBahanTersedia($g, $bahanId),
            'pembatas' => $pembatas,
            'pembatas_id' => $pembatasId,
            'komponen' => $komponen
        ];
    }
}
