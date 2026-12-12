<?php

namespace App\Services\Laporan;

/**
 * Penulis PDF (A4 mendatar) untuk laporan toko, tanpa pustaka luar. Memakai font standar Helvetica / Helvetica-Bold
 * (tidak perlu disematkan) dengan pengodean WinAnsi; lebar huruf dari FontHelvetica untuk rata kanan, pembungkusan baris,
 * dan pemotongan teks panjang (berakhiran "...").
 *
 * Susunan dokumen: halaman Ringkasan (identitas laporan + ringkasan tiap topik), lalu "Ringkasan per Toko" (hanya laporan
 * semua cabang), lalu SATU TOPIK PER BAGIAN dengan halaman baru di setiap awal topik (Riwayat Stok, Riwayat Transaksi,
 * Mutasi Kas, Tagihan). Tabel panjang bersambung ke halaman berikutnya dengan baris judul kolom diulang. Setiap halaman
 * punya kepala (nama laporan + periode) dan kaki (dibuat oleh siapa, "Halaman n dari N").
 *
 * Bentuk $laporan: lihat LaporanService::susun().
 */
class PdfLaporan
{
    private const LEBAR = 841.89;
    private const TINGGI = 595.28;
    private const MARGIN = 28.0;
    private const ATAS = 60.0;
    private const BATAS_BAWAH = 42.0;

    /** @var string[] isi (content stream) tiap halaman */
    private array $halaman = [];
    private string $isi = '';
    private float $y = 0.0;
    private array $laporan = [];

    /** Bangun PDF; mengembalikan isi biner. */
    public function bangun(array $laporan): string
    {
        $this->laporan = $laporan;
        $this->halaman = [];
        $this->isi = '';

        $this->halamanBaru();
        $this->sampul();

        if (!empty($laporan['per_toko'])) {
            $this->halamanBaru();
            $this->judulBagian($laporan['per_toko']);
            $this->tabel($laporan['per_toko']);
        }

        foreach ($laporan['bagian'] as $b) {
            $this->halamanBaru();
            $this->judulBagian($b);
            $this->tabel($b);
        }

        return $this->rakit();
    }

    /* ================================================================
       HALAMAN
       ================================================================ */

    /** Tutup halaman berjalan (bila ada isinya), mulai halaman baru, gambar kepala. */
    private function halamanBaru(): void
    {
        if ($this->isi !== '') {
            $this->halaman[] = $this->isi;
        }

        $this->isi = '';
        $periode = 'Periode ' . FormatLaporan::tanggalPanjang($this->laporan['dari']) . ' - ' . FormatLaporan::tanggalPanjang($this->laporan['sampai']);
        $kanan = self::LEBAR - self::MARGIN;

        $this->teks(self::MARGIN, 30, 'Rinfis POS', 12, true, [0.31, 0.275, 0.898]);
        $this->teks(self::MARGIN, 43, 'Laporan ' . $this->laporan['toko_label'], 8, false, [0.39, 0.45, 0.55], 'l', 420);
        $this->teks($kanan, 30, $periode, 8.5, true, [0.2, 0.25, 0.33], 'r');
        $this->teks($kanan, 43, 'Dibuat ' . FormatLaporan::tanggalWaktu($this->laporan['dibuat']), 8, false, [0.39, 0.45, 0.55], 'r');
        $this->garis(self::MARGIN, 50, $kanan, 50, [0.8, 0.84, 0.89], 0.8);
        $this->y = self::ATAS;
    }

