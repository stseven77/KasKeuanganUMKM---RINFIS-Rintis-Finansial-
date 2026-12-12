<?php

namespace App\Services\Laporan;

use PDO;
use Exception;
use DateTimeImmutable;
use App\Repositories\Laporan\LaporanRepository;

/**
 * Merakit data laporan toko (PDF / Excel) dari LaporanRepository menjadi satu struktur yang dibaca PdfLaporan dan XlsxLaporan.
 * Izin (siapa boleh mengunduh apa) diperiksa pemanggil (LaporanController); service ini hanya menyusun data yang diminta.
 *
 * Sembilan topik, selalu dalam urutan ini: riwayat_stok, riwayat_transaksi, mutasi_kas, tagihan, lalu (10-12-2026) antrian_pesanan,
 * pelanggan_member, transaksi_bahan_baku (menghasilkan DUA bagian: nota + rincian baris), pemesanan, ulasan_pelanggan.
 * Tiap topik memuat paling banyak MAKS_BARIS baris (sisanya ditandai terpotong; angka ringkasan tetap dihitung dari SELURUH data).
 *
 * Bentuk hasil susun():
 *   [
 *     'judul', 'toko_label', 'banyak_toko' (bool), 'dari', 'sampai' (Y-m-d), 'dibuat' (Y-m-d H:i:s, jam server), 'oleh',
 *     'per_toko' => (hanya banyak toko dan ada topik transaksi / mutasi) satu tabel, bentuk sama dengan satu bagian,
 *     'bagian'   => [ [ 'kunci', 'judul', 'nama_sheet', 'keterangan',
 *                       'kolom' => [ ['judul','tipe'(teks|uang|angka|tanggal|tanggalwaktu),'lebar','rata'(l|r|c),'jumlahkan'?] ],
 *                       'baris' => [ [nilai per kolom] ], 'total_baris', 'terpotong' (bool),
 *                       'ringkas' => [ [label, teks] ] ] ]
 *   ]
 */
class LaporanService
{
    /** Baris maksimum per topik yang dimuat ke berkas. */
    public const MAKS_BARIS = 10000;
    /** Rentang periode terpanjang (hari, inklusif). */
    public const MAKS_HARI = 366;

    /** Kunci topik => [judul, kunci halaman pemberi izin (HalamanService), keterangan]. Urutan = urutan di berkas. */
    public const BAGIAN = [
        'riwayat_stok' => ['Riwayat Stok', 'riwayat_stok.php', 'Pergerakan stok bahan baku dan produk pada periode ini (terlama di atas).'],
        'riwayat_transaksi' => ['Riwayat Transaksi', 'riwayat_transaksi.php', 'Transaksi yang dibayar pada periode ini. Total penjualan tidak menghitung pesanan yang dibatalkan.'],
        'mutasi_kas' => ['Mutasi Kas', 'mutasi_kas.php', 'Uang masuk dan keluar di semua akun pembayaran pada periode ini.'],
        'tagihan' => ['Tagihan', 'tagihan.php', 'Hutang, piutang, dan biaya yang dibuat atau jatuh tempo pada periode ini.'],
        'antrian_pesanan' => ['Antrian Pesanan', 'antrian_pesanan.php', 'Pesanan yang masuk antrean pada periode ini (pesan publik / QR) beserta statusnya.'],
        'pelanggan_member' => ['Pelanggan Member', 'pelanggan_member.php', 'Semua member toko. Jumlah pembelian = pemesanan berstatus selesai pada periode ini; total belanja = jumlah transaksinya.'],
        'transaksi_bahan_baku' => ['Transaksi Bahan Baku', 'transaksi_bahan_baku.php', 'Nota pembelian bahan baku pada periode ini; rincian barisnya ada pada tabel berikutnya.'],
        'pemesanan' => ['Pemesanan', 'daftar_pesanan.php', 'Pemesanan yang dibuat pada periode ini. Total = jumlah item dikali harga dikurangi diskon (item batal tidak dihitung).'],
        'ulasan_pelanggan' => ['Ulasan Pelanggan', 'feedback.php', 'Ulasan bintang dan komentar dari pelanggan yang dibuat pada periode ini.']
    ];

