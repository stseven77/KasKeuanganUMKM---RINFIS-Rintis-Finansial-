<?php

namespace App\Services\Autentifikasi;

use PDO;
use Exception;
use App\Repositories\Autentifikasi\UserRepository;

/**
 * Aturan masuk (login) dan pendaftaran user. Sesi ditangani pemanggil (App\Http\Sesi).
 *
 * Semua metode melempar Exception berisi pesan yang siap ditampilkan bila gagal.
 */
class AuthService
{
    private UserRepository $user;

    public function __construct(PDO $pdo)
    {
        $this->user = new UserRepository($pdo);
    }

    /**
     * Periksa email dan kata sandi (akun nonaktif ditolak).
     *
     * @return array profil pengguna + kunci kata_sandi (hash), dari tabel pengguna
     * @throws Exception bila isian kosong atau email / kata sandi salah
     */
    public function masuk(string $identity, string $password): array
    {
        if (empty($identity) || empty($password)) {
            throw new Exception('Email dan Password wajib diisi!');
        }

        $user = $this->user->cariByEmail($identity);

        if (!$user || !password_verify($password, $user['kata_sandi'])) {
            throw new Exception('Email atau Password salah!');
        }

        // Akun nonaktif tidak boleh masuk.
        if (($user['status_akun'] ?? 'aktif') === 'nonaktif') {
            throw new Exception('Akun ini dinonaktifkan. Hubungi owner toko Anda.');
        }

        return $user;
    }

    /**
     * Daftarkan user baru (peran owner, paket free, belum punya toko).
     *
     * @return array{id: int, toko_id: null, role: string, nama: string, email: string}
     * @throws Exception bila isian wajib kosong atau email sudah terdaftar
     */
    public function daftar(string $nama, string $email, string $telepon, string $password): array
    {
        if (empty($nama) || empty($email) || empty($password)) {
            throw new Exception('Nama, Email, dan Password wajib diisi!');
        }

        if ($this->user->cariByEmail($email) !== null) {
            throw new Exception('Email sudah terdaftar, silakan gunakan email lain!');
        }

        $id = $this->user->tambahOwner($nama, $email, $telepon, password_hash($password, PASSWORD_DEFAULT));

        return [
            'id' => $id,
            'toko_id' => null,
            'role' => 'owner',
            'nama' => $nama,
            'email' => $email
        ];
    }
}
