"""
tools/uji/ekstrak_sql_php.py (21-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.

Pembantu uji: mengambil teks SQL ASLI dari argumen ->prepare( / ->query( di dalam sebuah metode PHP, lalu mengubahnya jadi
string Python (penyambungan '.' diselesaikan, "$variabel" di dalam string berkutip dua diisi dari konteks, dan beberapa
ungkapan PHP yang dikenal diganti nilainya). Dengan begitu uji menjalankan query yang benar-benar ada di berkas PHP, bukan
salinan yang bisa menyimpang. Ungkapan yang tidak dikenal menggagalkan uji dengan pesan jelas (bukan diam-diam dilewati).
"""
import re


class GagalEkstrak(Exception):
    pass


def badan_metode(teks, nama):
    """Isi metode `function nama(` sampai penutup metode (kurung kurawal pada indentasi 4 spasi)."""
    m = re.search(r'function\s+' + re.escape(nama) + r'\s*\(', teks)
    if not m:
        raise GagalEkstrak('metode tidak ditemukan: ' + nama)
    akhir = teks.find('\n    }\n', m.end())
    if akhir < 0:
        raise GagalEkstrak('penutup metode tidak ditemukan: ' + nama)
    return teks[m.end():akhir]


def _lewati_string(s, i):
    """s[i] adalah ' atau ": kembalikan indeks setelah penutup string."""
    q = s[i]
    i += 1
    while i < len(s):
        if s[i] == '\\':
            i += 2
            continue
        if s[i] == q:
            return i + 1
        i += 1
    raise GagalEkstrak('string tidak tertutup')


def argumen_pertama(teks, awal):
    """Dari indeks tepat setelah '(' : kembalikan teks argumen sampai ',' atau ')' pada kedalaman 0."""
    kedalaman = 0
    i = awal
    while i < len(teks):
        c = teks[i]
        if c in '\'"':
            i = _lewati_string(teks, i)
            continue
        if c in '([{':
            kedalaman += 1
        elif c in ')]}':
            if kedalaman == 0:
                return teks[awal:i]
            kedalaman -= 1
        elif c == ',' and kedalaman == 0:
            return teks[awal:i]
        i += 1
    raise GagalEkstrak('argumen tidak tertutup')


def pisah_titik(ekspresi):
    """Pisahkan ungkapan PHP pada operator '.' tingkat atas (di luar string dan kurung)."""
    bagian, kedalaman, mulai, i = [], 0, 0, 0
    while i < len(ekspresi):
        c = ekspresi[i]
        if c in '\'"':
            i = _lewati_string(ekspresi, i)
            continue
        if c in '([{':
            kedalaman += 1
        elif c in ')]}':
            kedalaman -= 1
        elif c == '.' and kedalaman == 0:
            bagian.append(ekspresi[mulai:i])
            mulai = i + 1
        i += 1
    bagian.append(ekspresi[mulai:])
    return [b.strip() for b in bagian if b.strip() != '']


def _nilai_suku(suku, ctx):
    if suku[0] == "'":
        return suku[1:-1].replace("\\'", "'").replace('\\\\', '\\')
    if suku[0] == '"':
        isi = suku[1:-1].replace('\\"', '"').replace('\\$', '\x00').replace('\\\\', '\\')

        def isi_var(m):
            if m.group(1) not in ctx:
                raise GagalEkstrak('variabel $%s tidak ada di konteks' % m.group(1))
            return str(ctx[m.group(1)])

        return re.sub(r'\$([A-Za-z_]\w*)', isi_var, isi).replace('\x00', '$')
    # ungkapan non-string
    t = suku
    if t in ('$this->tanda($ids)',):
        return ctx['tanda']
    if t == "implode(',', $in)":  # daftar placeholder dinamis (23-11-2026)
        return ctx['in']
    if t == "$this->kolomGlobal('tp.')":  # TargetRepository (23-11-2026): kolom kode_global ada
        return 'tp.kode_global'
    if t == '$this->kolomGlobal()':
        return 'kode_global'
    m = re.fullmatch(r'\(int\)\(\$batas \+ 1\)', t)
    if m:
        return str(int(ctx['batas']) + 1)
    if re.fullmatch(r'\(int\)\$batas', t):
        return str(int(ctx['batas']))
    m = re.fullmatch(r'\$(\w+)', t)
    if m and m.group(1) in ctx:
        return str(ctx[m.group(1)])
    m = re.fullmatch(r"\(\$(\w+) \? '([^']*)' : '([^']*)'\)", t)
    if m:
        return m.group(2) if ctx[m.group(1)] else m.group(3)
    raise GagalEkstrak('ungkapan PHP tidak dikenal: ' + t)


def sql_dari(teks_php, metode, ctx=None, indeks=0, kata_kunci='prepare'):
    """SQL argumen pertama panggilan ->prepare( / ->query( ke-`indeks` di dalam `metode`."""
    ctx = ctx or {}
    badan = badan_metode(teks_php, metode)
    ketemu = [m.end() for m in re.finditer(r'->' + kata_kunci + r'\(', badan)]
    if indeks >= len(ketemu):
        raise GagalEkstrak('%s::%s tidak punya panggilan %s ke-%d' % ('?', metode, kata_kunci, indeks))
    ekspresi = argumen_pertama(badan, ketemu[indeks])
    return ''.join(_nilai_suku(s, ctx) for s in pisah_titik(ekspresi))
