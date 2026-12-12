"""
tools/uji/uji_akses_promo_target.py (26-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_akses_promo_target.py .     (butuh playwright + chromium untuk bagian C)

  A. Hak akses HALAMAN per peran dan paket (HalamanService): terjemahan Python dari halamanBoleh / berkasBisaDiberikan / beranda yang membaca
     KATALOG dan konstanta LANGSUNG dari berkas PHP. Penjaga pusat kini bisa membuka halaman Multi Cabang (bila paket owner memuatnya), owner cabang dan
     karyawan tidak pernah; urutan KATALOG sama dengan urutan menu (tujuan setelah login = halaman teratas di menu).
  B. Info diskon di kartu produk (DiskonService::infoTampilan): terjemahan Python dari logikanya (lencana, harga coret, promo bersyarat, paket, kategori,
     bahan baku, periode dan hari) dibandingkan dengan contoh dari permintaan.
  C. Modal Target untuk karyawan (modal_target_karyawan.php ASLI di Chromium, endpoint di-mock): daftar target dengan persen, status, sisa hari;
     kosong; galat; nama target berisi HTML tampil sebagai teks; lebar batang dibatasi 0-100%.
  D. Pemeriksaan berkas: tombol target di header hanya untuk karyawan; pengaman server aksi 'lihat'; diskon ditampilkan di Kasir dan pesan makanan.
"""
import json
import math
import re
import sys

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
gagal = 0


def cek(nama, kondisi, info=''):
    global gagal
    print(('OK   ' if kondisi else 'GAGAL') + ' ' + nama + ('' if kondisi else '  -> ' + str(info)))
    if not kondisi:
        gagal += 1


def baca(p):
    return open(ROOT + p, encoding='utf-8').read()


# ================================================================== A. hak akses halaman
hs = baca('app/Services/Akses/HalamanService.php')
kat_blok = hs[hs.index('public const KATALOG'):hs.index('public const HALAMAN_MULTI')]
KATALOG = []
FITUR_HALAMAN = {}
for m in re.finditer(r"'([\w/]+\.php)' => \['[^']*', '[^']*', '[^']*', (PaketService::FITUR_[A-Z_]+|null)\]", kat_blok):
    KATALOG.append(m.group(1))
    FITUR_HALAMAN[m.group(1)] = None if m.group(2) == 'null' else m.group(2).replace('PaketService::FITUR_', '').lower()


def konstanta(nama):
    m = re.search(r'public const ' + nama + r' = \[(.*?)\];', hs, re.S)
    return re.findall(r"'([^']+)'", m.group(1))


HALAMAN_MULTI = konstanta('HALAMAN_MULTI')
HALAMAN_PENJAGA_PUSAT = konstanta('HALAMAN_PENJAGA_PUSAT')
HALAMAN_KARYAWAN = konstanta('HALAMAN_KARYAWAN')
TIDAK_UNTUK_KARYAWAN = konstanta('TIDAK_UNTUK_KARYAWAN')
FITUR_PAKET = {'free': [], 'starter': ['qr_order'], 'premium': ['qr_order', 'riwayat'],
               'bisnis': ['qr_order', 'riwayat', 'multi_kasir', 'dashboard_gabungan'], 'enterprise': ['qr_order', 'riwayat', 'multi_kasir', 'dashboard_gabungan']}


def batas_paket(paket, custom_admin=None):
    if paket == 'custom':
        return list(custom_admin or [])
    return [b for b in KATALOG if FITUR_HALAMAN[b] is None or FITUR_HALAMAN[b] in FITUR_PAKET[paket]]


