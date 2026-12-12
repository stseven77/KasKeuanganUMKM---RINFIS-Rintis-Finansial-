<?php

namespace App\Services\Bantuan;

use DateTime;

/**
 * Pemahaman bahasa RIFA (Bahasa Indonesia, tanpa layanan AI luar): mengubah kalimat pengguna menjadi NIAT (intent)
 * + parameter (periode, jumlah teratas, nama produk / bahan yang disebut).
 *
 * Cara kerja: kalimat dinormalkan (huruf kecil, tanda baca dibuang, singkatan umum dibakukan) lalu setiap niat punya
 * daftar kata kunci berbobot; niat dengan skor tertinggi menang. Frasa lebih spesifik (mis. "stok habis") bernilai
 * lebih besar daripada kata umum (mis. "stok"). Tidak ada SQL yang dibuat dari kalimat pengguna: niat hanya memilih
 * analisis bawaan di RifaAnalisis, dan parameter dikirim sebagai parameter query terikat.
 */
class RifaPemahaman
{
    /** niat => [kata kunci => bobot]. Kata kunci dicocokkan sebagai frasa utuh pada kalimat yang sudah dinormalkan. */
    private const NIAT = [
        'sapaan' => ['halo' => 3, 'hai' => 3, 'hi' => 2, 'selamat pagi' => 3, 'selamat siang' => 3, 'selamat sore' => 3, 'selamat malam' => 3, 'assalamualaikum' => 3, 'permisi' => 2],
        'terima_kasih' => ['terima kasih' => 5, 'terimakasih' => 5, 'makasih' => 5, 'thanks' => 4, 'thx' => 4, 'suwun' => 4, 'matur nuwun' => 4],
        'menu_bantuan' => ['bisa apa' => 6, 'apa yang bisa' => 6, 'kamu bisa' => 4, 'fitur rifa' => 6, 'menu bantuan' => 6, 'bantuan apa' => 5, 'apa saja yang bisa' => 6, 'contoh pertanyaan' => 6, 'bisa bantu apa' => 6],
        'ringkasan' => ['ringkasan' => 6, 'rangkuman' => 6, 'analisis bisnis' => 7, 'analisa bisnis' => 7, 'kondisi toko' => 7, 'kondisi usaha' => 7, 'kondisi bisnis' => 7, 'kabar toko' => 6, 'bagaimana toko' => 6, 'gimana toko' => 6, 'insight' => 6, 'evaluasi' => 4, 'laporan' => 3, 'perkembangan' => 4, 'performa' => 4, 'kinerja toko' => 6, 'cek toko' => 5, 'apa yang perlu' => 4, 'perlu diperhatikan' => 5, 'masalah' => 2],
        'omzet' => ['omzet' => 7, 'omset' => 7, 'penjualan' => 6, 'pendapatan' => 6, 'pemasukan' => 4, 'berapa jual' => 5, 'laku berapa' => 5, 'transaksi' => 4, 'jumlah transaksi' => 6, 'rata rata transaksi' => 6, 'tren penjualan' => 7, 'naik atau turun' => 6, 'naik turun' => 5, 'bandingkan penjualan' => 7, 'dibanding' => 3, 'dibandingkan' => 3, 'sales' => 4, 'untung' => 2, 'periode lalu' => 8, 'periode sebelumnya' => 8, 'bandingkan' => 5],
        'produk_terlaris' => ['terlaris' => 8, 'paling laku' => 8, 'paling laris' => 8, 'laris' => 5, 'best seller' => 8, 'bestseller' => 8, 'paling banyak terjual' => 8, 'paling banyak dibeli' => 8, 'populer' => 5, 'favorit' => 5, 'menu favorit' => 7, 'andalan' => 4, 'top produk' => 7, 'produk teratas' => 7, 'menu terlaris' => 8, 'banyak diminati' => 6],
        'produk_sepi' => ['kurang laku' => 8, 'tidak laku' => 8, 'paling sepi' => 8, 'sepi' => 5, 'paling sedikit' => 6, 'jarang laku' => 8, 'jarang terjual' => 8, 'tidak terjual' => 8, 'belum terjual' => 7, 'kurang laris' => 8, 'tidak laris' => 8, 'dead stock' => 8, 'produk mati' => 7, 'menu sepi' => 8, 'sebaiknya dihapus' => 6, 'layak dihapus' => 6, 'evaluasi menu' => 6],
        'stok_menipis' => ['stok menipis' => 9, 'hampir habis' => 9, 'akan habis' => 9, 'segera habis' => 9, 'mau habis' => 9, 'kapan habis' => 9, 'stok habis' => 8, 'kehabisan' => 7, 'habis' => 4, 'restock' => 8, 'belanja bahan' => 8, 'perlu dibeli' => 7, 'harus dibeli' => 7, 'perlu belanja' => 8, 'daftar belanja' => 8, 'stok kritis' => 9, 'stok rendah' => 8, 'prediksi stok' => 9, 'perkiraan stok' => 9, 'stok minimum' => 8],
        'stok_info' => ['stok' => 3, 'sisa stok' => 5, 'berapa stok' => 6, 'persediaan' => 4, 'sisa bahan' => 5, 'inventaris' => 3, 'gudang' => 2, 'ketersediaan' => 4, 'masih ada' => 3, 'tinggal berapa' => 5],
        'stok_pergerakan' => ['pergerakan stok' => 9, 'riwayat stok' => 8, 'mutasi stok' => 9, 'stok keluar' => 7, 'stok masuk' => 7, 'pemakaian bahan' => 8, 'bahan paling banyak' => 8, 'paling banyak dipakai' => 8, 'bahan terpakai' => 8, 'pemborosan' => 5, 'selisih stok' => 6, 'penyesuaian stok' => 7],
        'kas' => ['saldo' => 7, 'kas' => 5, 'uang masuk' => 7, 'uang keluar' => 7, 'arus kas' => 9, 'cashflow' => 8, 'cash flow' => 8, 'mutasi kas' => 9, 'mutasi' => 4, 'pengeluaran' => 6, 'pemasukan kas' => 6, 'duit' => 3, 'rekening' => 4, 'akun pembayaran' => 6, 'dompet' => 3, 'laci' => 4, 'keuangan' => 5, 'uang' => 3],
        'tagihan' => ['hutang' => 8, 'utang' => 8, 'piutang' => 9, 'tagihan' => 8, 'jatuh tempo' => 9, 'tenggat' => 7, 'berhutang' => 8, 'belum bayar' => 6, 'belum dibayar' => 6, 'belum lunas' => 7, 'cicilan' => 6, 'siapa yang berhutang' => 9, 'nunggak' => 6, 'tunggakan' => 7, 'terlambat bayar' => 7, 'biaya operasional' => 6, 'bon' => 3],
        'pesanan_aktif' => ['pesanan aktif' => 9, 'antrian' => 7, 'antrean' => 7, 'pesanan menunggu' => 8, 'pesanan diproses' => 8, 'sedang dimasak' => 8, 'dapur' => 6, 'pesanan sekarang' => 8, 'pesanan masuk' => 7, 'orderan' => 5, 'order masuk' => 6, 'yang harus dimasak' => 9, 'perlu dimasak' => 9, 'belum selesai' => 5, 'pesanan belum' => 5],
        'kecepatan_dapur' => ['lama proses' => 9, 'waktu proses' => 9, 'waktu penyajian' => 9, 'lama penyajian' => 9, 'lama menunggu' => 8, 'berapa lama' => 5, 'kecepatan dapur' => 9, 'durasi' => 6, 'lambat' => 6, 'cepat' => 3, 'waktu tunggu' => 8, 'menu paling lama' => 9, 'paling lama dimasak' => 9, 'efisiensi dapur' => 8],
        'feedback' => ['rating' => 8, 'ulasan' => 8, 'penilaian' => 8, 'bintang' => 7, 'kepuasan' => 8, 'komentar pelanggan' => 9, 'feedback' => 8, 'review' => 7, 'masukan pelanggan' => 8, 'keluhan' => 8, 'komplain' => 8, 'saran pelanggan' => 8, 'kritik' => 6, 'testimoni' => 6, 'puas' => 4],
        'pelanggan' => ['pelanggan setia' => 9, 'pelanggan terbaik' => 9, 'langganan' => 8, 'pelanggan paling' => 8, 'sering beli' => 8, 'siapa pelanggan' => 8, 'daftar pelanggan' => 8, 'jumlah pelanggan' => 8, 'pelanggan unik' => 8, 'pelanggan baru' => 7, 'pelanggan' => 3, 'pembeli' => 3, 'customer' => 4, 'loyal' => 6],
        'jam_sibuk' => ['jam sibuk' => 10, 'jam ramai' => 10, 'paling ramai' => 8, 'hari ramai' => 9, 'hari sibuk' => 9, 'hari tersibuk' => 10, 'jam tersibuk' => 10, 'waktu ramai' => 9, 'jam berapa' => 5, 'kapan ramai' => 9, 'kapan sepi' => 8, 'ramai' => 4, 'sibuk' => 4, 'puncak' => 4, 'jam buka' => 2],
        'metode_bayar' => ['metode pembayaran' => 9, 'metode bayar' => 9, 'cara bayar' => 7, 'qris' => 7, 'tunai' => 6, 'transfer' => 5, 'e wallet' => 5, 'ewallet' => 5, 'bayar pakai apa' => 8, 'pembayaran paling' => 7, 'cash' => 4, 'non tunai' => 7],
        'kategori' => ['kategori' => 8, 'per kategori' => 9, 'kelompok menu' => 7, 'jenis menu' => 7, 'makanan atau minuman' => 8, 'makanan vs minuman' => 8],
        'sumber_pesanan' => ['qr order' => 6, 'order qr' => 6, 'pesan lewat qr' => 8, 'scan qr' => 6, 'kasir vs qr' => 9, 'qr vs kasir' => 9, 'sumber pesanan' => 9, 'dari mana pesanan' => 9, 'pesanan online' => 5, 'pesanan pelanggan sendiri' => 8],
        'pembatalan' => ['batal' => 6, 'dibatalkan' => 8, 'pembatalan' => 9, 'cancel' => 6, 'refund' => 6, 'dikembalikan' => 4, 'pesanan batal' => 9, 'tingkat batal' => 9],
        'paket' => ['paket saya' => 9, 'paket langganan' => 9, 'paket apa' => 8, 'upgrade' => 7, 'downgrade' => 7, 'fitur paket' => 9, 'batas paket' => 9, 'batas transaksi' => 8, 'sisa transaksi' => 9, 'langganan' => 5, 'harga paket' => 8, 'bedanya paket' => 8, 'perbedaan paket' => 8, 'paket free' => 7, 'paket starter' => 7, 'paket premium' => 7, 'paket bisnis' => 7, 'paket enterprise' => 7, 'paket custom' => 7, 'fitur terkunci' => 8],
        'staf' => ['staf' => 7, 'karyawan' => 6, 'kasir siapa' => 8, 'kinerja kasir' => 9, 'kinerja staf' => 9, 'kinerja karyawan' => 9, 'daftar staf' => 9, 'siapa saja staf' => 9, 'aktivitas kasir' => 9, 'siapa yang mencatat' => 7, 'pegawai' => 6, 'tim saya' => 4],
        'panduan' => ['cara' => 5, 'bagaimana' => 4, 'gimana' => 4, 'tutorial' => 8, 'panduan' => 8, 'langkah' => 5, 'caranya' => 6, 'bagaimana cara' => 8, 'gimana cara' => 8, 'cara menggunakan' => 8, 'cara pakai' => 8, 'apa itu' => 7, 'apa maksud' => 6, 'jelaskan' => 5, 'fungsi' => 4, 'maksudnya' => 5, 'bantu saya' => 2, 'kenapa tidak bisa' => 6, 'tidak bisa' => 3, 'error' => 3, 'gagal' => 3, 'kenapa' => 3, 'mengapa' => 3],
    ];

