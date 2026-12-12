<?php

namespace App\Services\Transaksi;

use Exception;
use PDO;
use Throwable;
use App\Repositories\Transaksi\PemesananRepository;
use App\Repositories\Transaksi\TransaksiRepository;
use App\Services\ProdukInventaris\SatuanService;
use App\Services\ProdukInventaris\StokService;
use App\Services\Toko\PelangganService;

/**
 * Aturan bisnis pemesanan: buat, edit isi (kasir), proses (dapur, stok berkurang di sini),
 * selesai, batal, dan takaran bahan yang diedit dapur.
 *
 * Status pesanan: menunggu -> diproses -> selesai   (batal hanya dari menunggu)
 *   menunggu : stok BELUM berkurang, tetapi porsinya ditahan (ReservasiStokService)
 *   diproses : dapur menekan "Proses"; bahan baku dikurangi + riwayat_stok
 * Pembayaran terpisah (PembayaranService): pesanan "sudah dibayar" = punya baris transaksi.
 *
 * Setiap metode yang mengubah data membuka transaksi database bila belum ada dan mengunci baris
 * toko (PemesananRepository::kunciToko), sehingga pemeriksaan stok tidak bisa berjalan dobel.
 */
class PemesananService
{
    public const MAKS_BARIS = 50;
    public const MAKS_CATATAN = 500;