    /** Halaman Ringkasan: identitas laporan dan tabel ringkasan tiap topik. */
    private function sampul(): void
    {
        $l = $this->laporan;
        $this->teks(self::MARGIN, $this->y + 20, 'Laporan ' . $l['toko_label'], 20, true, [0.19, 0.18, 0.51], 'l', self::LEBAR - 2 * self::MARGIN);
        $this->y += 34;

        $info = [
            ['Toko', $l['toko_label']],
            ['Periode', FormatLaporan::tanggalPanjang($l['dari']) . ' s/d ' . FormatLaporan::tanggalPanjang($l['sampai'])],
            ['Dibuat', FormatLaporan::tanggalWaktu($l['dibuat']) . ' (jam server)'],
            ['Oleh', $l['oleh']]
        ];

        foreach ($info as $r) {
            $this->teks(self::MARGIN, $this->y + 10, $r[0], 9.5, true, [0.2, 0.25, 0.33]);
            $this->teks(self::MARGIN + 60, $this->y + 10, $r[1], 9.5, false, [0.1, 0.13, 0.2], 'l', 600);
            $this->y += 15;
        }

        $this->y += 12;

        $baris = [];

        foreach ($l['bagian'] as $b) {
            $ringkas = [];

            foreach ($b['ringkas'] as $r) {
                $ringkas[] = $r[0] . ': ' . $r[1];
            }

            if (!empty($b['terpotong'])) {
                $ringkas[] = 'hanya ' . number_format(count($b['baris']), 0, ',', '.') . ' baris pertama dimuat';
            }

            $baris[] = [$b['judul'], (int)$b['total_baris'], implode('   |   ', $ringkas)];
        }

        $this->tabel([
            'judul' => 'Ringkasan Topik',
            'kolom' => [
                ['judul' => 'Topik', 'tipe' => 'teks', 'lebar' => 30, 'rata' => 'l'],
                ['judul' => 'Jumlah Baris', 'tipe' => 'angka', 'lebar' => 14, 'rata' => 'c'],
                ['judul' => 'Ringkasan', 'tipe' => 'teks', 'lebar' => 90, 'rata' => 'l'],
            ],
            'baris' => $baris,
            'terpotong' => false,
            'total_baris' => count($baris)
        ]);

        $this->y += 14;
        $this->teks(self::MARGIN, $this->y + 8, 'Setiap topik dimulai di halaman baru. Untuk data lengkap yang bisa disaring dan dijumlahkan, gunakan unduhan Excel.', 8, false, [0.39, 0.45, 0.55], 'l', self::LEBAR - 2 * self::MARGIN);
    }

    /** Judul topik, keterangan, ringkasan angka, dan catatan bila datanya terpotong. */
    private function judulBagian(array $b): void
    {
        $lebar = self::LEBAR - 2 * self::MARGIN;
        $this->teks(self::MARGIN, $this->y + 16, $b['judul'], 16, true, [0.19, 0.18, 0.51], 'l', $lebar);
        $this->y += 24;

        $ket = trim((string)($b['keterangan'] ?? ''));

        if ($ket !== '') {
            foreach ($this->bungkus($this->ke1252($ket), $lebar, 8.5, false, 2) as $baris) {
                $this->tulisMentah(self::MARGIN, $this->y + 8, $baris, 8.5, false, [0.39, 0.45, 0.55]);
                $this->y += 11;
            }
        }

        $ringkas = [];

        foreach ($b['ringkas'] ?? [] as $r) {
            $ringkas[] = $r[0] . ': ' . $r[1];
        }

        if ($ringkas) {
            foreach ($this->bungkus($this->ke1252(implode('   |   ', $ringkas)), $lebar, 9, true, 3) as $baris) {
                $this->tulisMentah(self::MARGIN, $this->y + 9, $baris, 9, true, [0.12, 0.16, 0.22]);
                $this->y += 12;
            }
        }

        if (!empty($b['terpotong'])) {
            $catatan = 'CATATAN: hanya ' . number_format(count($b['baris']), 0, ',', '.') . ' dari ' . number_format((int)$b['total_baris'], 0, ',', '.')
                . ' baris yang dimuat. Persempit periode untuk melihat semuanya.';
            $this->teks(self::MARGIN, $this->y + 9, $catatan, 8.5, true, [0.72, 0.11, 0.11], 'l', $lebar);
            $this->y += 12;
        }

        $this->y += 6;
    }