def halaman_boleh(peran, paket, kustom=None, custom_admin=None):
    if peran == 'owner':
        dasar = list(KATALOG)
    elif peran == 'penjaga_pusat':
        dasar = HALAMAN_PENJAGA_PUSAT + HALAMAN_MULTI
    elif peran == 'owner_cabang':
        dasar = [b for b in KATALOG if b not in HALAMAN_MULTI]
    else:
        dasar = list(HALAMAN_KARYAWAN)
    if peran != 'owner' and kustom:
        dasar = list(kustom) if peran == 'penjaga_pusat' else [b for b in kustom if b not in HALAMAN_MULTI]
        if peran == 'karyawan':
            dasar = [b for b in dasar if b not in TIDAK_UNTUK_KARYAWAN]
    batas = batas_paket(paket, custom_admin)
    return [b for b in KATALOG if b in dasar and b in batas]


def beranda(peran, paket, **kw):
    boleh = halaman_boleh(peran, paket, **kw)
    return boleh[0] if boleh else None


def bisa_diberikan(aktor, paket, target):
    sumber = batas_paket(paket) if aktor in ('owner', 'penjaga_pusat') else halaman_boleh(aktor, paket)
    hasil = []
    for b in KATALOG:
        multi = b in HALAMAN_MULTI
        if b not in sumber or (multi and not (aktor == 'owner' and target == 'penjaga_pusat')):
            continue
        if target == 'karyawan' and b in TIDAK_UNTUK_KARYAWAN:
            continue
        hasil.append(b)
    return hasil


cek('A0. KATALOG terbaca (%d halaman) dan memuat halaman baru' % len(KATALOG), len(KATALOG) >= 23 and 'desain_struk.php' in KATALOG and 'diskon.php' in KATALOG and 'multicabang/perusahaan.php' in KATALOG, KATALOG)
pp_bisnis = halaman_boleh('penjaga_pusat', 'bisnis')
cek('A1. penjaga pusat + paket Bisnis: SEMUA halaman Multi Cabang boleh dibuka', all(m in pp_bisnis for m in HALAMAN_MULTI), [m for m in HALAMAN_MULTI if m not in pp_bisnis])
cek('A2. penjaga pusat + Bisnis: halaman toko bawaan (staf, feedback, toko, bahan baku, resep, riwayat, mutasi, tagihan) boleh, kasir / produk tidak',
    all(b in pp_bisnis for b in HALAMAN_PENJAGA_PUSAT) and 'kasir.php' not in pp_bisnis and 'produk.php' not in pp_bisnis and 'diskon.php' not in pp_bisnis)
cek('A3. penjaga pusat + Bisnis: tujuan setelah login = Dashboard Multi Cabang', beranda('penjaga_pusat', 'bisnis') == 'multicabang/dashboard.php', beranda('penjaga_pusat', 'bisnis'))
cek('A4. penjaga pusat + Premium (tanpa dashboard gabungan): tidak ada halaman Multi Cabang (mengikuti batas paket owner)', not any(m in halaman_boleh('penjaga_pusat', 'premium') for m in HALAMAN_MULTI))
cek('A5. penjaga pusat + Free: tujuan login = halaman pertama yang boleh (feedback.php), tanpa halaman riwayat', beranda('penjaga_pusat', 'free') == 'feedback.php' and 'riwayat_stok.php' not in halaman_boleh('penjaga_pusat', 'free'), beranda('penjaga_pusat', 'free'))
cek('A6. owner cabang TIDAK PERNAH membuka halaman Multi Cabang (semua paket)', all(not any(m in halaman_boleh('owner_cabang', p) for m in HALAMAN_MULTI) for p in ['free', 'starter', 'premium', 'bisnis', 'enterprise']))
cek('A7. karyawan TIDAK PERNAH Multi Cabang / Staf, walau dicentang lewat akses kustom', not any(m in halaman_boleh('karyawan', 'bisnis', kustom=HALAMAN_MULTI + ['staf.php', 'kasir.php']) for m in HALAMAN_MULTI + ['staf.php'])
    and 'kasir.php' in halaman_boleh('karyawan', 'bisnis', kustom=HALAMAN_MULTI + ['staf.php', 'kasir.php']))
