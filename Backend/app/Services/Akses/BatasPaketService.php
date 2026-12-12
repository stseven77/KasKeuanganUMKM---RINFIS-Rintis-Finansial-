<?php

namespace App\Services\Akses;

use PDO;
use App\Repositories\Autentifikasi\UserRepository;

/**
 * Batas pemakaian yang mengikuti paket owner toko. Saat ini: jumlah transaksi kasir per hari
 * (paket Free 200 / hari). Batas jumlah toko ada di AksesService::alasanTambahTokoDitolak.
 */
class BatasPaketService
{
    private PDO $pdo;
    private UserRepository $user;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->user = new UserRepository($pdo);
    }

    /** Jumlah transaksi (pembayaran) toko ini hari ini, menurut tanggal server MySQL. */
    public function transaksiHariIni(int $tokoId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id WHERE p.toko_id = ? AND DATE(t.tanggal_transaksi) = CURDATE()'
        );
        $stmt->execute([$tokoId]);

        return (int)$stmt->fetchColumn();
    }

    /**
     * Gerbang membuat transaksi baru di toko $tokoId.
     *
     * @return string|null pesan penolakan bila toko terkunci karena turun paket atau batas harian paket sudah habis; null bila boleh lanjut
     */
    public function alasanTransaksiDitolak(int $tokoId): ?string
    {
        // Toko di luar batas toko paket (turun paket) hanya-baca: tidak ada transaksi baru (PenurunanPaketService).
        if ((new PenurunanPaketService($this->pdo))->tokoTerkunci($tokoId)) {
            return PenurunanPaketService::pesanTokoTerkunci();
        }

        $pemilik = $this->user->pemilikToko($tokoId);
        $paket = PaketService::normalisasi($pemilik['paket'] ?? null);
        $batas = PaketService::batasTransaksiHarian($paket);

        if ($batas === null) {
            return null;
        }

        if ($this->transaksiHariIni($tokoId) >= $batas) {
            return 'Batas ' . $batas . ' transaksi per hari untuk paket ' . PaketService::label($paket)
                . ' sudah tercapai. Upgrade paket untuk transaksi tanpa batas.';
        }

        return null;
    }
}
