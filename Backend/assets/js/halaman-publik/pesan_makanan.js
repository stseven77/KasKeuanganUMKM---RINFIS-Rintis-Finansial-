/*
| assets/js/halaman-publik/pesan_makanan.js
|
| Halaman publik menu toko (pages/halaman-publik/pesan_makanan.php), tanpa login.
| Data produk datang dari server lewat window.MENU_DATA = { produk: [...] }.
|
| Tahap sekarang: cari, filter kategori, dan keranjang di memori (nama pelanggan, nomor
| telepon, catatan per produk) seperti kasir.php. PENGIRIMAN PESANAN BELUM ADA: tombol kirim
| sengaja dinonaktifkan di halaman, dan keranjang hilang bila halaman dimuat ulang.
|
| Bagian 1 (buatKeranjang) murni logika tanpa DOM, supaya bisa diuji di Node.
| Bagian 2 (mulai) baru berjalan bila ada document.
*/
(function (global) {
    'use strict';

    /* ================================================================
       1. LOGIKA KERANJANG (tanpa DOM)
       Aturan stok sama dengan kasir.php: stok null = tidak dibatasi;
       jumlah di keranjang tidak boleh melebihi stok tersedia.
       ================================================================ */
    const MAKS_JUMLAH = 50; // sama dengan batas server (AntrianPesananService::MAKS_JUMLAH_PER_MENU)
    const MAKS_CATATAN = 500;

    function formatRupiah(angka) {
        return 'Rp ' + Number(angka || 0).toLocaleString('id-ID');
    }

    function formatStok(nilai) {
        if (nilai === null || nilai === undefined || nilai === '') {
            return '';
        }

        return Number(nilai).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    function adaBatasStok(produk) {
        return produk.stok !== null && produk.stok !== undefined;
    }

    /* Diskon (23-11-2026): potongan dihitung SERVER (aksi diskon) untuk isi keranjang. tanda = isi keranjang saat dihitung; bila
       keranjang berubah lagi, potongan lama tidak dipakai sampai hasil baru datang. Pesanan yang dibuat tetap dihitung ulang server. */
    const diskonPub = { tanda: '', baris: {}, total: 0, terpakai: [] };

    function buatKeranjang(daftarProduk) {
        const peta = new Map();
        const item = [];

        daftarProduk.forEach((p) => peta.set(Number(p.id), p));

        const cariProduk = (id) => peta.get(Number(id));

        return {
            daftar: () => item,

            produk: cariProduk,

            /** Tambah 1 porsi. @returns {{ok:boolean, pesan?:string}} */
            tambah(id) {
                const p = cariProduk(id);

                if (!p) {
                    return { ok: false, pesan: 'Menu tidak ditemukan.' };
                }

                if (adaBatasStok(p) && Number(p.stok) <= 0) {
                    return { ok: false, pesan: p.nama + ' sedang habis.' };
                }

                const ada = item.find((x) => x.produk_id === Number(id));

                if (ada) {
                    if (adaBatasStok(p) && ada.jumlah + 1 > Number(p.stok)) {
                        return { ok: false, pesan: 'Stok ' + p.nama + ' tersisa ' + formatStok(p.stok) + '.' };
                    }

                    if (ada.jumlah >= MAKS_JUMLAH) {
                        return { ok: false, pesan: 'Jumlah maksimal ' + MAKS_JUMLAH + ' per menu.' };
                    }

                    ada.jumlah += 1;
                } else {
                    item.push({ produk_id: Number(id), jumlah: 1, catatan_item: '' });
                }

                return { ok: true };
            },

            /** Ubah jumlah baris ke-$index sebesar $delta; jumlah <= 0 menghapus baris. */
            ubah(index, delta) {
                const baris = item[index];

                if (!baris) {
                    return { ok: false };
                }

                const p = cariProduk(baris.produk_id);
                const berikut = baris.jumlah + Number(delta);

                if (berikut <= 0) {
                    item.splice(index, 1);
                    return { ok: true };
                }

                if (p && adaBatasStok(p) && berikut > Number(p.stok)) {
                    return { ok: false, pesan: 'Stok ' + p.nama + ' hanya tersedia ' + formatStok(p.stok) + '.' };
                }

                if (berikut > MAKS_JUMLAH) {
                    return { ok: false, pesan: 'Jumlah maksimal ' + MAKS_JUMLAH + ' per menu.' };
                }

                baris.jumlah = berikut;
                return { ok: true };
            },

            hapus(index) {
                item.splice(index, 1);
            },

            kosongkan() {
                item.length = 0;
            },

            /** Catatan per produk, maks. 500 karakter (sama dengan kasir). */
            setCatatan(index, teks) {
                if (item[index]) {
                    item[index].catatan_item = String(teks || '').trim().slice(0, MAKS_CATATAN);
                }
            },

            /** Isi keranjang sebagai teks, dasar pencocokan hasil diskon dari server. */
            tanda() {
                return item.map((x) => x.produk_id + ':' + x.jumlah).sort().join('|');
            },

            /** Potongan yang berlaku untuk isi keranjang SEKARANG (0 bila hasil server belum datang / sudah usang). */
            diskonTotal() {
                const cocok = item.length > 0 && diskonPub.tanda === item.map((x) => x.produk_id + ':' + x.jumlah).sort().join('|');
                return cocok ? Number(diskonPub.total || 0) : 0;
            },

            total() {
                const normal = item.reduce((jumlah, x) => {
                    const p = cariProduk(x.produk_id);
                    return jumlah + (p ? Number(p.harga) * x.jumlah : 0);
                }, 0);

                return Math.max(0, normal - this.diskonTotal());
            },

            jumlahPorsi() {
                return item.reduce((jumlah, x) => jumlah + x.jumlah, 0);
            },

            jumlahUntuk(id) {
                const baris = item.find((x) => x.produk_id === Number(id));
                return baris ? baris.jumlah : 0;
            }
        };
    }

    global.PesanMakanan = { buatKeranjang, formatRupiah, formatStok };

    /* ================================================================
       2. TAMPILAN (butuh DOM)
       ================================================================ */
    function mulai() {
        const $ = (id) => document.getElementById(id);

        const esc = (nilai) => String(nilai === null || nilai === undefined ? '' : nilai)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

        /* ---------- Tema gelap / terang (kunci sama dengan halaman owner) ---------- */
        function sinkronIkonTema() {
            const ikon = $('ikonTema');

            if (!ikon) {
                return;
            }

            ikon.className = document.documentElement.classList.contains('dark')
                ? 'fa-solid fa-moon text-sm text-slate-300'
                : 'fa-solid fa-sun text-sm text-amber-500';
        }

        sinkronIkonTema();

        const tombolTema = $('tombolTema');

        if (tombolTema) {
            tombolTema.addEventListener('click', () => {
                const gelap = document.documentElement.classList.toggle('dark');

                try {
                    localStorage.setItem('rinfis_theme', gelap ? 'dark' : 'light');
                } catch (e) { /* mode privat: abaikan */ }

                sinkronIkonTema();
            });
        }

        /* Toko tanpa produk aktif: halaman hanya menampilkan pesan, tidak ada yang perlu dihubungkan. */
        if (!$('gridMenu')) {
            return;
        }

        const data = global.MENU_DATA || { produk: [] };
        const keranjang = buatKeranjang(data.produk || []);

        let catatanIndex = -1;
        let panelTerbuka = false;
        let modalTerbuka = false;
        let kategoriAktif = '';
        let timerToast = null;

        /* ---------- Toast (pengganti alert) ---------- */
        function toast(pesan) {
            const el = $('toast');

            if (!el) {
                return;
            }

            el.textContent = pesan;
            el.classList.remove('opacity-0', 'pointer-events-none');

            clearTimeout(timerToast);
            timerToast = setTimeout(() => {
                el.classList.add('opacity-0', 'pointer-events-none');
            }, 2600);
        }

        function perbaruiKunci() {
            document.body.classList.toggle('pub-kunci', panelTerbuka || modalTerbuka);
        }

        /* ---------- Cari + filter kategori ---------- */
        const KELAS_PILL_AKTIF = ['bg-indigo-600', 'text-white'];
        const KELAS_PILL_BIASA = ['bg-slate-100', 'dark:bg-slate-800', 'text-slate-600', 'dark:text-slate-300'];

        function setPill(tombol, aktif) {
            KELAS_PILL_AKTIF.forEach((k) => tombol.classList.toggle(k, aktif));
            KELAS_PILL_BIASA.forEach((k) => tombol.classList.toggle(k, !aktif));
        }

        function saring() {
            const kata = ($('cariMenu').value || '').trim().toLowerCase();
            let tampil = 0;

            document.querySelectorAll('.pub-card').forEach((kartu) => {
                const cocokKata = !kata || (kartu.dataset.cari || '').indexOf(kata) !== -1;
                const cocokKategori = !kategoriAktif || kartu.dataset.kategori === kategoriAktif;
                const tampilkan = cocokKata && cocokKategori;

                kartu.classList.toggle('hidden', !tampilkan);

                if (tampilkan) {
                    tampil += 1;
                }
            });

            $('menuKosong').classList.toggle('hidden', tampil !== 0);
            $('hapusCari').classList.toggle('hidden', !kata);
            $('jumlahMenu').textContent = tampil + ' menu';
        }

        $('cariMenu').addEventListener('input', saring);

        // Status member saat nomor telepon diketik (cek_member.js). Hanya membaca; tidak mengubah pesanan.
        if (global.RinfisCekMember && global.PESAN_CFG && $('nomorTelepon') && $('statusMember')) {
            global.RinfisCekMember.pasang({
                input: $('nomorTelepon'),
                keluaran: $('statusMember'),
                endpoint: global.PESAN_CFG.endpoint,
                tokoId: global.PESAN_CFG.tokoId
            });
        }

        $('hapusCari').addEventListener('click', () => {
            $('cariMenu').value = '';
            saring();
            $('cariMenu').focus();
        });

        document.querySelectorAll('.pub-pill').forEach((tombol) => {
            tombol.addEventListener('click', () => {
                kategoriAktif = tombol.dataset.kategori || '';

                document.querySelectorAll('.pub-pill').forEach((x) => setPill(x, x === tombol));
                saring();
            });
        });

        /* ---------- Keranjang: tampilan ---------- */
        function barisKeranjang(x, i) {
            const p = keranjang.produk(x.produk_id);

            if (!p) {
                return '';
            }

            const subtotal = Number(p.harga) * x.jumlah;
            const dk = (diskonPub.tanda === keranjang.tanda()) ? diskonPub.baris[x.produk_id] : null;
            const potong = dk ? Number(dk.diskon) : 0;

            const foto = p.foto
                ? '<img src="' + esc(p.foto) + '" alt="" class="w-full h-full object-cover" onerror="this.remove()">'
                : '<div class="w-full h-full flex items-center justify-center text-slate-400"><i class="fa-solid fa-utensils"></i></div>';

            const adaCatatan = x.catatan_item !== '';

            return '' +
                '<div class="pub-item rounded-2xl border border-slate-200 dark:border-slate-800 p-3">' +
                    '<div class="flex gap-3">' +
                        '<div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800 overflow-hidden shrink-0">' + foto + '</div>' +
                        '<div class="min-w-0 flex-1">' +
                            '<div class="text-xs font-black text-slate-800 dark:text-white truncate">' + esc(p.nama) + '</div>' +
                            '<div class="text-[10px] text-slate-400 mt-1">' + formatRupiah(p.harga) + '</div>' +
                        '</div>' +
                        '<button type="button" data-aksi="hapus" data-i="' + i + '" aria-label="Hapus ' + esc(p.nama) + '" class="w-8 h-8 rounded-lg text-slate-400 hover:text-rose-500">' +
                            '<i class="fa-solid fa-trash text-xs"></i>' +
                        '</button>' +
                    '</div>' +
                    '<div class="flex items-center justify-between gap-2 mt-3">' +
                        '<div class="flex items-center rounded-xl bg-slate-100 dark:bg-slate-800 overflow-hidden">' +
                            '<button type="button" data-aksi="kurang" data-i="' + i + '" aria-label="Kurangi" class="w-9 h-9 text-slate-500 font-black">−</button>' +
                            '<span class="w-8 text-center text-xs font-black text-slate-800 dark:text-white">' + x.jumlah + '</span>' +
                            '<button type="button" data-aksi="tambah" data-i="' + i + '" aria-label="Tambah" class="w-9 h-9 text-indigo-600 font-black">+</button>' +
                        '</div>' +
                        (potong > 0
                            ? '<div class="text-right"><div class="text-[11px] text-slate-400 line-through">' + formatRupiah(subtotal) + '</div>' +
                              '<div class="text-sm font-black text-emerald-600">' + formatRupiah(subtotal - potong) + '</div>' +
                              '<div class="text-[10px] font-bold text-emerald-600">Diskon −' + formatRupiah(potong) + '</div></div>'
                            : '<div class="text-sm font-black text-slate-900 dark:text-white">' + formatRupiah(subtotal) + '</div>') +
                    '</div>' +
                    '<button type="button" data-aksi="catatan" data-i="' + i + '" class="mt-3 w-full text-left rounded-xl border px-3 py-2 ' +
                        (adaCatatan
                            ? 'border-indigo-300 bg-indigo-50 dark:bg-indigo-950/30'
                            : 'border-slate-200 dark:border-slate-700') + '">' +
                        '<div class="flex items-center gap-2">' +
                            '<i class="fa-solid fa-note-sticky text-[11px] text-indigo-500"></i>' +
                            '<span class="text-[10px] font-bold break-words min-w-0 ' +
                                (adaCatatan ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-400') + '">' +
                                (adaCatatan ? esc(x.catatan_item) : 'Tambah catatan item') +
                            '</span>' +
                        '</div>' +
                    '</button>' +
                '</div>';
        }

        let timerDiskon = null;
        let urutDiskon = 0;

        function kosongkanDiskon() {
            diskonPub.tanda = '';
            diskonPub.baris = {};
            diskonPub.total = 0;
            diskonPub.terpakai = [];
        }

        /* Minta server menghitung diskon untuk isi keranjang (ditunda sebentar agar tidak setiap klik). */
        function jadwalDiskon() {
            clearTimeout(timerDiskon);

            if (!keranjang.daftar().length) {
                kosongkanDiskon();
                return;
            }

            if (diskonPub.tanda === keranjang.tanda()) {
                return;
            }

            timerDiskon = setTimeout(segarkanDiskon, 300);
        }

        async function segarkanDiskon() {
            const tanda = keranjang.tanda();
            const urut = ++urutDiskon;
            const fd = new FormData();

            fd.append('aksi', 'diskon');
            fd.append('toko_id', CFG.tokoId);
            fd.append('items', JSON.stringify(keranjang.daftar().map((x) => ({ produk_id: x.produk_id, jumlah: x.jumlah }))));

            let hasil = null;

            try {
                const res = await fetch(CFG.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
                hasil = await res.json();
            } catch (e) { /* tanpa diskon di tampilan; server tetap menghitungnya saat pesanan dibuat */ }

            if (urut !== urutDiskon) {
                return;
            }

            if (hasil && hasil.ok) {
                diskonPub.tanda = tanda;
                diskonPub.baris = hasil.baris || {};
                diskonPub.total = Number(hasil.diskon_total || 0);
                diskonPub.terpakai = hasil.terpakai || [];
            } else {
                diskonPub.tanda = tanda;
                diskonPub.baris = {};
                diskonPub.total = 0;
                diskonPub.terpakai = [];
            }

            render();
        }

        function render() {
            const daftar = keranjang.daftar();
            const kosong = daftar.length === 0;

            $('keranjangKosong').classList.toggle('hidden', !kosong);
            $('kotakPelanggan').classList.toggle('hidden', kosong);
            $('panelPesanan').classList.toggle('pub-kosong', kosong);
            $('daftarKeranjang').innerHTML = daftar.map(barisKeranjang).join('');

            const total = formatRupiah(keranjang.total());
            const porsi = keranjang.jumlahPorsi() + ' item';

            /* ringkasan diskon di atas Total */
            const kotakDiskon = $('diskonKeranjang');
            const potongSemua = keranjang.diskonTotal();

            if (kotakDiskon) {
                kotakDiskon.classList.toggle('hidden', potongSemua <= 0);
                kotakDiskon.innerHTML = potongSemua > 0
                    ? '<div class="flex justify-between text-emerald-600 font-bold"><span>Diskon</span><span>−' + formatRupiah(potongSemua) + '</span></div>' +
                      '<div class="text-[11px] text-slate-500 dark:text-slate-400">' + (diskonPub.terpakai || []).map((t) => esc(t.nama || 'Promo')).join(' · ') + '</div>'
                    : '';
            }

            jadwalDiskon();

            $('totalKeranjang').textContent = total;
            $('totalMobile').textContent = total;
            $('jumlahMobile').textContent = porsi;
            $('jumlahDesktop').textContent = porsi;

            /* lencana jumlah pada kartu menu */
            document.querySelectorAll('.pub-card').forEach((kartu) => {
                const badge = kartu.querySelector('.pub-qty');

                if (!badge) {
                    return;
                }

                const n = keranjang.jumlahUntuk(kartu.dataset.id);

                badge.textContent = n + '×';
                badge.classList.toggle('hidden', n === 0);
                badge.classList.toggle('flex', n > 0);
            });

            /* keranjang kosong: lembar bawah (mobile) tidak perlu tetap terbuka */
            if (kosong && panelTerbuka) {
                tutupPanel();
            }
        }

        function jalankan(hasil) {
            if (hasil && hasil.pesan) {
                toast(hasil.pesan);
            }

            render();
        }

        $('gridMenu').addEventListener('click', (e) => {
            const kartu = e.target.closest('.pub-card');

            if (!kartu || kartu.disabled) {
                return;
            }

            jalankan(keranjang.tambah(Number(kartu.dataset.id)));
        });

        $('daftarKeranjang').addEventListener('click', (e) => {
            const tombol = e.target.closest('[data-aksi]');

            if (!tombol) {
                return;
            }

            const i = Number(tombol.dataset.i);

            switch (tombol.dataset.aksi) {
                case 'kurang':
                    jalankan(keranjang.ubah(i, -1));
                    break;
                case 'tambah':
                    jalankan(keranjang.ubah(i, 1));
                    break;
                case 'hapus':
                    keranjang.hapus(i);
                    render();
                    break;
                case 'catatan':
                    bukaCatatan(i);
                    break;
                default:
                    break;
            }
        });

        $('kosongkanKeranjang').addEventListener('click', () => {
            if (keranjang.daftar().length && confirm('Kosongkan semua pesanan?')) {
                keranjang.kosongkan();
                render();
            }
        });

        /* ---------- Lembar keranjang (mobile) ---------- */
        function bukaPanel() {
            panelTerbuka = true;
            $('panelPesanan').classList.add('open');
            $('panelPanah').classList.add('rotate-180');
            $('panelBackdrop').classList.remove('hidden');
            perbaruiKunci();
        }

        function tutupPanel() {
            panelTerbuka = false;
            $('panelPesanan').classList.remove('open');
            $('panelPanah').classList.remove('rotate-180');
            $('panelBackdrop').classList.add('hidden');
            perbaruiKunci();
        }

        $('tombolPanel').addEventListener('click', () => (panelTerbuka ? tutupPanel() : bukaPanel()));
        $('panelBackdrop').addEventListener('click', tutupPanel);

        /* ---------- Modal catatan per produk ---------- */
        function bukaCatatan(i) {
            const baris = keranjang.daftar()[i];
            const p = baris ? keranjang.produk(baris.produk_id) : null;

            if (!p) {
                return;
            }

            catatanIndex = i;
            $('namaProdukCatatan').textContent = p.nama;
            $('isiCatatan').value = baris.catatan_item || '';

            const modal = $('modalCatatan');
            const kotak = $('modalCatatanBox');

            modal.classList.remove('hidden');
            requestAnimationFrame(() => {
                modal.classList.remove('opacity-0', 'pointer-events-none');
                kotak.classList.remove('scale-95');
                kotak.classList.add('scale-100');
            });

            modalTerbuka = true;
            perbaruiKunci();
            setTimeout(() => $('isiCatatan').focus(), 100);
        }

        function tutupCatatan() {
            const modal = $('modalCatatan');
            const kotak = $('modalCatatanBox');

            kotak.classList.remove('scale-100');
            kotak.classList.add('scale-95');
            modal.classList.add('opacity-0', 'pointer-events-none');

            setTimeout(() => {
                /* hanya sembunyikan bila belum dibuka lagi dalam 200 ms terakhir */
                if (!modalTerbuka) {
                    modal.classList.add('hidden');
                }
            }, 200);

            modalTerbuka = false;
            catatanIndex = -1;
            perbaruiKunci();
        }

        function simpanCatatan() {
            if (catatanIndex >= 0) {
                keranjang.setCatatan(catatanIndex, $('isiCatatan').value);
            }

            tutupCatatan();
            render();
        }

        $('simpanCatatan').addEventListener('click', simpanCatatan);
        $('batalCatatan').addEventListener('click', tutupCatatan);
        $('tutupCatatanX').addEventListener('click', tutupCatatan);

        $('modalCatatan').addEventListener('click', (e) => {
            if (e.target === $('modalCatatan')) {
                tutupCatatan();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') {
                return;
            }

            if (modalTerbuka) {
                tutupCatatan();
            } else if (panelTerbuka) {
                tutupPanel();
            }
        });

        /* ================================================================
           7. KIRIM PESANAN + PELACAKAN REAL-TIME + STOK TERBARU (06-11-2026)
           - Kirim: POST ke antrean (process/halaman-publik/pesan_process.php); kasir lebih diutamakan,
             pesanan lebih banyak didahulukan bila stok ada. Layar tunggu tampil selama diproses.
           - Lacak: status diperiksa tiap beberapa detik (server hanya membalas penuh bila ada perubahan).
             Kode pesanan disimpan di browser ini, jadi memuat ulang halaman tidak menghilangkan pelacakan.
           - Stok: angka di menu ikut berkurang saat ada pesanan menunggu, tanpa muat ulang.
           - Penilaian (09-11-2026): saat pesanan SELESAI dan sudah DIBAYAR, kartu "Pesanan Saya" menampilkan formulir bintang 1-5 +
             komentar. Dikirim ke aksi `feedback` memakai kode pesanan; server hanya menerima untuk pesanan selesai
             dan sekali per pesanan. Isian (bintang / komentar) disimpan di x.fb agar tidak hilang saat kartu digambar ulang.
           ================================================================ */
        const CFG = global.PESAN_CFG || null;

        if (CFG) {
            const KUNCI = 'rinfis_pesanan_' + CFG.tokoId;
            const MAKS_LACAK = 3;
            const UMUR_MAKS_MS = 12 * 60 * 60 * 1000;
            const STOK_SEDIKIT = 5;

            let lacak = [];          // [{kode, t, tanda, status}]
            let sedangKirim = false;
            let tandaStok = '';
            let bertanyaLacak = false;
            let bertanyaStok = false;

            const simpanLokal = () => {
                try { localStorage.setItem(KUNCI, JSON.stringify(lacak.map((x) => (x.fb && x.fb.lewat ? { kode: x.kode, t: x.t, lewat: 1 } : { kode: x.kode, t: x.t })))); } catch (e) { /* mode privat: abaikan */ }
            };

            const bacaLokal = () => {
                try {
                    const mentah = JSON.parse(localStorage.getItem(KUNCI) || '[]');
                    return Array.isArray(mentah) ? mentah : [];
                } catch (e) { return []; }
            };

            async function panggil(aksi, data, kirim) {
                let res;

                if (kirim) {
                    const fd = new FormData();
                    fd.append('aksi', aksi);
                    Object.keys(data || {}).forEach((k) => fd.append(k, data[k]));
                    res = await fetch(CFG.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
                } else {
                    const q = new URLSearchParams(Object.assign({ aksi: aksi }, data || {}));
                    res = await fetch(CFG.endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
                }

                const json = await res.json().catch(() => null);

                if (!json) {
                    throw new Error('Koneksi bermasalah. Coba lagi.');
                }

                return json;
            }

            /* ---------- Stok terbaru di kartu menu ---------- */
            function segarkanKartu(p) {
                const kartu = document.querySelector('.pub-card[data-id="' + p.id + '"]');

                if (!kartu) {
                    return;
                }

                const habis = Number(p.stok) <= 0;
                const sedikit = !habis && Number(p.stok) <= STOK_SEDIKIT;

                kartu.disabled = habis;
                kartu.setAttribute('aria-disabled', habis ? 'true' : 'false');

                const plus = kartu.querySelector('[data-plus]');
                const lewat = kartu.querySelector('[data-habis]');
                const sisa = kartu.querySelector('[data-sisa]');

                if (plus) plus.classList.toggle('hidden', habis);
                if (lewat) lewat.classList.toggle('hidden', !habis);

                if (sisa) {
                    sisa.textContent = 'Sisa ' + formatStok(p.stok);
                    sisa.classList.toggle('hidden', !sedikit);
                }
            }

            function terapkanStok(peta) {
                (data.produk || []).forEach((p) => {
                    p.stok = Number(peta[p.id] !== undefined ? peta[p.id] : 0);
                    segarkanKartu(p);
                });

                // Stok bisa berkurang karena pesanan orang lain: sesuaikan keranjang agar tidak melebihi stok.
                const turun = [];
                const daftar = keranjang.daftar();

                for (let i = daftar.length - 1; i >= 0; i--) {
                    const p = keranjang.produk(daftar[i].produk_id);

                    if (p && adaBatasStok(p) && daftar[i].jumlah > Number(p.stok)) {
                        turun.push(p.nama);
                        const batas = Math.floor(Number(p.stok));

                        if (batas <= 0) keranjang.hapus(i);
                        else keranjang.ubah(i, batas - daftar[i].jumlah);
                    }
                }

                if (turun.length) {
                    toast('Stok ' + turun.join(', ') + ' berkurang karena pesanan lain. Keranjang disesuaikan.');
                }

                render();
            }

            async function periksaStok() {
                if (bertanyaStok || document.hidden) return;
                bertanyaStok = true;

                try {
                    const r = await panggil('stok', { toko_id: CFG.tokoId, tanda: tandaStok });

                    if (r.ok) {
                        tandaStok = r.tanda;
                        if (r.berubah) terapkanStok(r.stok);
                    }
                } catch (e) { /* coba lagi pada putaran berikutnya */ } finally {
                    bertanyaStok = false;
                }
            }

            /* ---------- Kartu pelacakan ---------- */
            const LANGKAH = [['menunggu', 'Diterima'], ['diproses', 'Dimasak'], ['selesai', 'Siap']];

            function langkahHtml(tahap) {
                const idx = Math.max(0, LANGKAH.findIndex((l) => l[0] === tahap));

                return '<div class="flex items-center gap-2 mt-3">' + LANGKAH.map((l, i) => {
                    const sudah = i <= idx;
                    return '<div class="flex-1"><div class="h-1.5 rounded-full ' + (sudah ? 'bg-indigo-600' : 'bg-slate-200 dark:bg-slate-700') + '"></div>' +
                        '<div class="text-[10px] mt-1 font-bold ' + (sudah ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-400') + '">' + l[1] + '</div></div>';
                }).join('') + '</div>';
            }

            function strukHtml(s) {
                return '<div class="mt-3 p-3 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">' +
                    '<div class="flex items-center justify-between gap-2"><div class="min-w-0"><div class="text-xs font-black text-emerald-700 dark:text-emerald-300"><i class="fa-solid fa-receipt mr-1.5"></i>Struk Digital</div>' +
                    '<div class="text-[11px] text-emerald-700/80 dark:text-emerald-300/80 mt-0.5 truncate">' + esc(s.invoice) + ' · ' + esc(s.akun) + ' · ' + formatRupiah(s.total) + '</div></div>' +
                    '<button type="button" data-unduh class="h-9 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-black shrink-0"><i class="fa-solid fa-download mr-1"></i>Unduh</button></div></div>';
            }

            /* ---------- Penilaian pesanan (bintang + komentar) ---------- */
            const FB_LABEL = ['Pilih bintang', 'Buruk', 'Kurang', 'Cukup', 'Bagus', 'Sangat bagus'];

            function bintangStatis(n) {
                return [1, 2, 3, 4, 5].map((i) => '<i class="fa-solid fa-star ' + (i <= n ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600') + '"></i>').join('');
            }

            function feedbackHtml(x) {
                const st = x.status;
                const fb = x.fb || (x.fb = { bintang: 0, komentar: '', sibuk: false, terkirim: false });
                const ada = st.feedback || (fb.terkirim ? { bintang: fb.bintang, komentar: fb.komentar } : null);

                if (!ada && fb.lewat) return '';

                if (ada) {
                    return '<div class="mt-3 p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">' +
                        '<div class="text-xs font-black text-amber-700 dark:text-amber-300"><i class="fa-solid fa-heart mr-1.5"></i>Terima kasih atas penilaian Anda!</div>' +
                        '<div class="mt-1.5 text-sm">' + bintangStatis(ada.bintang) + '</div>' +
                        (ada.komentar ? '<div class="mt-1.5 text-[11px] text-amber-800/80 dark:text-amber-200/80 whitespace-pre-line break-words">' + esc(ada.komentar) + '</div>' : '') +
                        '</div>';
                }

                const tombol = [1, 2, 3, 4, 5].map((n) => '<button type="button" data-bintang="' + n + '" aria-label="' + n + ' bintang" aria-pressed="' + (n === fb.bintang) + '" ' +
                    'class="w-10 h-10 rounded-xl text-2xl transition active:scale-95 ' + (n <= fb.bintang ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600') + '"><i class="fa-solid fa-star"></i></button>').join('');

                return '<div class="mt-3 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">' +
                    '<div class="text-xs font-black text-slate-800 dark:text-white"><i class="fa-solid fa-star text-amber-400 mr-1.5"></i>Bagaimana pesanan Anda?</div>' +
                    '<div class="text-[11px] text-slate-400 mt-0.5">Beri bintang dan tulis komentar agar kami bisa lebih baik lagi.</div>' +
                    '<div class="flex items-center justify-center gap-1 mt-2">' + tombol + '</div>' +
                    '<div data-fb-label class="text-center text-xs font-bold h-4 ' + (fb.bintang > 0 ? 'text-amber-500' : 'text-slate-400') + '">' + FB_LABEL[fb.bintang] + '</div>' +
                    '<textarea data-fb-komentar rows="2" maxlength="1000" placeholder="Tulis komentar (opsional)" ' +
                    'class="mt-2 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-amber-400 resize-none">' + esc(fb.komentar) + '</textarea>' +
                    '<button type="button" data-fb-kirim ' + (fb.bintang < 1 || fb.sibuk ? 'disabled ' : '') +
                    'class="mt-2 w-full h-10 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black disabled:opacity-40 disabled:cursor-not-allowed transition">' + (fb.sibuk ? 'Mengirim...' : 'Kirim Penilaian') + '</button>' +
                    '<button type="button" data-fb-lewati class="mt-1.5 w-full h-9 rounded-xl text-[11px] font-bold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition">Tidak ada rating</button>' +
                    '</div>';
            }

            /** Ubah tampilan bintang / tombol di kartu tanpa menggambar ulang (supaya isi komentar dan fokus tidak hilang). */
            function segarkanFormFeedback(kartu, x) {
                const fb = x.fb;

                kartu.querySelectorAll('[data-bintang]').forEach((b) => {
                    const n = Number(b.dataset.bintang);
                    b.classList.toggle('text-amber-400', n <= fb.bintang);
                    b.classList.toggle('text-slate-300', n > fb.bintang);
                    b.classList.toggle('dark:text-slate-600', n > fb.bintang);
                    b.setAttribute('aria-pressed', n === fb.bintang ? 'true' : 'false');
                });

                const label = kartu.querySelector('[data-fb-label]');

                if (label) {
                    label.textContent = FB_LABEL[fb.bintang];
                    label.classList.toggle('text-amber-500', fb.bintang > 0);
                    label.classList.toggle('text-slate-400', fb.bintang === 0);
                }

                const kirim = kartu.querySelector('[data-fb-kirim]');

                if (kirim) {
                    kirim.disabled = fb.bintang < 1 || fb.sibuk;
                    kirim.textContent = fb.sibuk ? 'Mengirim...' : 'Kirim Penilaian';
                }
            }

            async function kirimFeedback(kartu, x) {
                const fb = x.fb;

                if (!fb || fb.sibuk || fb.bintang < 1) return;

                fb.sibuk = true;
                segarkanFormFeedback(kartu, x);

                try {
                    const r = await panggil('feedback', { kode: x.kode, bintang: fb.bintang, komentar: fb.komentar }, true);

                    if (!r.ok) {
                        throw new Error(r.pesan || 'Penilaian belum terkirim. Coba lagi.');
                    }

                    fb.terkirim = true;

                    if (r.feedback) {
                        fb.bintang = Number(r.feedback.bintang) || fb.bintang;
                        fb.komentar = r.feedback.komentar || '';
                    }

                    toast('Terima kasih atas penilaian Anda!');
                } catch (err) {
                    toast(err.message || 'Koneksi bermasalah. Coba lagi.');
                } finally {
                    fb.sibuk = false;
                    gambarLacak();
                }
            }

            function kartuLacak(x) {
                const st = x.status;
                const tutup = '<button type="button" data-tutup aria-label="Tutup" class="w-8 h-8 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 shrink-0"><i class="fa-solid fa-xmark text-xs"></i></button>';
                const bungkus = (isi) => '<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-4" data-kode="' + x.kode + '">' + isi + '</div>';

                if (!st) {
                    return bungkus('<div class="text-xs text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memeriksa pesanan...</div>');
                }

                if (st.tahap === 'antri') {
                    return bungkus('<div class="flex items-start justify-between gap-2"><div><div class="text-sm font-black text-slate-900 dark:text-white"><i class="fa-solid fa-spinner fa-spin text-indigo-600 mr-2"></i>Memproses antrean</div>' +
                        '<div class="text-xs text-slate-500 mt-1">Pesanan ' + esc(st.nama) + ' (' + st.porsi + ' porsi) menunggu giliran' + (st.posisi > 1 ? ' · antrean ke-' + st.posisi : '') + '.</div></div></div>');
                }

                if (st.tahap === 'gagal') {
                    return bungkus('<div class="flex items-start justify-between gap-2"><div><div class="text-sm font-black text-rose-600"><i class="fa-solid fa-circle-exclamation mr-2"></i>Pesanan belum bisa diproses</div>' +
                        '<div class="text-xs text-slate-500 mt-1">' + esc(st.pesan) + '</div><div class="text-[11px] text-slate-400 mt-1">Silakan sesuaikan pesanan lalu kirim lagi.</div></div>' + tutup + '</div>');
                }

                const judul = {
                    menunggu: 'Pesanan diterima, menunggu dapur',
                    diproses: 'Pesanan sedang dimasak',
                    selesai: 'Pesanan Anda sudah siap!',
                    batal: 'Pesanan dibatalkan'
                }[st.tahap] || 'Pesanan';

                const warna = st.tahap === 'batal' ? 'text-rose-600' : (st.tahap === 'selesai' ? 'text-emerald-600' : 'text-slate-900 dark:text-white');
                const final = st.tahap === 'batal' || (st.tahap === 'selesai' && (st.dibayar || st.berhutang));

                const bayar = st.tahap === 'batal' ? '' : (st.dibayar
                    ? '<span class="inline-flex px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 text-[10px] font-bold">Sudah dibayar</span>'
                    : (st.berhutang
                        ? '<span class="inline-flex px-2 py-1 rounded-lg bg-violet-50 dark:bg-violet-950/30 text-violet-600 text-[10px] font-bold">Dicatat berhutang</span>'
                        : '<span class="inline-flex px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-600 text-[10px] font-bold">Belum dibayar: bayar di kasir</span>'));

                // 13-11-2026: status PER ITEM. Pelanggan melihat makanan / minuman mana yang masih menunggu, sedang dimasak,
                // dan sudah siap (seperti rincian kerja dapur), plus ringkasan "x dari n item siap".
                const chipItem = {
                    menunggu: ['Menunggu dapur', 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400', 'fa-regular fa-clock'],
                    diproses: ['Sedang dimasak', 'bg-amber-50 dark:bg-amber-950/30 text-amber-600', 'fa-solid fa-fire-burner'],
                    selesai: ['Siap', 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600', 'fa-solid fa-circle-check'],
                    batal: ['Dibatalkan', 'bg-rose-50 dark:bg-rose-950/30 text-rose-600', 'fa-solid fa-ban']
                };

                const item = (st.item || []).map((i) => {
                    const c = chipItem[i.status] || chipItem.menunggu;
                    const dikerjakan = i.status === 'diproses' ? ' text-slate-800 dark:text-slate-100 font-semibold' : '';

                    return '<li class="flex items-center justify-between gap-2 py-1">' +
                        '<span class="min-w-0 truncate' + dikerjakan + '">' + i.jumlah + '× ' + esc(i.nama) +
                        (i.catatan ? ' <span class="text-amber-600">(' + esc(i.catatan) + ')</span>' : '') +
                        (i.tambahan ? ' <span class="text-[9px] font-black text-indigo-600">TAMBAHAN</span>' : '') + '</span>' +
                        '<span class="shrink-0 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold ' + c[1] + '"><i class="' + c[2] + ' text-[9px]"></i>' + c[0] + '</span></li>';
                }).join('');

                const hi = st.hitung_item || {};
                const jumlahItem = (st.item || []).filter((i) => i.status !== 'batal').length;
                const sedang = (st.item || []).filter((i) => i.status === 'diproses').map((i) => i.jumlah + '× ' + esc(i.nama));
                let kemajuan = '';

                if (st.tahap !== 'batal' && jumlahItem > 0) {
                    const siap = Number(hi.selesai) || 0;
                    const persen = Math.round((siap / jumlahItem) * 100);

                    kemajuan = '<div class="mt-3"><div class="flex items-center justify-between text-[10px] font-bold text-slate-400 mb-1">' +
                        '<span>' + siap + ' dari ' + jumlahItem + ' item siap</span><span>' + persen + '%</span></div>' +
                        '<div class="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden"><div class="h-full rounded-full bg-emerald-500 transition-all" style="width:' + persen + '%"></div></div>' +
                        (sedang.length && st.tahap !== 'selesai'
                            ? '<div class="text-[11px] text-amber-600 mt-1.5"><i class="fa-solid fa-fire-burner mr-1"></i>Sedang dimasak: ' + sedang.join(', ') + '</div>'
                            : '') + '</div>';
                }

                return bungkus(
                    '<div class="flex items-start justify-between gap-2"><div class="min-w-0"><div class="text-[11px] font-bold text-slate-400">Antrean #' + st.antrian + ' · ' + esc(st.nama) + '</div>' +
                    '<div class="text-sm font-black mt-0.5 ' + warna + '">' + judul + '</div></div>' + (final ? tutup : '') + '</div>' +
                    (st.tahap === 'batal' ? '' : langkahHtml(st.tahap)) +
                    kemajuan +
                    '<div class="flex items-center justify-between gap-2 mt-3">' + bayar + '<span class="text-sm font-black text-indigo-600 dark:text-indigo-300">' + formatRupiah(st.total) + '</span></div>' +
                    '<ul class="mt-2 text-[11px] text-slate-500 dark:text-slate-400 divide-y divide-slate-100 dark:divide-slate-800">' + item + '</ul>' +
                    (st.struk ? strukHtml(st.struk) : '') +
                    (st.tahap === 'selesai' && (st.dibayar || st.feedback) ? feedbackHtml(x) : '') +
                    (st.tahap === 'selesai' && !st.dibayar && !st.feedback ? '<div class="mt-3 text-[11px] text-slate-400 leading-relaxed"><i class="fa-regular fa-star mr-1"></i>' + (st.berhutang ? 'Pesanan ini dicatat berhutang di kasir.' : 'Penilaian dibuka setelah pesanan dibayar di kasir.') + '</div>' : '')
                );
            }

            function gambarLacak() {
                const el = $('panelLacak');
                el.classList.toggle('hidden', lacak.length === 0);
                el.innerHTML = lacak.length
                    ? '<div class="text-xs font-black text-slate-800 dark:text-white px-1">Pesanan Saya</div>' + lacak.map(kartuLacak).join('')
                    : '';
            }

            $('panelLacak').addEventListener('click', (e) => {
                const kartu = e.target.closest('[data-kode]');

                if (!kartu) return;

                const x = lacak.find((y) => y.kode === kartu.dataset.kode);

                if (!x) return;

                const bintang = e.target.closest('[data-bintang]');

                if (bintang && x.fb && !x.fb.sibuk) {
                    x.fb.bintang = Number(bintang.dataset.bintang);
                    segarkanFormFeedback(kartu, x);
                    return;
                }

                if (e.target.closest('[data-fb-kirim]')) {
                    kirimFeedback(kartu, x);
                    return;
                }

                if (e.target.closest('[data-fb-lewati]')) {
                    x.fb = x.fb || { bintang: 0, komentar: '', sibuk: false, terkirim: false };
                    x.fb.lewat = true;
                    simpanLokal();
                    gambarLacak();
                    return;
                }

                if (e.target.closest('[data-unduh]') && x.status && x.status.struk) {
                    RinfisStruk.unduhPNG(x.status.struk);
                    return;
                }

                if (e.target.closest('[data-tutup]')) {
                    lacak = lacak.filter((y) => y.kode !== x.kode);
                    simpanLokal();
                    gambarLacak();
                }
            });

            // Isi komentar disimpan terus ke x.fb; kartu bisa digambar ulang (status berubah) tanpa menghapus ketikan.
            $('panelLacak').addEventListener('input', (e) => {
                const kolom = e.target.closest('[data-fb-komentar]');

                if (!kolom) return;

                const kartu = kolom.closest('[data-kode]');
                const x = kartu ? lacak.find((y) => y.kode === kartu.dataset.kode) : null;

                if (x && x.fb) x.fb.komentar = kolom.value;
            });

            function masihAktif(x) {
                const t = x.status && x.status.tahap;
                return !t || t === 'antri' || t === 'menunggu' || t === 'diproses' || (t === 'selesai' && !x.status.dibayar && !x.status.berhutang);
            }

            async function periksaLacak() {
                if (bertanyaLacak || document.hidden || !lacak.length) return;
                bertanyaLacak = true;

                try {
                    let berubah = false;

                    for (const x of lacak.slice()) {
                        if (x.status && !masihAktif(x)) continue;

                        const r = await panggil('status', { kode: x.kode, tanda: x.tanda || '' });

                        if (!r.ok) {
                            // Kode tidak dikenal lagi (mis. data dibersihkan): berhenti melacak.
                            lacak = lacak.filter((y) => y.kode !== x.kode);
                            berubah = true;
                            continue;
                        }

                        if (!r.berubah) continue;

                        const lama = x.status;
                        x.tanda = r.tanda;
                        x.status = r.status;
                        berubah = true;

                        if (lama && lama.tahap !== r.status.tahap && r.status.tahap !== 'antri') {
                            toast({ menunggu: 'Pesanan diterima dapur.', diproses: 'Pesanan Anda sedang dimasak.', selesai: 'Pesanan Anda sudah siap!', batal: 'Pesanan dibatalkan.' }[r.status.tahap] || 'Status pesanan diperbarui.');
                        } else if (lama && !lama.dibayar && r.status.dibayar) {
                            toast('Pembayaran diterima. Struk digital siap diunduh.');
                        }
                    }

                    if (berubah) {
                        simpanLokal();
                        gambarLacak();
                    }
                } catch (e) { /* koneksi putus sebentar */ } finally {
                    bertanyaLacak = false;
                }
            }

            /* ---------- Kirim pesanan ---------- */
            function setKirim(sibuk) {
                sedangKirim = sibuk;
                $('tombolKirim').disabled = sibuk;
                $('teksKirim').textContent = sibuk ? 'Mengirim...' : 'Kirim Pesanan';
                $('overlayAntri').classList.toggle('hidden', !sibuk);
            }

            async function kirimPesanan() {
                if (sedangKirim) return;

                const daftar = keranjang.daftar();

                if (!daftar.length) {
                    toast('Pilih menu dulu sebelum mengirim pesanan.');
                    return;
                }

                const nama = $('namaPelanggan').value.trim();

                if (!nama) {
                    toast('Isi nama Anda dulu supaya kasir bisa memanggil.');
                    $('namaPelanggan').focus();
                    return;
                }

                setKirim(true);

                try {
                    const r = await panggil('kirim', {
                        toko_id: CFG.tokoId,
                        meja_id: CFG.mejaId || 0,
                        nama: nama,
                        telepon: $('nomorTelepon').value.trim(),
                        website: $('websiteJebakan').value,
                        items: JSON.stringify(daftar.map((x) => ({ produk_id: x.produk_id, jumlah: x.jumlah, catatan_item: x.catatan_item || '' })))
                    }, true);

                    if (!r.ok) {
                        toast(r.pesan || 'Pesanan gagal dikirim.');
                        tandaStok = '';
                        periksaStok();
                        return;
                    }

                    lacak.unshift({ kode: r.kode, t: Date.now(), tanda: '', status: r.status });
                    lacak = lacak.slice(0, MAKS_LACAK);
                    simpanLokal();

                    keranjang.kosongkan();
                    render();
                    tutupPanel();
                    gambarLacak();
                    toast('Pesanan terkirim. Pantau statusnya di bagian atas halaman.');
                    window.scrollTo({ top: 0, behavior: 'smooth' });

                    tandaStok = '';
                    periksaStok();
                    periksaLacak();
                } catch (e) {
                    toast(e.message || 'Pesanan gagal dikirim.');
                } finally {
                    setKirim(false);
                }
            }

            $('tombolKirim').addEventListener('click', kirimPesanan);

            /* ---------- Mulai ---------- */
            lacak = bacaLokal()
                .filter((x) => x && /^[a-f0-9]{32}$/.test(x.kode) && Date.now() - Number(x.t || 0) < UMUR_MAKS_MS)
                .slice(0, MAKS_LACAK)
                .map((x) => {
                    const item = { kode: x.kode, t: Number(x.t), tanda: '', status: null };

                    // "Tidak ada rating" dipilih sebelumnya di perangkat ini: formulir tidak ditawarkan lagi.
                    if (x.lewat) item.fb = { bintang: 0, komentar: '', sibuk: false, terkirim: false, lewat: true };

                    return item;
                });

            simpanLokal();
            gambarLacak();
            periksaLacak();
            periksaStok();

            setInterval(periksaLacak, 3500);
            setInterval(periksaStok, 8000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    tandaStok = '';
                    periksaStok();
                    periksaLacak();
                }
            });
        }

        render();
        saring();
    }

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', mulai);
        } else {
            mulai();
        }
    }
})(typeof window !== 'undefined' ? window : globalThis);
