<?php

namespace App\Repositories\Keuangan;

use PDO;
use App\Repositories\Pelaku;

/**
 * Penulisan mutasi_kas KELUAR dari pembelian bahan baku (transaksi_bahan_baku_id terisi, 10-12-2026). Hanya SQL; aturan dan
 * penggeseran saldo ada di Services/Keuangan/MutasiKasService::catatKeluarPembelian().
 *
 * Sengaja dipisah dari MutasiKasRepository agar jalur mutasi manual (catat / ubah) tidak ikut berubah.
 */
class MutasiKasPembelianRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Tambah satu mutasi keluar untuk satu nota pembelian. $keluar berupa teks desimal ("45000.00").
     * Saldo akun TIDAK digeser di sini (dilakukan MutasiKasService). pengguna_id diambil dari sesi (Pelaku::id()).
     */
    public function tambah(int $akunId, int $transaksiBahanBakuId, string $keluar, string $keterangan): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mutasi_kas (transaksi_id, pelunasan_id, transaksi_bahan_baku_id, akun_pembayaran_id, nominal_masuk, nominal_keluar, keterangan, pengguna_id)
             VALUES (NULL, NULL, :transaksi_bb_id, :akun_id, 0, :keluar, :keterangan, :pengguna_id)'
        );
        $stmt->execute([
            ':transaksi_bb_id' => $transaksiBahanBakuId,
            ':akun_id' => $akunId,
            ':keluar' => $keluar,
            ':keterangan' => $keterangan,
            ':pengguna_id' => Pelaku::id()
        ]);

        return (int)$this->pdo->lastInsertId();
    }
}
