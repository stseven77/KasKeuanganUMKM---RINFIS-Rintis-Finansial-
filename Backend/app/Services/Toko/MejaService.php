<?php

namespace App\Services\Toko;

use Exception;
use PDO;
use App\Repositories\Toko\MejaRepository;

/**
 * Aturan meja toko (tabel meja): nama unik per toko, kapasitas opsional, aktif / nonaktif. Setiap meja punya QR sendiri
 * (halaman pesan publik dengan ?meja=<id>), jadi pesanan dari QR meja otomatis tahu meja pelanggannya (pemesanan.meja_id).
 */
class MejaService
{
    /** Batas wajar jumlah meja per toko. */
    public const MAKS_MEJA = 200;

    private PDO $pdo;
    private MejaRepository $meja;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->meja = new MejaRepository($pdo);
    }

    public function skemaSiap(): bool
    {
        return $this->meja->skemaSiap();
    }

    public function daftar(int $tokoId): array
    {
        return $this->meja->skemaSiap() ? $this->meja->daftar($tokoId) : [];
    }

    /**
     * Tangani satu aksi formulir halaman QR Order.
     *
     * @param string $aksi tambah | tambah_banyak | ubah | hapus
     * @return string pesan sukses siap tampil
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    public function tangani(string $aksi, int $tokoId, array $in): string
    {
        if (!$this->meja->skemaSiap()) {
            throw new Exception('Tabel meja belum ada. Jalankan migrasi normalisasi 02-12-2026 di phpMyAdmin dulu.');
        }

        switch ($aksi) {
            case 'tambah':
                $this->tambah($tokoId, $this->nama($in), $this->kapasitas($in));

                return 'Meja ditambahkan.';

            case 'tambah_banyak':
                return $this->tambahBanyak($tokoId, $in);

            case 'ubah':
                return $this->ubah($tokoId, $in);

            case 'hapus':
                $id = (int)($in['id'] ?? 0);

                if ($id <= 0 || $this->meja->hapus($id, $tokoId) === 0) {
                    throw new Exception('Meja tidak ditemukan.');
                }

                return 'Meja dihapus. Pesanan lama tetap tersimpan (tanpa nama meja). QR meja ini tidak berlaku lagi.';
        }

        throw new Exception('Aksi meja tidak dikenali.');
    }

    private function nama(array $in): string
    {
        $nama = trim((string)($in['nama_meja'] ?? ''));
        $nama = preg_replace('/\s+/u', ' ', $nama) ?? $nama;

        if ($nama === '') {
            throw new Exception('Nama meja tidak boleh kosong.');
        }

        if (mb_strlen($nama) > 50) {
            throw new Exception('Nama meja paling banyak 50 karakter.');
        }

        return $nama;
    }

    private function kapasitas(array $in): ?int
    {
        $teks = trim((string)($in['kapasitas'] ?? ''));

        if ($teks === '') {
            return null;
        }

        if (!ctype_digit($teks) || (int)$teks < 1 || (int)$teks > 999) {
            throw new Exception('Kapasitas meja harus berupa angka 1 sampai 999, atau dikosongkan.');
        }

        return (int)$teks;
    }

    private function tambah(int $tokoId, string $nama, ?int $kapasitas): int
    {
        if ($this->meja->jumlah($tokoId) >= self::MAKS_MEJA) {
            throw new Exception('Jumlah meja paling banyak ' . self::MAKS_MEJA . ' per toko.');
        }

        if ($this->meja->idByNama($tokoId, $nama) !== null) {
            throw new Exception('Sudah ada meja bernama "' . $nama . '" di toko ini.');
        }

        return $this->meja->tambah($tokoId, $nama, $kapasitas);
    }

    /**
     * Buat beberapa meja sekaligus bernomor urut: awalan + nomor (mis. "Meja " 1..10 -> "Meja 01" ... "Meja 10"). Nomor yang
     * namanya sudah ada dilewati. Paling banyak 100 meja sekali buat.
     */
    private function tambahBanyak(int $tokoId, array $in): string
    {
        $awalan = trim((string)($in['awalan'] ?? 'Meja'));
        $dari = (int)($in['dari'] ?? 1);
        $sampai = (int)($in['sampai'] ?? 0);

        if ($awalan === '' || mb_strlen($awalan) > 40) {
            throw new Exception('Awalan nama meja wajib diisi (paling banyak 40 karakter).');
        }

        if ($dari < 1 || $sampai < $dari || $sampai > 999 || $sampai - $dari + 1 > 100) {
            throw new Exception('Rentang nomor meja tidak valid (paling banyak 100 meja sekali buat, nomor 1 sampai 999).');
        }

        $lebar = strlen((string)$sampai) < 2 ? 2 : strlen((string)$sampai);
        $kapasitas = $this->kapasitas($in);
        $dibuat = 0;
        $dilewati = 0;

        for ($n = $dari; $n <= $sampai; $n++) {
            $nama = $awalan . ' ' . str_pad((string)$n, $lebar, '0', STR_PAD_LEFT);

            if ($this->meja->idByNama($tokoId, $nama) !== null) {
                $dilewati++;

                continue;
            }

            $this->tambah($tokoId, $nama, $kapasitas);
            $dibuat++;
        }

        if ($dibuat === 0) {
            throw new Exception('Semua nama meja di rentang itu sudah ada.');
        }

        return $dibuat . ' meja dibuat' . ($dilewati > 0 ? ' (' . $dilewati . ' nama yang sudah ada dilewati)' : '') . '.';
    }

    private function ubah(int $tokoId, array $in): string
    {
        $id = (int)($in['id'] ?? 0);
        $lama = $id > 0 ? $this->meja->cari($id, $tokoId) : null;

        if ($lama === null) {
            throw new Exception('Meja tidak ditemukan.');
        }

        $nama = $this->nama($in);

        if ($this->meja->idByNama($tokoId, $nama, $id) !== null) {
            throw new Exception('Sudah ada meja bernama "' . $nama . '" di toko ini.');
        }

        $this->meja->perbarui($id, $tokoId, $nama, $this->kapasitas($in), !empty($in['aktif']));

        return 'Meja diperbarui.';
    }
}
