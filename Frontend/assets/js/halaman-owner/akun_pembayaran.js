/*
| assets/js/halaman-owner/akun_pembayaran.js
| Logika halaman Keuangan > Akun Pembayaran (pages/halaman-owner/halaman-toko/keuangan/akun_pembayaran.php).
|
| Data dari halaman:
|   window.AKUN_DATA  { id: {id, nama, jenis, nomor, pemilik, saldo, utama, qris(url atau '')} }
|   window.AKUN_CFG   { jumlahAkun, maksByte }
|
| Semua perubahan data dikirim lewat form ke process/keuangan/akun_pembayaran_process.php;
| berkas ini hanya mengatur tampilan (modal, pratinjau foto, validasi awal di browser).
| Aturan yang sebenarnya ditegakkan di server (AkunPembayaranService, FotoQrisService).
*/
(function () {
    'use strict';

    const DATA = window.AKUN_DATA || {};
    const CFG = window.AKUN_CFG || { jumlahAkun: 0, maksByte: 2097152 };
    const TIPE_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

    /** Modal yang tidak boleh tertutup karena klik di luar kotak / tombol Esc (berisi isian form). */
    const MODAL_FORM = 'modal-akun';
    const SEMUA_MODAL = ['modal-akun', 'modal-hapus-akun', 'modal-qris'];

    let urlPratinjau = null;

    function el(id) {
        return document.getElementById(id);
    }

    function ukuranTeks(byte) {
        return byte >= 1048576
            ? (byte / 1048576).toFixed(1) + ' MB'
            : Math.max(1, Math.round(byte / 1024)) + ' KB';
    }

    /* ------------------------------------------------------------------
     | Buka / tutup modal
     ------------------------------------------------------------------ */
    window.akunBukaModal = function (id) {
        const modal = el(id);
        const box = el(id + '-box');

        if (!modal || !box) {
            return;
        }

        modal.classList.remove('opacity-0', 'pointer-events-none');
        box.classList.remove('scale-95');
        box.classList.add('scale-100');
    };

    window.akunTutupModal = function (id) {
        const modal = el(id);
        const box = el(id + '-box');

        if (!modal || !box) {
            return;
        }

        if (id === 'modal-qris' && document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen();
        }

        if (id === MODAL_FORM) {
            window.akunBatalFoto();
        }

        modal.classList.add('opacity-0', 'pointer-events-none');
        box.classList.remove('scale-100');
        box.classList.add('scale-95');
    };

    /* ------------------------------------------------------------------
     | Form tambah / ubah
     ------------------------------------------------------------------ */
    function aturUtama(centang, kunci, info) {
        const cek = el('akun-utama');
        const teks = el('akun-utama-info');

        cek.checked = centang;
        cek.disabled = kunci;
        teks.textContent = info || '';
        teks.classList.toggle('hidden', !info);
    }

    function isiFotoSekarang(url) {
        const blok = el('akun-qris-sekarang');

        el('akun-hapus-qris').checked = false;

        if (url) {
            el('akun-qris-sekarang-img').src = url;
            blok.classList.remove('hidden');
        } else {
            el('akun-qris-sekarang-img').removeAttribute('src');
            blok.classList.add('hidden');
        }
    }

    /** Sesuaikan isian dengan jenis akun: tunai tidak punya nomor rekening maupun QRIS. */
    window.akunGantiJenis = function () {
        const jenis = el('akun-jenis').value;
        const tunai = jenis === 'tunai';
        const nomor = el('akun-nomor');
        const label = el('akun-label-nomor');

        el('akun-grup-nomor').classList.toggle('hidden', tunai);
        el('akun-grup-qris').classList.toggle('hidden', tunai);

        if (tunai) {
            nomor.value = '';
            window.akunBatalFoto();
        }

        if (jenis === 'e-wallet') {
            label.firstChild.nodeValue = 'Nomor HP / ID Akun ';
            nomor.placeholder = 'Contoh: 081234567890';
        } else {
            label.firstChild.nodeValue = 'Nomor Rekening ';
            nomor.placeholder = 'Contoh: 1234567890';
        }
    };

    window.akunBukaTambah = function () {
        el('form-akun').reset();
        el('akun-aksi').value = 'tambah';
        el('akun-id').value = '';
        el('modal-akun-judul').textContent = 'Tambah Akun Pembayaran';
        el('akun-label-saldo').textContent = 'Saldo Awal (Rp)';
        el('akun-jenis').value = 'bank';
        el('akun-saldo').value = 0;

        window.akunBatalFoto();
        isiFotoSekarang('');

        const pertama = Number(CFG.jumlahAkun) === 0;
        aturUtama(pertama, pertama, pertama ? 'Akun pertama otomatis menjadi akun utama.' : '');

        window.akunGantiJenis();
        window.akunBukaModal('modal-akun');
        el('akun-nama').focus();
    };

    window.akunBukaUbah = function (id, fokusQris) {
        const akun = DATA[id];

        if (!akun) {
            return;
        }

        el('form-akun').reset();
        el('akun-aksi').value = 'ubah';
        el('akun-id').value = akun.id;
        el('modal-akun-judul').textContent = 'Edit Akun Pembayaran';
        el('akun-label-saldo').textContent = 'Saldo (Rp)';
        el('akun-jenis').value = akun.jenis;
        el('akun-nama').value = akun.nama;
        el('akun-nomor').value = akun.nomor;
        el('akun-pemilik').value = akun.pemilik;
        el('akun-saldo').value = akun.saldo;

        window.akunBatalFoto();
        isiFotoSekarang(akun.qris);

        aturUtama(
            akun.utama,
            akun.utama,
            akun.utama ? 'Akun ini sudah menjadi akun utama. Untuk memindahkannya, jadikan akun lain sebagai utama.' : ''
        );

        window.akunGantiJenis();
        window.akunBukaModal('modal-akun');

        if (fokusQris) {
            setTimeout(function () {
                el('akun-grup-qris').scrollIntoView({ block: 'center', behavior: 'smooth' });
            }, 120);
        } else {
            el('akun-nama').focus();
        }
    };

    /* ------------------------------------------------------------------
     | Foto QRIS: pilih, pratinjau, batal
     ------------------------------------------------------------------ */
    function tampilGalat(pesan) {
        const p = el('akun-qris-galat');

        p.textContent = pesan || '';
        p.classList.toggle('hidden', !pesan);
    }

    window.akunPilihFoto = function (input) {
        tampilGalat('');

        const berkas = input.files && input.files[0];

        if (!berkas) {
            window.akunBatalFoto();

            return;
        }

        const tipeOk = TIPE_FOTO.indexOf(berkas.type) !== -1
            || (!berkas.type && /\.(jpe?g|png|webp)$/i.test(berkas.name));

        if (!tipeOk) {
            window.akunBatalFoto();
            tampilGalat('Format tidak didukung. Gunakan JPG, PNG, atau WebP.');

            return;
        }

        if (berkas.size > CFG.maksByte) {
            window.akunBatalFoto();
            tampilGalat('Ukuran foto ' + ukuranTeks(berkas.size) + ' melebihi batas 2 MB. Pilih foto yang lebih kecil.');

            return;
        }

        if (urlPratinjau) {
            URL.revokeObjectURL(urlPratinjau);
        }

        urlPratinjau = URL.createObjectURL(berkas);

        el('akun-qris-baru-img').src = urlPratinjau;
        el('akun-qris-baru-nama').textContent = berkas.name + ' \u00b7 ' + ukuranTeks(berkas.size);
        el('akun-qris-baru').classList.remove('hidden');
        el('akun-dropzone-teks').textContent = 'Ganti foto';

        // Foto baru menggantikan yang lama, jadi "hapus foto" tidak relevan lagi.
        el('akun-hapus-qris').checked = false;
    };

    window.akunBatalFoto = function () {
        const input = el('akun-foto-qris');

        if (input) {
            input.value = '';
        }

        if (urlPratinjau) {
            URL.revokeObjectURL(urlPratinjau);
            urlPratinjau = null;
        }

        if (el('akun-qris-baru')) {
            el('akun-qris-baru').classList.add('hidden');
            el('akun-qris-baru-img').removeAttribute('src');
            el('akun-dropzone-teks').textContent = 'Pilih foto QRIS';
        }

        tampilGalat('');
    };

    /* ------------------------------------------------------------------
     | Tampilan QRIS untuk pelanggan
     ------------------------------------------------------------------ */
    window.akunTampilQris = function (id) {
        const akun = DATA[id];

        if (!akun || !akun.qris) {
            return;
        }

        el('qris-judul').textContent = akun.nama;
        el('qris-pemilik').textContent = akun.pemilik ? 'a.n. ' + akun.pemilik : '';
        el('qris-gambar').src = akun.qris;

        window.akunBukaModal('modal-qris');
    };

    window.akunQrisLayarPenuh = function () {
        if (document.fullscreenElement) {
            document.exitFullscreen();

            return;
        }

        const box = el('modal-qris-box');

        if (box && box.requestFullscreen) {
            box.requestFullscreen().catch(function () { /* ditolak browser: abaikan */ });
        }
    };

    /* ------------------------------------------------------------------
     | Hapus dan jadikan utama
     ------------------------------------------------------------------ */
    window.akunKonfirmasiHapus = function (id) {
        const akun = DATA[id];

        if (!akun) {
            return;
        }

        el('hapus-akun-id').value = akun.id;
        el('hapus-akun-nama').textContent = akun.nama;

        window.akunBukaModal('modal-hapus-akun');
    };

    window.akunJadikanUtama = function (id) {
        if (!DATA[id]) {
            return;
        }

        el('utama-akun-id').value = id;
        el('form-utama').submit();
    };

    /* ------------------------------------------------------------------
     | Pemasangan
     ------------------------------------------------------------------ */
    document.addEventListener('DOMContentLoaded', function () {
        const form = el('form-akun');
        const tombol = el('akun-simpan');

        if (form && tombol) {
            form.addEventListener('submit', function (event) {
                const berkas = el('akun-foto-qris').files[0];

                if (berkas && berkas.size > CFG.maksByte) {
                    event.preventDefault();
                    tampilGalat('Ukuran foto melebihi batas 2 MB.');

                    return;
                }

                // Cegah kirim ganda (unggahan foto bisa memakan waktu).
                tombol.disabled = true;
                tombol.textContent = 'Menyimpan...';
            });

            // Kembali lewat tombol "back" browser: aktifkan lagi tombolnya.
            window.addEventListener('pageshow', function () {
                tombol.disabled = false;
                tombol.textContent = 'Simpan Akun';
            });
        }

        // Klik di luar kotak menutup modal, kecuali modal berisi isian form.
        SEMUA_MODAL.forEach(function (id) {
            const modal = el(id);

            if (modal && id !== MODAL_FORM) {
                modal.addEventListener('mousedown', function (event) {
                    if (event.target === modal) {
                        window.akunTutupModal(id);
                    }
                });
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                SEMUA_MODAL.forEach(function (id) {
                    if (id !== MODAL_FORM) {
                        window.akunTutupModal(id);
                    }
                });
            }
        });

        // Layar penuh tidak tersedia di semua browser (mis. iPhone): sembunyikan tombolnya.
        const layarPenuh = el('qris-layar-penuh');

        if (layarPenuh && !document.documentElement.requestFullscreen) {
            layarPenuh.classList.add('hidden');
        }
    });
})();
