<?php

namespace App\Services\Akses;

use PDO;
use Throwable;
use App\Repositories\Akses\AksesRepository;
use App\Repositories\Autentifikasi\UserRepository;

/**
 * Satu-satunya tempat yang memutuskan: "user ini boleh membuka halaman mana, dan masuknya ke mana".
 * Dipakai AuthController (tujuan setelah login), header halaman owner / multi cabang (gerbang +
 * isi menu), dan footer.
 *
 * Hak akses = (halaman milik PERAN) dipotong (batas PAKET milik OWNER toko):
 *
 *   peran            halaman peran
 *   --------------   ------------------------------------------------------------------
 *   owner            semua halaman
 *   penjaga_pusat    (23-11-2026) SEMUA halaman toko boleh dibuka dan diubah, tetapi BAWAANNYA hanya: Staf, Feedback, Pengaturan
 *                    Toko (Operasional), Bahan Baku, Resep Produk, Riwayat Stok, Riwayat Transaksi, Mutasi Kas, Tagihan.
 *                    TIDAK pernah ke halaman Multi Cabang. Melihat SEMUA toko perusahaannya (pindah toko seperti owner,
 *                    tanpa tambah / ubah cabang). Owner utama bisa menambah halaman lewat akses kustom.
 *                    HANYA untuk paket Enterprise / Custom: perusahaan berpaket Bisnis tidak dapat menambah maupun memiliki
 *                    penjaga pusat (akun yang tersisa tidak mendapat halaman apa pun; PaketService::bolehPenjagaPusat).
 *   owner_cabang     semua halaman toko (termasuk Staf sejak 23-11-2026), KECUALI seluruh halaman multi cabang
 *   karyawan         kasir, bahan baku, resep produk, daftar pesanan, mutasi kas, tagihan (tidak pernah Staf)
 *   super_admin      tidak ada halaman owner (hanya area pages/halaman-admin/)
 *
 *   paket owner      batas
 *   --------------   ------------------------------------------------------------------
 *   free             semua halaman kecuali yang butuh fitur: qr_order.php (starter ke atas),
 *                    riwayat_transaksi.php / mutasi_kas.php / riwayat_stok.php (premium ke atas),
 *                    staf.php dan halaman multi cabang (bisnis ke atas)
 *   starter          + qr_order.php
 *   premium          + halaman riwayat (riwayat transaksi, mutasi kas, riwayat stok)
 *   bisnis/enterprise semua halaman
 *   custom           hanya halaman yang dicentang admin (user_akses_halaman milik owner)
 *
 * Akses KUSTOM STAF (13-11-2026): owner boleh memilih sendiri halaman yang dibuka seorang staf (seperti paket custom),
 * KECUALI halaman Multi Cabang (HALAMAN_MULTI), yang hanya boleh dibuka owner dan penjaga pusat (26-11-2026: bawaan penjaga pusat; owner
 * cabang dan karyawan tidak pernah). Halaman Staf (staf.php) boleh diberikan ke owner cabang dan penjaga pusat,
 * tidak ke karyawan (TIDAK_UNTUK_KARYAWAN). Pilihan disimpan di pengguna_fitur dengan pengguna_id = id STAF. Staf yang
 * punya minimal satu baris di sana memakai daftar itu sebagai pengganti halaman bawaan perannya; tanpa baris = bawaan
 * peran. Hasilnya tetap dipotong batas paket owner, jadi staf tidak pernah bisa membuka halaman yang paket owner-nya tidak punya.
 *
 * Staf (owner_cabang / karyawan / penjaga_pusat) memakai paket OWNER perusahaannya (pemilik()).
 * Kunci halaman = fitur.path_berkas (dulu akses_halaman.file_path): NAMA BERKAS untuk halaman toko (mis. 'kasir.php'), dan
 * 'multicabang/<berkas>' untuk halaman di pages/halaman-owner/halaman-multicabang/ yang namanya bisa sama dengan
 * halaman toko (staf.php, feedback.php). Satu-satunya tanpa awalan: 'multicabang.php' (daftar cabang).
 * KUNCI TIDAK BERUBAH waktu folder dipindah (18-11-2026): baris fitur / pengguna_fitur lama tetap berlaku; yang berganti hanya
 * kolom path di KATALOG. Struktur folder: pages/halaman-owner/{halaman-multicabang, halaman-toko}/ + halaman umum
 * (bantuan.php, profil.php, feedback.php) sejajar dengan kedua folder itu.
 * Halaman multi cabang: multicabang.php (daftar + kelola cabang), multicabang/dashboard.php (perbandingan),
 * multicabang/staf.php (staf semua cabang), multicabang/feedback.php (feedback semua cabang), multicabang/perusahaan.php
 * (23-11-2026: detail perusahaan), dan 03-12-2026 setup cabang dari pusat:
 * multicabang/produk.php, multicabang/akun_pembayaran.php, multicabang/diskon.php, multicabang/desain_struk.php.
 *
 * URUTAN KATALOG = URUTAN MENU sidebar (23-11-2026). Setelah login, SEMUA peran diarahkan ke halaman PERTAMA yang boleh
 * dibukanya menurut urutan itu (beranda()), tanpa tujuan tetap per peran. Akibatnya owner yang mencabut / mengubah
 * akses seorang staf tidak pernah membuat staf itu (atau staf lain) terjebak di aturan lama: tujuannya selalu dihitung ulang
 * dari hak akses yang berlaku saat itu.
 */