    /** Niat yang harus mengalahkan "panduan" bila ada data yang bisa dianalisis (kata "cara/bagaimana" sering muncul di keduanya). */
    private const SEBAGAI_ANALISIS = ['ringkasan', 'omzet', 'produk_terlaris', 'produk_sepi', 'stok_menipis', 'kas', 'tagihan', 'pesanan_aktif', 'kecepatan_dapur', 'feedback', 'pelanggan', 'jam_sibuk', 'metode_bayar', 'kategori', 'sumber_pesanan', 'pembatalan', 'stok_pergerakan'];

    private const ANGKA_KATA = ['satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10, 'dua puluh' => 20, 'tiga puluh' => 30];

    /** Bakukan kalimat: huruf kecil, tanda baca jadi spasi, singkatan / ejaan gaul dibakukan. */
    public static function normalisasi(string $teks): string
    {
        $t = function_exists('mb_strtolower') ? mb_strtolower($teks, 'UTF-8') : strtolower($teks);
        $t = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $t) ?? $t;

        $ganti = [
            'brp' => 'berapa', 'brapa' => 'berapa', 'gmn' => 'gimana', 'gimane' => 'gimana', 'bgmn' => 'bagaimana',
            'yg' => 'yang', 'dgn' => 'dengan', 'utk' => 'untuk', 'krn' => 'karena', 'tdk' => 'tidak', 'gak' => 'tidak',
            'ga' => 'tidak', 'nggak' => 'tidak', 'enggak' => 'tidak', 'bln' => 'bulan', 'mgg' => 'minggu', 'hr' => 'hari',
            'tgl' => 'tanggal', 'trx' => 'transaksi', 'trnsaksi' => 'transaksi', 'omset' => 'omzet', 'laris' => 'laris',
            'stock' => 'stok', 'stk' => 'stok', 'lg' => 'lagi', 'blm' => 'belum', 'udh' => 'sudah', 'sdh' => 'sudah',
            'jgn' => 'jangan', 'bs' => 'bisa', 'bsa' => 'bisa', 'pls' => 'tolong', 'tlg' => 'tolong', 'mnrt' => 'menurut'
        ];

        $kata = preg_split('/\s+/u', trim($t)) ?: [];

        foreach ($kata as $i => $k) {
            if (isset($ganti[$k])) {
                $kata[$i] = $ganti[$k];
            }
        }

        return trim(implode(' ', $kata));
    }

