#!/usr/bin/env python3
"""Uji logika DiskonMesin (app/Services/Transaksi/DiskonMesin.php), 23-11-2026.

Sandbox tanpa PHP: mesin diskon ditulis sebagai fungsi murni, dan berkas ini memuat TERJEMAHAN 1:1-nya ke Python
(nama, urutan langkah, dan pembulatan yang sama) lalu mengujinya dengan skenario dari permintaan (paket Nasi Goreng + Es Teh,
Ayam Bakar 20%, Susu Segar Rp 5.000, kategori Camilan Rp 2.000) dan kasus tepi. Yang diuji ALGORITMA-nya; sintaks PHP-nya
diperiksa tools/phpscan.py. Bila DiskonMesin.php diubah, ubah terjemahan di sini juga: uji ini memeriksa bahwa berkas PHP masih
memuat setiap langkah yang diuji (fungsi_ada) agar tidak diam-diam menyimpang.

Pemakaian: python3 tools/uji/uji_diskon_mesin.py .
"""
import sys, os, re, math

ROOT = sys.argv[1] if len(sys.argv) > 1 else '.'


def rnd(x):  # PHP round(): setengah menjauhi nol
    return int(math.floor(abs(x) + 0.5)) * (1 if x >= 0 else -1)


def hemat_per_porsi(jenis, nilai, harga_sen):
    if harga_sen <= 0 or nilai <= 0:
        return 0
    if jenis == 'persen':
        return min(harga_sen, rnd(harga_sen * min(100.0, nilai) / 100))
    nilai_sen = rnd(nilai * 100)
    if jenis == 'nominal':
        return min(harga_sen, nilai_sen)
    return max(0, harga_sen - nilai_sen)


def komponen_paket(item):
    k = {}
    for it in item:
        if it['tipe'] == 'produk' and it['qty'] > 0:
            k[it['id']] = k.get(it['id'], 0) + it['qty']
    return k


def hemat_per_paket(a, baris, harga):
    normal = 0
    for pid, qty in a['komponen'].items():
        ketemu = False
        for i in range(len(baris)):
            if baris[i]['produk_id'] == pid:
                normal += qty * harga[i]
                ketemu = True
                break
        if not ketemu:
            return 0
    return max(0, normal - rnd(a['nilai'] * 100))


def berhak(a, pid, kat, bahan, porsi_produk, porsi_kategori):
    for it in a['item']:
        if a['tipe'] == 'potongan_produk' and it['tipe'] == 'produk' and it['id'] == pid:
            if porsi_produk.get(pid, 0) >= max(1, it['qty']):
                return True
        if a['tipe'] == 'potongan_kategori' and it['tipe'] == 'kategori' and kat is not None and it['id'] == kat:
            if porsi_kategori.get(kat, 0) >= max(1, it['qty']):
                return True
        if a['tipe'] == 'bahan_baku_kritis' and it['tipe'] == 'bahan_baku' and it['id'] in bahan:
            return True
    return False


