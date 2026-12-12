<?php

namespace App\Services\Transaksi;

use DateTimeImmutable;
use Exception;
use PDO;
use App\Repositories\Transaksi\DiskonRepository;
use App\Repositories\Transaksi\PemesananRepository;

/**
 * Aturan diskon (23-11-2026). Tiga jenis promo, semuanya per TOKO:
 *
 *   paket_harga        Beberapa produk digabung jadi satu harga pas (mis. Nasi Goreng + Es Teh = Rp 35.000). Syarat: produk + porsi per paket.
 *   potongan_produk    Potongan nominal / persen / harga pas untuk satu atau beberapa produk tertentu. Syarat opsional: minimal porsi.
 *   bahan_baku_kritis  Potongan otomatis untuk semua produk yang resepnya memakai bahan baku tertentu (stok yang harus segera dihabiskan).
 *
 * Diskon bisa dibatasi periode (waktu mulai / selesai) dan hari (mis. akhir pekan), dinyalakan / dimatikan, dan tidak dihapus bila
 * sudah pernah dipakai (riwayat uang tetap utuh; cukup dinonaktifkan). Hitungannya di DiskonMesin.
 *
 * Penerapan: setiap kali isi pesanan dibuat atau diubah (PemesananService), diskon dihitung ulang untuk SELURUH baris dari aturan yang
 * berlaku saat itu dan disimpan di detail_pemesanan (diskon_id, nominal_diskon, subtotal = jumlah x harga_satuan - nominal_diskon).
 * Pesanan yang sudah dibayar / jadi piutang tidak bisa diubah isinya, jadi diskonnya tidak berubah lagi. Harga dan perhitungan
 * SELALU dari database, bukan dari browser.
 */
class DiskonService
{
    public const MAKS_PROMO = 100;
    public const MAKS_ITEM = 60;
    public const MAKS_NAMA = 255;
    private const MAKS_NOMINAL = 9999999999.0;
    private const MAKS_QTY = 999;

    public const LABEL_TIPE = [
        'paket_harga' => 'Paket Harga',
        'potongan_produk' => 'Potongan Produk',
        'bahan_baku_kritis' => 'Bahan Baku Hampir Habis'
    ];