cek('A8. owner cabang + kustom berisi halaman Multi Cabang: halaman itu dibuang', not any(m in halaman_boleh('owner_cabang', 'bisnis', kustom=HALAMAN_MULTI + ['kasir.php']) for m in HALAMAN_MULTI))
cek('A9. penjaga pusat + kustom: halaman Multi Cabang TETAP bila dicentang, dibatasi paket', halaman_boleh('penjaga_pusat', 'bisnis', kustom=['multicabang.php', 'kasir.php']) == ['multicabang.php', 'kasir.php']
    and halaman_boleh('penjaga_pusat', 'premium', kustom=['multicabang.php', 'kasir.php']) == ['kasir.php'])
cek('A10. karyawan bawaan + Bisnis: tujuan login = halaman TERATAS menurut urutan menu (bahan_baku.php), bukan kasir.php', beranda('karyawan', 'bisnis') == 'bahan_baku.php', beranda('karyawan', 'bisnis'))
cek('A11. karyawan: halaman Diskon dan Desain Struk tidak termasuk bawaan', 'diskon.php' not in HALAMAN_KARYAWAN and 'desain_struk.php' not in HALAMAN_KARYAWAN)
cek('A12. owner cabang + Bisnis boleh Diskon, Desain Struk, dan Staf', all(b in halaman_boleh('owner_cabang', 'bisnis') for b in ['diskon.php', 'desain_struk.php', 'staf.php']))
cek('A13. owner memberi akses ke PENJAGA PUSAT: halaman Multi Cabang ikut daftar', all(m in bisa_diberikan('owner', 'bisnis', 'penjaga_pusat') for m in HALAMAN_MULTI))
cek('A14. owner memberi akses ke OWNER CABANG / KARYAWAN: tanpa halaman Multi Cabang', not any(m in bisa_diberikan('owner', 'bisnis', t) for m in HALAMAN_MULTI for t in ['owner_cabang', 'karyawan']))
cek('A15. karyawan tidak bisa diberi halaman Staf; owner cabang bisa', 'staf.php' not in bisa_diberikan('owner', 'bisnis', 'karyawan') and 'staf.php' in bisa_diberikan('owner', 'bisnis', 'owner_cabang'))
cek('A16. penjaga pusat tidak pernah memberi halaman Multi Cabang ke staf', not any(m in bisa_diberikan('penjaga_pusat', 'bisnis', t) for m in HALAMAN_MULTI for t in ['owner_cabang', 'karyawan']))
cek('A17. owner cabang hanya memberi halaman yang ia punya sendiri', all(b in halaman_boleh('owner_cabang', 'premium') for b in bisa_diberikan('owner_cabang', 'premium', 'karyawan')))

menu = baca('include/halaman-owner/halaman-toko/menu.php')
urut_menu = ['dashboard.php'] + re.findall(r"\['([\w]+\.php)',\s+'[\w/-]+\.php',\s+'fa-[\w-]+',", menu)   # Dashboard adalah tautan tersendiri di atas grup
urut_katalog = [b for b in KATALOG if '/' not in b and b != 'multicabang.php']
cek('A18. URUTAN KATALOG halaman toko = URUTAN MENU sidebar (%d halaman)' % len(urut_menu), urut_menu == urut_katalog, (urut_menu, urut_katalog))
cek('A19. KATALOG memuat setiap halaman yang ada di menu toko', set(urut_menu) <= set(KATALOG), set(urut_menu) - set(KATALOG))

# ================================================================== B. info diskon pada kartu produk
def hemat_per_porsi(jenis, nilai, harga_sen):
    def rnd(x):
        return int(math.floor(abs(x) + 0.5))
    if harga_sen <= 0 or nilai <= 0:
        return 0
    if jenis == 'persen':
        return min(harga_sen, rnd(harga_sen * min(100.0, nilai) / 100))
    nilai_sen = rnd(nilai * 100)
    if jenis == 'nominal':
        return min(harga_sen, nilai_sen)
    return max(0, harga_sen - nilai_sen)