def hitung(aturan, baris, info):
    n = len(baris)
    harga, sisa, nominal, rincian = [], [], [], []
    for i in range(n):
        harga.append(rnd(baris[i]['harga'] * 100))
        sisa.append(max(0, baris[i]['jumlah']))
        nominal.append(0)
        rincian.append({})
    porsi_produk, porsi_kategori = {}, {}
    for i in range(n):
        pid = baris[i]['produk_id']
        porsi_produk[pid] = porsi_produk.get(pid, 0) + sisa[i]
        kat = info.get(pid, {}).get('kategori_id')
        if kat is not None:
            porsi_kategori[kat] = porsi_kategori.get(kat, 0) + sisa[i]

    paket = []
    for a in aturan:
        if a['tipe'] == 'paket_harga':
            a = dict(a)
            a['komponen'] = komponen_paket(a['item'])
            a['hemat'] = hemat_per_paket(a, baris, harga)
            paket.append(a)
    paket.sort(key=lambda a: (-a['hemat'], a['id']))

    for a in paket:
        if not a['komponen'] or a['hemat'] <= 0:
            continue
        jumlah_paket = None
        for pid, qty in a['komponen'].items():
            tersedia = sum(sisa[i] for i in range(n) if baris[i]['produk_id'] == pid)
            dapat = tersedia // qty
            jumlah_paket = dapat if jumlah_paket is None else min(jumlah_paket, dapat)
        if jumlah_paket is None or jumlah_paket <= 0:
            continue
        ambil, normal = {}, 0
        for pid, qty in a['komponen'].items():
            butuh = jumlah_paket * qty
            i = 0
            while i < n and butuh > 0:
                if baris[i]['produk_id'] != pid or sisa[i] <= 0:
                    i += 1
                    continue
                pakai = min(butuh, sisa[i])
                ambil[i] = ambil.get(i, 0) + pakai
                normal += pakai * harga[i]
                butuh -= pakai
                i += 1
        harga_paket = rnd(a['nilai'] * 100) * jumlah_paket
        if normal <= harga_paket:
            continue
        diskon = normal - harga_paket
        terbagi, terakhir = 0, None
        for i, unit in ambil.items():
            terakhir = i
            bagian = diskon * (unit * harga[i]) // normal
            nominal[i] += bagian
            rincian[i][a['id']] = rincian[i].get(a['id'], 0) + bagian
            terbagi += bagian
            sisa[i] -= unit
        if terakhir is not None and terbagi != diskon:
            nominal[terakhir] += diskon - terbagi
            rincian[terakhir][a['id']] += diskon - terbagi

    for i in range(n):
        if sisa[i] <= 0:
            continue
        pid = baris[i]['produk_id']
        kat = info.get(pid, {}).get('kategori_id')
        bahan = info.get(pid, {}).get('bahan', [])
        terbaik, hemat_terbaik = None, 0
        for a in aturan:
            if a['tipe'] == 'paket_harga' or not berhak(a, pid, kat, bahan, porsi_produk, porsi_kategori):
                continue
            h = hemat_per_porsi(a['jenis'], a['nilai'], harga[i])
            if h > hemat_terbaik or (h == hemat_terbaik and h > 0 and terbaik is not None and a['id'] < terbaik['id']):
                terbaik, hemat_terbaik = a, h
        if terbaik is not None and hemat_terbaik > 0:
            potong = hemat_terbaik * sisa[i]
            nominal[i] += potong
            rincian[i][terbaik['id']] = rincian[i].get(terbaik['id'], 0) + potong
            sisa[i] = 0

    nama = {a['id']: a['nama'] for a in aturan}
    hasil, ringkas, total = {}, {}, 0
    for i in range(n):
        maks = harga[i] * max(0, baris[i]['jumlah'])
        if nominal[i] > maks:
            nominal[i] = maks
        utama, terbesar = None, -1
        for id_, sen in rincian[i].items():
            if sen > terbesar or (sen == terbesar and id_ < utama):
                utama, terbesar = id_, sen
            ringkas.setdefault(id_, {'id': id_, 'nama': nama.get(id_, ''), 'nominal': 0})
            ringkas[id_]['nominal'] += sen
        hasil[baris[i]['kunci']] = {'diskon_id': utama if nominal[i] > 0 else None, 'nominal': nominal[i] / 100}
        total += nominal[i]
    return {'baris': hasil, 'total': total / 100, 'ringkas': {k: dict(v, nominal=v['nominal'] / 100) for k, v in sorted(ringkas.items())}}


# ------------------------------------------------------------------------------------------------ uji
gagal = 0


def cek(nama, kondisi, info=''):
    global gagal
    print(('OK   ' if kondisi else 'GAGAL') + ' ' + nama + ('' if kondisi else '  -> ' + str(info)))
    if not kondisi:
        gagal += 1


def b(kunci, pid, jumlah, harga):
    return {'kunci': kunci, 'produk_id': pid, 'jumlah': jumlah, 'harga': harga}


NG, ET, AB, SUSU_PRODUK, KERIPIK, PISANG = 1, 2, 3, 4, 5, 6
INFO = {
    NG: {'kategori_id': 10, 'bahan': [100]},
    ET: {'kategori_id': 11, 'bahan': [101]},
    AB: {'kategori_id': 10, 'bahan': [102]},
    SUSU_PRODUK: {'kategori_id': 11, 'bahan': [103]},   # bahan 103 = Susu Segar
    KERIPIK: {'kategori_id': 12, 'bahan': []},           # kategori 12 = Camilan
    PISANG: {'kategori_id': 12, 'bahan': []},
}

# 1. Paket Nasi Goreng 30.000 + Es Teh 8.000 = pas 35.000
paket = {'id': 1, 'nama': 'Paket Hemat', 'tipe': 'paket_harga', 'jenis': 'harga_pas', 'nilai': 35000.0,
         'item': [{'tipe': 'produk', 'id': NG, 'qty': 1}, {'tipe': 'produk', 'id': ET, 'qty': 1}]}
