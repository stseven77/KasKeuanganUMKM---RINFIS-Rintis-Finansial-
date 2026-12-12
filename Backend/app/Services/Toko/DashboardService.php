<?php

namespace App\Services\Toko;

use PDO;
use DateTimeImmutable;
use App\Repositories\Toko\DashboardRepository;
use App\Repositories\Toko\TokoRepository;
use App\Services\ProdukInventaris\KetersediaanService;

/**
 * Menyusun SEMUA angka dashboard toko dari data nyata (menggantikan angka contoh di halaman dan dashboard.js lama).
 * Definisi angka ada di kepala DashboardRepository. Tanggal "hari ini" mengikuti server MySQL.
 *
 * Produk "hampir habis": produk aktif yang stok tersedianya <= BATAS_STOK_TIPIS (5), sama dengan label "Menipis"
 * di halaman Produk; stok tersedia dihitung KetersediaanService (resep dan bahan beresep ikut diperhitungkan, sama
 * dengan Kasir). Banner peringatan menambahkan bahan baku aktif yang stok tersedianya habis (<= 0), sama dengan
 * "Habis" di halaman Bahan Baku. Database tidak punya kolom batas minimum stok per item.
 */
class DashboardService
{
    public const BATAS_STOK_TIPIS = 5;

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    private const RENTANG = ['hari_ini', '7_hari', '30_hari', '1_tahun'];

