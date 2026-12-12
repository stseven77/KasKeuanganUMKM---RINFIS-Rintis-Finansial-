<?php

namespace App\Controllers\Transaksi;

use Exception;
use App\Repositories\Transaksi\PemesananRepository;
use App\Services\Operasional\FeedbackService;
use App\Services\Toko\PelangganService;
use App\Services\Transaksi\AntrianPesananService;
use App\Services\Transaksi\DiskonService;
use App\Services\Transaksi\PembayaranService;
use App\Services\Transaksi\PemesananService;
use App\Services\Transaksi\ReservasiStokService;
use App\Services\Transaksi\SinyalService;

/**
 * Endpoint JSON halaman Kasir (process/transaksi/kasir_process.php).
 *
 *  Baca : denyut (stok + lencana + daftar rating, ringan), pesanan_belum_bayar (daftar), pesanan (satu pesanan),
 *         rating_daftar (pesanan kasir lunas yang menunggu dipanggil / dinilai), diskon_pratinjau (23-11-2026: diskon yang
 *         berlaku untuk isi keranjang), cek_pelanggan (10-12-2026: status nomor telepon = member / umum / belum terdaftar)
 *  Tulis: bayar, bayar_nanti, bayar_pesanan, berhutang (13-11-2026: pesanan dikerjakan, dicatat sebagai PIUTANG pelanggan),
 *         edit_pesanan, batalkan, feedback, rating_lewati (tidak ada rating), daftar_member (10-12-2026: jadikan member)
 *  Pelanggan (nama + telepon dari formulir) dicari / dibuat di dalam PembayaranService / PelangganService (10-12-2026).
 *
 * Aksi tulis pesanan / pembayaran berjalan lewat AntrianPesananService::sebagaiKasir = prioritas di atas kiriman
 * pelanggan. "feedback" (09-11-2026) hanya menambah satu baris penilaian, jadi tidak ikut antrean itu.
 */
class KasirController extends DasarTransaksiController
{
    public function tangani(): void
    {
        $aksi = $this->param('aksi');
        $menulis = in_array($aksi, ['bayar', 'bayar_nanti', 'bayar_pesanan', 'berhutang', 'edit_pesanan', 'batalkan', 'feedback', 'rating_lewati', 'daftar_member'], true);

        if (!$menulis && !in_array($aksi, ['denyut', 'pesanan_belum_bayar', 'pesanan', 'rating_daftar', 'diskon_pratinjau', 'cek_pelanggan'], true)) {
            $this->tidakDikenal();
        }

        [$userId, $tokoId] = $this->gerbang($menulis);

        $antrian = new AntrianPesananService($this->pdo);
        $bayar = new PembayaranService($this->pdo);
        $pesan = new PemesananService($this->pdo);

        switch ($aksi) {
            case 'denyut':
                $this->kirim(fn () => $this->denyut($tokoId));
                break;

            case 'pesanan_belum_bayar':
                $this->kirim(fn () => $pesan->daftarBelumBayar($tokoId));
                break;

            case 'diskon_pratinjau':
                // Diskon yang berlaku untuk isi keranjang (23-11-2026). Hanya membaca: harga dan aturan dari database.
                $this->kirim(fn () => $this->pratinjauDiskon($tokoId));
                break;

            case 'pesanan':
                $this->kirim(function () use ($pesan, $tokoId) {
                    $p = $pesan->satu($tokoId, (int)$this->param('pemesanan_id'));

                    if (!$p) {
                        throw new Exception('Pesanan tidak ditemukan.');
                    }

                    // Batas jumlah yang boleh dipilih kasir = stok tampil + porsi pesanan ini sendiri.
                    $stok = (new ReservasiStokService($this->pdo))->hitung($tokoId, (int)$p['id']);

                    return ['pesanan' => $p, 'stok' => $stok];
                });
                break;

            case 'bayar':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($bayar, $tokoId, $userId) {
                    $struk = $bayar->bayarBaru(
                        $tokoId,
                        PemesananService::normalisasiItem($this->itemPost()),
                        $this->param('nama_pelanggan'),
                        $this->param('nomor_telepon'),
                        (int)$this->param('akun_pembayaran_id'),
                        (float)$this->param('jumlah_bayar'),
                        $userId,
                        $this->tukarPost()
                    );

                    return ['struk' => $struk, 'pesan' => 'Pembayaran berhasil. Invoice ' . $struk['invoice'] . ', antrean #' . $struk['antrian'] . '.'];
                }));
                break;

