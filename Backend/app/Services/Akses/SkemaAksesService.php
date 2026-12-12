<?php

namespace App\Services\Akses;

use PDO;
use Throwable;

/**
 * Memeriksa apakah migrasi normalisasi 02-12-2026 (database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql) dan
 * migrasi lanjutan 03-12-2026 sudah dijalankan: tabel pengguna, fitur, pengguna_fitur, perusahaan, meja, dan kolom-kolom barunya
 * (perusahaan.paket / periode_paket / batas_toko, pengguna.peran / perusahaan_id / status_akun / peran_asli). Dipakai halaman yang
 * BENAR-BENAR butuh skema itu (Admin, Staf, Multi Cabang, header) untuk menampilkan peringatan merah, bukan galat SQL.
 */
class SkemaAksesService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Kolom wajib per tabel pada skema baru. */
    private const WAJIB = [
        'pengguna' => ['kata_sandi', 'peran', 'perusahaan_id', 'toko_id', 'status_akun', 'peran_asli', 'id_google', 'dibuat_pada'],
        'perusahaan' => ['paket', 'periode_paket', 'batas_toko'],
        'fitur' => ['nama_fitur', 'path_berkas', 'kategori'],
        'pengguna_fitur' => ['pengguna_id', 'fitur_id'],
        'meja' => ['toko_id', 'nama_meja'],
    ];

    /**
     * @return string[] daftar hal yang belum ada (kosong = siap). Bila information_schema tidak
     *                  bisa dibaca, dianggap siap (jangan memblokir halaman karena pemeriksaan itu sendiri).
     */
    public function yangKurang(): array
    {
        try {
            $kurang = [];

            $baris = $this->pdo->query(
                "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('pengguna', 'perusahaan', 'fitur', 'pengguna_fitur', 'meja')"
            )->fetchAll(PDO::FETCH_ASSOC);

            $ada = [];

            foreach ($baris as $b) {
                $ada[$b['TABLE_NAME']][$b['COLUMN_NAME']] = (string)$b['COLUMN_TYPE'];
            }

            foreach (self::WAJIB as $tabel => $kolom) {
                if (!isset($ada[$tabel])) {
                    $kurang[] = 'tabel ' . $tabel;

                    continue;
                }

                foreach ($kolom as $nama) {
                    if (!isset($ada[$tabel][$nama])) {
                        $kurang[] = 'kolom ' . $tabel . '.' . $nama;
                    }
                }
            }

            if (isset($ada['perusahaan']['paket']) && stripos($ada['perusahaan']['paket'], "'custom'") === false) {
                $kurang[] = "nilai 'custom' pada perusahaan.paket";
            }

            if (isset($ada['pengguna']['peran']) && stripos($ada['pengguna']['peran'], "'penjaga_pusat'") === false) {
                $kurang[] = "nilai 'penjaga_pusat' pada pengguna.peran";
            }

            return $kurang;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** Pesan siap tampil bila ada yang kurang; null bila siap. */
    public function pesanKurang(): ?string
    {
        $kurang = $this->yangKurang();

        if (!$kurang) {
            return null;
        }

        return 'Migrasi database belum dijalankan. Belum ada: ' . implode('; ', $kurang)
            . '. Jalankan database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql lalu '
            . 'database/migrations/normalisasi/migrasi_lanjutan_03-12-2026.sql di phpMyAdmin.';
    }
}
