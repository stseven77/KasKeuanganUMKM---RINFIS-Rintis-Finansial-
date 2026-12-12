<?php

namespace App\Services\Perusahaan;

use Exception;
use PDO;
use Throwable;

/**
 * Menyamakan produk & inventaris ANTAR TOKO satu perusahaan (kategori, bahan baku, produk beserta resepnya).
 * Dipakai dua tempat:
 *   - tombol "Impor dari toko lain" di halaman Produk / Kategori / Bahan Baku sebuah toko (ImporInventarisController), dan
 *   - halaman Multi Cabang > Produk & Inventaris (SetupCabangController): samakan, tambah untuk cabang terpilih, ubah status aktif (nama dan harga produk tidak pernah diubah: K9).
 *
 * ATURAN SALIN (sumber -> tujuan), semuanya dalam satu transaksi database:
 *   - Pencocokan SELALU lewat NAMA (tanpa membedakan huruf besar / kecil) di toko tujuan, karena id berbeda di tiap toko.
 *   - Yang namanya sudah ada di toko tujuan DILEWATI (kecuali "perbarui" untuk produk). Yang belum ada dibuat BARU.
 *   - STOK SELALU NOL pada bahan baku maupun produk baru (stok adalah milik masing-masing toko; isi lewat Catat Stok).
 *   - Salinan produk membawa: nama, harga, kategori (dibuat bila belum ada), satuan (bebas), deskripsi, mode stok, aktif,
 *     tautan bahan baku (produk kelontong), dan RESEP (item resep + konversi pemakaian). Bahan baku yang dibutuhkan resep / tautan ikut
 *     dibuat otomatis (stok 0) beserta aturan konversi satuannya dan, untuk bahan setengah jadi, resepnya.
 *   - Foto produk dan foto QRIS TIDAK disalin (berkas fisik milik toko asal; mengganti / menghapusnya di sana tidak boleh merusak toko lain).
 *   - "Perbarui" (opsional) pada produk yang namanya sudah ada: satuan, deskripsi, kategori, mode stok, tautan bahan baku, aktif, dan
 *     resep disamakan dengan sumber. NAMA dan HARGA produk yang sudah ada TIDAK pernah ditimpa (K9). Stok tidak pernah disentuh. Kategori dan bahan baku yang sudah ada tidak diubah.
 *
 * Pemanggil WAJIB sudah memastikan kedua toko milik perusahaan pelaku dan pelaku berhak (lihat controller).
 */
class SalinInventarisService
{
    public const JENIS = ['kategori', 'bahan_baku', 'produk'];

    /** Batas jumlah baris sekali salin (menjaga waktu proses di hosting bersama). */
    private const MAKS_PILIHAN = 400;

    private PDO $pdo;

    /** @var array<string, array<int, int>> peta id sumber => id tujuan selama satu proses salin */
    private array $peta = ['kategori' => [], 'bahan_baku' => []];
    /** @var array<string, int> hitungan hasil */
    private array $hitung = [];
    /** @var string[] catatan */
    private array $catatan = [];
    private int $tokoSumber = 0;
    private int $tokoTujuan = 0;
    private bool $perbarui = false;
    /** @var array<int, true> bahan yang sedang disalin (pelindung siklus resep setengah jadi) */
    private array $sedangSalin = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /* ================================================================
       KATALOG
       ================================================================ */

