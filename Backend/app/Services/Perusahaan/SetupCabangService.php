<?php

namespace App\Services\Perusahaan;

use Exception;
use PDO;
use Throwable;
use App\Services\Keuangan\AkunPembayaranService;
use App\Services\Transaksi\DiskonService;
use App\Services\Transaksi\PengaturanStrukService;

/**
 * Pengaturan (setup) yang dikelola dari halaman Multi Cabang: akun pembayaran, diskon, dan desain struk beberapa cabang sekaligus.
 * (Produk & inventaris ada di SalinInventarisService.) Transaksi dan mutasi kas TIDAK dikelola di sini: itu data harian tiap toko.
 *
 * Prinsip yang sama dengan halaman toko masing-masing: setiap cabang tetap punya datanya sendiri; operasi di sini hanya MENGULANG aturan
 * halaman toko (lewat service yang sama) untuk setiap cabang yang dipilih, dan melaporkan cabang yang gagal tanpa membatalkan yang berhasil.
 *
 * Pemanggil (SetupCabangController) wajib sudah memastikan semua $tokoIds milik perusahaan pelaku dan pelaku berhak.
 */
class SetupCabangService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Jalankan $kerja(tokoId) untuk setiap toko; kumpulkan yang berhasil dan yang gagal beserta alasannya.
     *
     * @param int[] $tokoIds
     * @return array{berhasil: int[], gagal: array<int, string>}
     */
    private function untukSetiap(array $tokoIds, callable $kerja): array
    {
        $berhasil = [];
        $gagal = [];

        foreach ($tokoIds as $tokoId) {
            try {
                $kerja((int)$tokoId);
                $berhasil[] = (int)$tokoId;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                $gagal[(int)$tokoId] = $e->getMessage();
            }
        }

        return ['berhasil' => $berhasil, 'gagal' => $gagal];
    }

    /** Kalimat ringkasan hasil operasi banyak cabang. */
    private function ringkas(string $sukses, array $hasil): string
    {
        $pesan = count($hasil['berhasil']) > 0 ? $sukses . ' di ' . count($hasil['berhasil']) . ' cabang.' : '';

        if ($hasil['gagal']) {
            $bagian = [];

            foreach ($hasil['gagal'] as $tokoId => $alasan) {
                $bagian[] = $this->namaToko($tokoId) . ': ' . $alasan;
            }

            if ($pesan === '') {
                throw new Exception(implode(' | ', $bagian));
            }

            $pesan .= ' Gagal: ' . implode(' | ', $bagian);
        }

        return $pesan;
    }

    public function namaToko(int $tokoId): string
    {
        $stmt = $this->pdo->prepare('SELECT nama_toko FROM toko WHERE id = ?');
        $stmt->execute([$tokoId]);

        return (string)($stmt->fetchColumn() ?: 'Cabang #' . $tokoId);
    }

    private function pastikanMilik(array $tokoSah, int $tokoId): void
    {
        if (!in_array($tokoId, array_map('intval', $tokoSah), true)) {
            throw new Exception('Cabang tidak valid.');
        }
    }

    /** Cabang terpilih (id) disaring ke yang sah; kosong = galat. @return int[] */
    private function pilihan(array $tokoSah, $mentah): array
    {
        $sah = array_map('intval', $tokoSah);
        $dipilih = array_values(array_unique(array_filter(
            array_map('intval', (array)$mentah),
            static fn (int $i): bool => $i > 0
        )));

        foreach ($dipilih as $id) {
            if (!in_array($id, $sah, true)) {
                throw new Exception('Ada cabang terpilih yang bukan milik perusahaan Anda.');
            }
        }

        if (!$dipilih) {
            throw new Exception('Pilih minimal satu cabang.');
        }

        return $dipilih;
    }

    /* ================================================================
       AKUN PEMBAYARAN
       ================================================================ */

    /**
     * Akun pembayaran semua cabang, dikelompokkan per toko (urut id toko), tanpa transaksi / mutasi.
     *
     * @param int[] $tokoIds
     * @return array<int, array> kunci = toko_id; isi = daftar akun
     */
    public function daftarAkun(array $tokoIds): array
    {
        $hasil = array_fill_keys(array_map('intval', $tokoIds), []);

        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $baris = $this->pdo->query(
            "SELECT id, toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama, foto_qris
             FROM akun_pembayaran WHERE toko_id IN ($in)
             ORDER BY toko_id ASC, (utama = 'iya') DESC, nama_akun ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($baris as $b) {
            $hasil[(int)$b['toko_id']][] = $b;
        }

        return $hasil;
    }

    /**
     * Tambah satu akun ke cabang-cabang terpilih. Saldo awal SELALU 0 (saldo hanya bergerak lewat mutasi kas tiap toko); foto QRIS
     * diunggah lewat halaman Akun Pembayaran cabang itu.
     *
     * @param array $in nama_akun, jenis, nomor_rekening, nama_pemilik, [utama]
     */
    public function akunTambah(array $tokoSah, array $in): string
    {
        $tokoIds = $this->pilihan($tokoSah, $in['toko_terpilih'] ?? []);
        $in['saldo'] = '0';
        $layanan = new AkunPembayaranService($this->pdo);

        return $this->ringkas('Akun ditambahkan', $this->untukSetiap($tokoIds, function (int $tokoId) use ($layanan, $in): void {
            $layanan->tangani('tambah', $tokoId, $in, []);
        }));
    }

    /**
     * Ubah data akun (nama, jenis, rekening, pemilik). Saldo TIDAK diubah dari sini (dipertahankan apa adanya).
     *
     * @param array $in akun_id, nama_akun, jenis, nomor_rekening, nama_pemilik
     */
    public function akunUbah(array $tokoSah, int $tokoId, array $in): string
    {
        $this->pastikanMilik($tokoSah, $tokoId);
        $id = (int)($in['akun_id'] ?? 0);
        $stmt = $this->pdo->prepare('SELECT saldo FROM akun_pembayaran WHERE id = ? AND toko_id = ?');
        $stmt->execute([$id, $tokoId]);
        $saldo = $stmt->fetchColumn();

        if ($saldo === false) {
            throw new Exception('Akun tidak ditemukan di cabang itu.');
        }

        $in['saldo'] = (string)$saldo;

        return (new AkunPembayaranService($this->pdo))->tangani('ubah', $tokoId, $in, []);
    }

    public function akunHapus(array $tokoSah, int $tokoId, int $akunId): string
    {
        $this->pastikanMilik($tokoSah, $tokoId);

        return (new AkunPembayaranService($this->pdo))->tangani('hapus', $tokoId, ['akun_id' => $akunId], []);
    }

    public function akunJadikanUtama(array $tokoSah, int $tokoId, int $akunId): string
    {
        $this->pastikanMilik($tokoSah, $tokoId);

        return (new AkunPembayaranService($this->pdo))->tangani('jadikan_utama', $tokoId, ['akun_id' => $akunId], []);
    }

    /**
     * Salin akun dari satu cabang ke cabang lain (yang namanya sudah ada dilewati). Saldo awal 0, bukan akun utama (kecuali tujuan
     * belum punya akun sama sekali), foto QRIS tidak ikut.
     *
     * @param array $in sumber_id, toko_terpilih[] (tujuan)
     */
    public function akunSalin(array $tokoSah, array $in): string
    {
        $sumber = (int)($in['sumber_id'] ?? 0);
        $this->pastikanMilik($tokoSah, $sumber);
        $tujuan = array_values(array_diff($this->pilihan($tokoSah, $in['toko_terpilih'] ?? []), [$sumber]));

        if (!$tujuan) {
            throw new Exception('Pilih cabang tujuan yang berbeda dari cabang sumber.');
        }

        $stmt = $this->pdo->prepare('SELECT nama_akun, nomor_rekening, nama_pemilik, jenis FROM akun_pembayaran WHERE toko_id = ? ORDER BY id ASC');
        $stmt->execute([$sumber]);
        $akun = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$akun) {
            throw new Exception('Cabang sumber belum punya akun pembayaran.');
        }

        $dibuat = 0;
        $hasil = $this->untukSetiap($tujuan, function (int $tokoId) use ($akun, &$dibuat): void {
            $punya = $this->pdo->prepare('SELECT COUNT(*) FROM akun_pembayaran WHERE toko_id = ?');
            $punya->execute([$tokoId]);
            $adaAkun = (int)$punya->fetchColumn() > 0;
            $cek = $this->pdo->prepare('SELECT id FROM akun_pembayaran WHERE toko_id = ? AND LOWER(nama_akun) = LOWER(?) LIMIT 1');
            $ins = $this->pdo->prepare(
                "INSERT INTO akun_pembayaran (toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama) VALUES (?, ?, ?, ?, ?, 0, ?)"
            );

            foreach ($akun as $a) {
                $cek->execute([$tokoId, $a['nama_akun']]);

                if ($cek->fetchColumn()) {
                    continue;
                }

                $ins->execute([$tokoId, $a['nama_akun'], $a['nomor_rekening'], $a['nama_pemilik'], $a['jenis'], $adaAkun ? 'tidak' : 'iya']);
                $adaAkun = true;
                $dibuat++;
            }
        });

        return $this->ringkas('Akun disalin (' . $dibuat . ' akun baru, saldo 0)', $hasil);
    }

    /* ================================================================
       DISKON
       ================================================================ */

    /**
     * Semua diskon cabang-cabang, beserta sasarannya (nama) dan cabang pemiliknya.
     *
     * @param int[] $tokoIds
     * @return array<int, array> kunci = toko_id; isi = daftar diskon (nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_*, aktif, sasaran[])
     */
    public function daftarDiskon(array $tokoIds): array
    {
        $hasil = array_fill_keys(array_map('intval', $tokoIds), []);

        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $baris = $this->pdo->query(
            "SELECT id, toko_id, nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari_berlaku, aktif
             FROM diskon WHERE toko_id IN ($in) ORDER BY toko_id ASC, aktif DESC, nama_diskon ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map('intval', array_column($baris, 'id'));
        $item = [];

        if ($ids) {
            $dalam = implode(',', $ids);

            foreach ($this->pdo->query(
                "SELECT it.diskon_id, it.produk_id, it.bahan_baku_id, it.jumlah_syarat,
                        COALESCE(p.nama_produk, b.nama_item) AS nama
                 FROM item_diskon it
                 LEFT JOIN produk p ON p.id = it.produk_id
                 LEFT JOIN bahan_baku b ON b.id = it.bahan_baku_id
                 WHERE it.diskon_id IN ($dalam) ORDER BY it.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $adaProduk = $r['produk_id'] !== null;
                $item[(int)$r['diskon_id']][] = [
                    'jenis' => $adaProduk ? 'produk' : 'bahan_baku', 'id' => (int)($adaProduk ? $r['produk_id'] : $r['bahan_baku_id']),
                    'jumlah' => (int)$r['jumlah_syarat'], 'nama' => $r['nama'] !== null ? (string)$r['nama'] : '(dihapus)'
                ];
            }
        }

        foreach ($baris as $b) {
            $b['sasaran'] = $item[(int)$b['id']] ?? [];
            $hasil[(int)$b['toko_id']][] = $b;
        }

        return $hasil;
    }

    /**
     * Gabungan nama sasaran (produk, bahan baku) dari cabang-cabang untuk formulir diskon (nama unik tanpa membedakan huruf besar / kecil).
     *
     * @param int[] $tokoIds
     * @return array{produk: string[], bahan_baku: string[]}
     */
    public function opsiSasaran(array $tokoIds): array
    {
        $hasil = ['produk' => [], 'bahan_baku' => []];

        if (!$tokoIds) {
            return $hasil;
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $sumber = [
            'produk' => "SELECT MIN(nama_produk) AS nama FROM produk WHERE toko_id IN ($in) AND aktif = 1 GROUP BY LOWER(nama_produk) ORDER BY nama ASC",
            'bahan_baku' => "SELECT MIN(nama_item) AS nama FROM bahan_baku WHERE toko_id IN ($in) AND aktif = 1 GROUP BY LOWER(nama_item) ORDER BY nama ASC"
        ];

        foreach ($sumber as $jenis => $sql) {
            $hasil[$jenis] = array_map('strval', $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
        }

        return $hasil;
    }

    /** Id produk / bahan baku di toko $tokoId menurut nama (tanpa membedakan huruf besar / kecil), atau null. */
    private function idSasaranByNama(string $jenis, string $nama, int $tokoId): ?int
    {
        $peta = ['produk' => ['produk', 'nama_produk'], 'bahan_baku' => ['bahan_baku', 'nama_item']];

        if (!isset($peta[$jenis])) {
            return null;
        }

        [$tabel, $kolom] = $peta[$jenis];
        $stmt = $this->pdo->prepare("SELECT id FROM $tabel WHERE toko_id = :toko_id AND LOWER($kolom) = LOWER(:nama) ORDER BY id ASC LIMIT 1");
        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    /**
     * Terjemahkan sasaran berbasis NAMA ke id di toko $tokoId.
     *
     * @param array<int, array{jenis:string, nama:string, jumlah:int}> $sasaran
     * @return array{item: array<int, array{tipe:string, id:int, qty:int}>, hilang: string[]}
     */
    private function petakanSasaran(int $tokoId, array $sasaran): array
    {
        $item = [];
        $hilang = [];

        foreach ($sasaran as $s) {
            $id = $this->idSasaranByNama($s['jenis'], $s['nama'], $tokoId);

            if ($id === null) {
                $hilang[] = $s['nama'];

                continue;
            }

            $item[] = ['tipe' => $s['jenis'], 'id' => $id, 'qty' => max(1, (int)$s['jumlah'])];
        }

        return ['item' => $item, 'hilang' => $hilang];
    }

    /**
     * Buat satu diskon baru di cabang-cabang terpilih. Sasaran dipilih lewat NAMA; cabang yang tidak punya salah satu sasaran dilewati
     * (diskon dengan sasaran tidak lengkap bisa berubah arti, terutama paket harga).
     *
     * @param array $in nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari[], toko_terpilih[],
     *                  sasaran[] ("jenis:Nama") dan jumlah[ "jenis:Nama" ] (syarat jumlah, bawaan 1)
     */
    public function diskonBuat(array $tokoSah, array $in): string
    {
        $tokoIds = $this->pilihan($tokoSah, $in['toko_terpilih'] ?? []);
        $sasaran = [];
        // Sasaran mengikuti tipe diskon: bahan_baku_kritis -> bahan baku; paket_harga / potongan_produk -> produk.
        $jenisSah = (string)($in['tipe_diskon'] ?? '') === 'bahan_baku_kritis' ? 'bahan_baku' : 'produk';

        foreach ((array)($in['sasaran'] ?? []) as $mentah) {
            if (is_string($mentah) && preg_match('/^(produk|bahan_baku):(.{1,255})$/su', $mentah, $m)) {
                if ($m[1] !== $jenisSah) {
                    throw new Exception('Sasaran tidak sesuai jenis promo: pilih ' . ($jenisSah === 'produk' ? 'produk' : 'bahan baku') . ' saja.');
                }

                $jumlah = (int)(((array)($in['jumlah'] ?? []))[$mentah] ?? 1);
                $sasaran[] = ['jenis' => $m[1], 'nama' => trim($m[2]), 'jumlah' => $jumlah > 0 ? $jumlah : 1];
            }
        }

        $layanan = new DiskonService($this->pdo);

        return $this->ringkas('Diskon dibuat', $this->untukSetiap($tokoIds, function (int $tokoId) use ($layanan, $in, $sasaran): void {
            $peta = $this->petakanSasaran($tokoId, $sasaran);

            if ($sasaran && $peta['hilang']) {
                throw new Exception('tidak punya: ' . implode(', ', $peta['hilang']));
            }

            if ($this->diskonAda($tokoId, (string)($in['nama_diskon'] ?? ''))) {
                throw new Exception('sudah ada diskon bernama itu');
            }

            $layanan->simpan($tokoId, array_merge($in, ['item_json' => json_encode($peta['item'])]));
        }));
    }

    private function diskonAda(int $tokoId, string $nama): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM diskon WHERE toko_id = ? AND LOWER(nama_diskon) = LOWER(?) LIMIT 1');
        $stmt->execute([$tokoId, trim($nama)]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Salin diskon terpilih dari satu cabang ke cabang lain. Sasaran dipetakan lewat NAMA; diskon yang sasarannya tidak lengkap di cabang
     * tujuan, atau yang namanya sudah ada di sana, dilewati dengan catatan.
     *
     * @param array $in sumber_id, diskon_ids[] (id di cabang sumber), toko_terpilih[] (tujuan)
     */
    public function diskonSalin(array $tokoSah, array $in): string
    {
        $sumber = (int)($in['sumber_id'] ?? 0);
        $this->pastikanMilik($tokoSah, $sumber);
        $tujuan = array_values(array_diff($this->pilihan($tokoSah, $in['toko_terpilih'] ?? []), [$sumber]));
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($in['diskon_ids'] ?? [])), static fn (int $i): bool => $i > 0)));

        if (!$tujuan) {
            throw new Exception('Pilih cabang tujuan yang berbeda dari cabang sumber.');
        }

        if (!$ids) {
            throw new Exception('Centang minimal satu diskon yang akan disalin.');
        }

        $semua = $this->daftarDiskon([$sumber])[$sumber] ?? [];
        $terpilih = array_values(array_filter($semua, static fn (array $d): bool => in_array((int)$d['id'], $ids, true)));

        if (!$terpilih) {
            throw new Exception('Diskon tidak ditemukan di cabang sumber.');
        }

        $layanan = new DiskonService($this->pdo);
        $catatan = [];
        $dibuat = 0;

        foreach ($tujuan as $tokoId) {
            foreach ($terpilih as $d) {
                try {
                    if ($this->diskonAda($tokoId, (string)$d['nama_diskon'])) {
                        $catatan[] = $this->namaToko($tokoId) . ' / ' . $d['nama_diskon'] . ': sudah ada';

                        continue;
                    }

                    $sasaran = array_map(static fn (array $s): array => ['jenis' => $s['jenis'], 'nama' => $s['nama'], 'jumlah' => $s['jumlah']], $d['sasaran']);
                    $peta = $this->petakanSasaran($tokoId, $sasaran);

                    if ($peta['hilang']) {
                        $catatan[] = $this->namaToko($tokoId) . ' / ' . $d['nama_diskon'] . ': tidak punya ' . implode(', ', $peta['hilang']);

                        continue;
                    }

                    $layanan->simpan($tokoId, [
                        'nama_diskon' => $d['nama_diskon'],
                        'tipe_diskon' => $d['tipe_diskon'],
                        'jenis_potongan' => $d['jenis_potongan'],
                        'nilai_potongan' => (string)(float)$d['nilai_potongan'],
                        'waktu_mulai' => $d['waktu_mulai'] ? date('Y-m-d\TH:i', strtotime((string)$d['waktu_mulai'])) : '',
                        'waktu_selesai' => $d['waktu_selesai'] ? date('Y-m-d\TH:i', strtotime((string)$d['waktu_selesai'])) : '',
                        'hari' => $d['hari_berlaku'] !== null && $d['hari_berlaku'] !== '' ? explode(',', (string)$d['hari_berlaku']) : [],
                        'item_json' => json_encode($peta['item'])
                    ]);

                    if (!(int)$d['aktif']) {
                        $stmt = $this->pdo->prepare('UPDATE diskon SET aktif = 0 WHERE toko_id = ? AND LOWER(nama_diskon) = LOWER(?)');
                        $stmt->execute([$tokoId, $d['nama_diskon']]);
                    }

                    $dibuat++;
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }

                    $catatan[] = $this->namaToko($tokoId) . ' / ' . $d['nama_diskon'] . ': ' . $e->getMessage();
                }
            }
        }

        if ($dibuat === 0) {
            throw new Exception('Tidak ada diskon yang disalin. ' . implode(' | ', $catatan));
        }

        return $dibuat . ' diskon disalin.' . ($catatan ? ' Dilewati: ' . implode(' | ', $catatan) : '');
    }

    public function diskonAktif(array $tokoSah, int $tokoId, int $diskonId, bool $aktif): string
    {
        $this->pastikanMilik($tokoSah, $tokoId);
        (new DiskonService($this->pdo))->ubahAktif($tokoId, $diskonId, $aktif);

        return $aktif ? 'Diskon dinyalakan.' : 'Diskon dimatikan.';
    }

    public function diskonHapus(array $tokoSah, int $tokoId, int $diskonId): string
    {
        $this->pastikanMilik($tokoSah, $tokoId);

        return (new DiskonService($this->pdo))->hapus($tokoId, $diskonId);
    }

    /* ================================================================
       DESAIN STRUK
       ================================================================ */

    /**
     * Desain struk efektif tiap cabang (bawaan ditimpa pengaturan cabang itu).
     *
     * @param int[] $tokoIds
     * @return array<int, array>
     */
    public function daftarStruk(array $tokoIds): array
    {
        $layanan = new PengaturanStrukService($this->pdo);
        $hasil = [];

        foreach ($tokoIds as $tokoId) {
            $hasil[(int)$tokoId] = $layanan->untukToko((int)$tokoId);
        }

        return $hasil;
    }

    /**
     * Terapkan SATU desain struk ke cabang-cabang terpilih (menimpa desain cabang itu).
     *
     * @param array $in toko_terpilih[], tampil_* , judul, teks_atas, teks_bawah, lebar_kertas, ukuran_huruf, perataan, gaya_garis
     */
    public function strukTerapkan(array $tokoSah, array $in): string
    {
        $tokoIds = $this->pilihan($tokoSah, $in['toko_terpilih'] ?? []);
        $layanan = new PengaturanStrukService($this->pdo);

        return $this->ringkas('Desain struk diterapkan', $this->untukSetiap($tokoIds, static function (int $tokoId) use ($layanan, $in): void {
            $layanan->simpan($tokoId, $in);
        }));
    }

    /** Kembalikan desain struk cabang-cabang terpilih ke bawaan. @param array $in toko_terpilih[] */
    public function strukReset(array $tokoSah, array $in): string
    {
        $tokoIds = $this->pilihan($tokoSah, $in['toko_terpilih'] ?? []);
        $layanan = new PengaturanStrukService($this->pdo);

        return $this->ringkas('Desain struk dikembalikan ke bawaan', $this->untukSetiap($tokoIds, static function (int $tokoId) use ($layanan): void {
            $layanan->reset($tokoId);
        }));
    }
}