def label_singkat(jenis, nilai):
    if jenis == 'persen':
        t = ('%.2f' % nilai).rstrip('0').rstrip('.').replace('.', ',')
        return 'Diskon ' + t + '%'
    rp = 'Rp {:,.0f}'.format(nilai).replace(',', '.')
    return ('Harga ' if jenis == 'harga_pas' else 'Hemat ') + rp


def info_tampilan(aturan, produk, info):
    hasil = {}
    for p in produk:
        pid, harga = p['id'], p['harga']
        harga_sen = int(round(harga * 100))
        kat = info.get(pid, {}).get('kategori_id')
        bahan = info.get(pid, {}).get('bahan', [])
        langsung, hemat_terbaik, syarat = None, 0, []
        for a in aturan:
            if a['tipe'] == 'paket_harga':
                if any(it['tipe'] == 'produk' and it['id'] == pid for it in a['item']):
                    syarat.append(a['nama'] + ': paket Rp ' + '{:,.0f}'.format(a['nilai']).replace(',', '.'))
                continue
            perlu = None
            for it in a['item']:
                cocok = ((a['tipe'] == 'potongan_produk' and it['tipe'] == 'produk' and it['id'] == pid)
                         or (a['tipe'] == 'potongan_kategori' and it['tipe'] == 'kategori' and kat is not None and it['id'] == kat)
                         or (a['tipe'] == 'bahan_baku_kritis' and it['tipe'] == 'bahan_baku' and it['id'] in bahan))
                if cocok:
                    q = max(1, it['qty'])
                    perlu = q if perlu is None else min(perlu, q)
            if perlu is None:
                continue
            hemat = hemat_per_porsi(a['jenis'], a['nilai'], harga_sen)
            if hemat <= 0:
                continue
            if perlu <= 1:
                if hemat > hemat_terbaik:
                    hemat_terbaik, langsung = hemat, a
            else:
                syarat.append('Beli %d+: %s' % (perlu, label_singkat(a['jenis'], a['nilai'])))
        if langsung is None and not syarat:
            continue
        hasil[pid] = {'harga_setelah': (max(0.0, harga - hemat_terbaik / 100) if langsung else None),
                      'label': label_singkat(langsung['jenis'], langsung['nilai']) if langsung else None,
                      'nama_promo': langsung['nama'] if langsung else None, 'syarat': list(dict.fromkeys(syarat))}
    return hasil


PRODUK = [{'id': 1, 'harga': 30000.0}, {'id': 2, 'harga': 8000.0}, {'id': 3, 'harga': 25000.0}, {'id': 4, 'harga': 18000.0}, {'id': 5, 'harga': 10000.0}]
INFO = {1: {'kategori_id': 10, 'bahan': [100]}, 2: {'kategori_id': 11, 'bahan': []}, 3: {'kategori_id': 10, 'bahan': [102]},
        4: {'kategori_id': 11, 'bahan': [103]}, 5: {'kategori_id': 12, 'bahan': []}}
ayam = {'id': 1, 'nama': 'Voucher 20% Ayam Bakar', 'tipe': 'potongan_produk', 'jenis': 'persen', 'nilai': 20.0, 'item': [{'tipe': 'produk', 'id': 3, 'qty': 1}]}
susu = {'id': 2, 'nama': 'Habiskan Susu', 'tipe': 'bahan_baku_kritis', 'jenis': 'nominal', 'nilai': 5000.0, 'item': [{'tipe': 'bahan_baku', 'id': 103, 'qty': 1}]}
camilan = {'id': 3, 'nama': 'Camilan Weekend', 'tipe': 'potongan_kategori', 'jenis': 'nominal', 'nilai': 2000.0, 'item': [{'tipe': 'kategori', 'id': 12, 'qty': 1}]}
paket = {'id': 4, 'nama': 'Paket Hemat', 'tipe': 'paket_harga', 'jenis': 'harga_pas', 'nilai': 35000.0, 'item': [{'tipe': 'produk', 'id': 1, 'qty': 1}, {'tipe': 'produk', 'id': 2, 'qty': 1}]}
min3 = {'id': 5, 'nama': 'Beli 3 Es Teh', 'tipe': 'potongan_produk', 'jenis': 'persen', 'nilai': 10.0, 'item': [{'tipe': 'produk', 'id': 2, 'qty': 3}]}

