<?php

namespace App\Repositories\Autentifikasi;

use PDO;

/**
 * Akses tabel kode_otp (dulu otp_tokens; kode lupa sandi). Waktu kedaluwarsa dan jeda kirim memakai NOW() MySQL,
 * bukan jam server PHP, supaya keduanya selalu sama dengan jam di database.
 */
class OtpRepository
{
    /** Masa berlaku kode, dalam menit. */
    public const MASA_BERLAKU_MENIT = 5;

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Kode aktif terbaru yang belum kedaluwarsa, atau null. */
    public function aktifTerbaru(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM kode_otp
             WHERE pengguna_id = ? AND status = 'aktif' AND kedaluwarsa_pada > NOW()
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Detik sejak kode terakhir dibuat untuk user ini, atau null bila belum pernah. */
    public function detikSejakTerakhir(int $userId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, dibuat_pada, NOW()) FROM kode_otp
             WHERE pengguna_id = ? ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$userId]);
        $nilai = $stmt->fetchColumn();

        return ($nilai === false || $nilai === null) ? null : (int)$nilai;
    }

    /** Kode aktif milik user dinonaktifkan (dipanggil sebelum kode baru disimpan). */
    public function nonaktifkanAktif(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE kode_otp SET status = 'kadaluarsa' WHERE pengguna_id = ? AND status = 'aktif'"
        );
        $stmt->execute([$userId]);
    }

    /** Simpan hash kode baru (status aktif, berlaku MASA_BERLAKU_MENIT menit). */
    public function simpan(int $userId, string $hash): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO kode_otp (pengguna_id, kode, status, kedaluwarsa_pada)
             VALUES (?, ?, 'aktif', DATE_ADD(NOW(), INTERVAL " . self::MASA_BERLAKU_MENIT . " MINUTE))"
        );
        $stmt->execute([$userId, $hash]);
    }

    /** Tambah hitungan salah; mengembalikan jumlah salah yang baru. */
    public function catatSalah(int $id): int
    {
        $this->pdo->prepare('UPDATE kode_otp SET percobaan = percobaan + 1 WHERE id = ?')
            ->execute([$id]);

        $stmt = $this->pdo->prepare('SELECT percobaan FROM kode_otp WHERE id = ?');
        $stmt->execute([$id]);

        return (int)$stmt->fetchColumn();
    }

    /**
     * Ubah status kode yang masih aktif. Mengembalikan false bila sudah diubah permintaan lain
     * (dua tab mengirim kode benar bersamaan hanya boleh lolos satu kali).
     */
    public function tandai(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE kode_otp SET status = ? WHERE id = ? AND status = 'aktif'");
        $stmt->execute([$status, $id]);

        return $stmt->rowCount() === 1;
    }
}
