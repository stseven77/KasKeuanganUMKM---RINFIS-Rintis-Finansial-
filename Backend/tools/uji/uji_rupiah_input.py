"""
tools/uji/uji_rupiah_input.py (26-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_rupiah_input.py .     (butuh playwright + chromium)

Menguji assets/js/umum/rupiah.js ASLI di Chromium:
  tampilan berformat saat mengetik, angka mentah lewat .value / FormData, kursor, nilai dari kode, desimal, tanpa awalan Rp, reset form,
  ganti mode persen <-> rupiah, kembaran tersembunyi memegang name, pendengar 'input' lama membaca angka mentah, pemasangan input dinamis,
  dan pemasangan di setiap halaman yang memuat input harga (data-rupiah terpasang + skrip dimuat).
"""
import json
import re
import sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
gagal = 0


def cek(nama, kondisi, info=''):
    global gagal
    print(('OK   ' if kondisi else 'GAGAL') + ' ' + nama + ('' if kondisi else '  -> ' + str(info)))
    if not kondisi:
        gagal += 1


js = open(ROOT + 'assets/js/umum/rupiah.js', encoding='utf-8').read()
HTML = """<!doctype html><html><body>
<form id="f">
  <input type="number" id="harga" name="harga_jual" min="0" step="100" data-rupiah required class="kelas-harga" value="0">
  <input type="number" id="saldo" name="saldo" step="0.01" data-rupiah="desimal" value="0">
  <input type="number" id="bayar" data-rupiah data-rupiah-tanpa-rp>
  <input type="number" id="sen" name="sen" data-rupiah value="12500.50">
  <input type="text" id="nilai" name="nilai_potongan" data-rupiah>
</form>
<script>window.log=[]; document.getElementById('harga').addEventListener('input', function(){ window.log.push(this.value); });</script>
<script>""" + js + """</script></body></html>"""

