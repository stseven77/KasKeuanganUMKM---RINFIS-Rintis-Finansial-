<?php

namespace App\Services\Laporan;

/**
 * Penulis berkas Excel (.xlsx) untuk laporan toko, tanpa pustaka luar (hanya ZipPenulis). Satu tab per topik.
 *
 * Susunan tab: "Ringkasan" (identitas laporan + ringkasan tiap topik), lalu "Per Toko" (hanya laporan semua cabang),
 * lalu satu tab untuk tiap topik yang dipilih (Riwayat Stok, Riwayat Transaksi, Mutasi Kas, Tagihan). Setiap tab topik:
 * judul, periode, baris judul kolom berwarna (beku saat menggulir + diulang saat dicetak), filter otomatis, angka dan
 * tanggal asli Excel (bisa diurutkan / dijumlahkan, bukan teks), dan baris Total berumus untuk kolom bertanda jumlahkan.
 *
 * Bentuk $laporan: lihat LaporanService::susun().
 * Teks ditulis sebagai inline string (tanpa sharedStrings), nilai berawalan "=" tetap teks (tidak dihitung sebagai rumus).
 */
class XlsxLaporan
{
    // Indeks gaya (cellXfs) di styles.xml di bawah.
    private const G_JUDUL = 1;
    private const G_SUB = 2;
    private const G_KEPALA = 3;
    private const G_TEKS = 4;
    private const G_UANG = 5;
    private const G_DESIMAL = 6;
    private const G_TGLWAKTU = 7;
    private const G_TGL = 8;
    private const G_LABEL = 9;
    private const G_TOTAL_TEKS = 10;
    private const G_TOTAL_UANG = 11;
    private const G_TOTAL_DESIMAL = 12;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @var array<int, array{nama: string, xml: string, judulBaris: ?int}> */
    private array $lembar = [];

    /** Bangun berkas .xlsx; mengembalikan isi biner. */
    public function bangun(array $laporan): string
    {
        $this->lembar = [];
        $this->tambahRingkasan($laporan);

        if (!empty($laporan['per_toko'])) {
            $this->tambahTabel($laporan['per_toko'], $laporan, 'Per Toko');
        }

        foreach ($laporan['bagian'] as $b) {
            $this->tambahTabel($b, $laporan, (string)$b['nama_sheet']);
        }

        $zip = new ZipPenulis();
        $zip->tambah('[Content_Types].xml', $this->tipeKonten());
        $zip->tambah('_rels/.rels', $this->relasiPaket());
        $zip->tambah('xl/workbook.xml', $this->buku());
        $zip->tambah('xl/_rels/workbook.xml.rels', $this->relasiBuku());
        $zip->tambah('xl/styles.xml', $this->gaya());

        foreach ($this->lembar as $i => $l) {
            $zip->tambah('xl/worksheets/sheet' . ($i + 1) . '.xml', $l['xml']);
        }

        return $zip->hasil();
    }

    /* ================================================================
       LEMBAR
       ================================================================ */

    private function tambahRingkasan(array $laporan): void
    {
        $baris = [];
        $baris[] = ['ht' => 24, 'sel' => [[0, 'Laporan ' . $laporan['toko_label'], self::G_JUDUL]]];
        $baris[] = ['sel' => []];
        $baris[] = ['sel' => [[0, 'Toko', self::G_LABEL], [1, $laporan['toko_label'], 0]]];
        $baris[] = ['sel' => [[0, 'Periode', self::G_LABEL], [1, FormatLaporan::tanggalPanjang($laporan['dari']) . ' s/d ' . FormatLaporan::tanggalPanjang($laporan['sampai']), 0]]];
        $baris[] = ['sel' => [[0, 'Dibuat', self::G_LABEL], [1, FormatLaporan::tanggalWaktu($laporan['dibuat']), 0]]];
        $baris[] = ['sel' => [[0, 'Oleh', self::G_LABEL], [1, $laporan['oleh'], 0]]];
        $baris[] = ['sel' => []];
        $baris[] = ['sel' => [[0, 'Topik', self::G_KEPALA], [1, 'Jumlah Baris', self::G_KEPALA], [2, 'Ringkasan', self::G_KEPALA]]];

        foreach ($laporan['bagian'] as $b) {
            $ringkas = [];

            foreach ($b['ringkas'] as $r) {
                $ringkas[] = $r[0] . ': ' . $r[1];
            }

            if (!empty($b['terpotong'])) {
                $ringkas[] = 'Hanya ' . number_format(count($b['baris']), 0, ',', '.') . ' baris pertama yang dimuat';
            }

            $baris[] = ['sel' => [
                [0, $b['judul'], self::G_TEKS],
                [1, (int)$b['total_baris'], self::G_UANG],
                [2, implode('   |   ', $ringkas), self::G_TEKS]
            ]];
        }

        $baris[] = ['sel' => []];
        $baris[] = ['sel' => [[0, 'Dokumen dibuat otomatis oleh Rinfis POS. Waktu mengikuti jam server.', self::G_SUB]]];

        $xml = $this->bungkusLembar($this->barisXml($baris, 1), [34, 16, 90], null, null, true, null);
        $this->lembar[] = ['nama' => 'Ringkasan', 'xml' => $xml, 'judulBaris' => null];
    }