    /* ================================================================
       TABEL
       ================================================================ */

    /** Tabel dengan baris judul berulang, baris selang-seling, dan baris Total untuk kolom bertanda jumlahkan. */
    private function tabel(array $b): void
    {
        $kolom = $b['kolom'];
        $jumlah = count($kolom);
        $ukuran = $jumlah >= 11 ? 6.8 : ($jumlah >= 9 ? 7.3 : 7.8);
        $padX = 3.5;
        $padY = 3.0;
        $tinggiBaris = $ukuran * 1.22;
        $tersedia = self::LEBAR - 2 * self::MARGIN;

        $bobot = 0.0;

        foreach ($kolom as $k) {
            $bobot += max(1.0, (float)$k['lebar']);
        }

        $lebarKolom = [];
        $x = [];
        $kiri = self::MARGIN;

        foreach ($kolom as $i => $k) {
            $lebarKolom[$i] = $tersedia * max(1.0, (float)$k['lebar']) / $bobot;
            $x[$i] = $kiri;
            $kiri += $lebarKolom[$i];
        }

        // Baris judul kolom: paling banyak 2 baris per sel.
        $kepala = [];
        $barisKepala = 1;

        foreach ($kolom as $i => $k) {
            $kepala[$i] = $this->bungkus($this->ke1252((string)$k['judul']), $lebarKolom[$i] - 2 * $padX, $ukuran, true, 2);
            $barisKepala = max($barisKepala, count($kepala[$i]));
        }

        $tinggiKepala = $barisKepala * $tinggiBaris + 2 * $padY;
        $batas = self::TINGGI - self::BATAS_BAWAH;

        $gambarKepala = function () use ($kolom, $x, $lebarKolom, $kepala, $tinggiKepala, $tinggiBaris, $ukuran, $padX, $padY): void {
            $this->kotak(self::MARGIN, $this->y, array_sum($lebarKolom), $tinggiKepala, [0.31, 0.275, 0.898]);

            foreach ($kolom as $i => $k) {
                foreach ($kepala[$i] as $n => $baris) {
                    $dasar = $this->y + $padY + $ukuran * 0.8 + $n * $tinggiBaris;
                    $this->tulisSel($x[$i], $lebarKolom[$i], $padX, $dasar, $baris, $ukuran, true, [1, 1, 1], $k['rata'] === 'r' ? 'r' : ($k['rata'] === 'c' ? 'c' : 'l'));
                }
            }

            $this->y += $tinggiKepala;
        };

        if ($this->y + $tinggiKepala + $tinggiBaris * 2 + 2 * $padY > $batas) {
            $this->halamanBaru();
        }

        $gambarKepala();

        if (!$b['baris']) {
            $this->kotak(self::MARGIN, $this->y, array_sum($lebarKolom), 26, [0.97, 0.98, 0.99]);
            $this->teks(self::MARGIN + array_sum($lebarKolom) / 2, $this->y + 16, 'Tidak ada data pada periode ini.', 9, false, [0.39, 0.45, 0.55], 'c');
            $this->y += 26;

            return;
        }

        $jumlahTotal = [];

        foreach ($b['baris'] as $no => $r) {
            $sel = [];
            $maks = 1;

            foreach ($kolom as $i => $k) {
                $teks = $this->ke1252(FormatLaporan::sel($r[$i] ?? null, (string)$k['tipe']));
                $baris = $this->bungkus($teks, $lebarKolom[$i] - 2 * $padX, $ukuran, false, $k['tipe'] === 'teks' ? 3 : 1);
                $sel[$i] = $baris;
                $maks = max($maks, count($baris));

                if (!empty($k['jumlahkan'])) {
                    $jumlahTotal[$i] = ($jumlahTotal[$i] ?? 0.0) + (float)($r[$i] ?? 0);
                }
            }

            $tinggi = $maks * $tinggiBaris + 2 * $padY;

            if ($this->y + $tinggi > $batas) {
                $this->halamanBaru();
                $this->teks(self::MARGIN, $this->y + 10, $b['judul'] . ' (lanjutan)', 10, true, [0.19, 0.18, 0.51]);
                $this->y += 18;
                $gambarKepala();
            }

            if ($no % 2 === 1) {
                $this->kotak(self::MARGIN, $this->y, array_sum($lebarKolom), $tinggi, [0.965, 0.972, 0.985]);
            }

            foreach ($kolom as $i => $k) {
                foreach ($sel[$i] as $n => $baris) {
                    $dasar = $this->y + $padY + $ukuran * 0.8 + $n * $tinggiBaris;
                    $this->tulisSel($x[$i], $lebarKolom[$i], $padX, $dasar, $baris, $ukuran, false, [0.1, 0.13, 0.2], $k['rata'] === 'r' ? 'r' : ($k['rata'] === 'c' ? 'c' : 'l'));
                }
            }

            $this->y += $tinggi;
            $this->garis(self::MARGIN, $this->y, self::MARGIN + array_sum($lebarKolom), $this->y, [0.87, 0.89, 0.93], 0.4);
        }

        if ($jumlahTotal) {
            $tinggi = $tinggiBaris + 2 * $padY;

            if ($this->y + $tinggi > $batas) {
                $this->halamanBaru();
            }

            $this->kotak(self::MARGIN, $this->y, array_sum($lebarKolom), $tinggi, [0.933, 0.949, 1.0]);
            $this->garis(self::MARGIN, $this->y, self::MARGIN + array_sum($lebarKolom), $this->y, [0.31, 0.275, 0.898], 1.0);

            foreach ($kolom as $i => $k) {
                $dasar = $this->y + $padY + $ukuran * 0.8;

                if ($i === 0) {
                    $this->tulisSel($x[$i], $lebarKolom[$i], $padX, $dasar, 'Total', $ukuran, true, [0.12, 0.16, 0.22], 'l');
                } elseif (isset($jumlahTotal[$i])) {
                    $teks = $this->ke1252(FormatLaporan::sel($jumlahTotal[$i], (string)$k['tipe']));
                    $this->tulisSel($x[$i], $lebarKolom[$i], $padX, $dasar, $teks, $ukuran, true, [0.12, 0.16, 0.22], 'r');
                }
            }

            $this->y += $tinggi;
        }
    }