with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.route('**/*', lambda r: r.fulfill(content_type='text/html', body=HTML))
    pg.goto('http://uji.local/')

    cek('R1. nilai awal 0 tampil berformat dan .value = "0"', pg.input_value('#harga') == 'Rp 0' and pg.evaluate("document.getElementById('harga').value") == '0', pg.input_value('#harga'))
    cek('R2. nama field pindah ke kembaran tersembunyi, elemen asli tanpa name', pg.evaluate("document.getElementById('harga').getAttribute('name')") is None
        and pg.evaluate("document.querySelector('input[type=hidden][name=harga_jual]').value") == '0')
    cek('R3. tipe diubah menjadi text dengan inputmode numeric, atribut required tetap', pg.evaluate("document.getElementById('harga').type") == 'text'
        and pg.evaluate("document.getElementById('harga').getAttribute('inputmode')") == 'numeric' and pg.evaluate("document.getElementById('harga').required") is True)

    pg.fill('#harga', '')
    pg.click('#harga')
    pg.keyboard.type('1500000')
    cek('R4. ketik 1500000 -> "Rp 1.500.000"', pg.input_value('#harga') == 'Rp 1.500.000', pg.input_value('#harga'))
    cek('R5. .value = angka mentah "1500000"', pg.evaluate("document.getElementById('harga').value") == '1500000')
    cek('R6. kembaran memegang angka mentah (dikirim form)', pg.evaluate("document.querySelector('input[name=harga_jual]').value") == '1500000')
    fd = pg.evaluate("Array.from(new FormData(document.getElementById('f')).entries()).filter(e => e[0] === 'harga_jual')")
    cek('R7. FormData: tepat satu harga_jual dan berisi angka mentah', fd == [['harga_jual', '1500000']], fd)
    cek('R8. pendengar "input" lama membaca angka mentah saat mengetik (selalu angka tanpa titik / Rp)', pg.evaluate('window.log')[-1] == '1500000' and all(re.fullmatch(r'\d*', x) for x in pg.evaluate('window.log')), pg.evaluate('window.log'))

    # kursor: sisipkan angka di tengah
    pg.evaluate("var e=document.getElementById('harga'); e.focus(); e.setSelectionRange(7,7);")  # setelah "Rp 1.50"
    pg.keyboard.type('9')
    teks = pg.input_value('#harga')
    karet = pg.evaluate("document.getElementById('harga').selectionStart")
    cek('R9. sisip angka di tengah: nilai benar (15.090.000) dan kursor tepat setelah angka yang diketik', teks == 'Rp 15.090.000' and teks[:karet].replace('Rp ', '').replace('.', '') == '1509', (teks, karet))

    pg.evaluate("document.getElementById('harga').value = 25000")
    cek('R10. kode mengisi .value = 25000 -> tampil "Rp 25.000"', pg.input_value('#harga') == 'Rp 25.000' and pg.evaluate("document.getElementById('harga').value") == '25000')
    pg.evaluate("document.getElementById('harga').value = '25000.00'")
    cek('R11. kode mengisi "25000.00" (dari database) -> "Rp 25.000", mentah "25000"', pg.input_value('#harga') == 'Rp 25.000' and pg.evaluate("document.getElementById('harga').value") == '25000')
    pg.evaluate("document.getElementById('harga').value = ''")
    cek('R12. dikosongkan -> kosong (bukan "Rp 0"), kembaran kosong', pg.input_value('#harga') == '' and pg.evaluate("document.querySelector('input[name=harga_jual]').value") == '')

    pg.fill('#harga', 'abc123xyz')
    cek('R13. huruf dibuang: "abc123xyz" -> "Rp 123"', pg.input_value('#harga') == 'Rp 123', pg.input_value('#harga'))
    pg.fill('#harga', '0007')
    cek('R14. nol di depan dibuang: "0007" -> "Rp 7"', pg.input_value('#harga') == 'Rp 7', pg.input_value('#harga'))
    pg.fill('#harga', '12345678901234567890')
    cek('R15. dibatasi 13 angka', len(re.sub(r'\D', '', pg.input_value('#harga'))) == 13, pg.input_value('#harga'))

    # desimal
    pg.fill('#saldo', '1500,5')
    cek('R16. desimal: "1500,5" -> "Rp 1.500,5", mentah "1500.5"', pg.input_value('#saldo') == 'Rp 1.500,5' and pg.evaluate("document.getElementById('saldo').value") == '1500.5', (pg.input_value('#saldo'), pg.evaluate("document.getElementById('saldo').value")))
    pg.fill('#saldo', '1500,567')
    cek('R17. desimal dibatasi 2 angka', pg.input_value('#saldo') == 'Rp 1.500,56', pg.input_value('#saldo'))
    pg.evaluate("document.getElementById('saldo').value = '2000.50'")
    cek('R18. kode mengisi "2000.50" pada desimal -> "Rp 2.000,5" (mentah 2000.5)', pg.evaluate("document.getElementById('saldo').value") == '2000.5')
    pg.click('#saldo')
    pg.fill('#saldo', '')
    pg.keyboard.type('10,')
    cek('R19. koma yang baru diketik tidak hilang ("Rp 10,")', pg.input_value('#saldo') == 'Rp 10,', pg.input_value('#saldo'))

    cek('R20. tanpa awalan Rp: data-rupiah-tanpa-rp', (pg.evaluate("document.getElementById('bayar').value = 150000") or True) and pg.input_value('#bayar') == '150.000', pg.input_value('#bayar'))
    cek('R21. input tanpa name tidak membuat kembaran', pg.evaluate("document.querySelectorAll('input[type=hidden][data-rupiah-kembaran]').length") == 4, pg.evaluate("document.querySelectorAll('input[type=hidden][data-rupiah-kembaran]').length"))
    cek('R22. nilai awal bersen (12500.50) pada input biasa tidak hilang: otomatis desimal', pg.evaluate("document.getElementById('sen').value") == '12500.5', pg.evaluate("document.getElementById('sen').value"))

    # mode persen <-> rupiah
    pg.evaluate("Rupiah.mode(document.getElementById('nilai'), 'persen')")
    pg.fill('#nilai', '12,5')
    cek('R23. mode persen: tanpa format, koma menjadi titik ("12.5")', pg.input_value('#nilai') == '12.5' and pg.evaluate("document.getElementById('nilai').value") == '12.5', pg.input_value('#nilai'))
    pg.evaluate("Rupiah.mode(document.getElementById('nilai'), 'rupiah')")
    cek('R24. kembali ke rupiah: sen dibuang, tampil berformat ("Rp 12")', pg.input_value('#nilai') == 'Rp 12', pg.input_value('#nilai'))
    pg.fill('#nilai', '35000')
    fd = pg.evaluate("Array.from(new FormData(document.getElementById('f')).entries()).filter(e => e[0] === 'nilai_potongan')")
    cek('R25. mode rupiah: FormData membawa angka mentah (nilai_potongan=35000)', fd == [['nilai_potongan', '35000']], fd)

    # reset form
    pg.evaluate("document.getElementById('f').reset()")
    pg.wait_for_timeout(50)
    cek('R26. form.reset(): tampil kembali berformat dan kembaran sinkron (harga awal 0)', pg.input_value('#harga') == 'Rp 0' and pg.evaluate("document.querySelector('input[name=harga_jual]').value") == '0', (pg.input_value('#harga'), pg.evaluate("document.querySelector('input[name=harga_jual]').value")))

    # input dinamis
    pg.evaluate("""var d = document.createElement('input'); d.type='number'; d.name='akun[1][saldo]'; d.id='dinamis'; d.value='5000';
                   document.getElementById('f').appendChild(d); Rupiah.pasang(d);""")
    cek('R27. input dinamis lewat Rupiah.pasang berformat dan nama berpindah ke kembaran', pg.input_value('#dinamis') == 'Rp 5.000'
        and pg.evaluate("document.querySelector('input[name=\"akun[1][saldo]\"]').value") == '5000')
    pg.evaluate("Rupiah.pasang(document.getElementById('dinamis')); Rupiah.pasangSemua(document);")
    cek('R28. dipasang dua kali tidak menggandakan kembaran', pg.evaluate("document.querySelectorAll('input[name=\"akun[1][saldo]\"]').length") == 1)
    cek('R29. tidak ada galat JavaScript', not erors, erors)
    br.close()

