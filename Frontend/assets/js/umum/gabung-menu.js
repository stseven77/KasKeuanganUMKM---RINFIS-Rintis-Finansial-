// Halaman serumpun disatukan: satu menu di sidebar, berpindah lewat tab di atas halaman.
(function () {
  var GRUP = [
    ['Produk', [['produk', 'Produk'], ['kategori_produk', 'Kategori']]],
    ['Bahan & Stok', [['bahan_baku', 'Bahan'], ['transaksi_bahan_baku', 'Pembelian'], ['konversi_bahan', 'Konversi']]],
    ['Pesanan', [['daftar_pesanan', 'Dapur'], ['antrian_pesanan', 'Antrian']]],
    ['Kas & Akun', [['mutasi_kas', 'Mutasi Kas'], ['akun_pembayaran', 'Akun']]]
  ];
  function nama(url) { return (url || '').split(/[?#]/)[0].split('/').pop().replace(/\.(php|html)$/, ''); }
  function jalan() {
    if (location.pathname.indexOf('multicabang') >= 0) return cabang();
    var kini = nama(location.pathname);
    GRUP.forEach(function (g) {
      // Hanya menu yang memang ada di sidebar (mengikuti hak akses peran).
      var ada = [];
      g[1].forEach(function (h) {
        var a = Array.prototype.filter.call(document.querySelectorAll('a[href]'), function (x) {
          var u = x.getAttribute('href'); return nama(u) === h[0] && u.indexOf('multicabang') < 0 && x.closest('aside, [id*="idebar"]');
        });
        if (a.length) ada.push({ id: h[0], label: h[1], a: a });
      });
      if (ada.length < 2) return;
      var aktif = ada.some(function (x) { return x.id === kini; });
      ada.forEach(function (x, i) {
        x.a.forEach(function (el) {
          if (i) { el.style.display = 'none'; return; }
          var s = el.querySelector('span') || el; s.textContent = g[0];
          if (aktif) el.setAttribute('aria-current', 'page');
        });
      });
      var main = document.querySelector('main');
      if (!aktif || !main || document.getElementById('tabGabung')) return;
      var nav = document.createElement('nav');
      nav.id = 'tabGabung'; nav.setAttribute('aria-label', g[0]);
      nav.style.cssText = 'display:flex;gap:4px;padding:4px;border-radius:16px;background:rgba(148,163,184,.22);overflow-x:auto;margin-bottom:14px';
      ada.forEach(function (x) {
        var t = document.createElement('a'), on = x.id === kini;
        t.href = x.a[0].getAttribute('href'); t.textContent = x.label;
        if (on) t.setAttribute('aria-current', 'page');
        t.style.cssText = 'flex:1 0 auto;text-align:center;padding:10px 12px;border-radius:12px;font-size:13px;font-weight:700;white-space:nowrap' + (on ? ';background:#4f46e5;color:#fff' : '');
        nav.appendChild(t);
      });
      main.insertBefore(nav, main.firstChild);
    });
  }
  function tautan(jalur) {
    return Array.prototype.filter.call(document.querySelectorAll('aside a[href], [id*="idebar"] a[href]'), function (a) {
      return a.href.indexOf(jalur) >= 0;
    });
  }
  // Multi cabang: nama dan ikon sidebar disamakan dengan navigasi bawah, setup toko jadi satu menu.
  function cabang() {
    ['akun_pembayaran', 'diskon', 'desain_struk'].forEach(function (n) {
      tautan('halaman-multicabang/' + n + '.').forEach(function (a) { a.style.display = 'none'; });
    });
    document.querySelectorAll('nav[aria-label="Navigasi utama"] a[href]').forEach(function (b) {
      var n = nama(b.getAttribute('href')), label = b.textContent.trim(), ikon = b.querySelector('i');
      tautan('halaman-multicabang/' + n + '.').forEach(function (a) {
        var s = a.querySelector('span') || a, i = a.querySelector('i');
        s.textContent = n === 'produk' ? 'Setup Toko' : label;
        if (i && ikon) i.className = ikon.className;
        if (n === 'produk' && /(akun_pembayaran|diskon|desain_struk)\./.test(location.pathname)) a.setAttribute('aria-current', 'page');
      });
    });
  }
  // Toko: kategori dan isinya diurutkan dari yang paling sering dipakai.
  function urutkan() {
    if (location.pathname.indexOf('multicabang') >= 0) return;
    var URUT = [
      ['transaksi-menu', ['kasir', 'daftar_pesanan', 'antrian_pesanan', 'riwayat_transaksi', 'qr_order', 'pelanggan_member', 'diskon', 'desain_struk']],
      ['produk-menu', ['produk', 'kategori_produk', 'bahan_baku', 'transaksi_bahan_baku', 'konversi_bahan', 'resep_produk', 'riwayat_stok']],
      ['keuangan-menu', ['mutasi_kas', 'akun_pembayaran', 'tagihan']],
      ['operasional-menu', ['staf', 'toko', 'feedback']]
    ];
    var blok = [];
    URUT.forEach(function (u) {
      var menu = document.getElementById(u[0]);
      if (!menu) return;
      u[1].forEach(function (n) {
        Array.prototype.slice.call(menu.querySelectorAll('a[href]')).forEach(function (a) {
          if (nama(a.getAttribute('href')) !== n) return;
          var el = a; while (el.parentElement !== menu) el = el.parentElement;
          menu.appendChild(el);
        });
      });
      blok.push(menu.parentElement);
    });
    // Urutan kategori: Transaksi, Produk, Keuangan, Operasional.
    var induk = blok[0] && blok[0].parentElement;
    if (!induk || !blok.every(function (b) { return b.parentElement === induk; })) return;
    var penanda = Array.prototype.filter.call(induk.children, function (c) { return blok.indexOf(c) >= 0; })[0];
    var jangkar = document.createComment('urut'); induk.insertBefore(jangkar, penanda);
    blok.forEach(function (b) { induk.insertBefore(b, jangkar); });
    jangkar.remove();
  }
  document.addEventListener('DOMContentLoaded', urutkan);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', jalan); else jalan();
})();
