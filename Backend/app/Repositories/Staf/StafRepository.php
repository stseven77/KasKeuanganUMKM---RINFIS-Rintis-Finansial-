<?php

namespace App\Repositories\Staf;

use PDO;

/**
 * Akses data staf (pengguna berperan penjaga_pusat / owner_cabang / karyawan). Staf "milik" sebuah PERUSAHAAN
 * (pengguna.perusahaan_id), bukan lagi owner lewat toko.pengguna_id. Penjaga pusat tidak ditugaskan di satu toko (toko_id NULL),
 * karena itu daftar memakai LEFT JOIN ke toko.
 */
class StafRepository
{
    public const PERAN_STAF = ['penjaga_pusat', 'owner_cabang', 'karyawan'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Staf perusahaan $perusahaanId yang berperan salah satu dari $peran, tanpa hash password.
     *
     * @param string[] $peran peran yang boleh dikelola pemanggil (subset PERAN_STAF; kosong = tidak ada hasil)
     * @param int|null $tokoId null = staf SEMUA toko (halaman Multi Cabang; termasuk penjaga pusat); angka = hanya staf yang
     *                         ditugaskan (pengguna.toko_id) di toko itu (halaman Staf di dalam dashboard toko)
     */
    public function daftarUntukPerusahaan(int $perusahaanId, array $peran, ?int $tokoId = null): array
    {
        $peran = array_values(array_intersect($peran, self::PERAN_STAF));

        if (!$peran) {
            return [];
        }

        $param = [':p' => $perusahaanId];
        $in = [];

        foreach ($peran as $i => $r) {
            $in[] = ':r' . $i;
            $param[':r' . $i] = $r;
        }

        $filterToko = '';

        if ($tokoId !== null) {
            $filterToko = ' AND u.toko_id = :toko';
            $param[':toko'] = $tokoId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.nama, u.email, u.no_telepon, u.peran AS role, u.toko_id, u.status_akun, u.dibuat_pada, t.nama_toko
             FROM pengguna u
             LEFT JOIN toko t ON t.id = u.toko_id
             WHERE u.perusahaan_id = :p AND u.peran IN (" . implode(',', $in) . ")" . $filterToko . "
             ORDER BY FIELD(u.peran, 'penjaga_pusat', 'owner_cabang', 'karyawan'), u.nama ASC"
        );
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Satu staf dalam perusahaan $perusahaanId (null bila bukan stafnya / bukan peran staf). */
    public function cariDalamPerusahaan(int $id, int $perusahaanId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.nama, u.email, u.peran AS role, u.toko_id, u.status_akun
             FROM pengguna u
             WHERE u.id = :id AND u.perusahaan_id = :p AND u.peran IN ('penjaga_pusat', 'owner_cabang', 'karyawan')
             LIMIT 1"
        );
        $stmt->execute([':id' => $id, ':p' => $perusahaanId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Apakah toko $tokoId milik perusahaan $perusahaanId. */
    public function tokoDalamPerusahaan(int $tokoId, int $perusahaanId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE id = :t AND perusahaan_id = :p LIMIT 1');
        $stmt->execute([':t' => $tokoId, ':p' => $perusahaanId]);

        return (bool)$stmt->fetchColumn();
    }

    /** Apakah email sudah dipakai user lain ($kecualiId = abaikan baris ini saat mengubah). */
    public function emailDipakai(string $email, int $kecualiId = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM pengguna WHERE email = :e AND id <> :id LIMIT 1');
        $stmt->execute([':e' => $email, ':id' => $kecualiId]);

        return (bool)$stmt->fetchColumn();
    }

    /** @param int|null $tokoId null untuk penjaga pusat (tidak ditugaskan di satu toko) */
    public function tambah(string $nama, string $email, string $telepon, string $passwordHash, string $role, ?int $tokoId, int $perusahaanId): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pengguna (nama, email, no_telepon, kata_sandi, peran, toko_id, perusahaan_id, status_akun)
             VALUES (:nama, :email, :telepon, :kata_sandi, :peran, :toko, :perusahaan, 'aktif')"
        );
        $stmt->execute([
            ':nama' => $nama,
            ':email' => $email,
            ':telepon' => $telepon === '' ? null : $telepon,
            ':kata_sandi' => $passwordHash,
            ':peran' => $role,
            ':toko' => $tokoId,
            ':perusahaan' => $perusahaanId
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Ubah data staf; $passwordHash null = kata sandi tidak diganti; $tokoId null untuk penjaga pusat. */
    public function perbarui(int $id, string $nama, string $telepon, string $role, ?int $tokoId, string $status, ?string $passwordHash): void
    {
        $sql = 'UPDATE pengguna SET nama = :nama, no_telepon = :telepon, peran = :peran, toko_id = :toko, status_akun = :status';
        $param = [
            ':nama' => $nama,
            ':telepon' => $telepon === '' ? null : $telepon,
            ':peran' => $role,
            ':toko' => $tokoId,
            ':status' => $status,
            ':id' => $id
        ];

        if ($passwordHash !== null) {
            $sql .= ', kata_sandi = :kata_sandi';
            $param[':kata_sandi'] = $passwordHash;
        }

        $stmt = $this->pdo->prepare($sql . ' WHERE id = :id');
        $stmt->execute($param);
    }
}
