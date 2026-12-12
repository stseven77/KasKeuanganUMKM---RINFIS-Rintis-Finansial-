// assets/js/halaman-admin/pengumuman.js
// Halaman admin "Kirim Pengumuman" (pages/halaman-admin/pengumuman_admin.php): pilih peran penerima, tulis pesan,
// kirim email contoh ke diri sendiri, lalu kirim ke semua penerima setelah PIN. Pengiriman BERTAHAP: browser memanggil
// aksi kirim_batch berulang (tiap panggilan mengirim sekelompok kecil dari daftar penerima yang disimpan di sesi
// server); browser tidak pernah mengirim alamat penerima. Aturan sebenarnya ada di server (PengumumanService); validasi
// di sini hanya agar admin cepat tahu kekurangannya.
// Butuh dari footer admin: kirimAdmin(data) (POST ke admin_process.php + token CSRF, jawaban JSON).
// Konfigurasi dari PHP: window.PENGUMUMAN_CFG = { jumlah, label, maks, maksSubjek, maksIsi, siap, token, berjalan }.
// Penerima: mode "semua pengguna aktif" (semua peran) atau "per peran", dan opsional satu perusahaan (jumlah dihitung ulang
// lewat aksi hitung_penerima). `token` = token sekali pakai per permintaan kirim (mencegah kirim ganda); diganti setiap kali
// server membalas token_baru.
(function () {
    const el = (id) => document.getElementById(id);
    const elSubjek = el('subjek');
    const elIsi = el('isi');
    if (!elSubjek || !elIsi) return;

    const cfg = Object.assign(
        { jumlah: {}, label: {}, maks: 400, maksSubjek: 150, maksIsi: 5000, siap: true, token: '', berjalan: null },
        window.PENGUMUMAN_CFG || {}
    );

    const elPesanAksi = el('pesan-aksi');
    const tombolUji = el('tombol-uji-email');
    const elPerusahaan = el('pilih-perusahaan');
    const tombolKirim = el('tombol-kirim');
    const modal = el('modal-kirim');
    const elPin = el('pin-kirim');
    const elPesanModal = el('pesan-modal');
    const tombolKonfirmasi = el('tombol-konfirmasi');
    const panelProgres = el('panel-progres');
    const tombolLanjut = el('tombol-lanjut');
    const tombolBatal = el('tombol-batal');

    const WARNA = {
        galat: 'text-red-600 dark:text-red-400',
        ok: 'text-green-600 dark:text-green-400',
        info: 'text-gray-500 dark:text-gray-400',
        peringatan: 'text-amber-600 dark:text-amber-400'
    };

    let sedangJalan = false; // perulangan kirim_batch sedang berjalan
    let tandaAktif = null; // tanda pengiriman di server (bukan rahasia; tetap dicocokkan di server)
    let terkunci = false; // isian dikunci selama ada pengiriman (server memakai pesan yang tersimpan saat dimulai)

    function tulis(elemen, teks, jenis) {
        if (!elemen) return;
        elemen.textContent = teks || '';
        elemen.className = elemen.className.replace(/\btext-(red|green|gray|amber)-\d+\b|\bdark:text-(red|green|gray|amber)-\d+\b/g, '').trim() + ' ' + (WARNA[jenis] || '');
    }

    let menghitung = false; // jumlah penerima sedang dimuat ulang (ganti perusahaan)
    let nomorHitung = 0; // untuk membuang jawaban hitung yang sudah usang

    function modeSemua() {
        return !!(el('mode-semua') && el('mode-semua').checked);
    }

    function semuaPeran() {
        return Array.from(document.querySelectorAll('.cek-peran')).map((c) => c.value);
    }

    function peranTerpilih() {
        if (modeSemua()) return semuaPeran();
        return Array.from(document.querySelectorAll('.cek-peran:checked')).map((c) => c.value);
    }

    function idPerusahaan() {
        return elPerusahaan ? (Number(elPerusahaan.value) || 0) : 0;
    }

    function namaPerusahaan() {
        if (!elPerusahaan || !idPerusahaan()) return '';
        const o = elPerusahaan.options[elPerusahaan.selectedIndex];
        return o ? o.textContent.trim() : '';
    }

    function tulisJumlahPeran() {
        document.querySelectorAll('.jml-peran').forEach((s) => { s.textContent = String(Number(cfg.jumlah[s.dataset.peran]) || 0); });
    }

    function deskripsiPenerima() {
        const peran = peranTerpilih();
        const dasar = modeSemua() ? 'semua pengguna aktif' : peran.map((p) => cfg.label[p] || p).join(', ');
        const pr = namaPerusahaan();
        return dasar + (pr ? ' di perusahaan ' + pr : '');
    }

    function hitungPenerima() {
        return peranTerpilih().reduce((n, p) => n + (Number(cfg.jumlah[p]) || 0), 0);
    }

    // ---------- tampilan: hitungan, pratinjau, tombol
    function segarkan() {
        const peran = peranTerpilih();
        const n = hitungPenerima();
        const subjek = elSubjek.value.trim();
        const isi = elIsi.value.trim();

        el('cnt-subjek').textContent = elSubjek.value.length + '/' + cfg.maksSubjek;
        el('cnt-isi').textContent = elIsi.value.length + '/' + cfg.maksIsi;
        el('pv-subjek').textContent = subjek || '(subjek belum diisi)';
        el('pv-isi').textContent = 'Halo, Nama Penerima.\n\n' + (isi || '(isi pesan belum diisi)');

        const ringkas = el('ringkas-penerima');
        if (menghitung) {
            ringkas.textContent = 'Menghitung penerima...';
        } else if (!peran.length) {
            ringkas.textContent = 'Belum ada peran dipilih.';
        } else {
            ringkas.textContent = n + ' penerima: ' + deskripsiPenerima() + '.';
        }

        const lewat = n > cfg.maks;
        el('peringatan-batas').classList.toggle('hidden', !lewat);
        el('peringatan-batas').textContent = lewat
            ? 'Melebihi batas ' + cfg.maks + ' penerima per pengumuman (kuota harian Gmail). Kurangi peran yang dipilih.'
            : '';

        const pesanLengkap = subjek !== '' && isi !== '';
        if (tombolUji) tombolUji.disabled = !cfg.siap || !pesanLengkap || sedangJalan;
        if (tombolKirim) tombolKirim.disabled = !cfg.siap || !pesanLengkap || n < 1 || lewat || terkunci || menghitung;
    }

    function kunciIsian(kunci) {
        terkunci = kunci;
        elSubjek.disabled = kunci;
        elIsi.disabled = kunci;
        document.querySelectorAll('.cek-peran, .aksi-peran, input[name="mode-penerima"]').forEach((c) => { c.disabled = kunci; });
        if (elPerusahaan) elPerusahaan.disabled = kunci;
        aturMode();
    }

    // Mode "semua": kotak peran tercentang semua dan dikunci. Mode "per peran": bebas dipilih.
    function aturMode() {
        const semua = modeSemua();
        document.querySelectorAll('.cek-peran').forEach((c) => {
            if (semua) c.checked = true;
            c.disabled = semua || terkunci;
        });
        document.querySelectorAll('.aksi-peran').forEach((b) => { b.disabled = semua || terkunci; });
        segarkan();
    }

    // Jumlah penerima per peran untuk perusahaan terpilih (0 = semua perusahaan), dihitung server.
    async function muatJumlah() {
        const nomor = ++nomorHitung;
        menghitung = true;
        segarkan();
        try {
            const res = await kirimAdmin({ aksi: 'hitung_penerima', perusahaan_id: idPerusahaan() });
            if (nomor !== nomorHitung) return;
            if (res.success && res.jumlah) {
                cfg.jumlah = res.jumlah;
                tulisJumlahPeran();
                tulis(elPesanAksi, '', 'info');
            } else {
                cfg.jumlah = {};
                tulisJumlahPeran();
                tulis(elPesanAksi, res.message || 'Jumlah penerima gagal dimuat.', 'galat');
            }
        } catch (e) {
            if (nomor !== nomorHitung) return;
            cfg.jumlah = {};
            tulisJumlahPeran();
            tulis(elPesanAksi, 'Tidak dapat menghubungi server untuk menghitung penerima.', 'galat');
        }
        menghitung = false;
        segarkan();
    }

    function pilihSemua(nilai) {
        document.querySelectorAll('.cek-peran').forEach((c) => { c.checked = nilai; });
        segarkan();
    }

    // ---------- email uji ke diri sendiri
    async function kirimUji() {
        if (!tombolUji || tombolUji.disabled) return;
        tombolUji.disabled = true;
        tulis(elPesanAksi, 'Mengirim email contoh...', 'info');
        try {
            const res = await kirimAdmin({ aksi: 'kirim_uji', subjek: elSubjek.value, isi: elIsi.value });
            tulis(elPesanAksi, res.message || (res.success ? 'Email contoh terkirim.' : 'Gagal mengirim email contoh.'), res.success ? 'ok' : 'galat');
        } catch (e) {
            tulis(elPesanAksi, 'Tidak dapat menghubungi server.', 'galat');
        }
        segarkan();
    }

    // ---------- modal konfirmasi + PIN
    function bukaModal() {
        if (!tombolKirim || tombolKirim.disabled) return;
        const n = hitungPenerima();
        el('konfirmasi-ringkas').textContent = 'Kirim "' + elSubjek.value.trim() + '" ke ' + n + ' penerima (' + deskripsiPenerima() + ')? Email yang sudah terkirim tidak bisa ditarik kembali.';
        elPin.value = '';
        tulis(elPesanModal, '', 'galat');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => elPin.focus(), 50);
    }

    function tutupModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    async function konfirmasiKirim() {
        const pin = elPin.value.trim();
        if (!pin) { tulis(elPesanModal, 'Isi PIN admin.', 'galat'); return; }
        tombolKonfirmasi.disabled = true;
        tulis(elPesanModal, 'Memeriksa...', 'info');
        try {
            const res = await kirimAdmin({ aksi: 'mulai_pengumuman', subjek: elSubjek.value, isi: elIsi.value, peran: peranTerpilih(), perusahaan_id: idPerusahaan(), token: cfg.token, pin: pin });
            if (!res.success) {
                tulis(elPesanModal, res.message || 'Gagal memulai pengiriman.', 'galat');
                tombolKonfirmasi.disabled = false;
                return;
            }
            if (res.token_baru) cfg.token = res.token_baru;
            tutupModal();
            tombolKonfirmasi.disabled = false;
            mulaiProgres(res.tanda, res.total, 0, 0, 0, res.dilewati || 0);
            jalankan();
        } catch (e) {
            tulis(elPesanModal, 'Tidak dapat menghubungi server.', 'galat');
            tombolKonfirmasi.disabled = false;
        }
    }

    // ---------- progres + perulangan kirim_batch
    function mulaiProgres(tanda, total, diproses, terkirim, gagal, dilewati) {
        tandaAktif = tanda;
        panelProgres.classList.remove('hidden');
        el('daftar-gagal').textContent = '';
        el('daftar-gagal').classList.add('hidden');
        tombolLanjut.classList.add('hidden');
        tombolBatal.classList.remove('hidden');
        kunciIsian(true);
        perbarui({ total: total, diproses: diproses, terkirim: terkirim, gagal: gagal, dilewati: dilewati });
        tulis(el('pesan-progres'), 'Mengirim... jangan tutup halaman ini.', 'info');
    }

    function perbarui(r) {
        const total = Number(r.total) || 0;
        const diproses = Number(r.diproses) || 0;
        const persen = total > 0 ? Math.min(100, Math.round((diproses / total) * 100)) : 0;
        el('bar-progres').style.width = persen + '%';
        el('teks-progres').textContent = 'Diproses ' + diproses + ' dari ' + total + ' (' + persen + '%)';
        el('hitung-terkirim').textContent = String(r.terkirim || 0);
        el('hitung-gagal').textContent = String(r.gagal || 0);
        el('hitung-dilewati').textContent = String(r.dilewati || 0);
    }

    function akhiriMode() {
        sedangJalan = false;
        tandaAktif = null;
        tombolLanjut.classList.add('hidden');
        tombolBatal.classList.add('hidden');
        kunciIsian(false);
    }

    function tampilHasilAkhir(r) {
        perbarui(r);
        const daftar = Array.isArray(r.daftar_gagal) ? r.daftar_gagal : [];
        if (daftar.length) {
            const kotak = el('daftar-gagal');
            kotak.textContent = '';
            const judul = document.createElement('p');
            judul.className = 'font-semibold mb-1';
            judul.textContent = 'Alamat yang gagal dikirimi' + (Number(r.gagal) > daftar.length ? ' (' + daftar.length + ' pertama)' : '') + ':';
            kotak.appendChild(judul);
            const ul = document.createElement('ul');
            ul.className = 'list-disc pl-5 space-y-0.5 break-all';
            daftar.forEach((a) => { const li = document.createElement('li'); li.textContent = a; ul.appendChild(li); });
            kotak.appendChild(ul);
            kotak.classList.remove('hidden');
        }
        const adaMasalah = r.dihentikan || Number(r.gagal) > 0;
        tulis(el('pesan-progres'), r.pesan || 'Pengiriman selesai.', r.dihentikan ? 'galat' : (adaMasalah ? 'peringatan' : 'ok'));
        akhiriMode();
    }

    function jeda(teks) {
        sedangJalan = false;
        tulis(el('pesan-progres'), teks, 'peringatan');
        tombolLanjut.classList.remove('hidden');
        tombolBatal.classList.remove('hidden');
    }

    async function jalankan() {
        if (sedangJalan || !tandaAktif) return;
        sedangJalan = true;
        tombolLanjut.classList.add('hidden');
        tulis(el('pesan-progres'), 'Mengirim... jangan tutup halaman ini.', 'info');
        while (sedangJalan) {
            let res;
            try {
                res = await kirimAdmin({ aksi: 'kirim_batch', tanda: tandaAktif });
            } catch (e) {
                jeda('Sambungan terputus atau jawaban server tidak terbaca. Kelompok terakhir (paling banyak 10 email) mungkin sudah terkirim; melanjutkan bisa mengirimnya sekali lagi. Klik Lanjutkan, atau Batalkan.');
                return;
            }
            if (!res.success) {
                tulis(el('pesan-progres'), res.message || 'Pengiriman berhenti.', 'galat');
                akhiriMode();
                return;
            }
            perbarui(res);
            if (res.selesai) { tampilHasilAkhir(res); return; }
        }
    }

    async function batalkan() {
        if (!tandaAktif) { akhiriMode(); return; }
        if (!window.confirm('Hentikan pengiriman? Email yang sudah terkirim tidak bisa ditarik kembali.')) return;
        sedangJalan = false;
        try {
            const res = await kirimAdmin({ aksi: 'batal_pengumuman' });
            tulis(el('pesan-progres'), res.message || 'Pengiriman dibatalkan.', res.success ? 'peringatan' : 'galat');
        } catch (e) {
            tulis(el('pesan-progres'), 'Tidak dapat menghubungi server untuk membatalkan.', 'galat');
            return;
        }
        akhiriMode();
    }

    // ---------- pasang
    document.querySelectorAll('.cek-peran').forEach((c) => c.addEventListener('change', segarkan));
    document.querySelectorAll('input[name="mode-penerima"]').forEach((r) => r.addEventListener('change', aturMode));
    if (elPerusahaan) elPerusahaan.addEventListener('change', muatJumlah);
    elSubjek.addEventListener('input', segarkan);
    elIsi.addEventListener('input', segarkan);
    if (el('pilih-semua')) el('pilih-semua').addEventListener('click', () => pilihSemua(true));
    if (el('kosongkan')) el('kosongkan').addEventListener('click', () => pilihSemua(false));
    if (tombolUji) tombolUji.addEventListener('click', kirimUji);
    if (tombolKirim) tombolKirim.addEventListener('click', bukaModal);
    if (el('tombol-batal-modal')) el('tombol-batal-modal').addEventListener('click', tutupModal);
    if (tombolKonfirmasi) tombolKonfirmasi.addEventListener('click', konfirmasiKirim);
    if (elPin) elPin.addEventListener('keydown', (e) => { if (e.key === 'Enter') konfirmasiKirim(); });
    if (tombolLanjut) tombolLanjut.addEventListener('click', jalankan);
    if (tombolBatal) tombolBatal.addEventListener('click', batalkan);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) tutupModal(); });
    window.addEventListener('beforeunload', (e) => {
        if (!sedangJalan) return;
        e.preventDefault();
        e.returnValue = '';
    });

    // Pengiriman yang tertinggal di sesi server (halaman dimuat ulang di tengah jalan): tawarkan lanjut / batal.
    if (cfg.berjalan && cfg.berjalan.tanda) {
        const b = cfg.berjalan;
        mulaiProgres(b.tanda, b.total, b.diproses, b.terkirim, b.gagal, b.dilewati);
        jeda('Ada pengiriman yang belum selesai: "' + (b.subjek || '') + '" ke ' + (b.peran || []).join(', ') + '. Klik Lanjutkan untuk meneruskan, atau Batalkan.');
    }

    aturMode();
})();
