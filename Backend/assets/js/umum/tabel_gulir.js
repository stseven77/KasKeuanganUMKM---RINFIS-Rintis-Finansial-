/*
 * assets/js/umum/tabel_gulir.js (26-11-2026)
 *
 * "Kotak tabel" untuk tabel riwayat / mutasi: pembungkus <div class="tabel-gulir" data-tabel-gulir="6" data-lebar-min="56rem"> setinggi
 * TEPAT N BARIS DATA (default 6) ditambah kepala tabel. Lebih dari itu menggulir ke bawah di dalam kotak; kolom yang tidak muat menggulir
 * ke samping. Kepala tabel menempel di atas kotak saat menggulir ke bawah.
 *
 * Tinggi dihitung dari tinggi baris yang SEBENARNYA (baris bercatatan panjang lebih tinggi dari yang pendek), jadi "6 baris" selalu 6 baris
 * apa pun isinya. Dihitung ulang otomatis saat baris berubah (tabel dirender ulang lewat JS / disaring), saat lebar tabel berubah, dan saat
 * jendela diubah ukurannya. Baris yang disembunyikan (display:none) tidak dihitung. Sebelum skrip berjalan, CSS memberi tinggi cadangan 26rem.
 *
 * Skrip ini hanya bekerja pada elemen [data-tabel-gulir]; halaman lain tidak terpengaruh.
 */
(function () {
    'use strict';

    // CSS ditanam di sini agar tidak perlu mengubah setiap halaman.
    var css =
        '.tabel-gulir{overflow:auto;max-height:26rem;overscroll-behavior:contain;-webkit-overflow-scrolling:touch}' +
        '.tabel-gulir>table{min-width:var(--tg-lebar-min,40rem)}' +
        '.tabel-gulir thead th{position:sticky;top:0;z-index:2;background-color:#f8fafc;box-shadow:inset 0 -1px 0 #e2e8f0}' +
        '.dark .tabel-gulir thead th{background-color:#1e293b;box-shadow:inset 0 -1px 0 #334155}';
    var gaya = document.createElement('style');
    gaya.setAttribute('data-tabel-gulir-css', '1');
    gaya.textContent = css;
    document.head.appendChild(gaya);

    function ukur(kotak) {
        var jumlah = parseInt(kotak.getAttribute('data-tabel-gulir'), 10);
        var tabel = kotak.querySelector('table');

        if (!jumlah || jumlah < 1 || !tabel) {
            return;
        }

        var tinggi = 0;

        if (tabel.tHead) {
            tinggi += tabel.tHead.getBoundingClientRect().height;
        }

        var terhitung = 0;
        var badan = tabel.tBodies && tabel.tBodies[0];

        if (badan) {
            for (var i = 0; i < badan.rows.length && terhitung < jumlah; i++) {
                var tinggiBaris = badan.rows[i].getBoundingClientRect().height;

                // baris tersembunyi (hasil penyaringan) tingginya 0: lewati
                if (tinggiBaris > 0) {
                    tinggi += tinggiBaris;
                    terhitung++;
                }
            }
        }

        // Belum ada baris sama sekali (masih memuat): biarkan tinggi cadangan dari CSS.
        if (terhitung === 0 || tinggi <= 0) {
            kotak.style.maxHeight = '';
            return;
        }

        kotak.style.maxHeight = Math.ceil(tinggi + 1) + 'px';
    }

    function pasang(kotak) {
        if (kotak.__tabelGulir) {
            return;
        }

        kotak.__tabelGulir = true;

        var lebar = kotak.getAttribute('data-lebar-min');

        if (lebar) {
            kotak.style.setProperty('--tg-lebar-min', lebar);
        }

        var tertunda = false;
        var jadwalkan = function () {
            if (tertunda) {
                return;
            }

            tertunda = true;
            window.requestAnimationFrame(function () {
                tertunda = false;
                ukur(kotak);
            });
        };

        var tabel = kotak.querySelector('table');

        if (tabel && tabel.tBodies && tabel.tBodies[0] && 'MutationObserver' in window) {
            new MutationObserver(jadwalkan).observe(tabel.tBodies[0], {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['class', 'style', 'hidden']
            });
        }

        if (tabel && 'ResizeObserver' in window) {
            new ResizeObserver(jadwalkan).observe(tabel);
        }

        window.addEventListener('resize', jadwalkan);
        jadwalkan();
        // Font / gambar yang terlambat dimuat mengubah tinggi baris.
        window.addEventListener('load', jadwalkan);
    }

    function mulai() {
        var semua = document.querySelectorAll('[data-tabel-gulir]');

        for (var i = 0; i < semua.length; i++) {
            pasang(semua[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mulai);
    } else {
        mulai();
    }

    window.TabelGulir = { pasang: pasang, ukur: ukur, mulai: mulai };
})();
