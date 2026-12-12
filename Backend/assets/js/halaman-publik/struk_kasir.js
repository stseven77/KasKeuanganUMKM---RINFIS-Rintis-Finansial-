/*
| assets/js/halaman-publik/struk_kasir.js
|
| Halaman struk publik (pages/halaman-publik/struk.php): mengambil struk pesanan KASIR yang sudah dibayar dari
| pesan_process.php?aksi=struk_kasir&kode=..., menggambarnya dengan RinfisStruk (umum/struk.js), lalu memberi pilihan
| "Unduh struk" (PNG) atau "Tidak, terima kasih". Tidak menyimpan apa pun di browser dan tidak memakai pustaka luar.
*/
(function () {
    'use strict';

    const cfg = window.STRUK_CFG || {};
    const $ = (id) => document.getElementById(id);

    let struk = null;

    function tampilGalat(pesan) {
        $('judulToko').textContent = 'Struk Pembayaran';
        $('subJudul').textContent = '';
        $('galatPesan').textContent = pesan;
        $('galat').classList.remove('hidden');
    }

    function tampilHasil(pesan, berhasil) {
        $('pilihan').classList.add('hidden');
        $('hasilIkon').className = 'fa-solid text-2xl ' + (berhasil ? 'fa-circle-check text-emerald-600' : 'fa-circle-info text-slate-500');
        $('hasilPesan').textContent = pesan;
        $('hasilPilihan').classList.remove('hidden');
    }

    async function muat() {
        if (!cfg.kode) {
            tampilGalat('Kode struk tidak ditemukan di alamat ini. Pindai ulang QR yang tampil di kasir.');
            return;
        }

        try {
            const url = cfg.endpoint + '?aksi=struk_kasir&kode=' + encodeURIComponent(cfg.kode);
            // same-origin: cookie situs (mis. pemeriksaan bot hosting gratis) ikut dikirim; tidak ada data yang disimpan di browser.
            const respon = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
            const data = await respon.json();

            if (!data.ok || !data.struk) {
                tampilGalat(data.pesan || 'Struk tidak ditemukan.');
                return;
            }

            struk = data.struk;
            $('judulToko').textContent = struk.toko || 'Struk Pembayaran';
            $('subJudul').textContent = 'Invoice ' + (struk.invoice || '-') + ' · ' + (struk.tanggal || '');

            // Logo bersifat opsional: muatLogo selalu selesai (null bila gagal), jadi struk tetap tampil.
            const logo = await RinfisStruk.muatLogo(struk);
            const kanvas = RinfisStruk.gambar(struk, logo);
            kanvas.className = 'struk-kanvas';
            kanvas.setAttribute('role', 'img');
            kanvas.setAttribute('aria-label', 'Struk pembayaran invoice ' + (struk.invoice || ''));
            $('pratinjau').replaceChildren(kanvas);

            $('isi').classList.remove('hidden');
        } catch (e) {
            tampilGalat('Struk belum bisa dimuat. Periksa koneksi lalu muat ulang halaman.');
        }
    }

    $('btnUnduh').addEventListener('click', () => {
        if (!struk) return;
        const tombol = $('btnUnduh');
        tombol.disabled = true;

        RinfisStruk.unduhPNG(struk, 'struk-' + (struk.invoice || 'rinfis'))
            .then(() => tampilHasil('Struk sudah diunduh. Terima kasih!', true))
            .catch(() => {
                tombol.disabled = false;
                alert('Struk belum bisa diunduh. Coba lagi.');
            });
    });

    $('btnLewati').addEventListener('click', () => {
        tampilHasil('Baik, struk tidak diunduh. Terima kasih!', false);
    });

    muat();
})();