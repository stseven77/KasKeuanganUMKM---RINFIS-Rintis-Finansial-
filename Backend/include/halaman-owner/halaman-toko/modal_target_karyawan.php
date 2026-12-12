<?php
// include/halaman-owner/halaman-toko/modal_target_karyawan.php
//
// Modal TARGET untuk KARYAWAN (26-11-2026), dibuka tombol "Target" di header (bilah_atas.php; hanya karyawan). Hanya MEMBACA: menampilkan semua
// target toko aktif beserta persen pencapaiannya (target berjalan lebih dulu, lalu yang sudah selesai). Isinya diambil dari
// process/toko/target_process.php?aksi=lihat setiap modal dibuka, jadi angkanya selalu terbaru walau halaman sudah lama terbuka.
// Karyawan tidak mengubah target di sini (itu di Pengaturan Toko, hanya bagi yang diberi hak).
//
// Variabel dari header.php: $base_proyek, $active_toko_id, $nama_toko_aktif.
?>
<div id="modal-target-karyawan" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[110] hidden items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="mtk-judul">
    <div class="bg-white dark:bg-slate-900 w-full sm:max-w-lg max-h-[88dvh] flex flex-col rounded-t-3xl sm:rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
        <div class="flex items-start justify-between gap-3 p-5 pb-3 border-b border-slate-100 dark:border-slate-800 shrink-0">
            <div class="min-w-0">
                <h3 id="mtk-judul" class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-bullseye text-indigo-600"></i> Target Toko</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 truncate"><?= htmlspecialchars((string)($nama_toko_aktif ?? ''), ENT_QUOTES, 'UTF-8') ?> &middot; capaian dihitung dari transaksi yang sudah dibayar</p>
            </div>
            <button type="button" onclick="tutupModalTargetKaryawan()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div id="mtk-isi" class="p-4 sm:p-5 space-y-3 overflow-y-auto min-h-0"></div>
    </div>
</div>
<script>
(function () {
    'use strict';

    const URL_LIHAT = <?= json_encode($base_proyek . '/process/toko/target_process.php', JSON_UNESCAPED_SLASHES) ?>;
    const TOKO_ID = <?= (int)$active_toko_id ?>;
    const modal = document.getElementById('modal-target-karyawan');
    const isi = document.getElementById('mtk-isi');
    const rp = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    const tgl = (s) => {
        const d = new Date(String(s).replace(' ', 'T') + (String(s).length <= 10 ? 'T00:00:00' : ''));
        return isNaN(d) ? s : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    };

    function pesan(teks, ikon) {
        isi.textContent = '';
        const p = document.createElement('div');
        p.className = 'py-8 text-center text-sm text-slate-500 dark:text-slate-400';
        const i = document.createElement('i');
        i.className = 'fa-solid ' + ikon + ' text-2xl mb-2 block text-slate-300 dark:text-slate-600';
        const t = document.createElement('p');
        t.textContent = teks;
        p.appendChild(i);
        p.appendChild(t);
        isi.appendChild(p);
    }

    function kartu(t) {
        const tercapai = t.status === 'tercapai';
        const gagal = t.status === 'gagal';
        const warna = tercapai ? 'bg-emerald-500' : (gagal ? 'bg-red-400' : 'bg-indigo-600');
        const k = document.createElement('article');
        k.className = 'p-3.5 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/40 space-y-2.5';

        const atas = document.createElement('div');
        atas.className = 'flex items-start justify-between gap-2';
        const kiri = document.createElement('div');
        kiri.className = 'min-w-0';
        const nama = document.createElement('h4');
        nama.className = 'text-sm font-bold text-slate-900 dark:text-white truncate';
        nama.textContent = t.nama;
        const sub = document.createElement('p');
        sub.className = 'text-[11px] text-slate-500 dark:text-slate-400';
        sub.textContent = (t.cakupan_label || '') + ' · ' + tgl(t.mulai) + ' - ' + tgl(t.selesai);
        kiri.appendChild(nama);
        kiri.appendChild(sub);
        const lencana = document.createElement('span');
        lencana.className = 'shrink-0 text-[10px] font-bold px-2.5 py-1 rounded-full border ' + (tercapai
            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900'
            : gagal ? 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-900'
            : 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-900');
        lencana.textContent = tercapai ? 'Tercapai' : (gagal ? 'Tidak tercapai' : 'Berjalan');
        atas.appendChild(kiri);
        atas.appendChild(lencana);
        k.appendChild(atas);

        const baris = document.createElement('div');
        baris.className = 'flex items-end justify-between gap-2';
        const persen = document.createElement('span');
        persen.className = 'text-2xl font-black ' + (tercapai ? 'text-emerald-600' : 'text-slate-900 dark:text-white');
        persen.textContent = (Number(t.persen) || 0) + '%';
        const sisa = document.createElement('span');
        sisa.className = 'text-[11px] font-semibold text-slate-500 dark:text-slate-400';
        sisa.textContent = t.status === 'berjalan' ? (t.sisa_hari > 0 ? t.sisa_hari + ' hari lagi' : 'berakhir hari ini') : '';
        baris.appendChild(persen);
        baris.appendChild(sisa);
        k.appendChild(baris);

        const bar = document.createElement('div');
        bar.className = 'w-full h-2.5 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden';
        const isiBar = document.createElement('div');
        isiBar.className = 'h-2.5 rounded-full ' + warna;
        isiBar.style.width = Math.max(0, Math.min(100, Number(t.persen) || 0)) + '%';
        bar.appendChild(isiBar);
        k.appendChild(bar);

        const rinci = document.createElement('ul');
        rinci.className = 'text-[11px] text-slate-600 dark:text-slate-300 space-y-0.5';
        if (Number(t.target_nominal) > 0) {
            const li = document.createElement('li');
            li.textContent = 'Nominal: ' + rp(t.nominal_capai) + ' dari ' + rp(t.target_nominal);
            rinci.appendChild(li);
        }
        if (Number(t.target_transaksi) > 0) {
            const li = document.createElement('li');
            li.textContent = 'Transaksi: ' + (Number(t.transaksi_capai) || 0) + ' dari ' + Number(t.target_transaksi);
            rinci.appendChild(li);
        }
        k.appendChild(rinci);
        return k;
    }

    window.bukaModalTargetKaryawan = async function () {
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        pesan('Memuat target...', 'fa-spinner fa-spin');

        try {
            const res = await fetch(URL_LIHAT + '?aksi=lihat&toko_id=' + TOKO_ID, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
            const data = await res.json();

            if (!data.success) {
                pesan(data.message || 'Target gagal dimuat.', 'fa-circle-exclamation');
                return;
            }

            if (!data.target.length) {
                pesan('Belum ada target di toko ini.', 'fa-flag');
                return;
            }

            isi.textContent = '';
            data.target.forEach((t) => isi.appendChild(kartu(t)));

            // Perbarui angka di tombol header dengan target berjalan pertama (yang sama dengan target utama).
            const utama = data.target.find((t) => t.status === 'berjalan');
            const el = document.getElementById('pita-target-persen');
            if (utama && el) el.textContent = (Number(utama.persen) || 0) + '%';
        } catch (e) {
            pesan('Koneksi bermasalah. Coba lagi.', 'fa-wifi');
        }
    };

    window.tutupModalTargetKaryawan = function () {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    if (modal) {
        modal.addEventListener('click', (e) => { if (e.target === modal) window.tutupModalTargetKaryawan(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') window.tutupModalTargetKaryawan(); });
    }
})();
</script>
