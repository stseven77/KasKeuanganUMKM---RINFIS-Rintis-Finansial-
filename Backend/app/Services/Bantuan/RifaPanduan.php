<?php

namespace App\Services\Bantuan;

/**
 * Basis pengetahuan "cara pakai" RIFA. Berisi panduan singkat per fitur RINFIS yang SUDAH ada (sampai 13-11-2026).
 * Dicocokkan dengan kata kunci; paket & harga TIDAK ditulis di sini (diambil dari PaketService oleh RifaAnalisis
 * supaya selalu sama dengan aturan sebenarnya).
 *
 * Bentuk satu panduan: judul, kunci (frasa pemicu, sudah huruf kecil), langkah[], tips[], halaman[] (berkas katalog).
 */
class RifaPanduan
{
    public const DAFTAR = [
        'kasir' => [
            'judul' => 'Mencatat penjualan di Kasir',
            'kunci' => ['kasir' => 4, 'pos' => 3, 'jualan' => 3, 'menjual' => 3, 'input pesanan' => 6, 'catat penjualan' => 7, 'bayar sekarang' => 7, 'struk' => 5, 'cetak struk' => 8, 'kembalian' => 5, 'keranjang' => 5],
            'langkah' => [
                'Buka **Kasir**, ketuk produk untuk memasukkannya ke keranjang (atur jumlah dan tambahkan catatan per item bila perlu).',
                'Isi nama (dan nomor telepon) pelanggan, lalu ketuk **Bayar**.',
                'Pilih **Bayar Sekarang** dan akun pembayaran (tunai, bank, atau e-wallet). Untuk tunai, isi uang diterima agar kembalian terhitung.',
                'Ketuk **Konfirmasi Pembayaran**. Transaksi tercatat, uang masuk ke akun yang dipilih, dan pesanan masuk ke dapur.',
            ],
            'tips' => ['Stok produk tidak berkurang saat dibayar, melainkan saat item diproses dapur.', 'Struk bisa dicetak ke printer thermal Bluetooth dari layar sukses.'],
            'halaman' => ['kasir.php', 'daftar_pesanan.php']
        ],
        'bayar_nanti' => [
            'judul' => 'Bayar Nanti dan pesanan pelanggan',
            'kunci' => ['bayar nanti' => 9, 'bayar belakangan' => 8, 'dibayar nanti' => 9, 'pesanan pelanggan' => 7, 'belum bayar' => 4, 'terima pembayaran' => 6],
            'langkah' => [
                'Di Kasir pilih **Bayar Nanti**: pesanan langsung masuk ke dapur tanpa pembayaran.',
                'Saat pelanggan membayar, ketuk **Pesanan Pelanggan**, pilih pesanannya, lalu **Terima Pembayaran**.',
                'Selama pesanan belum selesai, jumlah/catatan item yang masih menunggu bisa dibetulkan sebelum dibayar.',
            ],
            'tips' => ['Pesanan dari QR Order juga muncul di Pesanan Pelanggan sampai dibayar.'],
            'halaman' => ['kasir.php']
        ],
        'berhutang' => [
            'judul' => 'Pelanggan berhutang (piutang) dari Kasir',
            'kunci' => ['berhutang' => 10, 'pelanggan berhutang' => 10, 'ngutang' => 8, 'hutang pelanggan' => 9, 'piutang pelanggan' => 10, 'bayar belakangan' => 4, 'catat hutang' => 8, 'bon pelanggan' => 8, 'kasbon' => 7],
            'langkah' => [
                'Di Kasir ketuk **Bayar**, lalu pilih **Berhutang**.',
                'Isi **nama** dan **nomor telepon** pelanggan (wajib), janji bayar (tenggat), dan catatan bila perlu.',
                'Ketuk **Catat Sebagai Piutang**. Pesanan tetap dikerjakan dapur sampai selesai; tidak ada transaksi dan tidak ada uang masuk.',
                'Saat pelanggan membayar, buka **Tagihan**, cari piutangnya, ketuk **Terima**, lalu pilih akun tempat uang masuk. Bisa dicicil.',
            ],
            'tips' => ['Pesanan yang sudah berhutang isinya terkunci; nominal piutang sama dengan total pesanan.', 'Pesanan berhutang bisa dibatalkan selama piutangnya belum dibayar sepeser pun.'],
            'halaman' => ['kasir.php', 'tagihan.php']
        ],
        'daftar_pesanan' => [
            'judul' => 'Alur dapur per item (Daftar Pesanan)',
            'kunci' => ['daftar pesanan' => 9, 'dapur' => 6, 'proses pesanan' => 8, 'proses item' => 9, 'selesaikan' => 6, 'kitchen' => 6, 'status item' => 9, 'per item' => 8, 'per pesanan' => 7, 'diproses' => 5, 'status pesanan' => 7],
            'langkah' => [
                'Buka **Daftar Pesanan**. Tampilan **Per Item** menampilkan makanan/minuman yang harus dikerjakan beserta nama pemesannya; **Per Pesanan** menampilkan pesanan siapa saja beserta rincian itemnya.',
                'Ketuk **Proses** pada sebuah item: stok item itu (dan bahan resepnya) berkurang saat itu juga, dan pesanan otomatis berstatus **diproses**.',
                'Setelah selesai dimasak, ketuk **Selesai** pada item. Bila SEMUA item pesanan selesai, pesanan otomatis **selesai**.',
                '**Proses Semua** / **Selesaikan Semua** ada di modal **Kelola Pesanan** untuk mengerjakan seluruh item sekaligus.',
            ],
            'tips' => ['Pelanggan QR Order melihat status tiap item (menunggu, dimasak, siap) di halaman pesannya.', 'Pesanan yang sebagian itemnya sudah diproses tidak bisa dibatalkan karena bahan sudah terpakai.'],
            'halaman' => ['daftar_pesanan.php']
        ],
        'tambah_pesanan' => [
            'judul' => 'Menambah atau mengubah pesanan yang sudah masuk',
            'kunci' => ['tambah pesanan' => 9, 'ubah pesanan' => 9, 'edit pesanan' => 9, 'tambah porsi' => 9, 'kurangi porsi' => 8, 'hapus item' => 8, 'salah pesan' => 7, 'ganti pesanan' => 7],
            'langkah' => [
                'Di Kasir buka **Pesanan Pelanggan** dan pilih pesanannya.',
                'Item yang masih **menunggu** bebas diubah: jumlah, catatan, atau dihapus.',
                'Item yang sudah **diproses/selesai** terkunci: hanya bisa ditambah (jadi item baru bertanda TAMBAHAN yang menunggu diproses).',
                'Ketuk **Simpan Perubahan** (atau **Simpan Tambahan**).',
            ],
            'tips' => ['Pesanan yang sudah dibayar atau sudah dicatat berhutang tidak bisa diubah isinya.'],
            'halaman' => ['kasir.php']
        ],
        'qr_order' => [
            'judul' => 'QR Order untuk pelanggan',
            'kunci' => ['qr order' => 10, 'qr' => 5, 'scan' => 5, 'pesan sendiri' => 7, 'kode qr' => 8, 'meja' => 4, 'menu digital' => 8, 'pesan_makanan' => 6],
            'langkah' => [
                'Buka **QR Order**, unduh/cetak kode QR toko, dan letakkan di meja atau kasir.',
                'Pelanggan memindai QR, memilih menu, mengisi nama, lalu mengirim pesanan.',
                'Pesanan muncul di **Daftar Pesanan** (sumber QR Order) dan di **Pesanan Pelanggan** Kasir untuk dibayar.',
                'Pelanggan memantau status tiap item di halamannya dan bisa memberi rating setelah pesanan selesai dan dibayar.',
            ],
            'tips' => ['Halaman QR Order di dashboard hanya terbuka mulai paket Starter.'],
            'halaman' => ['qr_order.php', 'daftar_pesanan.php']
        ],
        'produk' => [
            'judul' => 'Mengelola produk dan kategori',
            'kunci' => ['produk' => 4, 'menu' => 3, 'tambah produk' => 9, 'harga jual' => 7, 'kategori produk' => 8, 'foto produk' => 7, 'mode stok' => 8, 'stok otomatis' => 8, 'catat sendiri' => 7],
            'langkah' => [
                'Buka **Produk** lalu **Tambah Produk**: isi nama, harga jual, kategori, foto, dan satuan.',
                'Pilih **mode stok**: **Otomatis** (stok mengikuti **Produk Jadi** = bahan baku yang dijual langsung, atau **Resep**) atau **Catat Sendiri** (angka stok Anda catat manual).',
                'Untuk mode otomatis ada dua pilihan: **Produk Jadi** (jual satu bahan baku apa pun langsung) atau **Resep** (beberapa bahan baku dengan takarannya per porsi, dilihat di **Resep Produk**).',
            ],
            'tips' => ['Kategori diatur di Kategori Produk dan dipakai untuk analisis penjualan per kategori.'],
            'halaman' => ['produk.php', 'kategori_produk.php', 'resep_produk.php']
        ],
        'bahan_baku' => [
            'judul' => 'Bahan baku dan stok',
            'kunci' => ['bahan baku' => 9, 'bahan mentah' => 9, 'barang jadi' => 6, 'catat stok' => 8, 'tambah stok' => 8, 'suplai' => 6, 'satuan' => 4, 'konversi satuan' => 8, 'konversi' => 6],
            'langkah' => [
                'Buka **Bahan Baku** lalu **Tambah Bahan Baku**: isi nama, satuan, dan stok awal. Hanya ada satu jenis bahan baku; yang membedakan hanya apakah bahan itu **punya resep** atau tidak.',
                'Tambah stok lewat **Transaksi Bahan Baku** (catat nota pembelian, pilih *Langsung masuk stok* atau simpan dulu lalu tekan **Masukkan ke stok**); semua pergerakan tercatat di **Riwayat Stok**.',
                'Bila resep memakai satuan lain (mis. resep dalam gram, stok dalam kg), atur di **Konversi Satuan**.',
            ],
            'tips' => ['Riwayat Stok tersedia mulai paket Premium.'],
            'halaman' => ['bahan_baku.php', 'konversi_bahan.php', 'riwayat_stok.php']
        ],
        'resep_bahan' => [
            'judul' => 'Bahan baku yang punya resep (diproduksi sendiri)',
            'kunci' => ['setengah jadi' => 10, 'setengah_jadi' => 10, 'punya resep' => 9, 'bahan beresep' => 10, 'resep bahan baku' => 10, 'tanpa resep' => 9, 'jual per bahan' => 10, 'jual bahan mentah' => 10, 'jual bahan baku' => 10, 'hasil per batch' => 9, 'batch' => 5, 'produksi' => 4],
            'langkah' => [
                'Buka **Bahan Baku** lalu **Tambah Bahan Baku** (atau **Edit** bahan yang sudah ada) dan centang **Bahan baku ini punya resep**.',
                '**Resep tidak wajib.** Isi **Hasil per 1 batch** dan bahan baku apa saja yang dipakai untuk 1 batch itu. Bila stok siap kurang saat bahan ini terpakai, sistem membuat batch dari komponennya otomatis. Tanpa resep, bahan hanya memakai stok yang tercatat (tambah lewat **Suplai**).',
                'Untuk **menjual bahan baku per bahan**: di **Produk**, pilih cara stok Otomatis lalu **Produk Jadi** dan pilih bahan baku itu (boleh bahan yang beresep maupun tidak).',
            ],
            'tips' => ['Resep bahan baku tidak boleh melingkar (A memakai B, B memakai A).'],
            'halaman' => ['bahan_baku.php', 'produk.php', 'resep_produk.php']
        ],
        'staf' => [
            'judul' => 'Staf dan akses halaman',
            'kunci' => ['staf' => 7, 'karyawan' => 6, 'tambah staf' => 9, 'akses halaman' => 10, 'hak akses' => 9, 'atur akses' => 9, 'owner cabang' => 8, 'batasi akses' => 9, 'izin halaman' => 9, 'role' => 3, 'peran' => 4],
            'langkah' => [
                'Buka **Manajemen Staf** (paket Bisnis ke atas) lalu **Tambah Staf**: isi nama, email (untuk login), kata sandi, peran, dan toko.',
                'Peran **Karyawan** langsung masuk ke Kasir; **Owner Cabang** masuk ke dashboard tokonya.',
                'Di bagian **Akses Halaman** pilih **Bawaan peran** atau **Atur sendiri** lalu centang halaman yang boleh dibuka staf itu (seperti paket custom).',
                'Halaman **Multi Cabang** dan **Staf** selalu khusus owner dan tidak bisa diberikan.',
            ],
            'tips' => ['Halaman yang tidak ada di paket Anda tidak muncul di daftar centang.', 'Menonaktifkan staf mencegah login tanpa menghapus riwayat transaksinya.'],
            'halaman' => ['staf.php']
        ],
        'akun_pembayaran' => [
            'judul' => 'Akun pembayaran dan saldo',
            'kunci' => ['akun pembayaran' => 10, 'tambah akun' => 8, 'rekening' => 5, 'saldo awal' => 8, 'foto qris' => 8, 'akun utama' => 8, 'laci kas' => 7],
            'langkah' => [
                'Buka **Akun Pembayaran** lalu tambah akun (Kas Tunai, Transfer Bank, atau Dompet Digital) beserta saldo awalnya.',
                'Tandai satu akun sebagai **utama** agar terpilih otomatis di Kasir; untuk QRIS unggah foto QR-nya.',
                'Saldo bertambah/berkurang otomatis dari transaksi, tagihan, dan mutasi kas manual.',
            ],
            'tips' => ['Akun yang sudah dipakai transaksi tidak bisa dihapus (riwayat harus utuh).'],
            'halaman' => ['akun_pembayaran.php']
        ],
        'mutasi_kas' => [
            'judul' => 'Mutasi Kas',
            'kunci' => ['mutasi kas' => 10, 'catat mutasi' => 9, 'uang masuk manual' => 8, 'uang keluar manual' => 8, 'pengeluaran toko' => 6],
            'langkah' => [
                'Buka **Mutasi Kas** (paket Premium ke atas). Semua uang masuk/keluar tampil beserta asalnya (penjualan, tagihan, atau manual).',
                'Untuk pengeluaran/pemasukan di luar penjualan ketuk **Catat Mutasi Kas**, pilih akun, jenis, nominal, dan keterangan.',
                'Mutasi dari penjualan dan dari tagihan terkunci; koreksi lewat transaksi/tagihan asalnya.',
            ],
            'tips' => ['Uang keluar tidak boleh membuat saldo akun negatif.'],
            'halaman' => ['mutasi_kas.php']
        ],
        'tagihan' => [
            'judul' => 'Tagihan: hutang, piutang, dan biaya',
            'kunci' => ['tagihan' => 8, 'hutang' => 8, 'utang' => 8, 'piutang' => 9, 'biaya operasional' => 8, 'jatuh tempo' => 7, 'bayar tagihan' => 9, 'cicil' => 7, 'bunga' => 5],
            'langkah' => [
                'Buka **Tagihan** lalu **Tambah Tagihan** dan pilih jenis: **Hutang** (kita berutang), **Piutang** (orang berutang ke kita), atau **Biaya** (listrik, sewa).',
                'Untuk hutang: centang **uang masuk ke akun** bila uangnya benar-benar masuk ke rekening/laci (kas bertambah); kosongkan bila bukan uang.',
                'Untuk piutang: centang **ada uang keluar** bila Anda meminjamkan uang dari akun (kas berkurang); kosongkan bila tidak ada uang keluar.',
                'Bayar / terima cicilan lewat tombol **Bayar** atau **Terima**. Pilih akunnya, atau **Tanpa akun** bila tidak lewat akun pembayaran.',
                'Tagihan berulang (mingguan/bulanan/tahunan) membuat periode berikutnya otomatis saat lunas.',
            ],
            'tips' => ['Bunga dihitung flat sekali di awal: total = pokok x (1 + bunga%).', 'Piutang dari Kasir (Berhutang) otomatis muncul di sini dengan nama dan nomor telepon pelanggan.'],
            'halaman' => ['tagihan.php']
        ],
        'riwayat' => [
            'judul' => 'Halaman riwayat (transaksi, mutasi kas, stok)',
            'kunci' => ['riwayat transaksi' => 10, 'riwayat stok' => 10, 'riwayat' => 4, 'batalkan transaksi' => 8, 'cari invoice' => 7, 'invoice' => 5],
            'langkah' => [
                '**Riwayat Transaksi** menampilkan semua pembayaran; dari sini transaksi yang salah bisa dibatalkan.',
                '**Mutasi Kas** menampilkan semua uang masuk/keluar per akun.',
                '**Riwayat Stok** mencatat tiap pergerakan stok (masuk, keluar, penyesuaian, retur) beserta stok sebelum dan sesudahnya.',
            ],
            'tips' => ['Ketiga halaman riwayat hanya terbuka mulai paket Premium.'],
            'halaman' => ['riwayat_transaksi.php', 'mutasi_kas.php', 'riwayat_stok.php']
        ],
        'feedback' => [
            'judul' => 'Rating dan feedback pelanggan',
            'kunci' => ['rating' => 7, 'feedback' => 8, 'panggil dan rating' => 10, 'ulasan' => 7, 'bintang' => 6],
            'langkah' => [
                'Pesanan Kasir yang sudah selesai dan dibayar bisa dinilai lewat tombol **Panggil & Rating** di Kasir.',
                'Pelanggan QR Order menilai sendiri di halaman pesannya setelah pesanan selesai dan dibayar.',
                'Lihat seluruh penilaian di **Feedback Pelanggan**.',
            ],
            'tips' => ['Pesanan yang berhutang belum bisa dinilai sampai dibayar.'],
            'halaman' => ['feedback.php', 'kasir.php']
        ],
        'multi_cabang' => [
            'judul' => 'Multi cabang',
            'kunci' => ['multi cabang' => 10, 'multicabang' => 10, 'cabang' => 8, 'tambah cabang' => 10, 'pindah toko' => 8, 'toko baru' => 7, 'dashboard gabungan' => 9],
            'langkah' => [
                'Paket **Bisnis** ke atas mendukung beberapa toko (batas jumlah toko mengikuti paket).',
                'Tambah cabang di **Multi Cabang**; pindah toko lewat tombol toko di bagian atas.',
                'Dashboard gabungan dan feedback semua cabang ada di menu Multi Cabang.',
            ],
            'tips' => ['Data (produk, stok, kas, tagihan) dipisah per toko.'],
            'halaman' => ['multicabang.php', 'multicabang/dashboard.php']
        ],
        'mulai' => [
            'judul' => 'Memulai dari nol',
            'kunci' => ['mulai' => 6, 'pertama kali' => 9, 'setup' => 8, 'persiapan' => 7, 'baru daftar' => 9, 'langkah awal' => 9, 'urutan' => 5, 'harus mulai dari mana' => 10],
            'langkah' => [
                'Buat **Akun Pembayaran** (minimal Kas Tunai) di Akun Pembayaran.',
                'Tambahkan **Kategori Produk**, lalu **Bahan Baku** bila Anda mengelola stok bahan.',
                'Buat **Produk** dan hubungkan ke resep bila stoknya otomatis.',
                'Coba satu penjualan di **Kasir**, lalu proses di **Daftar Pesanan** dan cek stoknya.',
                'Tambahkan **Staf** (Bisnis ke atas) dan atur akses halamannya bila perlu.',
            ],
            'tips' => ['Tanyakan "ringkasan toko" kapan saja untuk melihat hal yang perlu diperhatikan.'],
            'halaman' => ['akun_pembayaran.php', 'produk.php', 'kasir.php']
        ],
        'keamanan' => [
            'judul' => 'Keamanan dan akses data',
            'kunci' => ['aman' => 5, 'keamanan' => 9, 'data saya' => 6, 'password' => 6, 'kata sandi' => 7, 'pin' => 4, 'enkripsi' => 7, 'cloud' => 5, 'lupa password' => 9],
            'langkah' => [
                'Data tersimpan di server dan hanya bisa dibuka setelah login; setiap permintaan diperiksa menurut toko dan peran akun.',
                'Kata sandi disimpan dalam bentuk hash, tidak bisa dilihat siapa pun termasuk owner.',
                'Batasi staf dengan peran dan **Akses Halaman** agar hanya membuka yang perlu.',
            ],
            'tips' => ['Gunakan kata sandi unik dan jangan membagikan akun owner.'],
            'halaman' => ['staf.php']
        ]
    ];

