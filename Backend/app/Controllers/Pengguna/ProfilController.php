<?php

namespace App\Controllers\Pengguna;

use PDO;
use PDOException;
use Throwable;
use Exception;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Pengguna\ProfilService;

/**
 * Pintu masuk AJAX halaman Profil (process/pengguna/profil_process.php). Jawaban JSON {success, message, ...}.
 * Aksi: simpan (nama + telepon), kirim_otp, ganti_sandi.
 *
 * Gerbang: POST + token CSRF (Sesi::tokenAksesValid) + sudah login + akun masih aktif (dibaca dari database).
 * Semua peran toko (owner, owner cabang, karyawan) boleh mengubah profilnya SENDIRI; id selalu dari sesi,
 * tidak pernah dari kiriman klien.
 */
class ProfilController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Respon::json(['success' => false, 'message' => 'Permintaan tidak valid.']);
        }

        if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
            Respon::json(['success' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.']);
        }

        $userId = Sesi::userId();

        try {
            $akun = $userId > 0 ? (new UserRepository($this->pdo))->profilAkses($userId) : null;

            if ($akun === null || $akun['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            $service = new ProfilService($this->pdo);
            $aksi = trim((string)($_POST['aksi'] ?? ''));

            if ($aksi === 'simpan') {
                $nama = $this->teks('nama');
                $service->simpan($userId, $nama, $this->teks('no_telepon'));
                Sesi::perbaruiNama(trim($nama));

                Respon::json(['success' => true, 'message' => 'Profil berhasil diperbarui.', 'nama' => trim($nama)]);
            }

            if ($aksi === 'kirim_otp') {
                // Lepas kunci berkas sesi sebelum pengiriman email yang bisa berjalan beberapa detik.
                Sesi::tutupTulis();

                $hasil = $service->kirimKode($userId);

                if ($hasil['sisa'] > 0) {
                    Respon::json([
                        'success' => false,
                        'message' => 'Kode sudah dikirim. Tunggu ' . $hasil['sisa'] . ' detik sebelum meminta lagi.',
                        'tunggu' => $hasil['sisa']
                    ]);
                }

                Respon::json([
                    'success' => true,
                    'message' => 'Kode OTP dikirim ke ' . $hasil['tersamar'] . '. Cek juga folder Spam.',
                    'tunggu' => 45
                ]);
            }

            if ($aksi === 'ganti_sandi') {
                $service->gantiSandi(
                    $userId,
                    $this->mentah('sandi_lama'),
                    $this->mentah('sandi_baru'),
                    $this->mentah('konfirmasi'),
                    $this->teks('kode')
                );

                // Sandi berubah: pakai id sesi baru supaya id sesi lama tidak lagi berlaku.
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }

                Respon::json(['success' => true, 'message' => 'Kata sandi berhasil diganti.']);
            }

            throw new Exception('Aksi tidak dikenali.');
        } catch (PDOException $e) {
            error_log('profil_process: ' . $e->getMessage());
            Respon::json(['success' => false, 'message' => 'Terjadi kesalahan database. Coba lagi.']);
        } catch (Throwable $e) {
            // Pesan Exception service sudah aman ditampilkan (aturan isian, kode salah, pengiriman email).
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Isian POST berupa teks (dipangkas); nilai yang bukan teks dianggap kosong. */
    private function teks(string $kunci): string
    {
        $nilai = $_POST[$kunci] ?? '';

        return is_string($nilai) ? trim($nilai) : '';
    }

    /** Isian POST apa adanya (kata sandi tidak dipangkas). */
    private function mentah(string $kunci): string
    {
        $nilai = $_POST[$kunci] ?? '';

        return is_string($nilai) ? $nilai : '';
    }
}
