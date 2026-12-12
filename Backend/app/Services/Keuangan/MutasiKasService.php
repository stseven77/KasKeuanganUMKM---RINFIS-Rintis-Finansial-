<?php

namespace App\Services\Keuangan;

use Exception;
use PDO;
use Throwable;
use App\Repositories\Keuangan\MutasiKasRepository;
use App\Repositories\Keuangan\MutasiKasPembelianRepository;
use App\Repositories\Toko\AkunPembayaranRepository;

/**
 * Aturan bisnis mutasi kas MANUAL (uang masuk / keluar yang dicatat pemilik sendiri).
 *
 *  - Mutasi dari penjualan (mutasi_kas.transaksi_id terisi) TIDAK PERNAH bisa diubah di sini:
 *    ditolak di service ini dan sekali lagi di WHERE MutasiKasRepository::perbarui().
 *  - Setiap mutasi manual menggeser saldo akunnya: masuk menambah, keluar mengurangi.
 *    Mengubah mutasi = membalik efek lama lalu menerapkan efek baru (boleh pindah akun).
 *  - Uang keluar tidak boleh membuat saldo akun menjadi negatif (pesan menyarankan memperbaiki
 *    saldo di Akun Pembayaran bila saldo di sistem memang belum sesuai kenyataan).
 *  - Satu transaksi database + baris akun dikunci (FOR UPDATE) dalam urutan id, jadi dua pengubah
 *    bersamaan tidak saling menimpa dan tidak saling mengunci buntu.
 *
 * Semua hitungan memakai sen (bilangan bulat), bukan pecahan, agar selisihnya persis.
 */
class MutasiKasService
{
    /** DECIMAL(15,2): 9.999.999.999.999,99 dalam sen. */
    private const MAKS_SEN = 999999999999999;
    private const MAKS_KETERANGAN = 255;

