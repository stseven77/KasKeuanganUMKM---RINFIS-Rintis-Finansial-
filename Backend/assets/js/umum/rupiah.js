/*
 * assets/js/umum/rupiah.js (26-11-2026)
 *
 * Format RUPIAH untuk input harga / nominal: ketik 1500000 tampil "Rp 1.500.000". Dipasang pada <input data-rupiah> (otomatis saat halaman
 * dimuat) atau lewat window.Rupiah.pasang(elemen) untuk input yang dibuat JavaScript.
 *
 * KOMPATIBEL dengan kode lama karena nilai yang dibaca / dikirim TETAP ANGKA MENTAH:
 *   - elemen.value  -> "1500000" (atau "1500.5" bila desimal); mengisi elemen.value = 25000 langsung ditampilkan berformat
 *   - nama field (name="...") dipindah ke input tersembunyi kembaran yang berisi angka mentah, jadi pengiriman form biasa maupun
 *     new FormData(form) tetap membawa angka mentah (server tidak perlu tahu ada format)
 *   - id, kelas, label, atribut required, pendengar 'input' tetap pada elemen aslinya
 *
 * Atribut:  data-rupiah                  titik ribuan, tanpa desimal   (bila nilai awal punya sen, otomatis desimal agar tidak hilang)
 *           data-rupiah="desimal"        koma sebagai pemisah desimal (maks 2 angka), mis. saldo
 *           data-rupiah-tanpa-rp         tanpa awalan "Rp " (bila sudah ada tanda Rp di samping input)
 *           data-rupiah="persen"         tanpa format: angka dan satu pemisah desimal (nilai berganti jenis: Rupiah.mode(el, 'persen'|'rupiah'))
 * Batas 13 angka di depan koma (decimal(15,2)).
 */
