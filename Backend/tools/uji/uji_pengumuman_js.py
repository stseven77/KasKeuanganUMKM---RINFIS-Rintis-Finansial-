"""
tools/uji/uji_pengumuman_js.py (24-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_pengumuman_js.py .   (butuh playwright + Chromium)

Menjalankan assets/js/halaman-admin/pengumuman.js ASLI di Chromium dengan markup yang diambil dari
pages/halaman-admin/pengumuman_admin.php (blok PHP dirender sederhana: daftar peran dibuat, ekspresi <?= ?> dikosongkan).
kirimAdmin() (footer admin) diganti tiruan yang meniru aturan server. Yang diuji: JS dan kecocokan id dengan markup PHP,
BUKAN PHP-nya (PengumumanService tidak dijalankan di sandbox).
"""
import re, sys, json, os
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
php = open(ROOT + 'pages/halaman-admin/pengumuman_admin.php', encoding='utf-8').read()
js = open(ROOT + 'assets/js/halaman-admin/pengumuman.js', encoding='utf-8').read()

# ---- id yang dipakai JS harus ada di markup PHP
ids_js = set(re.findall(r"el\('([\w-]+)'\)", js)) | {'subjek', 'isi'}
ids_php = set(re.findall(r'id="([\w-]+)"', php))
hilang = ids_js - ids_php
assert not hilang, 'id dipakai JS tetapi tidak ada di PHP: %s' % hilang
kelas_js = set(re.findall(r"'\.([\w-]+)", js)) | {'cek-peran', 'aksi-peran'}
for k in ('cek-peran', 'aksi-peran'):
    assert 'class="' in php and k in php, k
print('id JS cocok dengan markup PHP:', len(ids_js))

# ---- render markup PHP sederhana
html = php[php.index('<main'):]
html = re.sub(r'<\?php if .*?<\?php endif; \?>', '', html, flags=re.S)
peran = [('owner', 'Owner Utama', 2), ('owner_cabang', 'Owner Cabang', 3), ('karyawan', 'Karyawan', 5), ('super_admin', 'Super Admin', 1)]
kartu = ''.join('<label><input type="checkbox" class="cek-peran" value="%s"> %s <span>%d akun</span></label>' % p[:3] for p in peran)
html = re.sub(r'<\?php foreach .*?<\?php endforeach; \?>', kartu, html, count=1, flags=re.S)
html = re.sub(r'<script>window\.PENGUMUMAN_CFG.*?</script>', '', html, flags=re.S)
html = re.sub(r'<script src=.*?</script>', '', html, flags=re.S)
html = re.sub(r'<\?=.*?\?>', '', html, flags=re.S)
html = re.sub(r'<\?php.*?\?>', '', html, flags=re.S)
assert '<?' not in html, 'masih ada tag PHP'

CFG = {'jumlah': {p[0]: p[2] for p in peran}, 'label': {p[0]: p[1] for p in peran}, 'maks': 10, 'maksSubjek': 150, 'maksIsi': 5000, 'siap': True, 'berjalan': None}

SHIM = """
window.PANGGILAN = [];
window.SERVER = { pinBenar: '1234', total: 25, posisi: 0, terkirim: 0, gagal: 0, putusSekali: false, tolakBatch: false, gagalAlamat: ['<img src=x onerror="window.XSS=1">@x.id', 'b@x.id'] };
async function kirimAdmin(data) {
  window.PANGGILAN.push(JSON.parse(JSON.stringify(data)));
  const S = window.SERVER;
  if (data.aksi === 'kirim_uji') return { success: true, message: 'Email uji dikirim ke admin@x.id.' };
  if (data.aksi === 'mulai_pengumuman') {
    if (data.pin !== S.pinBenar) return { success: false, message: 'PIN salah. Sisa percobaan: 4.' };
    S.posisi = 0; S.terkirim = 0; S.gagal = 0;
    return { success: true, message: 'Pengiriman dimulai.', tanda: 'abc123', total: S.total, dilewati: 1 };
  }
  if (data.aksi === 'kirim_batch') {
    if (S.tolakBatch) return { success: false, message: 'Tidak ada pengiriman yang berjalan.' };
    if (S.putusSekali && S.posisi >= 10) { S.putusSekali = false; throw new Error('jaringan putus'); }
    const n = Math.min(10, S.total - S.posisi);
    S.posisi += n; S.gagal = S.posisi >= S.total ? 2 : 0; S.terkirim = S.posisi - S.gagal;
    const selesai = S.posisi >= S.total;
    return { success: true, selesai, dihentikan: false, total: S.total, diproses: S.posisi, terkirim: S.terkirim, gagal: S.gagal, dilewati: 1,
             daftar_gagal: selesai ? S.gagalAlamat : [], pesan: selesai ? 'Pengiriman selesai.' : '' };
  }
  if (data.aksi === 'batal_pengumuman') return { success: true, message: 'Pengiriman dibatalkan.' };
  return { success: false, message: 'Aksi tidak dikenali.' };
}
"""

