<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Repositories\ProdukInventaris\ProdukRepository;
use App\Repositories\ProdukInventaris\KategoriRepository;
use App\Repositories\ProdukInventaris\BahanBakuRepository;
use App\Repositories\ProdukInventaris\ResepRepository;

/**
 * Aturan bisnis produk: tambah, edit, hapus, dan catat stok manual.
 *
 * Cara stok produk (kolom produk.mode_stok), dipilih PALING AWAL di form:
 *   catat_sendiri = CATAT MANUAL: tidak terhubung ke apa pun (tanpa bahan baku, tanpa resep).
 *                   Stok = angka produk.stok yang dicatat sendiri.
 *   otomatis      = OTOMATISASI: terhubung. Sejak 19-11-2026 hanya ada DUA pilihan (field pakai_resep):
 *                     'tidak' -> PRODUK JADI: menjual langsung SATU bahan baku apa pun (produk.bahan_baku_id);
 *                                bahan yang punya resep ikut dihitung stoknya (dibuat otomatis bila kurang)
 *                     'ya'    -> RESEP: beberapa bahan baku per porsi, dengan konversi satuan (tabel resep + resep_item)
 *
 * tangani() adalah satu-satunya pintu masuk: melempar Exception bila gagal (transaksi sudah
 * dibatalkan) dan mengembalikan pesan sukses bila berhasil. Redirect / JSON ditangani Controller.
 */
