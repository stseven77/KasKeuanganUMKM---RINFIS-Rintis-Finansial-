<?php

namespace App\Services\Transaksi;

use Exception;
use PDO;
use App\Repositories\Transaksi\PengaturanStrukRepository;

/**
 * Desain struk pembayaran per toko (26-11-2026). Setiap toko memilih apa yang dicetak (logo, nama, alamat, telepon, pelanggan, nomor antrean,
 * kasir, metode bayar, catatan item, "Anda hemat"), teks atas dan bawah, serta tampilannya (lebar kertas 58 / 80 mm, ukuran huruf, perataan
 * judul, gaya garis). Dipakai PembayaranService::struk() sehingga berlaku di Kasir, Riwayat Transaksi, dan struk digital pelanggan.
 *
 * Tanpa baris pengaturan (atau tabel belum ada) struk memakai BAWAAN di bawah, yang sama dengan struk sebelum fitur ini, jadi tidak ada
 * toko yang tiba-tiba berubah tampilannya. Logo berasal dari perusahaan (perusahaan.logo); toko tanpa logo perusahaan melewatinya.
 */
class PengaturanStrukService
{
    public const MAKS_JUDUL = 60;
    public const MAKS_ATAS = 150;
    public const MAKS_BAWAH = 300;

    /** Pilihan yang hanya hidup / mati (kolom tampil_*). */
    public const TOGGLE = [
        'tampil_logo', 'tampil_nama_toko', 'tampil_alamat', 'tampil_telepon', 'tampil_pelanggan', 'tampil_antrian',
        'tampil_kasir', 'tampil_metode', 'tampil_catatan', 'tampil_hemat'
    ];

    public const PILIHAN = [
        'lebar_kertas' => ['58', '80'],
        'ukuran_huruf' => ['kecil', 'normal', 'besar'],
        'perataan' => ['tengah', 'kiri'],
        'gaya_garis' => ['putus', 'solid', 'titik']
    ];

    /** Nilai bawaan (HARUS sama dengan BAWAAN di assets/js/umum/struk.js dan DEFAULT kolom pada migrasi). */
    public const BAWAAN = [
        'tampil_logo' => 1, 'tampil_nama_toko' => 1, 'tampil_alamat' => 1, 'tampil_telepon' => 1, 'tampil_pelanggan' => 1,
        'tampil_antrian' => 1, 'tampil_kasir' => 1, 'tampil_metode' => 1, 'tampil_catatan' => 1, 'tampil_hemat' => 1,
        'judul' => 'Struk Pembayaran', 'teks_atas' => '', 'teks_bawah' => 'Terima kasih',
        'lebar_kertas' => '80', 'ukuran_huruf' => 'normal', 'perataan' => 'tengah', 'gaya_garis' => 'putus'
    ];

    private PDO $pdo;
    private PengaturanStrukRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new PengaturanStrukRepository($pdo);
    }

    public function skemaSiap(): bool
    {
        return $this->repo->skemaSiap();
    }

    /**
     * Desain efektif sebuah toko: bawaan ditimpa pengaturan toko. Aman dipanggil kapan pun (gagal membaca = bawaan), karena struk tidak boleh
     * gagal dicetak hanya karena pengaturannya bermasalah.
     *
     * @return array<string, int|string>
     */
    public function untukToko(int $tokoId): array
    {
        $hasil = self::BAWAAN;

        try {
            $baris = $this->repo->skemaSiap() ? $this->repo->cari($tokoId) : null;
        } catch (\Throwable $e) {
            error_log('PengaturanStrukService::untukToko: ' . $e->getMessage());
            $baris = null;
        }

        if ($baris === null) {
            return $hasil;
        }

        foreach (self::TOGGLE as $k) {
            $hasil[$k] = (int)$baris[$k] === 1 ? 1 : 0;
        }

        foreach (['judul', 'teks_atas', 'teks_bawah'] as $k) {
            $hasil[$k] = (string)($baris[$k] ?? '');
        }

        foreach (self::PILIHAN as $k => $boleh) {
            $hasil[$k] = in_array((string)$baris[$k], $boleh, true) ? (string)$baris[$k] : self::BAWAAN[$k];
        }

        return $hasil;
    }

    /**
     * Simpan desain sebuah toko dari isian formulir. Isian yang tidak dikirim memakai nilai bawaan.
     *
     * @param array $in tampil_* ('1' / '0' / ada = hidup), judul, teks_atas, teks_bawah, lebar_kertas, ukuran_huruf, perataan, gaya_garis
     * @throws Exception pesan siap tampil bila ada isian yang tidak sah
     */
    public function simpan(int $tokoId, array $in): void
    {
        if (!$this->repo->skemaSiap()) {
            throw new Exception('Desain struk belum siap. Jalankan migrasi normalisasi 02-12-2026 (database/migrations/normalisasi) dulu.');
        }

        $nilai = [];

        foreach (self::TOGGLE as $k) {
            // Kotak centang yang tidak dicentang tidak dikirim browser; JS mengirim '0' / '1' eksplisit, jadi tidak ada = mati.
            $nilai[$k] = in_array((string)($in[$k] ?? '0'), ['1', 'on', 'true'], true) ? 1 : 0;
        }

        $nilai['judul'] = $this->teks($in['judul'] ?? '', self::MAKS_JUDUL, 'Judul struk');
        $nilai['teks_atas'] = $this->teks($in['teks_atas'] ?? '', self::MAKS_ATAS, 'Teks atas', true);
        $nilai['teks_bawah'] = $this->teks($in['teks_bawah'] ?? '', self::MAKS_BAWAH, 'Teks bawah', true);

        foreach (self::PILIHAN as $k => $boleh) {
            $v = (string)($in[$k] ?? self::BAWAAN[$k]);

            if (!in_array($v, $boleh, true)) {
                throw new Exception('Pilihan "' . str_replace('_', ' ', $k) . '" tidak sah.');
            }

            $nilai[$k] = $v;
        }

        $this->repo->simpan($tokoId, $nilai);
    }

    /** Kembalikan desain toko ke bawaan (menghapus pengaturannya). */
    public function reset(int $tokoId): void
    {
        if ($this->repo->skemaSiap()) {
            $this->repo->hapus($tokoId);
        }
    }

    /**
     * Bersihkan teks isian: buang karakter kontrol (baris baru hanya untuk $banyakBaris), rapikan spasi, batasi panjang.
     *
     * @throws Exception bila terlalu panjang
     */
    private function teks($nilai, int $maks, string $label, bool $banyakBaris = false): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", (string)$nilai);
        $t = preg_replace($banyakBaris ? '/[^\P{C}\n]+/u' : '/\p{C}+/u', '', $t) ?? '';
        $t = trim(preg_replace('/[ \t]+/', ' ', $t) ?? '');
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? '';

        $panjang = function_exists('mb_strlen') ? mb_strlen($t) : strlen($t);

        if ($panjang > $maks) {
            throw new Exception($label . ' paling panjang ' . $maks . ' karakter.');
        }

        return $t;
    }
}