def halaman(cfg):
    return ('<!doctype html><html><head><style>.hidden{display:none}.flex{display:flex}</style></head><body>' + html + '<script>window.PENGUMUMAN_CFG=' + json.dumps(cfg) + ';</script><script>' + SHIM + '</script><script>' + js + '</script></body></html>')

def terlihat(pg, sel): return not pg.locator(sel).evaluate('e => e.classList.contains("hidden")')
def aksi(pg): return [p['aksi'] for p in pg.evaluate('window.PANGGILAN')]

with sync_playwright() as p:
    b = p.chromium.launch()
    pg = b.new_page()
    galat_konsol = []
    pg.on('pageerror', lambda e: galat_konsol.append(str(e)))
    pg.set_content(halaman(CFG))

    # 1. awal: tombol mati, ringkasan kosong
    assert pg.locator('#tombol-kirim').is_disabled() and pg.locator('#tombol-uji').is_disabled()
    assert 'Belum ada peran' in pg.inner_text('#ringkas-penerima')

    # 2. pilih peran + isi pesan
    pg.check('.cek-peran[value="owner"]'); pg.check('.cek-peran[value="karyawan"]')
    assert '7 penerima' in pg.inner_text('#ringkas-penerima'), pg.inner_text('#ringkas-penerima')
    assert pg.locator('#tombol-kirim').is_disabled()            # pesan belum diisi
    pg.fill('#subjek', 'Pemeliharaan Sabtu'); pg.fill('#isi', 'Baris satu.\n\nBaris dua <b>tebal</b>')
    assert pg.locator('#tombol-kirim').is_enabled() and pg.locator('#tombol-uji').is_enabled()
    assert pg.inner_text('#pv-subjek') == 'Pemeliharaan Sabtu'
    assert 'Halo, Nama Penerima.' in pg.inner_text('#pv-isi') and '<b>tebal</b>' in pg.inner_text('#pv-isi')   # tampil apa adanya
    assert pg.evaluate('document.querySelector("#pv-isi b")') is None
    assert pg.inner_text('#cnt-subjek').startswith('18/')
    print('pilih peran, hitungan, pratinjau aman: OK')

    # 3. melebihi batas (maks 10): owner 2 + oc 3 + karyawan 5 + admin 1 = 11
    pg.click('#pilih-semua')
    assert pg.locator('#tombol-kirim').is_disabled() and terlihat(pg, '#peringatan-batas')
    assert 'batas 10' in pg.inner_text('#peringatan-batas')
    pg.click('#kosongkan')
    assert pg.locator('#tombol-kirim').is_disabled() and not terlihat(pg, '#peringatan-batas')
    pg.check('.cek-peran[value="owner"]'); pg.check('.cek-peran[value="karyawan"]')
    print('batas penerima: OK')

    # 4. email uji
    pg.click('#tombol-uji'); pg.wait_for_function("document.querySelector('#pesan-aksi').textContent.includes('admin@x.id')")
    uji = pg.evaluate('window.PANGGILAN')[-1]
    assert uji == {'aksi': 'kirim_uji', 'subjek': 'Pemeliharaan Sabtu', 'isi': 'Baris satu.\n\nBaris dua <b>tebal</b>'}, uji
    print('email uji: OK')

    # 5. kirim: modal, PIN kosong, PIN salah, PIN benar -> batch sampai selesai
    pg.click('#tombol-kirim')
    assert pg.locator('#modal-kirim').is_visible()
    assert '7 penerima' in pg.inner_text('#konfirmasi-ringkas') and 'Owner Utama, Karyawan' in pg.inner_text('#konfirmasi-ringkas')
    pg.click('#tombol-konfirmasi'); assert 'Isi PIN' in pg.inner_text('#pesan-modal')
    n0 = len(aksi(pg))
    pg.fill('#pin-kirim', '0000'); pg.click('#tombol-konfirmasi')
    pg.wait_for_function("document.querySelector('#pesan-modal').textContent.includes('PIN salah')")
    assert pg.locator('#modal-kirim').is_visible() and aksi(pg)[n0:] == ['mulai_pengumuman']
    pg.fill('#pin-kirim', '1234'); pg.click('#tombol-konfirmasi')
    pg.wait_for_function("document.querySelector('#pesan-progres').textContent.includes('selesai')")
    mulai = [x for x in pg.evaluate('window.PANGGILAN') if x['aksi'] == 'mulai_pengumuman'][-1]
    assert mulai['peran'] == ['owner', 'karyawan'] and mulai['pin'] == '1234' and mulai['subjek'] == 'Pemeliharaan Sabtu', mulai
    batch = [x for x in pg.evaluate('window.PANGGILAN') if x['aksi'] == 'kirim_batch']
    assert len(batch) == 3 and all(x == {'aksi': 'kirim_batch', 'tanda': 'abc123'} for x in batch), batch   # 25 penerima = 10+10+5, tanpa alamat dari browser
    assert '25 dari 25 (100%)' in pg.inner_text('#teks-progres')
    assert pg.inner_text('#hitung-terkirim') == '23' and pg.inner_text('#hitung-gagal') == '2' and pg.inner_text('#hitung-dilewati') == '1'
    assert pg.evaluate('window.XSS') is None                         # alamat jahat tampil sebagai teks
    assert 'onerror' in pg.inner_text('#daftar-gagal') and 'b@x.id' in pg.inner_text('#daftar-gagal')
    assert not pg.locator('#modal-kirim').is_visible()
    assert pg.locator('#subjek').is_enabled() and pg.locator('.cek-peran').first.is_enabled()   # kunci dilepas setelah selesai
    assert pg.locator('#tombol-lanjut').is_hidden() and pg.locator('#tombol-batal').is_hidden()   # tombol disembunyikan setelah selesai
    print('alur kirim bertahap + PIN + daftar gagal aman: OK')

    # 6. jaringan putus di tengah jalan -> Lanjutkan
    pg.evaluate("window.SERVER.putusSekali = true; window.PANGGILAN = [];")
    pg.click('#tombol-kirim'); pg.fill('#pin-kirim', '1234'); pg.click('#tombol-konfirmasi')
    pg.wait_for_function("document.querySelector('#tombol-lanjut') && !document.querySelector('#tombol-lanjut').classList.contains('hidden')")
    assert 'terputus' in pg.inner_text('#pesan-progres') and pg.locator('#subjek').is_disabled()
    pg.click('#tombol-lanjut')
    pg.wait_for_function("document.querySelector('#pesan-progres').textContent.includes('selesai')")
    assert '25 dari 25' in pg.inner_text('#teks-progres') and pg.locator('#subjek').is_enabled()
    print('putus + lanjutkan: OK')

    # 7. batal
    pg.evaluate("window.SERVER.putusSekali = true; window.PANGGILAN = [];")
    pg.click('#tombol-kirim'); pg.fill('#pin-kirim', '1234'); pg.click('#tombol-konfirmasi')
    pg.wait_for_function("!document.querySelector('#tombol-lanjut').classList.contains('hidden')")
    pg.once('dialog', lambda d: d.accept())
    pg.click('#tombol-batal')
    pg.wait_for_function("document.querySelector('#pesan-progres').textContent.includes('dibatalkan')")
    assert aksi(pg)[-1] == 'batal_pengumuman' and pg.locator('#isi').is_enabled()
    print('batal: OK')

    # 8. server menolak batch (sesi hilang) -> berhenti, tanpa lanjut
    pg.evaluate("window.SERVER.tolakBatch = true; window.PANGGILAN = [];")
    pg.click('#tombol-kirim'); pg.fill('#pin-kirim', '1234'); pg.click('#tombol-konfirmasi')
    pg.wait_for_function("document.querySelector('#pesan-progres').textContent.includes('Tidak ada pengiriman')")
    assert pg.locator('#isi').is_enabled() and aksi(pg).count('kirim_batch') == 1
    print('sesi hilang -> berhenti: OK')

    # 9. Escape menutup modal
    pg.evaluate("window.SERVER.tolakBatch = false")
    pg.click('#tombol-kirim'); assert pg.locator('#modal-kirim').is_visible()
    pg.keyboard.press('Escape'); assert not pg.locator('#modal-kirim').is_visible()

    # 10. halaman dimuat ulang saat ada pengiriman tertinggal
    cfg2 = dict(CFG, berjalan={'tanda': 'zzz', 'total': 40, 'diproses': 10, 'terkirim': 9, 'gagal': 1, 'dilewati': 0, 'subjek': 'Lama', 'peran': ['Owner Utama']})
    pg2 = b.new_page(); pg2.on('pageerror', lambda e: galat_konsol.append(str(e)))
    pg2.set_content(halaman(cfg2))
    assert pg2.locator('#panel-progres').is_visible() and pg2.locator('#tombol-lanjut').is_visible()
    assert '10 dari 40 (25%)' in pg2.inner_text('#teks-progres') and 'Lama' in pg2.inner_text('#pesan-progres')
    assert pg2.locator('#subjek').is_disabled()
    print('pengiriman tertinggal setelah muat ulang: OK')

    # 11. email belum siap -> tombol tetap mati
    pg3 = b.new_page(); pg3.set_content(halaman(dict(CFG, siap=False)))
    pg3.check('.cek-peran[value="owner"]'); pg3.fill('#subjek', 'x'); pg3.fill('#isi', 'y')
    assert pg3.locator('#tombol-kirim').is_disabled() and pg3.locator('#tombol-uji').is_disabled()
    print('email belum siap: OK')

    assert not galat_konsol, galat_konsol
    b.close()
print('LULUS uji_pengumuman_js')
