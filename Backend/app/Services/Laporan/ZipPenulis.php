<?php

namespace App\Services\Laporan;

/**
 * Penulis berkas ZIP minimal di memori (dasar berkas .xlsx). Tanpa ekstensi ZipArchive: hanya fungsi inti PHP
 * (crc32, pack) dan, bila ada, gzdeflate untuk kompresi (kalau tidak ada, entri disimpan tanpa kompresi: tetap sah).
 * Nama entri harus ASCII. Cukup untuk berkas kecil-menengah (hasil dibangun penuh di memori).
 */
class ZipPenulis
{
    private string $data = '';
    private string $pusat = '';
    private int $jumlah = 0;
    private int $waktuDos;
    private int $tanggalDos;

    public function __construct(?int $stempel = null)
    {
        $t = getdate($stempel ?? time());
        $tahun = max(1980, (int)$t['year']);
        $this->waktuDos = ((int)$t['hours'] << 11) | ((int)$t['minutes'] << 5) | intdiv((int)$t['seconds'], 2);
        $this->tanggalDos = (($tahun - 1980) << 9) | ((int)$t['mon'] << 5) | (int)$t['mday'];
    }

    /** Tambah satu berkas dengan isi $isi. */
    public function tambah(string $nama, string $isi): void
    {
        $crc = crc32($isi);
        $ukuran = strlen($isi);
        $metode = 0;
        $padat = $isi;

        if ($ukuran > 64 && function_exists('gzdeflate')) {
            $kompres = gzdeflate($isi, 6);

            if ($kompres !== false && strlen($kompres) < $ukuran) {
                $metode = 8;
                $padat = $kompres;
            }
        }

        $offset = strlen($this->data);
        $panjangNama = strlen($nama);

        $this->data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $metode, $this->waktuDos, $this->tanggalDos, $crc, strlen($padat), $ukuran, $panjangNama, 0)
            . $nama . $padat;

        $this->pusat .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $metode, $this->waktuDos, $this->tanggalDos, $crc, strlen($padat), $ukuran, $panjangNama, 0, 0, 0, 0, 0, $offset)
            . $nama;

        $this->jumlah++;
    }

    /** Hasil akhir berkas ZIP (biner). */
    public function hasil(): string
    {
        return $this->data . $this->pusat
            . pack('VvvvvVVv', 0x06054b50, 0, 0, $this->jumlah, $this->jumlah, strlen($this->pusat), strlen($this->data), 0);
    }
}
