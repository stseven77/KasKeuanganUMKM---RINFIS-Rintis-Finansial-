// assets/js/halaman-owner/dashboard_toko.js
// Grafik "Performa Bisnis" di dashboard toko (pages/halaman-owner/halaman-toko/dashboard.php). Data asli:
//   - rentang awal (7 hari) ditanam halaman di window.DASHBOARD_TOKO.grafikAwal;
//   - rentang lain diminta ke process/toko/dashboard_process.php (JSON) dan disimpan per rentang selama halaman terbuka.
// Setiap rentang membawa SEMUA metrik (omzet, profit, pengeluaran, transaksi, produk terjual), jadi ganti metrik tidak
// meminta data baru. Fungsi global yang dipanggil tombol di halaman: gantiMetrikGrafik, ubahFilterWaktuGrafik.
(function () {
    const cfg = window.DASHBOARD_TOKO || {};
    const kanvas = document.getElementById('salesChart');
    const pesan = document.getElementById('grafik-pesan');

    const METRIK = {
        omzet:          { label: 'Omzet Penjualan (Rp)', warna: '#4f46e5', latar: 'rgba(79, 70, 229, 0.05)', uang: true },
        profit:         { label: 'Laba Bersih (Rp)',     warna: '#10b981', latar: 'rgba(16, 185, 129, 0.05)', uang: true },
        pengeluaran:    { label: 'Pengeluaran (Rp)',     warna: '#ef4444', latar: 'rgba(239, 68, 68, 0.05)', uang: true },
        transaksi:      { label: 'Jumlah Transaksi',     warna: '#4f46e5', latar: 'rgba(79, 70, 229, 0.05)', uang: false },
        produk_terjual: { label: 'Produk Terjual',       warna: '#f59e0b', latar: 'rgba(245, 158, 11, 0.05)', uang: false }
    };
    const AKTIF = 'px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm transition shrink-0';
    const NONAKTIF = 'px-2.5 py-1.5 rounded-lg text-slate-600 dark:text-slate-400 hover:text-indigo-600 transition shrink-0';

    const simpan = {};
    let metrik = 'omzet';
    let rentang = '7_hari';
    let grafik = null;
    let nomorPermintaan = 0;

    if (cfg.grafikAwal) simpan[cfg.grafikAwal.rentang || '7_hari'] = cfg.grafikAwal;

    function gelap() { return document.documentElement.classList.contains('dark'); }
    function rupiah(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function singkat(n) {
        const a = Math.abs(n);
        if (a >= 1000000) return (n / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
        if (a >= 1000) return Math.round(n / 1000).toLocaleString('id-ID') + ' rb';
        return String(Math.round(n));
    }
    function tampilPesan(teks) {
        if (!pesan) return;
        pesan.textContent = teks || '';
        pesan.classList.toggle('hidden', !teks);
    }

    function gambar() {
        const data = simpan[rentang];
        if (!kanvas || !data || typeof Chart === 'undefined') return;

        const m = METRIK[metrik] || METRIK.omzet;
        const nilai = data[metrik] || [];
        const teks = gelap() ? '#94a3b8' : '#64748b';
        const garis = gelap() ? 'rgba(148, 163, 184, 0.15)' : 'rgba(100, 116, 139, 0.1)';

        tampilPesan(nilai.some((v) => v !== 0) ? '' : 'Belum ada data untuk rentang ini.');

        if (!grafik) {
            grafik = new Chart(kanvas.getContext('2d'), {
                type: 'line',
                data: { labels: [], datasets: [{ label: '', data: [], fill: true, tension: 0.3, borderWidth: 3, pointBorderWidth: 2, pointBorderColor: '#ffffff' }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (c) => ' ' + (METRIK[metrik].uang ? rupiah(c.parsed.y) : Math.round(c.parsed.y).toLocaleString('id-ID'))
                            }
                        }
                    },
                    scales: {
                        y: { beginAtZero: true, grid: { color: garis }, ticks: { font: { family: 'Inter', size: 11 }, color: teks, precision: 0, callback: (v) => (METRIK[metrik].uang ? singkat(v) : v) } },
                        x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 }, color: teks, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } }
                    }
                }
            });
        }

        const ds = grafik.data.datasets[0];
        grafik.data.labels = data.labels || [];
        ds.label = m.label;
        ds.data = nilai;
        ds.borderColor = m.warna;
        ds.backgroundColor = m.latar;
        ds.pointBackgroundColor = m.warna;
        ds.pointRadius = (data.labels || []).length > 14 ? 2 : 5;
        grafik.options.scales.y.ticks.color = teks;
        grafik.options.scales.x.ticks.color = teks;
        grafik.options.scales.y.grid.color = garis;
        grafik.update();
    }

    window.gantiMetrikGrafik = function (nilai) {
        if (!METRIK[nilai]) return;
        metrik = nilai;
        gambar();
    };

    window.ubahFilterWaktuGrafik = async function (minta, tombol) {
        const induk = tombol && tombol.parentElement;
        if (induk) {
            Array.from(induk.children).forEach((c) => { c.className = NONAKTIF; });
            tombol.className = AKTIF;
        }

        rentang = minta;

        if (simpan[minta]) {
            gambar();
            return;
        }

        const saya = ++nomorPermintaan;
        tampilPesan('Memuat data...');

        try {
            const url = cfg.endpoint + '?aksi=grafik&toko_id=' + encodeURIComponent(cfg.tokoId) + '&rentang=' + encodeURIComponent(minta);
            const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await res.json();

            if (saya !== nomorPermintaan) return; // sudah ada permintaan yang lebih baru
            if (!json || !json.success) throw new Error((json && json.message) || 'Data grafik gagal dimuat.');

            simpan[minta] = json;
            gambar();
        } catch (e) {
            if (saya !== nomorPermintaan) return;
            if (grafik) { grafik.data.labels = []; grafik.data.datasets[0].data = []; grafik.update(); }
            tampilPesan(e && e.message ? e.message : 'Tidak dapat menghubungi server.');
        }
    };

    // Ganti tema (tombol bulan / matahari di header) mengubah warna sumbu grafik.
    new MutationObserver(() => { if (grafik) gambar(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    if (!kanvas) return;
    if (typeof Chart === 'undefined') { tampilPesan('Pustaka grafik tidak termuat. Periksa koneksi internet lalu muat ulang halaman.'); return; }
    gambar();
})();
