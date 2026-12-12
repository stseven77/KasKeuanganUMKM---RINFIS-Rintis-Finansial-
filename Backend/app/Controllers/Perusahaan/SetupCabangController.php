<?php

namespace App\Controllers\Perusahaan;

use Exception;
use PDO;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Repositories\Perusahaan\PerusahaanRepository;
use App\Services\Akses\HalamanService;
use App\Services\Perusahaan\PerusahaanService;
use App\Services\Perusahaan\SalinInventarisService;
use App\Services\Perusahaan\SetupCabangService;

/**
 * Pintu masuk form halaman Multi Cabang untuk SETUP cabang (process/multicabang/setup_process.php), 03-12-2026:
 *
 *   modul=produk : aksi salin (impor antar cabang, stok 0) | tambah (kategori / bahan / produk baru ke cabang terpilih) | ubah_produk (hanya aktif; nama dan harga tidak bisa diubah, K9)
 *   modul=akun   : aksi tambah | ubah | hapus | utama | salin
 *   modul=diskon : aksi buat | salin | aktif | hapus
 *   modul=struk  : aksi terapkan | reset
 *
 * Selalu mengalihkan kembali ke halaman modul itu dengan ?status=success|error&msg=...
 *
 * Gerbang: sesi + token formulir (csrf) + akun tidak nonaktif + peran owner atau penjaga pusat + hak membuka halaman modul itu
 * (HalamanService::boleh: paket / hak akses). Daftar cabang yang boleh disentuh SELALU diambil dari perusahaan akun yang login
 * (database), bukan dari permintaan; setiap id cabang dari formulir diperiksa terhadap daftar itu di service.
 * Transaksi dan mutasi kas sengaja tidak ada di sini (data harian tiap toko).
 */
class SetupCabangController
{
    /** modul => [berkas halaman, kunci katalog halaman] */
    private const HALAMAN = [
        'produk' => ['produk.php', 'multicabang/produk.php'],
        'akun' => ['akun_pembayaran.php', 'multicabang/akun_pembayaran.php'],
        'diskon' => ['diskon.php', 'multicabang/diskon.php'],
        'struk' => ['desain_struk.php', 'multicabang/desain_struk.php'],
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        $modul = (string)($_POST['modul'] ?? '');
        $tujuan = '../../pages/halaman-owner/halaman-multicabang/' . (self::HALAMAN[$modul][0] ?? 'dashboard.php');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset(self::HALAMAN[$modul])) {
            Respon::alihkan($tujuan);
        }