    private PDO $pdo;
    private DiskonRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new DiskonRepository($pdo);
    }

    /** Apakah migrasi diskon 23-11-2026 sudah dijalankan. Tanpa migrasi, semua perhitungan diskon dilewati (pesanan tetap berjalan). */
    public function skemaSiap(): bool
    {
        return $this->repo->skemaSiap();
    }

    // ================================================================================================ PERHITUNGAN

    /** Waktu sekarang menurut server MySQL. */
    public function sekarang(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->repo->sekarangDb());
    }

    /**
     * Diskon aktif toko yang BERLAKU pada $sekarang (periode + hari), dalam bentuk yang diminta DiskonMesin.
     *
     * @return array<int, array{id:int, nama:string, tipe:string, jenis:string, nilai:float, item:array}>
     */
    public function aturanBerlaku(int $tokoId, ?DateTimeImmutable $sekarang = null, bool $denganNama = false, array $konteks = []): array
    {
        if (!$this->repo->skemaSiap()) {
            return [];
        }

        $sekarang = $sekarang ?? $this->sekarang();
        $aturan = [];

        foreach ($this->repo->aktif($tokoId, $denganNama) as $d) {
            if (!$this->cocokKonteks($d, $konteks)) {
                continue;
            }

            if ($this->statusWaktu($d, $sekarang) !== 'berlaku') {
                continue;
            }

            $aturan[] = [
                'id' => (int)$d['id'],
                'nama' => (string)$d['nama_diskon'],
                'tipe' => (string)$d['tipe_diskon'],
                'jenis' => (string)$d['jenis_potongan'],
                'nilai' => (float)$d['nilai_potongan'],
                'item' => $d['item'],
                'hari' => self::bacaHari($d['hari_berlaku'] ?? null),
                'selesai' => !empty($d['waktu_selesai']) ? (string)$d['waktu_selesai'] : null
            ];
        }

        return $aturan;
    }

    /**
     * Diskon khusus member dan diskon tukar poin (07-12-2026) hanya ikut bila konteksnya cocok:
     * - tukar poin (poin_tukar > 0): hanya bila dipilih pada pesanan itu (konteks 'tukar_id');
     * - khusus member: hanya bila pelanggannya member (konteks 'member').
     * Diskon biasa selalu cocok. Tanpa konteks (pratinjau QR Order), diskon khusus tidak ikut.
     */
    private function cocokKonteks(array $d, array $konteks): bool
    {
        if ((int)($d['poin_tukar'] ?? 0) > 0) {
            return (int)($konteks['tukar_id'] ?? 0) === (int)$d['id'];
        }

        if ((int)($d['khusus_member'] ?? 0) === 1) {
            return !empty($konteks['member']);
        }

        return true;
    }

    // ================================================================================================ TAMPILAN PROMO (Kasir + QR Order)

    /** Label singkat satu potongan untuk lencana: "Diskon 20%", "Hemat Rp 5.000", "Harga Rp 5.000". */
    public static function labelSingkat(string $jenis, float $nilai): string
    {
        $rp = 'Rp ' . number_format($nilai, 0, ',', '.');

        if ($jenis === 'persen') {
            return 'Diskon ' . rtrim(rtrim(number_format($nilai, 2, ',', '.'), '0'), ',') . '%';
        }

        return $jenis === 'harga_pas' ? 'Harga ' . $rp : 'Hemat ' . $rp;
    }

    /**
     * Info diskon untuk TAMPILAN (kartu produk dan spanduk promo di Kasir dan halaman pesan pelanggan): hanya promo yang BERLAKU saat ini
     * (aktif, dalam periode, hari ini termasuk). Tanpa migrasi / tanpa promo: kosong, halaman tidak berubah. Ini hanya informasi; harga
     * yang dibayar tetap dihitung DiskonMesin saat pesanan dibuat.
     *
     * 'produk' : produk_id => [
     *     'harga_setelah' => ?float  harga per porsi sesudah potongan langsung (tanpa syarat porsi); null bila tidak ada,
     *     'label'         => ?string lencana potongan langsung ("Diskon 20%"),
     *     'nama_promo'    => ?string nama promo yang memberi potongan langsung,
     *     'syarat'        => string[] promo bersyarat: paket, atau minimal porsi ("Paket Hemat: Rp 35.000", "Beli 3+: Diskon 20%")
     * ]
     * 'promo'  : [['nama', 'teks', 'waktu', 'ikon']] untuk spanduk (semua promo yang berlaku, urut sama dengan daftar promo)
     *
     * @return array{produk: array<int, array<string, mixed>>, promo: array<int, array<string, string>>}
     */
    public function infoTampilan(int $tokoId): array
    {
        $kosong = ['produk' => [], 'promo' => []];

        try {
            $aturan = $this->aturanBerlaku($tokoId, null, true);

            if (!$aturan) {
                return $kosong;
            }

            $produk = $this->repo->produkToko($tokoId);
            $info = $produk ? $this->repo->infoProduk($tokoId, array_map(static fn (array $p): int => (int)$p['id'], $produk)) : [];
        } catch (\Throwable $e) {
            error_log('DiskonService::infoTampilan: ' . $e->getMessage());

            return $kosong;
        }

        $hasil = ['produk' => [], 'promo' => []];

        foreach ($aturan as $a) {
            $hasil['promo'][] = self::ringkasPromo($a);
        }

        foreach ($produk as $p) {
            $pid = (int)$p['id'];
            $harga = (float)$p['harga_jual'];
            $hargaSen = (int)round($harga * 100);
            $bahan = $info[$pid]['bahan'] ?? [];
            $langsung = null;
            $hematTerbaik = 0;
            $syarat = [];

            foreach ($aturan as $a) {
                if ($a['tipe'] === 'paket_harga') {
                    foreach ($a['item'] as $it) {
                        if ($it['tipe'] === 'produk' && (int)$it['id'] === $pid) {
                            $syarat[] = $a['nama'] . ': paket Rp ' . number_format($a['nilai'], 0, ',', '.');
                            break;
                        }
                    }

                    continue;
                }

                $perlu = null;

                foreach ($a['item'] as $it) {
                    $cocok = ($a['tipe'] === 'potongan_produk' && $it['tipe'] === 'produk' && (int)$it['id'] === $pid)
                        || ($a['tipe'] === 'bahan_baku_kritis' && $it['tipe'] === 'bahan_baku' && in_array((int)$it['id'], $bahan, true));

                    if ($cocok) {
                        $perlu = $perlu === null ? max(1, (int)$it['qty']) : min($perlu, max(1, (int)$it['qty']));
                    }
                }

                if ($perlu === null) {
                    continue;
                }

                $hemat = DiskonMesin::hematPerPorsi($a['jenis'], $a['nilai'], $hargaSen);

                if ($hemat <= 0) {
                    continue;
                }

                if ($perlu <= 1) {
                    if ($hemat > $hematTerbaik) {
                        $hematTerbaik = $hemat;
                        $langsung = $a;
                    }
                } else {
                    $syarat[] = 'Beli ' . $perlu . '+: ' . self::labelSingkat($a['jenis'], $a['nilai']);
                }
            }

            if ($langsung === null && !$syarat) {
                continue;
            }

            $hasil['produk'][$pid] = [
                'harga_setelah' => $langsung !== null ? max(0.0, $harga - $hematTerbaik / 100) : null,
                'label' => $langsung !== null ? self::labelSingkat($langsung['jenis'], $langsung['nilai']) : null,
                'nama_promo' => $langsung !== null ? (string)$langsung['nama'] : null,
                'syarat' => array_values(array_unique($syarat))
            ];
        }

        return $hasil;
    }

    /**
     * Satu baris spanduk untuk sebuah promo yang berlaku.
     *
     * @return array{nama:string, teks:string, waktu:string, ikon:string}
     */
    private static function ringkasPromo(array $a): array
    {
        $nama = [];
        $minimal = 1;

        foreach ($a['item'] as $it) {
            $n = trim((string)($it['nama'] ?? ''));

            if ($n === '') {
                continue;
            }

            $nama[] = $a['tipe'] === 'paket_harga' ? (int)$it['qty'] . ' ' . $n : $n;
            $minimal = max($minimal, (int)$it['qty']);
        }

        $sebut = static function (array $daftar): string {
            return count($daftar) > 3 ? implode(', ', array_slice($daftar, 0, 3)) . ' dan ' . (count($daftar) - 3) . ' lainnya' : implode(', ', $daftar);
        };

        if ($a['tipe'] === 'paket_harga') {
            $teks = 'Harga paket Rp ' . number_format($a['nilai'], 0, ',', '.') . ': ' . implode(' + ', $nama);
            $ikon = 'fa-box-open';
        } else {
            $label = self::labelSingkat($a['jenis'], $a['nilai']);
            $sasaran = $a['tipe'] === 'bahan_baku_kritis' ? 'menu berbahan ' . $sebut($nama) : $sebut($nama);
            $teks = $label . ' ' . $sasaran . ($minimal > 1 ? ' (min. ' . $minimal . ' porsi)' : '');
            $ikon = $a['tipe'] === 'bahan_baku_kritis' ? 'fa-hourglass-half' : 'fa-tags';
        }

        $nama_hari = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $waktu = [];

        if (!empty($a['hari'])) {
            $waktu[] = implode(', ', array_map(static fn (int $n): string => $nama_hari[$n], $a['hari']));
        }

        if (!empty($a['selesai'])) {
            $t = strtotime((string)$a['selesai']);
            $waktu[] = $t === false ? '' : 'sampai ' . date('j M H:i', $t);
        }

        return ['nama' => (string)$a['nama'], 'teks' => $teks, 'waktu' => implode(' · ', array_filter($waktu)), 'ikon' => $ikon];
    }

    /**
     * Hitung diskon untuk baris keranjang / pesanan.
     *
     * @param array<int, array{kunci:mixed, produk_id:int, jumlah:int, harga:float}> $baris
     * @return array hasil DiskonMesin::hitung (baris, total, ringkas); semua nol bila tidak ada diskon / skema belum siap
     */
    public function hitungBaris(int $tokoId, array $baris, ?DateTimeImmutable $sekarang = null, array $konteks = []): array
    {
        $kosong = ['baris' => [], 'total' => 0.0, 'ringkas' => []];

        if (!$baris) {
            return $kosong;
        }

        $aturan = $this->aturanBerlaku($tokoId, $sekarang, false, $konteks);

        if (!$aturan) {
            return $kosong;
        }

        $info = $this->repo->infoProduk($tokoId, array_map(static fn (array $b): int => (int)$b['produk_id'], $baris));

        return DiskonMesin::hitung($aturan, $baris, $info);
    }

    /**
     * Pratinjau untuk keranjang Kasir / halaman pesan pelanggan: harga diambil dari database (produk aktif toko), tidak dari browser.
     *
     * @param array<int, array{produk_id:int, jumlah:int}> $items (produk yang sama boleh muncul dua kali; dijumlahkan)
     * @param array{member?: bool, tukar_id?: int} $konteks sama seperti hitungBaris: promo khusus member hanya ikut bila
     *        member; promo tukar poin hanya bila tukar_id-nya dipilih. Kosong = tanpa konteks (QR Order).
     * @return array{baris: array<int, array{diskon:float, diskon_id:?int, nama:string}>, subtotal:float, diskon_total:float, total:float, terpakai: array}
     */
    public function pratinjau(int $tokoId, array $items, array $konteks = []): array
    {
        $jumlah = [];

        foreach ($items as $i) {
            $pid = (int)($i['produk_id'] ?? 0);
            $qty = (int)($i['jumlah'] ?? 0);

            if ($pid > 0 && $qty > 0) {
                $jumlah[$pid] = ($jumlah[$pid] ?? 0) + min($qty, self::MAKS_QTY);
            }
        }

        if (count($jumlah) > 200) {
            $jumlah = array_slice($jumlah, 0, 200, true);
        }

        $produk = $jumlah ? (new PemesananRepository($this->pdo))->produkAktif($tokoId, array_keys($jumlah)) : [];
        $baris = [];
        $subtotal = 0.0;

        foreach ($jumlah as $pid => $qty) {
            if (!isset($produk[$pid])) {
                continue;
            }

            $harga = (float)$produk[$pid]['harga_jual'];
            $baris[] = ['kunci' => $pid, 'produk_id' => $pid, 'jumlah' => $qty, 'harga' => $harga];
            $subtotal += $harga * $qty;
        }

        $hasil = $this->hitungBaris($tokoId, $baris, null, $konteks);
        $nama = [];

        foreach ($hasil['ringkas'] as $r) {
            $nama[(int)$r['id']] = (string)$r['nama'];
        }

        $perBaris = [];

        foreach ($hasil['baris'] as $pid => $b) {
            $perBaris[(int)$pid] = [
                'diskon' => (float)$b['nominal'],
                'diskon_id' => $b['diskon_id'],
                'nama' => $b['diskon_id'] !== null ? ($nama[(int)$b['diskon_id']] ?? '') : ''
            ];
        }

        return [
            'baris' => $perBaris,
            'subtotal' => $subtotal,
            'diskon_total' => (float)$hasil['total'],
            'total' => max(0.0, $subtotal - (float)$hasil['total']),
            'terpakai' => array_values($hasil['ringkas'])
        ];
    }

    /**
     * Pilihan promo tukar poin yang berlaku sekarang untuk member dengan $poin poin. 'cukup' = poin member mencukupi.
     * Dipakai kasir (pratinjau) dan detail pesanan (PemesananService::tukarOpsi), supaya daftarnya selalu sama.
     *
     * @return array<int, array{id:int, nama:string, poin_tukar:int, cukup:bool}>
     */
    public function opsiTukar(int $tokoId, int $poin): array
    {
        $opsi = [];

        foreach ((new DiskonRepository($this->pdo))->aktif($tokoId) as $d) {
            if ((int)$d['poin_tukar'] <= 0 || $this->statusWaktu($d, $this->sekarang()) !== 'berlaku') {
                continue;
            }

            $opsi[] = [
                'id' => (int)$d['id'],
                'nama' => (string)$d['nama_diskon'],
                'poin_tukar' => (int)$d['poin_tukar'],
                'cukup' => $poin >= (int)$d['poin_tukar']
            ];
        }

        return $opsi;
    }

    /**
     * Hitung ulang diskon SELURUH baris sebuah pesanan dan simpan (diskon_id, nominal_diskon, subtotal). Dipanggil PemesananService di
     * dalam transaksi database setiap kali isi pesanan dibuat / diubah (sebelum dibayar), jadi baris lama ikut dihitung ulang.
     * Tanpa migrasi / tanpa diskon yang berlaku: baris dikembalikan ke harga normal (aman bila diskon dimatikan sebelum pesanan diubah).
     *
     * @return float total diskon pesanan
     */
    public function terapkanKePesanan(int $tokoId, int $pemesananId, PemesananRepository $pesanan): float
    {
        if (!$this->repo->skemaSiap()) {
            return 0.0;
        }

        $detail = $pesanan->daftarDetail($pemesananId, true);
        $baris = [];

        foreach ($detail as $d) {
            $baris[] = [
                'kunci' => (int)$d['id'],
                'produk_id' => (int)$d['produk_id'],
                'jumlah' => (int)$d['jumlah'],
                'harga' => (float)$d['harga_satuan']
            ];
        }

        // Konteks diskon pesanan: pelanggan member dan diskon tukar poin yang dipilih (07-12-2026).
        $konteks = $pesanan->konteksDiskon($pemesananId, $tokoId);
        $hasil = $this->hitungBaris($tokoId, $baris, null, $konteks);

        foreach ($detail as $d) {
            $id = (int)$d['id'];
            $b = $hasil['baris'][$id] ?? ['diskon_id' => null, 'nominal' => 0.0];
            $nominal = (float)$b['nominal'];
            $subtotal = max(0.0, (float)$d['harga_satuan'] * (int)$d['jumlah'] - $nominal);

            // Tulis hanya yang berubah (hindari tulis ulang tanpa perlu).
            if (abs((float)($d['nominal_diskon'] ?? 0) - $nominal) > 0.004
                || (int)($d['diskon_id'] ?? 0) !== (int)($b['diskon_id'] ?? 0)
                || abs((float)$d['subtotal'] - $subtotal) > 0.004) {
                $pesanan->setDiskonDetail($id, $b['diskon_id'] !== null ? (int)$b['diskon_id'] : null, $nominal);
            }
        }

        return (float)$hasil['total'];
    }

    // ================================================================================================ DAFTAR (halaman Diskon & Promo)

    /**
     * Status sebuah diskon terhadap waktu: 'nonaktif', 'terjadwal' (belum mulai), 'berakhir', 'hari_lain' (aktif dan dalam periode tetapi
     * hari ini tidak termasuk hari berlaku), atau 'berlaku'.
     */
    public function statusWaktu(array $d, DateTimeImmutable $sekarang): string
    {
        if ((int)$d['aktif'] !== 1) {
            return 'nonaktif';
        }

        if (!empty($d['waktu_mulai']) && new DateTimeImmutable((string)$d['waktu_mulai']) > $sekarang) {
            return 'terjadwal';
        }

        if (!empty($d['waktu_selesai']) && new DateTimeImmutable((string)$d['waktu_selesai']) < $sekarang) {
            return 'berakhir';
        }

        $hari = self::bacaHari($d['hari_berlaku'] ?? null);

        if ($hari && !in_array((int)$sekarang->format('N'), $hari, true)) {
            return 'hari_lain';
        }

        return 'berlaku';
    }

    /** '1,2,7' -> [1, 2, 7] (hanya 1..7, tanpa duplikat); kosong / NULL -> [] (setiap hari). @return int[] */
    public static function bacaHari($nilai): array
    {
        $hasil = [];

        foreach (explode(',', (string)$nilai) as $h) {
            $h = (int)trim($h);

            if ($h >= 1 && $h <= 7) {
                $hasil[$h] = $h;
            }
        }

        ksort($hasil);

        return array_values($hasil);
    }

    /** Ringkasan potongan untuk tampilan: "20%", "Rp 5.000 per porsi", "Harga pas Rp 35.000". */
    public static function labelPotongan(array $d): string
    {
        $nilai = (float)$d['nilai_potongan'];
        $rp = 'Rp ' . number_format($nilai, 0, ',', '.');

        if ($d['tipe_diskon'] === 'paket_harga') {
            return 'Harga paket ' . $rp;
        }

        if ($d['jenis_potongan'] === 'persen') {
            return rtrim(rtrim(number_format($nilai, 2, ',', '.'), '0'), ',') . '%';
        }

        return $d['jenis_potongan'] === 'harga_pas' ? 'Harga jadi ' . $rp . ' per porsi' : $rp . ' per porsi';
    }

    /**
     * Seluruh diskon toko untuk halaman Diskon & Promo: status, label, pemakaian, dan contoh produk terdampak beserta harga sesudah diskon.
     *
     * @return array<int, array<string, mixed>>
     */
    public function daftarTampil(int $tokoId): array
    {
        if (!$this->repo->skemaSiap()) {
            return [];
        }

        $sekarang = $this->sekarang();
        $produk = [];

        foreach ($this->repo->produkToko($tokoId) as $p) {
            $produk[(int)$p['id']] = $p;
        }

        $info = $produk ? $this->repo->infoProduk($tokoId, array_keys($produk)) : [];
        $hasil = [];

        foreach ($this->repo->daftar($tokoId) as $d) {
            $d['status'] = $this->statusWaktu($d, $sekarang);
            $d['label_tipe'] = self::LABEL_TIPE[$d['tipe_diskon']] ?? $d['tipe_diskon'];
            $d['label_potongan'] = self::labelPotongan($d);
            $d['hari'] = self::bacaHari($d['hari_berlaku'] ?? null);
            $d['terdampak'] = $this->produkTerdampak($d, $produk, $info);
            $d['dipakai_baris'] = (int)$d['dipakai_baris'];
            $d['total_potongan'] = (float)$d['total_potongan'];
            $hasil[] = $d;
        }

        return $hasil;
    }

    /**
     * Produk yang terkena sebuah diskon: [{nama, harga, setelah, porsi}], paling banyak 8 (jumlah seluruhnya di 'jumlah').
     * Paket: satu baris per komponen (porsi per paket) ditambah total normal dan harga paket.
     *
     * @return array{daftar: array, jumlah: int, normal: ?float}
     */
    private function produkTerdampak(array $d, array $produk, array $info): array
    {
        $daftar = [];
        $normal = null;
        $tipe = (string)$d['tipe_diskon'];
        $jenis = (string)$d['jenis_potongan'];
        $nilai = (float)$d['nilai_potongan'];
        $qty = [];

        foreach ($d['item'] as $it) {
            $qty[$it['tipe'] . ':' . $it['id']] = (int)$it['qty'];
        }

        if ($tipe === 'paket_harga') {
            $normal = 0.0;

            foreach ($d['item'] as $it) {
                if ($it['tipe'] !== 'produk' || !isset($produk[$it['id']])) {
                    continue;
                }

                $harga = (float)$produk[$it['id']]['harga_jual'];
                $normal += $harga * (int)$it['qty'];
                $daftar[] = ['nama' => (string)$produk[$it['id']]['nama_produk'], 'harga' => $harga, 'setelah' => null, 'porsi' => (int)$it['qty']];
            }

            return ['daftar' => array_slice($daftar, 0, 8), 'jumlah' => count($daftar), 'normal' => $normal];
        }

        foreach ($produk as $pid => $p) {
            $kena = false;
            $porsi = 1;

            if ($tipe === 'potongan_produk') {
                $kena = isset($qty['produk:' . $pid]);
                $porsi = $qty['produk:' . $pid] ?? 1;
            } elseif ($tipe === 'bahan_baku_kritis') {
                foreach ($info[$pid]['bahan'] ?? [] as $bahanId) {
                    if (isset($qty['bahan_baku:' . $bahanId])) {
                        $kena = true;
                        break;
                    }
                }
            }

            if ($kena) {
                $harga = (float)$p['harga_jual'];
                $hemat = DiskonMesin::hematPerPorsi($jenis, $nilai, (int)round($harga * 100)) / 100;
                $daftar[] = ['nama' => (string)$p['nama_produk'], 'harga' => $harga, 'setelah' => max(0.0, $harga - $hemat), 'porsi' => $porsi];
            }
        }

        return ['daftar' => array_slice($daftar, 0, 8), 'jumlah' => count($daftar), 'normal' => null];
    }

    /** Pilihan untuk formulir: produk (dengan harga), bahan baku (dengan stok). */
    public function opsiFormulir(int $tokoId): array
    {
        return [
            'produk' => array_map(static fn (array $p): array => [
                'id' => (int)$p['id'], 'nama' => (string)$p['nama_produk'], 'harga' => (float)$p['harga_jual']
            ], $this->repo->produkToko($tokoId)),
            'bahan' => array_map(static fn (array $b): array => [
                'id' => (int)$b['id'], 'nama' => (string)$b['nama_item'], 'stok' => (float)$b['stok'], 'satuan' => (string)$b['satuan']
            ], $this->repo->bahanToko($tokoId))
        ];
    }

    // ================================================================================================ SIMPAN / UBAH / HAPUS

    /**
     * Buat ($id null) atau ubah sebuah diskon toko.
     *
     * @param array $in nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari (array 1..7),
     *                  item_json (JSON: [{"tipe":"produk|bahan_baku","id":N,"qty":N}, ...])
     * @return int id diskon
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    public function simpan(int $tokoId, array $in, ?int $id = null): int
    {
        if (!$this->repo->skemaSiap()) {
            throw new Exception('Fitur diskon belum siap. Jalankan migrasi normalisasi 02-12-2026 (database/migrations/normalisasi) dulu.');
        }

        $nama = trim((string)($in['nama_diskon'] ?? ''));

        if ($nama === '') {
            throw new Exception('Nama diskon wajib diisi.');
        }

        if ((function_exists('mb_strlen') ? mb_strlen($nama) : strlen($nama)) > self::MAKS_NAMA) {
            throw new Exception('Nama diskon paling panjang ' . self::MAKS_NAMA . ' karakter.');
        }

        $tipe = (string)($in['tipe_diskon'] ?? '');

        if (!in_array($tipe, DiskonRepository::TIPE, true)) {
            throw new Exception('Pilih jenis promo.');
        }

        $jenis = $tipe === 'paket_harga' ? 'harga_pas' : (string)($in['jenis_potongan'] ?? '');

        if (!in_array($jenis, DiskonRepository::JENIS, true)) {
            throw new Exception('Pilih cara potongan: nominal, persen, atau harga pas.');
        }

        $nilai = $this->bacaNilai($jenis, (string)($in['nilai_potongan'] ?? ''), $tipe);
        $item = $this->bacaItem($tokoId, $tipe, (string)($in['item_json'] ?? ''));

        if ($tipe === 'paket_harga') {
            $this->periksaPaket($tokoId, $item, (float)$nilai);
        }

        [$mulai, $selesai] = $this->bacaPeriode((string)($in['waktu_mulai'] ?? ''), (string)($in['waktu_selesai'] ?? ''));
        $hari = $this->bacaHariInput($in['hari'] ?? []);

        // Diskon khusus member dan tukar poin (07-12-2026). Tukar poin selalu khusus member.
        $poinTukar = max(0, min(1000000, (int)($in['poin_tukar'] ?? 0)));
        $khususMember = $poinTukar > 0 || in_array((string)($in['khusus_member'] ?? ''), ['1', 'on', 'true'], true);

        return $this->denganTransaksi(function () use ($tokoId, $id, $nama, $tipe, $jenis, $nilai, $item, $mulai, $selesai, $hari, $khususMember, $poinTukar): int {
            if ($id === null) {
                if ($this->repo->jumlah($tokoId) >= self::MAKS_PROMO) {
                    throw new Exception('Jumlah promo sudah ' . self::MAKS_PROMO . '. Hapus atau gabungkan beberapa dulu.');
                }

                $id = $this->repo->tambah($tokoId, $nama, $tipe, $jenis, $nilai, $mulai, $selesai, $hari, $khususMember, $poinTukar);
            } else {
                if ($this->repo->cari($id, $tokoId) === null) {
                    throw new Exception('Diskon tidak ditemukan.');
                }

                $this->repo->perbarui($id, $tokoId, $nama, $tipe, $jenis, $nilai, $mulai, $selesai, $hari, $khususMember, $poinTukar);
            }

            $this->repo->gantiItem($id, $item);

            return $id;
        });
    }

    /** Nyalakan / matikan diskon. @throws Exception bila tidak ditemukan */
    public function ubahAktif(int $tokoId, int $id, bool $aktif): void
    {
        if ($this->repo->cari($id, $tokoId) === null) {
            throw new Exception('Diskon tidak ditemukan.');
        }

        $this->repo->setAktif($id, $tokoId, $aktif);
    }

    /**
     * Hapus diskon. Diskon yang sudah pernah dipakai di pesanan TIDAK dihapus (riwayat uang tetap utuh): nonaktifkan saja.
     *
     * @return string pesan hasil
     * @throws Exception bila tidak ditemukan atau sudah pernah dipakai
     */
    public function hapus(int $tokoId, int $id): string
    {
        if ($this->repo->cari($id, $tokoId) === null) {
            throw new Exception('Diskon tidak ditemukan.');
        }

        if ($this->repo->pernahDipakai($id)) {
            throw new Exception('Diskon ini sudah pernah dipakai di pesanan, jadi tidak dihapus agar riwayat penjualan tetap utuh. Matikan saja (nonaktifkan).');
        }

        $this->repo->hapus($id, $tokoId);

        return 'Diskon dihapus.';
    }

    // ------------------------------------------------------------------------------------------------ pembacaan isian

    /** Nilai potongan sebagai teks desimal untuk kolom decimal(15,2). */
    private function bacaNilai(string $jenis, string $teks, string $tipe): string
    {
        $teks = trim($teks);

        if ($jenis === 'persen') {
            $angka = (float)str_replace(',', '.', preg_replace('/[^0-9.,]/', '', $teks));

            if ($angka <= 0 || $angka > 100) {
                throw new Exception('Persen potongan harus lebih dari 0 dan paling banyak 100.');
            }

            return number_format($angka, 2, '.', '');
        }

        // nominal / harga_pas: rupiah utuh (titik / koma dianggap pemisah ribuan).
        $digit = preg_replace('/[^0-9]/', '', $teks);
        $angka = $digit === '' ? 0.0 : (float)$digit;

        if ($angka <= 0) {
            throw new Exception($tipe === 'paket_harga' ? 'Harga paket harus lebih dari 0.' : 'Nilai potongan harus lebih dari 0.');
        }

        if ($angka > self::MAKS_NOMINAL) {
            throw new Exception('Nilai potongan terlalu besar.');
        }

        return number_format($angka, 2, '.', '');
    }

    /**
     * Syarat diskon dari JSON, divalidasi terhadap tipe dan kepemilikan toko.
     *
     * @return array<int, array{tipe:string, id:int, qty:int}>
     */
    private function bacaItem(int $tokoId, string $tipe, string $json): array
    {
        $data = json_decode($json, true);

        if (!is_array($data) || !$data) {
            throw new Exception('Pilih minimal satu target promo.');
        }

        if (count($data) > self::MAKS_ITEM) {
            throw new Exception('Terlalu banyak target (maksimal ' . self::MAKS_ITEM . ').');
        }

        $tipeItem = ['paket_harga' => 'produk', 'potongan_produk' => 'produk', 'bahan_baku_kritis' => 'bahan_baku'][$tipe];
        // Tepat satu sasaran per baris: produk (item_diskon.produk_id) ATAU bahan baku (item_diskon.bahan_baku_id), sesuai tipe diskon.
        $tabel = $tipeItem;
        $item = [];

        foreach ($data as $it) {
            $targetId = (int)($it['id'] ?? 0);
            $qty = (int)($it['qty'] ?? 1);

            if ($targetId <= 0) {
                continue;
            }

            if (isset($item[$targetId])) {
                throw new Exception('Target yang sama dipilih lebih dari sekali dalam satu diskon.');
            }

            if ($qty < 1 || $qty > self::MAKS_QTY) {
                throw new Exception('Jumlah porsi syarat harus antara 1 dan ' . self::MAKS_QTY . '.');
            }

            $item[$targetId] = ['tipe' => $tipeItem, 'id' => $targetId, 'qty' => $tipe === 'bahan_baku_kritis' ? 1 : $qty];
        }

        if (!$item) {
            throw new Exception('Pilih minimal satu target promo.');
        }

        $sah = $this->repo->milikToko($tabel, array_keys($item), $tokoId);

        if (count($sah) !== count($item)) {
            throw new Exception('Ada target yang bukan milik toko ini atau sudah tidak tersedia. Muat ulang halaman lalu coba lagi.');
        }

        return array_values($item);
    }

    /** Paket butuh minimal 2 porsi dan harganya harus lebih murah dari harga normal komponen. @param array $item hasil bacaItem */
    private function periksaPaket(int $tokoId, array $item, float $hargaPaket): void
    {
        $porsi = 0;
        $normal = 0.0;
        $harga = [];

        foreach ($this->repo->produkToko($tokoId) as $p) {
            $harga[(int)$p['id']] = (float)$p['harga_jual'];
        }

        foreach ($item as $it) {
            $porsi += $it['qty'];
            $normal += ($harga[$it['id']] ?? 0.0) * $it['qty'];
        }

        if ($porsi < 2) {
            throw new Exception('Paket harus berisi minimal 2 porsi (beberapa produk, atau satu produk dengan jumlah lebih dari 1).');
        }

        if ($hargaPaket >= $normal) {
            throw new Exception('Harga paket (Rp ' . number_format($hargaPaket, 0, ',', '.') . ') harus lebih murah dari harga normalnya (Rp ' . number_format($normal, 0, ',', '.') . ').');
        }
    }

    /** @return array{0:?string, 1:?string} waktu mulai / selesai 'Y-m-d H:i:s' atau null (tanpa batas) */
    private function bacaPeriode(string $mulai, string $selesai): array
    {
        $m = $this->bacaWaktu($mulai, false, 'Waktu mulai');
        $s = $this->bacaWaktu($selesai, true, 'Waktu selesai');

        if ($m !== null && $s !== null && $s <= $m) {
            throw new Exception('Waktu selesai harus setelah waktu mulai.');
        }

        return [$m, $s];
    }

    /** '2026-11-23T08:00' / '2026-11-23 08:00' / '2026-11-23' -> 'Y-m-d H:i:s'; kosong -> null. */
    private function bacaWaktu(string $teks, bool $akhirHari, string $label): ?string
    {
        $teks = trim(str_replace('T', ' ', $teks));

        if ($teks === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $teks, $m)) {
            $teks .= $akhirHari ? ' 23:59:59' : ' 00:00:00';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $teks)) {
            $teks .= ':00';
        }

        $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $teks);

        if ($d === false || $d->format('Y-m-d H:i:s') !== $teks || (int)$d->format('Y') < 2020 || (int)$d->format('Y') > 2100) {
            throw new Exception($label . ' tidak valid.');
        }

        return $teks;
    }

    /** Hari berlaku dari formulir (array / teks) -> '1,2,6' atau null bila kosong / semua hari. */
    private function bacaHariInput($hari): ?string
    {
        $list = self::bacaHari(is_array($hari) ? implode(',', $hari) : (string)$hari);

        return (!$list || count($list) === 7) ? null : implode(',', $list);
    }

    /** Jalankan $kerja dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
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
        } catch (\Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