    /** Apakah $frasa muncul sebagai kata / frasa utuh di $kalimat (keduanya sudah dinormalkan). */
    private static function memuat(string $kalimat, string $frasa): bool
    {
        return strpos(' ' . $kalimat . ' ', ' ' . $frasa . ' ') !== false;
    }

    /**
     * Periode dari kalimat. @return array{kode:string, label:string, dari:string, sampai:string, hari:int, sebelum_dari:string, sebelum_sampai:string, eksplisit:bool}
     * dari / sampai = tanggal Y-m-d INKLUSIF. sebelum_* = periode pembanding sepanjang sama persis tepat sebelum periode ini.
     */
    public static function periode(string $k, string $bawaan = '7_hari', ?DateTime $sekarang = null): array
    {
        $now = $sekarang ? new DateTime($sekarang->format('Y-m-d H:i:s')) : new DateTime('now');
        $hariIni = new DateTime($now->format('Y-m-d'));
        $eksplisit = true;
        $kode = '';

        if (self::memuat($k, 'hari ini') || self::memuat($k, 'sekarang') || self::memuat($k, 'barusan')) {
            $kode = 'hari_ini';
        } elseif (self::memuat($k, 'kemarin')) {
            $kode = 'kemarin';
        } elseif (self::memuat($k, 'minggu lalu') || self::memuat($k, 'pekan lalu')) {
            $kode = 'minggu_lalu';
        } elseif (self::memuat($k, 'minggu ini') || self::memuat($k, 'pekan ini')) {
            $kode = 'minggu_ini';
        } elseif (self::memuat($k, 'bulan lalu')) {
            $kode = 'bulan_lalu';
        } elseif (self::memuat($k, 'bulan ini')) {
            $kode = 'bulan_ini';
        } elseif (self::memuat($k, 'tahun ini')) {
            $kode = 'tahun_ini';
        } elseif (preg_match('/(\d{1,3})\s+hari(?:\s+terakhir|\s+lalu|\s+kebelakang)?/u', $k, $m) && (int)$m[1] >= 1) {
            $kode = 'n_hari:' . min(365, (int)$m[1]);
        } elseif (preg_match('/(\d{1,2})\s+minggu/u', $k, $m) && (int)$m[1] >= 1) {
            $kode = 'n_hari:' . min(365, (int)$m[1] * 7);
        } elseif (preg_match('/(\d{1,2})\s+bulan/u', $k, $m) && (int)$m[1] >= 1) {
            $kode = 'n_hari:' . min(365, (int)$m[1] * 30);
        } elseif (self::memuat($k, 'seminggu') || self::memuat($k, 'sepekan')) {
            $kode = 'n_hari:7';
        } elseif (self::memuat($k, 'sebulan')) {
            $kode = 'n_hari:30';
        } else {
            $eksplisit = false;
            $kode = $bawaan;
        }

        return self::bangunPeriode($kode, $hariIni, $eksplisit);
    }