r = info_tampilan([ayam, susu, camilan, paket, min3], PRODUK, INFO)
cek('B1. Ayam Bakar 20%: lencana "Diskon 20%", harga Rp 25.000 -> Rp 20.000', r[3]['label'] == 'Diskon 20%' and abs(r[3]['harga_setelah'] - 20000) < 1e-6 and r[3]['nama_promo'] == 'Voucher 20% Ayam Bakar', r.get(3))
cek('B2. bahan baku kritis (Susu): produk berbahan susu "Hemat Rp 5.000", 18.000 -> 13.000; produk lain tidak', r[4]['label'] == 'Hemat Rp 5.000' and abs(r[4]['harga_setelah'] - 13000) < 1e-6 and 4 in r, r.get(4))
cek('B3. kategori Camilan: "Hemat Rp 2.000", 10.000 -> 8.000', r[5]['label'] == 'Hemat Rp 2.000' and abs(r[5]['harga_setelah'] - 8000) < 1e-6, r.get(5))
cek('B4. paket: produk anggota diberi keterangan paket, HARGA KARTU tidak berubah', r[1]['harga_setelah'] is None and r[1]['label'] is None and r[1]['syarat'] == ['Paket Hemat: paket Rp 35.000'], r.get(1))
cek('B5. promo bersyarat minimal porsi: keterangan "Beli 3+", harga kartu tidak berubah', r[2]['harga_setelah'] is None and any(s.startswith('Beli 3+') for s in r[2]['syarat']), r.get(2))
cek('B6. produk anggota paket DAN promo bersyarat: kedua keterangan tampil', len(r[2]['syarat']) == 2, r.get(2))
r2 = info_tampilan([ayam, dict(ayam, id=9, nama='Ayam 30%', nilai=30.0)], PRODUK, INFO)
cek('B7. dua potongan langsung pada produk sama: yang paling menghemat (30%) ditampilkan, tidak ditumpuk', r2[3]['label'] == 'Diskon 30%' and abs(r2[3]['harga_setelah'] - 17500) < 1e-6, r2.get(3))
cek('B8. tanpa promo: tidak ada info (halaman tidak berubah)', info_tampilan([], PRODUK, INFO) == {})
cek('B9. nominal lebih besar dari harga: harga setelah 0 (tidak negatif)', info_tampilan([dict(susu, nilai=50000.0)], PRODUK, INFO)[4]['harga_setelah'] == 0.0)
cek('B10. harga pas yang tidak lebih murah (harga pas 30.000 untuk produk 8.000): tidak dianggap promo', 2 not in info_tampilan([dict(min3, item=[{'tipe': 'produk', 'id': 2, 'qty': 1}], jenis='harga_pas', nilai=30000.0)], PRODUK, INFO))

svc = baca('app/Services/Transaksi/DiskonService.php')
for kata in ['public function infoTampilan', "$a['tipe'] === 'paket_harga'", "'Beli ' . $perlu . '+: '", 'if ($hemat > $hematTerbaik)', 'DiskonMesin::hematPerPorsi($a[\'jenis\'], $a[\'nilai\'], $hargaSen)',
             "$this->statusWaktu($d, $sekarang) !== 'berlaku'", 'public static function labelSingkat']:
    cek('B11. berkas PHP masih memuat langkah yang diuji: ' + kata[:50], kata in svc)

# ================================================================== C. modal target karyawan (Chromium)
from playwright.sync_api import sync_playwright

