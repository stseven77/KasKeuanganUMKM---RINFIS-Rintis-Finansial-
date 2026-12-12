<?php

namespace App\Services\Transaksi;

use Exception;
use PDO;
use PDOException;
use Throwable;
use App\Repositories\Transaksi\PemesananRepository;
use App\Services\Toko\PelangganService;

/**
 * ANTREAN PESANAN + PRIORITAS.
 *
 * Masalah: kasir dan banyak pelanggan bisa memesan bersamaan dan memperebutkan stok yang sama.
 * Bila semuanya langsung menyerbu database, server berat dan siapa yang menang acak.
 *
 * Cara kerja:
 *  1. Kiriman pelanggan (QR Order) TIDAK langsung membuat pesanan. Ia dicatat di antrian_pesanan
 *     (status 'antri') dan pelanggan langsung mendapat kode pelacakan; layarnya menampilkan
 *     "memproses antrean" sampai gilirannya.
 *  2. Satu "pengurus antrean" per toko (dijaga kunci GET_LOCK) mengambil kiriman yang menunggu dan
 *     memprosesnya SATU PER SATU lewat PemesananService::buat (yang mengunci toko dan memeriksa
 *     stok tampil), jadi stok tidak mungkin terjual dua kali.
 *  3. Urutan prioritas pada kiriman yang menunggu bersamaan (jendela kumpul singkat):
 *        a. KASIR / staf dahulu  : setiap aksi kasir lewat sebagaiKasir(); pengurus antrean memberi
 *                                  jalan di sela kiriman pelanggan (bahkan sebelum item berikutnya).
 *        b. pelanggan dengan jumlah porsi TERBANYAK, bila stoknya ada
 *        c. pelanggan dengan jumlah porsi TERSEDIKIT
 *        (jumlah sama -> yang lebih dulu masuk). Kiriman yang stoknya tidak cukup pada gilirannya
 *        berstatus 'gagal' dengan alasan; kiriman di belakangnya tetap diproses.
 *  4. Tidak ada proses yang berjalan terus-menerus: pengurus antrean dijalankan oleh permintaan
 *     itu sendiri (saat kirim dan saat pelanggan menanyakan status), dibatasi beberapa detik.
 *     Kiriman macet (>60 detik berstatus 'diproses') dikembalikan ke antrean otomatis.
 *
 * Kebenaran stok TIDAK bergantung pada kunci bernama: PemesananService::buat selalu mengunci baris
 * toko di database. Kunci bernama (GET_LOCK) hanya mengatur URUTAN / prioritas; bila server tidak
 * mendukungnya, kelas ini tetap aman, hanya prioritas kasir yang menjadi "sebisanya".
 */
class AntrianPesananService
{
    /** Waktu menunggu kiriman lain yang masuk "bersamaan" sebelum diurutkan (mikrodetik). */
    private const JENDELA_KUMPUL_US = 300000;

    public const MAKS_JUMLAH_PER_MENU = 50;
    public const MAKS_PORSI = 200;
    public const BATAS_KIRIM_IP = 5;       // kiriman per IP per toko ...
    public const BATAS_KIRIM_MENIT = 5;    // ... dalam sekian menit
    public const MAKS_ANTRIAN = 100;       // kiriman menunggu per toko

