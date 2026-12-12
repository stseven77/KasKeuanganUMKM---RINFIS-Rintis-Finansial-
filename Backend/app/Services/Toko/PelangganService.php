<?php

namespace App\Services\Toko;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Repositories\Toko\PelangganRepository;
use App\Services\Autentifikasi\NomorTelepon;

/**
 * Pelanggan sebagai entitas tersendiri per toko (normalisasi 10-12-2026). Semua pesanan, antrian, dan transaksi
 * merujuk ke pelanggan.id; nama dan nomor telepon dibaca dari sini, bukan disalin ke pemesanan.
 *
 * Aturan (SPEC bagian 2, K1-K4):
 *  - K1 nomor telepon dinormalisasi (NomorTelepon::pokok -> '0' + pokok); kosong = tanpa nomor.
 *  - K2 satu nomor = satu pelanggan per toko. cariAtauBuat TIDAK menimpa nama yang sudah tersimpan.
 *  - K3 member: kode unik 'M' + 7 karakter (tanpa 0, O, 1, I, L); wajib punya nomor telepon.
 *  - K4 poin: hanya member; floor(total / RUPIAH_PER_POIN) saat dibayar; pembatalan mengurangi, tidak di bawah 0.
 *
 * Pemanggil yang mengubah data di dalam transaksi database (mis. PembayaranService) boleh membungkusnya sendiri;
 * metode di sini membuka transaksi hanya bila belum ada yang terbuka.
 */
class PelangganService
{
    /** K4: satu poin setiap kelipatan Rp 10.000 belanja. Bisa diubah tanpa mengubah struktur data. */
    public const RUPIAH_PER_POIN = 10000;

    /** Huruf besar dan angka tanpa 0, O, 1, I, L (menghindari salah baca saat dicetak / dibacakan). */
    private const KARAKTER_KODE = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const PANJANG_KODE_ACAK = 7;
    private const MAKS_COBA_KODE = 20;

    public const MAKS_NAMA = 255;
    public const MAKS_TELEPON = 20;