        try {
            if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
                throw new Exception('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
            }

            $profil = (new UserRepository($this->pdo))->profilAkses(Sesi::userId());

            if (!$profil || $profil['status_akun'] === 'nonaktif') {
                throw new Exception('Sesi berakhir. Silakan login ulang.');
            }

            if (!in_array($profil['role'], ['owner', 'penjaga_pusat'], true)) {
                throw new Exception('Hanya owner utama atau penjaga pusat yang dapat mengatur cabang dari Multi Cabang.');
            }

            $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));

            if (!$halaman->boleh($profil, self::HALAMAN[$modul][1])) {
                throw new Exception('Paket atau hak akses Anda tidak mengizinkan halaman ini.');
            }

            $perusahaanId = (new PerusahaanService($this->pdo))->pastikanUntuk($profil);

            if ($perusahaanId === null) {
                throw new Exception('Akun Anda belum punya perusahaan.');
            }

            $tokoSah = (new PerusahaanRepository($this->pdo))->tokoIds($perusahaanId);
            $pesan = $this->jalankan($modul, trim((string)($_POST['aksi'] ?? '')), $tokoSah, $_POST);

            Respon::alihkanDenganPesan($tujuan, 'success', $pesan);
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan($tujuan, 'error', $e->getMessage());
        }
    }

    /**
     * @param int[] $tokoSah semua toko perusahaan pelaku
     * @throws Exception
     */
    private function jalankan(string $modul, string $aksi, array $tokoSah, array $in): string
    {
        $setup = new SetupCabangService($this->pdo);

        switch ($modul . '.' . $aksi) {
            // ---------------- produk & inventaris
            case 'produk.salin':
                return $this->salinInventaris($tokoSah, $in);

            case 'produk.tambah':
                return (new SalinInventarisService($this->pdo))->tambahUntukCabang($this->terpilih($tokoSah, $in), $in);

            case 'produk.ubah_produk':
                return (new SalinInventarisService($this->pdo))->ubahProduk(
                    $tokoSah,
                    (int)($in['toko_id'] ?? 0),
                    (int)($in['produk_id'] ?? 0),
                    array_key_exists('aktif_set', $in) ? !empty($in['aktif']) : null
                );

            // ---------------- akun pembayaran
            case 'akun.tambah':
                return $setup->akunTambah($tokoSah, $in);

            case 'akun.ubah':
                return $setup->akunUbah($tokoSah, (int)($in['toko_id'] ?? 0), $in);

            case 'akun.hapus':
                return $setup->akunHapus($tokoSah, (int)($in['toko_id'] ?? 0), (int)($in['akun_id'] ?? 0));

            case 'akun.utama':
                return $setup->akunJadikanUtama($tokoSah, (int)($in['toko_id'] ?? 0), (int)($in['akun_id'] ?? 0));

            case 'akun.salin':
                return $setup->akunSalin($tokoSah, $in);

            // ---------------- diskon
            case 'diskon.buat':
                return $setup->diskonBuat($tokoSah, $in);

            case 'diskon.salin':
                return $setup->diskonSalin($tokoSah, $in);

            case 'diskon.aktif':
                return $setup->diskonAktif($tokoSah, (int)($in['toko_id'] ?? 0), (int)($in['diskon_id'] ?? 0), !empty($in['aktif']));

            case 'diskon.hapus':
                return $setup->diskonHapus($tokoSah, (int)($in['toko_id'] ?? 0), (int)($in['diskon_id'] ?? 0));

            // ---------------- desain struk
            case 'struk.terapkan':
                return $setup->strukTerapkan($tokoSah, $in);

            case 'struk.reset':
                return $setup->strukReset($tokoSah, $in);
        }

        throw new Exception('Aksi tidak dikenali.');
    }

    /** @return int[] cabang terpilih (disaring ke yang sah) */
    private function terpilih(array $tokoSah, array $in): array
    {
        $sah = array_map('intval', $tokoSah);
        $dipilih = array_values(array_unique(array_map('intval', (array)($in['toko_terpilih'] ?? []))));

        foreach ($dipilih as $id) {
            if (!in_array($id, $sah, true)) {
                throw new Exception('Ada cabang terpilih yang bukan milik perusahaan Anda.');
            }
        }

        if (!$dipilih) {
            throw new Exception('Pilih minimal satu cabang.');
        }

        return $dipilih;
    }

    /** Salin kategori / bahan baku / produk terpilih dari satu cabang ke beberapa cabang (stok 0). */
    private function salinInventaris(array $tokoSah, array $in): string
    {
        $sumber = (int)($in['sumber_id'] ?? 0);

        if (!in_array($sumber, array_map('intval', $tokoSah), true)) {
            throw new Exception('Cabang sumber tidak valid.');
        }

        $tujuan = array_values(array_diff($this->terpilih($tokoSah, $in), [$sumber]));

        if (!$tujuan) {
            throw new Exception('Pilih cabang tujuan yang berbeda dari cabang sumber.');
        }

        $layanan = new SalinInventarisService($this->pdo);
        $pilih = [
            'kategori' => (array)($in['kategori'] ?? []),
            'bahan_baku' => (array)($in['bahan_baku'] ?? []),
            'produk' => (array)($in['produk'] ?? []),
        ];
        $bagian = [];
        $catatan = [];
        $berhasil = 0;

        foreach ($tujuan as $tokoId) {
            $nama = (new SetupCabangService($this->pdo))->namaToko($tokoId);

            try {
                $hasil = $layanan->salin($sumber, $tokoId, $pilih, !empty($in['perbarui']));
                $bagian[] = $nama . ': ' . $hasil['pesan'];
                $catatan = array_merge($catatan, $hasil['catatan']);
                $berhasil++;
            } catch (Throwable $e) {
                $bagian[] = $nama . ': GAGAL, ' . $e->getMessage();
            }
        }

        if ($berhasil === 0) {
            throw new Exception(implode(' | ', $bagian));
        }

        return implode(' | ', $bagian) . ($catatan ? ' Catatan: ' . implode(' ', array_unique($catatan)) : '');
    }
}
