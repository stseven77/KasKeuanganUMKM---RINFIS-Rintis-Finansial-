<?php

namespace App\Repositories\Perusahaan;

use PDO;

/**
 * Akses data tabel perusahaan (dibuat migrasi 23-11-2026): entitas bisnis yang menaungi satu owner, satu atau banyak toko,
 * dan semua stafnya (pengguna.perusahaan_id, toko.perusahaan_id). Hanya SQL; aturan ada di Services/Perusahaan.
 *
 * Isian yang belum diisi bernilai '-' (bukan NULL / kosong): lihat PerusahaanService::TANDA_KOSONG.
 */
class PerusahaanRepository
{
    public const TANDA_KOSONG = '-';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Tambah perusahaan baru dengan semua isian '-' (paket 'free', periode bulanan) dan kembalikan id-nya. */
    public function buatKosong(): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO perusahaan (nama_perusahaan, logo, alamat_pusat, telepon, email_bisnis, paket, periode_paket)
             VALUES (?, NULL, ?, ?, ?, 'free', 'bulanan')"
        );
        $stmt->execute([self::TANDA_KOSONG, self::TANDA_KOSONG, self::TANDA_KOSONG, self::TANDA_KOSONG]);

        return (int)$this->pdo->lastInsertId();
    }

    public function cari(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_perusahaan, logo, alamat_pusat, telepon, email_bisnis, paket, periode_paket, batas_toko, dibuat_pada FROM perusahaan WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Ubah detail perusahaan. Isian kosong sudah dijadikan '-' oleh pemanggil. */
    public function perbarui(int $id, string $nama, string $alamat, string $telepon, string $email): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE perusahaan SET nama_perusahaan = :nama, alamat_pusat = :alamat, telepon = :telepon, email_bisnis = :email WHERE id = :id'
        );
        $stmt->execute([':nama' => $nama, ':alamat' => $alamat, ':telepon' => $telepon, ':email' => $email, ':id' => $id]);
    }

    /** Simpan nama berkas logo ($nama null = hapus logo). Berkasnya diurus FotoLogoService. */
    public function setLogo(int $id, ?string $nama): void
    {
        $stmt = $this->pdo->prepare('UPDATE perusahaan SET logo = :logo WHERE id = :id');
        $stmt->execute([':logo' => $nama, ':id' => $id]);
    }

    /** Nama berkas logo perusahaan $id, atau null. */
    public function logoDari(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT logo FROM perusahaan WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $logo = $stmt->fetchColumn();

        return ($logo !== false && $logo !== null && $logo !== '') ? (string)$logo : null;
    }

    /** Id semua toko milik perusahaan, toko utama lebih dulu. @return int[] */
    public function tokoIds(int $perusahaanId): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE perusahaan_id = ? ORDER BY tipe ASC, id ASC');
        $stmt->execute([$perusahaanId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
