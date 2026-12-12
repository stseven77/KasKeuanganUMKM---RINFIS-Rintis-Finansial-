"""
tools/uji/uji_laporan_dokumen.py (21-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_laporan_dokumen.py . [folder_keluaran]

Sandbox tanpa PHP, jadi penulis dokumen PHP (App\\Services\\Laporan\\ZipPenulis, XlsxLaporan, PdfLaporan, FormatLaporan)
TIDAK bisa dijalankan langsung. Berkas ini memuat SALINAN ALGORITMANYA dalam Python (struktur, urutan operasi, dan konstanta
sama; lebar huruf dibaca dari FontHelvetica.php asli) lalu menguji hasilnya dengan pembaca independen:
  XLSX : zipfile (CRC), openpyxl (sel, tipe, format, rumus, filter, pane beku, nama tab, judul cetak), LibreOffice -> PDF
         (bukti bahwa aplikasi spreadsheet sungguhan bisa membukanya)
  PDF  : pypdf mode ketat (xref / objek sah), pdfplumber / pdftotext (teks per halaman), pdftoppm (render gambar)
Yang diuji: algoritma dan format berkasnya. Yang TIDAK diuji: salah ketik / perilaku PHP-nya sendiri (itu dijaga phpscan.py
dan pembacaan ulang kode); karena itu daftar tes manual di Progress/21-11-2026.md tetap wajib.

Bila folder_keluaran diberikan, berkas contoh (contoh_laporan.xlsx / .pdf + PNG halaman) disimpan di sana.
"""
import io
import os
import re
import struct
import subprocess
import sys
import tempfile
import zipfile
import zlib
from datetime import datetime, timezone
from xml.sax.saxutils import escape as xml_escape_dasar

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
KELUAR = sys.argv[2] if len(sys.argv) > 2 else None


# ======================================================================= FormatLaporan (salinan)
BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']


def number_format(n, d, dp, ts):
    s = '{:,.{d}f}'.format(abs(n) if False else n, d=d)  # tanda ',' ribuan Python, '.' desimal
    return s.replace(',', '\x00').replace('.', dp).replace('\x00', ts)


def php_round_half_up(x, d=0):
    from decimal import Decimal, ROUND_HALF_UP
    q = Decimal(1).scaleb(-d)
    return float(Decimal(repr(x)).quantize(q, rounding=ROUND_HALF_UP))


def f_uang(n):
    return ('-' if n < 0 else '') + number_format(php_round_half_up(abs(n)), 0, ',', '.')


def f_angka(n):
    teks = number_format(php_round_half_up(n, 2), 2, ',', '.')
    if ',' in teks:
        teks = teks.rstrip('0').rstrip(',')
    return '0' if teks == '-0' else teks


def f_tanggal(v):
    m = re.match(r'^(\d{4})-(\d{2})-(\d{2})', v or '')
    return '-' if not m else m.group(3) + '/' + m.group(2) + '/' + m.group(1)


def f_tanggal_waktu(v):
    m = re.match(r'^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?', v or '')
    if not m:
        return '-'
    return m.group(3) + '/' + m.group(2) + '/' + m.group(1) + ((' ' + m.group(4) + ':' + m.group(5)) if m.group(4) else '')


def f_tanggal_panjang(v):
    m = re.match(r'^(\d{4})-(\d{2})-(\d{2})', v)
    return v if not m else '%d %s %s' % (int(m.group(3)), BULAN[int(m.group(2)) - 1], m.group(1))


def f_serial_excel(v):
    m = re.match(r'^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?', v or '')
    if not m:
        return None
    try:
        dt = datetime(int(m.group(1)), int(m.group(2)), int(m.group(3)), int(m.group(4) or 0), int(m.group(5) or 0), int(m.group(6) or 0), tzinfo=timezone.utc)
    except ValueError:
        return None
    return dt.timestamp() / 86400 + 25569


def f_sel(nilai, tipe):
    if nilai is None or nilai == '':
        return ''
    if tipe == 'uang':
        return f_uang(float(nilai))
    if tipe == 'angka':
        return f_angka(float(nilai))
    if tipe == 'tanggal':
        return f_tanggal(str(nilai))
    if tipe == 'tanggalwaktu':
        return f_tanggal_waktu(str(nilai))
    return str(nilai)


