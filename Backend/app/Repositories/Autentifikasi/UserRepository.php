<?php

namespace App\Repositories\Autentifikasi;

use PDO;
use App\Repositories\Perusahaan\PerusahaanRepository;

/**
 * Akses data tabel pengguna (dulu users; normalisasi 02-12-2026).
 *
 * Paket langganan (paket, periode_paket, batas_toko) kini milik PERUSAHAAN, bukan pengguna. Semua pembacaan profil di sini
 * menggabungkan perusahaan (JOIN perusahaan pr) lalu menyajikan paket perusahaan itu pada kunci 'paket' / 'batas_toko' / 'periode_paket'
 * di profil. Kunci profil (role, role_asli, paket, ...) sengaja tetap bahasa lama: itu bentuk objek domain yang dipakai
 * ratusan pemanggil dan juga disimpan di sesi; hanya kolom database yang berganti nama (peran, peran_asli, kata_sandi, ...).
 */
class UserRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Dasar SELECT profil: pengguna + paket perusahaannya. */
    private const SELECT_PROFIL = 'SELECT u.*, pr.paket, pr.periode_paket, pr.batas_toko
             FROM pengguna u
             JOIN perusahaan pr ON pr.id = u.perusahaan_id';

    /**
     * Pengguna berdasarkan email, LENGKAP dengan hash kata sandi (kunci 'kata_sandi') untuk pemeriksaan login.
     * Bentuk lainnya sama dengan profilAkses().
     */
    public function cariByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_PROFIL . ' WHERE u.email = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->bentukProfil($row) + ['kata_sandi' => (string)$row['kata_sandi']] : null;
    }

    /**
     * Tambah pengguna baru berperan owner. Setiap owner baru langsung mendapat SATU baris perusahaan (semua isian '-', paket 'free',
     * diisi kemudian oleh owner paket Enterprise / Custom), dibuat dalam satu transaksi dengan pengguna-nya. toko_id diisi nanti saat setup toko.
     */
    public function tambahOwner(string $nama, string $email, string $telepon, string $passwordHash): int
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $perusahaanId = (new PerusahaanRepository($this->pdo))->buatKosong();

            $stmt = $this->pdo->prepare(
                "INSERT INTO pengguna (nama, email, no_telepon, kata_sandi, peran, perusahaan_id) VALUES (?, ?, ?, ?, 'owner', ?)"
            );
            $stmt->execute([$nama, $email, $telepon, $passwordHash, $perusahaanId]);
            $id = (int)$this->pdo->lastInsertId();

            if ($sendiri) {
                $this->pdo->commit();
            }

            return $id;
        } catch (\Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /** Tautkan pengguna ke sebuah perusahaan. */
    public function setPerusahaan(int $userId, int $perusahaanId): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET perusahaan_id = ? WHERE id = ?');
        $stmt->execute([$perusahaanId, $userId]);
    }

    public function setToko(int $userId, int $tokoId): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET toko_id = ? WHERE id = ?');
        $stmt->execute([$tokoId, $userId]);
    }

    /**
     * Data pengguna yang dibutuhkan untuk hak akses (header, login, gerbang): TANPA hash kata sandi / PIN.
     *
     * @return array|null id, nama, email, no_telepon, role (huruf kecil; kosong -> karyawan), paket (paket PERUSAHAANNYA),
     *                    toko_id, perusahaan_id, status_akun, role_asli, batas_toko, periode_paket, punya_pin
     */
    public function profilAkses(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_PROFIL . ' WHERE u.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->bentukProfil($row) : null;
    }

    /**
     * Pemilik (owner utama) dari sebuah toko, atau null. Bentuk sama dengan profilAkses(). Pemilik dicari lewat
     * PERUSAHAAN toko itu (toko.perusahaan_id).
     */
    public function pemilikToko(int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.*, pr.paket, pr.periode_paket, pr.batas_toko
             FROM toko t
             JOIN perusahaan pr ON pr.id = t.perusahaan_id
             JOIN pengguna u ON u.perusahaan_id = t.perusahaan_id AND u.peran IN ('owner', 'super_admin')
             WHERE t.id = ?
             ORDER BY (u.peran = 'owner') DESC, u.id ASC
             LIMIT 1"
        );
        $stmt->execute([$tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->bentukProfil($row) : null;
    }

    /** Pemilik (owner utama) sebuah perusahaan, atau null. Dipakai penjaga pusat, yang tidak ditugaskan di satu toko. */
    public function pemilikPerusahaan(int $perusahaanId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.*, pr.paket, pr.periode_paket, pr.batas_toko
             FROM pengguna u
             JOIN perusahaan pr ON pr.id = u.perusahaan_id
             WHERE u.perusahaan_id = ? AND u.peran IN ('owner', 'super_admin')
             ORDER BY (u.peran = 'owner') DESC, u.id ASC
             LIMIT 1"
        );
        $stmt->execute([$perusahaanId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->bentukProfil($row) : null;
    }

    private function bentukProfil(array $row): array
    {
        $role = strtolower(trim((string)($row['peran'] ?? '')));

        return [
            'id' => (int)$row['id'],
            'nama' => (string)$row['nama'],
            'email' => (string)$row['email'],
            'no_telepon' => $row['no_telepon'] ?? null,
            'role' => $role === '' ? 'karyawan' : $role,
            'paket' => $row['paket'] ?? null,
            'periode_paket' => $row['periode_paket'] ?? 'bulanan',
            'toko_id' => !empty($row['toko_id']) ? (int)$row['toko_id'] : null,
            'perusahaan_id' => !empty($row['perusahaan_id']) ? (int)$row['perusahaan_id'] : null,
            'status_akun' => $row['status_akun'] ?? 'aktif',
            'role_asli' => $row['peran_asli'] ?? null,
            'batas_toko' => isset($row['batas_toko']) ? (int)$row['batas_toko'] : null,
            'punya_pin' => !empty($row['pin_transaksi'])
        ];
    }

    /** Hash kata sandi pengguna, atau null bila akun tidak ada. */
    public function hashPassword(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT kata_sandi FROM pengguna WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $hash = $stmt->fetchColumn();

        return ($hash === false || $hash === null || $hash === '') ? null : (string)$hash;
    }

    /** Simpan hash kata sandi baru. */
    public function ubahPassword(int $id, string $hash): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET kata_sandi = ? WHERE id = ?');
        $stmt->execute([$hash, $id]);
    }

    /** Data untuk halaman Profil (tanpa hash): id, nama, email, no_telepon, dibuat_pada; null bila tidak ada. */
    public function profilLengkap(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama, email, no_telepon, dibuat_pada FROM pengguna WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Ubah nama dan nomor telepon (email sengaja tidak bisa diubah dari profil). */
    public function ubahProfil(int $id, string $nama, string $telepon): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET nama = ?, no_telepon = ? WHERE id = ?');
        $stmt->execute([$nama, $telepon, $id]);
    }

    /** Hash PIN pengguna, atau null bila belum diatur. */
    public function hashPin(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT pin_transaksi FROM pengguna WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $hash = $stmt->fetchColumn();

        return ($hash === false || $hash === null || $hash === '') ? null : (string)$hash;
    }

    /** Simpan hash PIN. */
    public function simpanPin(int $id, string $hash): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET pin_transaksi = ? WHERE id = ?');
        $stmt->execute([$hash, $id]);
    }

    /**
     * Ganti peran + paket + penanda peran asli sekaligus (dipakai tombol uji admin).
     * $roleAsli 'super_admin' = sedang menguji sebagai owner; null = akun normal.
     *
     * Paket kini milik perusahaan: nilainya ditulis ke perusahaan pengguna ini. Bagi super admin itu perusahaan INTERNAL
     * (bukan milik pelanggan mana pun). $paket null = paket perusahaan tidak diubah.
     */
    public function setPeran(int $id, string $role, ?string $paket, ?string $roleAsli): void
    {
        $stmt = $this->pdo->prepare('UPDATE pengguna SET peran = ?, peran_asli = ? WHERE id = ?');
        $stmt->execute([$role, $roleAsli, $id]);

        if ($paket !== null) {
            $stmt = $this->pdo->prepare('UPDATE perusahaan SET paket = ? WHERE id = (SELECT perusahaan_id FROM pengguna WHERE id = ?)');
            $stmt->execute([$paket, $id]);
        }
    }
}
