<?php

namespace App\Services\Toko;

use PDO;
use Exception;
use Throwable;
use App\Repositories\Toko\TokoRepository;
use App\Repositories\Autentifikasi\UserRepository;
use App\Repositories\Toko\AkunPembayaranRepository;
use App\Services\Perusahaan\PerusahaanService;

/**
 * Aturan toko: setup toko pertama seorang user baru (toko utama, penautan ke user, akun
 * pembayaran awal) serta tambah cabang dan ubah data toko dari modal header halaman owner.
 */
class TokoService
{
    private const TIPE_TOKO = ['utama', 'cabang'];
    // Sama persis dengan enum toko.status_operasional di database (penulisan 'maintanence' memang begitu di tabel).
    private const STATUS_OPERASIONAL = ['aktif', 'tutup_sementara', 'maintanence', 'tidak_aktif'];

    private PDO $pdo;
    private TokoRepository $toko;
    private UserRepository $user;
    private AkunPembayaranRepository $akun;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->toko = new TokoRepository($pdo);
        $this->user = new UserRepository($pdo);
        $this->akun = new AkunPembayaranRepository($pdo);
    }

    /**
     * Tambah toko / cabang baru milik PERUSAHAAN $userId (izin paket sudah diperiksa pemanggil).
     *
     * @param array $in isi $_POST: nama_toko, tipe, telepon, alamat, jam_buka, jam_tutup
     * @return int ID toko yang dibuat
     * @throws Exception bila nama kosong, tipe tidak sah, atau jam tidak valid
     */
    public function tambah(int $userId, array $in): int
    {
        $nama = trim($in['nama_toko'] ?? '');
        $tipe = trim($in['tipe'] ?? 'cabang');

        if ($nama === '') {
            throw new Exception('Nama toko wajib diisi.');
        }

        if (!in_array($tipe, self::TIPE_TOKO, true)) {
            throw new Exception('Tipe toko tidak valid.');
        }

        [$jamBuka, $jamTutup] = $this->jamOperasional($in);

        $profil = $this->user->profilAkses($userId);
        $perusahaanId = $profil ? (new PerusahaanService($this->pdo))->pastikanUntuk($profil) : null;

        if ($perusahaanId === null) {
            throw new Exception('Akun Anda belum punya perusahaan.');
        }

        $tokoId = $this->toko->tambah(
            $perusahaanId,
            $nama,
            $tipe,
            trim($in['alamat'] ?? ''),
            trim($in['telepon'] ?? ''),
            $jamBuka,
            $jamTutup
        );

        return $tokoId;
    }

    /**
     * Ubah data toko $tokoId (izin akses sudah diperiksa pemanggil).
     *
     * @param array $in isi $_POST: nama_toko, telepon, alamat, jam_buka, jam_tutup, status_operasional
     * @throws Exception bila nama kosong, status tidak sah, atau jam tidak valid
     */
    public function ubah(int $tokoId, array $in): void
    {
        $nama = trim($in['nama_toko'] ?? '');
        $status = trim($in['status_operasional'] ?? 'aktif');

        // Formulir lama mengirim 'nonaktif'; nilai itu tidak ada di enum database.
        if ($status === 'nonaktif') {
            $status = 'tidak_aktif';
        }

        if ($tokoId <= 0 || $nama === '') {
            throw new Exception('Nama toko wajib diisi.');
        }

        if (!in_array($status, self::STATUS_OPERASIONAL, true)) {
            throw new Exception('Status operasional tidak valid.');
        }

        [$jamBuka, $jamTutup] = $this->jamOperasional($in);

        $this->toko->perbarui(
            $tokoId,
            $nama,
            trim($in['alamat'] ?? ''),
            trim($in['telepon'] ?? ''),
            $jamBuka,
            $jamTutup,
            $status
        );
    }

    /**
     * Jam buka dan tutup dari isian (kosong = 08:00 / 22:00), harus berformat HH:MM atau HH:MM:SS.
     *
     * @return array{0: string, 1: string}
     * @throws Exception bila format jam salah
     */
    private function jamOperasional(array $in): array
    {
        $jamBuka = trim($in['jam_buka'] ?? '');
        $jamTutup = trim($in['jam_tutup'] ?? '');

        $jamBuka = $jamBuka === '' ? '08:00' : $jamBuka;
        $jamTutup = $jamTutup === '' ? '22:00' : $jamTutup;

        foreach ([$jamBuka, $jamTutup] as $jam) {
            if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam)) {
                throw new Exception('Format jam buka / tutup tidak valid.');
            }
        }

        return [$jamBuka, $jamTutup];
    }

    /**
     * @param array $in isi $_POST: nama_toko, telepon_toko, alamat_toko, jam_buka, jam_tutup,
     *                  akun[] (nama_akun, jenis, nomor_rekening, nama_pemilik, saldo)
     * @return int ID toko yang dibuat
     * @throws Exception bila nama toko kosong; error database dilempar apa adanya (transaksi dibatalkan)
     */
    public function buatTokoAwal(int $userId, array $in): int
    {
        $namaToko = trim($in['nama_toko'] ?? '');
        $teleponToko = trim($in['telepon_toko'] ?? '');
        $alamatToko = trim($in['alamat_toko'] ?? '');
        $jamBuka = trim($in['jam_buka'] ?? '08:00');
        $jamTutup = trim($in['jam_tutup'] ?? '22:00');
        $akuns = $in['akun'] ?? [];

        if (empty($namaToko)) {
            throw new Exception('Nama Toko wajib diisi!');
        }

        try {
            $this->pdo->beginTransaction();

            $profil = $this->user->profilAkses($userId);
            $perusahaanId = $profil ? (new PerusahaanService($this->pdo))->pastikanUntuk($profil) : null;

            if ($perusahaanId === null) {
                throw new Exception('Akun Anda belum punya perusahaan.');
            }

            $tokoId = $this->toko->tambahUtama($perusahaanId, $namaToko, $alamatToko, $jamBuka, $jamTutup, $teleponToko);

            $this->user->setToko($userId, $tokoId);

            // Akun pembayaran awal (jika ada): akun bernama pertama menjadi akun utama.
            if (!empty($akuns) && is_array($akuns)) {
                $pertama = true;

                foreach ($akuns as $a) {
                    $namaAkun = trim($a['nama_akun'] ?? '');

                    if (empty($namaAkun)) {
                        continue;
                    }

                    $this->akun->tambah(
                        $tokoId,
                        $namaAkun,
                        trim($a['nomor_rekening'] ?? ''),
                        trim($a['nama_pemilik'] ?? ''),
                        $a['jenis'] ?? 'tunai',
                        (float)($a['saldo'] ?? 0),
                        $pertama ? 'iya' : 'tidak'
                    );

                    $pertama = false;
                }
            }

            $this->pdo->commit();

            return $tokoId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