    public static function bangunPeriode(string $kode, DateTime $hariIni, bool $eksplisit = true): array
    {
        $dari = new DateTime($hariIni->format('Y-m-d'));
        $sampai = new DateTime($hariIni->format('Y-m-d'));
        $label = '';

        if (strpos($kode, 'n_hari:') === 0) {
            $n = max(1, (int)substr($kode, 7));
            $dari->modify('-' . ($n - 1) . ' days');
            $label = $n . ' hari terakhir';
        } else {
            switch ($kode) {
                case 'hari_ini':
                    $label = 'hari ini';
                    break;
                case 'kemarin':
                    $dari->modify('-1 day');
                    $sampai->modify('-1 day');
                    $label = 'kemarin';
                    break;
                case 'minggu_ini':
                    $dari->modify('monday this week');
                    $label = 'minggu ini';
                    break;
                case 'minggu_lalu':
                    $dari->modify('monday last week');
                    $sampai = (new DateTime($dari->format('Y-m-d')))->modify('+6 days');
                    $label = 'minggu lalu';
                    break;
                case 'bulan_ini':
                    $dari = new DateTime($hariIni->format('Y-m-01'));
                    $label = 'bulan ini';
                    break;
                case 'bulan_lalu':
                    $dari = new DateTime($hariIni->format('Y-m-01'));
                    $dari->modify('-1 month');
                    $sampai = new DateTime($hariIni->format('Y-m-01'));
                    $sampai->modify('-1 day');
                    $label = 'bulan lalu';
                    break;
                case 'tahun_ini':
                    $dari = new DateTime($hariIni->format('Y-01-01'));
                    $label = 'tahun ini';
                    break;
                default: // 7_hari
                    $dari->modify('-6 days');
                    $label = '7 hari terakhir';
                    $kode = '7_hari';
            }
        }

        $hari = (int)$dari->diff($sampai)->days + 1;
        $sebelumSampai = (new DateTime($dari->format('Y-m-d')))->modify('-1 day');
        $sebelumDari = (new DateTime($sebelumSampai->format('Y-m-d')))->modify('-' . ($hari - 1) . ' days');

        return [
            'kode' => $kode,
            'label' => $label,
            'dari' => $dari->format('Y-m-d'),
            'sampai' => $sampai->format('Y-m-d'),
            'hari' => $hari,
            'sebelum_dari' => $sebelumDari->format('Y-m-d'),
            'sebelum_sampai' => $sebelumSampai->format('Y-m-d'),
            'eksplisit' => $eksplisit
        ];
    }