# ---- pemasangan di halaman: setiap input harga memakai data-rupiah dan halaman memuat rupiah.js
halaman = {
    'pages/halaman-owner/halaman-toko/produk-inventaris/produk.php': ['harga_jual'],
    'pages/halaman-owner/halaman-toko/keuangan/akun_pembayaran.php': ['saldo'],
    'pages/halaman-owner/halaman-toko/keuangan/mutasi_kas.php': ['mkNominal'],
    'pages/halaman-owner/halaman-toko/keuangan/tagihan.php': ['tgPokok', 'tgBayarNominal'],
    'pages/halaman-owner/halaman-toko/transaksi/kasir.php': ['jumlahBayar'],
    'pages/halaman-owner/halaman-multicabang/perusahaan.php': ['tp-nominal'],
    'pages/halaman-owner/halaman-toko/transaksi/diskon.php': ['dk-nilai'],
    'include/halaman-owner/halaman-toko/modal_target.php': ['target-nominal'],
    'pages/halaman-autentifikasi/setup.php': ['akun[0][saldo]'],
}
for berkas, kunci in halaman.items():
    s = open(ROOT + berkas, encoding='utf-8').read()
    for k in kunci:
        ada = False
        utuh = True
        # '>' yang didahului '?' adalah penutup tag PHP (<?= ... ?>) di dalam atribut, bukan akhir tag input
        for m in re.finditer(r'<input\b(?:[^>]|(?<=\?)>)*?(?<!\?)>', s, re.S):
            tag = m.group(0)
            if ('id="%s"' % k in tag) or ('name="%s"' % k in tag):
                ada = ada or ('data-rupiah' in tag)
                utuh = utuh and tag.count('<?') == tag.count('?>')
        cek('H. %s: input %s memakai data-rupiah (tag PHP di dalamnya utuh)' % (berkas.split('/')[-1], k), ada and utuh)

footer = open(ROOT + 'include/halaman-owner/footer.php', encoding='utf-8').read()
setup = open(ROOT + 'pages/halaman-autentifikasi/setup.php', encoding='utf-8').read()
cek('H. footer owner memuat rupiah.js', 'assets/js/umum/rupiah.js' in footer)
cek('H. setup.php memuat rupiah.js', 'rupiah.js' in setup)

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
