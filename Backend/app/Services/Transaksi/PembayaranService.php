<?php

namespace App\Services\Transaksi;

use Exception;
use PDO;
use App\Repositories\Toko\TokoRepository;
use App\Repositories\Transaksi\PemesananRepository;
use App\Repositories\Transaksi\TransaksiRepository;
use App\Services\Akses\BatasPaketService;
use App\Services\Keuangan\TagihanService;
use App\Services\Perusahaan\PerusahaanService;
use App\Services\Toko\PelangganService;

/**
 * Pembayaran: mencatat pembayaran sebuah pemesanan (transaksi + mutasi_kas + saldo akun). Isi pesanan
 * tetap di detail_pemesanan; tidak disalin lagi.
 *
 *  - bayarBaru     : kasir input pesanan lalu bayar SEKARANG -> pemesanan + detail_pemesanan + transaksi (satu transaksi DB)
 *  - simpanNanti   : kasir input pesanan, bayar NANTI        -> hanya pemesanan + detail_pemesanan
 *  - bayarPesanan  : bayar pesanan yang sudah ada (pesanan pelanggan QR / bayar-nanti), boleh sekalian
 *                    membetulkan jumlah / catatan item yang belum dikerjakan dapur
 *  - berhutang     : (13-11-2026) pesanan dikerjakan seperti biasa, tetapi pelanggan BELUM membayar: tidak ada transaksi,
 *                    tidak ada mutasi kas; yang dibuat adalah PIUTANG di halaman Tagihan (nama + nomor telepon pelanggan).
 *                    Pembayarannya kelak diterima lewat Tagihan (uang masuk ke akun yang dipilih saat itu).
 *
 * Stok TIDAK berkurang di sini; stok berkurang saat dapur memproses tiap ITEM (PemesananService::prosesItem).
 */