    /** Jumlah teratas yang diminta ("5 produk teratas", "sepuluh besar"); bawaan $bawaan, dibatasi 3..20. */
    public static function jumlahTeratas(string $k, int $bawaan = 5): int
    {
        if (preg_match('/(?:top|teratas|besar|terlaris|paling)\s+(\d{1,2})\b/u', $k, $m) || preg_match('/\b(\d{1,2})\s+(?:produk|menu|bahan|pelanggan|item|teratas|besar|terbaik|terlaris)/u', $k, $m)) {
            return max(3, min(20, (int)$m[1]));
        }

        foreach (self::ANGKA_KATA as $kata => $n) {
            if (preg_match('/\b' . $kata . '\s+(?:besar|teratas|produk|menu|bahan|pelanggan|terbaik|terlaris)\b/u', $k)) {
                return max(3, min(20, $n));
            }
        }

        return $bawaan;
    }

    /**
     * Niat terbaik untuk kalimat. @return array{niat:string, skor:int, kandidat:array<string,int>}
     * niat 'tak_dikenal' bila tidak ada kata kunci yang cocok sama sekali.
     */
    public static function niat(string $k): array
    {
        $skor = [];

        foreach (self::NIAT as $niat => $kata) {
            foreach ($kata as $frasa => $bobot) {
                if (self::memuat($k, $frasa)) {
                    // Frasa lebih panjang = lebih spesifik, diberi bonus kecil agar menang atas kata tunggal.
                    $skor[$niat] = ($skor[$niat] ?? 0) + $bobot + (substr_count($frasa, ' ') * 2);
                }
            }
        }

        if (!$skor) {
            return ['niat' => 'tak_dikenal', 'skor' => 0, 'kandidat' => []];
        }

        arsort($skor);
        $kandidat = $skor;
        $terbaik = (string)array_key_first($skor);

        // "bagaimana cara ... penjualan" dsb.: pertanyaan cara (panduan) tetap panduan hanya bila kata tanya cara dominan.
        if ($terbaik === 'panduan') {
            foreach (self::SEBAGAI_ANALISIS as $a) {
                if (isset($skor[$a]) && $skor[$a] >= 8 && !self::memuat($k, 'cara') && !self::memuat($k, 'tutorial') && !self::memuat($k, 'panduan')) {
                    $terbaik = $a;
                    break;
                }
            }
        }

        return ['niat' => $terbaik, 'skor' => (int)$skor[$terbaik], 'kandidat' => $kandidat];
    }