    private PDO $pdo;
    private PemesananRepository $repo;
    private PemesananService $pemesanan;
    private PelangganService $pelanggan;
    private bool $kunciTersedia = true;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new PemesananRepository($pdo);
        $this->pemesanan = new PemesananService($pdo);
        $this->pelanggan = new PelangganService($pdo);
    }

    /* ================================================================
       KUNCI BERNAMA
       ================================================================ */

    private static function kunciUtama(int $tokoId): string
    {
        return 'rinfis_antrian_' . $tokoId;
    }

    private static function kunciKasir(int $tokoId): string
    {
        return 'rinfis_kasir_' . $tokoId;
    }

    private function ambilKunci(string $nama, int $tunggu): bool
    {
        if (!$this->kunciTersedia) {
            return true;
        }

        try {
            $stmt = $this->pdo->prepare('SELECT GET_LOCK(:nama, :tunggu)');
            $stmt->bindValue(':nama', $nama, PDO::PARAM_STR);
            $stmt->bindValue(':tunggu', $tunggu, PDO::PARAM_INT);
            $stmt->execute();

            return (int)$stmt->fetchColumn() === 1;
        } catch (Throwable $e) {
            // Server tidak mendukung GET_LOCK: lanjut tanpa kunci bernama (lihat catatan kelas).
            $this->kunciTersedia = false;
            error_log('antrian_pesanan: GET_LOCK tidak tersedia: ' . $e->getMessage());

            return true;
        }
    }

    private function lepasKunci(string $nama): void
    {
        if (!$this->kunciTersedia) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare('SELECT RELEASE_LOCK(:nama)');
            $stmt->execute([':nama' => $nama]);
            $stmt->fetchColumn();
        } catch (Throwable $e) {
            // abaikan: kunci otomatis lepas saat koneksi ditutup
        }
    }

    /** Apakah ada kasir / staf yang sedang menunggu giliran (memegang kunci kasir)? */
    private function kasirMenunggu(int $tokoId): bool
    {
        if (!$this->kunciTersedia) {
            return false;
        }

        $nama = self::kunciKasir($tokoId);

        if ($this->ambilKunci($nama, 0)) {
            $this->lepasKunci($nama);

            return false;
        }

        return $this->kunciTersedia;
    }

    /* ================================================================
       PRIORITAS 1: KASIR / STAF
       ================================================================ */

    /**
     * Jalankan aksi kasir / staf (bayar, pesan, edit, proses dapur, batal) dengan prioritas di atas
     * semua kiriman pelanggan: pengurus antrean memberi jalan setelah item yang sedang diproses.
     * Aksi kasir lain pada toko yang sama dilayani bergantian (kunci kasir).
     *
     * @return mixed hasil $kerja
     */
    public function sebagaiKasir(int $tokoId, callable $kerja)
    {
        $k = $this->ambilKunci(self::kunciKasir($tokoId), 10);
        $u = false;

        try {
            $u = $this->ambilKunci(self::kunciUtama($tokoId), 15);

            return $kerja();
        } finally {
            if ($u) {
                $this->lepasKunci(self::kunciUtama($tokoId));
            }

            if ($k) {
                $this->lepasKunci(self::kunciKasir($tokoId));
            }
        }
    }

    /* ================================================================
       PELANGGAN: MASUK ANTREAN
       ================================================================ */

    /**
     * Catat kiriman pelanggan ke antrean (belum membuat pesanan).
     *
     * @param array $input nama, telepon, items [[produk_id, jumlah, catatan_item]]
     * @return string kode pelacakan
     * @throws Exception masukan tidak valid / terlalu sering / antrean penuh
     */
    public function masuk(int $tokoId, array $input, string $ip): string
    {
        $nama = trim((string)($input['nama'] ?? ''));

        if ($nama === '') {
            throw new Exception('Nama pelanggan wajib diisi.');
        }

        $nama = function_exists('mb_substr') ? mb_substr($nama, 0, 255) : substr($nama, 0, 255);
        $telepon = trim((string)($input['telepon'] ?? ''));

        if ($telepon !== '' && !preg_match('/^[0-9+\-\s()]{3,20}$/', $telepon)) {
            throw new Exception('Nomor telepon tidak valid.');
        }

        $items = PemesananService::normalisasiItem($input['items'] ?? [], self::MAKS_JUMLAH_PER_MENU);
        $porsi = array_sum(array_column($items, 'jumlah'));

        if ($porsi > self::MAKS_PORSI) {
            throw new Exception('Jumlah porsi terlalu banyak. Untuk pesanan besar, hubungi kasir langsung.');
        }

        // QR per meja: meja_id ikut disimpan DI DALAM isi_pesanan (JSON {"meja_id":N,"items":[...]}), karena antrian_pesanan tidak punya
        // kolom meja; baru menjadi pemesanan.meja_id saat pesanan resmi dibuat. Tanpa meja, isinya tetap daftar item polos (format lama).
        $mejaId = (int)($input['meja_id'] ?? 0);

        if ($mejaId > 0 && !(new \App\Repositories\Transaksi\PemesananRepository($this->pdo))->mejaAktif($mejaId, $tokoId)) {
            throw new Exception('Meja tidak ditemukan atau sedang tidak aktif. Pindai ulang QR di meja Anda.');
        }

        $ipHash = sha1($ip . '|rinfis');

        if ($this->repo->hitungKirimanIp($tokoId, $ipHash, self::BATAS_KIRIM_MENIT) >= self::BATAS_KIRIM_IP) {
            throw new Exception('Terlalu banyak pesanan dalam waktu singkat. Coba lagi beberapa menit lagi.');
        }

        if ($this->repo->jumlahAntri($tokoId) >= self::MAKS_ANTRIAN) {
            throw new Exception('Antrean pesanan sedang penuh. Silakan coba sesaat lagi atau pesan ke kasir.');
        }

        // K2/K5: pelanggan dicari lewat telepon (member dikenali diam-diam) atau dibuat. Nama tersimpan tidak ditimpa.
        // Dilakukan setelah semua pemeriksaan di atas, supaya kiriman yang ditolak tidak meninggalkan pelanggan baru.
        $pel = $this->pelanggan->cariAtauBuat($tokoId, $nama, $telepon !== '' ? $telepon : null);

        $kode = bin2hex(random_bytes(16));

        $this->repo->tambahAntrian(
            $tokoId,
            (int)$pel['id'],
            $kode,
            json_encode($mejaId > 0 ? ['meja_id' => $mejaId, 'items' => $items] : $items, JSON_UNESCAPED_UNICODE),
            $porsi,
            $ipHash
        );

        return $kode;
    }

    /* ================================================================
       PENGURUS ANTREAN
       ================================================================ */

    /**
     * Proses kiriman yang menunggu (bila tidak ada pengurus lain yang sedang bekerja).
     * Tidak pernah melempar galat ke pemanggil; dibatasi $batasDetik agar permintaan tidak menggantung.
     */
    public function kuras(int $tokoId, int $batasDetik = 8): void
    {
        $utama = self::kunciUtama($tokoId);

        if (!$this->ambilKunci($utama, 0)) {
            return; // pengurus lain sedang bekerja dan akan mengambil kiriman ini
        }

        $punya = true;
        $mulai = microtime(true);

        try {
            $this->repo->pulihkanAntrianMacet($tokoId, 60);

            if ($this->repo->jumlahAntri($tokoId) === 0) {
                return;
            }

            usleep(self::JENDELA_KUMPUL_US);

            while (microtime(true) - $mulai < $batasDetik) {
                $batch = $this->repo->antrianMenunggu($tokoId);

                if (!$batch) {
                    break;
                }

                foreach ($batch as $baris) {
                    if (microtime(true) - $mulai >= $batasDetik) {
                        break 2;
                    }

                    if ($this->kasirMenunggu($tokoId)) {
                        // Prioritas 1: lepas kunci utama, tunggu kasir selesai, lalu ambil lagi.
                        $this->lepasKunci($utama);
                        $punya = false;

                        $k = self::kunciKasir($tokoId);

                        if ($this->ambilKunci($k, 5)) {
                            $this->lepasKunci($k);
                        }

                        $punya = $this->ambilKunci($utama, 5);

                        if (!$punya) {
                            return;
                        }
                    }

                    $this->prosesSatu($baris);
                }
            }
        } catch (Throwable $e) {
            error_log('antrian_pesanan (kuras): ' . $e->getMessage());
        } finally {
            if ($punya) {
                $this->lepasKunci($utama);
            }
        }
    }

    private function prosesSatu(array $baris): void
    {
        $id = (int)$baris['id'];

        if (!$this->repo->klaimAntrian($id)) {
            return;
        }

        try {
            // isi_pesanan: daftar item polos (format lama / tanpa meja) ATAU {"meja_id":N,"items":[...]} (QR meja).
            $isi = json_decode((string)$baris['isi_pesanan'], true);
            $mejaId = 0;

            if (is_array($isi) && isset($isi['items']) && is_array($isi['items'])) {
                $mejaId = (int)($isi['meja_id'] ?? 0);
                $isi = $isi['items'];
            }

            $items = PemesananService::normalisasiItem($isi, self::MAKS_JUMLAH_PER_MENU);

            // K6: pemesanan memakai pelanggan yang sudah tercatat di kiriman antrean.
            $hasil = $this->pemesanan->buat(
                (int)$baris['toko_id'],
                $items,
                (int)$baris['pelanggan_id'],
                'qr_order',
                null,
                (string)$baris['kode_lacak'],
                $mejaId > 0 ? $mejaId : null
            );

            $this->repo->selesaikanAntrian($id, 'berhasil', $hasil['pemesanan_id'], null);
        } catch (PDOException $e) {
            error_log('antrian_pesanan (proses #' . $id . '): ' . $e->getMessage());
            $this->repo->selesaikanAntrian($id, 'gagal', null, 'Terjadi gangguan saat memproses pesanan. Silakan kirim ulang.');
        } catch (Throwable $e) {
            $this->repo->selesaikanAntrian($id, 'gagal', null, $e->getMessage());
        }
    }

    /* ================================================================
       STATUS UNTUK PELANGGAN
       ================================================================ */

    /**
     * Status pesanan untuk halaman pelanggan (hanya data pesanan milik kode itu).
     *
     * tahap: antri | gagal | menunggu | diproses | selesai | batal
     *
     * @return array|null null bila kode tidak dikenal
     */
    public function status(string $kode, PembayaranService $pembayaran): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $kode)) {
            return null;
        }

        $antrian = $this->repo->cariAntrianByKode($kode);

        if (!$antrian) {
            return null;
        }

        $dasar = [
            'kode' => $kode,
            'toko_id' => (int)$antrian['toko_id'],
            'nama' => (string)$antrian['nama_pelanggan']
        ];

        if (in_array($antrian['status'], ['antri', 'diproses'], true)) {
            return $dasar + [
                'tahap' => 'antri',
                'posisi' => $this->repo->posisiAntrian($antrian) + 1,
                'porsi' => (int)$antrian['jumlah_item']
            ];
        }

        if ($antrian['status'] === 'gagal') {
            return $dasar + ['tahap' => 'gagal', 'pesan' => (string)($antrian['pesan'] ?? 'Pesanan tidak dapat diproses.')];
        }

        $r = $this->repo->cariUntukDaftarByKode($kode);

        if (!$r) {
            return $dasar + ['tahap' => 'antri', 'posisi' => 1, 'porsi' => (int)$antrian['jumlah_item']];
        }

        $detail = $this->repo->daftarDetail((int)$r['id']);
        $json = PemesananService::keJson($r, $detail);

        $hasil = $dasar + [
            'tahap' => $json['status'],
            'antrian' => $json['antrian'],
            'total' => $json['total'],
            'dibayar' => $json['dibayar'],
            'metode' => $json['metode'],
            // 13-11-2026: tiap item membawa statusnya (menunggu | diproses | selesai), supaya pelanggan melihat
            // makanan / minuman mana yang sedang dikerjakan dan mana yang sudah siap.
            'item' => array_map(static fn ($i) => [
                'nama' => $i['nama'],
                'jumlah' => $i['jumlah'],
                'harga' => $i['harga'],
                'catatan' => $i['catatan'],
                'status' => $i['status'],
                'tambahan' => $i['tambahan']
            ], $json['item']),
            'hitung_item' => $json['hitung_item'],
            'berhutang' => $json['berhutang'],
            'struk' => null
        ];

        if ($json['dibayar'] && $json['status'] !== 'batal') {
            $hasil['struk'] = $pembayaran->struk((int)$r['toko_id'], (int)$r['id']);
        }

        return $hasil;
    }
}