class PembayaranService
{
    private PDO $pdo;
    private PemesananRepository $repo;
    private TransaksiRepository $transaksi;
    private PemesananService $pemesanan;
    private BatasPaketService $batasPaket;
    private PelangganService $pelanggan;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->batasPaket = new BatasPaketService($pdo);
        $this->repo = new PemesananRepository($pdo);
        $this->transaksi = new TransaksiRepository($pdo);
        $this->pemesanan = new PemesananService($pdo);
        $this->pelanggan = new PelangganService($pdo);
    }

    /**
     * Kasir: pesan + bayar sekarang. Nama + telepon diformulir dicari / dibuat sebagai pelanggan (K2) di dalam
     * transaksi yang sama, sehingga bila pembayaran gagal, pelanggan baru pun ikut batal. @return array struk
     */
    public function bayarBaru(int $tokoId, array $items, string $nama, ?string $telepon, int $akunId, float $jumlahBayar, ?int $userId, ?int $tukarId = null): array
    {
        return $this->pemesanan->denganTransaksi(function () use ($tokoId, $items, $nama, $telepon, $akunId, $jumlahBayar, $userId, $tukarId) {
            $pel = $this->pelanggan->cariAtauBuat($tokoId, $nama, $telepon);
            $baru = $this->pemesanan->buat($tokoId, $items, (int)$pel['id'], 'kasir', $userId);

            // Tukar poin dipilih kasir (hanya member; poin dipotong saat catatBayar). Gagal = seluruh transaksi batal.
            if ($tukarId !== null && $tukarId > 0) {
                $this->pemesanan->pakaiTukarPoin($tokoId, (int)$baru['pemesanan_id'], $tukarId, $userId);
            }

            $p = $this->repo->cari($baru['pemesanan_id'], $tokoId, true);

            return $this->catatBayar($tokoId, $p, $akunId, $jumlahBayar, $userId);
        });
    }

    /** Kasir: pesan, bayar nanti. @return array{pemesanan_id:int, nomor_antrian:int, total:float, nama:string} */
    public function simpanNanti(int $tokoId, array $items, string $nama, ?string $telepon, ?int $userId): array
    {
        $this->pastikanBatasPaket($tokoId);

        $baru = $this->pemesanan->denganTransaksi(function () use ($tokoId, $items, $nama, $telepon, $userId) {
            $pel = $this->pelanggan->cariAtauBuat($tokoId, $nama, $telepon);

            return $this->pemesanan->buat($tokoId, $items, (int)$pel['id'], 'kasir', $userId);
        });

        return [
            'pemesanan_id' => $baru['pemesanan_id'],
            'nomor_antrian' => $baru['nomor_antrian'],
            'total' => $baru['total'],
            'nama' => $baru['nama']
        ];
    }

    /**
     * Bayar pesanan yang sudah ada. $items (opsional) = isi setelah dibetulkan / ditambah kasir; dipakai bila pesanan
     * menunggu (bebas) atau diproses (hanya tambah). Pesanan selesai: isinya terkunci.
     */
    public function bayarPesanan(int $tokoId, int $pemesananId, ?array $items, int $akunId, float $jumlahBayar, ?int $userId, ?int $tukarId = null): array
    {
        return $this->pemesanan->denganTransaksi(function () use ($tokoId, $pemesananId, $items, $akunId, $jumlahBayar, $userId, $tukarId) {
            $this->repo->kunciToko($tokoId);

            $p = $this->repo->cari($pemesananId, $tokoId, true);

            if (!$p) {
                throw new Exception('Pesanan tidak ditemukan.');
            }

            if ($p['status_pesanan'] === 'batal') {
                throw new Exception('Pesanan ini sudah dibatalkan.');
            }

            if ($this->transaksi->byPemesanan($pemesananId, true)) {
                throw new Exception('Pesanan ini sudah dibayar.');
            }

            if ($this->repo->piutangByPemesanan($pemesananId, true)) {
                throw new Exception('Pesanan ini sudah dicatat sebagai piutang. Terima pembayarannya lewat halaman Tagihan.');
            }

            // Isi yang dibetulkan / ditambah kasir ikut tersimpan sebelum dibayar, supaya total yang dibayar = total di layar.
            // menunggu / diproses: item yang belum dikerjakan bebas diubah, yang sudah dikerjakan hanya bisa ditambah
            // (aturan per item di perbaruiItem); selesai: isi terkunci, items diabaikan.
            if ($items !== null && in_array($p['status_pesanan'], ['menunggu', 'diproses'], true)) {
                $this->pemesanan->perbaruiItem($tokoId, $pemesananId, $items, $userId);
            }

            // Tukar poin yang dipilih kasir di layar (0 = lepas). null = tidak diubah. Dipasang sebelum total dihitung.
            if ($tukarId !== null) {
                $this->pemesanan->pakaiTukarPoin($tokoId, $pemesananId, $tukarId, $userId);
                $p = $this->repo->cari($pemesananId, $tokoId, true);
            }

            // Produk langsung (bahan baku / produk jadi / kelontong) pesanan QR dipotong saat kasir menerima pembayaran.
            $this->pemesanan->potongLangsungSaatBayar($tokoId, $pemesananId, $userId);

            return $this->catatBayar($tokoId, $p, $akunId, $jumlahBayar, $userId);
        });
    }

    /**
     * Kasir memilih BERHUTANG: pesanan tetap dikerjakan dapur, pembayaran belum ada, dan dicatat sebagai PIUTANG pelanggan.
     *
     *   $pemesananId null : pesanan baru dari keranjang kasir ($items wajib)
     *   $pemesananId ada  : pesanan yang sudah ada (menunggu / diproses / selesai); $items (bila ada) membetulkan isinya
     *                       dulu dengan aturan per item yang sama seperti pembayaran
     *
     * Nama + nomor telepon pelanggan WAJIB (siapa yang berhutang). Tenggat bawaan 7 hari. Tidak ada transaksi dan tidak
     * ada mutasi kas. Isi pesanan terkunci sesudahnya karena nominal piutang = total pesanan saat dicatat.
     *
     * @return array{pemesanan_id:int, nomor_antrian:int, total:float, nama:string, telepon:string, tagihan_id:int, tenggat:string}
     */
    public function berhutang(
        int $tokoId,
        ?int $pemesananId,
        ?array $items,
        string $nama,
        string $telepon,
        string $tenggat,
        string $keterangan,
        ?int $userId
    ): array {
        $nama = trim($nama);
        $telepon = trim($telepon);

        // Pesanan baru: nomor telepon wajib (pelanggan dicari / dibuat lewat nomor itu, dan piutang butuh nomor).
        if (($pemesananId === null || $pemesananId <= 0) && $telepon === '') {
            throw new Exception('Nomor telepon pelanggan wajib diisi untuk pesanan yang berhutang.');
        }

        return $this->pemesanan->denganTransaksi(function () use ($tokoId, $pemesananId, $items, $nama, $telepon, $tenggat, $keterangan, $userId) {
            $this->repo->kunciToko($tokoId);

            if ($pemesananId === null || $pemesananId <= 0) {
                if (!$items) {
                    throw new Exception('Keranjang kosong, tidak ada yang bisa dihutangkan.');
                }

                $this->pastikanBatasPaket($tokoId);

                $pel = $this->pelanggan->cariAtauBuat($tokoId, $nama, $telepon);
                $baru = $this->pemesanan->buat($tokoId, $items, (int)$pel['id'], 'kasir', $userId);
                $p = $this->repo->cari($baru['pemesanan_id'], $tokoId, true);
            } else {
                $p = $this->repo->cari($pemesananId, $tokoId, true);

                if (!$p) {
                    throw new Exception('Pesanan tidak ditemukan.');
                }

                if ($p['status_pesanan'] === 'batal') {
                    throw new Exception('Pesanan ini sudah dibatalkan.');
                }

                if ($this->transaksi->byPemesanan((int)$p['id'], true)) {
                    throw new Exception('Pesanan ini sudah dibayar.');
                }

                if ($this->repo->piutangByPemesanan((int)$p['id'], true)) {
                    throw new Exception('Pesanan ini sudah dicatat sebagai piutang.');
                }

                // Piutang dibayar lewat Tagihan, dan tukar poin hanya untuk pembayaran langsung: tukar yang
                // terpasang di pesanan ini dilepas dulu, supaya total piutang sama dengan pratinjau di layar.
                if ((int)($p['tukar_diskon_id'] ?? 0) > 0) {
                    $this->pemesanan->pakaiTukarPoin($tokoId, (int)$p['id'], 0, $userId);
                    $p = $this->repo->cari((int)$p['id'], $tokoId, true);
                }

                if ($items !== null && in_array($p['status_pesanan'], ['menunggu', 'diproses'], true)) {
                    $this->pemesanan->perbaruiItem($tokoId, (int)$p['id'], $items, $userId);
                }
            }

            $id = (int)$p['id'];

            // Piutang = pesanan sudah diterima kasir: produk langsung pesanan QR dipotong sekarang (sama seperti saat bayar).
            $this->pemesanan->potongLangsungSaatBayar($tokoId, $id, $userId);

            $total = $this->pemesanan->ringkasTotal($id)['total'];
            $nomor = (int)$p['nomor_antrian'];

            // Identitas piutang = pelanggan pesanan (nama tersimpan, K2). Nomor: dari pelanggan; bila belum punya, dari formulir.
            $namaPiutang = (string)$p['nama_pelanggan'];
            $teleponPiutang = trim((string)($p['nomor_telepon'] ?? '')) !== '' ? (string)$p['nomor_telepon'] : $telepon;

            if ($teleponPiutang === '') {
                throw new Exception('Pelanggan pesanan ini belum punya nomor telepon. Piutang butuh nomor telepon.');
            }

            $tagihanId = (new TagihanService($this->pdo))->buatPiutangPesanan(
                $tokoId,
                $id,
                $nomor,
                $total,
                $namaPiutang,
                $teleponPiutang,
                $tenggat,
                $keterangan,
                $userId
            );

            $this->repo->catatRiwayat(
                $id,
                'berhutang',
                $p['status_pesanan'],
                $p['status_pesanan'],
                function_exists('mb_substr')
                    ? mb_substr('Dicatat sebagai piutang Rp ' . number_format($total, 0, ',', '.') . ' (' . $namaPiutang . ', ' . $teleponPiutang . ')', 0, 255)
                    : substr('Dicatat sebagai piutang Rp ' . number_format($total, 0, ',', '.'), 0, 255),
                $userId
            );

            return [
                'pemesanan_id' => $id,
                'nomor_antrian' => $nomor,
                'total' => $total,
                'nama' => $namaPiutang,
                'telepon' => $teleponPiutang,
                'tagihan_id' => $tagihanId,
                'tenggat' => self::tenggatTampil($tenggat)
            ];
        });
    }

    private static function tenggatTampil(string $tenggat): string
    {
        $d = \DateTime::createFromFormat('Y-m-d', trim($tenggat));

        return $d && $d->format('Y-m-d') === trim($tenggat) ? $d->format('d-m-Y') : date('d-m-Y', strtotime('+7 days'));
    }

    /** Inti pembayaran; $p = baris pemesanan yang sudah dikunci dan belum punya transaksi. */
    private function catatBayar(int $tokoId, array $p, int $akunId, float $jumlahBayar, ?int $userId): array
    {
        // Batas transaksi harian paket (Free 200 / hari). Dipanggil sesudah baris toko dikunci oleh
        // pemanggil, jadi dua pembayaran serentak tidak bisa sama-sama lolos di batas terakhir.
        $this->pastikanBatasPaket($tokoId);

        $akun = $this->transaksi->akun($akunId, $tokoId);

        if (!$akun) {
            throw new Exception('Akun pembayaran tidak valid.');
        }

        $pemesananId = (int)$p['id'];
        $total = $this->pemesanan->ringkasTotal($pemesananId)['total'];

        if ($total <= 0) {
            throw new Exception('Total transaksi tidak valid.');
        }

        if ($akun['jenis'] === 'tunai') {
            if ($jumlahBayar + 0.001 < $total) {
                throw new Exception('Uang yang diterima masih kurang.');
            }
        } else {
            $jumlahBayar = $total;
        }

        $invoice = 'INV-' . date('Ymd') . '-' . str_pad((string)$pemesananId, 6, '0', STR_PAD_LEFT);

        $trxId = $this->transaksi->tambah($pemesananId, $akunId, $invoice, $total, $jumlahBayar);

        if ($trxId <= 0) {
            throw new Exception('Gagal membuat transaksi.');
        }

        $this->transaksi->tambahMutasi($tokoId, $trxId, $akunId, $total, 0.0);
        $this->repo->catatRiwayat(
            $pemesananId,
            'dibayar',
            $p['status_pesanan'],
            $p['status_pesanan'],
            'Dibayar ' . $invoice . ' via ' . $akun['nama_akun'],
            $userId
        );

        // Tukar poin (07-12-2026): poin dipotong sekali saat dibayar. Poin tidak cukup = pembayaran ditolak (semua ikut batal).
        $this->potongPoinTukar($tokoId, $p, $pemesananId, $userId);

        // K4: hanya member yang mendapat poin, sekali per pembayaran (catatBayar tidak jalan bila sudah ada transaksi).
        // Penanda 'poin_masuk' di riwayat dipakai pembatalan untuk menarik kembali poin yang benar-benar tercatat.
        $poin = $this->pelanggan->tambahPoinBayar($tokoId, (int)$p['pelanggan_id'], $total);

        if ($poin > 0) {
            $this->repo->catatRiwayat($pemesananId, 'poin_masuk', null, null, 'Poin +' . $poin . ' (member)', $userId);
        }

        return $this->struk($tokoId, $pemesananId);
    }

    /**
     * Tukar poin: poin member dikurangi sesuai diskon tukar yang dipilih pada pesanan, dan dicatat di riwayat
     * ('poin_keluar'). Dipanggil dari catatBayar (sekali per pembayaran, di dalam transaksi).
     */
    private function potongPoinTukar(int $tokoId, array $p, int $pemesananId, ?int $userId): void
    {
        $tukarId = (int)($p['tukar_diskon_id'] ?? 0);

        if ($tukarId <= 0) {
            return;
        }

        $d = $this->repo->diskonTukarPoin($tukarId, $tokoId);
        $biaya = (int)($d['poin_tukar'] ?? 0);

        if ($biaya <= 0) {
            return;
        }

        $pel = $this->pelanggan->ambil($tokoId, (int)$p['pelanggan_id'], true);

        if (!$pel || ($pel['jenis'] ?? '') !== 'member') {
            throw new Exception('Tukar poin hanya untuk pelanggan member.');
        }

        if ((int)$pel['poin'] < $biaya) {
            throw new Exception('Poin member tidak cukup untuk tukar poin (butuh ' . $biaya . ' poin, saat ini ' . (int)$pel['poin'] . ').');
        }

        $this->pelanggan->pakaiPoin($tokoId, (int)$p['pelanggan_id'], $biaya);
        $this->repo->catatRiwayat($pemesananId, 'poin_keluar', null, null, 'Tukar poin -' . $biaya . ' poin (' . $d['nama_diskon'] . ')', $userId);
    }

    /** Lempar Exception bila batas transaksi harian paket toko ini sudah habis. */
    private function pastikanBatasPaket(int $tokoId): void
    {
        $alasan = $this->batasPaket->alasanTransaksiDitolak($tokoId);

        if ($alasan !== null) {
            throw new Exception($alasan);
        }
    }

    /* ================================================================
       STRUK
       ================================================================ */

    /**
     * Data struk sebuah pesanan yang sudah dibayar (null bila belum). Bentuk yang sama dipakai
     * kasir (cetak), riwayat transaksi, dan struk digital di halaman pelanggan (unduh gambar).
     */
    public function struk(int $tokoId, int $pemesananId): ?array
    {
        $p = $this->repo->cari($pemesananId, $tokoId);
        $trx = $p ? $this->transaksi->byPemesanan($pemesananId) : null;

        if (!$p || !$trx) {
            return null;
        }

        $toko = (new TokoRepository($this->pdo))->untukStruk($tokoId);
        $items = [];

        foreach ($this->repo->daftarDetail($pemesananId) as $d) {
            $items[] = [
                'nama_produk' => (string)($d['nama_produk'] ?? 'Produk dihapus'),
                'jumlah' => (int)$d['jumlah'],
                'harga_satuan' => (float)$d['harga_satuan'],
                'diskon' => (float)($d['nominal_diskon'] ?? 0),
                'subtotal' => (float)$d['subtotal'],
                'catatan_item' => (string)($d['catatan_item'] ?? '')
            ];
        }

        // Desain struk toko (26-11-2026) + logo perusahaan (hanya bila desain mengaktifkannya dan berkasnya ada).
        $desain = (new PengaturanStrukService($this->pdo))->untukToko($tokoId);
        $logo = '';

        if ((int)$desain['tampil_logo'] === 1 && !empty($toko['perusahaan_id'])) {
            try {
                $logo = (string)((new PerusahaanService($this->pdo))->logoTersedia((int)$toko['perusahaan_id']) ?? '');
            } catch (\Throwable $e) {
                error_log('struk logo: ' . $e->getMessage());
            }
        }

        return [
            'toko' => (string)($toko['nama_toko'] ?? ''),
            'alamat' => trim((string)($toko['alamat'] ?? '')),
            'telepon_toko' => trim((string)($toko['telepon'] ?? '')),
            'logo' => $logo,
            'kasir' => (string)($this->transaksi->namaKasir($pemesananId) ?? ''),
            'desain' => $desain,
            'invoice' => (string)$trx['nomor_invoice'],
            'antrian' => (int)$p['nomor_antrian'],
            'pelanggan' => (string)$p['nama_pelanggan'],
            'telepon' => (string)($p['nomor_telepon'] ?? ''),
            'tanggal' => (string)$trx['tanggal_transaksi'],
            'total' => (float)$trx['total_belanja'],
            'bayar' => (float)$trx['jumlah_bayar'] > 0 ? (float)$trx['jumlah_bayar'] : (float)$trx['total_belanja'],
            'kembalian' => (float)$trx['kembalian'],
            'akun' => (string)($trx['nama_akun'] ?? ''),
            'jenis_akun' => (string)($trx['jenis_akun'] ?? ''),
            'status' => (string)$p['status_pesanan'],
            // 07-12-2026: sumber dan kode pelacakan dipakai kasir untuk QR struk (hanya pesanan sumber 'kasir').
            'sumber' => (string)($p['sumber_pesanan'] ?? ''),
            'kode_lacak' => (string)($p['kode_lacak'] ?? ''),
            'items' => $items
        ];
    }
}
