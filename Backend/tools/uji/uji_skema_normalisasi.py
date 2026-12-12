#!/usr/bin/env python3
"""
Uji statis: semua SQL di kode PHP cocok dengan skema normalisasi (database/skema-awal/skema_normalisasi_10-12-2026.sql).

Tanpa PHP / MySQL. Yang diperiksa:
  1. alias.kolom : setiap `alias.kolom` pada SQL harus ada di tabel yang dirujuk alias itu (dari FROM / JOIN / UPDATE / INTO),
     jadi kolom yang sudah dibuang (mis. transaksi.toko_id) atau diganti nama tertangkap.
  2. INSERT INTO tabel (kolom, ...) dan UPDATE tabel SET kolom = ... memakai kolom yang ada.
  3. Tabel pada FROM / JOIN / UPDATE / INTO harus ada di skema baru.
  4. Daftar nama LAMA yang tidak boleh muncul pada literal SQL (users_id, created_at, ...).
Cara kerja: string literal PHP dikelompokkan per pernyataan (dipecah di ';'), lalu dianalisis. Heuristik, bukan penguji MySQL:
bila satu alias dipakai untuk beberapa tabel dalam satu pernyataan, kolom dianggap sah bila ada di salah satunya.

Pakai (dari akar proyek):  python3 tools/uji/uji_skema_normalisasi.py        keluar 0 = bersih, 1 = ada temuan
"""
import os, re, sys

try:
    from pygments.lexers import PhpLexer
    from pygments.token import Token
except ImportError:
    print('pygments tidak terpasang (pip install pygments)'); sys.exit(2)

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
SKEMA = os.path.join(ROOT, 'database', 'skema-awal', 'skema_normalisasi_10-12-2026.sql')

def muat_skema():
    teks = open(SKEMA, encoding='utf-8').read()
    tabel = {}
    for m in re.finditer(r'CREATE TABLE `(\w+)` \((.*?)\n\) ENGINE', teks, flags=re.S):
        kolom = set()
        for baris in m.group(2).split('\n'):
            k = re.match(r'\s+`(\w+)` ', baris)
            if k:
                kolom.add(k.group(1))
        tabel[m.group(1)] = kolom
    return tabel

TABEL = muat_skema()
TABEL_VIRTUAL = {'information_schema', 'dual'}
EKSTENSI = {'php', 'js', 'css', 'html', 'sql', 'png', 'jpg', 'jpeg', 'webp', 'pdf', 'md', 'json', 'svg', 'zip', 'txt'}

# nama lama yang tidak boleh ada di literal SQL
TERLARANG = [
    'users_id', 'created_at', 'updated_at', 'otp_code', 'expires_at', 'ip_hash', 'role_asli', 'google_id', 'asal_user_id',
    'akses_halaman', 'user_akses_halaman', 'otp_tokens', 'feedback_pelanggan_usaha', 'feedback_website', 'bahan_baku_konversi ',
    'diskon_item', 'resep_item ', 'resep_konversi_pemakaian', 'tagihan_admin', 'mutasi_kas_admin', 'hasil_per_batch', 'barang_jadi_id',
    'induk_id', 'asal_pembayaran_id', 'dicatat_kas', 'qty_syarat', 'target_tipe', 'satuan_konversi', 'jumlah_dasar', 'satuan_dasar',
    'stok_terpotong_pesanan', 'nama_halaman', 'akses_halaman_id',
]
TERLARANG_REGEX = [
    (re.compile(r'\b(?:FROM|JOIN|UPDATE|INTO)\s+users\b'), 'tabel users (kini pengguna)'),
    (re.compile(r'\bu\.(?:role|password|paket)\b'), 'kolom pengguna lama (role / password / paket)'),
    (re.compile(r'\bsubtotal\b(?![^,]*\bAS\b)'), None),  # hanya diperiksa terpisah (lihat bawah)
]
SQLISH = re.compile(r'\b(SELECT|INSERT|UPDATE|DELETE|FROM|JOIN|WHERE|SET|VALUES)\b')
KATA_BUKAN_ALIAS = {'WHERE', 'SET', 'ON', 'LEFT', 'RIGHT', 'INNER', 'OUTER', 'CROSS', 'JOIN', 'GROUP', 'ORDER', 'LIMIT', 'USING', 'VALUES',
                    'SELECT', 'FOR', 'UNION', 'AND', 'OR', 'AS', 'HAVING', 'NATURAL', 'STRAIGHT_JOIN', 'IGNORE', 'ON', 'LOW_PRIORITY'}

def potong_pernyataan(path):
    teks = open(path, encoding='utf-8', errors='ignore').read()
    hasil, kini = [], []
    nomor = 1
    mulai = 1
    for tipe, nilai in PhpLexer(startinline=False).get_tokens(teks):
        if tipe in Token.Literal.String.Doc:
            pass  # docblock /** */ dibaca pygments sebagai String.Doc: bukan SQL
        elif tipe in Token.Literal.String:
            if nilai.strip('"\'`') and not kini:
                mulai = nomor
            kini.append(nilai)
        elif tipe in Token.Comment:
            pass
        elif nilai == ';' and tipe in Token.Punctuation:
            if kini:
                hasil.append((mulai, kini))
            kini = []
        nomor += nilai.count('\n')
    if kini:
        hasil.append((mulai, kini))
    return hasil

