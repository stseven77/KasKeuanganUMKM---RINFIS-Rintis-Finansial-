<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Akses data tabel akun_pembayaran. Hanya SQL; aturan bisnis ada di Services/Keuangan/AkunPembayaranService.
 *
 * tambah() dipakai setup toko (akun awal). Metode lain dipakai halaman Keuangan > Akun Pembayaran.
 */
class AkunPembayaranRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @param string $utama 'iya' atau 'tidak' */
    public function tambah(
        int $tokoId,
        string $namaAkun,
        string $nomorRekening,
        string $namaPemilik,
        string $jenis,
        float $saldo,
        string $utama
    ): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO akun_pembayaran (toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$tokoId, $namaAkun, $nomorRekening, $namaPemilik, $jenis, $saldo, $utama]);
    }

    /** Semua akun milik toko: akun utama paling atas, lalu urut nama. */
    public function daftarByToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama, foto_qris
             FROM akun_pembayaran
             WHERE toko_id = :toko_id
             ORDER BY (utama = 'iya') DESC, nama_akun ASC, id ASC"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cari akun milik toko. $kunci = true memakai FOR UPDATE (harus di dalam transaksi). */
    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama, foto_qris
             FROM akun_pembayaran
             WHERE id = :id AND toko_id = :toko_id
             LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** Jumlah akun milik toko. */
    public function hitung(int $tokoId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM akun_pembayaran WHERE toko_id = :toko_id');
        $stmt->execute([':toko_id' => $tokoId]);

        return (int)$stmt->fetchColumn();
    }

    /** Apakah toko sudah punya akun bernama sama (tanpa membedakan huruf besar-kecil), selain $kecualiId. */
    public function namaAdaSelain(int $tokoId, string $nama, int $kecualiId = 0): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM akun_pembayaran
             WHERE toko_id = :toko_id AND nama_akun = :nama AND id <> :kecuali
             LIMIT 1'
        );
        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama, ':kecuali' => $kecualiId]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Tambah akun (bukan utama; jadikanUtama() yang menentukan akun utama).
     *
     * @param array $d toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, foto_qris
     */
    public function buat(array $d): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO akun_pembayaran (toko_id, nama_akun, nomor_rekening, nama_pemilik, jenis, saldo, utama, foto_qris)
             VALUES (:toko_id, :nama_akun, :nomor_rekening, :nama_pemilik, :jenis, :saldo, 'tidak', :foto_qris)"
        );
        $stmt->execute([
            ':toko_id' => $d['toko_id'],
            ':nama_akun' => $d['nama_akun'],
            ':nomor_rekening' => $d['nomor_rekening'],
            ':nama_pemilik' => $d['nama_pemilik'],
            ':jenis' => $d['jenis'],
            ':saldo' => $d['saldo'],
            ':foto_qris' => $d['foto_qris']
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Ubah data akun (status utama tidak diubah di sini, lihat jadikanUtama()).
     * $ubahFoto = true menimpa foto_qris dengan $foto (null = hapus foto); false = foto dibiarkan.
     *
     * @param array $d nama_akun, nomor_rekening, nama_pemilik, jenis, saldo
     */
    public function perbarui(int $id, int $tokoId, array $d, bool $ubahFoto = false, ?string $foto = null): void
    {
        $params = [
            ':nama_akun' => $d['nama_akun'],
            ':nomor_rekening' => $d['nomor_rekening'],
            ':nama_pemilik' => $d['nama_pemilik'],
            ':jenis' => $d['jenis'],
            ':saldo' => $d['saldo'],
            ':id' => $id,
            ':toko_id' => $tokoId
        ];
        $tambahan = '';

        if ($ubahFoto) {
            $tambahan = ', foto_qris = :foto_qris';
            $params[':foto_qris'] = $foto;
        }

        $stmt = $this->pdo->prepare(
            "UPDATE akun_pembayaran
             SET nama_akun = :nama_akun, nomor_rekening = :nomor_rekening, nama_pemilik = :nama_pemilik,
                 jenis = :jenis, saldo = :saldo{$tambahan}
             WHERE id = :id AND toko_id = :toko_id"
        );
        $stmt->execute($params);
    }

    /** Jadikan $id satu-satunya akun utama toko (akun lain otomatis menjadi 'tidak'), dalam satu pernyataan. */
    public function jadikanUtama(int $id, int $tokoId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE akun_pembayaran
             SET utama = CASE WHEN id = :id THEN 'iya' ELSE 'tidak' END
             WHERE toko_id = :toko_id"
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
    }

    /**
     * Geser saldo akun: saldo = saldo + $selisih (positif = uang masuk, negatif = uang keluar).
     * Dikerjakan database dalam satu pernyataan (bukan baca-lalu-tulis), jadi dua pembayaran yang
     * bersamaan tidak saling menimpa. Ini satu-satunya jalur saldo digeser oleh mutasi kas:
     * dipakai TransaksiRepository::tambahMutasi (pembayaran / pembatalan) dan MutasiKasService
     * (catat / ubah mutasi manual). Panggil di dalam transaksi database yang sama dengan
     * penulisan baris mutasi_kas-nya.
     *
     * @param string $selisih angka desimal berbentuk teks, mis. "450000.00" atau "-75000.50"
     */
    public function ubahSaldo(int $id, int $tokoId, string $selisih): void
    {
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $selisih)) {
            throw new \InvalidArgumentException('Selisih saldo tidak valid.');
        }

        if ((float)$selisih == 0.0) {
            return;
        }

        // CAST agar angka dihitung sebagai DECIMAL persis, bukan DOUBLE.
        $stmt = $this->pdo->prepare(
            'UPDATE akun_pembayaran
             SET saldo = saldo + CAST(:selisih AS DECIMAL(15,2))
             WHERE id = :id AND toko_id = :toko_id'
        );
        $stmt->execute([':selisih' => $selisih, ':id' => $id, ':toko_id' => $tokoId]);

        // Selisih bukan nol selalu mengubah saldo, jadi 0 baris berarti akunnya tidak ada di toko ini.
        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException('Akun pembayaran tidak ditemukan, saldo tidak dapat diperbarui.');
        }
    }

    public function hapus(int $id, int $tokoId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM akun_pembayaran WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
    }

    /** Berapa transaksi dan mutasi kas yang memakai akun ini (akun yang sudah dipakai tidak boleh dihapus). */
    public function jumlahDipakai(int $id): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM transaksi WHERE akun_pembayaran_id = :id_transaksi)
              + (SELECT COUNT(*) FROM mutasi_kas WHERE akun_pembayaran_id = :id_mutasi)'
        );
        $stmt->execute([':id_transaksi' => $id, ':id_mutasi' => $id]);

        return (int)$stmt->fetchColumn();
    }
}
