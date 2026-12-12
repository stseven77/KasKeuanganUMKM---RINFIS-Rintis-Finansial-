<?php

namespace App\Services\Toko;

use PDO;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\PaketService;
use App\Services\Perusahaan\PerusahaanService;

/**
 * Hak akses toko: menentukan toko mana yang boleh diakses seorang user dan siapa yang boleh
 * menambah toko (aturan sama dengan header halaman owner). Dipakai gerbang setiap endpoint
 * (Controller) sebelum aksi dijalankan.
 */
class AksesService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Gerbang akses sebuah permintaan: harus login, dan toko yang dikirim harus boleh diakses.
     *
     * @return string|null pesan penolakan; null bila boleh lanjut
     */
    public function alasanDitolak(int $userId, int $tokoId): ?string
    {
        if ($userId <= 0) {
            return 'Sesi berakhir. Silakan login ulang.';
        }

        if ($tokoId <= 0 || !$this->tokoBolehDiakses($userId, $tokoId)) {
            return 'Toko tidak valid.';
        }

        return null;
    }

    /**
     * Gerbang menambah toko / cabang baru: harus login, berperan owner utama, paketnya mengizinkan
     * lebih dari satu toko (bisnis 5, enterprise 10, custom sesuai users.batas_toko), dan jumlah
     * toko yang sudah dimiliki belum mencapai batas. Aturan SAMA dengan yang dipakai header untuk
     * menyembunyikan tombolnya; di sini ditegakkan di sisi server.
     *
     * @return string|null pesan penolakan; null bila boleh lanjut
     */
    public function alasanTambahTokoDitolak(int $userId): ?string
    {
        $profil = $userId > 0 ? (new UserRepository($this->pdo))->profilAkses($userId) : null;

        if (!$profil) {
            return 'Sesi berakhir. Silakan login ulang.';
        }

        if ($profil['role'] !== 'owner') {
            return 'Hanya owner utama yang dapat menambah toko.';
        }

        $paket = PaketService::normalisasi($profil['paket']);
        $maks = PaketService::maksToko($paket, $profil['batas_toko']);

        if ($maks <= 1) {
            return 'Fitur tambah cabang hanya tersedia untuk paket Bisnis, Enterprise, atau Custom!';
        }

        // Jumlah toko dihitung per PERUSAHAAN (23-11-2026), bukan per pengguna.
        $perusahaanId = (new PerusahaanService($this->pdo))->pastikanUntuk($profil);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM toko WHERE perusahaan_id = :p');
        $stmt->execute([':p' => (int)$perusahaanId]);

        if ((int)$stmt->fetchColumn() >= $maks) {
            return 'Batas toko paket ' . PaketService::label($paket) . ' (' . $maks . ' toko) sudah tercapai.';
        }

        return null;
    }

    /**
     * Gerbang mengubah data keuangan toko (tambah / ubah / hapus akun pembayaran, ganti foto QRIS):
     * hanya pemilik (owner, owner_cabang) dan penjaga pusat (23-11-2026: "edit semua"). Karyawan boleh melihat, tidak
     * boleh mengubah, karena rekening dan QRIS menentukan ke mana uang pelanggan masuk. Aturan peran sama dengan
     * $role_pemilik di header halaman owner. Juga dipakai Mutasi Kas (catat / ubah mutasi manual),
     * yang menggeser saldo akun; $kegiatan hanya mengganti kata di pesan penolakan.
     *
     * @param string $kegiatan frasa untuk pesan: "Hanya owner yang dapat <kegiatan>."
     * @return string|null pesan penolakan; null bila boleh lanjut
     */
    public function alasanKelolaKeuanganDitolak(int $userId, string $kegiatan = 'mengelola akun pembayaran'): ?string
    {
        $stmt = $this->pdo->prepare('SELECT peran AS role FROM pengguna WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $role = $userId > 0 ? $stmt->fetchColumn() : false;

        if ($role === false) {
            return 'Sesi berakhir. Silakan login ulang.';
        }

        if (!in_array(strtolower(trim((string)$role)), ['owner', 'owner_cabang', 'penjaga_pusat'], true)) {
            return 'Hanya owner yang dapat ' . $kegiatan . '.';
        }

        return null;
    }

    /**
     * Gerbang mengubah data toko (nama, alamat, jam, status operasional): owner, owner cabang, dan penjaga pusat.
     * Karyawan (kasir) tidak boleh (dirombak 11-11-2026).
     *
     * @return string|null pesan penolakan; null bila boleh lanjut
     */
    public function alasanUbahTokoDitolak(int $userId): ?string
    {
        return $this->alasanKelolaKeuanganDitolak($userId, 'mengubah data toko');
    }

    /**
     * Pastikan toko boleh diakses user login (perombakan peran 11-11-2026).
     * Aturan SAMA dengan daftar toko di include/halaman-owner/header.php:
     *   - owner / penjaga_pusat  : semua toko PERUSAHAANnya (toko.perusahaan_id = users.perusahaan_id; 23-11-2026,
     *                              sebelumnya toko.pengguna_id)
     *   - owner_cabang / karyawan: hanya toko pada users.toko_id
     *   - super_admin            : TIDAK punya toko; admin menguji lewat tombol "Uji sebagai Owner"
     *                              di header admin (yang mengubah perannya menjadi owner)
     */
    private function tokoBolehDiakses(int $userId, int $tokoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT peran AS role, toko_id, perusahaan_id FROM pengguna WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return false;
        }

        $role = strtolower(trim($user['role'] ?? 'karyawan'));

        if ($role === 'super_admin') {
            return false;
        }

        if ($role === 'karyawan' || $role === 'owner_cabang') {
            if (empty($user['toko_id']) || (int)$user['toko_id'] !== $tokoId) {
                return false;
            }

            $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE id = :t LIMIT 1');
            $stmt->execute([':t' => $tokoId]);

            return (bool)$stmt->fetchColumn();
        }

        // owner / penjaga_pusat: toko harus milik perusahaan user (perusahaan_id kosong = tidak punya toko sama sekali).
        if (empty($user['perusahaan_id'])) {
            return false;
        }

        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE id = :t AND perusahaan_id = :p LIMIT 1');
        $stmt->execute([':t' => $tokoId, ':p' => (int)$user['perusahaan_id']]);

        return (bool)$stmt->fetchColumn();
    }
}