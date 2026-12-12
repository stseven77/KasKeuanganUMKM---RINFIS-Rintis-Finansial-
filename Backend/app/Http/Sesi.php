<?php

namespace App\Http;

/**
 * Akses sesi login. Sesi sudah dimulai oleh config/koneksi.php; hanya hancurkan() yang
 * memulainya sendiri karena logout tidak memuat koneksi database.
 */
class Sesi
{
    /** Waktu yang diberikan untuk mengisi sandi baru setelah kode OTP dibenarkan (detik). */
    private const MASA_ATUR_SANDI_DETIK = 600;

    /** ID user yang login; 0 bila belum login. */
    public static function userId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    /**
     * Simpan identitas user yang baru masuk / mendaftar, lalu lepas kunci berkas sesi.
     *
     * @param array $user id, nama, email, dan (opsional) toko_id, role
     */
    public static function simpanLogin(array $user): void
    {
        // Mulai dari sesi bersih (23-11-2026): sisa pilihan akun / sesi sebelumnya (toko aktif, mode sidebar, penanda modal
        // perusahaan) tidak boleh terbawa. Jika tidak, staf yang akses halamannya diubah owner bisa terjebak di toko / mode lama.
        unset($_SESSION['active_toko_id'], $_SESSION['mode_owner'], $_SESSION['modal_perusahaan_ditutup']);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['toko_id'] = $user['toko_id'] ?? null;
        $_SESSION['role'] = $user['role'] ?? 'owner';
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['email'] = $user['email'];

        // Owner cabang / karyawan hanya punya satu toko: toko itu langsung jadi toko aktif.
        if (in_array($_SESSION['role'], ['owner_cabang', 'karyawan'], true) && !empty($user['toko_id'])) {
            $_SESSION['active_toko_id'] = (int)$user['toko_id'];
        }

        session_write_close();
    }

    /** Catat toko aktif setelah setup toko selesai, lalu lepas kunci berkas sesi. */
    public static function simpanToko(int $tokoId): void
    {
        $_SESSION['toko_id'] = $tokoId;

        session_write_close();
    }

    /** Jadikan $tokoId toko aktif yang dibaca header halaman owner, lalu lepas kunci berkas sesi. */
    public static function aktifkanToko(int $tokoId): void
    {
        $_SESSION['active_toko_id'] = $tokoId;

        session_write_close();
    }