    /** Tulis satu baris (sudah CP1252) di dalam sel: rata kiri / kanan / tengah. */
    private function tulisSel(float $x, float $lebar, float $padX, float $dasar, string $teks, float $ukuran, bool $tebal, array $warna, string $rata): void
    {
        $w = $this->lebarTeks($teks, $ukuran, $tebal);

        if ($rata === 'r') {
            $posisi = $x + $lebar - $padX - $w;
        } elseif ($rata === 'c') {
            $posisi = $x + ($lebar - $w) / 2;
        } else {
            $posisi = $x + $padX;
        }

        $this->tulisMentah($posisi, $dasar, $teks, $ukuran, $tebal, $warna);
    }

    /* ================================================================
       PRIMITIF GAMBAR (koordinat: y dihitung dari ATAS halaman)
       ================================================================ */

    /**
     * Teks UTF-8 pada garis dasar $dasar. $rata: l = mulai di $x, r = berakhir di $x, c = berpusat di $x.
     * $lebarMaks > 0 memotong teks panjang dengan "...".
     */
    private function teks(float $x, float $dasar, string $utf8, float $ukuran, bool $tebal, array $warna, string $rata = 'l', float $lebarMaks = 0.0): void
    {
        $t = $this->ke1252($utf8);

        if ($lebarMaks > 0) {
            $t = $this->potong($t, $lebarMaks, $ukuran, $tebal);
        }

        $w = $this->lebarTeks($t, $ukuran, $tebal);
        $posisi = $rata === 'r' ? $x - $w : ($rata === 'c' ? $x - $w / 2 : $x);
        $this->tulisMentah($posisi, $dasar, $t, $ukuran, $tebal, $warna);
    }

