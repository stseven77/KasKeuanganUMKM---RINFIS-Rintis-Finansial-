"""
tools/uji/uji_modal_bahan_resep.py (19-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji modal Tambah / Edit Bahan Baku (markup ASLI dari include/halaman-owner/halaman-toko/modal_bahan_baku.php, tag PHP dibuang)
dan JS ASLI assets/js/halaman-owner/bahan_baku_resep.js di Chromium:
  1. Tambah: judul, aksi=tambah, area resep tersembunyi, stok berlabel "Stok Awal"
  2. Centang "punya resep": area tampil, 1 baris otomatis, satuan hasil mengikuti kolom satuan
  3. Data form yang terkirim: resep_bahan_id[] / resep_jumlah[] / resep_satuan[] sejajar, punya_resep=1, hasil_per_produksi
  4. Validasi browser: bahan dobel, jumlah kosong, hasil 0, resep kosong ditolak
  5. Edit bahan beresep: kolom terisi, satuan terkunci, ringkasan stok tampil, komponen jadi baris, dirinya tidak ada di pilihan komponen
  6. Edit bahan tanpa resep: satuan bisa diubah, tanpa ringkasan, area resep tersembunyi
  7. Bahan baru cepat: fetch dicegat; opsi baru masuk ke semua dropdown dan terpilih di baris kosong
  8. Escape menutup modal paling atas dulu
Jalankan dari folder proyek:  python3 tools/uji/uji_modal_bahan_resep.py .
"""
import json
import re
import sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
modal = open(ROOT + 'include/halaman-owner/halaman-toko/modal_bahan_baku.php', encoding='utf-8').read()
js = open(ROOT + 'assets/js/halaman-owner/bahan_baku_resep.js', encoding='utf-8').read()

modal = modal.replace('<?= $input_cls ?>', 'w-full')
modal = re.sub(r'<\?php foreach \(\\App\\Services\\ProdukInventaris\\SatuanService::satuanResepList\(\).*?<\?php endforeach; \?>',
               '<option value="gram">gram</option><option value="ml">ml</option><option value="butir">butir</option>', modal, flags=re.S)
modal = re.sub(r'<\?= \(int\)\$active_toko_id \?>', '1', modal)
modal = re.sub(r'<\?php.*?\?>', '', modal, flags=re.S)
modal = re.sub(r'<\?=.*?\?>', '', modal, flags=re.S)
assert '<?' not in modal, 'masih ada tag PHP'

DATA = {
    'komponen_opsi': [
        {'id': 3, 'nama': 'Air', 'satuan': 'ml', 'punya_resep': False},
        {'id': 4, 'nama': 'Jahe', 'satuan': 'gram', 'punya_resep': False},
        {'id': 5, 'nama': 'Air Jahe', 'satuan': 'ml', 'punya_resep': True},
        {'id': 6, 'nama': 'Gula', 'satuan': 'gram', 'punya_resep': False},
    ],
    'items': {
        '5': {'id': 5, 'nama': 'Air Jahe', 'satuan': 'ml', 'stok': 500, 'punya_resep': True, 'hasil': 2000,
              'komponen': [{'id': 4, 'jumlah': 200}, {'id': 3, 'jumlah': 2000}],
              'oto': {'stok_siap': 500, 'batch_kapasitas': 3, 'jumlah_kapasitas': 6000, 'tersedia': 6500, 'pembatas': 'Jahe'}},
        '6': {'id': 6, 'nama': 'Gula', 'satuan': 'gram', 'stok': 3000, 'punya_resep': False, 'hasil': 0, 'komponen': [], 'oto': None},
    },
}

HTML = f"""<!doctype html><html><body>{modal}
<script type="application/json" id="bb-data">{json.dumps(DATA)}</script>
<script>{js}</script></body></html>"""

