<?php

namespace App\Services\ProdukInventaris;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Repositories\ProdukInventaris\BahanBakuRepository;
use App\Repositories\ProdukInventaris\TransaksiBahanBakuRepository;
use App\Repositories\Toko\AkunPembayaranRepository;
use App\Services\Keuangan\MutasiKasService;

/**
 * Aturan bisnis transaksi bahan baku (pembelian / masuk bahan baku), SPEC K7 (10-12-2026).
 *
 *  - Nota: nomor wajib dan unik per toko; tanggal (default hari ini); pihak, catatan opsional.
 *  - Baris: bahan baku wajib dari bahan AKTIF toko; jumlah > 0 (dalam satuan bahan itu, tanpa konversi);
 *    harga satuan >= 0. Nama dan satuan disalin ke JSON snapshot dari baris bahan yang terkunci, bukan dari kiriman klien.
 *  - Total dihitung SERVER dari baris (jumlah x harga, dibulatkan ke sen). Akun pembayaran WAJIB milik toko.
 *  - Satu transaksi database: akun dikunci FOR UPDATE; nota + detail disimpan; mutasi kas KELUAR dicatat lewat
 *    MutasiKasService::catatKeluarPembelian (saldo ikut digeser dan dijaga tidak negatif).
 *  - "Langsung masuk stok" Ya: stok tiap bahan += jumlah (dijumlahkan per bahan), riwayat_stok jenis 'masuk',
 *    status sudah_masuk. Belum: status belum_masuk, stok tidak berubah. "Masukkan ke stok" (masukkanKeStok) melakukan
 *    langkah stok yang sama sekali saja: hanya bila masih belum_masuk, dengan baris nota dikunci FOR UPDATE.
 *  - Urutan kunci konsisten: akun dulu, lalu baris bahan menurut id naik, agar pemakai lain tidak saling mengunci buntu.
 *  - Tidak ada edit / hapus nota pada tahap ini.
 *
 * Semua hitungan memakai sen (bilangan bulat), bukan pecahan.
 */
class TransaksiBahanBakuService
{
    private const MAKS_BARIS = 100;
    private const MAKS_NOTA = 100;
    private const MAKS_PIHAK = 255;
    private const MAKS_CATATAN = 500;
    /** DECIMAL(15,2): 9.999.999.999.999,99 dalam sen. */
    private const MAKS_SEN = 999999999999999;
    /** Angka desimal kolom DECIMAL(15,2): hingga 13 digit di depan, 2 di belakang titik. */
    private const POLA_ANGKA = '/^\d{1,13}(\.\d{1,2})?$/';

