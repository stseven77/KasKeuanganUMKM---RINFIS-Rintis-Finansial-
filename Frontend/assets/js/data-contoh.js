// KHUSUS PRATINJAU HTML STATIS. Jangan dipasang di aplikasi PHP.
// Menjawab permintaan ke process/*.php dengan data contoh, bentuknya mengikuti Controller PHP.
(function () {
  'use strict';
  var asli = window.fetch ? window.fetch.bind(window) : null;
  function dua(n) { return (n < 10 ? '0' : '') + n; }
  function hari(mundur) { var d = new Date(); d.setDate(d.getDate() - (mundur || 0)); return d.getFullYear() + '-' + dua(d.getMonth() + 1) + '-' + dua(d.getDate()); }
  function pada(mundur, jam) { return hari(mundur) + ' ' + jam + ':00'; }
  function ada(teks, q) { return !q || String(teks).toLowerCase().indexOf(String(q).toLowerCase()) >= 0; }
  function jumlah(a, k) { return a.reduce(function (s, x) { return s + Number(x[k] || 0); }, 0); }
  function halaman(baris, p, per) {
    var h = Math.max(1, parseInt(p.halaman, 10) || 1);
    return { baris: baris.slice((h - 1) * per, h * per), total: baris.length, halaman: h, per_halaman: per, total_halaman: Math.max(1, Math.ceil(baris.length / per)) };
  }
  function gabung(a, b) { return Object.assign({ ok: true, success: true }, a, b); }

  var AKUN = [
    { id: 1, nama: 'Kas Laci', jenis: 'tunai', saldo: 1250000 },
    { id: 2, nama: 'BCA', jenis: 'bank', saldo: 8430000 },
    { id: 3, nama: 'QRIS Toko', jenis: 'ewallet', saldo: 2175000 }
  ];
  var HARGA = { 'Ayam Geprek': 18000, 'Nasi Goreng Spesial': 25000, 'Es Teh Manis': 5000, 'Kopi Susu': 15000, 'Kentang Goreng': 12000 };
  function items(daftar) {
    return daftar.map(function (x) { return { jumlah: x[0], nama_produk: x[1], harga_satuan: HARGA[x[1]], subtotal: x[0] * HARGA[x[1]], catatan_item: x[2] || '' }; });
  }

  // ---------- Transaksi (dua transaksi hari ini = omzet Dashboard Rp 88.000) ----------
  var TRX = [
    [1042, 0, '06:23', 1, 'Budi Santoso', [[2, 'Nasi Goreng Spesial'], [1, 'Es Teh Manis']]],
    [1041, 0, '06:11', 3, 'Siti Rahma', [[1, 'Ayam Geprek', 'Sambal dipisah'], [1, 'Kopi Susu']]],
    [1040, 0, '05:52', 1, 'Pelanggan Umum', [[1, 'Kentang Goreng']], 'dibatalkan'],
    [1039, 2, '19:40', 2, 'Andi Wijaya', [[2, 'Ayam Geprek'], [2, 'Es Teh Manis']]],
    [1038, 3, '12:15', 1, 'Dewi Lestari', [[1, 'Nasi Goreng Spesial'], [1, 'Kopi Susu']]],
    [1037, 5, '13:02', 3, 'Rina Kartika', [[3, 'Kentang Goreng'], [3, 'Es Teh Manis']]],
    [1036, 9, '18:30', 2, 'Budi Santoso', [[4, 'Ayam Geprek']]],
    [1035, 16, '11:48', 1, 'Pelanggan Umum', [[2, 'Kopi Susu']]],
    [1020, 38, '12:00', 1, 'Dewi Lestari', [[2, 'Ayam Geprek']]],
    [1001, 70, '13:10', 3, 'Andi Wijaya', [[3, 'Es Teh Manis']]]
  ].map(function (t) {
    var it = items(t[5]), akun = AKUN[t[3] - 1];
    return { pemesanan_id: t[0], invoice: 'INV-' + t[0], tanggal: pada(t[1], t[2]), umur: t[1], item: jumlah(it, 'jumlah'), rincian: it,
      total: jumlah(it, 'subtotal'), akun_id: akun.id, metode: akun.nama, jenis: akun.jenis, kasir: 'Pemilik Toko', pelanggan: t[4],
      antrian: t[0] - 1030, status: t[6] || 'berhasil' };
  });

  function riwayat(p) {
    if (p.aksi === 'detail') {
      var t = TRX.filter(function (x) { return x.pemesanan_id === +p.pemesanan_id; })[0];
      return { kasir: t.kasir, bisa_batal: false,
        struk: { invoice: t.invoice, tanggal: t.tanggal, antrian: t.antrian, pelanggan: t.pelanggan, telepon: '', status: t.status === 'dibatalkan' ? 'batal' : 'selesai',
          items: t.rincian, total: t.total, akun: t.metode, bayar: t.total, kembalian: 0 },
        riwayat: [{ keterangan: 'Pesanan dibuat', dibuat_pada: t.tanggal, oleh: t.kasir },
          { keterangan: t.status === 'dibatalkan' ? 'Pesanan dibatalkan' : 'Pembayaran diterima', dibuat_pada: t.tanggal, oleh: t.kasir }] };
    }
    var batas = { hari_ini: [0, 0], kemarin: [1, 1], '7_hari': [0, 6], '30_hari': [0, 29] }[p.tanggal];
    var f = TRX.filter(function (x) {
      var cocokTgl = batas ? x.umur >= batas[0] && x.umur <= batas[1]
        : p.tanggal !== 'custom' || ((!p.mulai || x.tanggal.slice(0, 10) >= p.mulai) && (!p.akhir || x.tanggal.slice(0, 10) <= p.akhir));
      return cocokTgl && ada(x.invoice + ' ' + x.pelanggan, p.q) && (!p.akun || x.akun_id === +p.akun) && (!p.status || x.status === p.status);
    });
    f.sort(function (a, b) {
      if (p.urut === 'terbesar') return b.total - a.total;
      if (p.urut === 'terkecil') return a.total - b.total;
      return (p.urut === 'terlama' ? 1 : -1) * a.tanggal.localeCompare(b.tanggal);
    });
    var sah = f.filter(function (x) { return x.status === 'berhasil'; });
    return gabung(halaman(f, p, 500), { ringkasan: { total_trx: sah.length, total_penjualan: jumlah(sah, 'total'),
      trx_hari_ini: TRX.filter(function (x) { return !x.umur && x.status === 'berhasil'; }).length,
      trx_tunai: sah.filter(function (x) { return x.jenis === 'tunai'; }).length } });
  }

  // ---------- Daftar pesanan: satu menunggu, satu diproses ----------
  function pesanan(id, status, jam, nama, meja, daftar, bayar) {
    var it = items(daftar).map(function (x, i) {
      return { id: id * 10 + i, produk_id: i + 1, nama: x.nama_produk, jumlah: x.jumlah, subtotal: x.subtotal, catatan: x.catatan_item,
        status: status, mode_stok: 'manual', langsung: false, diskon: 0, diproses_pada: status === 'menunggu' ? null : pada(0, jam) };
    });
    var h = { menunggu: 0, diproses: 0, selesai: 0 }; h[status] = it.length;
    return { id: id, antrian: id - 1030, status: status, tanggal: pada(0, jam), sumber: meja ? 'qr_order' : 'kasir', meja: meja, nama: nama,
      item: it, hitung_item: h, tambahan: 0, dibayar: !!bayar, metode: bayar || '', berhutang: false, total: jumlah(it, 'subtotal') };
  }
  function daftarPesanan(p) {
    if (p.aksi === 'detail') return { riwayat: [{ keterangan: 'Pesanan dibuat', dibuat_pada: pada(0, '06:20'), oleh: 'Pemilik Toko' }], takaran: { item: [], pilihan_bahan: [] } };
    var semua = [
      pesanan(1043, 'menunggu', '06:26', 'Meja Keluarga Hadi', 'Meja 3', [[2, 'Ayam Geprek', 'Pedas level 3'], [2, 'Es Teh Manis']]),
      pesanan(1044, 'diproses', '06:21', 'Andi Wijaya', '', [[1, 'Nasi Goreng Spesial'], [1, 'Kopi Susu']])
    ];
    semua.push(pesanan(1042, 'selesai', '06:23', 'Budi Santoso', '', [[2, 'Nasi Goreng Spesial']], 'Kas Laci'), pesanan(1040, 'batal', '05:52', 'Pelanggan Umum', '', [[1, 'Kentang Goreng']]));
    var f = semua.filter(function (o) { var aktif = o.status === 'menunggu' || o.status === 'diproses'; return (!p.tab || p.tab === 'aktif' || p.tab === 'semua' ? aktif : o.status === p.tab) && ada(o.nama + ' ' + o.antrian, p.q) && (!p.sumber || o.sumber === p.sumber); });
    return { berubah: true, tanda: 'contoh-' + p.tab + p.q + p.sumber, pesanan: f,
      hitungan: { menunggu: 1, diproses: 1, item_menunggu: 2, item_diproses: 2 } };
  }

  // ---------- Mutasi kas hari ini: masuk Rp 555.000, keluar Rp 905.000 ----------
  var MUTASI = [
    [58, 0, '06:23', 1, 'Penjualan INV-1042', 'Dari kasir', 'masuk', 55000, true],
    [57, 0, '06:11', 3, 'Penjualan INV-1041', 'Dari kasir', 'masuk', 33000, true],
    [56, 0, '06:05', 1, 'Belanja bahan baku NOTA-0012', 'Transaksi bahan baku', 'keluar', 750000, true],
    [55, 0, '05:58', 1, 'Isi ulang gas', '', 'keluar', 155000, false],
    [54, 0, '05:40', 1, 'Setoran modal kasir', '', 'masuk', 467000, false],
    [53, 2, '19:40', 2, 'Penjualan INV-1039', 'Dari kasir', 'masuk', 46000, true],
    [52, 3, '09:10', 2, 'Bayar listrik', 'Tagihan: Biaya', 'keluar', 420000, true],
    [40, 36, '10:00', 1, 'Penjualan INV-1020', 'Dari kasir', 'masuk', 36000, true],
    [21, 69, '08:30', 2, 'Sewa tempat', '', 'keluar', 1500000, false]
  ].map(function (m) {
    return { id: m[0], kode: 'MUT-00' + m[0], tanggal: pada(m[1], m[2]), akun_id: m[3], akun: AKUN[m[3] - 1].nama, jenis_akun: AKUN[m[3] - 1].jenis,
      keterangan: m[4], sub: m[5], pelaku: 'Pemilik Toko', jenis: m[6], nominal: m[7], dari_transaksi: m[8], dari_tagihan: false, bisa_ubah: !m[8] };
  });
  function mutasi(p) {
    var f = MUTASI.filter(function (m) { return ada(m.keterangan + ' ' + m.kode + ' ' + m.akun, p.q) && (!p.jenis || m.jenis === p.jenis); });
    return gabung(halaman(f, p, 500), { akun: AKUN, bisa_kelola: true, kolom_keterangan: true,
      ringkasan: { total_saldo: jumlah(AKUN, 'saldo'), masuk_hari_ini: 555000, keluar_hari_ini: 905000 } });
  }

  // ---------- Tagihan toko ----------
  function tg(id, jenis, nama, pihak, selisih, total, dibayar, frek) {
    return { id: id, jenis: jenis, status: dibayar >= total ? 'lunas' : dibayar ? 'sebagian' : 'belum_lunas', nama: nama, pihak: pihak, telepon: '', keterangan: '',
      frekuensi: frek || 'sekali', tenggat: hari(-selisih), selisih_hari: selisih, total: total, dibayar: dibayar, sisa: total - dibayar, bunga: 0,
      terlambat: selisih < 0 && dibayar < total, jumlah_bayar: dibayar ? 1 : 0, jumlah_riwayat: dibayar ? 1 : 0, dari_kasir: false, dari_paket: false, bisa_ubah: true, bisa_hapus: !dibayar };
  }
  var TAGIHAN = [
    tg(1, 'operasional', 'Listrik toko', 'PLN', 3, 420000, 0, 'bulanan'),
    tg(2, 'hutang', 'Pembelian ayam', 'UD Sumber Pangan', -2, 1200000, 500000),
    tg(3, 'piutang', 'Pesanan arisan', 'Ibu Dewi', 10, 350000, 100000),
    tg(4, 'operasional', 'Sewa tempat', 'Pemilik ruko', 18, 1500000, 0, 'bulanan'),
    tg(5, 'hutang', 'Kemasan makanan', 'Toko Plastik Jaya', -9, 180000, 180000)
  ];
  function ringkasTagihan(list) {
    var aktif = list.filter(function (t) { return t.status !== 'lunas'; });
    function per(j) { return aktif.filter(function (t) { return t.jenis === j; }); }
    return { sisa_hutang: jumlah(per('hutang'), 'sisa'), sisa_piutang: jumlah(per('piutang'), 'sisa'), sisa_operasional: jumlah(per('operasional'), 'sisa'),
      n_hutang: per('hutang').length, n_piutang: per('piutang').length, n_operasional: per('operasional').length, n_piutang_paket: 0, sisa_piutang_paket: 0,
      lewat_tenggat: aktif.filter(function (t) { return t.selisih_hari < 0; }).length };
  }
  function saring(list, p) {
    return list.filter(function (t) {
      var st = !p.status || p.status === 'semua' || (p.status === 'aktif' ? t.status !== 'lunas' : t.status === p.status);
      return st && (!p.jenis || t.jenis === p.jenis) && ada(t.nama + ' ' + t.pihak, p.q);
    });
  }

  // ---------- Transaksi bahan baku ----------
  var NOTA = [
    [12, 0, 'UD Sumber Pangan', 'Kas Laci', 750000, 'belum_masuk', [['Daging ayam', 15, 'kg', 36000], ['Beras', 15, 'kg', 14000]]],
    [11, 4, 'Pasar Induk', 'BCA', 295000, 'sudah_masuk', [['Cabai rawit', 3, 'kg', 55000], ['Minyak goreng', 5, 'liter', 26000]]],
    [10, 8, 'Agen Kopi Nusantara', 'BCA', 360000, 'sudah_masuk', [['Biji kopi', 3, 'kg', 120000]]],
    [7, 40, 'Pasar Induk', 'Kas Laci', 140000, 'sudah_masuk', [['Gula', 10, 'kg', 14000]]],
    [4, 72, 'UD Sumber Pangan', 'BCA', 360000, 'sudah_masuk', [['Daging ayam', 10, 'kg', 36000]]]
  ].map(function (n) {
    return { id: n[0], nomor_nota: 'NOTA-00' + n[0], tanggal: hari(n[1]), pihak: n[2], akun: n[3], total: n[4], status_stok: n[5], catatan: '',
      jumlah_baris: n[6].length, masuk_stok_pada: n[5] === 'sudah_masuk' ? pada(n[1], '10:00') : null,
      rincian: n[6].map(function (b, i) { return { bahan_baku_id: i + 1, nama: b[0], jumlah: b[1], satuan: b[2], harga_satuan: b[3], subtotal: b[1] * b[3] }; }) };
  });
  function bahan(p) {
    if (p.aksi === 'detail') { var n = NOTA.filter(function (x) { return x.id === +p.id; })[0]; return { nota: n, baris: n.rincian, bisa_kelola: true }; }
    var f = NOTA.filter(function (n) { return ada(n.nomor_nota + ' ' + n.pihak, p.q); });
    return gabung(halaman(f, p, 500), { bisa_kelola: true, hari_ini: hari(0), akun: AKUN,
      bahan: [{ id: 1, nama: 'Daging ayam', satuan: 'kg' }, { id: 2, nama: 'Beras', satuan: 'kg' }] });
  }

  // ---------- Antrian pesanan dan member ----------
  var ANTRI = [
    ['proses', 'antri', 'Menunggu', 'Meja Keluarga Hadi', 4, '2x Ayam Geprek, 2x Es Teh Manis', '3', 1043],
    ['proses', 'diproses', 'Diproses', 'Andi Wijaya', 2, '1x Nasi Goreng Spesial, 1x Kopi Susu', '', 1044],
    ['berhasil', 'berhasil', 'Berhasil', 'Budi Santoso', 3, '2x Nasi Goreng Spesial, 1x Es Teh Manis', '', 1042],
    ['berhasil', 'berhasil', 'Berhasil', 'Siti Rahma', 2, '1x Ayam Geprek, 1x Kopi Susu', '1', 1041],
    ['gagal', 'gagal', 'Gagal', 'Pelanggan Umum', 1, '1x Kentang Goreng', '', 0]
  ];
  function antrian(p) {
    var n = { proses: 0, berhasil: 0, gagal: 0 };
    ANTRI.forEach(function (a) { n[a[0]]++; });
    return { jumlah: n, terpotong: false, tab: p.tab, baris: ANTRI.filter(function (a) { return a[0] === p.tab && ada(a[3], p.q); }).map(function (a, i) {
      return { id: i + 1, waktu: pada(0, '06:2' + i), kode: 'AN' + (a[7] || '1040'), nama: a[3], telepon: '', jumlah_item: a[4], isi: a[5], meja: a[6], status: a[1],
        label_status: a[2], pesan: a[1] === 'gagal' ? 'Dibatalkan pelanggan' : '', pemesanan_id: a[7], nomor_antrian: a[7] ? a[7] - 1030 : 0 };
    }) };
  }
  var MEMBER = [
    ['Budi Santoso', '081200000001', 40, 12, 9, 410000], ['Dewi Lestari', '081200000002', 33, 7, 5, 265000],
    ['Andi Wijaya', '081200000003', 21, 5, 4, 188000], ['Siti Rahma', '081200000004', 8, 3, 2, 91000]
  ].map(function (m, i) {
    return { id: i + 1, kode_member: 'MCONTOH' + (i + 1), nama: m[0], nomor_telepon: m[1], tanggal_daftar: hari(m[2]), poin: m[3], jumlah_pembelian: m[4], total_belanja: m[5], terakhir_belanja: pada(i, '12:00') };
  });
  function member(p) {
    var k = { nama: 'nama', poin: 'poin', belanja: 'total_belanja' }[p.urut] || 'jumlah_pembelian';
    var f = MEMBER.filter(function (m) { return ada(m.nama + ' ' + m.nomor_telepon + ' ' + m.kode_member, p.q); })
      .sort(function (a, b) { return k === 'nama' ? a.nama.localeCompare(b.nama) : b[k] - a[k]; });
    return { baris: f, terpotong: false, ringkasan: { jumlah_member: MEMBER.length, total_poin: jumlah(MEMBER, 'poin'), total_pembelian: jumlah(MEMBER, 'jumlah_pembelian') } };
  }

  var RUTE = {
    'riwayat_process': riwayat, 'pesanan_process': daftarPesanan, 'mutasi_kas_process': mutasi,
    'tagihan_process': function (p) { return { skema_siap: true, bisa_kelola: true, tagihan: saring(TAGIHAN, p), akun: AKUN, ringkasan: ringkasTagihan(TAGIHAN) }; },
    'transaksi_bahan_baku_process': bahan, 'antrian_pesanan_process': antrian, 'pelanggan_member_process': member
  };
  var BACA = ['daftar', 'detail', 'riwayat'];

  window.fetch = function (url, opsi) {
    var alamat = String(url), cocok = alamat.match(/process\/(?:[\w-]+\/)*(\w+)\.php/);
    var olah = cocok && RUTE[cocok[1]];
    if (!olah) return asli(url, opsi);
    var p = {};
    new URLSearchParams(alamat.split('?')[1] || '').forEach(function (v, k) { p[k] = v; });
    if (opsi && opsi.body && opsi.body.forEach) opsi.body.forEach(function (v, k) { p[k] = v; });
    var jawab = BACA.indexOf(p.aksi) >= 0 ? gabung(olah(p))
      : { ok: false, success: false, pesan: 'Mode pratinjau: perubahan tidak disimpan.', message: 'Mode pratinjau: perubahan tidak disimpan.' };
    return Promise.resolve(new Response(JSON.stringify(jawab), { headers: { 'Content-Type': 'application/json' } }));
  };
})();