def periksa_kelompok(path, mulai, potongan, temuan):
    gabung = ' '.join(potongan)
    if not SQLISH.search(gabung):
        return
    rel = os.path.relpath(path, ROOT)

    def lapor(pesan):
        temuan.append('%s:%d  %s' % (rel, mulai, pesan))

    # nama terlarang pada literal yang berbau SQL
    for lit in potongan:
        if SQLISH.search(lit):
            for k in TERLARANG:
                if re.search(r'(?<![\w])(?<!AS )' + re.escape(k.strip()) + r'(?![\w])', lit):
                    lapor('nama lama "%s" pada SQL' % k.strip())
            for rx, ket in TERLARANG_REGEX:
                if ket and rx.search(lit):
                    lapor(ket)

    # tabel + alias
    alias = {}
    for m in re.finditer(r'\b(?:FROM|JOIN|UPDATE|INTO)\s+`?(\w+)`?(?:\s+(?:AS\s+)?(\w+))?', gabung):
        tabel, al = m.group(1), m.group(2)
        if tabel in TABEL_VIRTUAL or tabel.upper() in ('SELECT',):
            continue
        # FROM / JOIN diikuti kata kunci SQL atau variabel: bukan tabel
        if tabel not in TABEL:
            if re.match(r'^[a-z_]+$', tabel) and tabel not in ('SELECT',) and not tabel.startswith('information'):
                # kemungkinan teks biasa (mis. "update profil"): hanya lapor bila literal itu jelas SQL huruf besar
                if re.search(r'\b(?:FROM|JOIN|INTO)\s+`?' + tabel + r'\b', gabung) and re.search(r'\b(SELECT|INSERT|DELETE)\b', gabung):
                    lapor('tabel "%s" tidak ada di skema baru' % tabel)
            continue
        alias.setdefault(tabel, set()).add(tabel)
        if al and al.upper() not in KATA_BUKAN_ALIAS:
            alias.setdefault(al, set()).add(tabel)

    # alias.kolom
    for m in re.finditer(r'(?<![\w$>:\'"])(\w+)\.(\w+)\b', gabung):
        a, kol = m.group(1), m.group(2)
        if kol in EKSTENSI or a not in alias:
            continue
        if not any(kol in TABEL[t] for t in alias[a]):
            lapor('kolom "%s.%s" tidak ada di %s' % (a, kol, '/'.join(sorted(alias[a]))))

    # kolom TANPA alias di dekat operator (WHERE kolom = ..., kolom IN, kolom LIKE ...): harus ada di salah satu tabel pernyataan.
    # Hanya untuk pernyataan yang tabelnya seluruhnya dikenal; nama yang didefinisikan lewat `AS nama` dilewati.
    tabel_dipakai = {t for ts in alias.values() for t in ts}
    if tabel_dipakai:
        kolom_union = set().union(*(TABEL[t] for t in tabel_dipakai))
        dibuat_as = set(re.findall(r'\bAS\s+`?(\w+)`?', gabung, flags=re.I))
        bersih = re.sub(r"'[^']*'", "''", gabung)
        for m in re.finditer(r"(?<![\w.:$'`@])([a-z][a-z0-9_]*)\s*(?:=(?!=)|<>|!=|<=|>=|<|>|\s+IN\s*\(|\s+LIKE\s|\s+IS\s+(?:NOT\s+)?NULL|\s+BETWEEN\s)", bersih):
            kol = m.group(1)
            if kol in kolom_union or kol in dibuat_as or kol in tabel_dipakai or kol in alias:
                continue
            if kol in ('and', 'or', 'not', 'null', 'then', 'else', 'when', 'case', 'end', 'interval', 'day', 'hour', 'minute', 'second', 'month', 'year', 'select', 'on', 'where', 'set', 'values'):
                continue
            lapor('kolom tanpa alias "%s" tidak ada di %s' % (kol, '/'.join(sorted(tabel_dipakai))))

    # INSERT INTO t (a, b)
    for m in re.finditer(r'INSERT\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*\(([^)]*)\)', gabung):
        t = m.group(1)
        if t in TABEL:
            for kol in re.findall(r'(?<![\w$])[A-Za-z_]\w*', m.group(2)):
                if kol not in TABEL[t]:
                    lapor('INSERT INTO %s: kolom "%s" tidak ada' % (t, kol))

    # UPDATE t SET a = ..., b = ... (sampai WHERE)
    for m in re.finditer(r'\bUPDATE\s+`?(\w+)`?(?:\s+\w+)?\s+SET\s+(.*?)(?:\bWHERE\b|$)', gabung, flags=re.S):
        t = m.group(1)
        if t in TABEL:
            for kol in re.findall(r'(?:^|[\s,])(?:\w+\.)?(\w+)\s*=(?!=)', m.group(2)):
                if kol not in TABEL[t] and not kol.isdigit() and kol.upper() not in ('NULL',):
                    lapor('UPDATE %s SET: kolom "%s" tidak ada' % (t, kol))

def main():
    temuan = []
    for dasar in ('app', 'pages', 'include', 'process'):
        for dp, dn, fn in os.walk(os.path.join(ROOT, dasar)):
            if 'Pustaka' in dp:
                continue
            for f in sorted(fn):
                if f.endswith('.php'):
                    p = os.path.join(dp, f)
                    for mulai, potongan in potong_pernyataan(p):
                        periksa_kelompok(p, mulai, potongan, temuan)
    uniq = sorted(set(temuan))
    for t in uniq:
        print(t)
    print('\n%d temuan' % len(uniq))
    return 1 if uniq else 0

if __name__ == '__main__':
    sys.exit(main())
