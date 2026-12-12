<?php

namespace App\Services\Pengguna;

use Exception;
use PDO;
use App\Repositories\Pengguna\FeedbackWebsiteRepository;

/**
 * Aturan Feedback Website (masukan pengguna untuk website Rinfis, 18-11-2026).
 *
 * Pengguna (semua peran yang punya halaman owner): memilih kategori, memberi bintang 1-5, dan menulis pesan.
 * Id pengirim SELALU dari sesi (diteruskan Controller), tidak pernah dari kiriman klien.
 * Admin: membaca semua masukan, menyaring, dan menandai baru / dibaca / selesai.
 *
 * Kategori 'pujian' = apresiasi; kategori lain (saran fitur, bug, performa, lainnya) dihitung "perlu diperbaiki".
 */
class FeedbackWebsiteService
{
    /** Teks kategori untuk tampilan (kunci = nilai ENUM di database). Urutan = urutan di formulir. */
    public const LABEL_KATEGORI = [
        'saran_fitur' => 'Saran Fitur Baru',
        'laporan_bug' => 'Laporan Bug / Kendala Teknis',
        'performa' => 'Performa & Kecepatan Sistem',
        'pujian' => 'Pujian / Apresiasi',
        'lainnya' => 'Lainnya'
    ];

    public const LABEL_STATUS = [
        'baru' => 'Baru',
        'dibaca' => 'Dibaca',
        'selesai' => 'Selesai'
    ];

    public const MIN_PESAN = 5;
    public const MAKS_PESAN = 1000;
    public const MAKS_PER_HARI = 5;
    public const PER_HALAMAN = 15;

    private FeedbackWebsiteRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->repo = new FeedbackWebsiteRepository($pdo);
    }

    public function skemaSiap(): bool
    {
        return $this->repo->skemaSiap();
    }

    public const PESAN_SKEMA = 'Fitur Feedback belum siap. Jalankan migrasi normalisasi 02-12-2026 (database/migrations/normalisasi) di phpMyAdmin.';

    /**
     * Simpan masukan baru dan kembalikan id-nya.
     *
     * @param array $isian kategori (kunci ENUM), bintang (1-5), pesan
     * @throws Exception pesannya aman ditampilkan ke pengguna
     */
    public function kirim(int $userId, array $isian): int
    {
        if ($userId <= 0) {
            throw new Exception('Sesi berakhir. Silakan login ulang.');
        }

        if (!$this->repo->skemaSiap()) {
            throw new Exception(self::PESAN_SKEMA);
        }

        $kategori = is_string($isian['kategori'] ?? null) ? trim($isian['kategori']) : '';

        if (!array_key_exists($kategori, self::LABEL_KATEGORI)) {
            throw new Exception('Pilih kategori masukan terlebih dahulu.');
        }

        $bintang = filter_var($isian['bintang'] ?? null, FILTER_VALIDATE_INT);

        if ($bintang === false || $bintang < 1 || $bintang > 5) {
            throw new Exception('Beri penilaian 1 sampai 5.');
        }

        $pesan = is_string($isian['pesan'] ?? null) ? trim($isian['pesan']) : '';
        // Rapikan baris kosong berlebihan; teks tetap apa adanya (disaring saat ditampilkan, bukan saat disimpan).
        $pesan = (string)preg_replace("/\r\n?/", "\n", $pesan);
        $pesan = (string)preg_replace("/\n{3,}/", "\n\n", $pesan);
        $panjang = mb_strlen($pesan, 'UTF-8');

        if ($panjang < self::MIN_PESAN) {
            throw new Exception('Pesan terlalu singkat. Tulis minimal ' . self::MIN_PESAN . ' karakter.');
        }

        if ($panjang > self::MAKS_PESAN) {
            throw new Exception('Pesan terlalu panjang (maksimal ' . self::MAKS_PESAN . ' karakter).');
        }

        if ($this->repo->jumlahHariIni($userId) >= self::MAKS_PER_HARI) {
            throw new Exception('Anda sudah mengirim ' . self::MAKS_PER_HARI . ' masukan hari ini. Coba lagi besok.');
        }

        return $this->repo->simpan($userId, $kategori, $bintang, $pesan);
    }

    /** Riwayat masukan user (kosong bila migrasi belum dijalankan). */
    public function riwayatUser(int $userId, int $batas = 10): array
    {
        if (!$this->repo->skemaSiap()) {
            return [];
        }

        return $this->repo->riwayatUser($userId, $batas);
    }

    /**
     * Data kotak masuk admin: satu halaman masukan + total + ringkasan.
     *
     * @return array{baris:array,total:int,halaman:int,jumlah_halaman:int,per_halaman:int,ringkasan:array}
     */
    public function kotakMasuk(array $filter, int $halaman): array
    {
        $total = $this->repo->hitung($filter);
        $jumlahHalaman = max(1, (int)ceil($total / self::PER_HALAMAN));
        $halaman = min(max(1, $halaman), $jumlahHalaman);

        return [
            'baris' => $this->repo->daftar($filter, self::PER_HALAMAN, ($halaman - 1) * self::PER_HALAMAN),
            'total' => $total,
            'halaman' => $halaman,
            'jumlah_halaman' => $jumlahHalaman,
            'per_halaman' => self::PER_HALAMAN,
            'ringkasan' => $this->repo->ringkasan()
        ];
    }

    /** @throws Exception */
    public function ubahStatus(int $id, string $status): void
    {
        if (!$this->repo->skemaSiap()) {
            throw new Exception(self::PESAN_SKEMA);
        }

        if ($id <= 0 || !in_array($status, FeedbackWebsiteRepository::STATUS, true)) {
            throw new Exception('Data tidak valid.');
        }

        if (!$this->repo->ubahStatus($id, $status)) {
            throw new Exception('Masukan tidak ditemukan.');
        }
    }
}