    /** Satu tab untuk satu tabel (topik atau ringkasan per toko). */
    private function tambahTabel(array $b, array $laporan, string $namaLembar): void
    {
        $kolom = $b['kolom'];
        $jumlahKolom = count($kolom);
        $baris = [];

        $baris[] = ['ht' => 24, 'sel' => [[0, $b['judul'], self::G_JUDUL]]];
        $baris[] = ['sel' => [[0, 'Toko: ' . $laporan['toko_label'] . '   |   Periode: ' . FormatLaporan::tanggalPanjang($laporan['dari']) . ' s/d ' . FormatLaporan::tanggalPanjang($laporan['sampai']), self::G_SUB]]];

        $catatan = (string)($b['keterangan'] ?? '');

        if (!empty($b['terpotong'])) {
            $catatan .= ($catatan !== '' ? ' ' : '') . 'CATATAN: hanya ' . number_format(count($b['baris']), 0, ',', '.')
                . ' dari ' . number_format((int)$b['total_baris'], 0, ',', '.') . ' baris yang dimuat. Persempit periode untuk melihat semuanya.';
        }

        $baris[] = ['sel' => $catatan !== '' ? [[0, $catatan, self::G_SUB]] : []];

        $kepala = [];

        foreach ($kolom as $i => $k) {
            $kepala[] = [$i, $k['judul'], self::G_KEPALA];
        }

        $baris[] = ['ht' => 30, 'sel' => $kepala];
        $barisKepala = 4;

        if (!$b['baris']) {
            $baris[] = ['sel' => [[0, 'Tidak ada data pada periode ini.', self::G_SUB]]];
        }

        foreach ($b['baris'] as $r) {
            $sel = [];

            foreach ($kolom as $i => $k) {
                $sel[] = $this->selData($i, $r[$i] ?? null, (string)$k['tipe']);
            }

            $baris[] = ['sel' => $sel];
        }

        $terakhirData = $barisKepala + count($b['baris']);
        $adaJumlah = false;

        foreach ($kolom as $k) {
            if (!empty($k['jumlahkan'])) {
                $adaJumlah = true;
            }
        }

        if ($adaJumlah && $b['baris']) {
            $sel = [];

            foreach ($kolom as $i => $k) {
                if ($i === 0) {
                    $sel[] = [0, 'Total', self::G_TOTAL_TEKS];
                } elseif (!empty($k['jumlahkan'])) {
                    $huruf = self::huruf($i);
                    $jumlah = 0.0;

                    foreach ($b['baris'] as $r) {
                        $jumlah += (float)($r[$i] ?? 0);
                    }

                    $sel[] = [$i, $jumlah, $k['tipe'] === 'angka' ? self::G_TOTAL_DESIMAL : self::G_TOTAL_UANG,
                        'SUM(' . $huruf . ($barisKepala + 1) . ':' . $huruf . $terakhirData . ')'];
                } else {
                    $sel[] = [$i, '', self::G_TOTAL_TEKS];
                }
            }

            $baris[] = ['sel' => $sel];
        }

        $lebar = [];

        foreach ($kolom as $k) {
            $lebar[] = (float)$k['lebar'];
        }

        $filter = $b['baris'] ? 'A' . $barisKepala . ':' . self::huruf($jumlahKolom - 1) . $terakhirData : null;
        $xml = $this->bungkusLembar($this->barisXml($baris, 1), $lebar, $filter, $barisKepala, false, $jumlahKolom);
        $this->lembar[] = ['nama' => $namaLembar, 'xml' => $xml, 'judulBaris' => $barisKepala];
    }

