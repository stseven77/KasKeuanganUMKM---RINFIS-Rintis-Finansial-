<?php

namespace App\Services\Admin;

use Exception;
use PDO;
use Throwable;
use App\Repositories\Admin\MutasiKasAdminRepository;

/**
 * Aturan bisnis Mutasi Kas ADMIN: uang masuk / keluar yang dicatat admin (baris mutasi_kas dengan akun_pembayaran_id NULL; dulu tabel mutasi_kas_admin).
 *
 *  - Kas admin tidak punya akun / dompet. Saldo = jumlah uang masuk - jumlah uang keluar seluruh baris (kas bersama admin).
 *  - Mutasi dari pelunasan Tagihan Admin (pelunasan_id terisi) TIDAK PERNAH bisa diubah di sini: ditolak di service ini dan sekali
 *    lagi di WHERE MutasiKasAdminRepository::perbarui(). Koreksi dilakukan lewat halaman Tagihan Admin.
 *  - Uang keluar tidak boleh membuat saldo kas negatif. Mengubah mutasi = membalik efek lama lalu menerapkan efek baru.
 *  - Satu transaksi database + baris admin dikunci (kunciKas) supaya dua penulis serentak tidak sama-sama lolos pemeriksaan saldo.
 *
 * Semua hitungan memakai sen (bilangan bulat). Semua metode melempar Exception berisi pesan siap tampil.
 * PIN admin diperiksa oleh pemanggil (controller), bukan di sini.
 */
class MutasiKasAdminService
{
    /** DECIMAL(15,2): 9.999.999.999.999,99 dalam sen. */
    private const MAKS_SEN = 999999999999999;
    private const MAKS_KETERANGAN = 255;