// Contoh tampilan tiap kondisi untuk halaman yang aslinya dirender PHP.
document.addEventListener('DOMContentLoaded', function () {
  var hal = location.pathname.split('/').pop();
  function q(s, r) { return (r || document).querySelector(s); }
  function lencana(t, w) { return '<span style="display:inline-block;padding:3px 10px;border-radius:99px;font-size:11px;font-weight:600;color:' + w + ';border:1px solid ' + w + '55">' + t + '</span>'; }
  var H = '#059669', K = '#d97706', M = '#e11d48', A = '#64748b', B = '#4f46e5';
  function buangKosong(judul) {
    document.querySelectorAll('main h3, main h4, main div, main p').forEach(function (e) {
      if (!e.children.length && e.textContent.trim() === judul) (e.closest('tr') || e.parentElement).style.display = 'none';
    });
  }
  function isiTabel(baris) {
    var t = q('main table'); if (!t) return;
    var tb = t.tBodies[0] || t.appendChild(document.createElement('tbody'));
    tb.insertAdjacentHTML('beforeend', baris.map(function (r) {
      return '<tr>' + r.map(function (c) { return '<td class="px-4 py-3 text-sm">' + c + '</td>'; }).join('') + '</tr>';
    }).join(''));
    for (var e = t; e && e.tagName !== 'MAIN'; e = e.parentElement) e.classList.remove('hidden');
  }

  if (hal === 'bahan_baku.html') {
    var contoh = q('tr.bahan-row'); if (!contoh) return;
    [['Air jahe', 'liter', '2', 'Tersedia', 'siap 0 + bisa dibuat 2'], ['Sambal dasar', 'kg', '6', 'Tersedia', 'siap 2 + bisa dibuat 4'], ['Ayam ungkep', 'kg', '0', 'Habis', 'siap 0 + bisa dibuat 0'], ['Kopi bubuk', 'kg', '0', 'Habis', '']].forEach(function (d) {
      var r = contoh.cloneNode(true), td = r.cells, resep = !!d[4];
      r.dataset.nama = d[0].toLowerCase(); r.dataset.satuan = d[1]; r.dataset.status = d[3]; r.dataset.resep = resep ? 'resep' : 'tanpa_resep';
      td[0].innerHTML = '<div class="font-semibold">' + d[0] + '</div>';
      td[1].innerHTML = resep ? lencana('Punya Resep', K) + '<div style="font-size:10px;color:#94a3b8">2 ' + d[1] + '/batch</div>' : lencana('Tanpa Resep', A);
      td[2].textContent = d[1];
      td[3].innerHTML = d[2] + (resep ? '<div style="font-size:10px;font-weight:400;color:#94a3b8">' + d[4] + '</div>' : '');
      td[4].innerHTML = lencana(d[3], d[3] === 'Habis' ? M : H);
      contoh.parentElement.appendChild(r);
    });
    var n = document.querySelectorAll('tr.bahan-row').length;
    if (q('#resultInfo')) q('#resultInfo').textContent = 'Menampilkan ' + n + ' dari ' + n + ' bahan (contoh)';
    if (q('#badgeTotal')) q('#badgeTotal').textContent = n + ' bahan';
    // Samakan kartu ringkasan dengan baris contoh.
    var habis = document.querySelectorAll('tr.bahan-row[data-status="Habis"]').length;
    var angka = { 'Total Bahan': n, 'Stok Tersedia': n - habis, 'Stok Habis': habis };
    document.querySelectorAll('main div, main span, main p').forEach(function (e) {
      var k = e.textContent.trim(), nilai = e.nextElementSibling;
      if (!e.children.length && k in angka && nilai && /^\d+$/.test(nilai.textContent.trim())) nilai.textContent = angka[k];
    });
  }

  if (hal === 'produk.html') {
    var kartu = q('main [data-name]'); if (!kartu) return;
    [['Ayam Bakar Madu', '🟠 Menipis', '3 porsi', 'aktif'], ['Sate Ayam', '🔴 Habis', '0 porsi', 'aktif'], ['Jus Alpukat', '🟢 Aman', '15 gelas', 'nonaktif']].forEach(function (d) {
      var c = kartu.cloneNode(true);
      c.dataset.name = d[0].toLowerCase(); c.dataset.status = d[3];
      q('h3', c).textContent = d[0];
      var w = document.createTreeWalker(c, NodeFilter.SHOW_TEXT), t;
      while ((t = w.nextNode())) {
        t.nodeValue = t.nodeValue.replace('Kentang goreng renyah', 'Contoh produk dengan resep').replace('Catat Manual', 'Otomatisasi (resep)')
          .replace('20 porsi', d[2]).replace('🟢 Aman', d[1]).replace(/\bAKTIF\b/, d[3].toUpperCase());
      }
      c.querySelectorAll('[onclick]').forEach(function (e) { e.removeAttribute('onclick'); });
      if (d[3] === 'nonaktif') c.style.opacity = '.6';
      kartu.parentElement.appendChild(c);
    });
  }

  if (hal === 'riwayat_stok.html') {
    buangKosong('Belum ada riwayat stok');
    isiTabel([['06:05', 'Daging ayam', 'Stok Masuk', H, '+15 kg', '18 kg', 'NOTA-0012'], ['06:11', 'Daging ayam', 'Stok Keluar', M, '-0,2 kg', '17,8 kg', 'INV-1041'],
      ['05:50', 'Telur ayam', 'Penyesuaian', K, '-2 butir', '8 butir', 'Pecah'], ['05:30', 'Beras', 'Retur', B, '-1 kg', '25 kg', 'Kembali ke pemasok']].map(function (x) {
        return [x[0], x[1], lencana(x[2], x[3]), '<b style="color:' + x[3] + '">' + x[4] + '</b>', x[5], 'Pemilik Toko', x[6]];
      }));
  }

  if (hal === 'konversi_bahan.html') {
    buangKosong('Belum ada konversi');
    q('main').insertAdjacentHTML('beforeend', [['Beras', '1 kg = 1.000 gram', 'Aktif', H], ['Minyak goreng', '1 liter = 1.000 ml', 'Aktif', H], ['Telur ayam', '1 kg = 16 butir', 'Nonaktif', A]].map(function (x) {
      return '<div class="kartu-konversi p-4 rounded-2xl border border-slate-200 bg-white dark:bg-slate-900 dark:border-slate-800 flex justify-between items-center gap-3" style="margin-top:10px"><div><b>' + x[0] + '</b><div class="text-sm text-slate-500">' + x[1] + '</div></div>' + lencana(x[2], x[3]) + '</div>';
    }).join(''));
  }
});
// Samakan angka ringkasan dengan contoh di halaman yang aslinya kosong.
document.addEventListener('DOMContentLoaded', function () {
  var peta = {
    'resep_produk.html': { 'Produk Dengan Resep': 3, 'Total Komposisi': 8, 'Bahan Tidak Aktif': 0 },
    'riwayat_stok.html': { 'Total Mutasi': 4, 'Stok Masuk': '+15', 'Stok Keluar': '-0,2', 'Penyesuaian': 1 },
    'konversi_bahan.html': { 'Total Konversi': 3, 'Satuan Tujuan': 3 }
  }[location.pathname.split('/').pop()];
  if (!peta) return;
  document.querySelectorAll('main div, main span, main p').forEach(function (e) {
    var k = e.textContent.trim(), n = null;
    if (!e.children.length && k in peta) for (var w = e.parentElement; w && !n && w.tagName !== 'MAIN'; w = w.parentElement) {
      n = Array.prototype.filter.call(w.querySelectorAll('*'), function (x) { return !x.children.length && /^[+-]?\d+$/.test(x.textContent.trim()); })[0];
    }
    if (!e.children.length && k in peta && n && /^[+-]?\d+$/.test(n.textContent.trim())) n.textContent = peta[k];
    if (!e.children.length && /^Menampilkan 0 /.test(k)) e.textContent = 'Menampilkan contoh data';
  });
});

