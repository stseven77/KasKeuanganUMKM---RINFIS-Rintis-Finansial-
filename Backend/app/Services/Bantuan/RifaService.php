<?php

namespace App\Services\Bantuan;

use DateTime;
use Exception;
use PDO;
use Throwable;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Staf\StafService;

/**
 * RIFA: asisten bantuan yang MENGANALISIS data toko (bukan sekadar FAQ).
 *
 * Alur satu pertanyaan:
 *   1. kalimat -> niat + periode + nama produk / bahan yang disebut (RifaPemahaman, tanpa AI luar);
 *   2. cek HAK: analisis keuangan / penjualan hanya untuk pemilik atau staf yang diberi halaman terkait;
 *      analisis RIWAYAT (periode panjang, tren, perkiraan stok habis, dst) mengikuti batas paket (premium ke atas);
 *   3. jalankan analisis bawaan di RifaAnalisis (hanya baca, satu toko, parameter terikat) atau cari panduan
 *      "cara pakai" di RifaPanduan;
 *   4. kembalikan jawaban terstruktur (ringkas, poin, tabel, grafik, saran, tautan) untuk digambar halaman Bantuan.
 *
 * RIFA tidak menulis ke database sama sekali dan tidak pernah membuat SQL dari kalimat pengguna.
 */
class RifaService
{
    /** Niat yang memakai data riwayat; terkunci di bawah paket Premium (HALAMAN riwayat). */
    private const PERLU_RIWAYAT = ['jam_sibuk', 'pelanggan', 'stok_pergerakan', 'kategori', 'metode_bayar', 'sumber_pesanan', 'pembatalan', 'kecepatan_dapur', 'produk_sepi'];

    /** Niat => halaman yang cukup untuk membuka datanya (salah satu). Pemilik (owner / owner cabang) selalu boleh. */
    private const HALAMAN_STAF = [
        'ringkasan' => ['dashboard.php', 'riwayat_transaksi.php'],
        'omzet' => ['dashboard.php', 'riwayat_transaksi.php'],
        'produk_terlaris' => ['dashboard.php', 'riwayat_transaksi.php', 'produk.php'],
        'produk_sepi' => ['dashboard.php', 'riwayat_transaksi.php', 'produk.php'],
        'jam_sibuk' => ['dashboard.php', 'riwayat_transaksi.php'],
        'metode_bayar' => ['riwayat_transaksi.php', 'akun_pembayaran.php'],
        'kategori' => ['dashboard.php', 'riwayat_transaksi.php', 'produk.php'],
        'sumber_pesanan' => ['dashboard.php', 'riwayat_transaksi.php'],
        'pembatalan' => ['dashboard.php', 'riwayat_transaksi.php', 'daftar_pesanan.php'],
        'pelanggan' => ['dashboard.php', 'riwayat_transaksi.php'],
        'kas' => ['mutasi_kas.php', 'akun_pembayaran.php'],
        'tagihan' => ['tagihan.php'],
        'stok_menipis' => ['bahan_baku.php', 'riwayat_stok.php'],
        'stok_info' => ['bahan_baku.php', 'produk.php', 'riwayat_stok.php'],
        'stok_pergerakan' => ['riwayat_stok.php', 'bahan_baku.php'],
        'pesanan_aktif' => ['daftar_pesanan.php', 'kasir.php'],
        'kecepatan_dapur' => ['daftar_pesanan.php', 'dashboard.php'],
        'feedback' => ['feedback.php', 'dashboard.php'],
        'produk_detail' => ['dashboard.php', 'produk.php', 'riwayat_transaksi.php']
    ];

    private const BAWAAN = [
        'omzet' => '7_hari', 'produk_terlaris' => 'n_hari:30', 'produk_sepi' => 'n_hari:30', 'jam_sibuk' => 'n_hari:30',
        'metode_bayar' => 'n_hari:30', 'kategori' => 'n_hari:30', 'sumber_pesanan' => 'n_hari:30', 'pembatalan' => 'n_hari:30',
        'pelanggan' => 'n_hari:30', 'stok_pergerakan' => '7_hari', 'kas' => 'n_hari:30', 'feedback' => 'n_hari:30',
        'kecepatan_dapur' => '7_hari', 'staf' => '7_hari', 'produk_detail' => 'n_hari:30'
    ];