    private PDO $pdo;
    private DashboardRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new DashboardRepository($pdo);
    }

    /** Rentang grafik yang sah. */
    public static function rentangSah(string $r): bool
    {
        return in_array($r, self::RENTANG, true);
    }

    /**
     * Semua data dashboard satu toko.
     *
     * @param int|null $perusahaanId id PERUSAHAAN owner bila yang membuka adalah owner utama (untuk "cabang omzet tertinggi"), selain itu null
     */
    public function muat(int $tokoId, ?int $perusahaanId = null): array
    {
        $now = $this->repo->sekarangDb();
        $hari = $now['tanggal'];
        $kemarin = (new DateTimeImmutable($hari))->modify('-1 day')->format('Y-m-d');
        $dari30 = (new DateTimeImmutable($hari))->modify('-29 day')->format('Y-m-d');

        $jual = $this->repo->penjualanHari($tokoId, $hari);
        $jualKemarin = $this->repo->penjualanHari($tokoId, $kemarin);
        $kas = $this->repo->arusKasHari($tokoId, $hari);
        $saldo = $this->repo->saldoKas($tokoId);

        $omzet = $jual['omzet'];
        $pengeluaran = $kas['keluar_operasional'];
        $laba = $omzet - $pengeluaran;

        $perubahan = $jualKemarin['omzet'] > 0 ? ($omzet - $jualKemarin['omzet']) / $jualKemarin['omzet'] * 100 : null;
        $margin = $omzet > 0 ? $laba / $omzet * 100 : null;

        $bayar = $this->repo->komposisiBayarHari($tokoId, $hari);
        $totalBayar = $bayar['tunai'] + $bayar['non_tunai'];
        $persenNonTunai = $totalBayar > 0 ? $bayar['non_tunai'] / $totalBayar * 100 : null;

        $pelanggan = $this->repo->pelangganHari($tokoId, $hari);
        $persenKembali = $pelanggan['dikenal'] > 0 ? $pelanggan['kembali'] / $pelanggan['dikenal'] * 100 : null;

        $stok = $this->stokKritis($tokoId);
        $pesanan = $this->repo->pesananAktif($tokoId);
        $teratas = $this->repo->produkTerlaris($tokoId, $dari30, $hari, 3);

        return [
            'hari' => $hari,
            'jam_sekarang' => $now['jam'],
            'omzet' => $omzet,
            'transaksi' => $jual['transaksi'],
            'omzet_kemarin' => $jualKemarin['omzet'],
            'perubahan_persen' => $perubahan,
            'pengeluaran' => $pengeluaran,
            'jumlah_pengeluaran' => $kas['jumlah_keluar'],
            'laba' => $laba,
            'margin_persen' => $margin,
            'uang_masuk' => $kas['masuk'] - $kas['pembalikan'],
            'saldo_kas' => $saldo['saldo'],
            'jumlah_akun' => $saldo['akun'],
            'stok' => $stok,
            'rata_rata_transaksi' => $jual['transaksi'] > 0 ? $omzet / $jual['transaksi'] : 0.0,
            'pelanggan' => $pelanggan,
            'persen_kembali' => $persenKembali,
            'bayar' => $bayar + ['persen_non_tunai' => $persenNonTunai],
            'jam_teramai' => $this->repo->jamTeramai($tokoId, $dari30, $hari),
            'pesanan_aktif' => $pesanan,
            'produk_terlaris' => $teratas,
            'transaksi_terbaru' => $this->repo->transaksiTerbaru($tokoId, 5),
            'aktivitas' => $this->aktivitas($tokoId, $hari),
            'staf' => $this->repo->stafToko($tokoId, $hari),
            'cabang_tertinggi' => $perusahaanId !== null ? $this->cabangTertinggi($perusahaanId, $hari) : null
        ];
    }

    /**
     * Stok kritis toko: produk aktif dengan stok tersedia <= BATAS_STOK_TIPIS, dan bahan baku aktif yang habis.
     *
     * @return array{produk: int, produk_habis: int, bahan_habis: int, total: int, contoh: string[]}
     */
    public function stokKritis(int $tokoId): array
    {
        $graf = (new KetersediaanService($this->pdo))->muatGrafStok($tokoId);
        $produk = 0;
        $produkHabis = 0;
        $contoh = [];

        foreach ($this->repo->produkAktif($tokoId) as $p) {
            $tersedia = KetersediaanService::stokProdukTersedia($graf, $p);

            if ($tersedia <= self::BATAS_STOK_TIPIS) {
                $produk++;

                if ($tersedia <= 0) {
                    $produkHabis++;
                }

                if (count($contoh) < 4) {
                    $contoh[] = (string)$p['nama_produk'];
                }
            }
        }

        $bahanHabis = 0;

        foreach ($graf['bahan'] as $id => $b) {
            if ((int)$b['aktif'] === 1 && KetersediaanService::stokBahanTersedia($graf, (int)$id) <= 0) {
                $bahanHabis++;

                if (count($contoh) < 4) {
                    $contoh[] = (string)$b['nama_item'];
                }
            }
        }

        return [
            'produk' => $produk,
            'produk_habis' => $produkHabis,
            'bahan_habis' => $bahanHabis,
            'total' => $produk + $bahanHabis,
            'contoh' => $contoh
        ];
    }

    /**
     * Cabang dengan omzet hari ini tertinggi di antara toko milik PERUSAHAAN yang sama (23-11-2026); null bila owner hanya punya satu toko atau
     * belum ada penjualan hari ini di mana pun.
     *
     * @return array{nama: string, omzet: float}|null
     */
    private function cabangTertinggi(int $perusahaanId, string $hari): ?array
    {
        $toko = (new TokoRepository($this->pdo))->milikPerusahaan($perusahaanId);

        if (count($toko) < 2) {
            return null;
        }

        $terbaik = null;

        foreach ($toko as $t) {
            $omzet = $this->repo->penjualanHari((int)$t['id'], $hari)['omzet'];

            if ($omzet > 0 && ($terbaik === null || $omzet > $terbaik['omzet'])) {
                $terbaik = ['nama' => (string)$t['nama_toko'], 'omzet' => $omzet];
            }
        }

        return $terbaik;
    }

    /**
     * Lima aktivitas terbaru: riwayat pesanan (tanpa baris "dibayar", sudah terwakili transaksi), pergerakan stok, dan
     * transaksi; digabung lalu diurutkan dari yang terbaru.
     *
     * @return array<int, array{waktu: string, ikon: string, teks: string}> waktu sudah berformat ("14.05" atau "17/11 14.05")
     */
    private function aktivitas(int $tokoId, string $hari): array
    {
        $a = $this->repo->aktivitas($tokoId, 8);
        $daftar = [];

        foreach ($a['pesanan'] as $r) {
            $aksi = (string)$r['aksi'];

            if ($aksi === 'dibayar') {
                continue;
            }

            $nomor = ($r['nomor_antrian'] ?? '') !== '' && $r['nomor_antrian'] !== null ? ' #' . $r['nomor_antrian'] : '';
            $ket = trim((string)($r['keterangan'] ?? ''));
            $teks = 'Pesanan' . $nomor . ' ' . str_replace('_', ' ', $aksi) . ($ket !== '' ? ': ' . $ket : '');

            if (!empty($r['pelaku'])) {
                $teks .= ' (' . $r['pelaku'] . ')';
            }

            $daftar[] = ['t' => (string)$r['dibuat_pada'], 'ikon' => 'fa-bag-shopping', 'teks' => $teks];
        }

        $jenis = ['masuk' => 'masuk', 'keluar' => 'keluar', 'penyesuaian' => 'disesuaikan', 'retur' => 'diretur'];

        foreach ($a['stok'] as $r) {
            $jml = rtrim(rtrim(number_format((float)$r['jumlah'], 2, ',', '.'), '0'), ',');
            $daftar[] = [
                't' => (string)$r['dibuat_pada'],
                'ikon' => 'fa-boxes-stacked',
                'teks' => 'Stok ' . (string)($r['nama_item'] ?? '-') . ' ' . ($jenis[(string)$r['jenis_pergerakan']] ?? (string)$r['jenis_pergerakan'])
                    . ' ' . $jml . ' ' . (string)($r['satuan'] ?? '')
            ];
        }

        foreach ($a['transaksi'] as $r) {
            $daftar[] = [
                't' => (string)$r['tanggal_transaksi'],
                'ikon' => 'fa-receipt',
                'teks' => 'Transaksi ' . (string)$r['nomor_invoice'] . ' Rp' . number_format((float)$r['total_belanja'], 0, ',', '.') . ' selesai'
            ];
        }

        usort($daftar, static fn (array $x, array $y): int => strcmp($y['t'], $x['t']));
        $hasil = [];

        foreach (array_slice($daftar, 0, 5) as $d) {
            $hasil[] = ['waktu' => self::formatWaktu($d['t'], $hari), 'ikon' => $d['ikon'], 'teks' => trim($d['teks'])];
        }

        return $hasil;
    }

    /** "14.05" bila tanggalnya hari ini, selain itu "17/11 14.05". */
    public static function formatWaktu(string $waktu, string $hari): string
    {
        $t = strtotime($waktu);

        if ($t === false) {
            return '-';
        }

        return substr($waktu, 0, 10) === $hari ? date('H.i', $t) : date('d/m H.i', $t);
    }

    /**
     * Deret data grafik untuk satu rentang. Semua metrik dikirim sekaligus (pindah metrik tanpa permintaan baru).
     *
     * @return array{rentang: string, labels: string[], omzet: float[], profit: float[], pengeluaran: float[], transaksi: int[], produk_terjual: int[]}
     */
    public function grafik(int $tokoId, string $rentang): array
    {
        if (!self::rentangSah($rentang)) {
            $rentang = '7_hari';
        }

        $now = $this->repo->sekarangDb();
        $hari = new DateTimeImmutable($now['tanggal']);
        $besok = $hari->modify('+1 day');

        if ($rentang === 'hari_ini') {
            $jenis = 'jam';
            $dari = $hari;
            $sebelum = $besok;
        } elseif ($rentang === '1_tahun') {
            $jenis = 'bulan';
            $dari = $hari->modify('first day of this month')->modify('-11 month');
            $sebelum = $hari->modify('first day of next month');
        } else {
            $jenis = 'hari';
            $dari = $hari->modify($rentang === '7_hari' ? '-6 day' : '-29 day');
            $sebelum = $besok;
        }

        $ekspresi = [
            'jam' => ['HOUR(t.tanggal_transaksi)', 'HOUR(m.tanggal)'],
            'hari' => ['DATE(t.tanggal_transaksi)', 'DATE(m.tanggal)'],
            'bulan' => ["DATE_FORMAT(t.tanggal_transaksi, '%Y-%m')", "DATE_FORMAT(m.tanggal, '%Y-%m')"]
        ][$jenis];

        $a = $dari->format('Y-m-d') . ' 00:00:00';
        $b = $sebelum->format('Y-m-d') . ' 00:00:00';

        $jual = $this->repo->penjualanKelompok($tokoId, $ekspresi[0], $a, $b);
        $terjual = $this->repo->terjualKelompok($tokoId, $ekspresi[0], $a, $b);
        $keluar = $this->repo->pengeluaranKelompok($tokoId, $ekspresi[1], $a, $b);

        // Kunci kelompok + label, urut waktu.
        $kunci = [];
        $label = [];

        if ($jenis === 'jam') {
            $jamData = array_map('intval', array_merge(array_keys($jual), array_keys($keluar)));
            $awal = min(8, $jamData ? min($jamData) : 8);
            $akhir = max($now['jam'], $jamData ? max($jamData) : 0);

            for ($j = $awal; $j <= min(23, $akhir); $j++) {
                $kunci[] = (string)$j;
                $label[] = sprintf('%02d:00', $j);
            }
        } elseif ($jenis === 'hari') {
            for ($d = $dari; $d < $sebelum; $d = $d->modify('+1 day')) {
                $kunci[] = $d->format('Y-m-d');
                $label[] = (int)$d->format('j') . ' ' . self::BULAN[(int)$d->format('n') - 1];
            }
        } else {
            for ($d = $dari; $d < $sebelum; $d = $d->modify('+1 month')) {
                $kunci[] = $d->format('Y-m');
                $label[] = self::BULAN[(int)$d->format('n') - 1] . ' ' . $d->format('y');
            }
        }

        $hasil = ['rentang' => $rentang, 'labels' => $label, 'omzet' => [], 'profit' => [], 'pengeluaran' => [], 'transaksi' => [], 'produk_terjual' => []];

        foreach ($kunci as $k) {
            $o = $jual[$k]['omzet'] ?? 0.0;
            $x = $keluar[$k] ?? 0.0;
            $hasil['omzet'][] = round($o, 2);
            $hasil['pengeluaran'][] = round($x, 2);
            $hasil['profit'][] = round($o - $x, 2);
            $hasil['transaksi'][] = $jual[$k]['transaksi'] ?? 0;
            $hasil['produk_terjual'][] = $terjual[$k] ?? 0;
        }

        return $hasil;
    }
}