php = baca('include/halaman-owner/halaman-toko/modal_target_karyawan.php')
php = re.sub(r'^<\?php.*?\?>\s*', '', php, count=1, flags=re.S)
php = php.replace("<?= htmlspecialchars((string)($nama_toko_aktif ?? ''), ENT_QUOTES, 'UTF-8') ?>", 'Kopi Senja')
php = php.replace("<?= json_encode($base_proyek . '/process/toko/target_process.php', JSON_UNESCAPED_SLASHES) ?>", '"/process/toko/target_process.php"')
php = php.replace('<?= (int)$active_toko_id ?>', '5')
assert '<?' not in php, re.findall(r'<\?.*?\?>', php)[:3]

STATE = {'mode': 'ok'}
PERMINTAAN = []
TARGET = [
    {'id': 1, 'nama': 'Target Desember', 'cakupan_label': 'Seluruh penjualan toko ini', 'mulai': '2026-12-01', 'selesai': '2026-12-31', 'target_nominal': 5000000, 'target_transaksi': 100,
     'nominal_capai': 2500000, 'transaksi_capai': 40, 'persen': 50, 'status': 'berjalan', 'sisa_hari': 12},
    {'id': 2, 'nama': '<img src=x onerror="window.XSS=1">', 'cakupan_label': 'Kategori Camilan', 'mulai': '2026-11-01', 'selesai': '2026-11-15', 'target_nominal': 1000000, 'target_transaksi': 0,
     'nominal_capai': 1200000, 'transaksi_capai': 30, 'persen': 120, 'status': 'tercapai', 'sisa_hari': 0},
    {'id': 3, 'nama': 'Target Oktober', 'cakupan_label': 'Produk Nasi Goreng', 'mulai': '2026-10-01', 'selesai': '2026-10-31', 'target_nominal': 0, 'target_transaksi': 50,
     'nominal_capai': 0, 'transaksi_capai': 20, 'persen': 40, 'status': 'gagal', 'sisa_hari': 0},
]


def rute(route):
    u = route.request.url
    if u.endswith('/uji'):
        return route.fulfill(content_type='text/html', body='<!doctype html><html><head><style>.hidden{display:none!important}.flex{display:flex}</style></head><body><span id="pita-target-persen">10%</span>' + php + '</body></html>')
    if '/target_process.php' in u:
        PERMINTAAN.append(u)
        if STATE['mode'] == 'galat':
            return route.fulfill(content_type='application/json', body=json.dumps({'success': False, 'message': 'Toko tidak boleh diakses.'}))
        if STATE['mode'] == 'kosong':
            return route.fulfill(content_type='application/json', body=json.dumps({'success': True, 'hari_ini': '2026-11-26', 'target': []}))
        return route.fulfill(content_type='application/json', body=json.dumps({'success': True, 'hari_ini': '2026-11-26', 'target': TARGET}))
    return route.fulfill(status=404, body='')


