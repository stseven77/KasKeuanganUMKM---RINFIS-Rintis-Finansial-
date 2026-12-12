<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Repositories\Pelaku;
use App\Repositories\ProdukInventaris\ResepRepository;

class StokService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function potongTeks(string $teks, int $maks = 255): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($teks, 0, $maks);
        }

        return substr($teks, 0, $maks);
    }

    public static function bulatAtas2(float $nilai): float
    {
        return ceil(round($nilai * 100, 6)) / 100;
    }

    /**
     * Catat satu pergerakan stok BAHAN BAKU di riwayat_stok (pelaku = pengguna yang sedang login). riwayat_stok tidak punya toko_id
     * (toko = toko bahannya) dan tidak lagi memuat baris PRODUK: stok produk catat-sendiri berubah tanpa riwayat
     * (riwayat produk lama diarsipkan ke riwayat_stok_produk_lama pada migrasi normalisasi 02-12-2026).
     */
    public function catatRiwayatBahan(
        int $bahanId,
        string $jenis,
        float $jumlah,
        float $sebelum,
        float $sesudah,
        string $keterangan
    ): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO riwayat_stok
                (bahan_baku_id, jenis_pergerakan, jumlah, stok_sebelum, stok_sesudah, keterangan, pengguna_id)
            VALUES
                (:bahan_id, :jenis, :jumlah, :sebelum, :sesudah, :ket, :pengguna_id)
        ");

        $stmt->execute([
            ':bahan_id' => $bahanId,
            ':jenis' => $jenis,
            ':jumlah' => round($jumlah, 2),
            ':sebelum' => round($sebelum, 2),
            ':sesudah' => round($sesudah, 2),
            ':ket' => self::potongTeks($keterangan),
            ':pengguna_id' => Pelaku::id()
        ]);
    }

    /**
     * Baris bahan (dikunci FOR UPDATE) beserta resepnya bila ada: resep_id, hasil_per_produksi,
     * jumlah_komponen (0 = bahan ini tidak punya resep, jadi tidak bisa diproduksi otomatis).
     */
    public function ambilBahanUntukStok(int $tokoId, int $bahanId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                bb.id,
                bb.nama_item,
                bb.stok,
                bb.satuan,
                bb.aktif,
                r.id AS resep_id,
                r.hasil_per_produksi,
                (SELECT COUNT(*) FROM item_resep ri WHERE ri.resep_id = r.id) AS jumlah_komponen
            FROM bahan_baku bb
            LEFT JOIN resep r
                ON r.bahan_baku_id = bb.id
            WHERE bb.id = :id
              AND bb.toko_id = :toko_id
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([':id' => $bahanId, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function kurangiStokBahan(
        int $tokoId,
        int $bahanId,
        float $jumlah,
        string $keterangan,
        int $kedalaman = 0
    ): void
    {
        if ($kedalaman > 8) {
            throw new Exception('Resep bahan baku terlalu bersarang atau melingkar.');
        }

        $jumlah = self::bulatAtas2($jumlah);

        if ($jumlah <= 0) {
            return;
        }

        $b = $this->ambilBahanUntukStok($tokoId, $bahanId);

        if (!$b) {
            throw new Exception('Bahan tidak ditemukan pada toko ini.');
        }

        if ((int)$b['aktif'] !== 1) {
            throw new Exception("Bahan {$b['nama_item']} tidak aktif.");
        }

        $stok = (float)$b['stok'];

        // Bahan yang punya resep (>= 1 komponen) membuat sendiri batch yang kurang. Bahan tanpa resep hanya
        // memakai stok tercatat, jadi kekurangannya langsung jatuh ke pesan "stok tidak cukup" di bawah.
        if (
            $stok + 0.00001 < $jumlah &&
            (float)($b['hasil_per_produksi'] ?? 0) > 0 &&
            (int)($b['jumlah_komponen'] ?? 0) > 0
        ) {
            $kurang = $jumlah - $stok;
            $batch = ceil(round($kurang / (float)$b['hasil_per_produksi'], 6));

            $this->jalankanProduksiResep(
                $tokoId,
                $b,
                (float)$batch,
                'otomatis untuk: ' . $keterangan,
                $kedalaman + 1
            );

            $b = $this->ambilBahanUntukStok($tokoId, $bahanId);
            $stok = (float)$b['stok'];
        }

        if ($stok + 0.00001 < $jumlah) {
            throw new Exception(sprintf(
                'Stok %s tidak cukup: butuh %s, tersedia %s %s.',
                $b['nama_item'],
                SatuanService::formatJumlah($jumlah),
                SatuanService::formatJumlah($stok),
                $b['satuan']
            ));
        }

        $sesudah = round($stok - $jumlah, 2);

        $stmt = $this->pdo->prepare("
            UPDATE bahan_baku
            SET stok = :stok
            WHERE id = :id AND toko_id = :toko_id
        ");

        $stmt->execute([
            ':stok' => $sesudah,
            ':id' => $bahanId,
            ':toko_id' => $tokoId
        ]);

        $this->catatRiwayatBahan($bahanId, 'keluar', $jumlah, $stok, $sesudah, $keterangan);
    }

    /** Satu produksi otomatis: komponen resep keluar, hasil bahan masuk, semuanya tercatat di riwayat. */
    public function jalankanProduksiResep(
        int $tokoId,
        array $bahan,
        float $batch,
        string $keterangan,
        int $kedalaman
    ): array
    {
        $stmt = $this->pdo->prepare("
            SELECT bahan_baku_id AS id, jumlah_pakai
            FROM item_resep
            WHERE resep_id = :resep_id
            ORDER BY id ASC
        ");

        $stmt->execute([':resep_id' => (int)$bahan['resep_id']]);
        $komponen = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$komponen) {
            throw new Exception('Resep ' . $bahan['nama_item'] . ' belum memiliki bahan.');
        }

        $suffix = $keterangan !== '' ? ' (' . $keterangan . ')' : '';

        foreach ($komponen as $k) {
            $this->kurangiStokBahan(
                $tokoId,
                (int)$k['id'],
                (float)$k['jumlah_pakai'] * $batch,
                'Dipakai produksi ' . $bahan['nama_item'] . $suffix,
                $kedalaman
            );
        }

        $hasil = round((float)$bahan['hasil_per_produksi'] * $batch, 2);

        $terkini = $this->ambilBahanUntukStok($tokoId, (int)$bahan['id']);
        $sebelum = (float)$terkini['stok'];
        $sesudah = round($sebelum + $hasil, 2);

        $stmt = $this->pdo->prepare("
            UPDATE bahan_baku
            SET stok = :stok
            WHERE id = :id AND toko_id = :toko_id
        ");

        $stmt->execute([
            ':stok' => $sesudah,
            ':id' => (int)$bahan['id'],
            ':toko_id' => $tokoId
        ]);

        $this->catatRiwayatBahan(
            (int)$bahan['id'],
            'masuk',
            $hasil,
            $sebelum,
            $sesudah,
            'Hasil produksi ' . SatuanService::formatJumlah($batch) . ' batch' . $suffix
        );

        return [
            'nama' => $bahan['nama_item'],
            'hasil' => $hasil,
            'satuan' => $bahan['satuan'],
            'stok_baru' => $sesudah
        ];
    }

    public function ambilProdukUntukStok(int $tokoId, int $produkId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_produk, stok, bahan_baku_id, mode_stok, aktif
            FROM produk
            WHERE id = :id AND toko_id = :toko_id
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([':id' => $produkId, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Komponen resep sebuah produk (bahan_baku_id, jumlah_pakai) per 1 porsi; kosong bila produk tidak punya resep. */
    public function ambilResepProdukRows(int $produkId): array
    {
        return (new ResepRepository($this->pdo))->itemProduk($produkId);
    }

    public function kurangiStokProdukSendiri(int $tokoId, array $p, int $jumlah, string $keterangan): void
    {
        $stok = (float)$p['stok'];

        if ($stok + 0.00001 < $jumlah) {
            throw new Exception(sprintf(
                'Stok produk %s tidak cukup: butuh %d, tersedia %s.',
                $p['nama_produk'],
                $jumlah,
                SatuanService::formatJumlah($stok)
            ));
        }

        $sesudah = (int)round($stok - $jumlah);

        $stmt = $this->pdo->prepare("
            UPDATE produk
            SET stok = :stok
            WHERE id = :id AND toko_id = :toko_id
        ");

        $stmt->execute([
            ':stok' => $sesudah,
            ':id' => (int)$p['id'],
            ':toko_id' => $tokoId
        ]);

    }

    /**
     * Kebalikan pengurangan stok untuk PRODUK LANGSUNG (produk jadi / kelontong): stok bahan yang sudah dipotong
     * saat pesanan kasir dibuat dikembalikan bila pesanan itu dibatalkan. Tercatat di riwayat stok sebagai 'masuk'.
     */
    public function kembalikanStokProdukLangsung(int $tokoId, int $produkId, int $jumlah, string $keterangan): void
    {
        if ($jumlah <= 0) {
            return;
        }

        $p = $this->ambilProdukUntukStok($tokoId, $produkId);

        if (!$p || empty($p['bahan_baku_id'])) {
            return;
        }

        $b = $this->ambilBahanUntukStok($tokoId, (int)$p['bahan_baku_id']);

        if (!$b) {
            return;
        }

        $sebelum = (float)$b['stok'];
        $sesudah = round($sebelum + $jumlah, 2);

        $stmt = $this->pdo->prepare('UPDATE bahan_baku SET stok = :stok WHERE id = :id');
        $stmt->execute([':stok' => $sesudah, ':id' => (int)$b['id']]);

        $this->catatRiwayatBahan(
            (int)$b['id'],
            'masuk',
            (float)$jumlah,
            $sebelum,
            $sesudah,
            $keterangan . ' - ' . $p['nama_produk'] . ' x' . $jumlah . ' (dikembalikan)'
        );
    }

    public function kurangiStokProduk(int $tokoId, int $produkId, int $jumlah, string $keterangan): void
    {
        if ($jumlah <= 0) {
            return;
        }

        $p = $this->ambilProdukUntukStok($tokoId, $produkId);

        if (!$p) {
            throw new Exception('Produk #' . $produkId . ' tidak ditemukan.');
        }

        $label = $keterangan . ' - ' . $p['nama_produk'] . ' x' . $jumlah;

        if (($p['mode_stok'] ?? 'otomatis') === 'catat_sendiri') {
            $this->kurangiStokProdukSendiri($tokoId, $p, $jumlah, $label);
            return;
        }

        $resep = $this->ambilResepProdukRows($produkId);

        if ($resep) {
            foreach ($resep as $r) {
                $this->kurangiStokBahan(
                    $tokoId,
                    (int)$r['bahan_baku_id'],
                    (float)$r['jumlah_pakai'] * $jumlah,
                    $label
                );
            }

            return;
        }

        if (!empty($p['bahan_baku_id'])) {
            $this->kurangiStokBahan($tokoId, (int)$p['bahan_baku_id'], (float)$jumlah, $label);
            return;
        }

        $this->kurangiStokProdukSendiri($tokoId, $p, $jumlah, $label);
    }

    public function catatStokProdukManual(
        int $tokoId,
        int $produkId,
        string $jenis,
        float $jumlah,
        string $keterangan = ''
    ): array {
        if (!in_array($jenis, ['masuk', 'keluar', 'atur'], true)) {
            throw new Exception('Jenis pencatatan tidak valid.');
        }

        $transaksiSendiri = !$this->pdo->inTransaction();

        if ($transaksiSendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $p = $this->ambilProdukUntukStok($tokoId, $produkId);

            if (!$p) {
                throw new Exception('Produk tidak ditemukan pada toko ini.');
            }

            if (($p['mode_stok'] ?? 'otomatis') !== 'catat_sendiri') {
                throw new Exception(
                    'Produk ini memakai stok otomatis. Ubah ke "Catat Manual" di Edit Produk untuk mencatat stok sendiri.'
                );
            }

            $jumlah = (int)round($jumlah);
            $lama = (int)$p['stok'];

            if ($jenis === 'atur') {
                if ($jumlah < 0) {
                    throw new Exception('Jumlah stok tidak boleh negatif.');
                }

                $baru = $jumlah;
            } else {
                if ($jumlah <= 0) {
                    throw new Exception('Jumlah harus lebih dari 0.');
                }

                $baru = $jenis === 'masuk' ? $lama + $jumlah : $lama - $jumlah;

                if ($baru < 0) {
                    throw new Exception(sprintf(
                        'Stok %s tidak cukup untuk dikurangi %d (tersedia %d).',
                        $p['nama_produk'],
                        $jumlah,
                        $lama
                    ));
                }
            }

            if ($baru !== $lama) {
                $stmt = $this->pdo->prepare("
                    UPDATE produk
                    SET stok = :stok
                    WHERE id = :id AND toko_id = :toko_id
                ");

                $stmt->execute([
                    ':stok' => $baru,
                    ':id' => $produkId,
                    ':toko_id' => $tokoId
                ]);
            }

            if ($transaksiSendiri) {
                $this->pdo->commit();
            }

            return [
                'nama' => $p['nama_produk'],
                'jenis' => $jenis,
                'stok_lama' => $lama,
                'stok_baru' => $baru
            ];
        } catch (Throwable $e) {
            if ($transaksiSendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