    /**
     * Isi katalog sebuah toko untuk daftar pilihan, ditandai mana yang SUDAH ada (menurut nama) di $banding (toko pembanding).
     *
     * @return array{kategori: array, bahan_baku: array, produk: array}
     */
    public function katalog(int $tokoId, ?int $banding = null): array
    {
        $ada = ['kategori' => [], 'bahan_baku' => [], 'produk' => []];

        if ($banding !== null && $banding > 0) {
            foreach ([
                'kategori' => ['kategori', 'nama_kategori'],
                'bahan_baku' => ['bahan_baku', 'nama_item'],
                'produk' => ['produk', 'nama_produk'],
            ] as $jenis => [$tabel, $kolom]) {
                $stmt = $this->pdo->prepare("SELECT LOWER($kolom) FROM $tabel WHERE toko_id = :t");
                $stmt->execute([':t' => $banding]);
                $ada[$jenis] = array_flip(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
            }
        }

        $kat = $this->semua('SELECT id, nama_kategori AS nama FROM kategori WHERE toko_id = :t ORDER BY nama_kategori ASC', [':t' => $tokoId]);
        $bahan = $this->semua(
            "SELECT b.id, b.nama_item AS nama, b.satuan, b.aktif,
                    (SELECT COUNT(*) FROM resep r WHERE r.bahan_baku_id = b.id) AS setengah_jadi
             FROM bahan_baku b WHERE b.toko_id = :t ORDER BY b.nama_item ASC",
            [':t' => $tokoId]
        );
        $produk = $this->semua(
            "SELECT p.id, p.nama_produk AS nama, p.harga_jual AS harga, p.satuan, p.aktif, p.mode_stok, p.bahan_baku_id, k.nama_kategori AS kategori,
                    (SELECT COUNT(*) FROM resep r WHERE r.produk_id = p.id) AS punya_resep
             FROM produk p LEFT JOIN kategori k ON k.id = p.kategori_id
             WHERE p.toko_id = :t ORDER BY p.nama_produk ASC",
            [':t' => $tokoId]
        );

        foreach ($kat as &$r) {
            $r['sudah_ada'] = isset($ada['kategori'][mb_strtolower((string)$r['nama'])]);
        }
        unset($r);

        foreach ($bahan as &$r) {
            $r['sudah_ada'] = isset($ada['bahan_baku'][mb_strtolower((string)$r['nama'])]);
        }
        unset($r);

        foreach ($produk as &$r) {
            $r['sudah_ada'] = isset($ada['produk'][mb_strtolower((string)$r['nama'])]);
        }
        unset($r);

        return ['kategori' => $kat, 'bahan_baku' => $bahan, 'produk' => $produk];
    }

    /**
     * Matriks "nama x cabang" untuk halaman Multi Cabang: satu baris per nama (tanpa membedakan huruf besar / kecil), berisi data tiap cabang atau null.
     *
     * @param int[] $tokoIds
     * @return array<int, array{nama:string, per_toko: array<int, ?array>}>
     */
    public function matriks(array $tokoIds, string $jenis): array
    {
        $tokoIds = array_values(array_unique(array_map('intval', $tokoIds)));

        if (!$tokoIds || !in_array($jenis, self::JENIS, true)) {
            return [];
        }

        $in = implode(',', $tokoIds);

        $sql = [
            'kategori' => "SELECT id, toko_id, nama_kategori AS nama, NULL AS harga, NULL AS satuan, 1 AS aktif, 0 AS stok FROM kategori WHERE toko_id IN ($in)",
            'bahan_baku' => "SELECT id, toko_id, nama_item AS nama, NULL AS harga, satuan, aktif, stok FROM bahan_baku WHERE toko_id IN ($in)",
            'produk' => "SELECT id, toko_id, nama_produk AS nama, harga_jual AS harga, satuan, aktif, stok FROM produk WHERE toko_id IN ($in)",
        ][$jenis];

        $baris = $this->pdo->query($sql . ' ORDER BY nama ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        $hasil = [];

        foreach ($baris as $b) {
            $kunci = mb_strtolower((string)$b['nama']);

            if (!isset($hasil[$kunci])) {
                $hasil[$kunci] = ['nama' => (string)$b['nama'], 'per_toko' => array_fill_keys($tokoIds, null)];
            }

            if ($hasil[$kunci]['per_toko'][(int)$b['toko_id']] === null) {
                $hasil[$kunci]['per_toko'][(int)$b['toko_id']] = $b;
            }
        }

        return array_values($hasil);
    }

    /* ================================================================
       SALIN / IMPOR
       ================================================================ */

    /**
     * Salin pilihan dari toko sumber ke toko tujuan.
     *
     * @param array{kategori?: int[], bahan_baku?: int[], produk?: int[]} $pilih id di toko SUMBER
     * @return array{hitung: array<string,int>, catatan: string[], pesan: string}
     * @throws Exception pesan siap tampil
     */
    public function salin(int $sumberId, int $tujuanId, array $pilih, bool $perbarui = false): array
    {
        if ($sumberId <= 0 || $tujuanId <= 0 || $sumberId === $tujuanId) {
            throw new Exception('Pilih toko sumber yang berbeda dari toko tujuan.');
        }

        $total = 0;

        foreach (self::JENIS as $j) {
            $pilih[$j] = array_values(array_unique(array_filter(array_map('intval', (array)($pilih[$j] ?? [])), static fn (int $i): bool => $i > 0)));
            $total += count($pilih[$j]);
        }

        if ($total === 0) {
            throw new Exception('Pilih minimal satu kategori, bahan baku, atau produk yang ingin disalin.');
        }

        if ($total > self::MAKS_PILIHAN) {
            throw new Exception('Terlalu banyak pilihan sekali salin (paling banyak ' . self::MAKS_PILIHAN . ').');
        }

        $this->peta = ['kategori' => [], 'bahan_baku' => []];
        $this->hitung = ['kategori' => 0, 'bahan_baku' => 0, 'produk' => 0, 'diperbarui' => 0, 'dilewati' => 0];
        $this->catatan = [];
        $this->tokoSumber = $sumberId;
        $this->tokoTujuan = $tujuanId;
        $this->perbarui = $perbarui;
        $this->sedangSalin = [];

        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            // Urutan: kategori -> bahan baku -> produk (produk membutuhkan dua yang pertama).
            foreach ($pilih['kategori'] as $id) {
                $baris = $this->satu('SELECT id, nama_kategori FROM kategori WHERE id = :i AND toko_id = :t', [':i' => $id, ':t' => $sumberId]);

                if ($baris) {
                    $sebelum = $this->hitung['kategori'];
                    $this->pastikanKategori((int)$baris['id']);

                    if ($this->hitung['kategori'] === $sebelum) {
                        $this->hitung['dilewati']++;
                    }
                }
            }

            foreach ($pilih['bahan_baku'] as $id) {
                if ($this->satu('SELECT id FROM bahan_baku WHERE id = :i AND toko_id = :t', [':i' => $id, ':t' => $sumberId])) {
                    $sebelum = $this->hitung['bahan_baku'];
                    $this->pastikanBahan($id);

                    if ($this->hitung['bahan_baku'] === $sebelum) {
                        $this->hitung['dilewati']++;
                    }
                }
            }

            foreach ($pilih['produk'] as $id) {
                $this->pastikanProduk($id);
            }

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        $h = $this->hitung;
        $bagian = [];

        foreach (['kategori' => 'kategori', 'bahan_baku' => 'bahan baku', 'produk' => 'produk'] as $k => $label) {
            if ($h[$k] > 0) {
                $bagian[] = $h[$k] . ' ' . $label;
            }
        }

        $pesan = $bagian ? 'Disalin: ' . implode(', ', $bagian) . ' (stok 0).' : 'Tidak ada yang baru disalin.';

        if ($h['diperbarui'] > 0) {
            $pesan .= ' ' . $h['diperbarui'] . ' produk diperbarui.';
        }

        if ($h['dilewati'] > 0) {
            $pesan .= ' ' . $h['dilewati'] . ' sudah ada (dilewati).';
        }

        return ['hitung' => $h, 'catatan' => $this->catatan, 'pesan' => $pesan];
    }

    private function pastikanKategori(int $sumberKatId): int
    {
        if (isset($this->peta['kategori'][$sumberKatId])) {
            return $this->peta['kategori'][$sumberKatId];
        }

        $src = $this->satu('SELECT nama_kategori FROM kategori WHERE id = :i AND toko_id = :t', [':i' => $sumberKatId, ':t' => $this->tokoSumber]);

        if (!$src) {
            return 0;
        }

        $id = $this->idByNama('kategori', 'nama_kategori', $this->tokoTujuan, (string)$src['nama_kategori']);

        if ($id === null) {
            $this->jalankan('INSERT INTO kategori (toko_id, nama_kategori) VALUES (:t, :n)', [':t' => $this->tokoTujuan, ':n' => $src['nama_kategori']]);
            $id = (int)$this->pdo->lastInsertId();
            $this->hitung['kategori']++;
        }

        return $this->peta['kategori'][$sumberKatId] = $id;
    }

    /** Pastikan bahan baku sumber ada di tujuan; kembalikan id tujuan (0 bila bahan sumber tidak ada). */
    private function pastikanBahan(int $sumberBahanId): int
    {
        if (isset($this->peta['bahan_baku'][$sumberBahanId])) {
            return $this->peta['bahan_baku'][$sumberBahanId];
        }

        $src = $this->satu('SELECT * FROM bahan_baku WHERE id = :i AND toko_id = :t', [':i' => $sumberBahanId, ':t' => $this->tokoSumber]);

        if (!$src) {
            return 0;
        }

        $id = $this->idByNama('bahan_baku', 'nama_item', $this->tokoTujuan, (string)$src['nama_item']);

        if ($id !== null) {
            $this->peta['bahan_baku'][$sumberBahanId] = $id;
            $cocok = $this->satu('SELECT satuan FROM bahan_baku WHERE id = :i', [':i' => $id]);

            if ($cocok && mb_strtolower((string)$cocok['satuan']) !== mb_strtolower((string)$src['satuan'])) {
                $this->catatan[] = 'Bahan "' . $src['nama_item'] . '" sudah ada dengan satuan "' . $cocok['satuan'] . '" (di sumber: "' . $src['satuan'] . '"); jumlah pada resep mengikuti satuan sumber, periksa kembali.';
            }

            return $id;
        }

        // Stok SELALU nol pada bahan baru.
        $this->jalankan(
            'INSERT INTO bahan_baku (toko_id, nama_item, stok, satuan, aktif) VALUES (:t, :n, 0, :s, :a)',
            [':t' => $this->tokoTujuan, ':n' => $src['nama_item'], ':s' => $src['satuan'], ':a' => (int)$src['aktif']]
        );
        $id = (int)$this->pdo->lastInsertId();
        $this->peta['bahan_baku'][$sumberBahanId] = $id;
        $this->hitung['bahan_baku']++;

        $this->salinKonversiBahan($sumberBahanId, $id);

        // Bahan setengah jadi: resepnya ikut (bahan penyusunnya dibuat otomatis, stok 0).
        $resep = $this->satu('SELECT id, hasil_per_produksi FROM resep WHERE bahan_baku_id = :b', [':b' => $sumberBahanId]);

        if ($resep && !isset($this->sedangSalin[$sumberBahanId])) {
            $this->sedangSalin[$sumberBahanId] = true;
            $this->salinResep((int)$resep['id'], (float)$resep['hasil_per_produksi'], null, $id);
            unset($this->sedangSalin[$sumberBahanId]);
        }

        return $id;
    }

    /** Salin aturan konversi satuan sebuah bahan ke bahan tujuan (yang belum ada di tujuan saja). */
    private function salinKonversiBahan(int $sumberBahanId, int $tujuanBahanId): void
    {
        foreach ($this->semua('SELECT satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan FROM konversi_bahan_baku WHERE bahan_baku_id = :b', [':b' => $sumberBahanId]) as $k) {
            $this->jalankan(
                'INSERT IGNORE INTO konversi_bahan_baku (bahan_baku_id, satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan) VALUES (:b, :a, :t, :ja, :jt)',
                [':b' => $tujuanBahanId, ':a' => $k['satuan_asal'], ':t' => $k['satuan_tujuan'], ':ja' => $k['jumlah_asal'], ':jt' => $k['jumlah_tujuan']]
            );
        }
    }

    private function pastikanProduk(int $sumberProdukId): void
    {
        $src = $this->satu('SELECT * FROM produk WHERE id = :i AND toko_id = :t', [':i' => $sumberProdukId, ':t' => $this->tokoSumber]);

        if (!$src) {
            return;
        }

        $kategoriId = !empty($src['kategori_id']) ? $this->pastikanKategori((int)$src['kategori_id']) : 0;
        $bahanId = !empty($src['bahan_baku_id']) ? $this->pastikanBahan((int)$src['bahan_baku_id']) : 0;
        $ada = $this->idByNama('produk', 'nama_produk', $this->tokoTujuan, (string)$src['nama_produk']);

        if ($ada !== null) {
            if (!$this->perbarui) {
                $this->hitung['dilewati']++;

                return;
            }

            $this->jalankan(
                'UPDATE produk SET kategori_id = :k, bahan_baku_id = :b, deskripsi = :d, satuan = :s, mode_stok = :m, aktif = :a
                 WHERE id = :id AND toko_id = :t',
                [
                    ':k' => $kategoriId > 0 ? $kategoriId : null, ':b' => $bahanId > 0 ? $bahanId : null,
                    ':d' => $src['deskripsi'], ':s' => $src['satuan'], ':m' => $src['mode_stok'], ':a' => (int)$src['aktif'],
                    ':id' => $ada, ':t' => $this->tokoTujuan
                ]
            );
            $this->jalankan('DELETE FROM resep WHERE produk_id = :p', [':p' => $ada]);
            $this->salinResepProduk($sumberProdukId, $ada);
            $this->hitung['diperbarui']++;

            return;
        }

        // Stok SELALU nol, foto tidak disalin.
        $this->jalankan(
            'INSERT INTO produk (toko_id, kategori_id, bahan_baku_id, nama_produk, harga_jual, stok, foto_produk, deskripsi, satuan, mode_stok, aktif)
             VALUES (:t, :k, :b, :n, :h, 0, NULL, :d, :s, :m, :a)',
            [
                ':t' => $this->tokoTujuan, ':k' => $kategoriId > 0 ? $kategoriId : null, ':b' => $bahanId > 0 ? $bahanId : null,
                ':n' => $src['nama_produk'], ':h' => $src['harga_jual'], ':d' => $src['deskripsi'], ':s' => $src['satuan'],
                ':m' => $src['mode_stok'], ':a' => (int)$src['aktif']
            ]
        );
        $baru = (int)$this->pdo->lastInsertId();
        $this->hitung['produk']++;
        $this->salinResepProduk($sumberProdukId, $baru);
    }

    private function salinResepProduk(int $sumberProdukId, int $tujuanProdukId): void
    {
        $resep = $this->satu('SELECT id, hasil_per_produksi FROM resep WHERE produk_id = :p', [':p' => $sumberProdukId]);

        if ($resep) {
            $this->salinResep((int)$resep['id'], (float)$resep['hasil_per_produksi'], $tujuanProdukId, null);
        }
    }

    /** Salin satu resep (beserta item dan konversi pemakaian) ke pemilik baru: produk ATAU bahan setengah jadi di toko tujuan. */
    private function salinResep(int $sumberResepId, float $hasil, ?int $produkTujuan, ?int $bahanTujuan): void
    {
        $this->jalankan(
            'INSERT INTO resep (produk_id, bahan_baku_id, hasil_per_produksi) VALUES (:p, :b, :h)',
            [':p' => $produkTujuan, ':b' => $bahanTujuan, ':h' => $hasil]
        );
        $resepBaru = (int)$this->pdo->lastInsertId();

        foreach ($this->semua('SELECT id, bahan_baku_id, jumlah_pakai FROM item_resep WHERE resep_id = :r ORDER BY id ASC', [':r' => $sumberResepId]) as $it) {
            $bahan = $this->pastikanBahan((int)$it['bahan_baku_id']);

            if ($bahan <= 0) {
                continue;
            }

            $this->jalankan('INSERT INTO item_resep (resep_id, bahan_baku_id, jumlah_pakai) VALUES (:r, :b, :j)', [':r' => $resepBaru, ':b' => $bahan, ':j' => $it['jumlah_pakai']]);
            $itemBaru = (int)$this->pdo->lastInsertId();

            foreach ($this->semua(
                'SELECT kb.satuan_tujuan, kp.jumlah_konversi
                 FROM konversi_pemakaian_resep kp JOIN konversi_bahan_baku kb ON kb.id = kp.bahan_baku_konversi_id
                 WHERE kp.resep_item_id = :i',
                [':i' => $it['id']]
            ) as $kp) {
                $aturan = $this->satu('SELECT id FROM konversi_bahan_baku WHERE bahan_baku_id = :b AND satuan_tujuan = :s', [':b' => $bahan, ':s' => $kp['satuan_tujuan']]);

                if (!$aturan) {
                    $this->salinKonversiBahan((int)$it['bahan_baku_id'], $bahan);
                    $aturan = $this->satu('SELECT id FROM konversi_bahan_baku WHERE bahan_baku_id = :b AND satuan_tujuan = :s', [':b' => $bahan, ':s' => $kp['satuan_tujuan']]);
                }

                if ($aturan) {
                    $this->jalankan(
                        'INSERT INTO konversi_pemakaian_resep (bahan_baku_konversi_id, jumlah_konversi, resep_item_id) VALUES (:k, :j, :i)',
                        [':k' => $aturan['id'], ':j' => $kp['jumlah_konversi'], ':i' => $itemBaru]
                    );
                }
            }
        }
    }

    /* ================================================================
       TAMBAH / UBAH UNTUK CABANG TERPILIH (Multi Cabang)
       ================================================================ */

    /**
     * Tambah satu kategori / bahan baku / produk BARU ke beberapa toko sekaligus (yang namanya sudah ada di sebuah toko dilewati).
     *
     * @param int[] $tokoIds toko tujuan (sudah divalidasi milik perusahaan pelaku)
     * @param array $in jenis (kategori|bahan_baku|produk), nama, [satuan], [harga], [kategori (nama)], [jenis_stok: catat_sendiri|kelontong], [deskripsi]
     * @return string pesan sukses
     * @throws Exception pesan siap tampil
     */
    public function tambahUntukCabang(array $tokoIds, array $in): string
    {
        $tokoIds = array_values(array_unique(array_filter(array_map('intval', $tokoIds), static fn (int $i): bool => $i > 0)));

        if (!$tokoIds) {
            throw new Exception('Pilih minimal satu cabang.');
        }

        $jenis = (string)($in['jenis'] ?? '');
        $nama = trim((string)($in['nama'] ?? ''));

        if (!in_array($jenis, self::JENIS, true)) {
            throw new Exception('Pilih jenis yang akan ditambahkan.');
        }

        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new Exception('Nama wajib diisi (paling banyak 255 karakter).');
        }

        $satuan = trim((string)($in['satuan'] ?? ''));
        $harga = 0.0;

        if ($jenis !== 'kategori') {
            if ($satuan === '' || mb_strlen($satuan) > 50) {
                throw new Exception('Satuan wajib diisi (paling banyak 50 karakter), mis. pcs, botol, gelas, gram.');
            }
        }

        if ($jenis === 'produk') {
            $teks = trim((string)($in['harga'] ?? ''));

            if ($teks === '' || !is_numeric($teks) || (float)$teks < 0 || (float)$teks > 999999999999) {
                throw new Exception('Harga jual harus berupa angka (0 atau lebih).');
            }

            $harga = round((float)$teks, 2);
        }

        $kelontong = ($in['jenis_stok'] ?? 'catat_sendiri') === 'kelontong';
        $kategoriNama = trim((string)($in['kategori'] ?? ''));
        $deskripsi = trim((string)($in['deskripsi'] ?? ''));
        $dibuat = 0;
        $dilewati = [];

        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            foreach ($tokoIds as $tokoId) {
                if ($jenis === 'kategori') {
                    if ($this->idByNama('kategori', 'nama_kategori', $tokoId, $nama) !== null) {
                        $dilewati[] = $this->namaToko($tokoId);

                        continue;
                    }

                    $this->jalankan('INSERT INTO kategori (toko_id, nama_kategori) VALUES (:t, :n)', [':t' => $tokoId, ':n' => $nama]);
                    $dibuat++;

                    continue;
                }

                if ($jenis === 'bahan_baku') {
                    if ($this->idByNama('bahan_baku', 'nama_item', $tokoId, $nama) !== null) {
                        $dilewati[] = $this->namaToko($tokoId);

                        continue;
                    }

                    $this->jalankan('INSERT INTO bahan_baku (toko_id, nama_item, stok, satuan, aktif) VALUES (:t, :n, 0, :s, 1)', [':t' => $tokoId, ':n' => $nama, ':s' => $satuan]);
                    $dibuat++;

                    continue;
                }

                // produk
                if ($this->idByNama('produk', 'nama_produk', $tokoId, $nama) !== null) {
                    $dilewati[] = $this->namaToko($tokoId);

                    continue;
                }

                $kategoriId = null;

                if ($kategoriNama !== '') {
                    $kategoriId = $this->idByNama('kategori', 'nama_kategori', $tokoId, $kategoriNama);

                    if ($kategoriId === null) {
                        $this->jalankan('INSERT INTO kategori (toko_id, nama_kategori) VALUES (:t, :n)', [':t' => $tokoId, ':n' => $kategoriNama]);
                        $kategoriId = (int)$this->pdo->lastInsertId();
                    }
                }

                $bahanId = null;

                if ($kelontong) {
                    // Produk kelontong: stoknya = stok sebuah bahan baku bernama sama (dibuat bila belum ada), tanpa resep.
                    $bahanId = $this->idByNama('bahan_baku', 'nama_item', $tokoId, $nama);

                    if ($bahanId === null) {
                        $this->jalankan('INSERT INTO bahan_baku (toko_id, nama_item, stok, satuan, aktif) VALUES (:t, :n, 0, :s, 1)', [':t' => $tokoId, ':n' => $nama, ':s' => $satuan]);
                        $bahanId = (int)$this->pdo->lastInsertId();
                    }
                }

                $this->jalankan(
                    'INSERT INTO produk (toko_id, kategori_id, bahan_baku_id, nama_produk, harga_jual, stok, deskripsi, satuan, mode_stok, aktif)
                     VALUES (:t, :k, :b, :n, :h, 0, :d, :s, :m, 1)',
                    [
                        ':t' => $tokoId, ':k' => $kategoriId, ':b' => $bahanId, ':n' => $nama, ':h' => $harga,
                        ':d' => $deskripsi !== '' ? $deskripsi : null, ':s' => $satuan, ':m' => $kelontong ? 'otomatis' : 'catat_sendiri'
                    ]
                );
                $dibuat++;
            }

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        if ($dibuat === 0) {
            throw new Exception('"' . $nama . '" sudah ada di semua cabang terpilih.');
        }

        $label = ['kategori' => 'Kategori', 'bahan_baku' => 'Bahan baku', 'produk' => 'Produk'][$jenis];

        return $label . ' "' . $nama . '" ditambahkan ke ' . $dibuat . ' cabang (stok 0).'
            . ($dilewati ? ' Sudah ada di: ' . implode(', ', $dilewati) . '.' : '');
    }

    /**
     * Ubah status aktif sebuah produk milik toko (dari matriks Multi Cabang). Hanya produk di $tokoIds.
     * K9: nama dan harga produk TIDAK bisa diubah lewat jalur ini (parameter harga dihapus).
     *
     * @param int[] $tokoIds toko yang sah
     * @throws Exception
     */
    public function ubahProduk(array $tokoIds, int $tokoId, int $produkId, ?bool $aktif): string
    {
        if (!in_array($tokoId, array_map('intval', $tokoIds), true)) {
            throw new Exception('Cabang tidak valid.');
        }

        $baris = $this->satu('SELECT id, nama_produk FROM produk WHERE id = :i AND toko_id = :t', [':i' => $produkId, ':t' => $tokoId]);

        if (!$baris) {
            throw new Exception('Produk tidak ditemukan di cabang itu.');
        }

        if ($aktif !== null) {
            $this->jalankan('UPDATE produk SET aktif = :a WHERE id = :i AND toko_id = :t', [':a' => $aktif ? 1 : 0, ':i' => $produkId, ':t' => $tokoId]);
        }

        return 'Produk "' . $baris['nama_produk'] . '" di ' . $this->namaToko($tokoId) . ' diperbarui.';
    }

    /* ================================================================
       PEMBANTU
       ================================================================ */

    private function namaToko(int $tokoId): string
    {
        $r = $this->satu('SELECT nama_toko FROM toko WHERE id = :i', [':i' => $tokoId]);

        return $r ? (string)$r['nama_toko'] : 'Cabang #' . $tokoId;
    }

    private function idByNama(string $tabel, string $kolom, int $tokoId, string $nama): ?int
    {
        $baris = $this->satu("SELECT id FROM $tabel WHERE toko_id = :t AND LOWER($kolom) = LOWER(:n) ORDER BY id ASC LIMIT 1", [':t' => $tokoId, ':n' => $nama]);

        return $baris ? (int)$baris['id'] : null;
    }

    private function satu(string $sql, array $param): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($param);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    private function semua(string $sql, array $param): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function jalankan(string $sql, array $param): void
    {
        $this->pdo->prepare($sql)->execute($param);
    }
}
