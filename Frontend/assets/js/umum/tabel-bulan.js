// Tabel/daftar bertanggal: digulir di dalam kotaknya, dikelompokkan per bulan (judul bulan, kepala tabel, baris).
(function () {
  var BLN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
  var SGK = ['jan','feb','mar','apr','mei','jun','jul','agu','sep','okt','nov','des'];
  function kunci(t) {
    var m;
    if ((m = t.match(/(\d{4})-(\d\d)-\d\d/))) return m[1] + m[2];
    if ((m = t.match(/\d{1,2}[\/](\d{1,2})(?:[\/](\d{4}))?/))) return (m[2] || new Date().getFullYear()) + ('0' + m[1]).slice(-2);
    if ((m = t.match(/\d{1,2}\s+(Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agu|Sep|Okt|Nov|Des)[a-z]*\s*(\d{4})?/i))) return (m[2] || new Date().getFullYear()) + ('0' + (SGK.indexOf(m[1].toLowerCase()) + 1)).slice(-2);
    return '';
  }
  function nama(k) { return BLN[+k.slice(4) - 1] + ' ' + k.slice(0, 4); }
  function kelompok(wadah, baris, buatPenanda) {
    var grup = {};
    baris.forEach(function (b) { var k = kunci(b.textContent); if (k) (grup[k] = grup[k] || []).push(b); });
    var urut = Object.keys(grup).sort().reverse();
    urut.forEach(function (k) {
      buatPenanda(k).forEach(function (p) { p.setAttribute('data-bulan', ''); wadah.appendChild(p); });
      grup[k].forEach(function (b) { wadah.appendChild(b); });
    });
    return urut.length;
  }
  function proses() {
    // Sembunyikan tombol halaman bila hanya satu halaman (1 / 1).
    ['rt', 'mk', 'tbb'].forEach(function (p) {
      var no = document.getElementById(p + 'NomorHalaman'), bar = document.getElementById(p + 'Halaman');
      if (no && bar) bar.style.display = /\/\s*1$/.test(no.textContent.trim()) ? 'none' : '';
    });
    document.querySelectorAll('main table').forEach(function (t) {
      var kepala = t.tHead && t.tHead.rows[0], isi = t.tBodies[0];
      if (!kepala || !isi || !/tanggal|waktu|daftar/i.test(kepala.textContent)) return;
      isi.querySelectorAll('tr[data-bulan]').forEach(function (x) { x.remove(); });
      var n = kelompok(isi, Array.prototype.slice.call(isi.rows), function (k) {
        var j = document.createElement('tr'); j.className = 'judul-bulan';
        j.innerHTML = '<td colspan="' + kepala.cells.length + '">' + nama(k) + '</td>';
        var h = document.createElement('tr'); h.className = 'kepala-bulan';
        h.innerHTML = Array.prototype.map.call(kepala.cells, function (c) { return '<td>' + c.textContent.trim() + '</td>'; }).join('');
        return [j, h];
      });
      if (n) { t.classList.add('per-bulan'); t.parentElement.classList.add('gulir-bulan'); }
    });
    var kartu = document.getElementById('rtKartu');
    if (kartu) {
      kartu.querySelectorAll('[data-bulan]').forEach(function (x) { x.remove(); });
      if (kelompok(kartu, Array.prototype.slice.call(kartu.children), function (k) {
        var d = document.createElement('div'); d.className = 'judul-bulan'; d.textContent = nama(k); return [d];
      })) kartu.classList.add('gulir-bulan');
    }
  }
  function mulai() {
    var css = document.createElement('style');
    css.textContent = '.gulir-bulan{max-height:65vh;overflow:auto!important;overscroll-behavior:auto}'
      + 'tr.judul-bulan>td,div.judul-bulan{position:sticky;top:0;z-index:5;background:#eef2ff!important;color:#3730a3;font-weight:800;font-size:13px;padding:10px 14px!important;text-align:left}'
      + 'tr.kepala-bulan>td{font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;padding:8px 14px;background:#f8fafc}'
      + '.dark tr.judul-bulan>td,.dark div.judul-bulan{background:#1e1b4b!important;color:#c7d2fe}.dark tr.kepala-bulan>td{background:#0f172a}'
      + 'table.per-bulan>thead{display:none}div.judul-bulan{border-radius:10px;margin:4px 0}'
      + '@media(max-width:767px){table.per-bulan tr.kepala-bulan{display:none!important}table.per-bulan tr.judul-bulan{padding:0!important;border:0!important;background:none!important;position:sticky;top:0;z-index:5}table.per-bulan tr.judul-bulan>td{display:block!important;border-radius:10px;border:0!important;margin:0}table.per-bulan tr.judul-bulan>td::before{content:none}}';
    document.head.appendChild(css);
    var main = document.querySelector('main'); if (!main) return;
    var amati = new MutationObserver(jalan), tunggu;
    function jalan() {
      clearTimeout(tunggu);
      tunggu = setTimeout(function () { amati.disconnect(); proses(); amati.observe(main, { childList: true, subtree: true }); }, 60);
    }
    amati.observe(main, { childList: true, subtree: true }); jalan();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai); else mulai();
})();
