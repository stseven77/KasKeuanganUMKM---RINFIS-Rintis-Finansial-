<?php

namespace App\Services\Keuangan;

use PDO;
use PDOException;
use Exception;
use Throwable;
use App\Repositories\Toko\AkunPembayaranRepository;

/**
 * Aturan bisnis akun pembayaran toko (halaman Keuangan > Akun Pembayaran).
 *
 * Jenis akun (enum akun_pembayaran.jenis): tunai | bank | e-wallet.
 * Foto QRIS bersifat OPSIONAL dan hanya untuk jenis bank / e-wallet; akun tunai tidak punya QRIS
 * (foto lama dihapus bila akun diubah menjadi tunai).
 *
 * Aturan akun utama (yang dipilih otomatis di kasir):
 *   - akun pertama toko otomatis menjadi utama;
 *   - hanya ada satu akun utama per toko; memilih utama baru melepas yang lama;
 *   - akun utama dipindah dengan menjadikan akun LAIN utama (tidak bisa "dilepas" begitu saja);
 *   - akun utama tidak bisa dihapus selama masih ada akun lain.
 *
 * tangani() adalah satu-satunya pintu masuk: melempar Exception bila gagal (transaksi sudah
 * dibatalkan, foto yang baru diunggah ikut dihapus) dan mengembalikan pesan sukses bila berhasil.
 * Redirect ditangani Controller.
 */
class AkunPembayaranService
{
    public const JENIS = ['tunai', 'bank', 'e-wallet'];

    /** Jenis yang boleh punya foto QRIS. */
    private const JENIS_QRIS = ['bank', 'e-wallet'];

    private const MAKS_TEKS = 100;

    /** Batas kolom saldo DECIMAL(15,2). */
    private const MAKS_SALDO = 9999999999999.99;