    /** Sel data menurut tipe kolom: [indeksKolom, nilai, gaya]. */
    private function selData(int $i, $nilai, string $tipe): array
    {
        if ($nilai === null || $nilai === '') {
            return [$i, '', self::G_TEKS];
        }

        switch ($tipe) {
            case 'uang':
                return [$i, (float)$nilai, self::G_UANG];
            case 'angka':
                $n = (float)$nilai;

                return [$i, $n, abs($n - round($n)) < 0.0000001 ? self::G_UANG : self::G_DESIMAL];
            case 'tanggalwaktu':
                $s = FormatLaporan::serialExcel((string)$nilai);

                return $s === null ? [$i, (string)$nilai, self::G_TEKS] : [$i, $s, self::G_TGLWAKTU];
            case 'tanggal':
                $s = FormatLaporan::serialExcel((string)$nilai);

                return $s === null ? [$i, (string)$nilai, self::G_TEKS] : [$i, floor($s), self::G_TGL];
            default:
                return [$i, (string)$nilai, self::G_TEKS];
        }
    }

    /* ================================================================
       XML
       ================================================================ */

    /**
     * Baris -> XML sheetData isi. $baris[n] = ['sel' => [[kolom, nilai, gaya, (rumus)]...], 'ht' => tinggi?].
     * Nomor baris dimulai dari $mulai.
     */
    private function barisXml(array $baris, int $mulai): string
    {
        $xml = '';

        foreach ($baris as $n => $b) {
            $nomor = $mulai + $n;
            $xml .= '<row r="' . $nomor . '"' . (isset($b['ht']) ? ' ht="' . (int)$b['ht'] . '" customHeight="1"' : '') . '>';

            foreach ($b['sel'] as $s) {
                $xml .= $this->selXml((int)$s[0], $nomor, $s[1], (int)$s[2], $s[3] ?? null);
            }

            $xml .= '</row>';
        }

        return $xml;
    }

    private function selXml(int $kolom, int $baris, $nilai, int $gaya, ?string $rumus): string
    {
        $ref = self::huruf($kolom) . $baris;
        $g = $gaya > 0 ? ' s="' . $gaya . '"' : '';

        if ($rumus !== null) {
            return '<c r="' . $ref . '"' . $g . '><f>' . $this->esc($rumus) . '</f><v>' . self::angkaXml((float)$nilai) . '</v></c>';
        }

        if (is_int($nilai) || is_float($nilai)) {
            return '<c r="' . $ref . '"' . $g . '><v>' . self::angkaXml((float)$nilai) . '</v></c>';
        }

        $teks = (string)$nilai;

        if ($teks === '') {
            return '<c r="' . $ref . '"' . $g . '/>';
        }

        if (strlen($teks) > 32000) {
            $teks = substr($teks, 0, 32000);
        }

        return '<c r="' . $ref . '"' . $g . ' t="inlineStr"><is><t xml:space="preserve">' . $this->esc($teks) . '</t></is></c>';
    }

    private function bungkusLembar(string $dataBaris, array $lebar, ?string $filter, ?int $barisKepala, bool $pertama, ?int $jumlahKolom): string
    {
        $cols = '';

        foreach ($lebar as $i => $w) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . self::angkaXml(max(4.0, $w)) . '" customWidth="1"/>';
        }

        $tampilan = '<sheetView workbookViewId="0" showGridLines="0"' . ($pertama ? ' tabSelected="1"' : '') . '>';

        if ($barisKepala !== null) {
            $tampilan .= '<pane ySplit="' . $barisKepala . '" topLeftCell="A' . ($barisKepala + 1) . '" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A' . ($barisKepala + 1) . '" sqref="A' . ($barisKepala + 1) . '"/>';
        }