// Staf contoh
document.addEventListener('DOMContentLoaded', function () {
  var tb = document.getElementById('tabel-staf');
  if (!tb) return;
  function opsi(id, i) { var s = document.getElementById(id), o = s ? [].filter.call(s.options, function (x) { return x.value; }) : []; return o.length ? o[i % o.length].value : ''; }
  [['Rina Kartika', 'rina@contoh.id', 'Kasir', 'Aktif', 0, 0], ['Joko Prasetyo', 'joko@contoh.id', 'Dapur', 'Aktif', 1, 0], ['Maya Sari', 'maya@contoh.id', 'Kasir', 'Nonaktif', 0, 1]].forEach(function (d) {
    var tr = document.createElement('tr');
    tr.className = 'baris-staf';
    tr.dataset.cari = (d[0] + ' ' + d[1]).toLowerCase(); tr.dataset.peran = opsi('filter-peran', d[4]); tr.dataset.status = opsi('filter-status', d[5]); tr.dataset.cabang = opsi('filter-cabang', 0);
    var warna = d[3] === 'Aktif' ? '#059669' : '#64748b';
    tr.innerHTML = ['<b>' + d[0] + '</b>', d[1], d[2], '<span style="color:' + warna + ';font-weight:600">' + d[3] + '</span>',
      '<button type="button" class="px-3 py-2 rounded-lg bg-slate-100 text-xs font-semibold text-slate-700" onclick="alert(\'Mode pratinjau: perubahan tidak disimpan.\')">Ubah</button>']
      .map(function (c) { return '<td class="px-4 py-3">' + c + '</td>'; }).join('');
    tb.appendChild(tr);
  });
  var angka = { 'Total Staf': '3 Orang', 'Akun Aktif': '2 Orang' };
  document.querySelectorAll('main div, main span, main p').forEach(function (e) {
    var n = e.nextElementSibling;
    if (!e.children.length && e.textContent.trim() in angka && n) n.textContent = angka[e.textContent.trim()];
  });
  var kosong = document.getElementById('staf-kosong');
  if (kosong) kosong.style.display = 'none';
});