    private PDO $pdo;
    private PemesananRepository $repo;
    private TransaksiRepository $transaksi;
    private ReservasiStokService $reservasi;
    private DiskonService $diskon;
    private PelangganService $pelanggan;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new PemesananRepository($pdo);
        $this->transaksi = new TransaksiRepository($pdo);
        $this->reservasi = new ReservasiStokService($pdo);
        $this->diskon = new DiskonService($pdo);
        $this->pelanggan = new PelangganService($pdo);
    }

    /* ================================================================
       UTIL
       ================================================================ */

    /** Jalankan $kerja di dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
    public function denganTransaksi(callable $kerja)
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

    private static function potong(string $teks, int $maks): string
    {
        return function_exists('mb_substr') ? mb_substr($teks, 0, $maks) : substr($teks, 0, $maks);
    }

    /**
     * Rapikan baris pesanan dari browser: produk_id + jumlah wajib > 0, jumlah dibatasi $maksJumlah,
     * catatan dipotong 500 karakter, produk yang sama digabung (jumlah dijumlahkan).
     *
     * @return array<int, array{produk_id:int, jumlah:int, catatan_item:string}>
     * @throws Exception bila kosong atau terlalu banyak baris
     */
    public static function normalisasiItem($items, int $maksJumlah = 999): array
    {
        $gabung = [];

        foreach (is_array($items) ? $items : [] as $i) {
            if (!is_array($i)) {
                continue;
            }

            $pid = (int)($i['produk_id'] ?? 0);
            $jumlah = (int)($i['jumlah'] ?? 0);

            if ($pid <= 0 || $jumlah <= 0) {
                continue;
            }

            $catatan = self::potong(trim((string)($i['catatan_item'] ?? '')), self::MAKS_CATATAN);

            if (!isset($gabung[$pid])) {
                $gabung[$pid] = ['produk_id' => $pid, 'jumlah' => 0, 'catatan_item' => $catatan];
            } elseif ($gabung[$pid]['catatan_item'] === '') {
                $gabung[$pid]['catatan_item'] = $catatan;
            }

            $gabung[$pid]['jumlah'] = min($maksJumlah, $gabung[$pid]['jumlah'] + $jumlah);
        }

        if (!$gabung) {
            throw new Exception('Item pesanan kosong atau tidak valid.');
        }

        if (count($gabung) > self::MAKS_BARIS) {
            throw new Exception('Terlalu banyak jenis menu dalam satu pesanan (maksimal ' . self::MAKS_BARIS . ').');
        }

        return array_values($gabung);
    }

    private function ambilPesanan(int $tokoId, int $id, bool $kunci = true): array
    {
        $p = $this->repo->cari($id, $tokoId, $kunci);

        if (!$p) {
            throw new Exception('Pesanan tidak ditemukan.');
        }

        return $p;
    }

    /* ================================================================
       BUAT
       ================================================================ */

    /**
     * Buat pemesanan baru berstatus menunggu (stok belum berkurang, porsi ditahan).
     * $sumber: 'kasir' | 'qr_order'. Boleh dipanggil di dalam transaksi pemanggil (kasir bayar langsung).
     * $kodeLacak: kode pelacakan yang sudah dibagikan ke pelanggan (QR Order); null = dibuat acak.
     * $mejaId: meja tempat pelanggan duduk (QR meja / pilihan kasir); null = bawa pulang. Meja harus milik toko dan aktif.
     * $pelangganId: pelanggan (tabel pelanggan, normalisasi 10-12-2026) pemilik pesanan; harus milik toko. Nama dan
     *               telepon dibaca dari sana (K2 / K6), tidak disalin ke pemesanan.
     *
     * @return array{pemesanan_id:int, nomor_antrian:int, kode_lacak:string, total:float, nama:string, telepon:?string,
     *               items: array<int, array{produk_id:int, nama_produk:string, jumlah:int, harga_satuan:float, diskon:float, subtotal:float, catatan_item:string}>}
     * @throws Exception stok kurang / produk tidak valid / pelanggan tidak ditemukan
     */
    public function buat(int $tokoId, array $items, int $pelangganId, string $sumber, ?int $userId, ?string $kodeLacak = null, ?int $mejaId = null): array
    {
        if (!in_array($sumber, ['kasir', 'qr_order'], true)) {
            throw new Exception('Sumber pesanan tidak valid.');
        }

        return $this->denganTransaksi(function () use ($tokoId, $items, $pelangganId, $sumber, $userId, $kodeLacak, $mejaId) {
            if (!$this->repo->kunciToko($tokoId)) {
                throw new Exception('Toko tidak ditemukan.');
            }

            $pel = $this->pelanggan->ambil($tokoId, $pelangganId);

            if (!$pel) {
                throw new Exception('Pelanggan tidak ditemukan.');
            }

            if ($mejaId !== null && $mejaId > 0 && !$this->repo->mejaAktif($mejaId, $tokoId)) {
                throw new Exception('Meja tidak ditemukan atau sedang tidak aktif. Pindai ulang QR di meja atau pilih meja lain.');
            }

            $produk = $this->repo->produkAktif($tokoId, array_column($items, 'produk_id'));

            foreach ($items as $i) {
                if (!isset($produk[$i['produk_id']])) {
                    throw new Exception('Produk #' . $i['produk_id'] . ' tidak ditemukan atau tidak aktif.');
                }
            }

            $this->reservasi->pastikanCukup($tokoId, $items);

            $antrian = $this->repo->nomorAntrianBerikut($tokoId);
            $kode = ($kodeLacak !== null && preg_match('/^[a-f0-9]{32}$/', $kodeLacak)) ? $kodeLacak : bin2hex(random_bytes(16));
            $id = $this->repo->tambah($tokoId, $userId, $pelangganId, $sumber, $antrian, $kode, ($mejaId !== null && $mejaId > 0) ? $mejaId : null);

            if ($id <= 0) {
                throw new Exception('Gagal membuat pemesanan.');
            }

            // Diskon (23-11-2026): dihitung dari aturan yang berlaku SEKARANG terhadap seluruh isi pesanan; subtotal tiap baris
            // = jumlah x harga normal - potongan. Tanpa migrasi diskon / tanpa promo yang berlaku, semua potongan 0.
            $barisDiskon = [];

            foreach ($items as $k => $i) {
                $barisDiskon[] = [
                    'kunci' => $k,
                    'produk_id' => $i['produk_id'],
                    'jumlah' => $i['jumlah'],
                    'harga' => (float)$produk[$i['produk_id']]['harga_jual']
                ];
            }

            $diskon = $this->diskon->hitungBaris($tokoId, $barisDiskon);

            $total = 0.0;
            $hasil = [];

            $langsungSet = array_flip($this->repo->idProdukLangsung(array_column($items, 'produk_id')));

            foreach ($items as $k => $i) {
                $p = $produk[$i['produk_id']];
                $harga = (float)$p['harga_jual'];
                $potongan = (float)($diskon['baris'][$k]['nominal'] ?? 0.0);
                $subtotal = max(0.0, $harga * $i['jumlah'] - $potongan);
                $total += $subtotal;

                $detailId = $this->repo->tambahDetail(
                    $id,
                    $i['produk_id'],
                    (string)$p['nama_produk'],
                    $i['jumlah'],
                    $harga,
                    $i['catatan_item'] !== '' ? $i['catatan_item'] : null
                );

                if (isset($langsungSet[(int)$i['produk_id']])) {
                    $this->tandaiProdukLangsung($tokoId, $detailId, (int)$i['produk_id'], (int)$i['jumlah'], $sumber, $antrian);
                }

                if ($potongan > 0) {
                    $this->repo->setDiskonDetail($detailId, $diskon['baris'][$k]['diskon_id'], $potongan);
                }

                $hasil[] = [
                    'produk_id' => $i['produk_id'],
                    'nama_produk' => $p['nama_produk'],
                    'jumlah' => $i['jumlah'],
                    'harga_satuan' => $harga,
                    'diskon' => $potongan,
                    'subtotal' => $subtotal,
                    'catatan_item' => $i['catatan_item']
                ];
            }

            if ($total <= 0) {
                throw new Exception('Total pesanan tidak valid.');
            }

            // Pesanan yang isinya hanya produk langsung tidak punya pekerjaan dapur: langsung selesai.
            if ($langsungSet && !$this->adaItemDapur($id)) {
                $this->selaraskanStatus($tokoId, ['id' => $id, 'status_pesanan' => 'menunggu'], $userId);
            }

            $this->repo->catatRiwayat(
                $id,
                'dibuat',
                null,
                'menunggu',
                $sumber === 'qr_order' ? 'Pesanan masuk dari QR Order (pelanggan)' : 'Pesanan dibuat kasir',
                $userId
            );

            return [
                'pemesanan_id' => $id,
                'nomor_antrian' => $antrian,
                'kode_lacak' => $kode,
                'total' => $total,
                'nama' => $pel['nama'],
                'telepon' => $pel['nomor_telepon'],
                'items' => $hasil
            ];
        });
    }

    /* ================================================================
       EDIT ISI (kasir)
       ================================================================ */

    /**
     * Ubah isi pesanan yang BELUM DIBAYAR. Sejak 13-11-2026 aturannya per ITEM (baris detail), bukan per pesanan.
     *
     * Satu produk bisa terdiri dari beberapa baris. Baris yang sudah DIKERJAKAN dapur (status diproses / selesai, atau
     * stoknya sudah terpotong) TERKUNCI; baris yang masih menunggu BEBAS. Browser mengirim jumlah TOTAL per produk
     * dan server membaginya:
     *
     *   - total per produk tidak boleh di bawah jumlah baris terkunci (porsi yang sudah dikerjakan tidak bisa
     *     dikurangi atau dihapus, hanya bisa ditambah);
     *   - catatan produk yang punya baris terkunci tidak bisa diubah (tulis permintaan baru sebagai produk tambahan);
     *   - sisa (total - terkunci) ditaruh di SATU baris bebas: diperbarui bila ada, dibuat baru bila belum ada.
     *     Baris baru setelah pesanan mulai dikerjakan diberi tanda TAMBAHAN dan menunggu seperti item lain;
     *   - stok baris bebas belum berkurang (hanya ditahan), jadi dicek ulang terhadap stok tampil dengan porsi bebas
     *     pesanan ini dilepas dulu. Stok baru berkurang saat item itu DIPROSES dapur (prosesItem).
     *
     * Pesanan selesai / batal / sudah dibayar / sudah jadi piutang terkunci seluruhnya. Harga baris yang sudah ada
     * tetap harga saat pesanan dibuat; produk baru memakai harga jual sekarang.
     */
    public function perbaruiItem(int $tokoId, int $pemesananId, array $items, ?int $userId): array
    {
        return $this->denganTransaksi(function () use ($tokoId, $pemesananId, $items, $userId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);
            $status = (string)$p['status_pesanan'];

            if ($status === 'selesai') {
                throw new Exception('Pesanan sudah selesai, isinya tidak dapat diubah lagi.');
            }

            if ($status === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            if ($this->transaksi->byPemesanan($pemesananId, true)) {
                throw new Exception('Pesanan sudah dibayar, isinya tidak dapat diubah. Batalkan lalu buat ulang, atau buat pesanan baru untuk tambahannya.');
            }

            if ($this->repo->piutangByPemesanan($pemesananId, true)) {
                throw new Exception('Pesanan ini sudah dicatat sebagai piutang, isinya tidak dapat diubah lagi. Buat pesanan baru untuk tambahannya.');
            }

            // Kelompokkan baris per produk: terkunci (sudah dikerjakan) vs bebas (masih menunggu).
            $perProduk = [];
            $adaTerkunci = false;

            foreach ($this->repo->daftarDetail($pemesananId, true) as $d) {
                // Produk langsung berstatus selesai sejak dibuat, tapi tetap bisa diubah selama stoknya belum terpotong.
                $kunci = ((string)($d['status_item'] ?? 'menunggu') !== 'menunggu' && (int)($d['langsung'] ?? 0) !== 1)
                    || (int)($d['stok_terpotong'] ?? 0) === 1;
                $perProduk[(int)$d['produk_id']][$kunci ? 'terkunci' : 'bebas'][] = $d;
                $adaTerkunci = $adaTerkunci || $kunci;
            }

            // Produk yang baru ditambahkan harus ada dan aktif (harga diambil dari sini).
            $baruId = [];

            foreach ($items as $i) {
                if (!isset($perProduk[$i['produk_id']])) {
                    $baruId[] = $i['produk_id'];
                }
            }

            $produk = $baruId ? $this->repo->produkAktif($tokoId, $baruId) : [];

            foreach ($baruId as $pid) {
                if (!isset($produk[$pid])) {
                    throw new Exception('Produk #' . $pid . ' tidak ditemukan atau tidak aktif.');
                }
            }

            $perItem = [];

            foreach ($items as $i) {
                $perItem[$i['produk_id']] = $i;
            }

            // Rencana per produk + daftar porsi BEBAS yang harus muat di stok.
            $rencana = [];
            $perluStok = [];

            foreach (array_unique(array_merge(array_keys($perProduk), array_keys($perItem))) as $pid) {
                $terkunci = $perProduk[$pid]['terkunci'] ?? [];
                $bebas = $perProduk[$pid]['bebas'] ?? [];
                $kini = $perItem[$pid] ?? null;

                $contoh = $terkunci[count($terkunci) - 1] ?? ($bebas[0] ?? null);
                $nama = $contoh ? (string)($contoh['nama_produk'] ?? 'Produk') : (string)($produk[$pid]['nama_produk'] ?? 'Produk');

                $jumlahKunci = 0;

                foreach ($terkunci as $t) {
                    $jumlahKunci += (int)$t['jumlah'];
                }

                $target = $kini ? (int)$kini['jumlah'] : 0;

                if ($target < $jumlahKunci) {
                    throw new Exception('Porsi ' . $nama . ' yang sudah dikerjakan dapur tidak bisa dikurangi atau dihapus, hanya bisa ditambah.');
                }

                if ($terkunci && $kini && (string)($contoh['catatan_item'] ?? '') !== (string)$kini['catatan_item']) {
                    throw new Exception('Catatan ' . $nama . ' tidak bisa diubah karena sebagian porsinya sudah dikerjakan. Tulis permintaan baru sebagai produk tambahan.');
                }

                $sisa = $target - $jumlahKunci;

                if ($sisa > 0) {
                    $perluStok[] = ['produk_id' => $pid, 'jumlah' => $sisa, 'catatan_item' => ''];
                }

                $rencana[$pid] = [
                    'nama' => $nama,
                    'sisa' => $sisa,
                    'bebas' => $bebas,
                    'terkunci' => $terkunci,
                    'catatan' => $kini ? ($kini['catatan_item'] !== '' ? $kini['catatan_item'] : null) : null
                ];
            }

            // Porsi bebas pesanan ini dilepas dari hitungan tahanan, lalu seluruh porsi bebasnya dicek lagi.
            if ($perluStok) {
                $this->reservasi->pastikanCukup($tokoId, $perluStok, $pemesananId);
            }

            $perubahan = [];

            foreach ($rencana as $pid => $r) {
                $bebas = $r['bebas'];

                if ($r['sisa'] === 0) {
                    foreach ($bebas as $d) {
                        $this->repo->hapusDetail((int)$d['id']);
                        $perubahan[] = 'hapus ' . $d['nama_produk'];
                    }

                    continue;
                }

                $pakai = array_shift($bebas);

                // Baris bebas lebih dari satu (tidak seharusnya terjadi) digabung ke satu.
                foreach ($bebas as $lebih) {
                    $this->repo->hapusDetail((int)$lebih['id']);
                }

                if (!$pakai) {
                    // Harga: produk yang sudah punya baris terkunci memakai harga baris itu (harga saat pesanan dibuat).
                    $harga = $r['terkunci']
                        ? (float)$r['terkunci'][count($r['terkunci']) - 1]['harga_satuan']
                        : (float)$produk[$pid]['harga_jual'];

                    $detailBaru = $this->repo->tambahDetail($pemesananId, $pid, $r['nama'], $r['sisa'], $harga, $r['catatan'], $adaTerkunci);

                    if ($this->repo->idProdukLangsung([$pid])) {
                        $this->tandaiProdukLangsung($tokoId, $detailBaru, $pid, (int)$r['sisa'], (string)$p['sumber_pesanan'], (int)$p['nomor_antrian']);
                    }
                    $perubahan[] = 'tambah ' . $r['nama'] . ' x' . $r['sisa'];

                    continue;
                }

                if ((int)$pakai['jumlah'] === $r['sisa'] && (string)$pakai['catatan_item'] === (string)$r['catatan']) {
                    continue;
                }

                $this->repo->perbaruiDetail((int)$pakai['id'], $r['sisa'], $r['catatan']);

                if ((int)$pakai['jumlah'] !== $r['sisa']) {
                    // Takaran dapur dihitung untuk jumlah lama; tidak berlaku lagi (stok baris ini belum terpotong).
                    $this->repo->hapusUbahan((int)$pakai['id']);
                    $perubahan[] = $r['nama'] . ' ' . $pakai['jumlah'] . '->' . $r['sisa'];
                } else {
                    $perubahan[] = 'catatan ' . $r['nama'];
                }
            }

            if ($perubahan) {
                $this->repo->catatRiwayat(
                    $pemesananId,
                    $adaTerkunci ? 'ditambah' : 'diedit',
                    $status,
                    $status,
                    self::potong(($adaTerkunci ? 'Ditambah kasir (item baru menunggu diproses): ' : 'Diedit kasir: ') . implode('; ', $perubahan), 255),
                    $userId
                );
            }

            // Diskon (23-11-2026): hitung ulang untuk SELURUH baris dari aturan yang berlaku sekarang (promo paket bisa bertambah /
            // hilang karena isinya berubah). Pesanan ini belum dibayar / belum jadi piutang (diperiksa di atas), jadi aman.
            $this->diskon->terapkanKePesanan($tokoId, $pemesananId, $this->repo);

            // Bila item yang masih menunggu dihapus dan sisanya sudah selesai semua, pesanan ikut selesai.
            $this->selaraskanStatus($tokoId, $p, $userId);

            return $this->ringkasTotal($pemesananId);
        });
    }

    /** @return array{total: float, jumlah_item: int} */
    public function ringkasTotal(int $pemesananId): array
    {
        $total = 0.0;
        $jumlah = 0;

        foreach ($this->repo->daftarDetail($pemesananId) as $d) {
            $total += (float)$d['subtotal'];
            $jumlah += (int)$d['jumlah'];
        }

        return ['total' => $total, 'jumlah_item' => $jumlah];
    }

    /* ================================================================
       PROSES / SELESAI / BATAL (dapur)
       ================================================================ */

    /**
     * Samakan status PESANAN dengan status item-itemnya (13-11-2026):
     *   - semua item selesai                      -> pesanan selesai
     *   - minimal satu item diproses / selesai    -> pesanan diproses
     *   - selain itu                              -> menunggu
     * Tiap perubahan status pesanan masuk riwayat_pemesanan. Mengembalikan status pesanan sekarang.
     *
     * @param array $p baris pesanan (hasil ambilPesanan) sebelum perubahan item
     */
    private function selaraskanStatus(int $tokoId, array $p, ?int $userId): string
    {
        $lama = (string)$p['status_pesanan'];

        if ($lama === 'batal') {
            return $lama;
        }

        $jumlah = 0;
        $selesai = 0;
        $mulai = 0;

        foreach ($this->repo->daftarDetail((int)$p['id']) as $d) {
            $st = (string)$d['status_item'];

            if ($st === 'batal') {
                continue;
            }

            $jumlah++;

            if ($st === 'selesai') {
                $selesai++;
            }

            if ($st !== 'menunggu') {
                $mulai++;
            }

        }

        if ($jumlah === 0) {
            return $lama;
        }

        $baru = $selesai === $jumlah ? 'selesai' : ($mulai > 0 ? 'diproses' : 'menunggu');

        if ($baru !== $lama) {
            $kolom = $baru === 'diproses' ? 'diproses_pada' : ($baru === 'selesai' ? 'selesai_pada' : null);

            $this->repo->ubahStatus((int)$p['id'], $baru, $kolom);
            $this->repo->catatRiwayat(
                (int)$p['id'],
                $baru,
                $lama,
                $baru,
                $baru === 'selesai'
                    ? 'Semua item selesai, pesanan selesai'
                    : ($baru === 'diproses' ? 'Item pertama diproses, pesanan sedang diproses' : 'Pesanan kembali menunggu'),
                $userId
            );
        }

        return $baru;
    }

    /**
     * Kurangi stok untuk SATU item (baris detail) bila belum: takaran yang diedit dapur (bila ada) menggantikan resep
     * bawaan; selebihnya resep / stok produk seperti biasa (StokService), termasuk bahan yang terhubung lewat resep.
     * Semua pengurangan masuk riwayat_stok. Stok kurang = Exception dan seluruh transaksi database dibatalkan.
     */
    private function kurangiStokItem(int $tokoId, array $p, array $d): void
    {
        if ((int)($d['stok_terpotong'] ?? 0) === 1) {
            return;
        }

        $mesin = new StokService($this->pdo);
        $label = 'Diproses pesanan #' . $p['nomor_antrian'];
        $ubahan = $this->repo->ubahanBanyak([(int)$d['id']]);
        $takaran = $ubahan[(int)$d['id']] ?? null;

        if ($takaran) {
            foreach ($takaran as $o) {
                $mesin->kurangiStokBahan(
                    $tokoId,
                    (int)$o['bahan_baku_id'],
                    (float)$o['jumlah_pakai'],
                    $label . ' - ' . ($d['nama_produk'] ?? 'Produk') . ' x' . $d['jumlah'] . ' (takaran dapur)'
                );
            }
        } else {
            $mesin->kurangiStokProduk($tokoId, (int)$d['produk_id'], (int)$d['jumlah'], $label);
        }

        $this->repo->tandaiItemStokTerpotong((int)$d['id']);
    }

    /**
     * Proses SATU item: stok item itu (dan bahan resepnya) berkurang SEKARANG, statusnya menjadi diproses, dan
     * pesanannya otomatis berstatus diproses bila ini item pertama yang dikerjakan.
     */
    public function prosesItem(int $tokoId, int $detailId, ?int $userId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $detailId, $userId) {
            $this->repo->kunciToko($tokoId);

            $d = $this->repo->cariDetail($detailId, $tokoId, true);

            if (!$d) {
                throw new Exception('Item pesanan tidak ditemukan.');
            }

            $p = $this->ambilPesanan($tokoId, (int)$d['pemesanan_id']);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            if ($d['status_item'] !== 'menunggu') {
                throw new Exception('Item ini sudah berstatus ' . $d['status_item'] . '.');
            }

            $this->kurangiStokItem($tokoId, $p, $d);
            $this->repo->ubahStatusItem($detailId, 'diproses', 'diproses_pada');
            $this->repo->catatRiwayat(
                (int)$p['id'],
                'item_diproses',
                'menunggu',
                'diproses',
                self::potong('Item diproses: ' . $d['nama_produk'] . ' x' . $d['jumlah'], 255),
                $userId
            );

            $this->selaraskanStatus($tokoId, $p, $userId);

            return $d['nama_produk'] . ' x' . $d['jumlah'] . ' diproses, stok dikurangi.';
        });
    }

    /** Selesaikan SATU item yang sedang diproses. Bila semua item pesanan selesai, pesanannya ikut selesai. */
    public function selesaiItem(int $tokoId, int $detailId, ?int $userId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $detailId, $userId) {
            $this->repo->kunciToko($tokoId);

            $d = $this->repo->cariDetail($detailId, $tokoId, true);

            if (!$d) {
                throw new Exception('Item pesanan tidak ditemukan.');
            }

            $p = $this->ambilPesanan($tokoId, (int)$d['pemesanan_id']);

            if ($d['status_item'] !== 'diproses') {
                throw new Exception($d['status_item'] === 'menunggu'
                    ? 'Item ini belum diproses. Proses dulu sebelum diselesaikan.'
                    : 'Item ini sudah berstatus ' . $d['status_item'] . '.');
            }

            $this->repo->ubahStatusItem($detailId, 'selesai', 'selesai_pada');
            $this->repo->catatRiwayat(
                (int)$p['id'],
                'item_selesai',
                'diproses',
                'selesai',
                self::potong('Item selesai: ' . $d['nama_produk'] . ' x' . $d['jumlah'], 255),
                $userId
            );

            $akhir = $this->selaraskanStatus($tokoId, $p, $userId);

            return $d['nama_produk'] . ' x' . $d['jumlah'] . ' selesai.' . ($akhir === 'selesai' ? ' Semua item selesai, pesanan ditandai selesai.' : '');
        });
    }

    /**
     * Proses SEMUA item pesanan yang masih menunggu (tombol "Proses Semua"). Bila stok salah satu item kurang,
     * seluruh proses dibatalkan dan pesan kekurangan dikembalikan.
     */
    public function proses(int $tokoId, int $pemesananId, ?int $userId): void
    {
        $this->denganTransaksi(function () use ($tokoId, $pemesananId, $userId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            $menunggu = array_filter(
                $this->repo->daftarDetail($pemesananId, true),
                static fn (array $d): bool => $d['status_item'] === 'menunggu'
            );

            if (!$menunggu) {
                throw new Exception('Tidak ada item yang menunggu diproses pada pesanan ini.');
            }

            foreach ($menunggu as $d) {
                $this->kurangiStokItem($tokoId, $p, $d);
                $this->repo->ubahStatusItem((int)$d['id'], 'diproses', 'diproses_pada');
            }

            $this->repo->catatRiwayat(
                $pemesananId,
                'item_diproses',
                null,
                null,
                'Semua item menunggu diproses (' . count($menunggu) . ' item), bahan baku dikurangi',
                $userId
            );

            $this->selaraskanStatus($tokoId, $p, $userId);
        });
    }

    /**
     * Selesaikan SEMUA item pesanan yang sedang diproses (tombol "Selesaikan Semua"). Item yang masih menunggu tidak
     * ikut: proses dulu. Bila setelah itu semua item selesai, pesanannya ikut selesai.
     */
    public function selesai(int $tokoId, int $pemesananId, ?int $userId): void
    {
        $this->denganTransaksi(function () use ($tokoId, $pemesananId, $userId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            $diproses = array_filter(
                $this->repo->daftarDetail($pemesananId, true),
                static fn (array $d): bool => $d['status_item'] === 'diproses'
            );

            if (!$diproses) {
                throw new Exception('Tidak ada item yang sedang diproses pada pesanan ini.');
            }

            foreach ($diproses as $d) {
                $this->repo->ubahStatusItem((int)$d['id'], 'selesai', 'selesai_pada');
            }

            $this->repo->catatRiwayat(
                $pemesananId,
                'item_selesai',
                null,
                null,
                'Semua item yang diproses diselesaikan (' . count($diproses) . ' item)',
                $userId
            );

            $this->selaraskanStatus($tokoId, $p, $userId);
        });
    }

    /**
     * Batalkan pesanan yang SEMUA itemnya masih menunggu. Bila sudah dibayar, uangnya dicatat keluar di mutasi_kas
     * (pembalik dari yang masuk). Pesanan yang sebagian itemnya sudah dimasak tidak bisa dibatalkan (bahan sudah
     * terpakai). Pesanan yang sudah jadi piutang boleh dibatalkan selama piutangnya belum dibayar sepeser pun;
     * catatan piutangnya dihapus.
     *
     * @return string pesan hasil untuk ditampilkan
     */
    public function batalkan(int $tokoId, int $pemesananId, ?int $userId, string $alasan = ''): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $pemesananId, $userId, $alasan) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            $semuaMenunggu = true;
            $stokTerpotong = false;

            $langsungTerpotong = [];

            foreach ($this->repo->daftarDetail($pemesananId, true) as $d) {
                // Produk langsung tidak dimasak: tidak menghalangi pembatalan; stoknya (bila sudah terpotong) dikembalikan.
                if ((int)$d['langsung'] === 1) {
                    if ((int)$d['stok_terpotong'] === 1) {
                        $langsungTerpotong[] = $d;
                    }

                    continue;
                }

                if ($d['status_item'] !== 'menunggu') {
                    $semuaMenunggu = false;
                }

                if ((int)$d['stok_terpotong'] === 1) {
                    $stokTerpotong = true;
                }
            }

            // Pesanan tanpa item dapur (hanya produk langsung) boleh dibatalkan walau sudah berstatus selesai.
            $adaDapur = $this->adaItemDapur($pemesananId);

            if (($adaDapur && $p['status_pesanan'] !== 'menunggu') || !$semuaMenunggu) {
                throw new Exception('Sebagian item sudah dimasak / selesai, pesanan tidak dapat dibatalkan (bahan sudah terpakai).');
            }

            $pesan = 'Pesanan dibatalkan.';
            $trx = $this->transaksi->byPemesanan($pemesananId, true);

            if ($trx) {
                $this->transaksi->tambahMutasi($tokoId, (int)$trx['id'], (int)$trx['akun_pembayaran_id'], 0.0, (float)$trx['total_belanja']);

                // K4: poin yang dicatat saat dibayar ditarik kembali. Hanya bila memang tercatat (member saat dibayar),
                // jadi pelanggan yang baru menjadi member setelah membayar tidak dikurangi. Sekali saja: batalkan() menolak status 'batal'.
                if ($this->repo->adaRiwayat($pemesananId, 'poin_masuk')) {
                    $this->pelanggan->kurangiPoinBatal($tokoId, (int)$p['pelanggan_id'], (float)$trx['total_belanja']);
                }

                $pesan = 'Pesanan dibatalkan. Pembayaran dicatat sebagai uang keluar (mutasi kas) dan saldo akun dikurangi.';
            }

            // Tukar poin: poin yang dipakai saat pembayaran dikembalikan ke member (sesuai catatan riwayat 'poin_keluar').
            $teksPoinKeluar = $this->repo->teksRiwayat($pemesananId, 'poin_keluar');

            if ($teksPoinKeluar !== null && preg_match('/Tukar poin -(\d+)/', $teksPoinKeluar, $cocok)) {
                $this->pelanggan->kembalikanPoin($tokoId, (int)$p['pelanggan_id'], (int)$cocok[1]);
                $pesan .= ' Poin tukar dikembalikan.';
            }

            $piutang = $this->repo->piutangByPemesanan($pemesananId, true);

            if ($piutang) {
                if ((float)$piutang['sisa_nominal'] + 0.001 < (float)$piutang['total_nominal']) {
                    throw new Exception('Pesanan ini sudah punya pembayaran piutang, jadi tidak bisa dibatalkan. Hapus / koreksi pembayarannya di halaman Tagihan dulu.');
                }

                $this->repo->hapusPiutangPesanan($pemesananId);
                $pesan = 'Pesanan dibatalkan. Catatan piutangnya ikut dihapus.';
            }

            foreach ($langsungTerpotong as $d) {
                (new StokService($this->pdo))->kembalikanStokProdukLangsung(
                    $tokoId,
                    (int)$d['produk_id'],
                    (int)$d['jumlah'],
                    'Pesanan dibatalkan #' . $p['nomor_antrian']
                );
            }

            if ($langsungTerpotong) {
                $pesan .= ' Stok produk langsung dikembalikan.';
            }

            if ($stokTerpotong) {
                $pesan .= ' Stok TIDAK dikembalikan otomatis (pesanan lama yang stoknya sudah dikurangi saat bayar).';
            }

            $alasan = self::potong(trim($alasan), 150);

            $this->repo->ubahStatus($pemesananId, 'batal', null);
            $this->repo->ubahStatusSemuaItem($pemesananId, 'batal');
            // Kiriman antrian pelanggan yang menjadi pesanan ini ikut gagal, dengan alasan "Dibatalkan kasir".
            $this->repo->gagalkanAntrianPesanan($tokoId, $pemesananId, 'Dibatalkan kasir');
            $this->repo->catatRiwayat(
                $pemesananId,
                'dibatalkan',
                'menunggu',
                'batal',
                'Dibatalkan' . ($alasan !== '' ? ': ' . $alasan : ''),
                $userId
            );

            return $pesan;
        });
    }

    /* ================================================================
       TUKAR POIN (diskon khusus member, 07-12-2026)
       ================================================================ */

    /** Pilih diskon tukar poin (diskonId > 0) atau lepas (0) pada pesanan yang belum dibayar. Poin dipotong saat dibayar. */
    public function pakaiTukarPoin(int $tokoId, int $pemesananId, int $diskonId, ?int $userId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $pemesananId, $diskonId, $userId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            if ($this->transaksi->byPemesanan($pemesananId, true)) {
                throw new Exception('Pesanan sudah dibayar, tukar poin tidak dapat diubah lagi.');
            }

            if ($diskonId <= 0) {
                $this->repo->setTukarDiskon($pemesananId, null);
                $this->diskon->terapkanKePesanan($tokoId, $pemesananId, $this->repo);

                return 'Tukar poin dilepas.';
            }

            $d = $this->repo->diskonTukarPoin($diskonId, $tokoId);

            if (!$d || (int)$d['poin_tukar'] <= 0) {
                throw new Exception('Diskon tukar poin tidak ditemukan.');
            }

            $aktif = (new \App\Repositories\Transaksi\DiskonRepository($this->pdo))->cari($diskonId, $tokoId);

            if (!$aktif || (int)$aktif['aktif'] !== 1 || $this->diskon->statusWaktu($aktif, $this->diskon->sekarang()) !== 'berlaku') {
                throw new Exception('Diskon tukar poin ini sedang tidak berlaku.');
            }

            $pel = $this->pelanggan->ambil($tokoId, (int)$p['pelanggan_id'], true);

            if (!$pel || ($pel['jenis'] ?? '') !== 'member') {
                throw new Exception('Tukar poin hanya untuk pelanggan member.');
            }

            if ((int)$pel['poin'] < (int)$d['poin_tukar']) {
                throw new Exception('Poin member belum cukup (butuh ' . (int)$d['poin_tukar'] . ' poin, saat ini ' . (int)$pel['poin'] . ').');
            }

            $this->repo->setTukarDiskon($pemesananId, $diskonId);
            $this->diskon->terapkanKePesanan($tokoId, $pemesananId, $this->repo);
            $this->repo->catatRiwayat(
                $pemesananId,
                'tukar_poin',
                null,
                null,
                'Tukar poin dipilih: ' . $d['nama_diskon'] . ' (' . (int)$d['poin_tukar'] . ' poin)',
                $userId
            );

            return 'Tukar poin dipasang: ' . $d['nama_diskon'] . ' (' . (int)$d['poin_tukar'] . ' poin dipotong saat dibayar).';
        });
    }

    /** Pilihan tukar poin untuk pesanan ini. Hanya member yang punya pilihan; selain itu 'member' = false. */
    public function tukarOpsi(int $tokoId, int $pemesananId): array
    {
        $p = $this->ambilPesanan($tokoId, $pemesananId, false);
        $pel = $this->pelanggan->ambil($tokoId, (int)$p['pelanggan_id']);
        $member = ($pel['jenis'] ?? '') === 'member';
        $poin = (int)($pel['poin'] ?? 0);
        $opsi = $member ? $this->diskon->opsiTukar($tokoId, $poin) : [];

        return [
            'member' => $member,
            'poin' => $poin,
            'tukar_id' => (int)($p['tukar_diskon_id'] ?? 0),
            'opsi' => $opsi
        ];
    }

    /* ================================================================
       PRODUK LANGSUNG (produk jadi / kelontong, 07-12-2026)
       ================================================================ */

    /** Ada item yang harus dikerjakan dapur (bukan produk langsung, dan tidak dibatalkan)? */
    private function adaItemDapur(int $pemesananId): bool
    {
        foreach ($this->repo->daftarDetail($pemesananId) as $d) {
            if ((int)$d['langsung'] !== 1 && $d['status_item'] !== 'batal') {
                return true;
            }
        }

        return false;
    }

    /**
     * Produk langsung tidak dimasak: itemnya langsung selesai dan tidak masuk daftar dapur. Pesanan KASIR memotong
     * stoknya saat itu juga (bayar nanti pun begitu). Pesanan QR baru dipotong setelah kasir memverifikasinya.
     */
    private function tandaiProdukLangsung(int $tokoId, int $detailId, int $produkId, int $jumlah, string $sumber, int $nomorAntrian): void
    {
        $this->repo->ubahStatusItem($detailId, 'selesai', 'selesai_pada');

        if ($sumber === 'kasir') {
            (new StokService($this->pdo))->kurangiStokProduk($tokoId, $produkId, $jumlah, 'Pesanan kasir #' . $nomorAntrian);
            $this->repo->tandaiItemStokTerpotong($detailId);
        }
    }

    /** Status stok produk langsung pada satu pesanan (untuk tombol verifikasi). */
    public function cekStokLangsung(int $tokoId, int $pemesananId): array
    {
        $p = $this->ambilPesanan($tokoId, $pemesananId, false);
        $baris = [];

        foreach ($this->repo->daftarDetail($pemesananId) as $d) {
            if ((int)$d['langsung'] !== 1 || $d['status_item'] === 'batal') {
                continue;
            }

            $baris[] = [
                'detail_id' => (int)$d['id'],
                'nama' => (string)($d['nama_produk'] ?? 'Produk dihapus'),
                'jumlah' => (int)$d['jumlah'],
                'terpotong' => (int)$d['stok_terpotong'] === 1
            ];
        }

        $terpotong = count(array_filter($baris, static fn (array $b): bool => $b['terpotong']));

        return [
            'sumber' => (string)$p['sumber_pesanan'],
            'items' => $baris,
            'jumlah' => count($baris),
            'terpotong' => $terpotong,
            'semua_terpotong' => $baris !== [] && $terpotong === count($baris)
        ];
    }

    /** Memotong stok produk langsung yang belum terpotong (tombol "Potong stok sekarang" di verifikasi pesanan QR). */
    public function potongStokLangsung(int $tokoId, int $pemesananId, ?int $userId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $pemesananId, $userId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->ambilPesanan($tokoId, $pemesananId);

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            $jumlah = $this->potongLangsungBelum($tokoId, $p, 'Verifikasi pesanan #', $userId);

            if ($jumlah === 0) {
                throw new Exception('Stok produk langsung pada pesanan ini sudah terpotong semua.');
            }

            return 'Stok ' . $jumlah . ' item produk langsung sudah dipotong.';
        });
    }

    /**
     * Dipanggil saat kasir mengonfirmasi pembayaran pesanan QR (bayar, atau berhutang): produk langsung yang belum
     * terpotong dipotong SEKARANG, dalam transaksi pembayaran. Tanpa item yang perlu dipotong = tidak ada yang terjadi.
     * Stok tidak cukup = melempar Exception dari StokService, sehingga pembayaran ikut batal dan kasir diberi tahu.
     */
    public function potongLangsungSaatBayar(int $tokoId, int $pemesananId, ?int $userId): void
    {
        $p = $this->ambilPesanan($tokoId, $pemesananId);
        $this->potongLangsungBelum($tokoId, $p, 'Pembayaran pesanan #', $userId);
    }

    /**
     * Potong stok produk langsung (langsung = 1) yang belum terpotong dan tandai satu per satu. Dipakai pemanggil
     * yang sudah memegang kunci toko dan berada dalam transaksi. @return int jumlah item yang dipotong (0 = tidak ada)
     */
    private function potongLangsungBelum(int $tokoId, array $p, string $sebab, ?int $userId): int
    {
        $pemesananId = (int)$p['id'];

        $belum = array_values(array_filter(
            $this->repo->daftarDetail($pemesananId, true),
            static fn (array $d): bool => (int)$d['langsung'] === 1
                && $d['status_item'] !== 'batal'
                && (int)$d['stok_terpotong'] === 0
        ));

        if (!$belum) {
            return 0;
        }

        $mesin = new StokService($this->pdo);

        foreach ($belum as $d) {
            $mesin->kurangiStokProduk($tokoId, (int)$d['produk_id'], (int)$d['jumlah'], $sebab . $p['nomor_antrian']);
            $this->repo->tandaiItemStokTerpotong((int)$d['id']);
        }

        $this->repo->catatRiwayat(
            $pemesananId,
            'stok_langsung_dipotong',
            null,
            null,
            'Stok produk langsung dipotong (' . count($belum) . ' item)',
            $userId
        );

        return count($belum);
    }

    /* ================================================================
       TAKARAN BAHAN (modal dapur)
       ================================================================ */

    /**
     * Data modal "Atur Bahan": per baris pesanan, bahan yang akan dikurangi (takaran dapur bila
     * sudah diedit, selain itu resep bawaan x jumlah). Hanya produk bermode stok otomatis yang bisa diedit.
     */
    public function dataTakaran(int $tokoId, int $pemesananId): array
    {
        $p = $this->ambilPesanan($tokoId, $pemesananId, false);
        $detail = $this->repo->daftarDetail($pemesananId);
        $ubahan = $this->repo->ubahanBanyak(array_column($detail, 'id'));
        $bahanAktif = $this->repo->bahanAktif($tokoId);

        $namaBahan = [];

        foreach ($bahanAktif as $b) {
            $namaBahan[(int)$b['id']] = $b;
        }

        $baris = [];

        foreach ($detail as $d) {
            // Takaran hanya bisa diedit selama ITEM itu masih menunggu (stoknya belum dikurangi).
            $masihMenunggu = (string)$d['status_item'] === 'menunggu' && (int)$d['stok_terpotong'] === 0;
            $bisaEdit = ($d['mode_stok'] ?? 'otomatis') === 'otomatis';
            $takaran = $ubahan[(int)$d['id']] ?? null;
            $bahan = [];

            if ($bisaEdit && $takaran) {
                foreach ($takaran as $o) {
                    $bahan[] = [
                        'bahan_baku_id' => (int)$o['bahan_baku_id'],
                        'nama' => (string)($o['nama_item'] ?? '?'),
                        'satuan' => (string)($o['satuan'] ?? ''),
                        'jumlah' => (float)$o['jumlah_pakai']
                    ];
                }
            } elseif ($bisaEdit) {
                $resep = $this->repo->resepProduk((int)$d['produk_id']);

                foreach ($resep as $r) {
                    $bahan[] = [
                        'bahan_baku_id' => (int)$r['bahan_baku_id'],
                        'nama' => (string)$r['nama_item'],
                        'satuan' => (string)$r['satuan'],
                        'jumlah' => round((float)$r['jumlah_pakai'] * (int)$d['jumlah'], 2)
                    ];
                }

                if (!$resep && !empty($d['bahan_baku_id']) && isset($namaBahan[(int)$d['bahan_baku_id']])) {
                    $bj = $namaBahan[(int)$d['bahan_baku_id']];
                    $bahan[] = [
                        'bahan_baku_id' => (int)$bj['id'],
                        'nama' => (string)$bj['nama_item'],
                        'satuan' => (string)$bj['satuan'],
                        'jumlah' => (float)$d['jumlah']
                    ];
                }
            }

            $baris[] = [
                'detail_id' => (int)$d['id'],
                'produk' => (string)$d['nama_produk'],
                'jumlah' => (int)$d['jumlah'],
                'dapat_diedit' => $bisaEdit && $masihMenunggu,
                'diedit' => $bisaEdit && (bool)$takaran,
                'status' => (string)$d['status_item'],
                'bahan' => $bahan
            ];
        }

        return [
            'bisa_diubah' => in_array($p['status_pesanan'], ['menunggu', 'diproses'], true)
                && count(array_filter($baris, static fn (array $b): bool => $b['dapat_diedit'])) > 0,
            'baris' => $baris,
            'pilihan_bahan' => array_map(static fn ($b) => [
                'id' => (int)$b['id'],
                'nama' => (string)$b['nama_item'],
                'satuan' => (string)$b['satuan']
            ], $bahanAktif)
        ];
    }

    /**
     * Simpan takaran bahan yang diedit dapur untuk satu baris pesanan. $bahan = [[bahan_baku_id, jumlah], ...];
     * daftar kosong = kembali ke resep bawaan. Jumlah 0 berarti bahan itu tidak dikurangi untuk pesanan ini.
     */
    public function simpanTakaran(int $tokoId, int $detailId, array $bahan, ?int $userId): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $detailId, $bahan, $userId) {
            $this->repo->kunciToko($tokoId);

            $d = $this->repo->cariDetail($detailId, $tokoId);

            if (!$d) {
                throw new Exception('Baris pesanan tidak ditemukan.');
            }

            if ($d['status_item'] !== 'menunggu' || (int)$d['stok_terpotong'] === 1 || !in_array($d['status_pesanan'], ['menunggu', 'diproses'], true)) {
                throw new Exception('Takaran hanya bisa diedit sebelum item ini diproses.');
            }

            if (($d['mode_stok'] ?? 'otomatis') !== 'otomatis') {
                throw new Exception('Produk ini memakai stok catat manual, tidak ada takaran bahan.');
            }

            $gabung = [];

            foreach ($bahan as $b) {
                $id = (int)($b['bahan_baku_id'] ?? 0);
                $jumlah = (float)($b['jumlah'] ?? 0);

                if ($id <= 0) {
                    continue;
                }

                if ($jumlah < 0 || $jumlah > 9999999) {
                    throw new Exception('Jumlah bahan tidak valid.');
                }

                if (!$this->repo->bahanMilikToko($id, $tokoId)) {
                    throw new Exception('Bahan tidak ditemukan atau tidak aktif pada toko ini.');
                }

                $gabung[$id] = ($gabung[$id] ?? 0) + $jumlah;
            }

            $this->repo->hapusUbahan($detailId);

            foreach ($gabung as $id => $jumlah) {
                $this->repo->tambahUbahan($detailId, $id, $jumlah);
            }

            $this->repo->catatRiwayat(
                (int)$d['pemesanan_id'],
                'bahan_diedit',
                (string)$d['status_pesanan'],
                (string)$d['status_pesanan'],
                $gabung
                    ? 'Dapur mengedit takaran bahan: ' . $d['nama_produk'] . ' x' . $d['jumlah']
                    : 'Takaran bahan dikembalikan ke resep bawaan: ' . $d['nama_produk'],
                $userId
            );

            return $gabung ? 'Takaran bahan disimpan.' : 'Takaran dikembalikan ke resep bawaan.';
        });
    }

    /* ================================================================
       DAFTAR (bentuk JSON)
       ================================================================ */

    /**
     * Ubah baris pemesanan (SELECT_DAFTAR) + baris detailnya menjadi bentuk JSON yang dipakai halaman.
     *
     * 13-11-2026: tiap item membawa status sendiri (menunggu | diproses | selesai | batal) + penanda TAMBAHAN; pesanan
     * membawa hitungan item per status; dan `item_kasir` = item yang digabung per PRODUK (jumlah total, jumlah yang
     * sudah terkunci karena dikerjakan dapur) untuk layar kasir, yang mengedit per produk.
     */
    public static function keJson(array $r, array $detail, array $ubahan = []): array
    {
        $item = [];
        $hitung = ['menunggu' => 0, 'diproses' => 0, 'selesai' => 0, 'batal' => 0];
        $stokLangsung = ['jumlah' => 0, 'terpotong' => 0];
        $gabung = [];

        foreach ($detail as $d) {
            $stItem = (string)($d['status_item'] ?? 'menunggu');
            $terkunci = $stItem !== 'menunggu' || (int)($d['stok_terpotong'] ?? 0) === 1;

            // Produk langsung tidak dikerjakan dapur: tidak dihitung sebagai progres item, tapi stoknya dicatat.
            if ((int)($d['langsung'] ?? 0) === 1) {
                $stokLangsung['jumlah']++;
                $stokLangsung['terpotong'] += (int)($d['stok_terpotong'] ?? 0) === 1 ? 1 : 0;
            } elseif (isset($hitung[$stItem])) {
                $hitung[$stItem]++;
            }

            $item[] = [
                'id' => (int)$d['id'],
                'produk_id' => (int)$d['produk_id'],
                'nama' => (string)($d['nama_produk'] ?? 'Produk dihapus'),
                'jumlah' => (int)$d['jumlah'],
                'harga' => (float)$d['harga_satuan'],
                'diskon' => (float)($d['nominal_diskon'] ?? 0),
                'diskon_nama' => (string)($d['nama_diskon'] ?? ''),
                'subtotal' => (float)$d['subtotal'],
                'catatan' => (string)($d['catatan_item'] ?? ''),
                'mode_stok' => (string)($d['mode_stok'] ?? 'otomatis'),
                'takaran_diedit' => !empty($ubahan[(int)$d['id']]),
                'status' => $stItem,
                'stok_terpotong' => (int)($d['stok_terpotong'] ?? 0) === 1,
                'langsung' => (int)($d['langsung'] ?? 0) === 1,
                'tambahan' => (int)($d['tambahan'] ?? 0) === 1,
                'diproses_pada' => $d['diproses_pada'] ?? null,
                'selesai_pada' => $d['selesai_pada'] ?? null
            ];

            $pid = (int)$d['produk_id'];

            if (!isset($gabung[$pid])) {
                $gabung[$pid] = [
                    'produk_id' => $pid,
                    'nama' => (string)($d['nama_produk'] ?? 'Produk dihapus'),
                    'jumlah' => 0,
                    'terkunci' => 0,
                    'harga' => (float)$d['harga_satuan'],
                    'catatan' => (string)($d['catatan_item'] ?? ''),
                    'mode_stok' => (string)($d['mode_stok'] ?? 'otomatis')
                ];
            }

            $gabung[$pid]['jumlah'] += (int)$d['jumlah'];

            if ($terkunci) {
                $gabung[$pid]['terkunci'] += (int)$d['jumlah'];
                $gabung[$pid]['catatan'] = (string)($d['catatan_item'] ?? '');
            }
        }

        return [
            'id' => (int)$r['id'],
            'antrian' => (int)$r['nomor_antrian'],
            'nama' => (string)$r['nama_pelanggan'],
            'telepon' => (string)($r['nomor_telepon'] ?? ''),
            'sumber' => (string)$r['sumber_pesanan'],
            'meja_id' => !empty($r['meja_id']) ? (int)$r['meja_id'] : null,
            'meja' => (string)($r['nama_meja'] ?? ''),
            'status' => (string)$r['status_pesanan'],
            'tanggal' => (string)$r['tanggal'],
            'diproses_pada' => $r['diproses_pada'] ?? null,
            'selesai_pada' => $r['selesai_pada'] ?? null,
            'total' => (float)$r['total'],
            'dibayar' => !empty($r['transaksi_id']),
            'invoice' => (string)($r['nomor_invoice'] ?? ''),
            'metode' => (string)($r['nama_akun'] ?? ''),
            // Piutang (kasir "Berhutang"): pesanan dikerjakan seperti biasa, tagihannya ada di halaman Tagihan.
            'berhutang' => !empty($r['tagihan_id']),
            'piutang_id' => (int)($r['tagihan_id'] ?? 0),
            'piutang_sisa' => (float)($r['piutang_sisa'] ?? 0),
            'piutang_status' => (string)($r['piutang_status'] ?? ''),
            'stok_terpotong' => (int)($r['stok_terpotong'] ?? 0) > 0,
            // Berapa kali kasir menambah porsi / produk saat pesanan sudah dikerjakan (riwayat aksi 'ditambah').
            'tambahan' => (int)($r['jumlah_tambahan'] ?? 0),
            'hitung_item' => $hitung,
            // Produk langsung yang stoknya sudah terpotong tidak mengunci pesanan: stoknya dikembalikan bila dibatalkan.
            'ada_terkunci' => ($hitung['diproses'] + $hitung['selesai']) > 0
                || count(array_filter($item, static fn (array $i): bool => $i['stok_terpotong'] && !$i['langsung'])) > 0,
            'item' => $item,
            'stok_langsung' => $stokLangsung,
            'item_kasir' => array_values($gabung)
        ];
    }

    /** @return array{pesanan: array, hitungan: array} */
    public function daftarDapur(int $tokoId, array $filter): array
    {
        $baris = $this->repo->daftarDapur($tokoId, $filter);

        return ['pesanan' => $this->lengkapi($baris), 'hitungan' => $this->repo->hitungan($tokoId)];
    }

    /** @return array{pesanan: array, hitungan: array} pesanan belum dibayar untuk kasir */
    public function daftarBelumBayar(int $tokoId): array
    {
        return ['pesanan' => $this->lengkapi($this->repo->daftarBelumBayar($tokoId)), 'hitungan' => $this->repo->hitungan($tokoId)];
    }

    /** Pesanan lengkap (satu) untuk dimuat kasir; null bila bukan milik toko. */
    public function satu(int $tokoId, int $pemesananId): ?array
    {
        $r = $this->repo->cariUntukDaftar($pemesananId, $tokoId);

        return $r ? $this->lengkapi([$r])[0] : null;
    }

    public function riwayat(int $tokoId, int $pemesananId): array
    {
        $this->ambilPesanan($tokoId, $pemesananId, false);

        return $this->repo->riwayatByPemesanan($pemesananId);
    }

    private function lengkapi(array $baris): array
    {
        $detail = $this->repo->daftarDetailBanyak(array_column($baris, 'id'));
        $semuaDetail = [];

        foreach ($detail as $list) {
            foreach ($list as $d) {
                $semuaDetail[] = (int)$d['id'];
            }
        }

        $ubahan = $this->repo->ubahanBanyak($semuaDetail);

        return array_map(
            fn ($r) => self::keJson($r, $detail[(int)$r['id']] ?? [], $ubahan),
            $baris
        );
    }
}