r = hitung([paket], [b('a', NG, 1, 30000), b('b', ET, 1, 8000)], INFO)
cek('paket: total diskon 3.000 (38.000 -> 35.000)', r['total'] == 3000, r)
cek('paket: jumlah subtotal pas 35.000', (30000 - r['baris']['a']['nominal']) + (8000 - r['baris']['b']['nominal']) == 35000)
r = hitung([paket], [b('a', NG, 1, 30000)], INFO)
cek('paket: hanya satu komponen -> tidak ada diskon', r['total'] == 0)
r = hitung([paket], [b('a', NG, 3, 30000), b('b', ET, 2, 8000)], INFO)
cek('paket: 3 NG + 2 ET = 2 paket (diskon 6.000), 1 NG normal', r['total'] == 6000, r)
r = hitung([paket], [b('a', NG, 1, 30000), b('b', ET, 1, 8000), b('c', NG, 1, 30000)], INFO)
cek('paket: dua baris produk sama -> satu paket, sisa NG normal', r['total'] == 3000 and r['baris']['c']['nominal'] == 0, r)
paket_murah = dict(paket, id=2, nilai=40000.0)
r = hitung([paket_murah], [b('a', NG, 1, 30000), b('b', ET, 1, 8000)], INFO)
cek('paket: harga paket lebih mahal dari normal -> dilewati', r['total'] == 0)

# 2. Ayam Bakar 20%
ayam = {'id': 2, 'nama': 'Voucher 20% Ayam Bakar', 'tipe': 'potongan_produk', 'jenis': 'persen', 'nilai': 20.0,
        'item': [{'tipe': 'produk', 'id': AB, 'qty': 1}]}
r = hitung([ayam], [b('a', AB, 2, 25000), b('b', NG, 1, 30000)], INFO)
cek('persen: 2 x 25.000 x 20% = 10.000', r['baris']['a']['nominal'] == 10000 and r['baris']['b']['nominal'] == 0, r)
ayam_min3 = dict(ayam, item=[{'tipe': 'produk', 'id': AB, 'qty': 3}])
r = hitung([ayam_min3], [b('a', AB, 2, 25000)], INFO)
cek('qty_syarat 3: beli 2 tidak dapat', r['total'] == 0)
r = hitung([ayam_min3], [b('a', AB, 2, 25000), b('b', AB, 1, 25000)], INFO)
cek('qty_syarat 3: beli 2+1 (dua baris) dapat', r['total'] == 15000, r)

# 3. Bahan baku kritis (Susu Segar): Rp 5.000 per porsi
susu = {'id': 3, 'nama': 'Habiskan Susu', 'tipe': 'bahan_baku_kritis', 'jenis': 'nominal', 'nilai': 5000.0,
        'item': [{'tipe': 'bahan_baku', 'id': 103, 'qty': 1}]}
r = hitung([susu], [b('a', SUSU_PRODUK, 2, 18000), b('b', NG, 1, 30000)], INFO)
cek('bahan kritis: 2 porsi x 5.000 = 10.000, produk lain tidak', r['baris']['a']['nominal'] == 10000 and r['baris']['b']['nominal'] == 0, r)
r = hitung([dict(susu, nilai=50000.0)], [b('a', SUSU_PRODUK, 1, 18000)], INFO)
cek('nominal melebihi harga -> maksimal harga (gratis, tidak negatif)', r['baris']['a']['nominal'] == 18000, r)

# 4. Kategori Camilan Rp 2.000
camilan = {'id': 4, 'nama': 'Promo Camilan', 'tipe': 'potongan_kategori', 'jenis': 'nominal', 'nilai': 2000.0,
           'item': [{'tipe': 'kategori', 'id': 12, 'qty': 1}]}
r = hitung([camilan], [b('a', KERIPIK, 2, 10000), b('b', PISANG, 1, 12000), b('c', NG, 1, 30000)], INFO)
cek('kategori: 3 porsi camilan x 2.000 = 6.000', r['total'] == 6000 and r['baris']['c']['nominal'] == 0, r)
camilan_min3 = dict(camilan, item=[{'tipe': 'kategori', 'id': 12, 'qty': 3}])
r = hitung([camilan_min3], [b('a', KERIPIK, 2, 10000)], INFO)
cek('kategori qty 3: 2 porsi belum cukup', r['total'] == 0)
r = hitung([camilan_min3], [b('a', KERIPIK, 2, 10000), b('b', PISANG, 1, 12000)], INFO)
cek('kategori qty 3: 2 + 1 dari produk berbeda cukup', r['total'] == 6000, r)

# harga pas satuan
pas = {'id': 5, 'nama': 'Es Teh 5rb', 'tipe': 'potongan_produk', 'jenis': 'harga_pas', 'nilai': 5000.0, 'item': [{'tipe': 'produk', 'id': ET, 'qty': 1}]}
r = hitung([pas], [b('a', ET, 2, 8000)], INFO)
cek('harga_pas: 8.000 -> 5.000 per porsi (diskon 6.000)', r['total'] == 6000, r)
r = hitung([pas], [b('a', ET, 1, 4000)], INFO)
cek('harga_pas tidak menaikkan harga (4.000 tetap)', r['total'] == 0)