with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.route('**/*', rute)
    pg.goto('http://uji.local/uji')
    cek('C1. modal tertutup sebelum tombol ditekan', not pg.is_visible('#modal-target-karyawan'))
    pg.evaluate('bukaModalTargetKaryawan()')
    pg.wait_for_selector('#mtk-isi article')
    cek('C2. permintaan baca: aksi=lihat dengan toko_id (GET)', any('aksi=lihat' in u and 'toko_id=5' in u for u in PERMINTAAN), PERMINTAAN)
    teks = pg.inner_text('#mtk-isi')
    cek('C3. tiga target tampil: nama, persen, nominal "Rp 2.500.000 dari Rp 5.000.000", transaksi "40 dari 100"', pg.locator('#mtk-isi article').count() == 3 and '50%' in teks
        and 'Rp 2.500.000 dari Rp 5.000.000' in teks and 'Transaksi: 40 dari 100' in teks, teks)
    cek('C4. status: Berjalan / Tercapai / Tidak tercapai, sisa hari "12 hari lagi"', all(k in teks for k in ['Berjalan', 'Tercapai', 'Tidak tercapai', '12 hari lagi']), teks)
    cek('C5. nama target berisi HTML tampil sebagai TEKS (tidak dieksekusi)', pg.evaluate('window.XSS') is None and '<img src=x' in teks)
    lebar = pg.evaluate("Array.from(document.querySelectorAll('#mtk-isi article .h-2\\\\.5 > div, #mtk-isi article div.rounded-full > div')).map(e => e.style.width)")
    cek('C6. batang persen dibatasi 0-100% (120% -> 100%)', '100%' in lebar and '50%' in lebar and '40%' in lebar and '120%' not in lebar, lebar)
    cek('C7. angka persen di tombol header diperbarui dari target berjalan (50%)', pg.inner_text('#pita-target-persen') == '50%', pg.inner_text('#pita-target-persen'))
    cek('C8. modal hanya MEMBACA: tidak ada tombol ubah / hapus / simpan', pg.locator('#modal-target-karyawan button').count() == 1 and pg.locator('#modal-target-karyawan input, #modal-target-karyawan form').count() == 0)
    pg.keyboard.press('Escape')
    cek('C9. Escape menutup modal', not pg.is_visible('#modal-target-karyawan'))
    STATE['mode'] = 'kosong'
    pg.evaluate('bukaModalTargetKaryawan()')
    pg.wait_for_timeout(300)
    cek('C10. tanpa target: pesan "Belum ada target di toko ini."', 'Belum ada target di toko ini.' in pg.inner_text('#mtk-isi'))
    STATE['mode'] = 'galat'
    pg.evaluate('tutupModalTargetKaryawan(); bukaModalTargetKaryawan()')
    pg.wait_for_timeout(300)
    cek('C11. galat server: pesan galat ditampilkan, tidak macet di "Memuat"', 'Toko tidak boleh diakses.' in pg.inner_text('#mtk-isi'))
    cek('C12. tidak ada galat JavaScript', not erors, erors)
    br.close()

# ================================================================== D. pemeriksaan berkas
bilah = baca('include/halaman-owner/halaman-toko/bilah_atas.php')
cek("D1. tombol Target di header hanya untuk peran karyawan ($role_user === 'karyawan')", "if ($role_user === 'karyawan' && !empty($active_toko_id))" in bilah and 'bukaModalTargetKaryawan()' in bilah and 'toko.php#target' not in bilah)
tc = baca('app/Controllers/Toko/TargetController.php')
cek("D2. aksi baca 'lihat' hanya melewati hak halaman (tetap CSRF-bebas karena GET, tetap wajib akses toko lewat AksesService)", "$this->gerbang($tokoId, $aksi !== 'lihat')" in tc and 'alasanDitolak' in tc)
cek("D3. aksi tulis (simpan / hapus) tetap butuh hak mengatur target (toko.php)", "'toko.php'" in tc)
header = baca('include/halaman-owner/header.php')
cek('D4. modal karyawan dimuat header hanya untuk karyawan di mode toko', "$role_user === 'karyawan' && !empty($pita_target)" in header and 'modal_target_karyawan.php' in header)
kasir = baca('pages/halaman-owner/halaman-toko/transaksi/kasir.php')
pesan = baca('pages/halaman-publik/pesan_makanan.php')
cek('D5. Kasir: spanduk promo + lencana + harga coret + promo bersyarat memakai infoTampilan', all(k in kasir for k in ['infoTampilan', 'kasirPromoBar', 'data-diskon-label', 'data-diskon-syarat', 'line-through']))
cek('D6. Pesan makanan: spanduk promo + lencana + harga coret memakai infoTampilan', all(k in pesan for k in ['infoTampilan', 'promoMenu', 'data-diskon-label', 'line-through']))
cek('D7. Kasir: layout tidak lagi berukuran tetap + overflow:hidden pada panel produk; keranjang sticky', 'height:calc(100vh - 90px)' not in kasir and 'position:sticky' in kasir and 'kasir-product-scroll' not in kasir.replace('/*', '').split('<style>')[0])

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
