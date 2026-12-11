/*
| assets/js/halaman-owner/pelanggan_member.js
| Daftar Pelanggan Member: pencarian + urutan dikerjakan server (process/transaksi/pelanggan_member_process.php).
*/
(function () {
    'use strict';

    const CFG = window.PELANGGAN_MEMBER_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const rp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    const angka = (n) => Number(n || 0).toLocaleString('id-ID');
    let nomor = 0;
    let timer = null;

    function tgl(t) {
        return t ? String(t).slice(8, 10) + '/' + String(t).slice(5, 7) + '/' + String(t).slice(0, 4) : '-';
    }

    function render(r) {
        $('pmSumMember').textContent = angka(r.ringkasan.jumlah_member);
        $('pmSumPoin').textContent = angka(r.ringkasan.total_poin);
        $('pmSumBeli').textContent = angka(r.ringkasan.total_pembelian);
        $('pmMemuat').classList.add('hidden');
        $('pmKosong').classList.toggle('hidden', r.baris.length !== 0);
        $('pmCatatan').classList.toggle('hidden', !r.terpotong);

        $('pmTabel').innerHTML = r.baris.map((b) =>
            '<tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">' +
            '<td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-300 whitespace-nowrap">' + h(b.kode_member || '-') + '</td>' +
            '<td class="px-4 py-3 font-bold text-slate-800 dark:text-slate-100">' + h(b.nama) + '</td>' +
            '<td class="px-4 py-3 whitespace-nowrap">' + h(b.nomor_telepon || '-') + '</td>' +
            '<td class="px-4 py-3 whitespace-nowrap">' + tgl(b.tanggal_daftar) + '</td>' +
            '<td class="px-4 py-3 text-right font-bold">' + angka(b.poin) + '</td>' +
            '<td class="px-4 py-3 text-right font-bold">' + angka(b.jumlah_pembelian) + '</td>' +
            '<td class="px-4 py-3 text-right whitespace-nowrap">' + rp(b.total_belanja) + '</td>' +
            '<td class="px-4 py-3 whitespace-nowrap">' + tgl(b.terakhir_belanja) + '</td></tr>'
        ).join('');
    }

    async function muat() {
        const ini = ++nomor;
        const q = new URLSearchParams({ aksi: 'daftar', toko_id: CFG.tokoId, q: $('pmCari').value.trim(), urut: $('pmUrut').value });

        try {
            const res = await fetch(CFG.endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
            const json = await res.json().catch(() => null);

            if (ini !== nomor) return;
            if (!json) throw new Error('Respon server tidak valid. Coba lagi.');
            if (!json.ok) throw new Error(json.pesan || 'Terjadi kesalahan.');

            $('pmGalat').classList.add('hidden');
            render(json);
        } catch (e) {
            if (ini !== nomor) return;
            $('pmMemuat').classList.add('hidden');
            $('pmGalat').textContent = e.message;
            $('pmGalat').classList.remove('hidden');
        }
    }

    $('pmCari').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(muat, 300); });
    $('pmUrut').addEventListener('change', muat);
    $('pmSegarkan').addEventListener('click', muat);
    muat();
})();