// Pratinjau: opsi "Tanpa Stok", tombol Suplai bahan baku, dan riwayat stok lintas bulan.
document.addEventListener('DOMContentLoaded', function () {
  var hal = location.pathname.split('/').pop();
  if (hal === 'produk.html') {
    document.querySelectorAll('input[name="mode_stok"][value="catat_sendiri"]').forEach(function (r) {
      var asli = r.closest('label'), baru = asli.cloneNode(true), i = baru.querySelector('input');
      i.value = 'tanpa_stok'; i.removeAttribute('id'); i.removeAttribute('onclick');
      var teks = baru.querySelectorAll('span span');
      teks[0].textContent = 'Tanpa Stok';
      teks[1].textContent = 'Stok tidak dihitung, selalu bisa dijual. Cocok untuk gorengan, es batu, atau lauk eceran.';
      asli.parentElement.appendChild(baru);
      asli.parentElement.className = 'grid grid-cols-1 sm:grid-cols-3 gap-3';
      i.addEventListener('click', function () { var f = i.closest('form'); f.querySelectorAll('[id*="section-"]').forEach(function (s) { s.classList.add('hidden'); }); });
    });
    var k = document.querySelector('main [data-name]');
    if (k) {
      var c = k.cloneNode(true); c.dataset.name = 'gorengan tempe'; c.querySelector('h3').textContent = 'Gorengan Tempe';
      var w = document.createTreeWalker(c, NodeFilter.SHOW_TEXT), t;
      while ((t = w.nextNode())) t.nodeValue = t.nodeValue.replace('Kentang goreng renyah', 'Dijual tanpa hitung stok').replace('Catat Manual', 'Tanpa Stok').replace('20 porsi', 'Selalu ada').replace('🟢 Aman', '∞').replace('Rp 12.000', 'Rp 2.000');
      c.querySelectorAll('[onclick]').forEach(function (e) { e.removeAttribute('onclick'); });
      k.parentElement.insertBefore(c, k);
    }
  }
  if (hal === 'riwayat_stok.html') {
    var tb = document.querySelector('main table').tBodies[0];
    var tgl = function (m) { var d = new Date(); d.setDate(d.getDate() - m); return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).replace('Agt', 'Agu'); };
    Array.prototype.slice.call(tb.rows).forEach(function (r) { r.cells[0].textContent = tgl(0) + ', ' + r.cells[0].textContent; });
    [35, 68].forEach(function (m) { var r = tb.rows[0].cloneNode(true); r.cells[0].textContent = tgl(m) + ', 09:00'; tb.appendChild(r); });
  }
  if (hal === 'bahan_baku.html') {
    document.body.insertAdjacentHTML('beforeend', '<div id="modal-suplai" class="fixed inset-0 hidden items-end justify-center p-3" style="background:rgba(15,23,42,.6);z-index:120"><div class="w-full max-w-sm rounded-2xl bg-white dark:bg-slate-900 p-5 space-y-3">'
      + '<div class="flex justify-between"><div><b>Suplai bahan</b><div id="sNama" class="text-sm text-slate-500"></div></div><button type="button" id="sTutup" aria-label="Tutup" style="min-width:40px;font-size:22px">×</button></div>'
      + '<input id="sJumlah" type="number" inputmode="decimal" min="0" step="any" placeholder="Jumlah masuk" class="w-full px-4 py-3 rounded-xl border border-slate-300 dark:bg-slate-800" style="font-size:20px;font-weight:700">'
      + '<div class="grid grid-cols-3 gap-2">' + [1, 5, 10].map(function (n) { return '<button type="button" data-n="' + n + '" class="py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-sm font-bold">+' + n + '</button>'; }).join('') + '</div>'
      + '<div id="sHasil" class="text-sm text-center p-3 rounded-xl" style="background:#ecfdf5;color:#065f46"></div>'
      + '<p class="text-xs text-slate-500">Menambah stok langsung, tanpa nota dan tanpa mencatat uang keluar.</p>'
      + '<button type="button" id="sSimpan" class="w-full py-3 rounded-xl text-white font-bold" style="background:#059669">Tambah stok</button></div></div>');
    var md = document.getElementById('modal-suplai'), inp = document.getElementById('sJumlah'), baris, stok, satuan;
    var hitung = function () { document.getElementById('sHasil').innerHTML = stok + ' ' + satuan + ' → <b>' + (Math.round((stok + (+inp.value || 0)) * 100) / 100) + ' ' + satuan + '</b>'; };
    var tutup = function () { md.classList.add('hidden'); md.classList.remove('flex'); };
    document.querySelectorAll('tr.bahan-row').forEach(function (r) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = '+ Suplai';
      b.className = 'px-3 py-2 rounded-xl text-xs font-bold text-white'; b.style.cssText = 'background:#059669;margin-right:6px';
      b.onclick = function () { baris = r; stok = parseFloat(r.cells[3].firstChild.textContent.replace(',', '.')) || 0; satuan = r.dataset.satuan; inp.value = ''; document.getElementById('sNama').textContent = r.dataset.nama; hitung(); md.classList.remove('hidden'); md.classList.add('flex'); };
      var sel = r.cells[r.cells.length - 1]; (sel.querySelector('div') || sel).prepend(b);
    });
    inp.oninput = hitung; document.getElementById('sTutup').onclick = tutup;
    md.querySelectorAll('[data-n]').forEach(function (b) { b.onclick = function () { inp.value = (+inp.value || 0) + +b.dataset.n; hitung(); }; });
    document.getElementById('sSimpan').onclick = function () {
      if (!(+inp.value > 0)) return inp.focus();
      baris.cells[3].firstChild.textContent = Math.round((stok + +inp.value) * 100) / 100; tutup();
    };
  }
});