class HalamanService
{
    /**
     * nama berkas => [nama, kategori, path (relatif terhadap pages/), fitur yang disyaratkan].
     * URUTAN ARRAY INI = URUTAN MENU SIDEBAR (halaman Multi Cabang dulu, lalu menu Toko dari atas ke bawah); beranda() dan
     * daftar centang akses memakainya apa adanya.
     */
    public const KATALOG = [
        'multicabang/dashboard.php' => ['Dashboard Multi Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/dashboard.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang.php' => ['Multi Cabang (Daftar & Kelola Cabang)', 'Multi Cabang', 'halaman-owner/halaman-multicabang/multicabang.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang/staf.php' => ['Staf Semua Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/staf.php', PaketService::FITUR_MULTI_KASIR],
        'multicabang/feedback.php' => ['Feedback Semua Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/feedback.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang/perusahaan.php' => ['Perusahaan', 'Multi Cabang', 'halaman-owner/halaman-multicabang/perusahaan.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        // 03-12-2026: setup cabang dari pusat (produk & inventaris, akun pembayaran, diskon, desain struk; tanpa transaksi / mutasi kas)
        'multicabang/produk.php' => ['Produk & Inventaris Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/produk.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang/akun_pembayaran.php' => ['Akun Pembayaran Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/akun_pembayaran.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang/diskon.php' => ['Diskon Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/diskon.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'multicabang/desain_struk.php' => ['Desain Struk Cabang', 'Multi Cabang', 'halaman-owner/halaman-multicabang/desain_struk.php', PaketService::FITUR_DASHBOARD_GABUNGAN],
        'dashboard.php' => ['Dashboard', 'Dashboard', 'halaman-owner/halaman-toko/dashboard.php', null],
        'staf.php' => ['Manajemen Staf', 'Operasional', 'halaman-owner/halaman-toko/operasional/staf.php', PaketService::FITUR_MULTI_KASIR],
        'feedback.php' => ['Feedback Pelanggan', 'Operasional', 'halaman-owner/halaman-toko/operasional/feedback.php', null],
        'toko.php' => ['Pengaturan Toko', 'Operasional', 'halaman-owner/halaman-toko/operasional/toko.php', null],
        'produk.php' => ['Produk', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/produk.php', null],
        'kategori_produk.php' => ['Kategori Produk', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/kategori_produk.php', null],
        'bahan_baku.php' => ['Bahan Baku', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/bahan_baku.php', null],
        'transaksi_bahan_baku.php' => ['Transaksi Bahan Baku', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/transaksi_bahan_baku.php', null],
        'resep_produk.php' => ['Resep Produk', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/resep_produk.php', null],
        'riwayat_stok.php' => ['Riwayat Stok', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/riwayat_stok.php', PaketService::FITUR_RIWAYAT],
        'konversi_bahan.php' => ['Konversi Satuan', 'Produk & Inventaris', 'halaman-owner/halaman-toko/produk-inventaris/konversi_bahan.php', null],
        'kasir.php' => ['Kasir (POS)', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/kasir.php', null],
        'riwayat_transaksi.php' => ['Riwayat Transaksi', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/riwayat_transaksi.php', PaketService::FITUR_RIWAYAT],
        'qr_order.php' => ['QR Order', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/qr_order.php', PaketService::FITUR_QR_ORDER],
        'daftar_pesanan.php' => ['Daftar Pesanan', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/daftar_pesanan.php', null],
        'pelanggan_member.php' => ['Pelanggan Member', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/pelanggan_member.php', null],
        'antrian_pesanan.php' => ['Antrian Pesanan', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/antrian_pesanan.php', null],
        'diskon.php' => ['Diskon & Promo', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/diskon.php', null],
        'desain_struk.php' => ['Desain Struk', 'Transaksi', 'halaman-owner/halaman-toko/transaksi/desain_struk.php', null],
        'akun_pembayaran.php' => ['Akun Pembayaran', 'Keuangan', 'halaman-owner/halaman-toko/keuangan/akun_pembayaran.php', null],
        'mutasi_kas.php' => ['Mutasi Kas', 'Keuangan', 'halaman-owner/halaman-toko/keuangan/mutasi_kas.php', PaketService::FITUR_RIWAYAT],
        'tagihan.php' => ['Tagihan (Hutang, Piutang, Biaya)', 'Keuangan', 'halaman-owner/halaman-toko/keuangan/tagihan.php', null],
    ];

    /** Halaman mode Multi Cabang (hanya owner utama). */
    public const HALAMAN_MULTI = [
        'multicabang/dashboard.php', 'multicabang.php', 'multicabang/staf.php', 'multicabang/feedback.php', 'multicabang/perusahaan.php',
        'multicabang/produk.php', 'multicabang/akun_pembayaran.php', 'multicabang/diskon.php', 'multicabang/desain_struk.php'
    ];

    /**
     * Halaman TOKO bawaan PENJAGA PUSAT (23-11-2026): Operasional (Staf, Feedback, Pengaturan Toko), Bahan Baku + Resep Produk
     * ("resep bahan"), Riwayat Stok, Riwayat Transaksi, Mutasi Kas, Tagihan. Sejak 26-11-2026 bawaannya JUGA seluruh halaman Multi
     * Cabang (lihat bawaanPenjagaPusat()). Owner bisa menambah / mengganti lewat akses kustom.
     */
    public const HALAMAN_PENJAGA_PUSAT = [
        'staf.php', 'feedback.php', 'toko.php', 'bahan_baku.php', 'resep_produk.php', 'riwayat_stok.php',
        'riwayat_transaksi.php', 'mutasi_kas.php', 'tagihan.php'
    ];

    /** Seluruh halaman bawaan penjaga pusat: halaman toko di atas + semua halaman Multi Cabang (26-11-2026). @return string[] */
    public static function bawaanPenjagaPusat(): array
    {
        return array_merge(self::HALAMAN_PENJAGA_PUSAT, self::HALAMAN_MULTI);
    }

    /** Peran staf yang ditugaskan oleh owner / atasannya dan tunduk pada akses kustom. */
    public const PERAN_STAF = ['penjaga_pusat', 'owner_cabang', 'karyawan'];

    /** Halaman yang tidak pernah boleh dibuka karyawan, walaupun dicentang (karyawan tidak mengelola staf). */
    public const TIDAK_UNTUK_KARYAWAN = ['staf.php'];

    /**
     * Halaman bawaan peran karyawan (kasir). mutasi_kas.php hanya terbuka bila paket owner memuat halaman riwayat
     * (premium ke atas). Owner bisa mengganti daftar ini per staf lewat akses kustom.
     */
    public const HALAMAN_KARYAWAN = [
        'kasir.php', 'bahan_baku.php', 'resep_produk.php', 'daftar_pesanan.php', 'mutasi_kas.php', 'tagihan.php'
    ];

    /**
     * Halaman Multi Cabang: hanya untuk owner utama dan PENJAGA PUSAT (26-11-2026; sebelumnya khusus owner). Owner cabang dan karyawan
     * tidak pernah membukanya. Nama konstanta dipertahankan agar kodenya tetap terbaca di tempat lain.
     * (Sebelum 23-11-2026 staf.php ikut di sini; kini Manajemen Staf satu toko juga untuk owner cabang dan penjaga pusat.)
     */
    public const KHUSUS_OWNER_UTAMA = self::HALAMAN_MULTI;

    /**
     * Halaman umum untuk semua pengguna toko yang sudah login (owner, owner cabang, karyawan), tanpa batas paket dan
     * tidak ikut daftar centang akses: bantuan.php (Bantuan & RIFA AI, 13-11-2026), profil.php, dan feedback_website.php
     * (Feedback untuk website Rinfis, 18-11-2026; berkas pages/halaman-owner/feedback.php).
     */
    public const UMUM = ['profil.php', 'bantuan.php', 'feedback_website.php', 'paket.php'];

    /**
     * Path (relatif terhadap pages/) halaman umum. Kuncinya sengaja 'feedback_website.php', BUKAN 'feedback.php':
     * kunci 'feedback.php' sudah dipakai KATALOG untuk Feedback Pelanggan toko.
     */
    public const PATH_UMUM = [
        'profil.php' => 'halaman-owner/profil.php',
        'bantuan.php' => 'halaman-owner/bantuan.php',
        'feedback_website.php' => 'halaman-owner/feedback.php',
        'paket.php' => 'halaman-owner/paket.php'
    ];

    /** Awalan path halaman mode Multi Cabang dan mode Toko (relatif terhadap pages/). */
    public const AWALAN_MULTI = 'halaman-owner/halaman-multicabang/';
    public const AWALAN_TOKO = 'halaman-owner/halaman-toko/';

    public const PATH_ADMIN = 'halaman-admin/dashboard_admin.php';

    private PDO $pdo;
    private string $root;
    private UserRepository $user;

    /** @var array<int, string[]> cache per user dalam satu permintaan */
    private array $cacheBoleh = [];

    /** @var array<int, array|null> */
    private array $cachePemilik = [];

    /** @param string $rootProyek folder induk dari pages/, app/, include/ */
    public function __construct(PDO $pdo, string $rootProyek)
    {
        $this->pdo = $pdo;
        $this->root = rtrim($rootProyek, '/\\');
        $this->user = new UserRepository($pdo);
    }

    /**
     * Owner yang paketnya berlaku untuk $user: dirinya sendiri (owner), pemilik PERUSAHAAN (penjaga_pusat, yang tidak
     * ditugaskan di satu toko), atau pemilik toko tempat ia ditugaskan (owner_cabang / karyawan). Null bila tidak ada
     * (admin, atau staf tanpa toko / perusahaan).
     *
     * @param array $user hasil UserRepository::profilAkses()
     * @return array|null profil owner (bentuk profilAkses)
     */
    public function pemilik(array $user): ?array
    {
        $id = (int)$user['id'];

        if (array_key_exists($id, $this->cachePemilik)) {
            return $this->cachePemilik[$id];
        }

        $hasil = null;

        if ($user['role'] === 'owner') {
            $hasil = $user;
        } elseif ($user['role'] === 'penjaga_pusat') {
            $hasil = !empty($user['perusahaan_id']) ? $this->user->pemilikPerusahaan((int)$user['perusahaan_id']) : null;
        } elseif (in_array($user['role'], ['owner_cabang', 'karyawan'], true)) {
            if (!empty($user['toko_id'])) {
                $hasil = $this->user->pemilikToko((int)$user['toko_id']);
            }

            if ($hasil === null && !empty($user['perusahaan_id'])) {
                $hasil = $this->user->pemilikPerusahaan((int)$user['perusahaan_id']);
            }
        }

        return $this->cachePemilik[$id] = $hasil;
    }

    /**
     * Ringkasan paket yang berlaku untuk $user (paket owner-nya).
     *
     * @return array{paket:string, label:string, maks_toko:int, batas_transaksi:?int, pemilik_id:?int}
     */
    public function paketBerlaku(array $user): array
    {
        $pemilik = $this->pemilik($user);
        $paket = PaketService::normalisasi($pemilik['paket'] ?? null);

        return [
            'paket' => $paket,
            'label' => PaketService::label($paket),
            'maks_toko' => PaketService::maksToko($paket, $pemilik['batas_toko'] ?? null),
            'batas_transaksi' => PaketService::batasTransaksiHarian($paket),
            'pemilik_id' => $pemilik ? (int)$pemilik['id'] : null
        ];
    }

    /**
     * Daftar nama berkas halaman yang boleh dibuka, urut seperti KATALOG.
     *
     * @return string[]
     */
    public function halamanBoleh(array $user): array
    {
        $id = (int)$user['id'];

        if (isset($this->cacheBoleh[$id])) {
            return $this->cacheBoleh[$id];
        }

        $pemilik = $this->pemilik($user);

        if ($pemilik === null || $user['role'] === 'super_admin') {
            return $this->cacheBoleh[$id] = [];
        }

        // Paket Bisnis (dan Free / Starter / Premium) tidak dapat MEMILIKI penjaga pusat: akun penjaga pusat yang masih tersisa
        // (mis. perusahaan turun dari Enterprise) tidak mendapat halaman apa pun sampai dinonaktifkan / diganti perannya.
        if ($this->penjagaPusatDitolakPaket($user, $pemilik)) {
            return $this->cacheBoleh[$id] = [];
        }

        // Halaman peran
        if ($user['role'] === 'owner') {
            $peran = array_keys(self::KATALOG);
        } elseif ($user['role'] === 'penjaga_pusat') {
            $peran = self::bawaanPenjagaPusat();
        } elseif ($user['role'] === 'owner_cabang') {
            $peran = array_values(array_diff(array_keys(self::KATALOG), self::HALAMAN_MULTI));
        } else {
            $peran = self::HALAMAN_KARYAWAN;
        }

        // Akses kustom staf: daftar pilihan owner menggantikan halaman bawaan peran. Halaman Multi Cabang tidak pernah ikut,
        // dan Staf tidak pernah untuk karyawan, walaupun barisnya ada di tabel (dijaga lagi di sini, bukan hanya di formulir).
        if (in_array($user['role'], self::PERAN_STAF, true)) {
            $kustom = $this->berkasKustomStaf($id);

            if ($kustom) {
                // Halaman Multi Cabang hanya bisa tetap di daftar kustom penjaga pusat (26-11-2026); untuk peran lain dibuang.
                $peran = $user['role'] === 'penjaga_pusat' ? array_values($kustom) : array_values(array_diff($kustom, self::HALAMAN_MULTI));

                if ($user['role'] === 'karyawan') {
                    $peran = array_values(array_diff($peran, self::TIDAK_UNTUK_KARYAWAN));
                }
            }
        }

        $batas = $this->batasPaket($pemilik);
        $hasil = [];

        foreach (array_keys(self::KATALOG) as $berkas) {
            if (in_array($berkas, $peran, true) && in_array($berkas, $batas, true)) {
                $hasil[] = $berkas;
            }
        }

        return $this->cacheBoleh[$id] = $hasil;
    }

    /**
     * Apakah $user berperan penjaga pusat padahal paket perusahaannya ($pemilik) tidak boleh memiliki peran itu
     * (hanya Enterprise / Custom yang boleh; lihat PaketService::bolehPenjagaPusat).
     */
    private function penjagaPusatDitolakPaket(array $user, ?array $pemilik): bool
    {
        return ($user['role'] ?? '') === 'penjaga_pusat'
            && !PaketService::bolehPenjagaPusat($pemilik['paket'] ?? null);
    }

    /**
     * Halaman yang diizinkan PAKET milik $pemilik (tanpa memandang peran): paket custom = yang dicentang admin, selain itu
     * halaman yang fiturnya dimiliki paket (info[3] null = semua paket). Urut seperti KATALOG.
     *
     * @return string[]
     */
    private function batasPaket(array $pemilik): array
    {
        $paket = PaketService::normalisasi($pemilik['paket'] ?? null);

        if ($paket === 'custom') {
            return $this->berkasCustom((int)$pemilik['id']);
        }

        $batas = [];

        foreach (self::KATALOG as $berkas => $info) {
            if ($info[3] === null || PaketService::punyaFitur($paket, $info[3])) {
                $batas[] = $berkas;
            }
        }

        return $batas;
    }

    /**
     * Apakah $user boleh membuka halaman bernama berkas $berkas (mis. 'kasir.php').
     * Berkas yang belum ada di katalog: hanya owner / owner cabang / penjaga pusat yang bukan paket custom.
     */
    public function boleh(array $user, string $berkas): bool
    {
        if ($user['role'] === 'super_admin') {
            return false;
        }

        if (in_array($berkas, self::UMUM, true)) {
            $pemilik = $this->pemilik($user);

            return $pemilik !== null && !$this->penjagaPusatDitolakPaket($user, $pemilik);
        }

        if (array_key_exists($berkas, self::KATALOG)) {
            return in_array($berkas, $this->halamanBoleh($user), true);
        }

        $pemilik = $this->pemilik($user);

        return $pemilik !== null
            && !$this->penjagaPusatDitolakPaket($user, $pemilik)
            && in_array($user['role'], ['owner', 'owner_cabang', 'penjaga_pusat'], true)
            && PaketService::normalisasi($pemilik['paket'] ?? null) !== 'custom';
    }

    /**
     * Tujuan masuk utama user, berupa path relatif terhadap pages/ (mis. 'halaman-owner/halaman-toko/dashboard.php'),
     * atau null bila tidak ada halaman yang boleh dan berkasnya ada.
     *
     *   super_admin  -> halaman admin
     *   lainnya      -> halaman PERTAMA yang boleh dibuka menurut URUTAN MENU (urutan KATALOG) dan berkasnya ada
     *
     * Tidak ada lagi tujuan tetap per peran (dulu karyawan -> kasir.php, owner cabang -> dashboard.php). Tujuan dihitung ulang
     * dari hak akses yang berlaku SAAT ITU, sehingga owner yang mencabut / mengganti akses seorang staf tidak pernah membuat
     * staf itu terjebak di tujuan lama yang sudah tidak boleh dibukanya. Owner bisnis ke atas tetap masuk ke Dashboard
     * Multi Cabang (halaman pertama di urutan menu), lalu Daftar Cabang bila dashboard itu tidak diizinkan.
     */
    public function beranda(array $user): ?string
    {
        if ($user['role'] === 'super_admin') {
            return self::PATH_ADMIN;
        }

        foreach ($this->halamanBoleh($user) as $berkas) {
            if ($this->berkasAda($berkas)) {
                return self::KATALOG[$berkas][2];
            }
        }

        return null;
    }

    /** Apakah berkas halaman katalog benar-benar ada di server (menu tidak memuat tautan 404). */
    public function berkasAda(string $berkas): bool
    {
        if (array_key_exists($berkas, self::KATALOG)) {
            return is_file($this->root . '/pages/' . self::KATALOG[$berkas][2]);
        }

        return array_key_exists($berkas, self::PATH_UMUM) && is_file($this->root . '/pages/' . self::PATH_UMUM[$berkas]);
    }

    /**
     * Kunci halaman dari path-nya (relatif terhadap pages/). Contoh: 'halaman-owner/halaman-toko/transaksi/kasir.php'
     * -> 'kasir.php'; 'halaman-owner/halaman-multicabang/staf.php' -> 'multicabang/staf.php'. Dipakai header untuk
     * gerbang akses dan judul, karena nama berkas yang sama (dashboard.php, staf.php, feedback.php) ada di folder toko
     * DAN folder multi cabang, jadi nama berkas saja tidak cukup.
     * Null bila path tidak dikenal (halaman di luar katalog dan di luar halaman umum).
     */
    public static function kunciDariPath(string $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        foreach (self::KATALOG as $kunci => $info) {
            if ($info[2] === $path) {
                return $kunci;
            }
        }

        $umum = array_search($path, self::PATH_UMUM, true);

        return $umum === false ? null : (string)$umum;
    }

    /**
     * Mode sidebar untuk sebuah path halaman: 'multicabang', 'toko', atau 'umum' (bantuan / profil / feedback website,
     * yang sejajar dengan kedua folder dan mengikuti mode terakhir yang dibuka owner).
     */
    public static function modeDariPath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if (strpos($path, self::AWALAN_MULTI) === 0) {
            return 'multicabang';
        }

        if (strpos($path, self::AWALAN_TOKO) === 0) {
            return 'toko';
        }

        return 'umum';
    }

    /**
     * Halaman kustom seorang STAF (dipilih owner). Kosong = staf memakai halaman bawaan perannya. Sebelum migrasi
     * (tabel belum ada) atau bila query gagal: kosong, jadi staf tidak pernah terkunci keluar karena galat.
     *
     * @return string[]
     */
    public function berkasKustomStaf(int $stafId): array
    {
        return $this->berkasCustom($stafId);
    }

    /**
     * Halaman yang boleh DIBERIKAN $aktor kepada staf lewat akses kustom, hanya yang berkasnya ada di server, urut seperti KATALOG.
     *
     *   owner / penjaga_pusat : semua halaman toko yang diizinkan PAKET owner (penjaga pusat "memiliki akses semua halaman",
     *                           jadi tidak dibatasi halaman bawaannya sendiri)
     *   owner_cabang          : hanya halaman yang dibuka owner cabang itu sendiri (tidak bisa memberi yang tidak ia punya)
     * Halaman Multi Cabang hanya ikut bila pelakunya OWNER dan $peranTarget = 'penjaga_pusat' (26-11-2026: bawaan penjaga pusat); untuk peran
     * lain tidak pernah. $peranTarget = 'karyawan' membuang Staf (karyawan tidak mengelola staf).
     *
     * @return string[]
     */
    public function berkasBisaDiberikan(array $aktor, string $peranTarget = 'owner_cabang'): array
    {
        if (in_array($aktor['role'], ['owner', 'penjaga_pusat'], true)) {
            $pemilik = $this->pemilik($aktor);
            $sumber = $pemilik === null ? [] : $this->batasPaket($pemilik);
        } else {
            $sumber = $this->halamanBoleh($aktor);
        }

        $hasil = [];

        foreach (array_keys(self::KATALOG) as $berkas) {
            $multi = in_array($berkas, self::HALAMAN_MULTI, true);
            $bolehMulti = $aktor['role'] === 'owner' && $peranTarget === 'penjaga_pusat';

            if (!in_array($berkas, $sumber, true) || ($multi && !$bolehMulti) || !$this->berkasAda($berkas)) {
                continue;
            }

            if ($peranTarget === 'karyawan' && in_array($berkas, self::TIDAK_UNTUK_KARYAWAN, true)) {
                continue;
            }

            $hasil[] = $berkas;
        }

        return $hasil;
    }

    /**
     * Halaman yang dicentang admin untuk owner paket custom (juga dipakai untuk akses kustom staf). Sebelum migrasi (tabel belum ada):
     * kosong (paket custom tanpa halaman = tidak bisa membuka apa pun, sengaja ketat).
     *
     * @return string[]
     */
    private function berkasCustom(int $ownerId): array
    {
        try {
            return (new AksesRepository($this->pdo))->berkasUser($ownerId);
        } catch (Throwable $e) {
            return [];
        }
    }
}