            case 'bayar_nanti':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($bayar, $tokoId, $userId) {
                    $hasil = $bayar->simpanNanti(
                        $tokoId,
                        PemesananService::normalisasiItem($this->itemPost()),
                        $this->param('nama_pelanggan'),
                        $this->param('nomor_telepon'),
                        $userId
                    );

                    return ['hasil' => $hasil, 'pesan' => 'Pesanan disimpan (bayar nanti), antrean #' . $hasil['nomor_antrian'] . '.'];
                }));
                break;

            case 'bayar_pesanan':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($bayar, $tokoId, $userId) {
                    $items = $this->itemPost();

                    $struk = $bayar->bayarPesanan(
                        $tokoId,
                        (int)$this->param('pemesanan_id'),
                        $items !== null ? PemesananService::normalisasiItem($items) : null,
                        (int)$this->param('akun_pembayaran_id'),
                        (float)$this->param('jumlah_bayar'),
                        $userId,
                        $this->tukarPost()
                    );

                    return ['struk' => $struk, 'pesan' => 'Pembayaran berhasil. Invoice ' . $struk['invoice'] . '.'];
                }));
                break;

            case 'berhutang':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($bayar, $tokoId, $userId) {
                    $idPesanan = (int)$this->param('pemesanan_id');
                    $items = $this->itemPost();

                    $hasil = $bayar->berhutang(
                        $tokoId,
                        $idPesanan > 0 ? $idPesanan : null,
                        $items !== null ? PemesananService::normalisasiItem($items) : null,
                        $this->param('nama_pelanggan'),
                        $this->param('nomor_telepon'),
                        $this->param('tenggat'),
                        $this->param('keterangan'),
                        $userId
                    );

                    return [
                        'hasil' => $hasil,
                        'pesan' => 'Pesanan #' . $hasil['nomor_antrian'] . ' dicatat sebagai piutang ' . $hasil['nama']
                            . ' (Rp ' . number_format($hasil['total'], 0, ',', '.') . ', tenggat ' . $hasil['tenggat'] . ').'
                    ];
                }));
                break;

            case 'edit_pesanan':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, function () use ($pesan, $tokoId, $userId) {
                    $ringkas = $pesan->perbaruiItem(
                        $tokoId,
                        (int)$this->param('pemesanan_id'),
                        PemesananService::normalisasiItem($this->itemPost()),
                        $userId
                    );

                    return ['ringkas' => $ringkas, 'pesan' => 'Perubahan pesanan disimpan.'];
                }));
                break;

            case 'batalkan':
                $this->kirim(fn () => $antrian->sebagaiKasir($tokoId, fn () => [
                    'pesan' => $pesan->batalkan($tokoId, (int)$this->param('pemesanan_id'), $userId, $this->param('alasan'))
                ]));
                break;

            case 'cek_pelanggan':
                // Status nomor telepon di formulir kasir: member (poin & kode), pelanggan umum, atau belum terdaftar. Hanya membaca.
                $this->kirim(fn () => ['pelanggan' => (new PelangganService($this->pdo))->cekTelepon($tokoId, $this->param('nomor_telepon'))]);
                break;

            case 'daftar_member':
                // K3: pelanggan dicari / dibuat lewat nomor telepon (K2), lalu dijadikan member. Satu transaksi: gagal = tidak ada sisa.
                $this->kirim(function () use ($pesan, $tokoId) {
                    $pelanggan = new PelangganService($this->pdo);

                    return $pesan->denganTransaksi(function () use ($pelanggan, $tokoId) {
                        $pel = $pelanggan->cariAtauBuat($tokoId, $this->param('nama_pelanggan'), $this->param('nomor_telepon'));

                        if ($pel['jenis'] === 'member') {
                            return ['pelanggan' => $pel, 'pesan' => 'Pelanggan ini sudah member (kode ' . $pel['kode_member'] . ').'];
                        }

                        $kode = $pelanggan->jadikanMember($tokoId, (int)$pel['id']);
                        $pel['jenis'] = 'member';
                        $pel['kode_member'] = $kode;

                        return ['pelanggan' => $pel, 'pesan' => 'Terdaftar sebagai member ' . $pel['nama'] . ' (kode ' . $kode . ').'];
                    });
                });
                break;

            case 'rating_daftar':
                // Daftar "Lunas, Menunggu Dipanggil": pesanan kasir lunas yang belum dinilai / ditutup.
                $this->kirim(fn () => (new FeedbackService($this->pdo))->daftarMenungguRating($tokoId));
                break;

            case 'rating_lewati':
                // "Tidak ada rating": tutup rating pesanan kasir (dicatat di riwayat_pemesanan).
                $this->kirim(fn () => ['pesan' => (new FeedbackService($this->pdo))->lewatiDariKasir(
                    $tokoId,
                    $userId,
                    $this->param('invoice'),
                    (int)$this->param('pemesanan_id')
                )]);
                break;

            case 'feedback':
                // Penilaian pelanggan yang dicatat kasir di jendela "Pembayaran Berhasil". Pesanan dikenali dari
                // invoice (sudah dibayar) atau pemesanan_id (bayar nanti); toko & nama pelanggan dari database.
                $this->kirim(fn () => ['pesan' => (new FeedbackService($this->pdo))->kirimDariKasir(
                    $tokoId,
                    $this->param('invoice'),
                    (int)$this->param('pemesanan_id'),
                    (int)$this->param('bintang'),
                    $this->param('komentar')
                )]);
                break;
        }
    }

    /** Pilihan tukar poin dari layar kasir: null = tidak dikirim (biarkan apa adanya), 0 = lepas, >0 = promo itu. */
    private function tukarPost(): ?int
    {
        $teks = $this->param('tukar_diskon_id', '');

        return $teks === '' ? null : max(0, (int)$teks);
    }

    /**
     * Pratinjau potongan keranjang kasir. Konteks member diambil dari pesanan yang dimuat (pemesanan_id) atau dari nomor
     * telepon di formulir, sama seperti saat pesanan dibuat nanti. Tukar poin ikut hanya bila member dan poinnya cukup.
     */
    private function pratinjauDiskon(int $tokoId): array
    {
        $pelanggan = new PelangganService($this->pdo);
        $idPesanan = (int)$this->param('pemesanan_id', '0');
        $tukarSimpan = 0;

        if ($idPesanan > 0) {
            $p = (new PemesananRepository($this->pdo))->cari($idPesanan, $tokoId);
            $pel = $p ? $pelanggan->ambil($tokoId, (int)$p['pelanggan_id']) : null;
            $tukarSimpan = (int)($p['tukar_diskon_id'] ?? 0);
        } else {
            $telepon = $this->param('nomor_telepon');
            $pel = $telepon !== '' ? $pelanggan->cekTelepon($tokoId, $telepon) : null;
        }

        $member = ($pel['jenis'] ?? '') === 'member';
        $poin = (int)($pel['poin'] ?? 0);
        $diskon = new DiskonService($this->pdo);
        $opsi = $member ? $diskon->opsiTukar($tokoId, $poin) : [];
        $pilih = $this->tukarPost() ?? $tukarSimpan;
        $tukarId = 0;

        foreach ($opsi as $o) {
            if ($o['id'] === $pilih && $o['cukup']) {
                $tukarId = $pilih;
            }
        }

        $hasil = $diskon->pratinjau($tokoId, $this->itemPost() ?? [], ['member' => $member, 'tukar_id' => $tukarId]);

        return $hasil + ['member' => $member, 'poin' => $poin, 'tukar' => $opsi, 'tukar_id' => $tukarId];
    }

    /**
     * Polling kasir: bila tanda sama dengan milik browser, jawaban sangat ringan ({berubah:false}).
     * Bila berbeda: stok tampil semua produk + hitungan lencana.
     */
    private function denyut(int $tokoId): array
    {
        $tanda = (new SinyalService($this->pdo))->tandaToko($tokoId);

        if ($this->param('tanda') === $tanda) {
            return ['berubah' => false, 'tanda' => $tanda];
        }

        $belumBayar = (new PemesananService($this->pdo))->daftarBelumBayar($tokoId);

        return [
            'berubah' => true,
            'tanda' => $tanda,
            'stok' => (new ReservasiStokService($this->pdo))->hitung($tokoId),
            'hitungan' => $belumBayar['hitungan'],
            // Ikut dikirim supaya kasir bisa menyegarkan daftar pesanan pelanggan bila modalnya terbuka.
            'pesanan' => $belumBayar['pesanan'],
            // Daftar "Lunas, Menunggu Dipanggil" (+ jumlah yang sudah selesai = siap dinilai) untuk lencana tombolnya.
            'rating' => (new FeedbackService($this->pdo))->daftarMenungguRating($tokoId)
        ];
    }
}