    private PDO $pdo;
    private UserRepository $users;
    private HalamanService $halaman;

    public function __construct(PDO $pdo, string $akarProyek)
    {
        $this->pdo = $pdo;
        $this->users = new UserRepository($pdo);
        $this->halaman = new HalamanService($pdo, $akarProyek);
    }

    /**
     * @param array{niat?:string, periode?:string} $konteks niat & periode jawaban sebelumnya (untuk "bulan lalu?")
     * @return array{niat:string, periode:string, jawaban:array}
     */
    public function jawab(int $userId, int $tokoId, string $pesan, array $konteks = []): array
    {
        $pesan = trim($pesan);

        if ($pesan === '') {
            throw new Exception('Pertanyaan kosong.');
        }

        if ((function_exists('mb_strlen') ? mb_strlen($pesan) : strlen($pesan)) > 300) {
            throw new Exception('Pertanyaan terlalu panjang (maksimal 300 karakter).');
        }

        $profil = $this->users->profilAkses($userId);

        if (!$profil) {
            throw new Exception('Akun tidak ditemukan.');
        }

        $pemilikProfil = $this->halaman->pemilik($profil) ?? $profil;
        $pemilik = in_array($profil['role'], ['owner', 'owner_cabang', 'penjaga_pusat'], true);
        $bolehRiwayat = $this->halaman->boleh($pemilikProfil, 'riwayat_transaksi.php');
        $analisis = new RifaAnalisis($this->pdo, $tokoId, $bolehRiwayat);

        $k = RifaPemahaman::normalisasi($pesan);
        $niatHasil = RifaPemahaman::niat($k);
        $niat = $niatHasil['niat'];
        $kodeBawaan = self::BAWAAN[$niat] ?? '7_hari';

        // Pertanyaan lanjutan hanya berisi periode ("bulan lalu?"): pakai niat jawaban sebelumnya.
        $periodeEksplisit = RifaPemahaman::periode($k, $kodeBawaan)['eksplisit'];
        $niatLama = (string)($konteks['niat'] ?? '');

        if ($niatLama !== '' && isset(self::BAWAAN[$niatLama]) && $periodeEksplisit && ($niat === 'tak_dikenal' || RifaPemahaman::hanyaPeriode($k))) {
            $niat = $niatLama;
            $kodeBawaan = self::BAWAAN[$niat] ?? '7_hari';
        }

        // Nama produk / bahan yang disebut: mengubah niat umum menjadi analisis spesifik.
        $produkSebut = null;
        $bahanSebut = null;

        if (in_array($niat, ['tak_dikenal', 'omzet', 'produk_terlaris', 'stok_info', 'stok_menipis', 'panduan', 'produk_sepi'], true)) {
            $produkSebut = RifaPemahaman::sebutan($k, $this->namaProduk($tokoId));
            $bahanSebut = RifaPemahaman::sebutan($k, $this->namaBahan($tokoId));

            if (($produkSebut || $bahanSebut) && $niat !== 'panduan') {
                $ada = static fn (string $f) => strpos(' ' . $k . ' ', ' ' . $f . ' ') !== false;
                $tanyaStok = $ada('stok') || $ada('persediaan') || $ada('sisa') || $ada('habis') || $ada('tinggal');

                if ($tanyaStok || $niat === 'stok_info') {
                    $niat = 'stok_info';
                } elseif ($produkSebut && ($niat === 'tak_dikenal' || $niat === 'omzet' || $niat === 'produk_terlaris')) {
                    $niat = 'produk_detail';
                } elseif ($bahanSebut && $niat === 'tak_dikenal') {
                    $niat = 'stok_info';
                }
            }
        }

        $kodeBawaan = self::BAWAAN[$niat] ?? $kodeBawaan;
        $periode = RifaPemahaman::periode($k, $kodeBawaan);
        $n = RifaPemahaman::jumlahTeratas($k, 5);

        // Pertanyaan bernada "cara ..." / "jelaskan ..." / "apa itu ..." diutamakan ke panduan bila ada panduan yang cocok,
        // walaupun kata lain (mis. "berhutang", "staf", "QR") juga dikenali sebagai topik data.
        if (!in_array($niat, ['sapaan', 'terima_kasih', 'menu_bantuan'], true) && RifaPemahaman::tanyaCara($k)) {
            $panduanCara = RifaPanduan::cari($k, true);

            if ($panduanCara) {
                return $this->bungkus('panduan', $periode, $this->panduan($panduanCara));
            }
        }

        // ---- niat non-data ----
        if ($niat === 'sapaan') {
            return $this->bungkus('sapaan', $periode, $this->sapaan($profil, $pemilik));
        }

        if ($niat === 'terima_kasih') {
            return $this->bungkus('terima_kasih', $periode, ['judul' => 'Sama-sama', 'ringkas' => 'Sama-sama! Senang bisa membantu. Tanyakan apa saja soal toko Anda kapan pun diperlukan.', 'poin' => [], 'tabel' => null, 'grafik' => null, 'saran' => ['Ringkasan toko', 'Stok yang akan habis'], 'tautan' => []]);
        }

        if ($niat === 'menu_bantuan') {
            return $this->bungkus('menu_bantuan', $periode, $this->menu($pemilik));
        }

        if ($niat === 'panduan' || $niat === 'tak_dikenal') {
            $panduan = RifaPanduan::cari($k, RifaPemahaman::tanyaCara($k));

            if ($panduan) {
                return $this->bungkus('panduan', $periode, $this->panduan($panduan));
            }

            return $this->bungkus('tak_dikenal', $periode, $this->tidakPaham());
        }

        // Paket tidak tergantung izin halaman; semua pengguna boleh melihat paketnya sendiri.
        if ($niat === 'paket') {
            return $this->bungkus('paket', $periode, $analisis->paket($pemilikProfil, $pemilik));
        }

        if ($niat === 'staf') {
            if (!$pemilik || $profil['role'] !== 'owner') {
                return $this->bungkus('staf', $periode, $this->ditolak('Data staf hanya bisa dilihat oleh pemilik (owner).'));
            }

            $staf = (new StafService($this->pdo))->daftar((int)$profil['id'], $tokoId);

            return $this->bungkus('staf', $periode, $analisis->staf($staf, $periode));
        }

        // ---- hak data ----
        if (!$pemilik && !$this->bolehStaf($profil, $niat)) {
            return $this->bungkus($niat, $periode, $this->ditolak('Akun Anda belum diberi akses ke data ini. Minta pemilik toko mengatur Akses Halaman Anda.'));
        }

        if (!$bolehRiwayat && in_array($niat, self::PERLU_RIWAYAT, true)) {
            return $this->bungkus($niat, $periode, $this->butuhRiwayat($pemilik));
        }

        try {
            switch ($niat) {
                case 'ringkasan':
                    $hasil = $analisis->ringkasan($pemilikProfil);
                    break;
                case 'omzet':
                    $hasil = $analisis->omzet($periode);
                    break;
                case 'produk_terlaris':
                    $hasil = $analisis->produkTerlaris($periode, $n);
                    break;
                case 'produk_sepi':
                    $hasil = $analisis->produkSepi($periode, $n);
                    break;
                case 'produk_detail':
                    $hasil = $produkSebut ? $analisis->produkDetail($produkSebut, $periode) : $analisis->produkTerlaris($periode, $n);
                    break;
                case 'jam_sibuk':
                    $hasil = $analisis->jamSibuk($periode);
                    break;
                case 'metode_bayar':
                    $hasil = $analisis->metodeBayar($periode);
                    break;
                case 'kategori':
                    $hasil = $analisis->kategori($periode);
                    break;
                case 'sumber_pesanan':
                    $hasil = $analisis->sumberPesanan($periode);
                    break;
                case 'pembatalan':
                    $hasil = $analisis->pembatalan($periode);
                    break;
                case 'pelanggan':
                    $hasil = $analisis->pelanggan($periode, max(5, $n));
                    break;
                case 'stok_menipis':
                    $hasil = $analisis->stokMenipis(max(10, $n));
                    break;
                case 'stok_info':
                    $hasil = $analisis->stokInfo($bahanSebut, $produkSebut);
                    break;
                case 'stok_pergerakan':
                    $hasil = $analisis->stokPergerakan($periode, max(5, $n));
                    break;
                case 'kas':
                    $hasil = $analisis->kas($periode);
                    break;
                case 'tagihan':
                    $hasil = $analisis->tagihan();
                    break;
                case 'pesanan_aktif':
                    $hasil = $analisis->pesananAktif();
                    break;
                case 'kecepatan_dapur':
                    $hasil = $analisis->kecepatanDapur($periode, max(5, $n));
                    break;
                case 'feedback':
                    $hasil = $analisis->feedback($periode);
                    break;
                default:
                    $hasil = $this->tidakPaham();
            }
        } catch (Throwable $e) {
            error_log('RifaService::' . $niat . ': ' . $e->getMessage());

            return $this->bungkus($niat, $periode, [
                'judul' => 'Analisis gagal',
                'ringkas' => 'Maaf, saya tidak bisa menyelesaikan analisis ini sekarang. Bila terus berulang, pastikan semua migrasi database sudah dijalankan.',
                'poin' => [], 'tabel' => null, 'grafik' => null, 'saran' => ['Ringkasan toko'], 'tautan' => []
            ]);
        }

        return $this->bungkus($niat, $periode, $hasil);
    }