    /** Teks CP1252 (sudah dipotong / dibungkus pemanggil) pada koordinat pasti. */
    private function tulisMentah(float $x, float $dasar, string $t, float $ukuran, bool $tebal, array $warna): void
    {
        if ($t === '') {
            return;
        }

        $this->isi .= sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $warna[0], $warna[1], $warna[2], $tebal ? 'F2' : 'F1', $ukuran, $x, self::TINGGI - $dasar, $this->escPdf($t)) . "\n";
    }

    private function kotak(float $x, float $atas, float $lebar, float $tinggi, array $warna): void
    {
        $this->isi .= sprintf('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $warna[0], $warna[1], $warna[2], $x, self::TINGGI - $atas - $tinggi, $lebar, $tinggi) . "\n";
    }

    private function garis(float $x1, float $y1, float $x2, float $y2, array $warna, float $tebal): void
    {
        $this->isi .= sprintf('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $warna[0], $warna[1], $warna[2], $tebal, $x1, self::TINGGI - $y1, $x2, self::TINGGI - $y2) . "\n";
    }

    /* ================================================================
       TEKS: pengodean, ukuran, pembungkusan
       ================================================================ */

    /** UTF-8 -> CP1252 (WinAnsi); karakter di luar CP1252 menjadi "?"; karakter kontrol menjadi spasi. */
    private function ke1252(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s) ?? '';

        if (function_exists('mb_convert_encoding')) {
            return (string)mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }

        if (function_exists('iconv')) {
            $o = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);

            if ($o !== false) {
                return $o;
            }
        }

        return preg_replace('/[^\x20-\x7E]/', '?', $s) ?? '';
    }

    private function escPdf(string $t): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t);
    }

    /** Lebar teks CP1252 dalam poin. */
    private function lebarTeks(string $t, float $ukuran, bool $tebal): float
    {
        $tabel = $tebal ? FontHelvetica::TEBAL : FontHelvetica::BIASA;
        $total = 0;
        $n = strlen($t);

        for ($i = 0; $i < $n; $i++) {
            $total += $tabel[ord($t[$i])];
        }

        return $total * $ukuran / 1000.0;
    }

    /** Potong $t agar muat dalam $lebarMaks; bila terpotong diakhiri elipsis (kode 0x85). */
    private function potong(string $t, float $lebarMaks, float $ukuran, bool $tebal): string
    {
        if ($this->lebarTeks($t, $ukuran, $tebal) <= $lebarMaks) {
            return $t;
        }

        while ($t !== '' && $this->lebarTeks($t . "\x85", $ukuran, $tebal) > $lebarMaks) {
            $t = substr($t, 0, -1);
        }

        return rtrim($t) . "\x85";
    }

    /**
     * Bungkus teks CP1252 menjadi baris-baris selebar $lebarMaks. Kata yang lebih panjang dari lebar dipecah per huruf.
     * Bila melebihi $maksBaris, baris terakhir dipotong dengan elipsis.
     *
     * @return string[] minimal satu elemen (bisa string kosong)
     */
    private function bungkus(string $t, float $lebarMaks, float $ukuran, bool $tebal, int $maksBaris): array
    {
        $t = trim($t);

        if ($t === '') {
            return [''];
        }

        $baris = [];
        $kini = '';

        foreach (preg_split('/ +/', $t) ?: [] as $kata) {
            $uji = $kini === '' ? $kata : $kini . ' ' . $kata;

            if ($this->lebarTeks($uji, $ukuran, $tebal) <= $lebarMaks) {
                $kini = $uji;
                continue;
            }

            if ($kini !== '') {
                $baris[] = $kini;
                $kini = '';
            }

            while ($this->lebarTeks($kata, $ukuran, $tebal) > $lebarMaks && strlen($kata) > 1) {
                $n = strlen($kata) - 1;

                while ($n > 1 && $this->lebarTeks(substr($kata, 0, $n), $ukuran, $tebal) > $lebarMaks) {
                    $n--;
                }

                $baris[] = substr($kata, 0, $n);
                $kata = substr($kata, $n);
            }

            $kini = $kata;
        }

        if ($kini !== '') {
            $baris[] = $kini;
        }

        if (count($baris) > $maksBaris) {
            $baris = array_slice($baris, 0, $maksBaris);
            $baris[$maksBaris - 1] = $this->potong($baris[$maksBaris - 1] . "\x85", $lebarMaks, $ukuran, $tebal);
        }

        return $baris;
    }

    /* ================================================================
       PERAKITAN BERKAS PDF
       ================================================================ */

    private function rakit(): string
    {
        if ($this->isi !== '') {
            $this->halaman[] = $this->isi;
            $this->isi = '';
        }

        $total = count($this->halaman);
        $kanan = self::LEBAR - self::MARGIN;
        $kaki = 'Dibuat oleh ' . $this->laporan['oleh'] . '  |  ' . FormatLaporan::tanggalWaktu($this->laporan['dibuat']);

        foreach ($this->halaman as $i => $isi) {
            $this->isi = '';
            $this->garis(self::MARGIN, self::TINGGI - 34, $kanan, self::TINGGI - 34, [0.8, 0.84, 0.89], 0.6);
            $this->teks(self::MARGIN, self::TINGGI - 22, $kaki, 7.5, false, [0.39, 0.45, 0.55], 'l', 560);
            $this->teks($kanan, self::TINGGI - 22, 'Halaman ' . ($i + 1) . ' dari ' . $total, 7.5, true, [0.39, 0.45, 0.55], 'r');
            $this->halaman[$i] = $isi . $this->isi;
        }

        $this->isi = '';
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $anak = '';

        for ($i = 0; $i < $total; $i++) {
            $anak .= (6 + 2 * $i) . ' 0 R ';
        }

        $obj[2] = '<< /Type /Pages /Kids [ ' . $anak . '] /Count ' . $total . ' >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $judul = $this->escPdf($this->ke1252('Laporan ' . $this->laporan['toko_label']));
        $obj[5] = '<< /Title (' . $judul . ') /Producer (Rinfis POS) /CreationDate (D:' . gmdate('YmdHis') . 'Z) >>';

        foreach ($this->halaman as $i => $isi) {
            $data = $isi;
            $filter = '';

            if (function_exists('gzcompress')) {
                $z = gzcompress($isi, 6);

                if ($z !== false) {
                    $data = $z;
                    $filter = ' /Filter /FlateDecode';
                }
            }

            $obj[6 + 2 * $i] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::LEBAR, self::TINGGI, 7 + 2 * $i);
            $obj[7 + 2 * $i] = '<< /Length ' . strlen($data) . $filter . " >>\nstream\n" . $data . "\nendstream";
        }

        $keluar = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offset = [];

        foreach ($obj as $no => $badan) {
            $offset[$no] = strlen($keluar);
            $keluar .= $no . " 0 obj\n" . $badan . "\nendobj\n";
        }

        $jumlahObjek = count($obj) + 1;
        $mulaiXref = strlen($keluar);
        $keluar .= "xref\n0 " . $jumlahObjek . "\n0000000000 65535 f \n";

        for ($no = 1; $no < $jumlahObjek; $no++) {
            $keluar .= sprintf("%010d 00000 n \n", $offset[$no]);
        }

        $keluar .= "trailer\n<< /Size " . $jumlahObjek . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $mulaiXref . "\n%%EOF\n";

        return $keluar;
    }
}
