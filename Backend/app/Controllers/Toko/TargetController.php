<?php

namespace App\Controllers\Toko;

use PDO;
use Exception;
use Throwable;
use App\Http\Respon;
use App\Http\Sesi;
use App\Repositories\Autentifikasi\UserRepository;
use App\Services\Akses\HalamanService;
use App\Services\Toko\AksesService;
use App\Services\Toko\TargetService;

/**
 * Pintu masuk target penjualan (process/toko/target_process.php).
 *
 *   POST aksi=simpan  toko_id, [id], nama_target, cakupan (toko|sasaran), sasaran[] ("produk:12", "kategori:3", "bahan_baku:7"),
 *                     tanggal_mulai, tanggal_selesai, target_transaksi, target_nominal, csrf, kembali -> alihkan ke `kembali` dengan ?status=&msg=
 *   POST aksi=hapus   toko_id, id, csrf, kembali                          -> idem
 *   GET  aksi=opsi    toko_id   -> JSON {success, kategori[], produk[], bahan_baku[]}   (isi pilihan sasaran di formulir)
 *   GET  aksi=daftar  toko_id   -> JSON {success, hari_ini, target[]}     (daftar target di modal Daftar Cabang)
 *
 * Gerbang (semua aksi): login; toko harus boleh diakses user (AksesService::alasanDitolak: owner = tokonya sendiri,
 * owner cabang / karyawan = toko penugasannya); akun tidak nonaktif; dan user harus boleh MENGUBAH target, yaitu boleh
 * membuka halaman toko.php (HalamanService::boleh; owner cabang otomatis, karyawan hanya bila owner utama
 * mencentangnya), atau owner utama yang boleh membuka halaman Daftar Cabang (multicabang.php). Melihat progres target
 * lewat aksi baca 'lihat' (26-11-2026): hanya butuh akses ke toko itu, dipakai modal Target di header karyawan; widget dashboard
 * dirender server.
 */
class TargetController
{
    private const HALAMAN_BAWAAN = '../../pages/halaman-owner/halaman-toko/operasional/toko.php';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function tangani(): void
    {
        $metode = $_SERVER['REQUEST_METHOD'] ?? '';
        $aksi = trim((string)($_REQUEST['aksi'] ?? ''));

        if ($metode === 'GET' && in_array($aksi, ['opsi', 'daftar', 'lihat'], true)) {
            $this->tanganiBaca($aksi);
        }

        if ($metode !== 'POST') {
            Respon::alihkan(self::HALAMAN_BAWAAN);
        }

        $this->tanganiTulis($aksi);
    }