        $tampilan .= '</sheetView>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="' . self::NS . '" xmlns:r="' . self::NS_R . '">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews>' . $tampilan . '</sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $dataBaris . '</sheetData>'
            . ($filter !== null ? '<autoFilter ref="' . $filter . '"/>' : '')
            . '<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;L&amp;A&amp;RHalaman &amp;P dari &amp;N</oddFooter></headerFooter>'
            . '</worksheet>';
    }

    private function tipeKonten(): string
    {
        $o = '';

        foreach ($this->lembar as $i => $l) {
            $o .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $o
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relasiPaket(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buku(): string
    {
        $sheets = '';
        $nama = '';
        $dipakai = [];

        foreach ($this->lembar as $i => $l) {
            $n = $this->namaLembar($l['nama'], $dipakai);
            $dipakai[] = strtolower($n);
            $sheets .= '<sheet name="' . $this->esc($n) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';

            if ($l['judulBaris'] !== null) {
                $nama .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">\'' . $this->esc(str_replace("'", "''", $n)) . '\'!$' . $l['judulBaris'] . ':$' . $l['judulBaris'] . '</definedName>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="' . self::NS . '" xmlns:r="' . self::NS_R . '">'
            . '<bookViews><workbookView activeTab="0"/></bookViews>'
            . '<sheets>' . $sheets . '</sheets>'
            . ($nama !== '' ? '<definedNames>' . $nama . '</definedNames>' : '')
            . '<calcPr calcId="191029" fullCalcOnLoad="1"/>'
            . '</workbook>';
    }

    private function relasiBuku(): string
    {
        $r = '';

        foreach ($this->lembar as $i => $l) {
            $r .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        }

        $r .= '<Relationship Id="rId' . (count($this->lembar) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $r . '</Relationships>';
    }

    /** Gaya sel; urutan cellXfs HARUS sama dengan konstanta G_* di atas. */
    private function gaya(): string
    {
        $tepi = '<left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/>';
        $tepiTotal = '<left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="medium"><color rgb="FF4F46E5"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/>';

        $xf = static function (int $fmt, int $font, int $fill, int $border, string $align = ''): string {
            return '<xf numFmtId="' . $fmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
                . ($fmt ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '')
                . ($border ? ' applyBorder="1"' : '') . ($align !== '' ? ' applyAlignment="1">' . $align . '</xf>' : '/>');
        };

        $atas = '<alignment vertical="top" wrapText="1"/>';
        $tengah = '<alignment horizontal="center" vertical="top"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="' . self::NS . '">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy\ hh:mm"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy"/></numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="15"/><color rgb="FF312E81"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>' . $tepi . '</border>'
            . '<border>' . $tepiTotal . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="13">'
            . $xf(0, 0, 0, 0)                                                                   // 0 default
            . $xf(0, 2, 0, 0)                                                                   // 1 judul
            . $xf(0, 4, 0, 0)                                                                   // 2 sub / catatan
            . $xf(0, 3, 2, 1, '<alignment horizontal="center" vertical="center" wrapText="1"/>') // 3 kepala
            . $xf(0, 0, 0, 1, $atas)                                                            // 4 teks
            . $xf(3, 0, 0, 1, '<alignment vertical="top"/>')                                    // 5 uang / bulat  #,##0
            . $xf(4, 0, 0, 1, '<alignment vertical="top"/>')                                    // 6 desimal       #,##0.00
            . $xf(164, 0, 0, 1, $tengah)                                                        // 7 tanggal + jam
            . $xf(165, 0, 0, 1, $tengah)                                                        // 8 tanggal
            . $xf(0, 1, 0, 0)                                                                   // 9 label tebal
            . $xf(0, 1, 3, 2)                                                                   // 10 total (teks)
            . $xf(3, 1, 3, 2)                                                                   // 11 total uang
            . $xf(4, 1, 3, 2)                                                                   // 12 total desimal
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /* ================================================================
       ALAT
       ================================================================ */

    /** Indeks kolom 0-based -> huruf kolom Excel (0 -> A, 25 -> Z, 26 -> AA). */
    public static function huruf(int $i): string
    {
        $s = '';
        $i++;

        while ($i > 0) {
            $sisa = ($i - 1) % 26;
            $s = chr(65 + $sisa) . $s;
            $i = intdiv($i - 1, 26);
        }

        return $s;
    }

    /** Angka -> teks untuk XML, bebas pengaruh locale (titik desimal, tanpa notasi ilmiah). */
    private static function angkaXml(float $n): string
    {
        $t = sprintf('%.10F', $n);

        if (strpos($t, '.') !== false) {
            $t = rtrim(rtrim($t, '0'), '.');
        }

        return $t === '' || $t === '-' || $t === '-0' ? '0' : $t;
    }

    /** Escape XML + buang karakter kontrol yang tidak boleh ada di XML 1.0. */
    private function esc(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Nama lembar sah Excel: tanpa []:*?/\ , paling panjang 31, unik (tanpa membedakan huruf besar kecil). */
    private function namaLembar(string $nama, array $dipakai): string
    {
        $n = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $nama) ?? '');
        $n = $n === '' ? 'Lembar' : mb_substr($n, 0, 31);
        $asli = $n;
        $k = 2;

        while (in_array(strtolower($n), $dipakai, true)) {
            $akhiran = ' ' . $k++;
            $n = mb_substr($asli, 0, 31 - strlen($akhiran)) . $akhiran;
        }

        return $n;
    }
}