with sync_playwright() as p:
    br = p.chromium.launch()
    pg = br.new_page()
    galat = []
    dialog = []
    pg.on('pageerror', lambda e: galat.append(str(e)))
    pg.on('dialog', lambda d: (dialog.append(d.message), d.accept()))
    pg.set_content(HTML)
    pg.wait_for_timeout(150)

    vis = lambda sel: pg.eval_on_selector(sel, "e => !e.classList.contains('hidden')")
    form = lambda: pg.evaluate("""() => { const fd = new FormData(document.getElementById('form-bahan')); const o = {}; fd.forEach((v, k) => { (o[k] = o[k] || []).push(v); }); return o; }""")

    # 1. tambah
    pg.evaluate('bukaModalBahan(0)')
    assert vis('#modal-bahan')
    assert pg.inner_text('#bb-judul') == 'Tambah Bahan Baku'
    assert pg.input_value('#bb-aksi') == 'tambah' and pg.input_value('#bb-id') == '0'
    assert pg.inner_text('#bb-stok-label') == 'Stok Awal'
    assert not vis('#bb-resep-wrap'), 'resep tersembunyi (resep tidak wajib)'
    assert not pg.is_checked('#bb-punya-resep')
    print('OK  1. tambah: judul, aksi=tambah, stok awal, area resep tersembunyi')

    # 2. centang resep
    pg.fill('#bb-satuan', 'ml')
    pg.check('#bb-punya-resep')
    assert vis('#bb-resep-wrap')
    assert pg.locator('#bb-resep-container .rb-baris').count() == 1
    assert pg.inner_text('#bb-hasil-satuan') == 'ml'
    pg.fill('#bb-satuan', 'liter')
    assert pg.inner_text('#bb-hasil-satuan') == 'liter'
    print('OK  2. centang resep: 1 baris otomatis, satuan hasil mengikuti kolom satuan')

    # 3. isi dan lihat data form
    pg.fill('#bb-nama', 'Sirup Jahe')
    pg.fill('#bb-satuan', 'ml')
    pg.fill('#bb-stok', '0')
    pg.fill('#bb-hasil', '2000')
    pg.select_option('#bb-resep-container .rb-baris:nth-child(1) select', '4')
    pg.fill('#bb-resep-container .rb-baris:nth-child(1) input[name="resep_jumlah[]"]', '200')
    pg.evaluate('tambahBarisResep()')
    pg.select_option('#bb-resep-container .rb-baris:nth-child(2) select', '3')
    pg.fill('#bb-resep-container .rb-baris:nth-child(2) input[name="resep_jumlah[]"]', '2000')
    d = form()
    assert d['punya_resep'] == ['1'] and d['hasil_per_produksi'] == ['2000'] and d['action_bahan'] == ['tambah'], d
    assert d['resep_bahan_id[]'] == ['4', '3'] and d['resep_jumlah[]'] == ['200', '2000'], d
    assert d['resep_satuan[]'] == ['gram', 'ml'], d
    assert 'resep_konversi_aktif[]' not in d, 'tanpa konversi di form bahan baku'
    print('OK  3. data form: array bahan/jumlah/satuan sejajar, punya_resep=1, hasil_per_produksi=2000')

    # 4. validasi browser (tidak mengirim)
    cek = lambda: pg.evaluate("() => { let diblok = false; const e = { preventDefault() { diblok = true; } }; const ok = periksaFormBahan(e); return [ok, diblok]; }")
    assert cek() == [True, False], 'resep valid lolos'
    pg.select_option('#bb-resep-container .rb-baris:nth-child(2) select', '4')
    assert cek() == [False, True] and 'sekali' in dialog[-1], dialog
    pg.select_option('#bb-resep-container .rb-baris:nth-child(2) select', '3')
    pg.fill('#bb-resep-container .rb-baris:nth-child(2) input[name="resep_jumlah[]"]', '')
    assert cek() == [False, True] and 'Lengkapi' in dialog[-1], dialog
    pg.fill('#bb-resep-container .rb-baris:nth-child(2) input[name="resep_jumlah[]"]', '2000')
    pg.fill('#bb-hasil', '0')
    assert cek() == [False, True] and 'hasil per 1 batch' in dialog[-1], dialog
    pg.fill('#bb-hasil', '2000')
    pg.evaluate("document.querySelectorAll('#bb-resep-container .rb-hapus').forEach(b => b.click())")
    assert pg.locator('#bb-resep-container .rb-baris').count() == 1, 'baris terakhir dikosongkan, bukan dihapus'
    assert cek() == [False, True] and 'minimal memiliki satu bahan' in dialog[-1], dialog
    pg.uncheck('#bb-punya-resep')
    assert cek() == [True, False], 'tanpa resep selalu lolos'
    print('OK  4. validasi: bahan dobel, jumlah kosong, hasil 0, resep kosong ditolak; tanpa resep lolos')

    # 5. edit bahan beresep
    pg.evaluate('bukaModalBahan(5)')
    assert pg.input_value('#bb-aksi') == 'edit' and pg.input_value('#bb-id') == '5'
    assert pg.inner_text('#bb-judul') == 'Edit Bahan Baku' and pg.inner_text('#bb-stok-label') == 'Stok Siap'
    assert pg.input_value('#bb-nama') == 'Air Jahe' and pg.input_value('#bb-stok') == '500' and pg.input_value('#bb-hasil') == '2000'
    assert pg.eval_on_selector('#bb-satuan', 'e => e.readOnly'), 'satuan terkunci'
    assert pg.is_checked('#bb-punya-resep') and vis('#bb-resep-wrap') and vis('#bb-info')
    assert 'Tersedia total' in pg.inner_text('#bb-info-isi') and '6500' in pg.inner_text('#bb-info-isi')
    assert pg.locator('#bb-resep-container .rb-baris').count() == 2
    ids = pg.evaluate("Array.from(document.querySelectorAll('#bb-resep-container select')[0].options).map(o => o.value)")
    assert '5' not in ids and '4' in ids, ids
    d = form()
    assert d['resep_bahan_id[]'] == ['4', '3'] and d['resep_jumlah[]'] == ['200', '2000'], d
    print('OK  5. edit bahan beresep: kolom terisi, satuan terkunci, ringkasan, 2 komponen, dirinya tidak jadi pilihan')

    # 6. edit bahan tanpa resep
    pg.evaluate('bukaModalBahan(6)')
    assert not pg.eval_on_selector('#bb-satuan', 'e => e.readOnly')
    assert not pg.is_checked('#bb-punya-resep') and not vis('#bb-resep-wrap') and not vis('#bb-info')
    assert pg.locator('#bb-resep-container .rb-baris').count() == 0
    assert 'punya_resep' not in form(), 'kotak tidak dicentang tidak mengirim punya_resep (server menghapus resep bila ada)'
    print('OK  6. edit bahan tanpa resep: satuan bisa diubah, tanpa ringkasan, tanpa baris resep')

    # 7. bahan baru cepat
    pg.evaluate('bukaModalBahan(0)')
    pg.check('#bb-punya-resep')
    pg.evaluate("""() => { window.fetch = () => Promise.resolve({ text: () => Promise.resolve(JSON.stringify({status: 'success', data: {id: 99, nama_item: 'Serai', satuan: 'gram', stok: 0, punya_resep: false}})) }); }""")
    pg.evaluate('bukaModalBahanBaru()')
    assert vis('#modal-bahan-baru')
    pg.fill('#bbb-nama', 'Serai')
    pg.click('#bbb-submit')
    pg.wait_for_timeout(250)
    assert not vis('#modal-bahan-baru'), 'modal cepat tertutup'
    assert pg.eval_on_selector('#bb-resep-container .rb-baris select', 'e => e.value') == '99', 'terpilih di baris kosong'
    assert pg.inner_text('#bb-resep-container .rb-baris .rb-satuan') == 'gram'
    pg.evaluate('tambahBarisResep()')
    ada = pg.evaluate("Array.from(document.querySelectorAll('#bb-resep-container .rb-baris')[1].querySelector('select').options).some(o => o.value === '99')")
    assert ada, 'bahan baru ikut tersedia di baris yang dibuat sesudahnya'
    print('OK  7. bahan baru cepat: masuk dropdown, terpilih di baris kosong, tersedia di baris berikutnya')

    # 8. Escape
    pg.evaluate('bukaModalBahanBaru()')
    pg.keyboard.press('Escape')
    assert not vis('#modal-bahan-baru') and vis('#modal-bahan'), 'Escape menutup modal cepat dulu'
    pg.keyboard.press('Escape')
    assert not vis('#modal-bahan')
    print('OK  8. Escape menutup modal paling atas dulu')

    assert not galat, galat
    br.close()
print('\nSEMUA UJI MODAL BAHAN RESEP LOLOS')