    private static function memuat(string $kalimat, string $frasa): bool
    {
        return strpos(' ' . $kalimat . ' ', ' ' . $frasa . ' ') !== false;
    }

    /**
     * Panduan yang paling cocok dengan kalimat (sudah dinormalkan), atau null. Ambang skor menghindari jawaban asal;
     * $longgar = kalimat jelas bertanya cara pakai (RifaPemahaman::tanyaCara), ambangnya lebih rendah.
     *
     * @return array{id:string, panduan:array, skor:int, lain:string[]}|null
     */
    public static function cari(string $k, bool $longgar = false): ?array
    {
        $skor = [];

        foreach (self::DAFTAR as $id => $p) {
            foreach ($p['kunci'] as $frasa => $bobot) {
                if (self::memuat($k, $frasa)) {
                    $skor[$id] = ($skor[$id] ?? 0) + $bobot + substr_count($frasa, ' ') * 2;
                }
            }
        }

        if (!$skor) {
            return null;
        }

        arsort($skor);
        $id = (string)array_key_first($skor);

        // Pertanyaan bernada "cara ..." cukup cocok pada satu kata kunci panduan; selain itu butuh kecocokan lebih kuat.
        if ($skor[$id] < ($longgar ? 3 : 5)) {
            return null;
        }

        $lain = [];

        foreach (array_slice(array_keys($skor), 1, 2) as $x) {
            if ($skor[$x] >= 6) {
                $lain[] = (string)$x;
            }
        }

        return ['id' => $id, 'panduan' => self::DAFTAR[$id], 'skor' => (int)$skor[$id], 'lain' => $lain];
    }
}