    /** Aksi baca: JSON. */
    private function tanganiBaca(string $aksi): void
    {
        Sesi::tutupTulis();

        try {
            $tokoId = (int)($_GET['toko_id'] ?? 0);
            // 'lihat' (26-11-2026): tombol target di header untuk KARYAWAN; hanya membaca progres, jadi cukup boleh mengakses toko itu
            // (tanpa hak membuka Pengaturan Toko). Semua aksi lain tetap butuh hak mengatur target.
            $this->gerbang($tokoId, $aksi !== 'lihat');
            $service = new TargetService($this->pdo);

            if (!$service->skemaSiap()) {
                throw new Exception('Tabel target belum ada. Jalankan migrasi normalisasi 02-12-2026 dan migrasi lanjutan 03-12-2026 dulu.');
            }

            if ($aksi === 'opsi') {
                Respon::json(['success' => true] + $service->opsiFormulir($tokoId));
            }

            $daftar = $service->daftar($tokoId);

            Respon::json([
                'success' => true,
                'hari_ini' => $service->hariIniDb(),
                'target' => array_map(fn (array $t): array => $this->ringkasTarget($t), $daftar)
            ]);
        } catch (Throwable $e) {
            Respon::json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Aksi tulis: formulir biasa, jawaban berupa pengalihan membawa pesan. */
    private function tanganiTulis(string $aksi): void
    {
        $kembali = $this->alamatKembali((string)($_POST['kembali'] ?? ''));

        try {
            if (!Sesi::tokenAksesValid((string)($_POST['csrf'] ?? ''))) {
                throw new Exception('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
            }

            $tokoId = (int)($_POST['toko_id'] ?? 0);
            $this->gerbang($tokoId);
            $service = new TargetService($this->pdo);

            if ($aksi === 'simpan') {
                $id = (int)($_POST['id'] ?? 0);
                $service->simpan($tokoId, $_POST, $id > 0 ? $id : null);

                Respon::alihkanDenganPesan(
                    $this->tanpaParameter($kembali, ['status', 'msg']),
                    'success',
                    $id > 0 ? 'Target berhasil diperbarui.' : 'Target baru berhasil ditambahkan.'
                );
            }

            if ($aksi === 'hapus') {
                $service->hapus((int)($_POST['id'] ?? 0), $tokoId);

                Respon::alihkanDenganPesan(
                    $this->tanpaParameter($kembali, ['status', 'msg']),
                    'success',
                    'Target dihapus.'
                );
            }

            throw new Exception('Aksi target tidak dikenali.');
        } catch (Throwable $e) {
            Respon::alihkanDenganPesan(
                $this->tanpaParameter($kembali, ['status', 'msg']),
                'error',
                $e->getMessage()
            );
        }
    }

    /**
     * Gerbang berlapis (lihat kepala kelas).
     *
     * @return array profil user (UserRepository::profilAkses)
     * @throws Exception pesan penolakan siap tampil
     */
    private function gerbang(int $tokoId, bool $perluHakUbah = true): array
    {
        $userId = Sesi::userId();
        $alasan = (new AksesService($this->pdo))->alasanDitolak($userId, $tokoId);

        if ($alasan !== null) {
            throw new Exception($alasan);
        }

        $profil = (new UserRepository($this->pdo))->profilAkses($userId);

        if (!$profil || $profil['status_akun'] === 'nonaktif') {
            throw new Exception('Sesi berakhir. Silakan login ulang.');
        }

        if (!$perluHakUbah) {
            return $profil;
        }

        $halaman = new HalamanService($this->pdo, dirname(__DIR__, 3));
        $boleh = $halaman->boleh($profil, 'toko.php')
            || (in_array($profil['role'], ['owner', 'penjaga_pusat'], true) && $halaman->boleh($profil, 'multicabang.php'));

        if (!$boleh) {
            throw new Exception('Akun Anda tidak diizinkan mengatur target. Minta owner utama membuka halaman Pengaturan Toko untuk Anda.');
        }

        return $profil;
    }

    /** Bentuk ringkas satu target untuk JSON (angka sudah dihitung; tanpa data internal). */
    private function ringkasTarget(array $t): array
    {
        return [
            'id' => (int)$t['id'],
            'nama' => (string)$t['nama_target'],
            'cakupan' => (string)$t['cakupan'],
            'cakupan_label' => (string)$t['cakupan_label'],
            'sasaran' => array_map(
                static fn (array $s): array => ['jenis' => (string)$s['jenis'], 'id' => (int)$s['id'], 'nama' => (string)$s['nama']],
                $t['sasaran'] ?? []
            ),
            'mulai' => (string)$t['tanggal_mulai'],
            'selesai' => (string)$t['tanggal_selesai'],
            'target_transaksi' => (int)$t['target_transaksi'],
            'target_nominal' => (float)$t['target_nominal'],
            'status' => (string)$t['status'],
            'nominal_capai' => (float)$t['nominal_capai'],
            'transaksi_capai' => (int)$t['transaksi_capai'],
            'persen' => (int)$t['persen_tampil'],
            'sisa_hari' => (int)$t['sisa_hari'],
            'dari_pusat' => !empty($t['dari_pusat'])
        ];
    }

    /**
     * Alamat tujuan setelah selesai: hanya jalur di situs ini menuju /pages/halaman-owner/ (diawali satu "/", tanpa "//"
     * atau "\" di awal, tanpa baris baru); selain itu halaman Pengaturan Toko. Sama dengan TokoController.
     */
    private function alamatKembali(string $alamat): string
    {
        $alamat = trim($alamat);

        if (preg_match('#^(?:/(?!/)[^\\\\\r\n]*)?/pages/halaman-owner/[^\\\\\r\n]*$#', $alamat)) {
            return $alamat;
        }

        return self::HALAMAN_BAWAAN;
    }

    /**
     * Buang parameter query bernama $nama dari $alamat (mis. pesan lama).
     *
     * @param string[] $nama
     */
    private function tanpaParameter(string $alamat, array $nama): string
    {
        $posisi = strpos($alamat, '?');

        if ($posisi === false) {
            return $alamat;
        }

        $sisa = array_filter(
            explode('&', substr($alamat, $posisi + 1)),
            fn(string $bagian): bool => $bagian !== ''
                && !in_array(urldecode(explode('=', $bagian, 2)[0]), $nama, true)
        );

        return substr($alamat, 0, $posisi) . ($sisa ? '?' . implode('&', $sisa) : '');
    }
}