class ProdukService
{
    private PDO $pdo;
    private ProdukRepository $produk;
    private KategoriRepository $kategori;
    private BahanBakuRepository $bahan;
    private ResepRepository $resepRepo;
    private ResepService $resep;
    private FotoProdukService $foto;
    private StokService $stok;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->produk = new ProdukRepository($pdo);
        $this->kategori = new KategoriRepository($pdo);
        $this->bahan = new BahanBakuRepository($pdo);
        $this->resepRepo = new ResepRepository($pdo);
        $this->resep = new ResepService($pdo);
        $this->foto = new FotoProdukService();
        $this->stok = new StokService($pdo);
    }

    /**
     * Satuan jual produk: TEKS BEBAS sampai 50 karakter (pcs, botol, bungkus, gelas, piring, ...). Sebelum normalisasi 02-12-2026 hanya
     * piring / gelas / mangkok; kolom produk.satuan kini VARCHAR(50) agar toko kelontong bisa memakai satuannya sendiri. Kosong = 'piring'.
     */
    public static function bersihkanSatuan($satuan): string
    {
        $teks = preg_replace('/\s+/u', ' ', trim((string)$satuan)) ?? '';
        $teks = function_exists('mb_substr') ? mb_substr($teks, 0, 50, 'UTF-8') : substr($teks, 0, 50);

        return $teks === '' ? 'piring' : $teks;
    }

    /**
     * Jalankan satu aksi form produk.
     *
     * @param string $aksi  tambah_produk | edit_produk | hapus_produk | catat_stok_produk
     * @param array  $in    isi $_POST
     * @param array  $files isi $_FILES
     * @return string pesan sukses
     * @throws Exception bila aksi tidak dikenal atau aturan dilanggar
     */
    public function tangani(string $aksi, array $in, array $files): string
    {
        return match ($aksi) {
            'tambah_produk' => $this->tambah($in, $files),
            'edit_produk' => $this->edit($in, $files),
            'hapus_produk' => $this->hapus($in),
            'catat_stok_produk' => $this->catatStok($in),
            default => throw new Exception('Aksi tidak dikenali.')
        };
    }

    /**
     * @param array $in    isi $_POST
     * @param array $files isi $_FILES
     */
    private function tambah(array $in, array $files): string
    {
        $fotoBaru = null;

        try {
            $this->pdo->beginTransaction();

            $tokoId = (int)($in['toko_id'] ?? 0);
            $kategoriId = !empty($in['kategori_id']) ? (int)$in['kategori_id'] : null;
            $nama = trim($in['nama_produk'] ?? '');
            $harga = (float)($in['harga_jual'] ?? 0);
            $satuan = $in['satuan'] ?? 'piring';
            $deskripsi = trim($in['deskripsi'] ?? '');
            $manual = ($in['mode_stok'] ?? 'otomatis') === 'catat_sendiri';
            $jenis = $in['pakai_resep'] ?? 'tidak';

            if ($tokoId <= 0) {
                throw new Exception('Toko tidak valid.');
            }

            if ($nama === '') {
                throw new Exception('Nama produk wajib diisi.');
            }

            if ($harga < 0) {
                throw new Exception('Harga jual tidak valid.');
            }

            $satuan = self::bersihkanSatuan($satuan);

            if ($kategoriId !== null && !$this->kategori->milikToko($kategoriId, $tokoId)) {
                throw new Exception('Kategori tidak valid.');
            }

            $fotoBaru = $this->foto->simpan($files['foto_produk'] ?? null, 'Gagal mengupload foto produk.');

            $stokProduk = 0;
            $stokAwal = 0;
            $bahanBakuId = null;

            if ($manual) {
                // CATAT MANUAL: hanya angka stok, tanpa relasi apa pun.
                $stokAwal = max(0, (int)round((float)($in['stok_awal'] ?? 0)));
                $stokProduk = $stokAwal;
            } else {
                if (!in_array($jenis, ['tidak', 'ya'], true)) {
                    $jenis = 'tidak';
                }

                if ($jenis === 'tidak') {
                    $bahanBakuId = (int)($in['bahan_baku_id'] ?? 0);

                    if ($bahanBakuId <= 0) {
                        throw new Exception('Pilih bahan baku yang dijual untuk produk otomatis.');
                    }

                    $bj = $this->bahan->cariAktif($bahanBakuId, $tokoId);

                    if (!$bj) {
                        throw new Exception('Bahan baku yang dijual tidak valid atau tidak aktif.');
                    }

                    $stokProduk = (int)$bj['stok'];
                }
            }

            $produkId = $this->produk->tambah([
                'toko_id' => $tokoId,
                'kategori_id' => $kategoriId,
                'bahan_baku_id' => $bahanBakuId,
                'nama_produk' => $nama,
                'harga_jual' => $harga,
                'stok' => $stokProduk,
                'foto_produk' => $fotoBaru,
                'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                'satuan' => $satuan,
                'mode_stok' => $manual ? 'catat_sendiri' : 'otomatis'
            ]);

            if (!$manual) {
                $this->simpanRelasi($produkId, $tokoId, $jenis, $in);
            }

            $this->pdo->commit();

            return 'Produk berhasil ditambahkan.';
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->foto->hapus($fotoBaru);

            throw $e;
        }
    }

    private function edit(array $in, array $files): string
    {
        $fotoBaru = null;
        $fotoLama = null;

        try {
            $this->pdo->beginTransaction();

            $produkId = (int)($in['produk_id'] ?? 0);
            $tokoId = (int)($in['toko_id'] ?? 0);
            $kategoriId = !empty($in['kategori_id']) ? (int)$in['kategori_id'] : null;
            // K9: nama_produk dan harga_jual TIDAK pernah diubah setelah produk dibuat; kiriman untuk keduanya diabaikan.
            $satuan = $in['satuan'] ?? 'piring';
            $deskripsi = trim($in['deskripsi'] ?? '');
            // Field 'aktif' berupa <select> (nilai '1' / '0') yang SELALU terkirim, jadi nilainya yang dibaca,
            // bukan keberadaannya (isset selalu true -> produk tidak pernah bisa dinonaktifkan).
            $aktifKiriman = $in['aktif'] ?? null;
            $manual = ($in['mode_stok'] ?? 'otomatis') === 'catat_sendiri';
            $jenis = $in['pakai_resep'] ?? 'tidak';

            if ($produkId <= 0 || $tokoId <= 0) {
                throw new Exception('Data produk tidak valid.');
            }

            $satuan = self::bersihkanSatuan($satuan);

            $lama = $this->produk->cari($produkId, $tokoId, true);

            if (!$lama) {
                throw new Exception('Produk tidak ditemukan.');
            }

            // Tidak dikirim = status lama dipertahankan; dikirim = hanya '1' yang berarti aktif.
            $aktif = $aktifKiriman === null ? (int)$lama['aktif'] : ((string)$aktifKiriman === '1' ? 1 : 0);

            if ($kategoriId !== null && !$this->kategori->milikToko($kategoriId, $tokoId)) {
                throw new Exception('Kategori tidak valid.');
            }

            $fotoLama = $lama['foto_produk'];
            $fotoBaru = $this->foto->simpan($files['foto_produk'] ?? null, 'Gagal mengupload foto baru.');

            $bahanBakuId = null;
            $stokBaru = null;

            if ($manual) {
                // Pindah / tetap CATAT MANUAL: lepas semua relasi (bahan baku yang dijual dan resep).
                $dariOtomatis = ($lama['mode_stok'] ?? 'otomatis') !== 'catat_sendiri';

                if ($dariOtomatis) {
                    // Stok manual dimulai dari angka yang diisi (kosong = 0).
                    $stokBaru = max(0, (int)round((float)($in['stok_awal'] ?? 0)));
                }
            } else {
                if (!in_array($jenis, ['tidak', 'ya'], true)) {
                    $jenis = 'tidak';
                }

                if ($jenis === 'tidak') {
                    $bahanBakuId = (int)($in['bahan_baku_id'] ?? 0);

                    if ($bahanBakuId <= 0) {
                        throw new Exception('Pilih bahan baku yang dijual untuk produk otomatis.');
                    }

                    if (!$this->bahan->cariAktif($bahanBakuId, $tokoId)) {
                        throw new Exception('Bahan baku yang dijual tidak valid atau tidak aktif.');
                    }
                }
            }

            $this->produk->perbarui($produkId, $tokoId, [
                'kategori_id' => $kategoriId,
                'bahan_baku_id' => $bahanBakuId,
                'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                'satuan' => $satuan,
                'mode_stok' => $manual ? 'catat_sendiri' : 'otomatis',
                'aktif' => $aktif
            ], $fotoBaru, $stokBaru);

            // Relasi dibangun ulang: lepas semua, lalu pasang sesuai pilihan (manual = tidak ada).
            $this->resepRepo->hapusByTarget(ResepRepository::TARGET_PRODUK, $produkId);

            if (!$manual) {
                $this->simpanRelasi($produkId, $tokoId, $jenis, $in);
            }

            $this->pdo->commit();

            if ($fotoBaru !== null) {
                $this->foto->hapus($fotoLama);
            }

            return 'Produk berhasil diperbarui.';
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->foto->hapus($fotoBaru);

            throw $e;
        }
    }

    private function hapus(array $in): string
    {
        try {
            $this->pdo->beginTransaction();

            $produkId = (int)($in['produk_id'] ?? 0);
            $tokoId = (int)($in['toko_id'] ?? 0);

            if ($produkId <= 0 || $tokoId <= 0) {
                throw new Exception('Data produk tidak valid.');
            }

            $lama = $this->produk->cari($produkId, $tokoId, true);

            if (!$lama) {
                throw new Exception('Produk tidak ditemukan.');
            }

            $this->resepRepo->hapusByTarget(ResepRepository::TARGET_PRODUK, $produkId);
            $this->produk->hapus($produkId, $tokoId);

            $this->pdo->commit();

            $this->foto->hapus($lama['foto_produk']);

            return 'Produk berhasil dihapus.';
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Catat stok MANUAL produk: tambah (masuk), kurangi (keluar), atau atur ke jumlah tertentu.
     * Hanya untuk produk bermode catat manual; tercatat di riwayat stok.
     */
    private function catatStok(array $in): string
    {
        $hasil = $this->stok->catatStokProdukManual(
            (int)($in['toko_id'] ?? 0),
            (int)($in['produk_id'] ?? 0),
            (string)($in['jenis'] ?? ''),
            (float)($in['jumlah'] ?? 0),
            trim((string)($in['keterangan'] ?? ''))
        );

        return sprintf(
            'Stok %s dicatat: %d menjadi %d.',
            $hasil['nama'],
            $hasil['stok_lama'],
            $hasil['stok_baru']
        );
    }

    /**
     * Pasang relasi produk OTOMATIS sesuai pilihan: Produk Jadi sudah tersimpan di kolom produk
     * (bahan_baku_id), sedangkan Resep disimpan sebagai baris tabel resep + resep_item (target = produk ini).
     */
    private function simpanRelasi(int $produkId, int $tokoId, string $jenis, array $in): void
    {
        if ($jenis !== 'ya') {
            return;
        }

        $baris = $this->resep->siapkanBaris($tokoId, $in);

        if (!$baris) {
            throw new Exception('Resep minimal memiliki satu bahan.');
        }

        $this->resep->simpan($tokoId, ResepRepository::TARGET_PRODUK, $produkId, 1.0, $baris);
    }
}
