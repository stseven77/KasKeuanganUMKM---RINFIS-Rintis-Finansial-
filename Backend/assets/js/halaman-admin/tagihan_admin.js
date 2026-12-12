// assets/js/halaman-admin/tagihan_admin.js
// Halaman admin "Tagihan Admin" (pages/halaman-admin/tagihan_admin.php): daftar, tambah / ubah, terima / bayar, detail, hapus.
// Endpoint: process/admin/tagihan_admin_process.php (POST + csrf; aksi tulis wajib pin). Semua aturan (kas, saldo, tagihan paket
// terkunci) ada di server (TagihanAdminService); pembatasan tombol di sini hanya mengikuti bendera bisa_ubah / bisa_hapus dari server.
// Konfigurasi dari PHP: window.KEUADM_CFG = { endpoint, csrf, siap, tenggang }.
(function () {
    const cfg = window.KEUADM_CFG || {};
    const $ = (id) => document.getElementById(id);
    if (!cfg.siap || !$('isi-tabel')) return;

    const F = { jenis: '', status: 'aktif', sumber: '', tenggat: '', q: '' };
    let DATA = [];
    let SALDO = 0;

    const LABEL_JENIS = { hutang: 'Hutang', piutang: 'Piutang', operasional: 'Biaya' };
    const WARNA_JENIS = {
        hutang: 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300',
        piutang: 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300',
        operasional: 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300'
    };
    const LABEL_STATUS = { belum_lunas: 'Belum lunas', sebagian: 'Sebagian', lunas: 'Lunas' };
    const WARNA_STATUS = {
        belum_lunas: 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300',
        sebagian: 'bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300',
        lunas: 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300'
    };
    const LABEL_FREK = { sekali: '', harian: 'Setiap hari', mingguan: 'Setiap minggu', bulanan: 'Setiap bulan', enam_bulan: 'Setiap 6 bulan', tahunan: 'Setiap tahun' };

    /* ---------- util ---------- */
    const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const rp = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    const tgl = (s) => {
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : (s || '');
    };
    const hariIni = () => {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };

    function toast(teks, galat) {
        const t = $('toast');
        t.textContent = teks;
        t.className = 'fixed bottom-5 right-5 z-[60] max-w-sm px-4 py-3 rounded-xl shadow-lg text-sm font-medium ' +
            (galat ? 'bg-red-600 text-white' : 'bg-gray-900 dark:bg-gray-100 text-white dark:text-gray-900');
        clearTimeout(toast.t);
        toast.t = setTimeout(() => { t.className += ' hidden'; }, 4500);
    }

    async function kirim(data) {
        const fd = new FormData();
        Object.keys(data).forEach((k) => {
            const v = data[k];
            if (v !== undefined && v !== null) fd.append(k, v);
        });
        fd.append('csrf', cfg.csrf);
        const res = await fetch(cfg.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        return res.json();
    }

    function buka(id) { const m = $(id); m.classList.remove('hidden'); m.classList.add('flex'); }
    function tutup(id) { const m = $(id); m.classList.add('hidden'); m.classList.remove('flex'); }
    function pesan(id, teks, galat) {
        const p = $(id);
        p.textContent = teks || '';
        p.className = 'text-xs min-h-[1rem] ' + (galat ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400');
    }

    /* ---------- daftar ---------- */
    async function muat() {
        try {
            const r = await kirim({ aksi: 'daftar', jenis: F.jenis, status: F.status, sumber: F.sumber, tenggat: F.tenggat, q: F.q });
            if (!r.success) { $('isi-tabel').innerHTML = '<tr><td colspan="7" class="py-10 text-center text-red-500">' + esc(r.message) + '</td></tr>'; return; }
            DATA = r.tagihan || [];
            SALDO = Number(r.saldo_kas) || 0;
            gambarKartu(r.ringkasan || {});
            gambarTabel();
        } catch (e) {
            $('isi-tabel').innerHTML = '<tr><td colspan="7" class="py-10 text-center text-red-500">Tidak dapat menghubungi server.</td></tr>';
        }
    }

    function gambarKartu(k) {
        $('kartu-hutang').textContent = rp(k.sisa_hutang);
        $('kartu-hutang-n').textContent = k.n_hutang + ' tagihan belum lunas';
        $('kartu-piutang').textContent = rp(k.sisa_piutang);
        $('kartu-piutang-n').textContent = k.n_piutang + ' belum lunas' + (k.n_piutang_paket > 0 ? ' · ' + rp(k.sisa_piutang_paket) + ' dari paket' : '');
        $('kartu-biaya').textContent = rp(k.sisa_operasional);
        $('kartu-biaya-n').textContent = k.n_operasional + ' tagihan belum lunas';
        $('kartu-lewat').textContent = k.lewat_tenggat + ' tagihan';
    }

    function infoTenggat(t) {
        if (t.status === 'lunas') return '';
        const s = t.selisih_hari;
        if (s === null || s === undefined) return '';
        if (s < 0) return '<div class="text-[11px] text-red-500 mt-0.5">Lewat ' + (-s) + ' hari</div>';
        if (s === 0) return '<div class="text-[11px] text-amber-500 mt-0.5">Hari ini</div>';
        if (s <= 7) return '<div class="text-[11px] text-amber-500 mt-0.5">' + s + ' hari lagi</div>';
        return '';
    }

    function gambarTabel() {
        const tb = $('isi-tabel');
        if (!DATA.length) {
            tb.innerHTML = '<tr><td colspan="7" class="py-10 text-center text-gray-400">Tidak ada tagihan yang cocok.</td></tr>';
            return;
        }
        tb.innerHTML = DATA.map((t) => {
            const paket = t.dari_paket;
            const sub = paket
                ? '<div class="text-[11px] text-gray-400 mt-0.5"><i class="fa-solid fa-box mr-1"></i>' + esc(t.pengguna_nama || t.pihak) + (t.pengguna_email ? ' · ' + esc(t.pengguna_email) : '') + '</div>' +
                  '<div class="text-[11px] text-gray-400">Periode ' + tgl(t.periode_mulai) + ' - ' + tgl(t.periode_akhir) + '</div>'
                : (t.pihak ? '<div class="text-[11px] text-gray-400 mt-0.5">' + esc(t.pihak) + '</div>' : '');
            const frek = LABEL_FREK[t.frekuensi] ? '<div class="text-[11px] text-gray-400"><i class="fa-solid fa-rotate mr-1"></i>' + LABEL_FREK[t.frekuensi] + '</div>' : '';
            const kunci = paket ? ' <span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-primary-50 dark:bg-gray-700 text-primary-600 dark:text-primary-400" title="Mengikuti data pengguna; tidak bisa diubah"><i class="fa-solid fa-lock mr-0.5"></i>Otomatis</span>' : '';
            const aksi = [];
            if (t.status !== 'lunas') aksi.push('<button type="button" data-a="bayar" data-id="' + t.id + '" class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-primary-50 dark:bg-gray-700 text-primary-600 dark:text-primary-400 hover:bg-primary-100">' + (t.jenis === 'piutang' ? 'Terima' : 'Bayar') + '</button>');
            aksi.push('<button type="button" data-a="detail" data-id="' + t.id + '" class="px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700">Detail</button>');
            if (t.bisa_ubah) aksi.push('<button type="button" data-a="ubah" data-id="' + t.id + '" class="px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700">Ubah</button>');
            if (t.bisa_hapus) aksi.push('<button type="button" data-a="hapus" data-id="' + t.id + '" class="px-2.5 py-1 text-xs font-semibold rounded-lg text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40">Hapus</button>');
            return '<tr class="hover:bg-gray-50/60 dark:hover:bg-gray-700/30">' +
                '<td class="py-3 px-4"><div class="font-semibold text-gray-800 dark:text-gray-100">' + esc(t.nama) + kunci + '</div>' + sub + frek + '</td>' +
                '<td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-semibold rounded-full ' + (WARNA_JENIS[t.jenis] || '') + '">' + (LABEL_JENIS[t.jenis] || t.jenis) + '</span></td>' +
                '<td class="py-3 px-4 text-right whitespace-nowrap">' + rp(t.total) + '</td>' +
                '<td class="py-3 px-4 text-right whitespace-nowrap font-semibold">' + rp(t.sisa) + '</td>' +
                '<td class="py-3 px-4 whitespace-nowrap">' + tgl(t.tenggat) + infoTenggat(t) + '</td>' +
                '<td class="py-3 px-4"><span class="px-2.5 py-1 text-xs font-semibold rounded-full ' + (WARNA_STATUS[t.status] || '') + '">' + (LABEL_STATUS[t.status] || t.status) + '</span></td>' +
                '<td class="py-3 px-4"><div class="flex flex-wrap justify-center gap-1">' + aksi.join('') + '</div></td>' +
                '</tr>';
        }).join('');
    }

    /* ---------- filter ---------- */
    function tandaiChip() {
        document.querySelectorAll('.chip-jenis').forEach((b) => {
            const aktif = b.dataset.jenis === F.jenis;
            b.className = 'chip-jenis px-3 py-1.5 text-xs font-semibold rounded-lg ' +
                (aktif ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600');
        });
    }

    document.querySelectorAll('.chip-jenis').forEach((b) => b.addEventListener('click', () => { F.jenis = b.dataset.jenis; tandaiChip(); muat(); }));
    $('filter-status').addEventListener('change', (e) => { F.status = e.target.value; muat(); });
    $('filter-sumber').addEventListener('change', (e) => { F.sumber = e.target.value; muat(); });
    $('kartu-lewat-tombol').addEventListener('click', () => {
        F.tenggat = F.tenggat === 'lewat' ? '' : 'lewat';
        toast(F.tenggat === 'lewat' ? 'Menampilkan tagihan yang lewat tenggat.' : 'Penyaringan tenggat dimatikan.');
        muat();
    });
    let timerCari = null;
    $('filter-q').addEventListener('input', (e) => { clearTimeout(timerCari); timerCari = setTimeout(() => { F.q = e.target.value.trim(); muat(); }, 350); });

    document.querySelectorAll('[data-tutup]').forEach((b) => b.addEventListener('click', () => tutup(b.dataset.tutup)));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') ['modal-form', 'modal-bayar', 'modal-detail', 'modal-hapus'].forEach(tutup);
    });

    /* ---------- tambah / ubah ---------- */
    function teksKas() {
        const j = $('f-jenis').value;
        const el = $('f-blok-kas');
        el.classList.toggle('hidden', j === 'operasional' || Number($('f-id').value) > 0);
        $('f-catat-kas-teks').textContent = j === 'hutang'
            ? 'Uang hutang ini benar-benar masuk sekarang (catat sebagai uang masuk di Mutasi Kas Admin)'
            : 'Saya benar-benar meminjamkan uangnya sekarang (catat sebagai uang keluar di Mutasi Kas Admin)';
    }

    function hitungTotal() {
        const p = parseFloat(String($('f-pokok').value).replace(/\./g, '').replace(',', '.')) || 0;
        const b = parseFloat(String($('f-bunga').value).replace(',', '.')) || 0;
        $('f-total').textContent = p > 0 ? 'Total tagihan: ' + rp(p * (1 + b / 100)) : '';
    }

    function bukaForm(t) {
        $('f-id').value = t ? t.id : 0;
        $('form-judul').textContent = t ? 'Ubah Tagihan' : 'Tambah Tagihan';
        $('f-jenis').value = t ? t.jenis : 'hutang';
        $('f-blok-jenis').classList.toggle('hidden', !!t);
        $('f-nama').value = t ? t.nama : '';
        $('f-pihak').value = t ? t.pihak : '';
        $('f-telepon').value = t ? t.telepon : '';
        // Nominal pokok dihitung balik dari total / (1 + bunga) agar form ubah menampilkan angka yang dulu diketik.
        const pokok = t ? Math.round(t.total / (1 + (t.bunga || 0) / 100)) : '';
        $('f-pokok').value = pokok;
        $('f-bunga').value = t ? t.bunga : 0;
        $('f-tenggat').value = t ? t.tenggat : '';
        $('f-frekuensi').value = t ? t.frekuensi : 'sekali';
        $('f-keterangan').value = t ? t.keterangan : '';
        $('f-catat-kas').checked = false;
        const terkunciNominal = !!t && (t.dibayar > 0 || t.jumlah_riwayat > 0 || t.status !== 'belum_lunas');
        ['f-pokok', 'f-bunga', 'f-frekuensi'].forEach((id) => { $(id).disabled = terkunciNominal; });
        const cat = $('f-catatan-ubah');
        cat.classList.toggle('hidden', !terkunciNominal);
        cat.textContent = terkunciNominal ? 'Nominal dan frekuensi dikunci karena tagihan sudah punya pembayaran atau pergerakan kas.' : '';
        $('f-pin').value = '';
        pesan('f-pesan', '');
        teksKas();
        hitungTotal();
        buka('modal-form');
    }

    $('tombol-tambah').addEventListener('click', () => bukaForm(null));
    $('f-jenis').addEventListener('change', teksKas);
    $('f-pokok').addEventListener('input', hitungTotal);
    $('f-bunga').addEventListener('input', hitungTotal);

    $('f-simpan').addEventListener('click', async () => {
        const pin = $('f-pin').value.trim();
        if (!pin) { pesan('f-pesan', 'Isi PIN admin.', true); return; }
        const tombol = $('f-simpan');
        tombol.disabled = true;
        try {
            const r = await kirim({
                aksi: 'simpan', id: $('f-id').value, jenis: $('f-jenis').value, nama_tagihan: $('f-nama').value,
                pihak: $('f-pihak').value, nomor_telepon: $('f-telepon').value, pokok: $('f-pokok').value,
                bunga_persen: $('f-bunga').value, tenggat_waktu: $('f-tenggat').value, frekuensi: $('f-frekuensi').value,
                keterangan: $('f-keterangan').value, catat_kas: $('f-catat-kas').checked && !$('f-blok-kas').classList.contains('hidden') ? 1 : 0, pin: pin
            });
            if (r.success) { tutup('modal-form'); toast(r.message); muat(); } else { pesan('f-pesan', r.message || 'Gagal menyimpan.', true); }
        } catch (e) {
            pesan('f-pesan', 'Tidak dapat menghubungi server.', true);
        }
        tombol.disabled = false;
    });

    /* ---------- bayar / terima ---------- */
    function bukaBayar(t) {
        const masuk = t.jenis === 'piutang';
        $('b-id').value = t.id;
        $('b-judul').textContent = masuk ? 'Terima Pembayaran' : 'Bayar Tagihan';
        $('b-nama').textContent = t.nama + (t.pihak ? ' - ' + t.pihak : '');
        $('b-sisa').textContent = 'Sisa tagihan ' + rp(t.sisa);
        $('b-nominal').value = '';
        $('b-tanggal').value = hariIni();
        $('b-keterangan').value = '';
        $('b-catat-kas-teks').textContent = masuk ? 'Catat sebagai uang masuk di Mutasi Kas Admin' : 'Catat sebagai uang keluar di Mutasi Kas Admin';
        $('b-saldo').textContent = 'Saldo kas admin saat ini ' + rp(SALDO) + (masuk ? '.' : '. Uang keluar tidak boleh melebihi saldo.');
        $('b-simpan').textContent = masuk ? 'Catat Penerimaan' : 'Catat Pembayaran';
        $('b-pin').value = '';
        pesan('b-pesan', '');
        buka('modal-bayar');
        $('b-lunas').onclick = () => { $('b-nominal').value = Math.round(t.sisa); };
    }

    $('b-simpan').addEventListener('click', async () => {
        const pin = $('b-pin').value.trim();
        if (!pin) { pesan('b-pesan', 'Isi PIN admin.', true); return; }
        const tombol = $('b-simpan');
        tombol.disabled = true;
        try {
            const r = await kirim({
                aksi: 'bayar', tagihan_id: $('b-id').value, nominal: $('b-nominal').value, tanggal: $('b-tanggal').value,
                keterangan: $('b-keterangan').value, pin: pin
            });
            if (r.success) { tutup('modal-bayar'); toast(r.message); muat(); } else { pesan('b-pesan', r.message || 'Gagal mencatat.', true); }
        } catch (e) {
            pesan('b-pesan', 'Tidak dapat menghubungi server.', true);
        }
        tombol.disabled = false;
    });

    /* ---------- detail ---------- */
    async function bukaDetail(id) {
        $('d-isi').innerHTML = '<p class="text-gray-400">Memuat...</p>';
        buka('modal-detail');
        try {
            const r = await kirim({ aksi: 'detail', id: id });
            if (!r.success) { $('d-isi').innerHTML = '<p class="text-red-500">' + esc(r.message) + '</p>'; return; }
            const t = r.tagihan;
            const baris = (k, v) => v ? '<div class="flex justify-between gap-4"><span class="text-gray-500 dark:text-gray-400">' + k + '</span><span class="text-right font-medium">' + v + '</span></div>' : '';
            let h = '<div class="text-base font-bold text-gray-800 dark:text-white">' + esc(t.nama) + '</div>';
            h += baris('Jenis', esc(LABEL_JENIS[t.jenis] || t.jenis));
            if (t.dari_paket) {
                h += baris('Pelanggan', esc(t.pengguna_nama || t.pihak) + (t.pengguna_email ? ' (' + esc(t.pengguna_email) + ')' : ''));
                h += baris('Paket', esc(t.paket));
                h += baris('Periode', tgl(t.periode_mulai) + ' - ' + tgl(t.periode_akhir));
            } else {
                h += baris('Pihak', esc(t.pihak));
                h += baris('Telepon', esc(t.telepon));
            }
            h += baris('Total', rp(t.total));
            h += baris('Sudah dibayar', rp(t.dibayar));
            h += baris('Sisa', '<b>' + rp(t.sisa) + '</b>');
            if (t.bunga > 0) h += baris('Bunga', t.bunga + '%');
            h += baris('Tenggat', tgl(t.tenggat));
            h += baris('Status', esc(LABEL_STATUS[t.status] || t.status));
            h += baris('Berulang', esc(LABEL_FREK[t.frekuensi] || ''));
            if (t.keterangan) h += '<p class="text-xs text-gray-500 dark:text-gray-400">' + esc(t.keterangan) + '</p>';
            if (t.dari_paket) h += '<p class="text-[11px] text-primary-600 dark:text-primary-400"><i class="fa-solid fa-lock mr-1"></i>Tagihan ini mengikuti paket dan periode pengguna, jadi tidak bisa diubah di sini.</p>';
            h += '<div class="pt-2 border-t border-gray-100 dark:border-gray-700"><div class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">Riwayat pembayaran</div>';
            if (!r.pembayaran.length) {
                h += '<p class="text-xs text-gray-400">Belum ada pembayaran.</p>';
            } else {
                h += r.pembayaran.map((b) =>
                    '<div class="flex justify-between gap-3 py-1.5 border-b border-gray-50 dark:border-gray-700/50 text-xs"><span>' + tgl(b.tanggal) + ' · ' + (b.jenis === 'awal' ? 'Uang awal' : 'Cicilan') +
                    (b.keterangan ? ' · ' + esc(b.keterangan) : '') + ' · <i class="fa-solid fa-book"></i> kas' +
                    (b.oleh ? ' · ' + esc(b.oleh) : '') + '</span><span class="font-semibold whitespace-nowrap">' + rp(b.nominal) + '</span></div>'
                ).join('');
            }
            h += '</div>';
            $('d-isi').innerHTML = h;
        } catch (e) {
            $('d-isi').innerHTML = '<p class="text-red-500">Tidak dapat menghubungi server.</p>';
        }
    }

    /* ---------- hapus ---------- */
    function bukaHapus(t) {
        $('h-id').value = t.id;
        $('h-nama').textContent = t.nama + (t.pihak ? ' - ' + t.pihak : '') + '. Bila tagihan ini sempat menggerakkan kas saat dibuat, gerakan itu dibalik otomatis.';
        $('h-pin').value = '';
        pesan('h-pesan', '');
        buka('modal-hapus');
    }

    $('h-simpan').addEventListener('click', async () => {
        const pin = $('h-pin').value.trim();
        if (!pin) { pesan('h-pesan', 'Isi PIN admin.', true); return; }
        const tombol = $('h-simpan');
        tombol.disabled = true;
        try {
            const r = await kirim({ aksi: 'hapus', id: $('h-id').value, pin: pin });
            if (r.success) { tutup('modal-hapus'); toast(r.message); muat(); } else { pesan('h-pesan', r.message || 'Gagal menghapus.', true); }
        } catch (e) {
            pesan('h-pesan', 'Tidak dapat menghubungi server.', true);
        }
        tombol.disabled = false;
    });

    /* ---------- aksi baris ---------- */
    $('isi-tabel').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-a]');
        if (!b) return;
        const id = parseInt(b.dataset.id, 10);
        const t = DATA.find((x) => x.id === id);
        if (!t) return;
        if (b.dataset.a === 'bayar') bukaBayar(t);
        else if (b.dataset.a === 'detail') bukaDetail(id);
        else if (b.dataset.a === 'ubah') bukaForm(t);
        else if (b.dataset.a === 'hapus') bukaHapus(t);
    });

    tandaiChip();
    muat();
})();
