<?php

namespace App\Services\Akses;

/**
 * Tabel paket langganan (sumber: tabel harga Rinfis). Murni data + aturan, tanpa database,
 * supaya header, login, dan semua Service membaca angka yang SAMA.
 *
 * | Paket      | Harga/bln | Toko | Transaksi kasir | QR Order | Halaman riwayat | Multi kasir & staf | Dashboard gabungan |
 * |------------|-----------|------|-----------------|----------|-----------------|--------------------|--------------------|
 * | free       | 0         | 1    | 200 / hari      | -        | -               | -                  | -                  |
 * | starter    | 30.000    | 1    | tanpa batas     | ya       | -               | -                  | -                  |
 * | premium    | 50.000    | 1    | tanpa batas     | ya       | ya              | -                  | -                  |
 * | bisnis     | 65.000    | 5    | tanpa batas     | ya       | ya              | ya                 | ya                 |
 * | enterprise | 75.000    | 10   | tanpa batas     | ya       | ya              | ya                 | ya                 |
 * | custom     | nego      | nego | tanpa batas     | (daftar halaman yang dicentang admin)                                   |
 *
 * 13-11-2026: QR Order mulai dari STARTER (dulu Premium); "halaman riwayat" (Riwayat Transaksi, Mutasi Kas,
 * Riwayat Stok) mulai dari PREMIUM. Pemetaan fitur -> halaman ada di HalamanService::KATALOG.
 *
 * Stok otomatis & resep ada di semua paket. NULL / tidak dikenal dianggap 'free'.
 *
 * PENJAGA PUSAT (peran staf yang melayani seluruh cabang) hanya boleh dibuat / dimiliki paket ENTERPRISE dan CUSTOM.
 * Paket BISNIS TIDAK dapat menambah dan TIDAK dapat memiliki penjaga pusat (owner cabang & karyawan tetap boleh).
 * Aturan ada di PaketService::bolehPenjagaPusat(); ditegakkan di StafService (tambah / ubah) dan HalamanService (akses).
 *
 * 30-11-2026: PERIODE langganan (users.periode_paket): bulanan (1 bulan), enam_bulan (6 bulan), tahunan (12 bulan).
 * Harga di tabel di atas adalah harga PER BULAN; tagihan satu periode = harga x jumlah bulan (tanpa potongan).
 * Hanya paket berharga > 0 yang ditagih otomatis (free tidak; custom harganya hasil negosiasi, jadi dicatat tangan).
 */
final class PaketService
{
    public const FITUR_QR_ORDER = 'qr_order';
    /** Halaman riwayat: riwayat_transaksi.php, mutasi_kas.php, riwayat_stok.php (premium ke atas). */
    public const FITUR_RIWAYAT = 'riwayat';
    public const FITUR_MULTI_KASIR = 'multi_kasir';
    public const FITUR_DASHBOARD_GABUNGAN = 'dashboard_gabungan';
    /** Peran Penjaga Pusat: hanya Enterprise (custom lewat bolehPenjagaPusat). Bisnis TIDAK memuatnya. */
    public const FITUR_PENJAGA_PUSAT = 'penjaga_pusat';

    /** Urutan tampil di pilihan paket admin. */
    public const SEMUA = ['free', 'starter', 'premium', 'bisnis', 'enterprise', 'custom'];

    /** Periode langganan: kode (sama dengan users.periode_paket dan tagihan_admin.frekuensi) => label + jumlah bulan. */
    private const PERIODE = [
        'bulanan' => ['label' => 'Per bulan', 'bulan' => 1],
        'enam_bulan' => ['label' => 'Per 6 bulan', 'bulan' => 6],
        'tahunan' => ['label' => 'Per tahun', 'bulan' => 12],
    ];

    private const DAFTAR = [
        'free' => [
            'label' => 'Free', 'harga' => 0, 'maks_toko' => 1, 'batas_transaksi_harian' => 200, 'fitur' => []
        ],
        'starter' => [
            'label' => 'Starter', 'harga' => 30000, 'maks_toko' => 1, 'batas_transaksi_harian' => null,
            'fitur' => [self::FITUR_QR_ORDER]
        ],
        'premium' => [
            'label' => 'Premium', 'harga' => 50000, 'maks_toko' => 1, 'batas_transaksi_harian' => null,
            'fitur' => [self::FITUR_QR_ORDER, self::FITUR_RIWAYAT]
        ],
        'bisnis' => [
            'label' => 'Bisnis', 'harga' => 65000, 'maks_toko' => 5, 'batas_transaksi_harian' => null,
            'fitur' => [self::FITUR_QR_ORDER, self::FITUR_RIWAYAT, self::FITUR_MULTI_KASIR, self::FITUR_DASHBOARD_GABUNGAN]
        ],
        'enterprise' => [
            'label' => 'Enterprise', 'harga' => 75000, 'maks_toko' => 10, 'batas_transaksi_harian' => null,
            'fitur' => [
                self::FITUR_QR_ORDER, self::FITUR_RIWAYAT, self::FITUR_MULTI_KASIR, self::FITUR_DASHBOARD_GABUNGAN,
                self::FITUR_PENJAGA_PUSAT
            ]
        ],
        // Custom: toko dari users.batas_toko, halaman dari user_akses_halaman (bukan dari fitur).
        'custom' => [
            'label' => 'Custom', 'harga' => 0, 'maks_toko' => 1, 'batas_transaksi_harian' => null, 'fitur' => []
        ],
    ];

    /** Nama paket yang sah dalam huruf kecil; NULL / kosong / tidak dikenal -> 'free'. */
    public static function normalisasi(?string $paket): string
    {
        $paket = strtolower(trim((string)$paket));

        return array_key_exists($paket, self::DAFTAR) ? $paket : 'free';
    }

