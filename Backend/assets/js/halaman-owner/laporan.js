// assets/js/halaman-owner/laporan.js
// Modal "Unduh Laporan" (include/halaman-owner/modal_laporan.php): pilih format, periode, dan topik, lalu ambil berkasnya dari
// process/laporan/laporan_process.php lewat fetch. Berhasil = berkas (PDF / XLSX) disimpan lewat tautan sementara;
// ditolak / tidak sah = JSON {success:false, message} yang ditampilkan di dalam modal (halaman tidak berpindah).
// Fungsi global: bukaModalLaporan(format, opsi), tutupModalLaporan(), unduhLaporan().
(function () {
    const modal = document.getElementById('modal-laporan');
    if (!modal) return;

    const cfg = Object.assign({ endpoint: '', mode: 'toko', tokoId: 0, tokoNama: '', hari: '' }, window.LAPORAN_CFG || {});
    const elDari = document.getElementById('laporan-dari');
    const elSampai = document.getElementById('laporan-sampai');
    const elPesan = document.getElementById('laporan-pesan');
    const tombol = document.getElementById('laporan-unduh');
    const teksTombol = document.getElementById('laporan-unduh-teks');
    const MAKS_HARI = 366;
    let format = 'xlsx';
    let sasaran = { mode: cfg.mode, tokoId: cfg.tokoId, tokoNama: cfg.tokoNama };
    let sedangUnduh = false;

    // ---------- tanggal (semua dihitung dari "hari ini" server agar sama dengan data)
    function dariTeks(t) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t || '');
        return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date();
    }
    function keTeks(d) {
        const p = (n) => String(n).padStart(2, '0');
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
    }
    function geser(d, hari) {
        const x = new Date(d.getFullYear(), d.getMonth(), d.getDate());
        x.setDate(x.getDate() + hari);
        return x;
    }
    function isiPreset(nama) {
        const hari = dariTeks(cfg.hari);
        let a = hari;
        let b = hari;
        if (nama === '7_hari') a = geser(hari, -6);
        else if (nama === '30_hari') a = geser(hari, -29);
        else if (nama === 'bulan_ini') a = new Date(hari.getFullYear(), hari.getMonth(), 1);
        else if (nama === 'bulan_lalu') {
            a = new Date(hari.getFullYear(), hari.getMonth() - 1, 1);
            b = new Date(hari.getFullYear(), hari.getMonth(), 0);
        }
        if (elDari) elDari.value = keTeks(a);
        if (elSampai) elSampai.value = keTeks(b);
    }

    // ---------- tampilan
    function tampilFormat() {
        modal.querySelectorAll('.laporan-format-btn').forEach((b) => {
            const aktif = b.getAttribute('data-format') === format;
            b.classList.toggle('border-indigo-600', aktif);
            b.classList.toggle('bg-indigo-50', aktif);
            b.classList.toggle('dark:bg-indigo-950/40', aktif);
            b.classList.toggle('border-slate-200', !aktif);
            b.classList.toggle('dark:border-slate-700', !aktif);
        });
        if (teksTombol && !sedangUnduh) teksTombol.textContent = format === 'pdf' ? 'Unduh PDF' : 'Unduh Excel';
    }
    function pesan(teks, jenis) {
        if (!elPesan) return;
        elPesan.textContent = teks || '';
        elPesan.classList.toggle('hidden', !teks);
        elPesan.classList.remove('bg-red-50', 'text-red-700', 'bg-emerald-50', 'text-emerald-700', 'bg-slate-100', 'text-slate-700');
        if (jenis === 'galat') elPesan.classList.add('bg-red-50', 'text-red-700');
        else if (jenis === 'ok') elPesan.classList.add('bg-emerald-50', 'text-emerald-700');
        else elPesan.classList.add('bg-slate-100', 'text-slate-700');
    }
    function sibuk(ya) {
        sedangUnduh = ya;
        if (tombol) tombol.disabled = ya;
        if (teksTombol) teksTombol.textContent = ya ? 'Menyiapkan laporan...' : (format === 'pdf' ? 'Unduh PDF' : 'Unduh Excel');
    }

    // ---------- buka / tutup
    window.bukaModalLaporan = function (f, opsi) {
        format = f === 'pdf' ? 'pdf' : 'xlsx';
        sasaran = { mode: cfg.mode, tokoId: cfg.tokoId, tokoNama: cfg.tokoNama };
        if (opsi) sasaran = Object.assign(sasaran, opsi);
        const label = document.getElementById('laporan-sasaran');
        if (label) label.textContent = sasaran.mode === 'semua' ? 'Semua cabang milik Anda' : sasaran.tokoNama;
        if (elDari && !elDari.value) isiPreset('bulan_ini');
        pesan('', '');
        sibuk(false);
        tampilFormat();
        modal.classList.remove('hidden');
    };
    window.tutupModalLaporan = function () {
        if (sedangUnduh) return;
        modal.classList.add('hidden');
    };

    modal.addEventListener('click', (e) => { if (e.target === modal) window.tutupModalLaporan(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) window.tutupModalLaporan(); });
    modal.querySelectorAll('.laporan-format-btn').forEach((b) => b.addEventListener('click', () => { format = b.getAttribute('data-format'); tampilFormat(); }));
    modal.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => { isiPreset(b.getAttribute('data-preset')); pesan('', ''); }));

    // ---------- unduh
    function namaDariHeader(res, cadangan) {
        const cd = res.headers.get('Content-Disposition') || '';
        const m = /filename="([^"]+)"/.exec(cd);
        return m ? m[1] : cadangan;
    }

    window.unduhLaporan = async function () {
        if (sedangUnduh) return;

        const dari = elDari ? elDari.value : '';
        const sampai = elSampai ? elSampai.value : '';
        const topik = Array.from(modal.querySelectorAll('.laporan-topik:checked')).map((c) => c.value);

        if (!dari || !sampai) return pesan('Isi tanggal awal dan tanggal akhir.', 'galat');
        if (sampai < dari) return pesan('Tanggal akhir tidak boleh lebih awal dari tanggal awal.', 'galat');
        if ((dariTeks(sampai) - dariTeks(dari)) / 86400000 + 1 > MAKS_HARI) return pesan('Periode paling lama ' + MAKS_HARI + ' hari.', 'galat');
        if (!topik.length) return pesan('Pilih minimal satu isi laporan.', 'galat');

        const q = new URLSearchParams();
        q.set('format', format);
        q.set('dari', dari);
        q.set('sampai', sampai);
        q.set('mode', sasaran.mode);
        if (sasaran.mode !== 'semua') q.set('toko_id', String(sasaran.tokoId));
        topik.forEach((t) => q.append('bagian[]', t));

        sibuk(true);
        pesan('Menyiapkan laporan, mohon tunggu...', 'info');

        try {
            const res = await fetch(cfg.endpoint + '?' + q.toString(), { credentials: 'same-origin' });
            const jenis = (res.headers.get('Content-Type') || '').toLowerCase();

            if (jenis.indexOf('application/json') === 0) {
                const json = await res.json();
                throw new Error((json && json.message) || 'Laporan gagal dibuat.');
            }
            if (!res.ok) throw new Error('Server menjawab dengan galat ' + res.status + '.');

            const blob = await res.blob();
            const nama = namaDariHeader(res, 'laporan-' + dari + '_' + sampai + '.' + format);
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = nama;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
            pesan('Laporan berhasil dibuat: ' + nama, 'ok');
        } catch (e) {
            pesan(e && e.message ? e.message : 'Tidak dapat menghubungi server.', 'galat');
        } finally {
            sibuk(false);
        }
    };

    tampilFormat();
})();