    private PDO $pdo;
    private AkunPembayaranRepository $akun;
    private FotoQrisService $foto;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->akun = new AkunPembayaranRepository($pdo);
        $this->foto = new FotoQrisService();
    }

    /**
     * Jalankan satu aksi form akun pembayaran.
     *
     * @param string $aksi  tambah | ubah | hapus | jadikan_utama
     * @param int    $tokoId toko aktif (sudah lolos AksesService)
     * @param array  $in    isi $_POST
     * @param array  $files isi $_FILES
     * @return string pesan sukses
     * @throws Exception bila aksi tidak dikenal atau aturan dilanggar
     */
    public function tangani(string $aksi, int $tokoId, array $in, array $files): string
    {
        return match ($aksi) {
            'tambah' => $this->tambah($tokoId, $in, $files),
            'ubah' => $this->ubah($tokoId, $in, $files),
            'hapus' => $this->hapus($tokoId, $in),
            'jadikan_utama' => $this->jadikanUtama($tokoId, $in),
            default => throw new Exception('Aksi tidak dikenali.')
        };
    }

    private function tambah(int $tokoId, array $in, array $files): string
    {
        $d = $this->baca($in);
        $fotoBaru = null;

        try {
            $this->pdo->beginTransaction();

            if ($this->akun->namaAdaSelain($tokoId, $d['nama_akun'])) {
                throw new Exception('Nama akun sudah dipakai di toko ini. Gunakan nama lain.');
            }

            $akunPertama = $this->akun->hitung($tokoId) === 0;

            if (in_array($d['jenis'], self::JENIS_QRIS, true)) {
                $fotoBaru = $this->foto->simpan($files['foto_qris'] ?? null, $tokoId);
            }

            $id = $this->akun->buat([
                'toko_id' => $tokoId,
                'nama_akun' => $d['nama_akun'],
                'nomor_rekening' => $d['nomor_rekening'],
                'nama_pemilik' => $d['nama_pemilik'],
                'jenis' => $d['jenis'],
                'saldo' => $d['saldo'],
                'foto_qris' => $fotoBaru
            ]);

            if ($akunPertama || $d['utama']) {
                $this->akun->jadikanUtama($id, $tokoId);
            }

            $this->pdo->commit();

            return 'Akun pembayaran berhasil ditambahkan.';
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->foto->hapus($fotoBaru);

            throw $e;
        }
    }

    private function ubah(int $tokoId, array $in, array $files): string
    {
        $id = (int)($in['akun_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Data akun tidak valid.');
        }

        $d = $this->baca($in);
        $fotoBaru = null;
        $fotoDihapus = null;

        try {
            $this->pdo->beginTransaction();

            $lama = $this->akun->cari($id, $tokoId, true);

            if (!$lama) {
                throw new Exception('Akun pembayaran tidak ditemukan.');
            }

            // Nama hanya diperiksa bila diganti, supaya akun lama yang kebetulan sudah kembar tidak terkunci.
            if (strcasecmp($d['nama_akun'], (string)$lama['nama_akun']) !== 0
                && $this->akun->namaAdaSelain($tokoId, $d['nama_akun'], $id)) {
                throw new Exception('Nama akun sudah dipakai di toko ini. Gunakan nama lain.');
            }

            $fotoLama = $lama['foto_qris'] ?? null;
            $ubahFoto = false;
            $fotoNilai = $fotoLama;

            if (!in_array($d['jenis'], self::JENIS_QRIS, true)) {
                // Menjadi akun tunai: QRIS tidak berlaku lagi.
                if (!empty($fotoLama)) {
                    $ubahFoto = true;
                    $fotoNilai = null;
                    $fotoDihapus = $fotoLama;
                }
            } else {
                $fotoBaru = $this->foto->simpan($files['foto_qris'] ?? null, $tokoId);

                if ($fotoBaru !== null) {
                    $ubahFoto = true;
                    $fotoNilai = $fotoBaru;
                    $fotoDihapus = $fotoLama;
                } elseif (!empty($in['hapus_foto_qris']) && !empty($fotoLama)) {
                    $ubahFoto = true;
                    $fotoNilai = null;
                    $fotoDihapus = $fotoLama;
                }
            }

            $this->akun->perbarui($id, $tokoId, $d, $ubahFoto, $fotoNilai);

            if ($d['utama'] && $lama['utama'] !== 'iya') {
                $this->akun->jadikanUtama($id, $tokoId);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->foto->hapus($fotoBaru);

            throw $e;
        }

        // Foto lama baru dibuang setelah perubahan benar-benar tersimpan.
        $this->foto->hapus($fotoDihapus);

        return 'Akun pembayaran berhasil diperbarui.';
    }

    private function hapus(int $tokoId, array $in): string
    {
        $id = (int)($in['akun_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Data akun tidak valid.');
        }

        $fotoDihapus = null;

        try {
            $this->pdo->beginTransaction();

            $lama = $this->akun->cari($id, $tokoId, true);

            if (!$lama) {
                throw new Exception('Akun pembayaran tidak ditemukan.');
            }

            if ($lama['utama'] === 'iya' && $this->akun->hitung($tokoId) > 1) {
                throw new Exception('Akun utama tidak bisa dihapus. Jadikan akun lain sebagai utama terlebih dahulu.');
            }

            if ($this->akun->jumlahDipakai($id) > 0) {
                throw new Exception('Akun ini sudah punya riwayat transaksi sehingga tidak bisa dihapus. Ubah datanya bila perlu.');
            }

            $this->akun->hapus($id, $tokoId);

            $this->pdo->commit();

            $fotoDihapus = $lama['foto_qris'] ?? null;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            // Keterkaitan data lain (kunci asing) yang tidak diketahui halaman ini.
            throw new Exception('Akun ini masih terhubung dengan data lain sehingga tidak bisa dihapus.');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        $this->foto->hapus($fotoDihapus);

        return 'Akun pembayaran berhasil dihapus.';
    }

    private function jadikanUtama(int $tokoId, array $in): string
    {
        $id = (int)($in['akun_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Data akun tidak valid.');
        }

        try {
            $this->pdo->beginTransaction();

            $lama = $this->akun->cari($id, $tokoId, true);

            if (!$lama) {
                throw new Exception('Akun pembayaran tidak ditemukan.');
            }

            if ($lama['utama'] === 'iya') {
                $this->pdo->commit();

                return 'Akun ini sudah menjadi akun utama.';
            }

            $this->akun->jadikanUtama($id, $tokoId);

            $this->pdo->commit();

            return 'Akun "' . $lama['nama_akun'] . '" dijadikan akun utama.';
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Baca dan rapikan isian form tambah / ubah.
     *
     * @return array nama_akun, jenis, nomor_rekening (null bila kosong / tunai), nama_pemilik
     *               (null bila kosong), saldo (float, 2 desimal), utama (bool)
     * @throws Exception bila ada isian yang tidak valid
     */
    private function baca(array $in): array
    {
        $nama = trim((string)($in['nama_akun'] ?? ''));
        $jenis = trim((string)($in['jenis'] ?? ''));
        $nomor = trim((string)($in['nomor_rekening'] ?? ''));
        $pemilik = trim((string)($in['nama_pemilik'] ?? ''));
        $saldoMentah = trim((string)($in['saldo'] ?? ''));

        if ($nama === '') {
            throw new Exception('Nama akun wajib diisi.');
        }

        if (!in_array($jenis, self::JENIS, true)) {
            throw new Exception('Jenis akun tidak valid.');
        }

        if (mb_strlen($nama) > self::MAKS_TEKS) {
            throw new Exception('Nama akun maksimal ' . self::MAKS_TEKS . ' karakter.');
        }

        if (mb_strlen($nomor) > self::MAKS_TEKS) {
            throw new Exception('Nomor rekening maksimal ' . self::MAKS_TEKS . ' karakter.');
        }

        if (mb_strlen($pemilik) > self::MAKS_TEKS) {
            throw new Exception('Nama pemilik maksimal ' . self::MAKS_TEKS . ' karakter.');
        }

        if ($saldoMentah !== '' && !is_numeric($saldoMentah)) {
            throw new Exception('Saldo harus berupa angka.');
        }

        $saldo = $saldoMentah === '' ? 0.0 : round((float)$saldoMentah, 2);

        if ($saldo < 0) {
            throw new Exception('Saldo tidak boleh negatif.');
        }

        if ($saldo > self::MAKS_SALDO) {
            throw new Exception('Saldo terlalu besar.');
        }

        return [
            'nama_akun' => $nama,
            'jenis' => $jenis,
            // Akun tunai tidak punya nomor rekening.
            'nomor_rekening' => ($jenis === 'tunai' || $nomor === '') ? null : $nomor,
            'nama_pemilik' => $pemilik === '' ? null : $pemilik,
            'saldo' => $saldo,
            'utama' => !empty($in['utama'])
        ];
    }
}