    private PDO $pdo;
    private MutasiKasAdminRepository $mutasi;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->mutasi = new MutasiKasAdminRepository($pdo);
    }

    /**
     * Catat (id = 0) atau ubah (id > 0) satu mutasi manual.
     *
     * @param string $jenis   'masuk' atau 'keluar'
     * @param string $nominal teks angka, mis. "150000" atau "150000.50"
     * @return string pesan hasil
     * @throws Exception
     */
    public function simpan(int $adminId, int $id, string $jenis, string $nominal, string $keterangan): string
    {
        if (!in_array($jenis, ['masuk', 'keluar'], true)) {
            throw new Exception('Jenis mutasi harus Uang Masuk atau Uang Keluar.');
        }

        $nominal = trim($nominal);

        // Format Indonesia "1.500.000,50" (titik = ribuan, koma = desimal) dan "1.500.000" diterima; "1500000.50" dibiarkan.
        if (strpos($nominal, ',') !== false) {
            $nominal = str_replace(',', '.', str_replace('.', '', $nominal));
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $nominal)) {
            $nominal = str_replace('.', '', $nominal);
        }

        if (!preg_match('/^\d{1,13}(\.\d{1,2})?$/', $nominal)) {
            throw new Exception('Nominal tidak valid. Isi angka lebih dari 0 (maksimal 2 angka di belakang titik).');
        }

        $sen = self::kesenTeks($nominal);

        if ($sen <= 0) {
            throw new Exception('Nominal harus lebih dari 0.');
        }

        if ($sen > self::MAKS_SEN) {
            throw new Exception('Nominal terlalu besar.');
        }

        $keterangan = trim((string)preg_replace('/\s+/u', ' ', $keterangan));

        if ($keterangan === '') {
            throw new Exception('Keterangan wajib diisi.');
        }

        if (self::panjang($keterangan) > self::MAKS_KETERANGAN) {
            throw new Exception('Keterangan maksimal ' . self::MAKS_KETERANGAN . ' karakter.');
        }

        $this->pdo->beginTransaction();

        try {
            $this->mutasi->kunciKas();

            $pesan = $id > 0
                ? $this->ubah($id, $jenis, $sen, $keterangan)
                : $this->tambah($adminId, $jenis, $sen, $keterangan);

            $this->pdo->commit();

            return $pesan;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    private function tambah(int $adminId, string $jenis, int $sen, string $keterangan): string
    {
        $efek = $jenis === 'masuk' ? $sen : -$sen;
        $sebelum = $this->mutasi->saldoSen();

        $this->pastikanSaldoWajar($sebelum, $efek);

        $this->mutasi->tambah(
            $adminId > 0 ? $adminId : null,
            null,
            self::dariSen($jenis === 'masuk' ? $sen : 0),
            self::dariSen($jenis === 'keluar' ? $sen : 0),
            $keterangan
        );

        return 'Mutasi kas admin dicatat. Saldo kas sekarang ' . self::rupiah($sebelum + $efek) . '.';
    }

    private function ubah(int $id, string $jenis, int $sen, string $keterangan): string
    {
        $lama = $this->mutasi->cari($id, true);

        if (!$lama) {
            throw new Exception('Data mutasi tidak ditemukan.');
        }

        if (!empty($lama['pelunasan_id'])) {
            throw new Exception('Mutasi yang berasal dari tagihan tidak dapat diedit di sini. Ubah lewat halaman Tagihan Admin.');
        }

        $efekLama = self::kesen($lama['nominal_masuk']) - self::kesen($lama['nominal_keluar']);
        $efekBaru = $jenis === 'masuk' ? $sen : -$sen;
        $selisih = $efekBaru - $efekLama;
        $sebelum = $this->mutasi->saldoSen();

        $this->pastikanSaldoWajar($sebelum, $selisih);

        $this->mutasi->perbarui(
            $id,
            self::dariSen($jenis === 'masuk' ? $sen : 0),
            self::dariSen($jenis === 'keluar' ? $sen : 0),
            $keterangan
        );

        return 'Mutasi kas admin diperbarui. Saldo kas sekarang ' . self::rupiah($sebelum + $selisih) . '.';
    }

    /**
     * Tolak perubahan yang menurunkan saldo sampai negatif atau menaikkannya melewati batas kolom.
     * Perubahan yang justru memperbaiki saldo negatif (selisih positif) tidak ditolak.
     */
    private function pastikanSaldoWajar(int $saldoSen, int $selisihSen): void
    {
        $sesudah = $saldoSen + $selisihSen;

        if ($selisihSen < 0 && $sesudah < 0) {
            throw new Exception(
                'Perubahan ini membuat saldo kas admin menjadi negatif (saldo saat ini ' . self::rupiah($saldoSen)
                . '). Catat dulu uang masuk yang belum tercatat.'
            );
        }

        if ($selisihSen > 0 && $sesudah > self::MAKS_SEN) {
            throw new Exception('Saldo kas admin akan melebihi batas yang dapat disimpan.');
        }
    }

    /* ------------------------------------------------------------------
       Bantuan hitung (sen = bilangan bulat; 1 rupiah = 100 sen)
       ------------------------------------------------------------------ */

    private static function kesen($nilai): int
    {
        return (int)round((float)$nilai * 100);
    }

    /** Teks sudah lolos pola ^\d{1,13}(\.\d{1,2})?$ -> sen, tanpa pecahan. */
    private static function kesenTeks(string $teks): int
    {
        $bagian = explode('.', $teks, 2);
        $bulat = (int)$bagian[0];
        $pecah = isset($bagian[1]) ? (int)str_pad($bagian[1], 2, '0', STR_PAD_RIGHT) : 0;

        return $bulat * 100 + $pecah;
    }

    private static function dariSen(int $sen): string
    {
        $mutlak = abs($sen);

        return ($sen < 0 ? '-' : '') . intdiv($mutlak, 100) . '.' . str_pad((string)($mutlak % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function rupiah(int $sen): string
    {
        return 'Rp ' . number_format($sen / 100, $sen % 100 === 0 ? 0 : 2, ',', '.');
    }

    private static function panjang(string $teks): int
    {
        return function_exists('mb_strlen') ? mb_strlen($teks) : strlen($teks);
    }
}
