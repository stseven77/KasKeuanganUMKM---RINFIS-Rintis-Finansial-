/*
 * Status member di formulir pesan (pelanggan dari QR): saat nomor telepon diketik, tampilkan apakah sudah member
 * dan berapa poinnya. Hanya membaca (aksi cek_member di PesananPublikController). Teks dari server dipasang dengan
 * textContent, bukan HTML.
 *
 * Pemakaian: RinfisCekMember.pasang({ input, keluaran, endpoint, tokoId })
 */
(function (global) {
    'use strict';

    const RIBUAN = new Intl.NumberFormat('id-ID');
    const JEDA_MS = 450;
    const MIN_DIGIT = 3; // sama dengan aturan kasir (PelangganService::normalisasiTelepon): minimal 3 angka

    function pasang(opsi) {
        const input = opsi.input;
        const keluaran = opsi.keluaran;
        const endpoint = opsi.endpoint;
        const tokoId = opsi.tokoId;

        let timer = null;
        let giliran = 0; // hanya balasan terakhir yang ditampilkan

        function tulis(teks, kelas) {
            keluaran.textContent = teks;
            keluaran.className = 'mt-1 text-[11px] ' + kelas;
        }

        function kosongkan() {
            keluaran.textContent = '';
            keluaran.className = 'hidden mt-1 text-[11px]';
        }

        async function cek(telepon) {
            const id = ++giliran;

            try {
                const q = new URLSearchParams({ aksi: 'cek_member', toko_id: tokoId, telepon: telepon });
                const res = await fetch(endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json().catch(() => null);

                if (id !== giliran) return; // sudah ada ketikan baru

                if (!data || !data.ok) {
                    kosongkan();
                    return;
                }

                if (data.status === 'member') {
                    tulis('Anda member, halo ' + data.nama_depan + '. Poin Anda: ' + RIBUAN.format(data.poin) + '.',
                        'font-bold text-emerald-600 dark:text-emerald-400');
                } else if (data.status === 'belum') {
                    tulis('Nomor ini belum terdaftar sebagai member. Minta kasir mendaftarkan Anda.',
                        'text-slate-500 dark:text-slate-400');
                } else {
                    kosongkan();
                }
            } catch (e) {
                if (id === giliran) kosongkan();
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(timer);
            giliran++;

            const digit = input.value.replace(/\D/g, '').length;

            if (digit < MIN_DIGIT) {
                kosongkan();
                return;
            }

            const telepon = input.value.trim();
            timer = setTimeout(() => cek(telepon), JEDA_MS);
        });
    }

    global.RinfisCekMember = { pasang: pasang };
})(typeof window !== 'undefined' ? window : globalThis);
