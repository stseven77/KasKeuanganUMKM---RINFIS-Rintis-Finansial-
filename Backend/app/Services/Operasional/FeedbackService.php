<?php

namespace App\Services\Operasional;

use Exception;
use PDO;
use Throwable;
use App\Repositories\Operasional\FeedbackRepository;
use App\Repositories\Transaksi\PemesananRepository;
use App\Repositories\Transaksi\TransaksiRepository;

/**
 * Feedback pelanggan: bintang 1-5 (kolom feedback_pelanggan_usaha.bintang, tinyint) + komentar opsional.
 *
 * SYARAT BISA DINILAI (diperbarui 09-11-2026): pesanan harus SELESAI dan LUNAS (sudah ada transaksi), tidak batal.
 * Siapa yang menilai ditentukan asal pesanan:
 *   - pesanan KASIR     -> kasir yang mencatat, di halaman Kasir (jendela "Pembayaran Berhasil" bila pesanan sudah
 *                          selesai saat dibayar = bayar nanti; atau dari daftar "Lunas, Menunggu Dipanggil" bila
 *                          dibayar di depan lalu selesai belakangan). Aksi: kirimDariKasir / lewatiDariKasir.
 *   - pesanan QR ORDER  -> pelanggan sendiri, di halaman pesan_makanan (kode lacak 32 heksa); TIDAK dari Kasir.
 *                          Aksi: kirimDariPelanggan.
 * Pesanan yang tak bisa / tak perlu dinilai ditutup dengan "tidak ada rating": kasir -> lewatiDariKasir mencatat
 * riwayat_pemesanan aksi rating_dilewati (tanpa migrasi; sekaligus jejak siapa yang melewati); pelanggan -> cukup
 * menyembunyikan formulir di perangkatnya.
 *
 * Aturan bersama: bintang wajib 1-5; komentar opsional (maks 1000 karakter); satu pesanan hanya dinilai SEKALI
 * (ulasan_pelanggan.pemesanan_id unik; di sini baris pemesanan dikunci FOR UPDATE di dalam transaksi database, lalu dicek sebelum INSERT
 * supaya pesannya ramah). toko / pelanggan / transaksi selalu diturunkan dari pesanannya di database, tidak dari kiriman.
 */
class FeedbackService
{
    public const MAKS_KOMENTAR = 1000;

