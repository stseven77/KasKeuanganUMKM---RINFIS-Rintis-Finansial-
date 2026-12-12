<?php

namespace App\Services\Admin;

use PDO;
use Throwable;

/**
 * Memeriksa apakah migrasi normalisasi 02-12-2026 sudah dijalankan untuk keuangan admin: tabel pelunasan_tagihan, kolom
 * tagihan.perusahaan_id / sumber / paket, dan mutasi_kas.pelunasan_id (tagihan_admin dan mutasi_kas_admin sudah digabung ke
 * tagihan dan mutasi_kas; keduanya tidak ada lagi).
 *
 * Dipakai halaman Tagihan Admin, Mutasi Kas Admin, dan kartu dashboard admin untuk menampilkan peringatan kuning
 * (bukan galat SQL).
 */
class SkemaKeuanganAdminService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return string[] daftar hal yang belum ada (kosong = siap). Bila information_schema tidak bisa dibaca,
     *                  dianggap siap (jangan memblokir halaman karena pemeriksaan itu sendiri).
     */
    public function yangKurang(): array
    {
        try {
            $kurang = [];

            $tabel = $this->pdo->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan'"
            )->fetchAll(PDO::FETCH_COLUMN);

            if (!$tabel) {
                $kurang[] = 'tabel pelunasan_tagihan';
            }

            $wajib = ['tagihan' => ['perusahaan_id', 'sumber', 'paket', 'periode_mulai', 'periode_akhir'], 'mutasi_kas' => ['pelunasan_id']];
            $baris = $this->pdo->query(
                "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('tagihan', 'mutasi_kas')"
            )->fetchAll(PDO::FETCH_ASSOC);
            $ada = [];

            foreach ($baris as $b) {
                $ada[$b['TABLE_NAME'] . '.' . $b['COLUMN_NAME']] = true;
            }

            foreach ($wajib as $nama => $kolom) {
                foreach ($kolom as $k) {
                    if (!isset($ada[$nama . '.' . $k])) {
                        $kurang[] = 'kolom ' . $nama . '.' . $k;
                    }
                }
            }

            return $kurang;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function siap(): bool
    {
        return !$this->yangKurang();
    }

    /** Pesan siap tampil bila ada yang kurang; null bila siap. */
    public function pesanKurang(): ?string
    {
        $kurang = $this->yangKurang();

        if (!$kurang) {
            return null;
        }

        return 'Migrasi database belum dijalankan. Belum ada: ' . implode('; ', $kurang)
            . '. Jalankan database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql di phpMyAdmin, lalu muat ulang halaman ini.';
    }
}