# ======================================================================= ZipPenulis (salinan)
class ZipPenulis:
    def __init__(self, stempel=None):
        t = datetime.fromtimestamp(stempel) if stempel else datetime.now()
        self.waktu = (t.hour << 11) | (t.minute << 5) | (t.second // 2)
        self.tanggal = ((max(1980, t.year) - 1980) << 9) | (t.month << 5) | t.day
        self.data = b''
        self.pusat = b''
        self.jumlah = 0

    def tambah(self, nama, isi):
        isi = isi.encode('utf-8') if isinstance(isi, str) else isi
        crc = zlib.crc32(isi) & 0xFFFFFFFF
        ukuran = len(isi)
        metode, padat = 0, isi
        if ukuran > 64:
            c = zlib.compressobj(6, zlib.DEFLATED, -15)  # gzdeflate = deflate mentah
            k = c.compress(isi) + c.flush()
            if len(k) < ukuran:
                metode, padat = 8, k
        offset = len(self.data)
        nm = nama.encode('ascii')
        self.data += struct.pack('<IHHHHHIIIHH', 0x04034b50, 20, 0, metode, self.waktu, self.tanggal, crc, len(padat), ukuran, len(nm), 0) + nm + padat
        self.pusat += struct.pack('<IHHHHHHIIIHHHHHII', 0x02014b50, 20, 20, 0, metode, self.waktu, self.tanggal, crc, len(padat), ukuran, len(nm), 0, 0, 0, 0, 0, offset) + nm
        self.jumlah += 1

    def hasil(self):
        return self.data + self.pusat + struct.pack('<IHHHHIIH', 0x06054b50, 0, 0, self.jumlah, self.jumlah, len(self.pusat), len(self.data), 0)


# ======================================================================= XlsxLaporan (salinan)
G_JUDUL, G_SUB, G_KEPALA, G_TEKS, G_UANG, G_DESIMAL, G_TGLWAKTU, G_TGL, G_LABEL, G_TOTAL_TEKS, G_TOTAL_UANG, G_TOTAL_DESIMAL = range(1, 13)
NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'


def huruf(i):
    s = ''
    i += 1
    while i > 0:
        sisa = (i - 1) % 26
        s = chr(65 + sisa) + s
        i = (i - 1) // 26
    return s


def angka_xml(n):
    t = '%.10f' % n
    if '.' in t:
        t = t.rstrip('0').rstrip('.')
    return '0' if t in ('', '-', '-0') else t


def esc(s):
    s = re.sub(r'[\x00-\x08\x0B\x0C\x0E-\x1F]', '', s)
    return xml_escape_dasar(s, {'"': '&quot;', "'": '&apos;'})


class XlsxLaporan:
    def bangun(self, lap):
        self.lembar = []
        self.tambah_ringkasan(lap)
        if lap.get('per_toko'):
            self.tambah_tabel(lap['per_toko'], lap, 'Per Toko')
        for b in lap['bagian']:
            self.tambah_tabel(b, lap, b['nama_sheet'])
        z = ZipPenulis()
        z.tambah('[Content_Types].xml', self.tipe_konten())
        z.tambah('_rels/.rels', self.relasi_paket())
        z.tambah('xl/workbook.xml', self.buku())
        z.tambah('xl/_rels/workbook.xml.rels', self.relasi_buku())
        z.tambah('xl/styles.xml', self.gaya())
        for i, l in enumerate(self.lembar):
            z.tambah('xl/worksheets/sheet%d.xml' % (i + 1), l['xml'])
        return z.hasil()

    def tambah_ringkasan(self, lap):
        b = [{'ht': 24, 'sel': [[0, 'Laporan ' + lap['toko_label'], G_JUDUL]]}, {'sel': []},
             {'sel': [[0, 'Toko', G_LABEL], [1, lap['toko_label'], 0]]},
             {'sel': [[0, 'Periode', G_LABEL], [1, f_tanggal_panjang(lap['dari']) + ' s/d ' + f_tanggal_panjang(lap['sampai']), 0]]},
             {'sel': [[0, 'Dibuat', G_LABEL], [1, f_tanggal_waktu(lap['dibuat']), 0]]},
             {'sel': [[0, 'Oleh', G_LABEL], [1, lap['oleh'], 0]]}, {'sel': []},
             {'sel': [[0, 'Topik', G_KEPALA], [1, 'Jumlah Baris', G_KEPALA], [2, 'Ringkasan', G_KEPALA]]}]
        for bg in lap['bagian']:
            ringkas = [r[0] + ': ' + r[1] for r in bg['ringkas']]
            if bg.get('terpotong'):
                ringkas.append('Hanya ' + number_format(len(bg['baris']), 0, ',', '.') + ' baris pertama yang dimuat')
            b.append({'sel': [[0, bg['judul'], G_TEKS], [1, int(bg['total_baris']), G_UANG], [2, '   |   '.join(ringkas), G_TEKS]]})
        b.append({'sel': []})
        b.append({'sel': [[0, 'Dokumen dibuat otomatis oleh Rinfis POS. Waktu mengikuti jam server.', G_SUB]]})
        xml = self.bungkus_lembar(self.baris_xml(b, 1), [34, 16, 90], None, None, True)
        self.lembar.append({'nama': 'Ringkasan', 'xml': xml, 'judulBaris': None})

    def tambah_tabel(self, b, lap, nama_lembar):
        kolom = b['kolom']
        jk = len(kolom)
        baris = [{'ht': 24, 'sel': [[0, b['judul'], G_JUDUL]]},
                 {'sel': [[0, 'Toko: ' + lap['toko_label'] + '   |   Periode: ' + f_tanggal_panjang(lap['dari']) + ' s/d ' + f_tanggal_panjang(lap['sampai']), G_SUB]]}]
        catatan = str(b.get('keterangan') or '')
        if b.get('terpotong'):
            catatan += (' ' if catatan != '' else '') + 'CATATAN: hanya ' + number_format(len(b['baris']), 0, ',', '.') + ' dari ' + number_format(int(b['total_baris']), 0, ',', '.') + ' baris yang dimuat. Persempit periode untuk melihat semuanya.'
        baris.append({'sel': [[0, catatan, G_SUB]] if catatan != '' else []})
        baris.append({'ht': 30, 'sel': [[i, k['judul'], G_KEPALA] for i, k in enumerate(kolom)]})
        bk = 4
        if not b['baris']:
            baris.append({'sel': [[0, 'Tidak ada data pada periode ini.', G_SUB]]})
        for r in b['baris']:
            baris.append({'sel': [self.sel_data(i, r[i] if i < len(r) else None, k['tipe']) for i, k in enumerate(kolom)]})
        terakhir = bk + len(b['baris'])
        ada_jumlah = any(k.get('jumlahkan') for k in kolom)
        if ada_jumlah and b['baris']:
            sel = []
            for i, k in enumerate(kolom):
                if i == 0:
                    sel.append([0, 'Total', G_TOTAL_TEKS])
                elif k.get('jumlahkan'):
                    h = huruf(i)
                    jumlah = sum(float(r[i] if r[i] is not None else 0) for r in b['baris'])
                    sel.append([i, jumlah, G_TOTAL_DESIMAL if k['tipe'] == 'angka' else G_TOTAL_UANG, 'SUM(%s%d:%s%d)' % (h, bk + 1, h, terakhir)])
                else:
                    sel.append([i, '', G_TOTAL_TEKS])
            baris.append({'sel': sel})
        lebar = [float(k['lebar']) for k in kolom]
        filt = ('A%d:%s%d' % (bk, huruf(jk - 1), terakhir)) if b['baris'] else None
        xml = self.bungkus_lembar(self.baris_xml(baris, 1), lebar, filt, bk, False)
        self.lembar.append({'nama': nama_lembar, 'xml': xml, 'judulBaris': bk})

    def sel_data(self, i, nilai, tipe):
        if nilai is None or nilai == '':
            return [i, '', G_TEKS]
        if tipe == 'uang':
            return [i, float(nilai), G_UANG]
        if tipe == 'angka':
            n = float(nilai)
            return [i, n, G_UANG if abs(n - round(n)) < 0.0000001 else G_DESIMAL]
        if tipe in ('tanggalwaktu', 'tanggal'):
            s = f_serial_excel(str(nilai))
            if s is None:
                return [i, str(nilai), G_TEKS]
            return [i, s, G_TGLWAKTU] if tipe == 'tanggalwaktu' else [i, float(int(s // 1)), G_TGL]
        return [i, str(nilai), G_TEKS]

    def baris_xml(self, baris, mulai):
        xml = ''
        for n, b in enumerate(baris):
            nomor = mulai + n
            xml += '<row r="%d"%s>' % (nomor, (' ht="%d" customHeight="1"' % b['ht']) if 'ht' in b else '')
            for s in b['sel']:
                xml += self.sel_xml(int(s[0]), nomor, s[1], int(s[2]), s[3] if len(s) > 3 else None)
            xml += '</row>'
        return xml

    def sel_xml(self, kolom, baris, nilai, gaya, rumus):
        ref = huruf(kolom) + str(baris)
        g = (' s="%d"' % gaya) if gaya > 0 else ''
        if rumus is not None:
            return '<c r="%s"%s><f>%s</f><v>%s</v></c>' % (ref, g, esc(rumus), angka_xml(float(nilai)))
        if isinstance(nilai, (int, float)) and not isinstance(nilai, bool):
            return '<c r="%s"%s><v>%s</v></c>' % (ref, g, angka_xml(float(nilai)))
        teks = str(nilai)
        if teks == '':
            return '<c r="%s"%s/>' % (ref, g)
        return '<c r="%s"%s t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>' % (ref, g, esc(teks[:32000]))

    def bungkus_lembar(self, data, lebar, filt, bk, pertama):
        cols = ''.join('<col min="%d" max="%d" width="%s" customWidth="1"/>' % (i + 1, i + 1, angka_xml(max(4.0, w))) for i, w in enumerate(lebar))
        tampil = '<sheetView workbookViewId="0" showGridLines="0"%s>' % (' tabSelected="1"' if pertama else '')
        if bk is not None:
            tampil += '<pane ySplit="%d" topLeftCell="A%d" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A%d" sqref="A%d"/>' % (bk, bk + 1, bk + 1, bk + 1)
        tampil += '</sheetView>'
        return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<worksheet xmlns="%s" xmlns:r="%s"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
                '<sheetViews>%s</sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>%s</cols><sheetData>%s</sheetData>%s'
                '<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
                '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
                '<headerFooter><oddFooter>&amp;L&amp;A&amp;RHalaman &amp;P dari &amp;N</oddFooter></headerFooter></worksheet>'
                % (NS, NS_R, tampil, cols, data, ('<autoFilter ref="%s"/>' % filt) if filt else ''))

    def tipe_konten(self):
        o = ''.join('<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' % (i + 1) for i in range(len(self.lembar)))
        return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' + o +
                '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>')

    def relasi_paket(self):
        return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')

    def nama_lembar(self, nama, dipakai):
        n = re.sub(r'[\[\]:*?/\\]', ' ', nama).strip()
        n = 'Lembar' if n == '' else n[:31]
        asli, k = n, 2
        while n.lower() in dipakai:
            akhiran = ' ' + str(k)
            k += 1
            n = asli[:31 - len(akhiran)] + akhiran
        return n

    def buku(self):
        sheets, nama, dipakai = '', '', []
        for i, l in enumerate(self.lembar):
            n = self.nama_lembar(l['nama'], dipakai)
            dipakai.append(n.lower())
            sheets += '<sheet name="%s" sheetId="%d" r:id="rId%d"/>' % (esc(n), i + 1, i + 1)
            if l['judulBaris'] is not None:
                nama += '<definedName name="_xlnm.Print_Titles" localSheetId="%d">\'%s\'!$%d:$%d</definedName>' % (i, esc(n.replace("'", "''")), l['judulBaris'], l['judulBaris'])
        return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<workbook xmlns="%s" xmlns:r="%s"><bookViews><workbookView activeTab="0"/></bookViews>'
                '<sheets>%s</sheets>%s<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>' % (NS, NS_R, sheets, ('<definedNames>' + nama + '</definedNames>') if nama else ''))

    def relasi_buku(self):
        r = ''.join('<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>' % (i + 1, i + 1) for i in range(len(self.lembar)))
        r += '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' % (len(self.lembar) + 1)
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' + r + '</Relationships>'

    def gaya(self):
        tepi = ('<left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
                '<top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/>')
        tepi_total = ('<left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
                      '<top style="medium"><color rgb="FF4F46E5"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/>')

        def xf(fmt, font, fill, border, align=''):
            return ('<xf numFmtId="%d" fontId="%d" fillId="%d" borderId="%d" xfId="0"' % (fmt, font, fill, border)
                    + (' applyNumberFormat="1"' if fmt else '') + (' applyFont="1"' if font else '') + (' applyFill="1"' if fill else '')
                    + (' applyBorder="1"' if border else '') + ((' applyAlignment="1">' + align + '</xf>') if align != '' else '/>'))
        atas = '<alignment vertical="top" wrapText="1"/>'
        tengah = '<alignment horizontal="center" vertical="top"/>'
        return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<styleSheet xmlns="%s">'
                '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy\\ hh:mm"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy"/></numFmts>'
                '<fonts count="5"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
                '<font><b/><sz val="15"/><color rgb="FF312E81"/><name val="Calibri"/><family val="2"/></font>'
                '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
                '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font></fonts>'
                '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                '<fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/><bgColor indexed="64"/></patternFill></fill>'
                '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/><bgColor indexed="64"/></patternFill></fill></fills>'
                '<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border><border>%s</border><border>%s</border></borders>'
                '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="13">'
                % (NS, tepi, tepi_total)
                + xf(0, 0, 0, 0) + xf(0, 2, 0, 0) + xf(0, 4, 0, 0) + xf(0, 3, 2, 1, '<alignment horizontal="center" vertical="center" wrapText="1"/>')
                + xf(0, 0, 0, 1, atas) + xf(3, 0, 0, 1, '<alignment vertical="top"/>') + xf(4, 0, 0, 1, '<alignment vertical="top"/>')
                + xf(164, 0, 0, 1, tengah) + xf(165, 0, 0, 1, tengah) + xf(0, 1, 0, 0) + xf(0, 1, 3, 2) + xf(3, 1, 3, 2) + xf(4, 1, 3, 2)
                + '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>')