    private PDO $pdo;
    private FeedbackRepository $repo;
    private PemesananRepository $pemesanan;
    private TransaksiRepository $transaksi;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new FeedbackRepository($pdo);
        $this->pemesanan = new PemesananRepository($pdo);
        $this->transaksi = new TransaksiRepository($pdo);
    }

    /* ================================================================
       KIRIM
       ================================================================ */

    /**
     * Kasir mencatat penilaian pesanan KASIR yang sudah selesai dan lunas. Salah satu dari $invoice (dari struk) atau
     * $pemesananId (pesanan yang baru dibayar dari daftar).
     *
     * @return string pesan sukses
     */
    public function kirimDariKasir(int $tokoId, string $invoice, int $pemesananId, int $bintang, string $komentar): string
    {
        $bintang = self::cekBintang($bintang);
        $komentar = self::bersihkanKomentar($komentar);

        $this->denganTransaksi(function () use ($tokoId, $invoice, $pemesananId, $bintang, $komentar) {
            [$p, $trx] = $this->pesananKasirUntukDinilai($tokoId, $invoice, $pemesananId);

            $this->simpanSekali((int)$p['id'], $bintang, $komentar);
        });

        return 'Terima kasih! Penilaian pelanggan tersimpan.';
    }

    /**
     * Kasir menutup rating sebuah pesanan KASIR ("Tidak ada rating"): pelanggan tak mau / tak bisa menilai. Dicatat di
     * riwayat_pemesanan supaya pesanan itu hilang dari daftar menunggu rating; tidak menambah baris feedback.
     * Boleh kapan saja selama pesanan lunas / belum dinilai (tidak harus sudah selesai).
     */
    public function lewatiDariKasir(int $tokoId, ?int $userId, string $invoice, int $pemesananId): string
    {
        $this->denganTransaksi(function () use ($tokoId, $userId, $invoice, $pemesananId) {
            $invoice = trim($invoice);

            if ($invoice !== '') {
                $trx = $this->repo->cariTransaksiByInvoice($tokoId, $invoice);

                if (!$trx || (int)($trx['pemesanan_id'] ?? 0) <= 0) {
                    throw new Exception('Transaksi tidak ditemukan.');
                }

                $pemesananId = (int)$trx['pemesanan_id'];
            }

            if ($pemesananId <= 0) {
                throw new Exception('Pesanan tidak ditemukan.');
            }

            $p = $this->pemesanan->cari($pemesananId, $tokoId, true);

            if (!$p) {
                throw new Exception('Pesanan tidak ditemukan.');
            }

            if ($p['sumber_pesanan'] !== 'kasir') {
                throw new Exception('Rating pesanan QR Order diberikan pelanggan sendiri di halaman pesan, bukan dari Kasir.');
            }

            if ($this->repo->cariUntuk($pemesananId) !== null || $this->repo->sudahDilewati($pemesananId)) {
                return; // sudah dinilai / sudah ditutup: tidak ada yang perlu dilakukan
            }

            $this->pemesanan->catatRiwayat(
                $pemesananId,
                'rating_dilewati',
                $p['status_pesanan'],
                $p['status_pesanan'],
                'Kasir: tidak ada rating untuk pesanan ini',
                $userId
            );
        });

        return 'Ditutup tanpa rating.';
    }

    /**
     * Pelanggan (tanpa login) menilai pesanan QR Order miliknya lewat kode lacak. Hanya setelah pesanan SELESAI dan LUNAS.
     *
     * @return array{bintang:int, komentar:?string} yang tersimpan
     */
    public function kirimDariPelanggan(string $kode, int $bintang, string $komentar): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $kode)) {
            throw new Exception('Kode pesanan tidak valid.');
        }

        $bintang = self::cekBintang($bintang);
        $komentar = self::bersihkanKomentar($komentar);

        $this->denganTransaksi(function () use ($kode, $bintang, $komentar) {
            $awal = $this->pemesanan->cariByKode($kode);

            if (!$awal) {
                throw new Exception('Pesanan tidak ditemukan.');
            }

            $tokoId = (int)$awal['toko_id'];
            $p = $this->pemesanan->cari((int)$awal['id'], $tokoId, true);

            if (!$p) {
                throw new Exception('Pesanan tidak ditemukan.');
            }

            if ($p['sumber_pesanan'] !== 'qr_order') {
                throw new Exception('Pesanan ini dinilai oleh kasir, bukan dari halaman pesan.');
            }

            $trx = $this->transaksi->byPemesanan((int)$p['id']);

            self::cekSelesaiLunas($p, (bool)$trx);

            $this->simpanSekali((int)$p['id'], $bintang, $komentar);
        });

        return ['bintang' => $bintang, 'komentar' => $komentar];
    }

    /**
     * Daftar kasir "Lunas, Menunggu Dipanggil": pesanan kasir lunas yang belum dinilai / ditutup.
     *
     * @return array{daftar: array, siap: int} siap = yang sudah selesai (bisa dinilai sekarang)
     */
    public function daftarMenungguRating(int $tokoId): array
    {
        $daftar = [];
        $siap = 0;

        foreach ($this->repo->daftarMenungguRating($tokoId) as $r) {
            $selesai = $r['status_pesanan'] === 'selesai';
            $siap += $selesai ? 1 : 0;

            $daftar[] = [
                'id' => (int)$r['id'],
                'antrian' => (int)$r['nomor_antrian'],
                'nama' => (string)$r['nama_pelanggan'],
                'status' => (string)$r['status_pesanan'],
                'tanggal' => (string)$r['tanggal'],
                'selesai_pada' => $r['selesai_pada'] ?? null,
                'invoice' => (string)$r['nomor_invoice'],
                'total' => (float)$r['total_belanja'],
                'siap' => $selesai
            ];
        }

        return ['daftar' => $daftar, 'siap' => $siap];
    }

    /** Feedback yang sudah dikirim untuk pesanan berkode lacak ini (halaman pelanggan); null bila belum. */
    public function ringkasByKode(string $kode): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $kode)) {
            return null;
        }

        $r = $this->repo->cariByKodeLacak($kode);

        return $r ? ['bintang' => (int)$r['bintang'], 'komentar' => $r['komentar'] !== null ? (string)$r['komentar'] : null] : null;
    }

    /* ================================================================
       BACA (halaman owner: operasional/feedback.php)
       ================================================================ */

    /**
     * Satu halaman feedback toko + ringkasan seluruh feedback toko itu.
     *
     * @param array $filter q, bintang
     */
    public function halaman(int $tokoId, array $filter, int $halaman, int $perHalaman): array
    {
        $halaman = max(1, $halaman);
        $hasil = $this->repo->daftar($tokoId, $filter, $halaman, $perHalaman);
        $jumlahHalaman = max(1, (int)ceil($hasil['total'] / max(1, $perHalaman)));

        // Nomor halaman melewati ujung (mis. filter berubah): ambil halaman terakhir yang ada.
        if ($halaman > $jumlahHalaman) {
            $halaman = $jumlahHalaman;
            $hasil = $this->repo->daftar($tokoId, $filter, $halaman, $perHalaman);
        }

        return [
            'baris' => $hasil['baris'],
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'jumlah_halaman' => $jumlahHalaman,
            'per_halaman' => $perHalaman,
            'ringkasan' => $this->ringkasan($tokoId)
        ];
    }

    /**
     * @return array{total:int, rata:float, per_bintang:array<int,int>, dengan_komentar:int}
     */
    public function ringkasan(int $tokoId): array
    {
        return $this->susunRingkasan($this->repo->ringkasan($tokoId));
    }

    /**
     * Satu halaman feedback GABUNGAN beberapa toko (halaman Multi Cabang) + ringkasannya.
     * $tokoIds harus sudah divalidasi milik owner yang login oleh pemanggil.
     *
     * @param int[] $tokoIds
     * @param array $filter q, bintang
     */
    public function halamanSemuaToko(array $tokoIds, array $filter, int $halaman, int $perHalaman): array
    {
        $halaman = max(1, $halaman);
        $hasil = $this->repo->daftarSemuaToko($tokoIds, $filter, $halaman, $perHalaman);
        $jumlahHalaman = max(1, (int)ceil($hasil['total'] / max(1, $perHalaman)));

        if ($halaman > $jumlahHalaman) {
            $halaman = $jumlahHalaman;
            $hasil = $this->repo->daftarSemuaToko($tokoIds, $filter, $halaman, $perHalaman);
        }

        return [
            'baris' => $hasil['baris'],
            'total' => $hasil['total'],
            'halaman' => $halaman,
            'jumlah_halaman' => $jumlahHalaman,
            'per_halaman' => $perHalaman,
            'ringkasan' => $this->susunRingkasan($this->repo->ringkasanSemuaToko($tokoIds))
        ];
    }

    /**
     * Rata-rata dan jumlah feedback tiap toko, untuk tabel perbandingan cabang.
     *
     * @param int[] $tokoIds
     * @return array<int, array{total: int, rata: float, rendah: int}>
     */
    public function perToko(array $tokoIds): array
    {
        return $this->repo->ringkasanPerToko($tokoIds);
    }

    /**
     * @param array{per_bintang: array<int,int>, dengan_komentar: int} $r
     * @return array{total:int, rata:float, per_bintang:array<int,int>, dengan_komentar:int}
     */
    private function susunRingkasan(array $r): array
    {
        $total = array_sum($r['per_bintang']);
        $jumlahBintang = 0;

        foreach ($r['per_bintang'] as $bintang => $n) {
            $jumlahBintang += $bintang * $n;
        }

        return [
            'total' => $total,
            'rata' => $total > 0 ? $jumlahBintang / $total : 0.0,
            'per_bintang' => $r['per_bintang'],
            'dengan_komentar' => $r['dengan_komentar']
        ];
    }

    /* ================================================================
       INTERNAL
       ================================================================ */

    /**
     * Pesanan KASIR yang boleh dinilai kasir sekarang (dikunci FOR UPDATE): selesai + lunas + belum dinilai.
     * Dikenali dari invoice (struk) atau id pesanan; toko selalu dipaksa sama dengan toko aktif kasir.
     *
     * @return array{0: array, 1: array} [baris pemesanan, baris transaksi]
     */
    private function pesananKasirUntukDinilai(int $tokoId, string $invoice, int $pemesananId): array
    {
        $invoice = trim($invoice);

        if ($invoice !== '') {
            $t = $this->repo->cariTransaksiByInvoice($tokoId, $invoice);

            if (!$t) {
                throw new Exception('Transaksi tidak ditemukan.');
            }

            $pemesananId = (int)($t['pemesanan_id'] ?? 0);
        }

        if ($pemesananId <= 0) {
            throw new Exception('Pesanan tidak ditemukan.');
        }

        // Kunci baris pesanan: dua kiriman bersamaan untuk pesanan yang sama diurutkan, bukan dobel.
        $p = $this->pemesanan->cari($pemesananId, $tokoId, true);

        if (!$p) {
            throw new Exception('Pesanan tidak ditemukan.');
        }

        if ($p['sumber_pesanan'] !== 'kasir') {
            throw new Exception('Rating pesanan QR Order diberikan pelanggan sendiri di halaman pesan, bukan dari Kasir.');
        }

        $trx = $this->transaksi->byPemesanan($pemesananId);

        self::cekSelesaiLunas($p, (bool)$trx);

        return [$p, $trx];
    }

    /** Syarat bersama: tidak batal, sudah selesai, sudah lunas. */
    private static function cekSelesaiLunas(array $pemesanan, bool $lunas): void
    {
        if ($pemesanan['status_pesanan'] === 'batal') {
            throw new Exception('Pesanan yang dibatalkan tidak dapat dinilai.');
        }

        if ($pemesanan['status_pesanan'] !== 'selesai') {
            throw new Exception('Penilaian bisa diberikan setelah pesanan selesai.');
        }

        if (!$lunas) {
            throw new Exception('Penilaian bisa diberikan setelah pesanan dibayar.');
        }
    }

    /** Cek belum dinilai, lalu simpan. Dipanggil di dalam transaksi database dengan baris pesanan terkunci. */
    private function simpanSekali(int $pemesananId, int $bintang, ?string $komentar): void
    {
        if ($this->repo->cariUntuk($pemesananId) !== null) {
            throw new Exception('Pesanan ini sudah dinilai. Terima kasih!');
        }

        if ($this->repo->tambah($pemesananId, $bintang, $komentar) <= 0) {
            throw new Exception('Gagal menyimpan penilaian.');
        }
    }

    private static function cekBintang(int $bintang): int
    {
        if ($bintang < 1 || $bintang > 5) {
            throw new Exception('Pilih jumlah bintang antara 1 sampai 5.');
        }

        return $bintang;
    }

    /** Komentar: dirapikan, dibatasi panjangnya; kosong -> null (kolom komentar boleh NULL). */
    private static function bersihkanKomentar(string $komentar): ?string
    {
        $komentar = str_replace(["\r\n", "\r"], "\n", $komentar);

        // Buang karakter kontrol (kecuali baris baru & tab); /u menolak teks bukan UTF-8 yang sah.
        $bersih = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $komentar);

        if ($bersih === null) {
            throw new Exception('Komentar mengandung karakter yang tidak valid.');
        }

        $bersih = trim($bersih);

        if ($bersih === '') {
            return null;
        }

        // mbstring bisa tidak aktif di hosting: tanpa itu panjang dihitung dalam byte (lebih ketat, tidak pernah lebih longgar).
        $panjang = function_exists('mb_strlen') ? mb_strlen($bersih, 'UTF-8') : strlen($bersih);

        if ($panjang > self::MAKS_KOMENTAR) {
            throw new Exception('Komentar terlalu panjang (maksimal ' . self::MAKS_KOMENTAR . ' karakter).');
        }

        return $bersih;
    }

    /** Jalankan $kerja di dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
    private function denganTransaksi(callable $kerja): void
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $kerja();

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