(function () {
    'use strict';

    var ASLI = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    var MAKS_DIGIT = 13;

    function nilaiAsli(el) {
        return ASLI.get.call(el);
    }

    function tulisAsli(el, teks) {
        ASLI.set.call(el, teks);
    }

    /** Teks yang diketik / ditampilkan -> angka mentah ("1500000", "1500.5", atau ""). */
    function mentahDariTeks(teks, st) {
        teks = String(teks == null ? '' : teks);

        if (st.mode === 'persen') {
            var bersih = teks.replace(/[^0-9.,]/g, '').replace(',', '.');
            var titik = bersih.indexOf('.');

            if (titik !== -1) {
                bersih = bersih.slice(0, titik + 1) + bersih.slice(titik + 1).replace(/\./g, '');
            }

            return bersih;
        }

        var koma = st.desimal ? teks.indexOf(',') : -1;
        var bulat = (koma === -1 ? teks : teks.slice(0, koma)).replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, MAKS_DIGIT);
        var sen = koma === -1 ? '' : teks.slice(koma + 1).replace(/\D/g, '').slice(0, 2);

        if (bulat === '' && koma === -1) {
            return '';
        }

        return (bulat === '' ? '0' : bulat) + (sen !== '' ? '.' + sen : '');
    }

    /** Angka mentah -> teks tampilan. $adaKoma: pengguna baru mengetik koma ("1.500,") agar koma tidak hilang. */
    function tampilanDariMentah(mentah, st, adaKoma) {
        if (st.mode === 'persen') {
            return mentah;
        }

        if (mentah === '') {
            return '';
        }

        var bagian = mentah.split('.');
        var bulat = bagian[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        var teks = bulat;

        if (st.desimal && (bagian.length > 1 || adaKoma)) {
            teks += ',' + (bagian[1] || '');
        }

        return (st.rp ? 'Rp ' : '') + teks;
    }

    /** Nilai yang diberikan KODE (elemen.value = ...): angka / "25000" / "25000.00" / "1500.5" (titik = desimal) -> angka mentah. */
    function mentahDariProgram(nilai, st) {
        if (nilai === null || nilai === undefined || nilai === '') {
            return '';
        }

        var t = String(nilai).trim();

        if (st.mode === 'persen') {
            return mentahDariTeks(t, st);
        }

        if (/^-?\d+(\.\d+)?$/.test(t)) {
            var n = parseFloat(t);

            if (isNaN(n) || n < 0) {
                return '';
            }

            var angka = n % 1 === 0 ? String(Math.round(n)) : n.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');

            // nilai bersen pada elemen bukan-desimal: jadikan desimal agar sen tidak hilang diam-diam
            if (angka.indexOf('.') !== -1) {
                st.desimal = true;
            }

            return angka.replace(/^0+(?=\d)/, '').slice(0, MAKS_DIGIT + 3);
        }

        // teks berformat tampilan ("Rp 1.500.000", "1.500,50")
        return mentahDariTeks(t, st);
    }

    function sinkron(el, st, mentah) {
        if (st.kembaran) {
            st.kembaran.value = mentah;
        }
    }

    function tampilkan(el, st, mentah) {
        tulisAsli(el, tampilanDariMentah(mentah, st, false));
        sinkron(el, st, mentah);
    }

    function pasang(el) {
        if (!el || el.__rupiah) {
            return;
        }

        var jenis = el.getAttribute('data-rupiah') || '';
        var st = {
            mode: jenis === 'persen' ? 'persen' : 'rupiah',
            desimal: jenis === 'desimal',
            rp: !el.hasAttribute('data-rupiah-tanpa-rp'),
            kembaran: null
        };

        el.__rupiah = st;

        // Ambil nilai awal SEBELUM tipe diubah (type=number mengembalikan teks angka apa adanya).
        var awal = nilaiAsli(el);

        el.type = 'text';
        el.setAttribute('inputmode', st.desimal ? 'decimal' : 'numeric');
        el.setAttribute('autocomplete', 'off');

        // Nama field pindah ke kembaran tersembunyi berisi angka mentah.
        var nama = el.getAttribute('name');

        if (nama) {
            var k = document.createElement('input');
            k.type = 'hidden';
            k.name = nama;
            k.setAttribute('data-rupiah-kembaran', '1');
            k.disabled = el.disabled;
            el.removeAttribute('name');
            el.parentNode.insertBefore(k, el.nextSibling);
            st.kembaran = k;
        }

        // Elemen dimatikan lewat kode (el.disabled = true): kembaran ikut mati supaya tidak terkirim.
        if (st.kembaran && 'MutationObserver' in window) {
            new MutationObserver(function () { st.kembaran.disabled = el.disabled; }).observe(el, { attributes: true, attributeFilter: ['disabled'] });
        }

        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () {
                return mentahDariTeks(nilaiAsli(el), st);
            },
            set: function (v) {
                tampilkan(el, st, mentahDariProgram(v, st));
            }
        });

        tampilkan(el, st, mentahDariProgram(awal, st));

        el.addEventListener('input', function () {
            if (st.mode === 'persen') {
                var m = mentahDariTeks(nilaiAsli(el), st);
                if (nilaiAsli(el) !== m) { tulisAsli(el, m); }
                sinkron(el, st, m);
                return;
            }

            var teks = nilaiAsli(el);
            var pos = el.selectionStart == null ? teks.length : el.selectionStart;
            var sebelumKaret = teks.slice(0, pos);
            var jumlahKarakter = (sebelumKaret.replace(/^Rp\s?/, '').match(/[0-9,]/g) || []).length;
            var adaKomaAkhir = st.desimal && /,\d{0,2}$/.test(teks) && teks.indexOf(',') === teks.length - 1;
            var mentah = mentahDariTeks(teks, st);
            var baru = tampilanDariMentah(mentah, st, adaKomaAkhir || (st.desimal && /,$/.test(teks)));

            if (baru !== teks) {
                tulisAsli(el, baru);

                // pulihkan posisi kursor: setelah karakter angka / koma yang sama banyaknya
                var hitung = 0;
                var karet = baru.length;

                if (jumlahKarakter === 0) {
                    karet = baru.length ? (st.rp ? Math.min(3, baru.length) : 0) : 0;
                } else {
                    for (var i = (st.rp && /^Rp\s/.test(baru) ? 3 : 0); i < baru.length; i++) {
                        if (/[0-9,]/.test(baru.charAt(i))) {
                            hitung++;
                        }

                        if (hitung === jumlahKarakter) {
                            karet = i + 1;
                            break;
                        }
                    }
                }

                try { el.setSelectionRange(karet, karet); } catch (e) { /* elemen tidak fokus */ }
            }

            sinkron(el, st, mentah);
        });

        el.addEventListener('blur', function () {
            if (st.mode !== 'persen') {
                tampilkan(el, st, mentahDariTeks(nilaiAsli(el), st));
            }
        });

        // form.reset() mengembalikan teks asli elemen: tampilkan ulang berformat + sinkronkan kembaran.
        if (el.form) {
            el.form.addEventListener('reset', function () {
                window.setTimeout(function () {
                    tampilkan(el, st, mentahDariProgram(el.defaultValue, st));
                }, 0);
            });
        }
    }

    /** Ganti jenis input: 'persen' (angka biasa) atau 'rupiah'. Nilai saat ini dipertahankan bila masih masuk akal. */
    function mode(el, jenisBaru) {
        if (!el || !el.__rupiah) {
            pasang(el);
        }

        var st = el.__rupiah;

        if (!st || st.mode === jenisBaru) {
            return;
        }

        var mentah = mentahDariTeks(nilaiAsli(el), st);
        st.mode = jenisBaru === 'persen' ? 'persen' : 'rupiah';
        st.desimal = st.mode === 'persen' ? true : st.desimal;
        el.setAttribute('inputmode', st.mode === 'persen' || st.desimal ? 'decimal' : 'numeric');

        // persen -> rupiah: sen dibuang; rupiah -> persen: dipertahankan apa adanya
        if (st.mode === 'rupiah') {
            st.desimal = false;
            mentah = mentah.split('.')[0];
        }

        tampilkan(el, st, mentah);
    }

    function pasangSemua(akar) {
        var daftar = (akar || document).querySelectorAll('input[data-rupiah]');

        for (var i = 0; i < daftar.length; i++) {
            pasang(daftar[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { pasangSemua(document); });
    } else {
        pasangSemua(document);
    }

    window.Rupiah = { pasang: pasang, pasangSemua: pasangSemua, mode: mode };
})();