    private PDO $pdo;
    private LaporanRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new LaporanRepository($pdo);
    }

    /**
     * Periksa periode: tanggal Y-m-d nyata, dari <= sampai, paling lama MAKS_HARI hari.
     *
     * @throws Exception pesan siap tampil
     */
    public static function periksaPeriode(string $dari, string $sampai): void
    {
        foreach (['Tanggal awal' => $dari, 'Tanggal akhir' => $sampai] as $nama => $nilai) {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                throw new Exception($nama . ' tidak valid.');
            }
        }

        if ($sampai < $dari) {
            throw new Exception('Tanggal akhir tidak boleh lebih awal dari tanggal awal.');
        }

        $hari = (int)(new DateTimeImmutable($dari))->diff(new DateTimeImmutable($sampai))->days + 1;

        if ($hari > self::MAKS_HARI) {
            throw new Exception('Periode laporan paling lama ' . self::MAKS_HARI . ' hari. Persempit rentang tanggalnya.');
        }
    }

    /**
     * @param array<int, array{id: int|string, nama_toko: string}> $tokoList toko yang sudah lolos pemeriksaan akses (satu atau banyak)
     * @param string[] $kunciBagian topik diminta (kunci BAGIAN); urutan hasil selalu mengikuti BAGIAN
     * @throws Exception bila periode tidak sah, tidak ada toko, atau tidak ada topik
     */
    public function susun(array $tokoList, string $dari, string $sampai, array $kunciBagian, string $oleh): array
    {
        self::periksaPeriode($dari, $sampai);

        if (!$tokoList) {
            throw new Exception('Tidak ada toko yang dapat dilaporkan.');
        }

        $pilih = array_values(array_filter(array_keys(self::BAGIAN), static fn (string $k): bool => in_array($k, $kunciBagian, true)));

        if (!$pilih) {
            throw new Exception('Pilih minimal satu topik laporan.');
        }

        $ids = array_map(static fn (array $t): int => (int)$t['id'], $tokoList);
        $banyak = count($tokoList) > 1;
        $label = $banyak ? 'Semua Cabang (' . count($tokoList) . ' toko)' : (string)$tokoList[0]['nama_toko'];

        $laporan = [
            'judul' => 'Laporan Toko',
            'toko_label' => $label,
            'banyak_toko' => $banyak,
            'dari' => $dari,
            'sampai' => $sampai,
            'dibuat' => (string)$this->pdo->query('SELECT NOW()')->fetchColumn(),
            'oleh' => $oleh,
            'bagian' => []
        ];

        foreach ($pilih as $kunci) {
            switch ($kunci) {
                case 'riwayat_stok':
                    $laporan['bagian'][] = $this->bagianRiwayatStok($ids, $dari, $sampai, $banyak);
                    break;
                case 'riwayat_transaksi':
                    $laporan['bagian'][] = $this->bagianRiwayatTransaksi($ids, $dari, $sampai, $banyak);
                    break;
                case 'mutasi_kas':
                    $laporan['bagian'][] = $this->bagianMutasiKas($ids, $dari, $sampai, $banyak);
                    break;
                case 'tagihan':
                    $laporan['bagian'][] = $this->bagianTagihan($ids, $dari, $sampai, $banyak);
                    break;
                case 'antrian_pesanan':
                    $laporan['bagian'][] = $this->bagianAntrianPesanan($ids, $dari, $sampai, $banyak);
                    break;
                case 'pelanggan_member':
                    $laporan['bagian'][] = $this->bagianPelangganMember($ids, $dari, $sampai, $banyak);
                    break;
                case 'transaksi_bahan_baku':
                    $laporan['bagian'][] = $this->bagianTransaksiBahanBaku($ids, $dari, $sampai, $banyak);
                    $laporan['bagian'][] = $this->bagianRincianBahanBaku($ids, $dari, $sampai, $banyak);
                    break;
                case 'pemesanan':
                    $laporan['bagian'][] = $this->bagianPemesanan($ids, $dari, $sampai, $banyak);
                    break;
                default:
                    $laporan['bagian'][] = $this->bagianUlasan($ids, $dari, $sampai, $banyak);
            }
        }

        if ($banyak) {
            $perToko = $this->perToko($tokoList, $ids, $dari, $sampai, in_array('riwayat_transaksi', $pilih, true), in_array('mutasi_kas', $pilih, true));

            if ($perToko !== null) {
                $laporan['per_toko'] = $perToko;
            }
        }

        return $laporan;
    }

    /** Nama berkas unduhan (tanpa ekstensi), aman untuk header: laporan-toko-nama-2026-11-01_2026-11-18. */
    public static function namaBerkas(string $tokoLabel, string $dari, string $sampai): string
    {
        $slug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $tokoLabel), '-'));

        return 'laporan-' . ($slug !== '' ? substr($slug, 0, 40) : 'toko') . '-' . $dari . '_' . $sampai;
    }

    /* ================================================================
       TOPIK
       ================================================================ */

    private function bagianRiwayatStok(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['riwayat_stok'];
        $ringkas = $this->repo->ringkasStok($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->riwayatStok($ids, $dari, $sampai, self::MAKS_BARIS));

        $jenis = ['masuk' => 'Stok Masuk', 'keluar' => 'Stok Keluar', 'penyesuaian' => 'Penyesuaian', 'retur' => 'Retur'];
        $kolom = [
            ['judul' => 'Tanggal & Jam', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'Item', 'tipe' => 'teks', 'lebar' => 26, 'rata' => 'l'],
            ['judul' => 'Jenis', 'tipe' => 'teks', 'lebar' => 12, 'rata' => 'l'],
            ['judul' => 'Jumlah', 'tipe' => 'angka', 'lebar' => 10, 'rata' => 'r'],
            ['judul' => 'Satuan', 'tipe' => 'teks', 'lebar' => 8, 'rata' => 'l'],
            ['judul' => 'Stok Sebelum', 'tipe' => 'angka', 'lebar' => 11, 'rata' => 'r'],
            ['judul' => 'Stok Sesudah', 'tipe' => 'angka', 'lebar' => 11, 'rata' => 'r'],
            ['judul' => 'Keterangan', 'tipe' => 'teks', 'lebar' => 40, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $isi[] = [
                $r['dibuat_pada'],
                $r['nama_item'] ?? '(item dihapus)',
                $jenis[(string)$r['jenis_pergerakan']] ?? (string)$r['jenis_pergerakan'],
                (float)$r['jumlah'],
                $r['satuan'] ?? '',
                (float)$r['stok_sebelum'],
                (float)$r['stok_sesudah'],
                $r['keterangan'] ?? ''
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('riwayat_stok', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah pergerakan', FormatLaporan::angka((float)$ringkas['total'])],
            ['Stok masuk', FormatLaporan::angka((float)$ringkas['masuk'])],
            ['Stok keluar', FormatLaporan::angka((float)$ringkas['keluar'])],
            ['Penyesuaian', FormatLaporan::angka((float)$ringkas['penyesuaian'])],
            ['Retur', FormatLaporan::angka((float)$ringkas['retur'])]
        ]);
    }

    private function bagianRiwayatTransaksi(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['riwayat_transaksi'];
        $ringkas = $this->repo->ringkasTransaksi($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->riwayatTransaksi($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'Tanggal & Jam', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'No. Invoice', 'tipe' => 'teks', 'lebar' => 20, 'rata' => 'l'],
            ['judul' => 'Pelanggan', 'tipe' => 'teks', 'lebar' => 18, 'rata' => 'l'],
            ['judul' => 'Sumber', 'tipe' => 'teks', 'lebar' => 9, 'rata' => 'l'],
            ['judul' => 'Akun Pembayaran', 'tipe' => 'teks', 'lebar' => 16, 'rata' => 'l'],
            ['judul' => 'Item', 'tipe' => 'angka', 'lebar' => 6, 'rata' => 'r'],
            ['judul' => 'Total (Rp)', 'tipe' => 'uang', 'lebar' => 13, 'rata' => 'r'],
            ['judul' => 'Dibayar (Rp)', 'tipe' => 'uang', 'lebar' => 13, 'rata' => 'r'],
            ['judul' => 'Kembalian (Rp)', 'tipe' => 'uang', 'lebar' => 12, 'rata' => 'r'],
            ['judul' => 'Status', 'tipe' => 'teks', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Kasir', 'tipe' => 'teks', 'lebar' => 14, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $isi[] = [
                $r['tanggal_transaksi'],
                $r['nomor_invoice'],
                $r['nama_pelanggan'] ?? '-',
                ($r['sumber_pesanan'] ?? '') === 'qr_order' ? 'QR Order' : 'Kasir',
                $r['nama_akun'] ?? '(akun dihapus)',
                (float)$r['jumlah_item'],
                (float)$r['total_belanja'],
                (float)$r['jumlah_bayar'],
                (float)$r['kembalian'],
                ($r['status_pesanan'] ?? '') === 'batal' ? 'Dibatalkan' : 'Berhasil',
                $r['kasir'] ?? '-'
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('riwayat_transaksi', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Transaksi berhasil', FormatLaporan::angka((float)$ringkas['berhasil'])],
            ['Dibatalkan', FormatLaporan::angka((float)$ringkas['batal'])],
            ['Total penjualan', 'Rp ' . FormatLaporan::uang($ringkas['omzet'])]
        ]);
    }

    private function bagianMutasiKas(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['mutasi_kas'];
        $ringkas = $this->repo->ringkasMutasi($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->mutasiKas($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'Tanggal & Jam', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'Akun', 'tipe' => 'teks', 'lebar' => 17, 'rata' => 'l'],
            ['judul' => 'Sumber', 'tipe' => 'teks', 'lebar' => 26, 'rata' => 'l'],
            ['judul' => 'Masuk (Rp)', 'tipe' => 'uang', 'lebar' => 14, 'rata' => 'r', 'jumlahkan' => !$terpotong],
            ['judul' => 'Keluar (Rp)', 'tipe' => 'uang', 'lebar' => 14, 'rata' => 'r', 'jumlahkan' => !$terpotong],
            ['judul' => 'Keterangan', 'tipe' => 'teks', 'lebar' => 40, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $masuk = (float)$r['nominal_masuk'];
            $keluar = (float)$r['nominal_keluar'];

            if (!empty($r['nomor_invoice'])) {
                $sumber = ($keluar > 0 && $masuk <= 0 ? 'Pembalikan penjualan ' : 'Penjualan ') . $r['nomor_invoice'];
            } elseif (!empty($r['nama_tagihan'])) {
                $sumber = 'Tagihan: ' . $r['nama_tagihan'];
            } else {
                $sumber = 'Manual';
            }

            $isi[] = [$r['tanggal'], $r['nama_akun'] ?? '(akun dihapus)', $sumber, $masuk, $keluar, $r['keterangan'] ?? ''];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('mutasi_kas', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah mutasi', FormatLaporan::angka((float)$ringkas['total'])],
            ['Total masuk', 'Rp ' . FormatLaporan::uang($ringkas['masuk'])],
            ['Total keluar', 'Rp ' . FormatLaporan::uang($ringkas['keluar'])],
            ['Selisih', 'Rp ' . FormatLaporan::uang($ringkas['masuk'] - $ringkas['keluar'])]
        ]);
    }

    private function bagianTagihan(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['tagihan'];
        $ringkas = $this->repo->ringkasTagihan($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->tagihan($ids, $dari, $sampai, self::MAKS_BARIS));

        $jenis = ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Operasional'];
        $status = ['belum_lunas' => 'Belum Lunas', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas'];
        $kolom = [
            ['judul' => 'Dibuat', 'tipe' => 'tanggal', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Nama Tagihan', 'tipe' => 'teks', 'lebar' => 24, 'rata' => 'l'],
            ['judul' => 'Jenis', 'tipe' => 'teks', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Pihak', 'tipe' => 'teks', 'lebar' => 18, 'rata' => 'l'],
            ['judul' => 'Total (Rp)', 'tipe' => 'uang', 'lebar' => 13, 'rata' => 'r'],
            ['judul' => 'Terbayar (Rp)', 'tipe' => 'uang', 'lebar' => 13, 'rata' => 'r'],
            ['judul' => 'Sisa (Rp)', 'tipe' => 'uang', 'lebar' => 13, 'rata' => 'r'],
            ['judul' => 'Bunga (%)', 'tipe' => 'angka', 'lebar' => 7, 'rata' => 'r'],
            ['judul' => 'Jatuh Tempo', 'tipe' => 'tanggal', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Status', 'tipe' => 'teks', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Keterangan', 'tipe' => 'teks', 'lebar' => 26, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $total = (float)$r['total_nominal'];
            $sisa = (float)$r['sisa_nominal'];

            $isi[] = [
                $r['dibuat_pada'],
                $r['nama_tagihan'],
                $jenis[(string)$r['jenis']] ?? (string)$r['jenis'],
                $r['pihak'] ?? '-',
                $total,
                max(0.0, $total - $sisa),
                $sisa,
                (float)($r['bunga_persen'] ?? 0),
                $r['tenggat_waktu'],
                $status[(string)$r['status']] ?? (string)$r['status'],
                $r['keterangan'] ?? ''
            ];
        }

        $items = [['Jumlah tagihan', FormatLaporan::angka((float)$ringkas['total'])]];

        foreach ($jenis as $k => $nama) {
            if (isset($ringkas['per_jenis'][$k])) {
                $j = $ringkas['per_jenis'][$k];
                $items[] = [$nama, $j['n'] . ' (total Rp ' . FormatLaporan::uang($j['nominal']) . ', sisa Rp ' . FormatLaporan::uang($j['sisa']) . ')'];
            }
        }

        $items[] = ['Lewat jatuh tempo', FormatLaporan::angka((float)$ringkas['lewat_tenggat'])];

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('tagihan', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, $items);
    }

    /* ================================================================
       TOPIK BARU 10-12-2026
       ================================================================ */

    /** Kode lacak (32 karakter) diringkas: 8 karakter pertama huruf besar. */
    private static function kodeRingkas($kode): string
    {
        $k = trim((string)$kode);

        return $k === '' ? '-' : strtoupper(substr($k, 0, 8));
    }

    private function bagianAntrianPesanan(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['antrian_pesanan'];
        $ringkas = $this->repo->ringkasAntrian($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->antrianPesanan($ids, $dari, $sampai, self::MAKS_BARIS));

        $status = ['antri' => 'Menunggu', 'diproses' => 'Diproses', 'berhasil' => 'Berhasil', 'gagal' => 'Gagal'];
        $kolom = [
            ['judul' => 'Waktu Masuk', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'Kode Lacak', 'tipe' => 'teks', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Nama', 'tipe' => 'teks', 'lebar' => 20, 'rata' => 'l'],
            ['judul' => 'Telepon', 'tipe' => 'teks', 'lebar' => 14, 'rata' => 'l'],
            ['judul' => 'Item', 'tipe' => 'angka', 'lebar' => 6, 'rata' => 'r'],
            ['judul' => 'Status', 'tipe' => 'teks', 'lebar' => 10, 'rata' => 'l'],
            ['judul' => 'Pesan / Alasan', 'tipe' => 'teks', 'lebar' => 34, 'rata' => 'l'],
            ['judul' => 'No. Pemesanan', 'tipe' => 'teks', 'lebar' => 15, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $noPesan = '-';

            if (!empty($r['pemesanan_id'])) {
                $noPesan = '#' . (int)$r['pemesanan_id'] . (($r['nomor_antrian'] ?? null) !== null ? ' (antrian ' . (int)$r['nomor_antrian'] . ')' : '');
            }

            $isi[] = [
                $r['dibuat_pada'],
                self::kodeRingkas($r['kode_lacak'] ?? ''),
                $r['nama_pelanggan'] ?? '-',
                $r['nomor_telepon'] ?? '-',
                (float)$r['jumlah_item'],
                $status[(string)$r['status']] ?? (string)$r['status'],
                $r['pesan'] ?? '',
                $noPesan
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('antrian_pesanan', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah antrian', FormatLaporan::angka((float)$ringkas['total'])],
            ['Menunggu', FormatLaporan::angka((float)$ringkas['antri'])],
            ['Diproses', FormatLaporan::angka((float)$ringkas['diproses'])],
            ['Berhasil', FormatLaporan::angka((float)$ringkas['berhasil'])],
            ['Gagal', FormatLaporan::angka((float)$ringkas['gagal'])]
        ]);
    }

    private function bagianPelangganMember(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['pelanggan_member'];
        $ringkas = $this->repo->ringkasMember($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->pelangganMember($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'Kode Member', 'tipe' => 'teks', 'lebar' => 12, 'rata' => 'l'],
            ['judul' => 'Nama', 'tipe' => 'teks', 'lebar' => 24, 'rata' => 'l'],
            ['judul' => 'Telepon', 'tipe' => 'teks', 'lebar' => 14, 'rata' => 'l'],
            ['judul' => 'Tanggal Daftar', 'tipe' => 'tanggal', 'lebar' => 12, 'rata' => 'l'],
            ['judul' => 'Poin', 'tipe' => 'angka', 'lebar' => 8, 'rata' => 'r'],
            ['judul' => 'Jumlah Pembelian', 'tipe' => 'angka', 'lebar' => 11, 'rata' => 'r', 'jumlahkan' => !$terpotong],
            ['judul' => 'Total Belanja (Rp)', 'tipe' => 'uang', 'lebar' => 15, 'rata' => 'r', 'jumlahkan' => !$terpotong],
            ['judul' => 'Terakhir Belanja', 'tipe' => 'tanggal', 'lebar' => 12, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $isi[] = [
                $r['kode_member'] ?? '-',
                $r['nama'] ?? '-',
                $r['nomor_telepon'] ?? '-',
                $r['tanggal_daftar'],
                (float)$r['poin'],
                (float)$r['jumlah_pembelian'],
                (float)$r['total_belanja'],
                $r['terakhir_belanja']
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('pelanggan_member', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah member', FormatLaporan::angka((float)$ringkas['total'])],
            ['Total pembelian', FormatLaporan::angka((float)$ringkas['pembelian'])],
            ['Total belanja', 'Rp ' . FormatLaporan::uang($ringkas['belanja'])],
            ['Total poin', FormatLaporan::angka((float)$ringkas['poin'])]
        ]);
    }

    private function bagianTransaksiBahanBaku(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['transaksi_bahan_baku'];
        $ringkas = $this->repo->ringkasBahanBaku($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->transaksiBahanBaku($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'Tanggal', 'tipe' => 'tanggal', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'No. Nota', 'tipe' => 'teks', 'lebar' => 18, 'rata' => 'l'],
            ['judul' => 'Pihak', 'tipe' => 'teks', 'lebar' => 20, 'rata' => 'l'],
            ['judul' => 'Total Biaya (Rp)', 'tipe' => 'uang', 'lebar' => 15, 'rata' => 'r', 'jumlahkan' => !$terpotong],
            ['judul' => 'Status Stok', 'tipe' => 'teks', 'lebar' => 12, 'rata' => 'l'],
            ['judul' => 'Akun Pembayaran', 'tipe' => 'teks', 'lebar' => 16, 'rata' => 'l'],
            ['judul' => 'Catatan', 'tipe' => 'teks', 'lebar' => 30, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $isi[] = [
                $r['tanggal'],
                $r['nomor_nota'],
                $r['pihak'] ?? '-',
                (float)$r['total_biaya'],
                ($r['status_stok'] ?? '') === 'sudah_masuk' ? 'Sudah masuk' : 'Belum masuk',
                $r['nama_akun'] ?? '-',
                $r['catatan'] ?? ''
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('transaksi_bahan_baku', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah nota', FormatLaporan::angka((float)$ringkas['total'])],
            ['Total biaya', 'Rp ' . FormatLaporan::uang($ringkas['biaya'])],
            ['Sudah masuk stok', FormatLaporan::angka((float)$ringkas['sudah_masuk'])],
            ['Belum masuk stok', FormatLaporan::angka((float)$ringkas['belum_masuk'])]
        ]);
    }

    /** Tabel kedua topik transaksi bahan baku: satu baris per bahan pada setiap nota (kolom nota diulang). */
    private function bagianRincianBahanBaku(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        $ringkas = $this->repo->ringkasBahanBaku($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->rincianBahanBaku($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'No. Nota', 'tipe' => 'teks', 'lebar' => 18, 'rata' => 'l'],
            ['judul' => 'Tanggal', 'tipe' => 'tanggal', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Bahan Baku', 'tipe' => 'teks', 'lebar' => 28, 'rata' => 'l'],
            ['judul' => 'Jumlah', 'tipe' => 'angka', 'lebar' => 10, 'rata' => 'r'],
            ['judul' => 'Satuan', 'tipe' => 'teks', 'lebar' => 9, 'rata' => 'l'],
            ['judul' => 'Harga Satuan (Rp)', 'tipe' => 'uang', 'lebar' => 15, 'rata' => 'r'],
            ['judul' => 'Subtotal (Rp)', 'tipe' => 'uang', 'lebar' => 15, 'rata' => 'r', 'jumlahkan' => !$terpotong],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $snap = json_decode((string)($r['isi'] ?? ''), true);
            $snap = is_array($snap) ? $snap : [];
            $nama = trim((string)($snap['nama'] ?? '')) !== '' ? (string)$snap['nama'] : (string)($r['nama_item'] ?? '(bahan dihapus)');
            $satuan = trim((string)($snap['satuan'] ?? '')) !== '' ? (string)$snap['satuan'] : (string)($r['satuan'] ?? '');
            $jumlah = (float)$r['jumlah_input'];
            $harga = (float)$r['harga_satuan'];

            $isi[] = [$r['nomor_nota'], $r['tanggal'], $nama, $jumlah, $satuan, $harga, round($jumlah * $harga, 2)];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        $b = $this->bentuk('transaksi_bahan_baku_rinci', 'Rincian Transaksi Bahan Baku', 'Baris bahan pada setiap nota di tabel sebelumnya (subtotal = jumlah x harga satuan).', $kolom, $isi, $ringkas['baris'], $terpotong, [
            ['Jumlah baris', FormatLaporan::angka((float)$ringkas['baris'])]
        ]);
        $b['nama_sheet'] = 'Rincian Bahan Baku';

        return $b;
    }

    private function bagianPemesanan(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['pemesanan'];
        $ringkas = $this->repo->ringkasPemesanan($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->pemesanan($ids, $dari, $sampai, self::MAKS_BARIS));

        $status = ['menunggu' => 'Menunggu', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'batal' => 'Dibatalkan'];
        $kolom = [
            ['judul' => 'Tanggal & Jam', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'Kode Lacak / No. Antrian', 'tipe' => 'teks', 'lebar' => 17, 'rata' => 'l'],
            ['judul' => 'Pelanggan', 'tipe' => 'teks', 'lebar' => 20, 'rata' => 'l'],
            ['judul' => 'Telepon', 'tipe' => 'teks', 'lebar' => 14, 'rata' => 'l'],
            ['judul' => 'Sumber', 'tipe' => 'teks', 'lebar' => 9, 'rata' => 'l'],
            ['judul' => 'Status', 'tipe' => 'teks', 'lebar' => 11, 'rata' => 'l'],
            ['judul' => 'Meja', 'tipe' => 'teks', 'lebar' => 10, 'rata' => 'l'],
            ['judul' => 'Total (Rp)', 'tipe' => 'uang', 'lebar' => 14, 'rata' => 'r'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $kode = trim((string)($r['kode_lacak'] ?? '')) !== '' ? self::kodeRingkas($r['kode_lacak']) : '';
            $antri = ($r['nomor_antrian'] ?? null) !== null ? 'No. ' . (int)$r['nomor_antrian'] : '';
            $penanda = trim($kode . ($kode !== '' && $antri !== '' ? ' / ' : '') . $antri);

            $isi[] = [
                $r['tanggal'],
                $penanda !== '' ? $penanda : '-',
                $r['nama_pelanggan'] ?? '-',
                $r['nomor_telepon'] ?? '-',
                ($r['sumber_pesanan'] ?? '') === 'qr_order' ? 'QR Order' : 'Kasir',
                $status[(string)$r['status_pesanan']] ?? (string)$r['status_pesanan'],
                $r['nama_meja'] ?? '-',
                (float)$r['total']
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('pemesanan', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah pemesanan', FormatLaporan::angka((float)$ringkas['total'])],
            ['Menunggu', FormatLaporan::angka((float)$ringkas['menunggu'])],
            ['Diproses', FormatLaporan::angka((float)$ringkas['diproses'])],
            ['Selesai', FormatLaporan::angka((float)$ringkas['selesai'])],
            ['Dibatalkan', FormatLaporan::angka((float)$ringkas['batal'])],
            ['Nilai (tanpa batal)', 'Rp ' . FormatLaporan::uang($ringkas['nilai'])]
        ]);
    }

    private function bagianUlasan(array $ids, string $dari, string $sampai, bool $banyak): array
    {
        [$judul, , $ket] = self::BAGIAN['ulasan_pelanggan'];
        $ringkas = $this->repo->ringkasUlasan($ids, $dari, $sampai);
        [$baris, $terpotong] = $this->potong($this->repo->ulasanPelanggan($ids, $dari, $sampai, self::MAKS_BARIS));

        $kolom = [
            ['judul' => 'Tanggal & Jam', 'tipe' => 'tanggalwaktu', 'lebar' => 15, 'rata' => 'l'],
            ['judul' => 'No. Pesanan', 'tipe' => 'teks', 'lebar' => 13, 'rata' => 'l'],
            ['judul' => 'Pelanggan', 'tipe' => 'teks', 'lebar' => 20, 'rata' => 'l'],
            ['judul' => 'Bintang', 'tipe' => 'angka', 'lebar' => 8, 'rata' => 'r'],
            ['judul' => 'Komentar', 'tipe' => 'teks', 'lebar' => 60, 'rata' => 'l'],
        ];

        $isi = [];

        foreach ($baris as $r) {
            $isi[] = [
                $r['dibuat_pada'],
                '#' . (int)$r['pemesanan_id'] . (($r['nomor_antrian'] ?? null) !== null ? ' (antrian ' . (int)$r['nomor_antrian'] . ')' : ''),
                $r['nama_pelanggan'] ?? '-',
                (float)$r['bintang'],
                $r['komentar'] ?? ''
            ];
        }

        [$kolom, $isi] = $this->denganToko($banyak, $kolom, $isi, $baris);

        return $this->bentuk('ulasan_pelanggan', $judul, $ket, $kolom, $isi, $ringkas['total'], $terpotong, [
            ['Jumlah ulasan', FormatLaporan::angka((float)$ringkas['total'])],
            ['Rata-rata bintang', FormatLaporan::angka(round($ringkas['rata'], 2))]
        ]);
    }

    /* ================================================================
       RINGKASAN PER TOKO (laporan semua cabang)
       ================================================================ */

    /**
     * Satu baris per toko: jumlah transaksi dan omzet (bila topik transaksi dipilih), kas masuk dan keluar (bila topik mutasi
     * dipilih). Null bila tidak ada satu pun dari keduanya.
     */
    private function perToko(array $tokoList, array $ids, string $dari, string $sampai, bool $transaksi, bool $mutasi): ?array
    {
        if (!$transaksi && !$mutasi) {
            return null;
        }

        $kolom = [['judul' => 'Toko', 'tipe' => 'teks', 'lebar' => 30, 'rata' => 'l']];

        if ($transaksi) {
            $t = $this->repo->transaksiPerToko($ids, $dari, $sampai);
            $kolom[] = ['judul' => 'Transaksi Berhasil', 'tipe' => 'angka', 'lebar' => 14, 'rata' => 'r', 'jumlahkan' => true];
            $kolom[] = ['judul' => 'Omzet (Rp)', 'tipe' => 'uang', 'lebar' => 16, 'rata' => 'r', 'jumlahkan' => true];
        }

        if ($mutasi) {
            $m = $this->repo->mutasiPerToko($ids, $dari, $sampai);
            $kolom[] = ['judul' => 'Kas Masuk (Rp)', 'tipe' => 'uang', 'lebar' => 16, 'rata' => 'r', 'jumlahkan' => true];
            $kolom[] = ['judul' => 'Kas Keluar (Rp)', 'tipe' => 'uang', 'lebar' => 16, 'rata' => 'r', 'jumlahkan' => true];
        }

        $baris = [];

        foreach ($tokoList as $toko) {
            $id = (int)$toko['id'];
            $r = [(string)$toko['nama_toko']];

            if ($transaksi) {
                $r[] = (float)($t[$id]['transaksi'] ?? 0);
                $r[] = (float)($t[$id]['omzet'] ?? 0);
            }

            if ($mutasi) {
                $r[] = (float)($m[$id]['masuk'] ?? 0);
                $r[] = (float)($m[$id]['keluar'] ?? 0);
            }

            $baris[] = $r;
        }

        return [
            'kunci' => 'per_toko',
            'judul' => 'Ringkasan per Toko',
            'nama_sheet' => 'Per Toko',
            'keterangan' => 'Perbandingan angka tiap toko pada periode ini (omzet tidak menghitung pesanan dibatalkan).',
            'kolom' => $kolom,
            'baris' => $baris,
            'total_baris' => count($baris),
            'terpotong' => false,
            'ringkas' => []
        ];
    }

    /* ================================================================
       ALAT
       ================================================================ */

    /** @return array{0: array, 1: bool} baris dipotong ke MAKS_BARIS dan penanda ada sisa */
    private function potong(array $baris): array
    {
        if (count($baris) > self::MAKS_BARIS) {
            return [array_slice($baris, 0, self::MAKS_BARIS), true];
        }

        return [$baris, false];
    }

    /**
     * Laporan banyak toko: tambahkan kolom "Toko" di paling kiri (kolom dan setiap baris). Satu toko: tidak berubah.
     *
     * @param array $sumber baris asli dari database (urutannya sama dengan $isi) untuk mengambil nama_toko
     * @return array{0: array, 1: array} [kolom, baris] yang sudah berkolom toko
     */
    private function denganToko(bool $banyak, array $kolom, array $isi, array $sumber): array
    {
        if (!$banyak) {
            return [$kolom, $isi];
        }

        array_unshift($kolom, ['judul' => 'Toko', 'tipe' => 'teks', 'lebar' => 16, 'rata' => 'l']);

        foreach ($isi as $i => $r) {
            array_unshift($r, (string)$sumber[$i]['nama_toko']);
            $isi[$i] = $r;
        }

        return [$kolom, $isi];
    }

    /** Rakit satu bagian laporan. */
    private function bentuk(string $kunci, string $judul, string $ket, array $kolom, array $baris, int $total, bool $terpotong, array $ringkas): array
    {
        return [
            'kunci' => $kunci,
            'judul' => $judul,
            'nama_sheet' => $judul,
            'keterangan' => $ket,
            'kolom' => $kolom,
            'baris' => $baris,
            'total_baris' => $total,
            'terpotong' => $terpotong,
            'ringkas' => $ringkas
        ];
    }
}