    private PDO $pdo;
    private TransaksiBahanBakuRepository $repo;
    private BahanBakuRepository $bahan;
    private AkunPembayaranRepository $akun;
    private StokService $stok;
    private MutasiKasService $mutasi;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new TransaksiBahanBakuRepository($pdo);
        $this->bahan = new BahanBakuRepository($pdo);
        $this->akun = new AkunPembayaranRepository($pdo);
        $this->stok = new StokService($pdo);
        $this->mutasi = new MutasiKasService($pdo);
    }

    /**
     * Rentang tanggal untuk filter periode sederhana. Kunci tidak dikenal = tanpa batas.
     *
     * @return array{dari: string, sampai: string} kosong = tanpa batas
     */
    public static function rentangPeriode(string $periode): array
    {
        return match ($periode) {
            'bulan_ini' => ['dari' => date('Y-m-01'), 'sampai' => date('Y-m-t')],
            'bulan_lalu' => [
                'dari' => date('Y-m-01', strtotime('first day of last month')),
                'sampai' => date('Y-m-t', strtotime('last day of last month'))
            ],
            'tahun_ini' => ['dari' => date('Y-01-01'), 'sampai' => date('Y-12-31')],
            default => ['dari' => '', 'sampai' => '']
        };
    }

    /** Halaman daftar nota. $f: q, dari, sampai. */
    public function daftar(int $tokoId, array $f, int $halaman, int $perHalaman): array
    {
        return $this->repo->daftar($tokoId, $f, $halaman, $perHalaman);
    }

    /** Akun pembayaran toko untuk pilihan di form (utama dulu). */
    public function akunToko(int $tokoId): array
    {
        $hasil = [];

        foreach ($this->akun->daftarByToko($tokoId) as $a) {
            $hasil[] = [
                'id' => (int)$a['id'],
                'nama' => (string)$a['nama_akun'],
                'jenis' => (string)$a['jenis'],
                'saldo' => (float)$a['saldo']
            ];
        }

        return $hasil;
    }

    /** Bahan baku aktif toko untuk pilihan di baris form. */
    public function bahanAktif(int $tokoId): array
    {
        $hasil = [];

        foreach ($this->repo->bahanAktif($tokoId) as $b) {
            $hasil[] = [
                'id' => (int)$b['id'],
                'nama' => (string)$b['nama_item'],
                'satuan' => (string)$b['satuan']
            ];
        }

        return $hasil;
    }

    /**
     * Detail satu nota: header + baris. Nama dan satuan diambil dari JSON snapshot (tetap tampil walau bahannya dihapus).
     *
     * @return array{nota: array, baris: array}
     */
    public function detail(int $tokoId, int $id): array
    {
        $nota = $this->repo->headerDenganAkun($id, $tokoId);

        if (!$nota) {
            throw new Exception('Transaksi bahan baku tidak ditemukan.');
        }

        $baris = [];

        foreach ($this->repo->detailBaris($id) as $d) {
            $isi = json_decode((string)$d['isi'], true);
            $isi = is_array($isi) ? $isi : [];
            $jumlah = (string)$d['jumlah_input'];
            $harga = (string)$d['harga_satuan'];

            $baris[] = [
                'id' => (int)$d['id'],
                'bahan_baku_id' => $d['bahan_baku_id'] !== null ? (int)$d['bahan_baku_id'] : null,
                'nama' => (string)($isi['nama'] ?? 'Bahan baku'),
                'satuan' => (string)($isi['satuan'] ?? ''),
                'jumlah' => (float)$jumlah,
                'harga_satuan' => (float)$harga,
                'subtotal' => self::subtotalSen($jumlah, $harga) / 100
            ];
        }

        return [
            'nota' => [
                'id' => (int)$nota['id'],
                'nomor_nota' => (string)$nota['nomor_nota'],
                'pihak' => (string)($nota['pihak'] ?? ''),
                'tanggal' => (string)$nota['tanggal'],
                'total' => (float)$nota['total_biaya'],
                'catatan' => (string)($nota['catatan'] ?? ''),
                'status_stok' => (string)$nota['status_stok'],
                'masuk_stok_pada' => $nota['masuk_stok_pada'] !== null ? (string)$nota['masuk_stok_pada'] : null,
                'akun' => $nota['akun_nama'] !== null ? (string)$nota['akun_nama'] : ''
            ],
            'baris' => $baris
        ];
    }

    /**
     * Catat nota pembelian baru dalam SATU transaksi database.
     *
     * @param array $in kiriman form: nomor_nota, pihak, tanggal, catatan, akun_id, langsung_masuk (ya|belum), items (JSON)
     * @return array{id: int, pesan: string}
     * @throws Exception bila ada aturan yang dilanggar (pesan untuk pengguna)
     */
    public function simpan(int $tokoId, array $in): array
    {
        $v = $this->validasi($tokoId, $in);

        $this->pdo->beginTransaction();

        $id = 0;
        $totalSen = 0;

        try {
            // Akun dikunci lebih dulu (urutan kunci sama dengan Mutasi Kas), lalu bahan urut id.
            if (!$this->akun->cari($v['akun_id'], $tokoId, true)) {
                throw new Exception('Akun pembayaran tidak ditemukan pada toko ini. Pilih akun milik toko ini.');
            }

            if ($this->repo->nomorNotaAda($tokoId, $v['nomor'])) {
                throw new Exception('Nomor nota "' . $v['nomor'] . '" sudah dipakai. Gunakan nomor lain.');
            }

            $bahan = $this->kunciBahan($tokoId, array_column($v['baris'], 'bahan_id'));
            $detail = [];

            foreach ($v['baris'] as $i => $b) {
                $row = $bahan[$b['bahan_id']] ?? null;

                if ($row === null) {
                    throw new Exception('Baris ke-' . ($i + 1) . ': bahan baku tidak ditemukan atau sudah tidak aktif. Pilih dari daftar bahan aktif.');
                }

                $totalSen += self::subtotalSen($b['jumlah'], $b['harga']);

                if ($totalSen > self::MAKS_SEN) {
                    throw new Exception('Total nota terlalu besar.');
                }

                $detail[] = ['b' => $b, 'row' => $row];
            }

            $id = $this->repo->tambahNota(
                $tokoId,
                $v['nomor'],
                $v['pihak'] !== '' ? $v['pihak'] : null,
                $v['tanggal'],
                self::dariSen($totalSen),
                $v['catatan'] !== '' ? $v['catatan'] : null,
                $v['langsung_masuk']
            );

            foreach ($detail as $d) {
                $isi = json_encode([
                    'nama' => (string)$d['row']['nama_item'],
                    'satuan' => (string)$d['row']['satuan'],
                    'jumlah' => (float)$d['b']['jumlah'],
                    'harga_satuan' => (float)$d['b']['harga']
                ], JSON_UNESCAPED_UNICODE);

                $this->repo->tambahDetail($id, $d['b']['bahan_id'], (string)$isi, $d['b']['jumlah'], $d['b']['harga']);
            }

            if ($v['langsung_masuk']) {
                $this->tambahStok($tokoId, $v['nomor'], $v['baris']);
            }

            $this->mutasi->catatKeluarPembelian($tokoId, $v['akun_id'], $totalSen, $id, 'Pembelian bahan baku nota ' . $v['nomor']);

            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->batalkan();

            if (str_contains($e->getMessage(), 'uk_transaksi_bb_nota')) {
                throw new Exception('Nomor nota "' . $v['nomor'] . '" sudah dipakai. Gunakan nomor lain.');
            }

            throw $e;
        } catch (Throwable $e) {
            $this->batalkan();

            throw $e;
        }

        $pesan = 'Transaksi bahan baku nota ' . $v['nomor'] . ' dicatat.'
            . ($v['langsung_masuk']
                ? ' Stok bahan sudah bertambah.'
                : ' Stok belum bertambah; tekan "Masukkan ke stok" saat barang sudah diterima.')
            . ($totalSen > 0 ? ' Uang keluar ' . self::rupiah($totalSen) . ' dicatat di Mutasi Kas.' : '');

        return ['id' => $id, 'pesan' => $pesan];
    }

    /**
     * Masukkan stok nota yang masih belum_masuk. Satu transaksi database; nota dikunci FOR UPDATE dan hanya
     * diproses bila statusnya masih belum_masuk, jadi klik ganda tidak menambah stok dua kali.
     */
    public function masukkanKeStok(int $tokoId, int $id): string
    {
        $this->pdo->beginTransaction();

        $nomor = '';

        try {
            $nota = $this->repo->cari($id, $tokoId, true);

            if (!$nota) {
                throw new Exception('Transaksi bahan baku tidak ditemukan.');
            }

            if ($nota['status_stok'] !== 'belum_masuk') {
                throw new Exception('Stok nota ini sudah pernah dimasukkan.');
            }

            $nomor = (string)$nota['nomor_nota'];
            $baris = [];

            foreach ($this->repo->detailBaris($id) as $d) {
                if ($d['bahan_baku_id'] === null) {
                    throw new Exception('Ada baris bahan baku yang sudah dihapus, nota ini tidak dapat dimasukkan ke stok.');
                }

                $baris[] = ['bahan_id' => (int)$d['bahan_baku_id'], 'jumlah' => (string)$d['jumlah_input']];
            }

            $this->tambahStok($tokoId, $nomor, $baris);

            if (!$this->repo->tandaiSudahMasuk($id, $tokoId)) {
                throw new Exception('Stok nota ini sudah pernah dimasukkan.');
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->batalkan();

            throw $e;
        }

        return 'Stok bahan baku dari nota ' . $nomor . ' sudah ditambahkan.';
    }

    /* ------------------------------------------------------------------
       Bagian dalam
       ------------------------------------------------------------------ */

    /**
     * Tambah stok tiap bahan dengan jumlah barisnya (dijumlahkan bila bahan sama). Bahan dikunci FOR UPDATE menurut id naik.
     * Dipanggil hanya di dalam transaksi database.
     *
     * @param array $baris [bahan_id => int, jumlah => teks desimal]
     */
    private function tambahStok(int $tokoId, string $nomor, array $baris): void
    {
        $per = [];

        foreach ($baris as $b) {
            $kunci = (int)$b['bahan_id'];
            $per[$kunci] = ($per[$kunci] ?? 0) + self::kesenTeks((string)$b['jumlah']);
        }

        ksort($per);

        foreach ($per as $bahanId => $tambah) {
            $row = $this->bahan->cari($bahanId, $tokoId, true);

            if (!$row) {
                throw new Exception('Bahan baku tidak ditemukan pada toko ini.');
            }

            if ((int)$row['aktif'] !== 1) {
                throw new Exception('Bahan baku "' . $row['nama_item'] . '" sudah tidak aktif, stoknya tidak dapat ditambah.');
            }

            $sebelum = self::kesenTeks((string)$row['stok']);
            $sesudah = $sebelum + $tambah;

            if ($sesudah > self::MAKS_SEN) {
                throw new Exception('Stok "' . $row['nama_item'] . '" akan melewati batas yang dapat disimpan.');
            }

            $this->bahan->setStok($bahanId, $tokoId, (float)self::dariSen($sesudah));

            $this->stok->catatRiwayatBahan(
                $bahanId,
                'masuk',
                (float)$tambah / 100,
                (float)$sebelum / 100,
                (float)$sesudah / 100,
                'Transaksi bahan baku nota ' . $nomor
            );
        }
    }

    /**
     * Kunci baris bahan (FOR UPDATE, urut id naik) dan kembalikan yang ada dan aktif: id => baris.
     *
     * @return array<int, array>
     */
    private function kunciBahan(int $tokoId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        $hasil = [];

        foreach ($ids as $id) {
            $row = $this->bahan->cari($id, $tokoId, true);

            if ($row && (int)$row['aktif'] === 1) {
                $hasil[$id] = $row;
            }
        }

        return $hasil;
    }

    /**
     * Periksa kiriman form dan kembalikan bentuk yang sudah dirapikan. Tidak menyentuh database.
     *
     * @return array{nomor: string, pihak: string, tanggal: string, akun_id: int, catatan: string, langsung_masuk: bool, baris: array}
     */
    private function validasi(int $tokoId, array $in): array
    {
        if ($tokoId <= 0) {
            throw new Exception('Toko tidak valid.');
        }

        $nomor = self::teks($in['nomor_nota'] ?? '');

        if ($nomor === '') {
            throw new Exception('Nomor nota wajib diisi.');
        }

        if (self::panjang($nomor) > self::MAKS_NOTA) {
            throw new Exception('Nomor nota maksimal ' . self::MAKS_NOTA . ' karakter.');
        }

        $pihak = self::teks($in['pihak'] ?? '');

        if (self::panjang($pihak) > self::MAKS_PIHAK) {
            throw new Exception('Nama pihak maksimal ' . self::MAKS_PIHAK . ' karakter.');
        }

        $catatan = self::teks($in['catatan'] ?? '');

        if (self::panjang($catatan) > self::MAKS_CATATAN) {
            throw new Exception('Catatan maksimal ' . self::MAKS_CATATAN . ' karakter.');
        }

        $tanggal = self::teks($in['tanggal'] ?? '');

        if ($tanggal === '') {
            $tanggal = date('Y-m-d');
        }

        if (!self::tanggalValid($tanggal)) {
            throw new Exception('Tanggal nota tidak valid.');
        }

        $akunId = (int)self::teks($in['akun_id'] ?? '0');

        if ($akunId <= 0) {
            throw new Exception('Pilih akun pembayaran tempat uang keluar untuk pembelian ini.');
        }

        $pilihan = self::teks($in['langsung_masuk'] ?? '');

        if (!in_array($pilihan, ['ya', 'belum'], true)) {
            throw new Exception('Pilih apakah bahan langsung masuk stok (Ya / Belum).');
        }

        $items = json_decode(self::teks($in['items'] ?? ''), true);

        if (!is_array($items) || $items === []) {
            throw new Exception('Tambahkan minimal satu baris bahan baku.');
        }

        if (count($items) > self::MAKS_BARIS) {
            throw new Exception('Satu nota maksimal ' . self::MAKS_BARIS . ' baris.');
        }

        $baris = [];

        foreach (array_values($items) as $i => $it) {
            $no = $i + 1;

            if (!is_array($it)) {
                throw new Exception('Baris ke-' . $no . ' tidak valid.');
            }

            $bahanId = (int)self::teks($it['bahan_baku_id'] ?? '0');

            if ($bahanId <= 0) {
                throw new Exception('Baris ke-' . $no . ': pilih bahan baku.');
            }

            $jumlah = self::teks($it['jumlah'] ?? '');

            if (!preg_match(self::POLA_ANGKA, $jumlah) || self::kesenTeks($jumlah) <= 0) {
                throw new Exception('Baris ke-' . $no . ': jumlah harus lebih dari 0 (maksimal 2 angka di belakang titik).');
            }

            $harga = self::teks($it['harga_satuan'] ?? '');

            if (!preg_match(self::POLA_ANGKA, $harga)) {
                throw new Exception('Baris ke-' . $no . ': harga satuan tidak valid (isi 0 atau lebih).');
            }

            $baris[] = ['bahan_id' => $bahanId, 'jumlah' => $jumlah, 'harga' => $harga];
        }

        return [
            'nomor' => $nomor,
            'pihak' => $pihak,
            'tanggal' => $tanggal,
            'akun_id' => $akunId,
            'catatan' => $catatan,
            'langsung_masuk' => $pilihan === 'ya',
            'baris' => $baris
        ];
    }

    private function batalkan(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /* ------------------------------------------------------------------
       Bantuan (sen = bilangan bulat; 1 rupiah = 100 sen)
       ------------------------------------------------------------------ */

    /** Subtotal baris dalam sen: jumlah x harga, dibulatkan ke sen terdekat. Melebihi batas -> galat. */
    private static function subtotalSen(string $jumlah, string $harga): int
    {
        // kali = jumlah(sen) x harga(sen) = jumlah x harga x 10.000; bila meluap, PHP menghasilkan float.
        $kali = self::kesenTeks($jumlah) * self::kesenTeks($harga);

        if (!is_int($kali) || $kali > PHP_INT_MAX - 50) {
            throw new Exception('Subtotal baris terlalu besar.');
        }

        $sen = intdiv($kali + 50, 100);

        if ($sen > self::MAKS_SEN) {
            throw new Exception('Subtotal baris terlalu besar.');
        }

        return $sen;
    }

    /** Teks angka (sudah lolos POLA_ANGKA atau dari database) -> sen. */
    private static function kesenTeks(string $teks): int
    {
        $bagian = explode('.', $teks, 2);
        $bulat = (int)$bagian[0];
        $pecah = isset($bagian[1]) ? (int)str_pad(substr($bagian[1], 0, 2), 2, '0', STR_PAD_RIGHT) : 0;

        return $bulat * 100 + $pecah;
    }

    /** Sen -> teks desimal untuk database, mis. 4500050 -> "45000.50". */
    private static function dariSen(int $sen): string
    {
        return intdiv($sen, 100) . '.' . str_pad((string)($sen % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Sen -> "Rp 1.250.000" (dua desimal hanya bila ada sen). */
    private static function rupiah(int $sen): string
    {
        return 'Rp ' . number_format($sen / 100, $sen % 100 === 0 ? 0 : 2, ',', '.');
    }

    /** Nilai kiriman sebagai teks bersih; larik / objek dianggap kosong. */
    private static function teks($nilai): string
    {
        return is_scalar($nilai) ? trim((string)$nilai) : '';
    }

    private static function tanggalValid(string $tanggal): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return false;
        }

        return checkdate((int)substr($tanggal, 5, 2), (int)substr($tanggal, 8, 2), (int)substr($tanggal, 0, 4));
    }

    private static function panjang(string $teks): int
    {
        return function_exists('mb_strlen') ? mb_strlen($teks) : strlen($teks);
    }
}