    /**
     * Lepas kunci berkas sesi tanpa mengubah isinya. Dipanggil endpoint yang hanya membaca
     * (polling tiap beberapa detik): tanpa ini, PHP mengunci sesi selama permintaan berjalan dan
     * halaman lain milik user yang sama ikut menunggu.
     */
    public static function tutupTulis(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** Token CSRF halaman Transaksi (dibuat kasir.php / daftar_pesanan.php / riwayat_transaksi.php); '' bila belum ada. */
    public static function tokenCsrf(): string
    {
        return (string)($_SESSION['kasir_csrf_token'] ?? '');
    }

    /**
     * Token CSRF untuk form / AJAX Admin, Staf, dan pergantian peran (dibuat sekali per sesi).
     * Sesi harus masih terbuka (halaman memuat config/koneksi.php; jangan panggil setelah session_write_close).
     */
    public static function tokenAkses(): string
    {
        if (empty($_SESSION['csrf_akses'])) {
            $_SESSION['csrf_akses'] = bin2hex(random_bytes(32));
        }

        return (string)$_SESSION['csrf_akses'];
    }

    /** Cocokkan token kiriman klien dengan token sesi (perbandingan waktu-tetap). */
    public static function tokenAksesValid(string $token): bool
    {
        $sesi = (string)($_SESSION['csrf_akses'] ?? '');

        return $sesi !== '' && $token !== '' && hash_equals($sesi, $token);
    }

    /**
     * Simpan tahap lupa sandi (hasil LupaSandiService::mintaKode) di sesi SERVER, bukan di URL, supaya email
     * tidak terlihat di alamat halaman. user_id 0 = email tidak terdaftar (tahap tetap dibuat agar jawabannya seragam).
     *
     * @param array $tahap user_id, tujuan (email asli akun), tersamar (email yang disamarkan untuk ditampilkan)
     */
    public static function simpanLupaSandi(array $tahap): void
    {
        $_SESSION['lupa_sandi'] = [
            'user_id' => (int)($tahap['user_id'] ?? 0),
            'tujuan' => (string)($tahap['tujuan'] ?? ''),
            'tersamar' => (string)($tahap['tersamar'] ?? '')
        ];
        unset($_SESSION['lupa_sandi_terverifikasi']);

        session_write_close();
    }

    /** Tahap lupa sandi yang sedang berjalan (user_id, tujuan, tersamar); array kosong bila tidak ada. */
    public static function lupaSandi(): array
    {
        $tahap = $_SESSION['lupa_sandi'] ?? null;

        return is_array($tahap) ? $tahap : [];
    }

    /**
     * Kode OTP benar: catat id user sebagai titik sambung langkah atur sandi baru, lalu tutup tahap
     * lupa sandi (kode tidak bisa diperiksa ulang dari sesi ini).
     */
    public static function tandaiOtpTerverifikasi(int $userId): void
    {
        $_SESSION['lupa_sandi_terverifikasi'] = $userId;
        $_SESSION['lupa_sandi_terverifikasi_sampai'] = time() + self::MASA_ATUR_SANDI_DETIK;
        unset($_SESSION['lupa_sandi']);

        session_write_close();
    }

    /**
     * Id user yang kodenya sudah benar dan boleh mengatur sandi baru (reset-password.php); 0 bila tidak ada
     * atau sudah lewat MASA_ATUR_SANDI_DETIK sejak kode dibenarkan.
     */
    public static function userLupaSandiTerverifikasi(): int
    {
        $id = (int)($_SESSION['lupa_sandi_terverifikasi'] ?? 0);
        $sampai = (int)($_SESSION['lupa_sandi_terverifikasi_sampai'] ?? 0);

        return ($id > 0 && $sampai >= time()) ? $id : 0;
    }

    /** Tutup tahap atur sandi (sesudah sandi berhasil diganti); tidak bisa dipakai dua kali. */
    public static function tutupLupaSandiTerverifikasi(): void
    {
        unset($_SESSION['lupa_sandi_terverifikasi'], $_SESSION['lupa_sandi_terverifikasi_sampai']);

        session_write_close();
    }

    /** Samakan nama di sesi setelah profil diubah (header membaca nama dari database, sesi hanya cadangan). */
    public static function perbaruiNama(string $nama): void
    {
        $_SESSION['nama'] = $nama;
    }

    /** Detik tersisa sebelum PIN boleh dicoba lagi (0 = boleh). Setelah 5 salah beruntun, dikunci 5 menit per sesi. */
    public static function pinTerkunci(): int
    {
        return max(0, (int)($_SESSION['pin_kunci_sampai'] ?? 0) - time());
    }

    /** Catat PIN salah; pada kesalahan ke-5 kunci 5 menit. @return int sisa percobaan sebelum terkunci */
    public static function catatPinGagal(): int
    {
        $gagal = (int)($_SESSION['pin_gagal'] ?? 0) + 1;

        if ($gagal >= 5) {
            $_SESSION['pin_gagal'] = 0;
            $_SESSION['pin_kunci_sampai'] = time() + 300;

            return 0;
        }

        $_SESSION['pin_gagal'] = $gagal;

        return 5 - $gagal;
    }

    public static function resetPinGagal(): void
    {
        unset($_SESSION['pin_gagal'], $_SESSION['pin_kunci_sampai']);
    }

    /** Ganti peran di sesi saat peran di database berubah (tombol uji admin); toko aktif lama dilepas. */
    public static function setPeran(string $role): void
    {
        $_SESSION['role'] = $role;
        unset($_SESSION['active_toko_id']);
    }

    /** Logout: kosongkan data sesi, hapus cookie sesi, lalu hancurkan sesinya. */
    public static function hancurkan(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    // ---- Pengumuman admin (10-12-2026)

    /** Keadaan pengiriman pengumuman yang sedang berjalan (daftar penerima dst.), atau null. */
    public static function pengumuman(): ?array
    {
        $k = $_SESSION['pengumuman'] ?? null;

        return is_array($k) ? $k : null;
    }

    public static function simpanPengumuman(array $keadaan): void
    {
        $_SESSION['pengumuman'] = $keadaan;
    }

    public static function hapusPengumuman(): void
    {
        unset($_SESSION['pengumuman']);
    }

    /** Token sekali pakai untuk satu permintaan kirim (mencegah kirim ganda); dibuat bila belum ada. */
    public static function tokenPengumuman(): string
    {
        if (empty($_SESSION['pengumuman_token'])) {
            $_SESSION['pengumuman_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['pengumuman_token'];
    }

    /** Pakai token: benar -> dihapus (token berikutnya dibuat lagi lewat tokenPengumuman()) dan true. Salah/sudah dipakai -> false. */
    public static function pakaiTokenPengumuman(string $token): bool
    {
        $sesi = (string)($_SESSION['pengumuman_token'] ?? '');

        if ($sesi === '' || $token === '' || !hash_equals($sesi, $token)) {
            return false;
        }

        unset($_SESSION['pengumuman_token']);

        return true;
    }
}
