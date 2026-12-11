// Mobile saja: rapikan judul, kartu angka, filter, tabel, dan tombol aksi utama.
(function () {
  var mq = window.matchMedia('(max-width: 767px)');
  var AKSI = /^\+?\s*(Tambah|Simpan|Bayar|Buat|Catat)\b/i;
  function teks(el) { return (el ? el.textContent : '').replace(/\s+/g, ' ').trim(); }
  function semua(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  function judulGanda() {
    var atas = teks(document.querySelector('header h1'));
    semua('main h1, main h2').forEach(function (h) {
      if (atas && teks(h) === atas) h.classList.add('judul-ganda');
    });
  }

  function kartuAngka() {
    semua('main .grid').forEach(function (g) {
      var n = g.children.length;
      if (n < 2 || n > 6 || g.querySelector('input,select,textarea,table,canvas,button,img,.grid')) return;
      var angka = Array.prototype.every.call(g.children, function (c) {
        return teks(c).length < 130 && c.querySelector('[class*="text-xl"],[class*="text-2xl"],[class*="text-3xl"]');
      });
      if (!angka) return;
      g.classList.add('ringkas');
      g.classList.toggle('ganjil', n % 2 === 1);
    });
  }

  function filter() {
    semua('main .grid').forEach(function (g) {
      if (g.classList.contains('saring') || g.querySelectorAll(':scope > select').length < 2) return;
      g.classList.add('saring');
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'tombol-saring';
      b.textContent = 'Tampilkan filter';
      b.setAttribute('aria-expanded', 'false');
      b.addEventListener('click', function () {
        var buka = g.classList.toggle('buka');
        b.textContent = buka ? 'Sembunyikan filter' : 'Tampilkan filter';
        b.setAttribute('aria-expanded', String(buka));
      });
      g.insertBefore(b, g.children[1]);
    });
  }

  function kartuTabel() {
    semua('main table').forEach(function (tbl) {
      var heads = semua('thead th', tbl).map(teks);
      if (!heads.length) return;
      semua('tbody tr', tbl).forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) {
          if (td.tagName === 'TD' && heads[i] && !td.hasAttribute('data-label') && !td.hasAttribute('colspan')) {
            td.setAttribute('data-label', heads[i]);
            // Isi sel dibungkus agar teks + ikon tetap satu blok di sisi kanan kartu.
            var isi = document.createElement('div');
            isi.className = 'isi';
            while (td.firstChild) isi.appendChild(td.firstChild);
            td.appendChild(isi);
          }
        });
      });
      tbl.classList.add('kartu-tabel');
    });
  }

  function tombolMengambang(label, aksi) {
    var nav = document.querySelector('nav[aria-label="Navigasi utama"]');
    var bar = document.createElement('div');
    bar.className = 'aksi-bar';
    bar.style.bottom = ((nav ? nav.offsetHeight : 0) + 16) + 'px';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = label;
    btn.addEventListener('click', aksi);
    bar.appendChild(btn);
    document.body.appendChild(bar);
    return bar;
  }

  // Halaman toko (punya navigasi bawah). Kasir dan Dashboard dilewati: aksinya sudah selalu terlihat.
  function aksiUtama() {
    if (!document.querySelector('nav[aria-label="Navigasi utama"]')) return;
    if (document.getElementById('url-menu') || document.getElementById('cartPanel') || document.getElementById('cards-container')) return;
    var asli = semua('main button, main a').filter(function (el) {
      return AKSI.test(teks(el)) && !/QR/.test(teks(el)) && el.offsetParent !== null;
    })[0];
    if (!asli || !('IntersectionObserver' in window)) return;
    var bar = tombolMengambang(teks(asli), function () { asli.click(); });
    new IntersectionObserver(function (e) {
      bar.classList.toggle('tampil', !e[0].isIntersecting);
    }).observe(asli);
  }

  function rapikan() { judulGanda(); kartuAngka(); filter(); kartuTabel(); }

  var sudah = false;
  function jalan() {
    if (!mq.matches || sudah) return;
    sudah = true;
    rapikan();
    aksiUtama();
    var main = document.querySelector('main');
    if (main) {
      var tunda = false;
      // Baris dan kartu yang dirender ulang oleh JS ikut dirapikan.
      new MutationObserver(function () {
        if (tunda) return;
        tunda = true;
        requestAnimationFrame(function () { tunda = false; rapikan(); });
      }).observe(main, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', jalan);
  else jalan();
  mq.addEventListener('change', jalan);
})();