    /** Apakah $paket adalah nama paket yang boleh disimpan (dipakai validasi admin; NULL tidak sah). */
    public static function sah(?string $paket): bool
    {
        return array_key_exists(strtolower(trim((string)$paket)), self::DAFTAR);
    }

    public static function label(?string $paket): string
    {
        return self::DAFTAR[self::normalisasi($paket)]['label'];
    }

    public static function harga(?string $paket): int
    {
        return self::DAFTAR[self::normalisasi($paket)]['harga'];
    }

    /**
     * Jumlah toko maksimum. Paket custom memakai $batasCustom (users.batas_toko; kosong / < 1 -> 1).
     */
    public static function maksToko(?string $paket, ?int $batasCustom = null): int
    {
        $paket = self::normalisasi($paket);

        if ($paket === 'custom') {
            return max(1, (int)$batasCustom);
        }

        return self::DAFTAR[$paket]['maks_toko'];
    }

    /** Batas transaksi kasir per hari; NULL = tanpa batas. */
    public static function batasTransaksiHarian(?string $paket): ?int
    {
        return self::DAFTAR[self::normalisasi($paket)]['batas_transaksi_harian'];
    }

    /** Apakah paket (bukan custom) memuat fitur ini. Custom selalu false: akses custom lewat daftar halaman. */
    public static function punyaFitur(?string $paket, string $fitur): bool
    {
        return in_array($fitur, self::DAFTAR[self::normalisasi($paket)]['fitur'], true);
    }

    /**
     * Apakah paket ini memuat DATA PERUSAHAAN (23-11-2026): modal "isi data perusahaan" saat login dan bagian detail
     * perusahaan di halaman Perusahaan. Hanya Enterprise dan Custom; paket lain tetap punya baris
     * perusahaan (semua isinya '-') tetapi tidak diminta mengisinya.
     */
    public static function punyaDataPerusahaan(?string $paket): bool
    {
        return in_array(self::normalisasi($paket), ['enterprise', 'custom'], true);
    }

    /**
     * Apakah perusahaan berpaket ini boleh MENAMBAH dan MEMILIKI akun Penjaga Pusat. Hanya Enterprise dan Custom
     * (custom = hasil negosiasi, daftar halamannya dikelola admin). Free, Starter, Premium, dan BISNIS tidak boleh.
     * NULL / tidak dikenal dianggap 'free' (tidak boleh).
     */
    public static function bolehPenjagaPusat(?string $paket): bool
    {
        $paket = self::normalisasi($paket);

        return $paket === 'custom' || self::punyaFitur($paket, self::FITUR_PENJAGA_PUSAT);
    }

    /**
     * Apakah paket ini boleh punya staf (Owner Cabang & Karyawan): paket yang memuat fitur multi kasir & staf (Bisnis ke atas)
     * dan Custom (hasil negosiasi; halamannya diatur admin). Free, Starter, Premium tidak. Dipakai PenurunanPaketService.
     */
    public static function bolehStaf(?string $paket): bool
    {
        $paket = self::normalisasi($paket);

        return $paket === 'custom' || self::punyaFitur($paket, self::FITUR_MULTI_KASIR);
    }

    /** Pesan penolakan baku bila paket tidak boleh menambah / memiliki penjaga pusat. */
    public static function pesanPenjagaPusatDitolak(?string $paket): string
    {
        return 'Paket ' . self::label($paket) . ' tidak dapat menambah atau memiliki Penjaga Pusat. '
            . 'Upgrade ke paket Enterprise atau Custom untuk memakai peran ini.';
    }

    /** Daftar paket untuk pilihan di halaman admin: [nama => label]. */
    public static function pilihan(): array
    {
        $hasil = [];

        foreach (self::SEMUA as $nama) {
            $hasil[$nama] = self::DAFTAR[$nama]['label'];
        }

        return $hasil;
    }

    /* ------------------------------------------------------------------
       Periode langganan (30-11-2026)
       ------------------------------------------------------------------ */

    /** Apakah $periode kode periode yang sah (NULL / kosong tidak sah; pemanggil memakai normalisasiPeriode bila ingin bawaan). */
    public static function periodeSah(?string $periode): bool
    {
        return array_key_exists(strtolower(trim((string)$periode)), self::PERIODE);
    }

    /** Kode periode yang sah; NULL / kosong / tidak dikenal -> 'bulanan' (bawaan). */
    public static function normalisasiPeriode(?string $periode): string
    {
        $periode = strtolower(trim((string)$periode));

        return array_key_exists($periode, self::PERIODE) ? $periode : 'bulanan';
    }

    public static function labelPeriode(?string $periode): string
    {
        return self::PERIODE[self::normalisasiPeriode($periode)]['label'];
    }

    /** Jumlah bulan dalam satu periode: 1, 6, atau 12. */
    public static function bulanPeriode(?string $periode): int
    {
        return self::PERIODE[self::normalisasiPeriode($periode)]['bulan'];
    }

    /** Daftar periode untuk pilihan: [kode => label]. */
    public static function pilihanPeriode(): array
    {
        $hasil = [];

        foreach (self::PERIODE as $kode => $info) {
            $hasil[$kode] = $info['label'];
        }

        return $hasil;
    }

    /** Apakah paket ditagih otomatis (harga per bulan > 0). Free dan custom tidak. */
    public static function ditagih(?string $paket): bool
    {
        return self::harga($paket) > 0;
    }

    /** Tagihan satu periode dalam rupiah penuh: harga per bulan x jumlah bulan. */
    public static function hargaPeriode(?string $paket, ?string $periode): int
    {
        return self::harga($paket) * self::bulanPeriode($periode);
    }
}