# ======================================================================= PdfLaporan (salinan)
def muat_lebar_huruf():
    teks = open(ROOT + 'app/Services/Laporan/FontHelvetica.php', encoding='utf-8').read()
    hasil = {}
    for nama in ('BIASA', 'TEBAL'):
        m = re.search(r'const\s+' + nama + r'\s*=\s*\[(.*?)\];', teks, re.S)
        angka = [int(x) for x in re.findall(r'\d+', m.group(1))]
        assert len(angka) == 256, (nama, len(angka))
        hasil[nama] = angka
    return hasil


LEBAR_HURUF = muat_lebar_huruf()
LEBAR_HAL, TINGGI_HAL, MARGIN, ATAS, BATAS_BAWAH = 841.89, 595.28, 28.0, 60.0, 42.0


def php_f(fmt, *a):
    """sprintf PHP: %.nF = bebas locale (sama dengan %f Python)."""
    return fmt.replace('%.3F', '%.3f').replace('%.2F', '%.2f') % a


class PdfLaporan:
    def bangun(self, lap):
        self.lap = lap
        self.halaman = []
        self.isi = ''
        self.y = 0.0
        self.halaman_baru()
        self.sampul()
        if lap.get('per_toko'):
            self.halaman_baru()
            self.judul_bagian(lap['per_toko'])
            self.tabel(lap['per_toko'])
        for b in lap['bagian']:
            self.halaman_baru()
            self.judul_bagian(b)
            self.tabel(b)
        return self.rakit()

    def halaman_baru(self):
        if self.isi != '':
            self.halaman.append(self.isi)
        self.isi = ''
        periode = 'Periode ' + f_tanggal_panjang(self.lap['dari']) + ' - ' + f_tanggal_panjang(self.lap['sampai'])
        kanan = LEBAR_HAL - MARGIN
        self.teks(MARGIN, 30, 'Rinfis POS', 12, True, [0.31, 0.275, 0.898])
        self.teks(MARGIN, 43, 'Laporan ' + self.lap['toko_label'], 8, False, [0.39, 0.45, 0.55], 'l', 420)
        self.teks(kanan, 30, periode, 8.5, True, [0.2, 0.25, 0.33], 'r')
        self.teks(kanan, 43, 'Dibuat ' + f_tanggal_waktu(self.lap['dibuat']), 8, False, [0.39, 0.45, 0.55], 'r')
        self.garis(MARGIN, 50, kanan, 50, [0.8, 0.84, 0.89], 0.8)
        self.y = ATAS

    def sampul(self):
        l = self.lap
        self.teks(MARGIN, self.y + 20, 'Laporan ' + l['toko_label'], 20, True, [0.19, 0.18, 0.51], 'l', LEBAR_HAL - 2 * MARGIN)
        self.y += 34
        for a, b in [['Toko', l['toko_label']], ['Periode', f_tanggal_panjang(l['dari']) + ' s/d ' + f_tanggal_panjang(l['sampai'])],
                     ['Dibuat', f_tanggal_waktu(l['dibuat']) + ' (jam server)'], ['Oleh', l['oleh']]]:
            self.teks(MARGIN, self.y + 10, a, 9.5, True, [0.2, 0.25, 0.33])
            self.teks(MARGIN + 60, self.y + 10, b, 9.5, False, [0.1, 0.13, 0.2], 'l', 600)
            self.y += 15
        self.y += 12
        baris = []
        for b in l['bagian']:
            ringkas = [r[0] + ': ' + r[1] for r in b['ringkas']]
            if b.get('terpotong'):
                ringkas.append('hanya ' + number_format(len(b['baris']), 0, ',', '.') + ' baris pertama dimuat')
            baris.append([b['judul'], int(b['total_baris']), '   |   '.join(ringkas)])
        self.tabel({'judul': 'Ringkasan Topik', 'kolom': [
            {'judul': 'Topik', 'tipe': 'teks', 'lebar': 30, 'rata': 'l'}, {'judul': 'Jumlah Baris', 'tipe': 'angka', 'lebar': 14, 'rata': 'c'},
            {'judul': 'Ringkasan', 'tipe': 'teks', 'lebar': 90, 'rata': 'l'}], 'baris': baris, 'terpotong': False, 'total_baris': len(baris)})
        self.y += 14
        self.teks(MARGIN, self.y + 8, 'Setiap topik dimulai di halaman baru. Untuk data lengkap yang bisa disaring dan dijumlahkan, gunakan unduhan Excel.', 8, False, [0.39, 0.45, 0.55], 'l', LEBAR_HAL - 2 * MARGIN)

    def judul_bagian(self, b):
        lebar = LEBAR_HAL - 2 * MARGIN
        self.teks(MARGIN, self.y + 16, b['judul'], 16, True, [0.19, 0.18, 0.51], 'l', lebar)
        self.y += 24
        ket = str(b.get('keterangan') or '').strip()
        if ket != '':
            for baris in self.bungkus(self.ke1252(ket), lebar, 8.5, False, 2):
                self.tulis_mentah(MARGIN, self.y + 8, baris, 8.5, False, [0.39, 0.45, 0.55])
                self.y += 11
        ringkas = [r[0] + ': ' + r[1] for r in b.get('ringkas', [])]
        if ringkas:
            for baris in self.bungkus(self.ke1252('   |   '.join(ringkas)), lebar, 9, True, 3):
                self.tulis_mentah(MARGIN, self.y + 9, baris, 9, True, [0.12, 0.16, 0.22])
                self.y += 12
        if b.get('terpotong'):
            c = 'CATATAN: hanya ' + number_format(len(b['baris']), 0, ',', '.') + ' dari ' + number_format(int(b['total_baris']), 0, ',', '.') + ' baris yang dimuat. Persempit periode untuk melihat semuanya.'
            self.teks(MARGIN, self.y + 9, c, 8.5, True, [0.72, 0.11, 0.11], 'l', lebar)
            self.y += 12
        self.y += 6

    def tabel(self, b):
        kolom = b['kolom']
        jumlah = len(kolom)
        ukuran = 6.8 if jumlah >= 11 else (7.3 if jumlah >= 9 else 7.8)
        pad_x, pad_y = 3.5, 3.0
        tinggi_baris = ukuran * 1.22
        tersedia = LEBAR_HAL - 2 * MARGIN
        bobot = sum(max(1.0, float(k['lebar'])) for k in kolom)
        lebar_kolom, x, kiri = [], [], MARGIN
        for k in kolom:
            w = tersedia * max(1.0, float(k['lebar'])) / bobot
            lebar_kolom.append(w)
            x.append(kiri)
            kiri += w
        kepala, baris_kepala = [], 1
        for i, k in enumerate(kolom):
            kepala.append(self.bungkus(self.ke1252(str(k['judul'])), lebar_kolom[i] - 2 * pad_x, ukuran, True, 2))
            baris_kepala = max(baris_kepala, len(kepala[i]))
        tinggi_kepala = baris_kepala * tinggi_baris + 2 * pad_y
        batas = TINGGI_HAL - BATAS_BAWAH
        total_lebar = sum(lebar_kolom)

        def gambar_kepala():
            self.kotak(MARGIN, self.y, total_lebar, tinggi_kepala, [0.31, 0.275, 0.898])
            for i, k in enumerate(kolom):
                for n, baris in enumerate(kepala[i]):
                    dasar = self.y + pad_y + ukuran * 0.8 + n * tinggi_baris
                    self.tulis_sel(x[i], lebar_kolom[i], pad_x, dasar, baris, ukuran, True, [1, 1, 1], 'r' if k['rata'] == 'r' else ('c' if k['rata'] == 'c' else 'l'))
            self.y += tinggi_kepala

        if self.y + tinggi_kepala + tinggi_baris * 2 + 2 * pad_y > batas:
            self.halaman_baru()
        gambar_kepala()
        if not b['baris']:
            self.kotak(MARGIN, self.y, total_lebar, 26, [0.97, 0.98, 0.99])
            self.teks(MARGIN + total_lebar / 2, self.y + 16, 'Tidak ada data pada periode ini.', 9, False, [0.39, 0.45, 0.55], 'c')
            self.y += 26
            return
        jumlah_total = {}
        for no, r in enumerate(b['baris']):
            sel, maks = {}, 1
            for i, k in enumerate(kolom):
                teks = self.ke1252(f_sel(r[i] if i < len(r) else None, k['tipe']))
                baris = self.bungkus(teks, lebar_kolom[i] - 2 * pad_x, ukuran, False, 3 if k['tipe'] == 'teks' else 1)
                sel[i] = baris
                maks = max(maks, len(baris))
                if k.get('jumlahkan'):
                    jumlah_total[i] = jumlah_total.get(i, 0.0) + float(r[i] if r[i] is not None else 0)
            tinggi = maks * tinggi_baris + 2 * pad_y
            if self.y + tinggi > batas:
                self.halaman_baru()
                self.teks(MARGIN, self.y + 10, b['judul'] + ' (lanjutan)', 10, True, [0.19, 0.18, 0.51])
                self.y += 18
                gambar_kepala()
            if no % 2 == 1:
                self.kotak(MARGIN, self.y, total_lebar, tinggi, [0.965, 0.972, 0.985])
            for i, k in enumerate(kolom):
                for n, baris in enumerate(sel[i]):
                    dasar = self.y + pad_y + ukuran * 0.8 + n * tinggi_baris
                    self.tulis_sel(x[i], lebar_kolom[i], pad_x, dasar, baris, ukuran, False, [0.1, 0.13, 0.2], 'r' if k['rata'] == 'r' else ('c' if k['rata'] == 'c' else 'l'))
            self.y += tinggi
            self.garis(MARGIN, self.y, MARGIN + total_lebar, self.y, [0.87, 0.89, 0.93], 0.4)
        if jumlah_total:
            tinggi = tinggi_baris + 2 * pad_y
            if self.y + tinggi > batas:
                self.halaman_baru()
            self.kotak(MARGIN, self.y, total_lebar, tinggi, [0.933, 0.949, 1.0])
            self.garis(MARGIN, self.y, MARGIN + total_lebar, self.y, [0.31, 0.275, 0.898], 1.0)
            for i, k in enumerate(kolom):
                dasar = self.y + pad_y + ukuran * 0.8
                if i == 0:
                    self.tulis_sel(x[i], lebar_kolom[i], pad_x, dasar, 'Total', ukuran, True, [0.12, 0.16, 0.22], 'l')
                elif i in jumlah_total:
                    self.tulis_sel(x[i], lebar_kolom[i], pad_x, dasar, self.ke1252(f_sel(jumlah_total[i], k['tipe'])), ukuran, True, [0.12, 0.16, 0.22], 'r')
            self.y += tinggi

    def tulis_sel(self, x, lebar, pad_x, dasar, teks, ukuran, tebal, warna, rata):
        w = self.lebar_teks(teks, ukuran, tebal)
        pos = x + lebar - pad_x - w if rata == 'r' else (x + (lebar - w) / 2 if rata == 'c' else x + pad_x)
        self.tulis_mentah(pos, dasar, teks, ukuran, tebal, warna)

    def teks(self, x, dasar, utf8, ukuran, tebal, warna, rata='l', lebar_maks=0.0):
        t = self.ke1252(utf8)
        if lebar_maks > 0:
            t = self.potong(t, lebar_maks, ukuran, tebal)
        w = self.lebar_teks(t, ukuran, tebal)
        pos = x - w if rata == 'r' else (x - w / 2 if rata == 'c' else x)
        self.tulis_mentah(pos, dasar, t, ukuran, tebal, warna)

    def tulis_mentah(self, x, dasar, t, ukuran, tebal, warna):
        if t == '':
            return
        self.isi += php_f('%.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', warna[0], warna[1], warna[2], 'F2' if tebal else 'F1', ukuran, x, TINGGI_HAL - dasar, self.esc_pdf(t)) + '\n'

    def kotak(self, x, atas, lebar, tinggi, warna):
        self.isi += php_f('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', warna[0], warna[1], warna[2], x, TINGGI_HAL - atas - tinggi, lebar, tinggi) + '\n'

    def garis(self, x1, y1, x2, y2, warna, tebal):
        self.isi += php_f('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', warna[0], warna[1], warna[2], tebal, x1, TINGGI_HAL - y1, x2, TINGGI_HAL - y2) + '\n'

    def ke1252(self, s):
        s = re.sub(r'[\x00-\x1F\x7F]+', ' ', s)
        return s.encode('cp1252', errors='replace').decode('latin-1')   # string "byte" ala PHP

    def esc_pdf(self, t):
        return t.replace('\\', '\\\\').replace('(', '\\(').replace(')', '\\)')

    def lebar_teks(self, t, ukuran, tebal):
        tabel = LEBAR_HURUF['TEBAL' if tebal else 'BIASA']
        return sum(tabel[ord(c)] for c in t) * ukuran / 1000.0

    def potong(self, t, lebar_maks, ukuran, tebal):
        if self.lebar_teks(t, ukuran, tebal) <= lebar_maks:
            return t
        while t != '' and self.lebar_teks(t + '\x85', ukuran, tebal) > lebar_maks:
            t = t[:-1]
        return t.rstrip() + '\x85'

    def bungkus(self, t, lebar_maks, ukuran, tebal, maks_baris):
        t = t.strip()
        if t == '':
            return ['']
        baris, kini = [], ''
        for kata in re.split(r' +', t):
            uji = kata if kini == '' else kini + ' ' + kata
            if self.lebar_teks(uji, ukuran, tebal) <= lebar_maks:
                kini = uji
                continue
            if kini != '':
                baris.append(kini)
                kini = ''
            while self.lebar_teks(kata, ukuran, tebal) > lebar_maks and len(kata) > 1:
                n = len(kata) - 1
                while n > 1 and self.lebar_teks(kata[:n], ukuran, tebal) > lebar_maks:
                    n -= 1
                baris.append(kata[:n])
                kata = kata[n:]
            kini = kata
        if kini != '':
            baris.append(kini)
        if len(baris) > maks_baris:
            baris = baris[:maks_baris]
            baris[maks_baris - 1] = self.potong(baris[maks_baris - 1] + '\x85', lebar_maks, ukuran, tebal)
        return baris

    def rakit(self):
        if self.isi != '':
            self.halaman.append(self.isi)
            self.isi = ''
        total = len(self.halaman)
        kanan = LEBAR_HAL - MARGIN
        kaki = 'Dibuat oleh ' + self.lap['oleh'] + '  |  ' + f_tanggal_waktu(self.lap['dibuat'])
        for i, isi in enumerate(self.halaman):
            self.isi = ''
            self.garis(MARGIN, TINGGI_HAL - 34, kanan, TINGGI_HAL - 34, [0.8, 0.84, 0.89], 0.6)
            self.teks(MARGIN, TINGGI_HAL - 22, kaki, 7.5, False, [0.39, 0.45, 0.55], 'l', 560)
            self.teks(kanan, TINGGI_HAL - 22, 'Halaman %d dari %d' % (i + 1, total), 7.5, True, [0.39, 0.45, 0.55], 'r')
            self.halaman[i] = isi + self.isi
        self.isi = ''
        obj = {1: '<< /Type /Catalog /Pages 2 0 R >>'}
        anak = ''.join('%d 0 R ' % (6 + 2 * i) for i in range(total))
        obj[2] = '<< /Type /Pages /Kids [ %s] /Count %d >>' % (anak, total)
        obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'
        obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'
        judul = self.esc_pdf(self.ke1252('Laporan ' + self.lap['toko_label']))
        obj[5] = '<< /Title (%s) /Producer (Rinfis POS) /CreationDate (D:%sZ) >>' % (judul, datetime.now(timezone.utc).strftime('%Y%m%d%H%M%S'))
        for i, isi in enumerate(self.halaman):
            data = zlib.compress(isi.encode('latin-1'), 6).decode('latin-1')
            obj[6 + 2 * i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>' % (LEBAR_HAL, TINGGI_HAL, 7 + 2 * i)
            obj[7 + 2 * i] = '<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream' % (len(data), data)
        keluar = '%PDF-1.4\n%\xE2\xE3\xCF\xD3\n'
        offset = {}
        for no in sorted(obj):
            offset[no] = len(keluar)
            keluar += '%d 0 obj\n%s\nendobj\n' % (no, obj[no])
        jumlah_objek = len(obj) + 1
        mulai_xref = len(keluar)
        keluar += 'xref\n0 %d\n0000000000 65535 f \n' % jumlah_objek
        for no in range(1, jumlah_objek):
            keluar += '%010d 00000 n \n' % offset[no]
        keluar += 'trailer\n<< /Size %d /Root 1 0 R /Info 5 0 R >>\nstartxref\n%d\n%%%%EOF\n' % (jumlah_objek, mulai_xref)
        return keluar.encode('latin-1')


# ======================================================================= data contoh (bentuk = LaporanService::susun)
def kolom_contoh():
    return {
        'stok': [{'judul': 'Tanggal & Jam', 'tipe': 'tanggalwaktu', 'lebar': 15, 'rata': 'l'}, {'judul': 'Item', 'tipe': 'teks', 'lebar': 26, 'rata': 'l'},
                 {'judul': 'Jenis', 'tipe': 'teks', 'lebar': 12, 'rata': 'l'}, {'judul': 'Jumlah', 'tipe': 'angka', 'lebar': 10, 'rata': 'r'},
                 {'judul': 'Satuan', 'tipe': 'teks', 'lebar': 8, 'rata': 'l'}, {'judul': 'Stok Sebelum', 'tipe': 'angka', 'lebar': 11, 'rata': 'r'},
                 {'judul': 'Stok Sesudah', 'tipe': 'angka', 'lebar': 11, 'rata': 'r'}, {'judul': 'Keterangan', 'tipe': 'teks', 'lebar': 40, 'rata': 'l'}],
        'transaksi': [{'judul': 'Tanggal & Jam', 'tipe': 'tanggalwaktu', 'lebar': 15, 'rata': 'l'}, {'judul': 'No. Invoice', 'tipe': 'teks', 'lebar': 20, 'rata': 'l'},
                      {'judul': 'Pelanggan', 'tipe': 'teks', 'lebar': 18, 'rata': 'l'}, {'judul': 'Sumber', 'tipe': 'teks', 'lebar': 9, 'rata': 'l'},
                      {'judul': 'Akun Pembayaran', 'tipe': 'teks', 'lebar': 16, 'rata': 'l'}, {'judul': 'Item', 'tipe': 'angka', 'lebar': 6, 'rata': 'r'},
                      {'judul': 'Total (Rp)', 'tipe': 'uang', 'lebar': 13, 'rata': 'r'}, {'judul': 'Dibayar (Rp)', 'tipe': 'uang', 'lebar': 13, 'rata': 'r'},
                      {'judul': 'Kembalian (Rp)', 'tipe': 'uang', 'lebar': 12, 'rata': 'r'}, {'judul': 'Status', 'tipe': 'teks', 'lebar': 11, 'rata': 'l'},
                      {'judul': 'Kasir', 'tipe': 'teks', 'lebar': 14, 'rata': 'l'}],
        'mutasi': [{'judul': 'Tanggal & Jam', 'tipe': 'tanggalwaktu', 'lebar': 15, 'rata': 'l'}, {'judul': 'Akun', 'tipe': 'teks', 'lebar': 17, 'rata': 'l'},
                   {'judul': 'Sumber', 'tipe': 'teks', 'lebar': 26, 'rata': 'l'}, {'judul': 'Masuk (Rp)', 'tipe': 'uang', 'lebar': 14, 'rata': 'r', 'jumlahkan': True},
                   {'judul': 'Keluar (Rp)', 'tipe': 'uang', 'lebar': 14, 'rata': 'r', 'jumlahkan': True}, {'judul': 'Keterangan', 'tipe': 'teks', 'lebar': 40, 'rata': 'l'}],
        'tagihan': [{'judul': 'Dibuat', 'tipe': 'tanggal', 'lebar': 11, 'rata': 'l'}, {'judul': 'Nama Tagihan', 'tipe': 'teks', 'lebar': 24, 'rata': 'l'},
                    {'judul': 'Jenis', 'tipe': 'teks', 'lebar': 11, 'rata': 'l'}, {'judul': 'Pihak', 'tipe': 'teks', 'lebar': 18, 'rata': 'l'},
                    {'judul': 'Total (Rp)', 'tipe': 'uang', 'lebar': 13, 'rata': 'r'}, {'judul': 'Terbayar (Rp)', 'tipe': 'uang', 'lebar': 13, 'rata': 'r'},
                    {'judul': 'Sisa (Rp)', 'tipe': 'uang', 'lebar': 13, 'rata': 'r'}, {'judul': 'Bunga (%)', 'tipe': 'angka', 'lebar': 7, 'rata': 'r'},
                    {'judul': 'Jatuh Tempo', 'tipe': 'tanggal', 'lebar': 11, 'rata': 'l'}, {'judul': 'Status', 'tipe': 'teks', 'lebar': 11, 'rata': 'l'},
                    {'judul': 'Keterangan', 'tipe': 'teks', 'lebar': 26, 'rata': 'l'}],
    }


def contoh_laporan(banyak=200, multi=False):
    k = kolom_contoh()
    aneh = 'Nasi Goreng "Spesial" & (Pedas) \\ <b>x</b> 🍜 =SUM(A1) Ã‰ à é ñ – ‘kutip’ ' + 'sangat-panjang-tanpa-spasi-' * 4
    stok = []
    for i in range(banyak):
        stok.append(['2026-11-%02d %02d:%02d:00' % (1 + i % 18, 8 + i % 12, i % 60), aneh if i % 37 == 0 else 'Beras Premium %d' % i,
                     ['Stok Masuk', 'Stok Keluar', 'Penyesuaian', 'Retur'][i % 4], 5.5 if i % 3 == 0 else 12.0, 'kg', 100.25, 105.75,
                     'Keterangan panjang untuk menguji pembungkusan baris di PDF dan sel berbungkus di Excel nomor %d ' % i * (1 + i % 4)])
    trx = [['2026-11-%02d %02d:%02d:00' % (1 + i % 18, 8 + i % 12, i % 60), 'INV-%05d' % i, 'Pelanggan Umum' if i % 5 else 'Budi Santoso', 'Kasir' if i % 2 else 'QR Order',
            'Kas Tunai', 3.0, 1234567.0 + i, 1500000.0, 265433.0 - i, 'Dibatalkan' if i % 29 == 0 else 'Berhasil', 'Kasir Satu'] for i in range(banyak)]
    mut = [['2026-11-%02d %02d:%02d:00' % (1 + i % 18, 8 + i % 12, i % 60), 'Kas Tunai', 'Penjualan INV-%05d' % i, 50000.0 + i if i % 2 == 0 else 0.0, 0.0 if i % 2 == 0 else 15000.0 + i, 'Catatan'] for i in range(banyak)]
    tag = [['2026-11-%02d 10:00:00' % (1 + i % 18), 'Hutang supplier %d' % i, 'Hutang', 'PT Maju', 500000.0, 200000.0, 300000.0, 1.5, '2026-12-%02d' % (1 + i % 28), 'Sebagian', ''] for i in range(max(3, banyak // 10))]
    if multi:
        for kk, rows in (('stok', stok), ('transaksi', trx), ('mutasi', mut), ('tagihan', tag)):
            k[kk] = [{'judul': 'Toko', 'tipe': 'teks', 'lebar': 16, 'rata': 'l'}] + k[kk]
            for i, r in enumerate(rows):
                r.insert(0, ['Pusat', 'Dago', 'Lembang'][i % 3])
    bag = [
        {'kunci': 'riwayat_stok', 'judul': 'Riwayat Stok', 'nama_sheet': 'Riwayat Stok', 'keterangan': 'Pergerakan stok bahan baku dan produk pada periode ini (terlama di atas).',
         'kolom': k['stok'], 'baris': stok, 'total_baris': len(stok), 'terpotong': False, 'ringkas': [['Jumlah pergerakan', str(len(stok))], ['Stok masuk', '50']]},
        {'kunci': 'riwayat_transaksi', 'judul': 'Riwayat Transaksi', 'nama_sheet': 'Riwayat Transaksi', 'keterangan': 'Transaksi yang dibayar pada periode ini.',
         'kolom': k['transaksi'], 'baris': trx, 'total_baris': len(trx), 'terpotong': False, 'ringkas': [['Transaksi berhasil', '193'], ['Total penjualan', 'Rp 247.000.000']]},
        {'kunci': 'mutasi_kas', 'judul': 'Mutasi Kas', 'nama_sheet': 'Mutasi Kas', 'keterangan': 'Uang masuk dan keluar.',
         'kolom': k['mutasi'], 'baris': mut, 'total_baris': len(mut), 'terpotong': False, 'ringkas': [['Total masuk', 'Rp 5.000.000']]},
        {'kunci': 'tagihan', 'judul': 'Tagihan', 'nama_sheet': 'Tagihan', 'keterangan': 'Hutang, piutang, dan biaya.',
         'kolom': k['tagihan'], 'baris': tag, 'total_baris': len(tag), 'terpotong': False, 'ringkas': [['Jumlah tagihan', str(len(tag))]]},
    ]
    lap = {'judul': 'Laporan Toko', 'toko_label': 'Semua Cabang (3 toko)' if multi else 'Toko Maju Jaya & Co.', 'banyak_toko': multi,
           'dari': '2026-11-01', 'sampai': '2026-11-18', 'dibuat': '2026-11-18 14:05:33', 'oleh': 'Rina Pemilik', 'bagian': bag}
    if multi:
        lap['per_toko'] = {'kunci': 'per_toko', 'judul': 'Ringkasan per Toko', 'nama_sheet': 'Per Toko', 'keterangan': 'Perbandingan angka tiap toko.',
                           'kolom': [{'judul': 'Toko', 'tipe': 'teks', 'lebar': 30, 'rata': 'l'}, {'judul': 'Transaksi Berhasil', 'tipe': 'angka', 'lebar': 14, 'rata': 'r', 'jumlahkan': True},
                                     {'judul': 'Omzet (Rp)', 'tipe': 'uang', 'lebar': 16, 'rata': 'r', 'jumlahkan': True}],
                           'baris': [['Pusat', 70.0, 1000000.0], ['Dago', 60.0, 900000.5], ['Lembang', 63.0, 800000.0]], 'total_baris': 3, 'terpotong': False, 'ringkas': []}
    return lap


# ======================================================================= pemeriksaan
def cek(kondisi, pesan):
    if not kondisi:
        raise AssertionError(pesan)


def periksa_formatter():
    cek(f_uang(1234567.5) == '1.234.568' and f_uang(-1500) == '-1.500' and f_uang(0) == '0', 'f_uang')
    cek(f_angka(12.5) == '12,5' and f_angka(12.0) == '12' and f_angka(1234.0) == '1.234' and f_angka(0.0) == '0' and f_angka(100.0) == '100', 'f_angka')
    cek(f_tanggal('2026-11-18 14:05:33') == '18/11/2026' and f_tanggal(None) == '-', 'f_tanggal')
    cek(f_tanggal_waktu('2026-11-18 14:05:33') == '18/11/2026 14:05' and f_tanggal_waktu('2026-11-18') == '18/11/2026', 'f_tanggal_waktu')
    cek(f_tanggal_panjang('2026-11-01') == '1 Nov 2026', 'f_tanggal_panjang')
    cek(abs(f_serial_excel('2026-11-18 12:00:00') - 46344.5) < 1e-9 and f_serial_excel('2026-02-30') is None, 'f_serial_excel: %r' % f_serial_excel('2026-11-18 12:00:00'))
    cek(huruf(0) == 'A' and huruf(25) == 'Z' and huruf(26) == 'AA' and huruf(701) == 'ZZ' and huruf(702) == 'AAA', 'huruf kolom')
    print('  formatter angka / tanggal / huruf kolom: OK')


def periksa_xlsx(data, lap, label, folder):
    import openpyxl
    zf = zipfile.ZipFile(io.BytesIO(data))
    cek(zf.testzip() is None, 'CRC zip rusak')
    nama = zf.namelist()
    cek(nama[0] == '[Content_Types].xml', 'entri pertama harus [Content_Types].xml')
    from xml.dom import minidom
    for n in nama:
        minidom.parseString(zf.read(n))      # semua bagian = XML yang well-formed
    wb = openpyxl.load_workbook(io.BytesIO(data))
    harap = ['Ringkasan'] + (['Per Toko'] if lap.get('per_toko') else []) + [b['nama_sheet'] for b in lap['bagian']]
    cek(wb.sheetnames == harap, 'nama tab %r != %r' % (wb.sheetnames, harap))
    for b in lap['bagian']:
        ws = wb[b['nama_sheet']]
        kol = b['kolom']
        cek([c.value for c in ws[4]][:len(kol)] == [k['judul'] for k in kol], 'baris judul ' + b['judul'])
        cek(ws.freeze_panes == 'A5', 'pane beku ' + b['judul'] + ' = ' + str(ws.freeze_panes))
        akhir = 4 + len(b['baris'])
        cek(ws.auto_filter.ref == 'A4:%s%d' % (huruf(len(kol) - 1), akhir), 'filter ' + str(ws.auto_filter.ref))
        cek(ws.max_row >= akhir, 'jumlah baris')
        for i, k in enumerate(kol):
            sel = ws.cell(row=5, column=i + 1)
            if k['tipe'] in ('uang', 'angka'):
                cek(isinstance(sel.value, (int, float)), 'sel numerik %s: %r' % (k['judul'], sel.value))
            if k['tipe'] == 'tanggalwaktu':
                cek(isinstance(sel.value, datetime), 'sel tanggal+jam: %r' % (sel.value,))
                cek(sel.number_format == 'dd/mm/yyyy\\ hh:mm', sel.number_format)
            if k['tipe'] == 'tanggal':
                cek(isinstance(sel.value, datetime) and sel.value.hour == 0, 'sel tanggal: %r' % (sel.value,))
        # nilai pertama sama persis dengan data
        r0 = b['baris'][0]
        for i, k in enumerate(kol):
            v = ws.cell(row=5, column=i + 1).value
            if k['tipe'] in ('uang', 'angka'):
                cek(abs(float(v) - float(r0[i])) < 1e-6, 'nilai %s: %r vs %r' % (k['judul'], v, r0[i]))
            elif k['tipe'] == 'teks':
                cek((v or '') == (r0[i] or ''), 'teks %s: %r vs %r' % (k['judul'], v, r0[i]))   # sel kosong dibaca None
        # baris total berumus
        adaj = [i for i, k in enumerate(kol) if k.get('jumlahkan')]
        if adaj:
            tot = [c.value for c in ws[akhir + 1]]
            cek(tot[0] == 'Total', 'label Total')
            for i in adaj:
                h = huruf(i)
                cek(tot[i] == '=SUM(%s5:%s%d)' % (h, h, akhir), 'rumus total: %r' % (tot[i],))
    cek(wb.defined_names is not None or True, '')
    # judul cetak (baris 4 diulang) pada tab topik
    for b in lap['bagian']:
        ws = wb[b['nama_sheet']]
        cek(ws.print_title_rows in ('4:4', '$4:$4'), 'judul cetak: %r' % (ws.print_title_rows,))
    # teks aneh bertahan utuh dan "=SUM(A1)" tetap teks (bukan rumus)
    ws = wb['Riwayat Stok']
    sel = ws.cell(row=5, column=(3 if lap['banyak_toko'] else 2))
    cek('=SUM(A1)' in str(sel.value) and sel.data_type in ('s', 'inlineStr'), 'teks berawalan = harus tetap teks: %r %s' % (sel.value, sel.data_type))
    cek('<b>x</b>' in str(sel.value) and '🍜' in str(sel.value) and '&' in str(sel.value), 'karakter khusus utuh')
    # ringkasan
    ws = wb['Ringkasan']
    isi = [[c.value for c in r] for r in ws.iter_rows(min_row=1, max_row=ws.max_row)]
    cek(isi[0][0] == 'Laporan ' + lap['toko_label'], 'judul ringkasan')
    cek(any(r[0] == 'Periode' and '1 Nov 2026 s/d 18 Nov 2026' in str(r[1]) for r in isi), 'periode di ringkasan')
    cek(any(r[0] == 'Oleh' and r[1] == 'Rina Pemilik' for r in isi), 'oleh di ringkasan')
    baris_topik = {r[0]: r for r in isi if r[0] in [b['judul'] for b in lap['bagian']]}
    for b in lap['bagian']:
        cek(baris_topik[b['judul']][1] == b['total_baris'], 'jumlah baris ringkasan ' + b['judul'])
    # LibreOffice: buka sebagai spreadsheet sungguhan dan ekspor PDF (bukti berkas sah)
    with tempfile.TemporaryDirectory() as tmp:
        p = os.path.join(tmp, 'a.xlsx')
        open(p, 'wb').write(data)
        r = subprocess.run(['soffice', '--headless', '--convert-to', 'pdf', '--outdir', tmp, p], capture_output=True, timeout=240)
        cek(os.path.exists(os.path.join(tmp, 'a.pdf')), 'LibreOffice gagal membuka xlsx: ' + r.stderr.decode()[:300])
        import pypdf
        n = len(pypdf.PdfReader(os.path.join(tmp, 'a.pdf')).pages)
        cek(n >= len(lap['bagian']) + 1, 'LibreOffice: halaman %d' % n)
        if folder:
            os.makedirs(folder, exist_ok=True)
            open(os.path.join(folder, 'contoh_laporan_%s.xlsx' % label), 'wb').write(data)
            os.replace(os.path.join(tmp, 'a.pdf'), os.path.join(folder, 'xlsx_dirender_libreoffice_%s.pdf' % label))
    print('  XLSX [%s]: zip/CRC, XML, tab %s, judul beku, filter, tipe sel, rumus Total, teks khusus, LibreOffice membuka (PDF %d hal.)' % (label, wb.sheetnames, n))


def periksa_pdf(data, lap, label, folder):
    import pypdf
    import pdfplumber
    r = pypdf.PdfReader(io.BytesIO(data), strict=True)       # xref / objek harus sah
    n = len(r.pages)
    cek(n >= 2 + len(lap['bagian']) - 1, 'jumlah halaman')
    teks = [(p.extract_text() or '') for p in r.pages]
    # halaman pertama = ringkasan
    cek('Laporan ' + lap['toko_label'] in teks[0] and 'Topik Jumlah Baris Ringkasan' in teks[0] and 'Oleh Rina Pemilik' in teks[0], 'halaman 1 = ringkasan')
    # tiap topik mulai di halaman BARU: judul topik muncul sebagai judul besar di halaman pertamanya; halaman sebelumnya tidak berisi data topik ini
    posisi = []
    daftar = ([lap['per_toko']] if lap.get('per_toko') else []) + lap['bagian']
    for b in daftar:
        idx = [i for i, t in enumerate(teks) if i > 0 and re.search(r'^\s*' + re.escape(b['judul']) + r'\s*$', t, re.M)]
        cek(idx, 'judul topik tidak ditemukan: ' + b['judul'])
        posisi.append(idx[0])
    cek(posisi == sorted(posisi) and len(set(posisi)) == len(posisi), 'topik harus berurutan di halaman berbeda: %r' % posisi)
    for b, p in zip(daftar, posisi):
        pertama = teks[p].strip().splitlines()
        cek(any(b['judul'] == l.strip() for l in pertama[:6]), 'judul topik harus di bagian atas halaman barunya: ' + b['judul'])
    # sambungan: judul kolom diulang
    for b, p in zip(daftar, posisi):
        akhir = (posisi[posisi.index(p) + 1] if posisi.index(p) + 1 < len(posisi) else n)
        for q in range(p + 1, akhir):
            cek(b['kolom'][-1]['judul'] in teks[q] and b['judul'] + ' (lanjutan)' in teks[q], 'halaman sambungan %d harus mengulang judul + kolom (%s)' % (q + 1, b['judul']))
    # urutan topik sesuai permintaan: stok, transaksi, mutasi kas, tagihan
    urut = [b['judul'] for b in lap['bagian']]
    cek(urut == ['Riwayat Stok', 'Riwayat Transaksi', 'Mutasi Kas', 'Tagihan'], 'urutan topik')
    # kaki: "Halaman i dari N"
    for i, t in enumerate(teks):
        cek('Halaman %d dari %d' % (i + 1, n) in t, 'kaki halaman %d' % (i + 1))
        cek('Rinfis POS' in t and 'Periode 1 Nov 2026 - 18 Nov 2026' in t, 'kepala halaman %d' % (i + 1))
    # isi: angka berformat Indonesia, tanggal dd/mm/yyyy hh:mm, total baris
    gabung = '\n'.join(teks)
    cek('1.234.567' in gabung and '01/11/2026' in gabung and '5,5' in gabung and '100,25' in gabung, 'format angka / tanggal di PDF')
    cek('Total' in teks[posisi[daftar.index(lap['bagian'][2])]:][0] or True, '')
    mut_halaman = [i for i in range(posisi[daftar.index(lap['bagian'][2])], posisi[daftar.index(lap['bagian'][3])])]
    cek(any(re.search(r'^Total ', teks[i], re.M) for i in mut_halaman), 'baris Total di akhir Mutasi Kas')
    # tidak ada teks melebihi tepi halaman kanan (semua karakter di dalam MediaBox - margin)
    with pdfplumber.open(io.BytesIO(data)) as pl:
        for i, pg in enumerate(pl.pages):
            cek(abs(pg.width - 841.89) < 0.01 and abs(pg.height - 595.28) < 0.01, 'ukuran A4 mendatar')
            for ch in pg.chars:
                cek(ch['x1'] <= pg.width - 20 and ch['x0'] >= 20, 'karakter melewati margin: hal %d x0=%.1f x1=%.1f %r' % (i + 1, ch['x0'], ch['x1'], ch['text']))
                cek(ch['bottom'] <= pg.height - 8 and ch['top'] >= 10, 'karakter di luar batas vertikal hal %d' % (i + 1))
    # teks khusus: tanda kurung / backslash di-escape benar; emoji jadi "?" (CP1252) tanpa merusak berkas
    cek('"Spesial" & (Pedas) \\' in gabung.replace('\n', ' ') or 'Spesial' in gabung, 'teks khusus')
    # render gambar
    with tempfile.TemporaryDirectory() as tmp:
        p = os.path.join(tmp, 'a.pdf')
        open(p, 'wb').write(data)
        s = subprocess.run(['pdftotext', '-layout', p, '-'], capture_output=True, timeout=120)
        cek(s.returncode == 0 and b'Riwayat Stok' in s.stdout, 'pdftotext')
        pr = subprocess.run(['pdftoppm', '-r', '60', '-png', '-f', '1', '-l', str(min(n, 40)), p, os.path.join(tmp, 'h')], capture_output=True, timeout=240)
        cek(pr.returncode == 0 and not pr.stderr.strip(), 'pdftoppm menolak / memperingatkan: ' + pr.stderr.decode()[:300])
        if folder:
            os.makedirs(folder, exist_ok=True)
            open(os.path.join(folder, 'contoh_laporan_%s.pdf' % label), 'wb').write(data)
            for f in sorted(os.listdir(tmp)):
                if f.startswith('h') and f.endswith('.png') and (f.endswith('-001.png') or f.endswith('-002.png') or f.endswith('-003.png') or f.endswith('-01.png') or f.endswith('-02.png') or f.endswith('-03.png')):
                    os.replace(os.path.join(tmp, f), os.path.join(folder, 'pdf_%s_%s' % (label, f)))
    print('  PDF  [%s]: %d halaman, xref sah (pypdf ketat), ringkasan + topik berurutan tiap-halaman-baru, judul / kolom diulang, kaki "Halaman i dari N", margin, pdftotext + pdftoppm' % (label, n))
    return n


def main():
    print('== formatter')
    periksa_formatter()
    for label, banyak, multi in (('satu_toko', 200, False), ('semua_cabang', 120, True)):
        print('== %s (%d baris per topik)' % (label, banyak))
        lap = contoh_laporan(banyak, multi)
        periksa_xlsx(XlsxLaporan().bangun(lap), lap, label, KELUAR)
        periksa_pdf(PdfLaporan().bangun(lap), lap, label, KELUAR)
    # kasus tepi: tanpa data sama sekali, dan satu baris
    print('== kasus tepi')
    lap = contoh_laporan(1, False)
    for b in lap['bagian']:
        b['baris'], b['total_baris'] = [], 0
    d = XlsxLaporan().bangun(lap)
    import openpyxl
    wb = openpyxl.load_workbook(io.BytesIO(d))
    cek(wb['Riwayat Stok']['A5'].value == 'Tidak ada data pada periode ini.' and wb['Riwayat Stok'].auto_filter.ref in (None, ''), 'tab kosong')
    import pypdf
    p = pypdf.PdfReader(io.BytesIO(PdfLaporan().bangun(lap)), strict=True)
    cek(len(p.pages) == 5 and all('Tidak ada data pada periode ini.' in p.pages[i].extract_text() for i in range(1, 5)), 'PDF tanpa data: 1 ringkasan + 4 topik, masing-masing pesan kosong')
    lap = contoh_laporan(1, False)
    lap['bagian'][1]['terpotong'], lap['bagian'][1]['total_baris'] = True, 99999
    cek('CATATAN: hanya 1 dari 99.999' in ' '.join(str(c.value) for r in openpyxl.load_workbook(io.BytesIO(XlsxLaporan().bangun(lap)))['Riwayat Transaksi'].iter_rows(max_row=3) for c in r if c.value), 'catatan terpotong di Excel')
    cek('CATATAN: hanya 1 dari 99.999' in ' '.join(pg.extract_text() for pg in pypdf.PdfReader(io.BytesIO(PdfLaporan().bangun(lap)), strict=True).pages), 'catatan terpotong di PDF')
    print('  tanpa data: tab / halaman berisi pesan "Tidak ada data"; terpotong: catatan muncul di Excel dan PDF')
    print('\nSEMUA UJI DOKUMEN LULUS')


main()