    /**
     * Cari nama dari daftar ($nama = [id => nama]) yang disebut dalam kalimat. Kecocokan terpanjang menang; nama
     * dengan beberapa kata juga cocok bila SEMUA kata bermaknanya (>= 3 huruf) ada di kalimat.
     *
     * @param array<int,string> $nama
     * @return array{id:int, nama:string}|null
     */
    public static function sebutan(string $k, array $nama): ?array
    {
        $terbaik = null;
        $panjang = 0;
        $abaikan = ['dan', 'dengan', 'yang', 'untuk', 'isi', 'rasa', 'porsi'];

        foreach ($nama as $id => $n) {
            $nn = self::normalisasi((string)$n);

            if ($nn === '' || strlen($nn) < 3) {
                continue;
            }

            $cocok = self::memuat($k, $nn);

            if (!$cocok) {
                $kata = array_values(array_filter(explode(' ', $nn), static fn ($x) => strlen($x) >= 3 && !in_array($x, $abaikan, true)));

                if (count($kata) >= 2) {
                    $cocok = true;

                    foreach ($kata as $x) {
                        if (!self::memuat($k, $x)) {
                            $cocok = false;
                            break;
                        }
                    }
                }
            }

            if ($cocok && strlen($nn) > $panjang) {
                $panjang = strlen($nn);
                $terbaik = ['id' => (int)$id, 'nama' => (string)$n];
            }
        }

        return $terbaik;
    }

    /** Kalimat bernada "bagaimana cara / jelaskan / apa itu ..." (pertanyaan cara pakai, bukan permintaan data). */
    public static function tanyaCara(string $k): bool
    {
        foreach (['cara', 'caranya', 'tutorial', 'panduan', 'langkah', 'jelaskan', 'apa itu', 'apa fungsi', 'apa maksud', 'maksudnya', 'cara kerja', 'bagaimana bekerja', 'gimana kerjanya', 'bagaimana kerjanya'] as $f) {
            if (self::memuat($k, $f)) {
                return true;
            }
        }

        return false;
    }

    /** Apakah kalimat hanya berisi petunjuk periode tanpa niat lain (mis. "bulan lalu?" / "kalau kemarin?"). */
    public static function hanyaPeriode(string $k): bool
    {
        $sisa = preg_replace('/\b(kalau|bagaimana|gimana|dengan|untuk|dan|yang|lalu|kemarin|hari|ini|minggu|bulan|tahun|sekarang|terakhir|\d+|sebulan|seminggu|sepekan|pekan|kalau|nah|terus|lalu|dong|ya|deh|kok)\b/u', ' ', $k) ?? $k;

        return trim($sisa) === '';
    }
}