    private PDO $pdo;
    private MutasiKasRepository $mutasi;
    private MutasiKasPembelianRepository $pembelian;
    private AkunPembayaranRepository $akun;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->mutasi = new MutasiKasRepository($pdo);
        $this->pembelian = new MutasiKasPembelianRepository($pdo);
        $this->akun = new AkunPembayaranRepository($pdo);
    }

    /**
     * Catat (id = 0) atau ubah (id > 0) satu mutasi manual.
     *
     * @param string $jenis    'masuk' atau 'keluar'
     * @param string $nominal  teks angka, mis. "150000" atau "150000.50"
     * @return string pesan hasil untuk ditampilkan
     * @throws Exception bila ada aturan yang dilanggar
     */
    public function simpan(int $tokoId, int $id, int $akunId, string $jenis, string $nominal, string $keterangan): string
    {
        if (!in_array($jenis, ['masuk', 'keluar'], true)) {
            throw new Exception('Jenis mutasi harus Uang Masuk atau Uang Keluar.');
        }

        if ($akunId <= 0) {
            throw new Exception('Pilih akun / dompet / laci kas terlebih dahulu.');
        }

        $nominal = trim($nominal);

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
            $pesan = $id > 0
                ? $this->ubah($tokoId, $id, $akunId, $jenis, $sen, $keterangan)
                : $this->tambah($tokoId, $akunId, $jenis, $sen, $keterangan);

            $this->pdo->commit();

            return $pesan;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Catat uang KELUAR dari pembelian bahan baku (mutasi_kas.transaksi_bahan_baku_id menunjuk nota). Dipanggil
     * TransaksiBahanBakuService DI DALAM transaksi database yang sudah berjalan (tidak membuka transaksi sendiri),
     * agar nota, detail, stok, dan mutasi kas masuk atau gagal bersama. Akun dikunci FOR UPDATE; saldo digeser lewat
     * AkunPembayaranRepository::ubahSaldo dan dijaga pastikanSaldoWajar seperti mutasi manual.
     *
     * @param int $sen nilai total nota dalam sen; 0 = tidak ada uang keluar, tidak ada mutasi yang dicatat
     * @throws Exception bila akun bukan milik toko atau saldo tidak cukup
     */
    public function catatKeluarPembelian(int $tokoId, int $akunId, int $sen, int $transaksiBahanBakuId, string $keterangan): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new Exception('Mutasi pembelian hanya dapat dicatat di dalam transaksi database.');
        }

        if ($sen <= 0) {
            return;
        }

        if ($sen > self::MAKS_SEN) {
            throw new Exception('Nominal terlalu besar.');
        }

        $akun = $this->akun->cari($akunId, $tokoId, true);

        if (!$akun) {
            throw new Exception('Akun pembayaran tidak ditemukan pada toko ini.');
        }

        $sebelum = self::kesen($akun['saldo']);

        $this->pastikanSaldoWajar($akun['nama_akun'], $sebelum, -$sen);

        $this->pembelian->tambah($akunId, $transaksiBahanBakuId, self::dariSen($sen), $keterangan);
        $this->akun->ubahSaldo($akunId, $tokoId, self::dariSen(-$sen));
    }

    private function tambah(int $tokoId, int $akunId, string $jenis, int $sen, string $keterangan): string
    {
        $akun = $this->akun->cari($akunId, $tokoId, true);

        if (!$akun) {
            throw new Exception('Akun pembayaran tidak ditemukan pada toko ini.');
        }

        $efek = $jenis === 'masuk' ? $sen : -$sen;
        $sebelum = self::kesen($akun['saldo']);

        $this->pastikanSaldoWajar($akun['nama_akun'], $sebelum, $efek);

        $this->mutasi->tambah(
            $tokoId,
            $akunId,
            self::dariSen($jenis === 'masuk' ? $sen : 0),
            self::dariSen($jenis === 'keluar' ? $sen : 0),
            $keterangan
        );
        $this->akun->ubahSaldo($akunId, $tokoId, self::dariSen($efek));

        return 'Mutasi kas dicatat. Saldo ' . $akun['nama_akun'] . ' sekarang ' . self::rupiah($sebelum + $efek) . '.';
    }

    private function ubah(int $tokoId, int $id, int $akunBaruId, string $jenis, int $sen, string $keterangan): string
    {
        $lama = $this->mutasi->cari($id, $tokoId, true);

        if (!$lama) {
            throw new Exception('Data mutasi tidak ditemukan.');
        }

        if ($lama['transaksi_id'] !== null) {
            throw new Exception('Mutasi yang berasal dari transaksi penjualan tidak dapat diedit.');
        }

        if (!empty($lama['pelunasan_id'])) {
            throw new Exception('Mutasi yang berasal dari tagihan (hutang / piutang / biaya) tidak dapat diedit di sini. Ubah lewat halaman Tagihan.');
        }

        $akunLamaId = (int)$lama['akun_pembayaran_id'];

        // Kunci kedua akun dalam urutan id yang sama untuk semua pemanggil (mencegah kunci buntu).
        $urut = array_values(array_unique([$akunLamaId, $akunBaruId]));
        sort($urut);

        $akunBaris = [];

        foreach ($urut as $aid) {
            $baris = $this->akun->cari($aid, $tokoId, true);

            if (!$baris) {
                throw new Exception(
                    $aid === $akunBaruId
                        ? 'Akun pembayaran tidak ditemukan pada toko ini.'
                        : 'Akun asal mutasi ini tidak ditemukan.'
                );
            }

            $akunBaris[$aid] = $baris;
        }

        $efekLama = self::kesen($lama['nominal_masuk']) - self::kesen($lama['nominal_keluar']);
        $efekBaru = $jenis === 'masuk' ? $sen : -$sen;

        // Selisih bersih per akun: efek lama dibalik di akun lama, efek baru diterapkan di akun baru.
        $selisih = [$akunLamaId => -$efekLama];
        $selisih[$akunBaruId] = ($selisih[$akunBaruId] ?? 0) + $efekBaru;

        $hasil = [];

        foreach ($selisih as $aid => $d) {
            $sebelum = self::kesen($akunBaris[$aid]['saldo']);

            $this->pastikanSaldoWajar($akunBaris[$aid]['nama_akun'], $sebelum, $d);

            $hasil[$aid] = $sebelum + $d;
        }

        $this->mutasi->perbarui(
            $id,
            $tokoId,
            $akunBaruId,
            self::dariSen($jenis === 'masuk' ? $sen : 0),
            self::dariSen($jenis === 'keluar' ? $sen : 0),
            $keterangan
        );

        foreach ($selisih as $aid => $d) {
            $this->akun->ubahSaldo($aid, $tokoId, self::dariSen($d));
        }

        $ringkas = [];

        foreach ($hasil as $aid => $saldoBaru) {
            $ringkas[] = $akunBaris[$aid]['nama_akun'] . ' ' . self::rupiah($saldoBaru);
        }

        return 'Mutasi kas diperbarui. Saldo sekarang: ' . implode('; ', $ringkas) . '.';
    }

    /**
     * Tolak perubahan yang menurunkan saldo sampai negatif atau menaikkannya melewati batas kolom.
     * Perubahan yang justru memperbaiki saldo negatif (selisih positif) tidak ditolak.
     */
    private function pastikanSaldoWajar(string $namaAkun, int $saldoSen, int $selisihSen): void
    {
        $sesudah = $saldoSen + $selisihSen;

        if ($selisihSen < 0 && $sesudah < 0) {
            throw new Exception(
                'Perubahan ini membuat saldo ' . $namaAkun . ' menjadi negatif (saldo saat ini '
                . self::rupiah($saldoSen) . '). Perbarui saldo di Akun Pembayaran bila saldo sebenarnya berbeda.'
            );
        }

        if ($selisihSen > 0 && $sesudah > self::MAKS_SEN) {
            throw new Exception('Saldo ' . $namaAkun . ' akan melebihi batas yang dapat disimpan.');
        }
    }

    /* ------------------------------------------------------------------
       Bantuan hitung (sen = bilangan bulat; 1 rupiah = 100 sen)
       ------------------------------------------------------------------ */

    /** Nilai dari database / angka ("1234.50") -> sen. */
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

    /** Sen -> teks desimal untuk database, mis. 4500050 -> "45000.50", -7550 -> "-75.50". */
    private static function dariSen(int $sen): string
    {
        $mutlak = abs($sen);

        return ($sen < 0 ? '-' : '') . intdiv($mutlak, 100) . '.' . str_pad((string)($mutlak % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Sen -> "Rp 1.250.000" (dua desimal hanya bila ada sen). */
    private static function rupiah(int $sen): string
    {
        return 'Rp ' . number_format($sen / 100, $sen % 100 === 0 ? 0 : 2, ',', '.');
    }

    private static function panjang(string $teks): int
    {
        return function_exists('mb_strlen') ? mb_strlen($teks) : strlen($teks);
    }
}