// Resep contoh: masuk ke daftar resep asli, jadi tombol "Lihat" memakai jendela detail bawaan.
document.addEventListener('DOMContentLoaded', function () {
  var tb = document.getElementById('resepTableBody');
  if (!tb || typeof DATA_RESEP === 'undefined') return;
  function b(nama, jumlah, satuan, stok, resep) { return { nama: nama, jumlah: jumlah, satuan: satuan, stok: stok, aktif: true, resep_bahan: resep || null }; }
  var airJahe = { hasil_per_produksi: 2, takaran: 0.15, satuan: 'liter', komponen: [
    { nama: 'Air', per_batch: 2, per_takaran: 0.15, satuan: 'liter', anak: null },
    { nama: 'Jahe', per_batch: 200, per_takaran: 15, satuan: 'gram', anak: null }] };
  var DATA = [
    [901, 'STMJ', 'Minuman', [b('Susu segar', 200, 'ml', 3000), b('Telur ayam kampung', 1, 'butir', 20), b('Madu', 20, 'ml', 500), b('Air jahe', 0.15, 'liter', 2, airJahe)]],
    [902, 'Ayam Geprek', 'Makanan', [b('Daging ayam', 0.2, 'kg', 18), b('Sambal dasar', 0.05, 'kg', 6)]],
    [903, 'Es Teh Manis', 'Minuman', [b('Teh', 5, 'gram', 400), b('Gula pasir', 20, 'gram', 4000)]]
  ];
  var kosong = tb.querySelector('td[colspan]'); if (kosong) kosong.parentElement.remove();
  DATA.forEach(function (d) {
    var id = d[0], bahan = d[3];
    DATA_RESEP.push({ id: id, nama: d[1], kategori: d[2], aktif: true, mode_stok: 'otomatis', jumlah_bahan: bahan.length, bahan: bahan });
    var cari = [d[1], d[2]].concat(bahan.map(function (x) { return x.nama; })).concat(id === 901 ? ['jahe', 'air'] : []).join(' ').toLowerCase();
    tb.insertAdjacentHTML('beforeend', '<tr class="resep-row" data-produk-id="' + id + '" data-kategori="' + d[2].toLowerCase() + '" data-status="aktif" data-search="' + cari + '">'
      + '<td class="px-5 sm:px-6 py-4"><div class="flex items-center gap-3"><div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fa-solid fa-utensils"></i></div><div class="min-w-0"><p class="text-sm font-bold text-slate-800 dark:text-slate-100">' + d[1] + '</p><p class="text-[10px] text-slate-400 mt-0.5">Produk #' + id + '</p></div></div></td>'
      + '<td class="px-4 py-4"><span class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold">' + d[2] + '</span></td>'
      + '<td class="px-4 py-4 text-center"><button type="button" onclick="lihatDetailResep(' + id + ')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-50 text-indigo-600 text-[11px] font-bold"><i class="fa-solid fa-list"></i> ' + bahan.length + ' bahan</button></td>'
      + '<td class="px-4 py-4"><span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">Aktif</span></td>'
      + '<td class="px-5 sm:px-6 py-4 text-right"><button type="button" onclick="lihatDetailResep(' + id + ')" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 text-slate-600 text-[11px] font-bold"><i class="fa-solid fa-eye"></i> Lihat</button></td></tr>');
  });
});