    private PDO $pdo;
    private PelangganRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new PelangganRepository($pdo);
    }

    /* ================================================================
       NORMALISASI (K1, K2)
       ================================================================ */

    /**
     * K1: nomor seluler Indonesia disimpan sebagai '0' + pokok (mis. "081234567890"). Bila bukan nomor seluler
     * yang dikenali, dipakai digit saja dari isian (minimal 3 digit). Isian kosong = null (tidak wajib).
     *
     * @throws Exception isian tidak kosong tetapi kurang dari 3 digit atau terlalu panjang
     */
    public static function normalisasiTelepon(?string $masukan): ?string
    {
        $teks = trim((string)$masukan);

        if ($teks === '') {
            return null;
        }

        $pokok = NomorTelepon::pokok($teks);

        if ($pokok !== null) {
            return '0' . $pokok;
        }

        $digit = preg_replace('/\D+/', '', $teks) ?? '';

        if (strlen($digit) < 3) {
            throw new Exception('Nomor telepon tidak valid (minimal 3 angka).');
        }

        if (strlen($digit) > self::MAKS_TELEPON) {
            throw new Exception('Nomor telepon terlalu panjang.');
        }

        return $digit;
    }

    /** Nama dipangkas dan dibatasi 255 karakter; kosong -> "Pelanggan". */
    public static function normalisasiNama(string $nama): string
    {
        $nama = trim($nama);
        $nama = function_exists('mb_substr') ? mb_substr($nama, 0, self::MAKS_NAMA) : substr($nama, 0, self::MAKS_NAMA);

        return $nama !== '' ? $nama : 'Pelanggan';
    }

    /* ================================================================
       PENCARIAN & PEMBUATAN (K2)
       ================================================================ */

    /** Satu pelanggan milik toko (null bila bukan milik toko itu). $kunci = FOR UPDATE. */
    public function ambil(int $tokoId, int $id, bool $kunci = false): ?array
    {
        $r = $this->repo->cari($id, $tokoId, $kunci);

        return $r ? self::bentuk($r, false) : null;
    }

    /**
     * Cari pelanggan lewat nomor telepon, atau buat pelanggan 'umum' baru. Satu pintu untuk kasir dan pesan publik.
     *
     * - Ada telepon dan sudah terdaftar: kembalikan yang ada. Nama tersimpan TIDAK ditimpa oleh $nama.
     * - Ada telepon, belum terdaftar: buat baru. Bila INSERT kena duplikat (SQLSTATE 23000, balapan dengan
     *   permintaan lain), cari ulang dan kembalikan yang sudah dibuat pihak lain.
     * - Tanpa telepon: selalu pelanggan 'umum' baru.
     *
     * @return array{id:int, jenis:string, nama:string, nomor_telepon:?string, kode_member:?string, poin:int, baru:bool}
     * @throws Exception nomor telepon tidak valid
     */
    public function cariAtauBuat(int $tokoId, string $nama, ?string $telepon): array
    {
        $nama = self::normalisasiNama($nama);
        $tel = self::normalisasiTelepon($telepon);

        if ($tel === null) {
            $id = $this->repo->tambahUmum($tokoId, $nama, null);

            return self::bentukBaru($id, $nama, null);
        }

        $ada = $this->repo->cariByTelepon($tokoId, $tel);

        if ($ada) {
            return self::bentuk($ada, false);
        }

        try {
            $id = $this->repo->tambahUmum($tokoId, $nama, $tel);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            $ada = $this->repo->cariByTelepon($tokoId, $tel);

            if (!$ada) {
                throw $e;
            }

            return self::bentuk($ada, false);
        }

        return self::bentukBaru($id, $nama, $tel);
    }

    /**
     * Pencarian cepat untuk kasir (tanpa membuat apa pun): status nomor telepon.
     * Null bila isian kosong. Hasil selalu berisi kunci 'ada'; bila belum terdaftar, 'nomor_telepon' berisi nomor ternormalisasi.
     *
     * @return array{ada:bool, id:?int, jenis:?string, nama:?string, nomor_telepon:?string, kode_member:?string, poin:int}|null
     * @throws Exception nomor telepon tidak valid
     */
    public function cekTelepon(int $tokoId, string $masukan): ?array
    {
        $tel = self::normalisasiTelepon($masukan);

        if ($tel === null) {
            return null;
        }

        $ada = $this->repo->cariByTelepon($tokoId, $tel);

        if (!$ada) {
            return ['ada' => false, 'id' => null, 'jenis' => null, 'nama' => null, 'nomor_telepon' => $tel, 'kode_member' => null, 'poin' => 0];
        }

        return ['ada' => true] + self::bentuk($ada, false);
    }

    /* ================================================================
       MEMBER (K3)
       ================================================================ */

    /**
     * Jadikan pelanggan 'umum' sebagai member. Wajib punya nomor telepon (member dikenali dari nomor).
     * Kode dibuat acak 'M' + 7 karakter, dicek unik; bila bentrok diulang.
     *
     * @return string kode member
     * @throws Exception pelanggan tidak ditemukan / sudah member / tidak punya telepon / gagal membuat kode
     */
    public function jadikanMember(int $tokoId, int $pelangganId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $pelangganId) {
            $p = $this->repo->cari($pelangganId, $tokoId, true);

            if (!$p) {
                throw new Exception('Pelanggan tidak ditemukan.');
            }

            if ($p['jenis'] === 'member') {
                throw new Exception('Pelanggan ini sudah menjadi member (kode ' . $p['kode_member'] . ').');
            }

            if ($p['nomor_telepon'] === null || $p['nomor_telepon'] === '') {
                throw new Exception('Member wajib punya nomor telepon. Isi nomor telepon pelanggan dulu.');
            }

            for ($i = 0; $i < self::MAKS_COBA_KODE; $i++) {
                $kode = self::kodeMemberAcak();

                if ($this->repo->kodeMemberAda($kode)) {
                    continue;
                }

                try {
                    if ($this->repo->jadikanMember($pelangganId, $tokoId, $kode) === 1) {
                        return $kode;
                    }
                } catch (PDOException $e) {
                    // Kode diambil pihak lain tepat sebelum UPDATE: coba kode berikutnya.
                    if ($e->getCode() !== '23000') {
                        throw $e;
                    }
                }
            }

            throw new Exception('Gagal membuat kode member. Coba lagi.');
        });
    }

    /* ================================================================
       POIN (K4)
       ================================================================ */

    /** K4: poin dari total belanja (dibulatkan ke bawah). */
    public static function poinDari(float $totalBelanja): int
    {
        return $totalBelanja <= 0 ? 0 : (int)floor($totalBelanja / self::RUPIAH_PER_POIN);
    }

    /**
     * Tambah poin saat pesanan DIBAYAR. Hanya member yang mendapat poin. Dipanggil sekali per pembayaran
     * (PembayaranService::catatBayar, yang hanya jalan bila belum ada transaksi).
     *
     * @return int poin yang benar-benar ditambahkan (0 bila bukan member atau belanja di bawah satu poin)
     */
    public function tambahPoinBayar(int $tokoId, int $pelangganId, float $totalBelanja): int
    {
        $poin = self::poinDari($totalBelanja);

        if ($poin <= 0) {
            return 0;
        }

        return $this->repo->tambahPoin($pelangganId, $tokoId, $poin) === 1 ? $poin : 0;
    }

    /** Tukar poin (07-12-2026): poin member dipakai saat pembayaran. Syarat (member dan poin cukup) diperiksa pemanggil. */
    public function pakaiPoin(int $tokoId, int $pelangganId, int $poin): void
    {
        if ($poin > 0) {
            $this->repo->kurangiPoin($pelangganId, $tokoId, $poin);
        }
    }

    /** Pembatalan pesanan yang memakai tukar poin: poin dikembalikan ke member. */
    public function kembalikanPoin(int $tokoId, int $pelangganId, int $poin): void
    {
        if ($poin > 0) {
            $this->repo->tambahPoin($pelangganId, $tokoId, $poin);
        }
    }

    /**
     * Kurangi poin saat pesanan LUNAS dibatalkan (ada mutasi pembalik). Dipanggil sekali per pembatalan oleh
     * PemesananService::batalkan (yang hanya jalan bila status belum batal). Tidak pernah di bawah 0 (dibatasi di SQL).
     *
     * @return int poin yang diminta untuk dikurangi (jumlah yang sebenarnya dibatasi 0 di database)
     */
    public function kurangiPoinBatal(int $tokoId, int $pelangganId, float $totalBelanja): int
    {
        $poin = self::poinDari($totalBelanja);

        if ($poin <= 0) {
            return 0;
        }

        $this->repo->kurangiPoin($pelangganId, $tokoId, $poin);

        return $poin;
    }

    /* ================================================================
       UTIL
       ================================================================ */

    private static function kodeMemberAcak(): string
    {
        $karakter = self::KARAKTER_KODE;
        $kode = 'M';

        for ($i = 0; $i < self::PANJANG_KODE_ACAK; $i++) {
            $kode .= $karakter[random_int(0, strlen($karakter) - 1)];
        }

        return $kode;
    }

    /** @return array{id:int, jenis:string, nama:string, nomor_telepon:?string, kode_member:?string, poin:int, baru:bool} */
    private static function bentuk(array $r, bool $baru): array
    {
        return [
            'id' => (int)$r['id'],
            'jenis' => (string)$r['jenis'],
            'nama' => (string)$r['nama'],
            'nomor_telepon' => $r['nomor_telepon'] !== null ? (string)$r['nomor_telepon'] : null,
            'kode_member' => $r['kode_member'] !== null ? (string)$r['kode_member'] : null,
            'poin' => (int)$r['poin'],
            'baru' => $baru
        ];
    }

    private static function bentukBaru(int $id, string $nama, ?string $telepon): array
    {
        return [
            'id' => $id,
            'jenis' => 'umum',
            'nama' => $nama,
            'nomor_telepon' => $telepon,
            'kode_member' => null,
            'poin' => 0,
            'baru' => true
        ];
    }

    /** Jalankan $kerja di dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
    private function denganTransaksi(callable $kerja)
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $hasil = $kerja();

            if ($sendiri) {
                $this->pdo->commit();
            }

            return $hasil;
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