# konflik: satu porsi satu diskon (yang paling hemat), seri -> id kecil
dua = [dict(ayam, id=10, nilai=10.0), dict(ayam, id=11, nilai=30.0)]
r = hitung(dua, [b('a', AB, 1, 25000)], INFO)
cek('konflik: dipilih yang paling hemat (30%), tidak ditumpuk', r['total'] == 7500 and r['baris']['a']['diskon_id'] == 11, r)
seri = [dict(ayam, id=21, nilai=20.0), dict(ayam, id=20, nilai=20.0)]
r = hitung(seri, [b('a', AB, 1, 25000)], INFO)
cek('seri: id terkecil menang', r['baris']['a']['diskon_id'] == 20, r)
# paket diutamakan dan mengklaim porsinya; sisa porsi memakai diskon langsung
camilan_ng = {'id': 6, 'nama': 'NG -10%', 'tipe': 'potongan_produk', 'jenis': 'persen', 'nilai': 10.0, 'item': [{'tipe': 'produk', 'id': NG, 'qty': 1}]}
r = hitung([paket, camilan_ng], [b('a', NG, 2, 30000), b('b', ET, 1, 8000)], INFO)
cek('paket + diskon produk: 1 NG masuk paket (3.000), 1 NG sisa -10% (3.000)', r['total'] == 6000, r)
cek('  ... baris NG memuat dua diskon, diskon_id = yang terbesar/seri id terkecil', r['baris']['a']['diskon_id'] in (1, 6), r)
# dua paket bersaing: yang lebih hemat dahulu
p2 = {'id': 7, 'nama': 'Paket B', 'tipe': 'paket_harga', 'jenis': 'harga_pas', 'nilai': 30000.0,
      'item': [{'tipe': 'produk', 'id': NG, 'qty': 1}, {'tipe': 'produk', 'id': ET, 'qty': 1}]}
r = hitung([paket, p2], [b('a', NG, 1, 30000), b('b', ET, 1, 8000)], INFO)
cek('dua paket bersaing: yang lebih hemat (harga 30.000, hemat 8.000) menang', r['total'] == 8000 and set(r['ringkas']) == {7}, r)

# pembulatan: jumlah baris selalu tepat sama dengan diskon paket
p3 = {'id': 8, 'nama': 'P3', 'tipe': 'paket_harga', 'jenis': 'harga_pas', 'nilai': 10000.0,
      'item': [{'tipe': 'produk', 'id': NG, 'qty': 1}, {'tipe': 'produk', 'id': ET, 'qty': 1}, {'tipe': 'produk', 'id': AB, 'qty': 1}]}
r = hitung([p3], [b('a', NG, 1, 3333.33), b('b', ET, 1, 3333.33), b('c', AB, 1, 3333.34)], INFO)
cek('pembulatan: total diskon = normal - harga paket (sen pas)', abs(r['total'] - (10000.0 - 10000.0)) < 1e-9 or r['total'] == 0, r)
r = hitung([p3], [b('a', NG, 1, 4000.01), b('b', ET, 1, 4000.01), b('c', AB, 1, 4000.01)], INFO)
cek('pembulatan: 12.000,03 -> 10.000 = diskon 2.000,03; jumlah baris pas', abs(r['total'] - 2000.03) < 1e-9 and abs(sum(v['nominal'] for v in r['baris'].values()) - 2000.03) < 1e-9, r)

# tanpa aturan / keranjang kosong
cek('tanpa aturan: nol', hitung([], [b('a', NG, 1, 30000)], INFO)['total'] == 0)
cek('keranjang kosong: nol', hitung([paket, ayam], [], INFO)['total'] == 0)
cek('persen > 100 dibatasi 100', hemat_per_porsi('persen', 150.0, 10000) == 10000)

# ------------------------------------------------------------------------------------------------ PHP masih memuat langkah yang diuji
php = open(os.path.join(ROOT, 'app/Services/Transaksi/DiskonMesin.php'), encoding='utf-8').read()
for potongan in ['usort($paket', 'intdiv($tersedia, $qty)', 'self::bagiProporsi(', 'function hematPerPorsi', "$jenis === 'persen'",
                 "$jenis === 'nominal'", 'max(0, $hargaSen - $nilaiSen)', 'function berhak', "$a['tipe'] === 'paket_harga'",
                 '$sisa[$i] = 0;', '$nominal[$i] > $maks', 'ksort($ringkas)']:
    cek('fungsi_ada: ' + potongan, potongan in php)

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