    /* ================================================================ */

    private function bungkus(string $niat, array $periode, array $jawaban): array
    {
        return ['niat' => $niat, 'periode' => (string)$periode['kode'], 'jawaban' => $jawaban];
    }

    private function bolehStaf(array $profil, string $niat): bool
    {
        $syarat = self::HALAMAN_STAF[$niat] ?? [];

        foreach ($syarat as $berkas) {
            if ($this->halaman->boleh($profil, $berkas)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,string> */
    private function namaProduk(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_produk FROM produk WHERE toko_id = :toko AND aktif = 1 ORDER BY id ASC LIMIT 500');
        $stmt->execute([':toko' => $tokoId]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['id']] = (string)$r['nama_produk'];
        }

        return $hasil;
    }

    /** @return array<int,string> */
    private function namaBahan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_item FROM bahan_baku WHERE toko_id = :toko AND aktif = 1 ORDER BY id ASC LIMIT 500');
        $stmt->execute([':toko' => $tokoId]);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(int)$r['id']] = (string)$r['nama_item'];
        }

        return $hasil;
    }

    private function ditolak(string $pesan): array
    {
        return ['judul' => 'Akses dibatasi', 'ringkas' => $pesan, 'poin' => [], 'tabel' => null, 'grafik' => null, 'saran' => ['Cara mengatur akses staf', 'Apa yang bisa kamu lakukan'], 'tautan' => []];
    }

    private function butuhRiwayat(bool $pemilik): array
    {
        return [
            'judul' => 'Butuh paket Premium',
            'ringkas' => 'Analisis ini memakai data riwayat (periode panjang, tren, dan perkiraan), yang tersedia mulai paket **Premium**.',
            'poin' => [
                ['t' => 'Yang tetap bisa Anda tanyakan sekarang: omzet hari ini, ringkasan toko, stok saat ini, pesanan aktif, tagihan, dan panduan cara pakai.', 'k' => 'info'],
                ['t' => $pemilik ? 'Untuk upgrade, hubungi tim RINFIS lewat tombol WhatsApp di halaman ini; data toko tetap utuh.' : 'Minta pemilik toko untuk upgrade paket.', 'k' => 'info']
            ],
            'tabel' => null, 'grafik' => null,
            'saran' => ['Omzet hari ini', 'Ringkasan toko', 'Paket saya'],
            'tautan' => []
        ];
    }

    private function sapaan(array $profil, bool $pemilik): array
    {
        $nama = trim((string)($profil['nama'] ?? ''));
        $depan = $nama !== '' ? explode(' ', $nama)[0] : '';

        return [
            'judul' => 'Halo',
            'ringkas' => 'Halo' . ($depan !== '' ? ', ' . $depan : '') . '! Saya **RIFA**, asisten RINFIS. Saya bisa menganalisis data toko Anda (penjualan, stok, kas, tagihan, dapur, pelanggan) dan menjelaskan cara memakai fitur.',
            'poin' => [['t' => 'Cukup tanyakan dengan bahasa sehari-hari, misalnya "omzet minggu ini" atau "stok apa yang mau habis?".', 'k' => 'info']],
            'tabel' => null, 'grafik' => null,
            'saran' => ['Ringkasan toko', 'Omzet minggu ini', 'Stok yang akan habis', 'Apa yang bisa kamu lakukan?'],
            'tautan' => []
        ];
    }

    private function menu(bool $pemilik): array
    {
        $poin = [
            ['t' => '**Penjualan**: "omzet bulan ini", "bandingkan dengan bulan lalu", "produk terlaris 7 hari", "produk yang kurang laku", "jam dan hari paling ramai", "penjualan per kategori".', 'k' => 'info'],
            ['t' => '**Stok**: "stok yang akan habis", "stok telur berapa?", "bahan paling banyak terpakai", "kapan perlu belanja?".', 'k' => 'info'],
            ['t' => '**Keuangan**: "saldo semua akun", "arus kas bulan ini", "tagihan yang jatuh tempo", "siapa yang berhutang?", "metode bayar terbanyak".', 'k' => 'info'],
            ['t' => '**Dapur & pelanggan**: "pesanan aktif sekarang", "kecepatan dapur", "rating pelanggan", "pelanggan paling sering", "tingkat pembatalan".', 'k' => 'info'],
            ['t' => '**Ringkasan otomatis**: "ringkasan toko" memeriksa penjualan, stok, tagihan, rating, dan menandai hal mendesak.', 'k' => 'info'],
            ['t' => '**Cara pakai**: "cara pelanggan berhutang", "cara buat bahan baku punya resep", "cara atur akses staf", "cara QR Order", dan lainnya.', 'k' => 'info'],
            ['t' => 'Sebut nama produk atau bahan untuk analisis spesifik, mis. "penjualan nasi goreng bulan ini" atau "stok gula".', 'k' => 'baik'],
            ['t' => 'Catatan: sistem belum menyimpan harga beli, jadi laba/untung bersih belum bisa dihitung; yang dianalisis adalah omzet (nilai penjualan).', 'k' => 'perhatian']
        ];

        if ($pemilik) {
            $poin[] = ['t' => '**Pemilik**: "kinerja staf" dan "paket saya" juga tersedia.', 'k' => 'info'];
        }

        return [
            'judul' => 'Yang bisa RIFA lakukan',
            'ringkas' => 'Saya menjawab dari **data toko Anda yang aktif saat ini**, bukan jawaban generik. Contoh pertanyaan:',
            'poin' => $poin, 'tabel' => null, 'grafik' => null,
            'saran' => ['Ringkasan toko', 'Omzet minggu ini', 'Produk terlaris 30 hari', 'Tagihan yang jatuh tempo'],
            'tautan' => []
        ];
    }

    private function tidakPaham(): array
    {
        return [
            'judul' => 'Belum paham',
            'ringkas' => 'Maaf, saya belum menangkap maksud pertanyaan itu. Coba tanyakan tentang data toko atau cara pakai fitur.',
            'poin' => [['t' => 'Contoh: "omzet kemarin", "produk terlaris bulan ini", "stok yang mau habis", "siapa yang berhutang", "cara pakai Kasir". Ketik "apa yang bisa kamu lakukan" untuk daftar lengkap.', 'k' => 'info']],
            'tabel' => null, 'grafik' => null,
            'saran' => ['Apa yang bisa kamu lakukan?', 'Ringkasan toko', 'Omzet minggu ini'],
            'tautan' => []
        ];
    }

    /** @param array{id:string, panduan:array, skor:int, lain:string[]} $hit */
    private function panduan(array $hit): array
    {
        $p = $hit['panduan'];
        $poin = [];

        foreach ($p['langkah'] as $i => $langkah) {
            $poin[] = ['t' => ($i + 1) . '. ' . $langkah, 'k' => 'info'];
        }

        foreach ($p['tips'] as $tip) {
            $poin[] = ['t' => 'Tips: ' . $tip, 'k' => 'baik'];
        }

        $saran = [];

        foreach ($hit['lain'] as $id) {
            $saran[] = 'Cara ' . strtolower(RifaPanduan::DAFTAR[$id]['judul']);
        }

        return [
            'judul' => $p['judul'],
            'ringkas' => 'Berikut panduannya: **' . $p['judul'] . '**.',
            'poin' => $poin, 'tabel' => null, 'grafik' => null,
            'saran' => $saran ?: ['Apa yang bisa kamu lakukan?'],
            'tautan' => $p['halaman']
        ];
    }
}
