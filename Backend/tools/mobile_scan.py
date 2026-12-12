"""
tools/mobile_scan.py (09-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Pemindai statis pola yang sering bikin halaman tidak enak di HP. Tidak bisa melihat layar: hanya menandai KANDIDAT.
Jalankan dari folder proyek:  python3 tools/mobile_scan.py .   (tambah -v untuk daftar baris)
"""
import re, sys, os
ROOT = [a for a in sys.argv[1:] if not a.startswith('-')]
ROOT = (ROOT[0] if ROOT else '.').rstrip('/') + '/'
VERBOSE = '-v' in sys.argv

berkas = []
for d in ('pages', 'include', 'assets/js'):
    for r, _, fs in os.walk(ROOT + d):
        for f in fs:
            if f.endswith(('.php', '.js')): berkas.append(os.path.join(r, f))

cek = {
 'tabel tanpa pembungkus overflow-x-auto': lambda L, i: bool(re.search(r'<table\b', L)) and not any('overflow-x-auto' in x or 'overflow-auto' in x for x in L_ctx(i, 6)),
 'min-w besar (>=480px) tanpa pembungkus gulir': lambda L, i: bool(re.search(r'min-w-\[(4[8-9]\d|[5-9]\d\d|\d{4,})px\]', L)) and not any('overflow-x-auto' in x for x in L_ctx(i, 6)),
 'lebar tetap w-[>=360px]': lambda L, i: bool(re.search(r'(?<![-\w])w-\[(3[6-9]\d|[4-9]\d\d|\d{4,})px\]', L)) and 'max-w' not in L,
 'grid >=3 kolom tanpa dasar 1-2 kolom': lambda L, i: bool(re.search(r'class="[^"]*(?<![:\w-])grid-cols-[3-9]\b', L)),
 'tinggi vh (rawan terpotong bar alamat HP; pakai dvh)': lambda L, i: bool(re.search(r'(max-h|h|min-h)-\[\d+vh\]', L)),
 'modal tanpa batas tinggi / gulir': lambda L, i: bool(re.search(r'fixed inset-0', L)) and not any(re.search(r'max-h-|overflow-y-auto|overflow-auto', x) for x in L_ctx(i, 4, ke_depan=True)),
 'input teks kecil (<16px: iOS zoom saat fokus)': lambda L, i: bool(re.search(r'<(input|select|textarea)\b[^>]*class="[^"]*\btext-(xs|sm|\[1[0-5]px\])\b', L)),
 'tombol ikon kecil (<40px)': lambda L, i: bool(re.search(r'<button\b[^>]*class="[^"]*\b(w|h)-(6|7|8|9)\b[^>]*\b(w|h)-(6|7|8|9)\b', L)),
}
_cache = {}
def L_ctx(i, n, ke_depan=False):
    L = _cache['L']
    return L[i:i + n + 1] if ke_depan else L[max(0, i - n):i + 1]

hasil = {k: {} for k in cek}
for f in sorted(berkas):
    try: baris = open(f, encoding='utf-8').read().split('\n')
    except Exception: continue
    _cache['L'] = baris
    for i, l in enumerate(baris):
        for k, fn in cek.items():
            if fn(l, i): hasil[k].setdefault(os.path.relpath(f, ROOT), []).append(i + 1)

for k, d in hasil.items():
    total = sum(len(v) for v in d.values())
    print(f'\n== {k}: {total} baris di {len(d)} berkas')
    for f, v in sorted(d.items(), key=lambda x: -len(x[1]))[:12]:
        print(f'   {len(v):3d}  {f}' + (f'  baris {v[:8]}' if VERBOSE else ''))