// Pratinjau: tombol Hapus untuk staf dan konversi satuan.
document.addEventListener('DOMContentLoaded', function () {
  function tombol(nama, elemen, hitung) {
    var b = document.createElement('button'); b.type = 'button'; b.textContent = 'Hapus';
    b.className = 'px-3 py-2 rounded-lg text-xs font-bold'; b.style.cssText = 'background:#fff1f2;color:#e11d48;margin-left:6px';
    b.onclick = function () { if (confirm('Hapus ' + nama + '?')) { elemen.remove(); hitung(); } };
    return b;
  }
  function angka(label, nilai) {
    document.querySelectorAll('main div, main span, main p').forEach(function (e) {
      if (e.children.length || e.textContent.trim() !== label) return;
      for (var w = e.parentElement; w && w.tagName !== 'MAIN'; w = w.parentElement) {
        var n = Array.prototype.filter.call(w.querySelectorAll('*'), function (x) { return !x.children.length && /^\d+( Orang)?$/.test(x.textContent.trim()); })[0];
        if (n) { n.textContent = n.textContent.replace(/\d+/, nilai); return; }
      }
    });
  }
  function hitungStaf() {
    var b = Array.prototype.slice.call(document.querySelectorAll('tr.baris-staf'));
    angka('Total Staf', b.length);
    angka('Akun Aktif', b.filter(function (r) { return !/Nonaktif/.test(r.textContent); }).length);
  }
  document.querySelectorAll('tr.baris-staf').forEach(function (r) {
    r.cells[r.cells.length - 1].appendChild(tombol(r.querySelector('b').textContent, r, hitungStaf));
  });
  document.querySelectorAll('.kartu-konversi').forEach(function (k) {
    k.lastElementChild.after(tombol(k.querySelector('b').textContent, k, function () { angka('Total Konversi', document.querySelectorAll('.kartu-konversi').length); }));
  });
});
