/* assets/js/halaman-owner/bahan_baku_resep.js
 * Modal Tambah / Edit Bahan Baku (resep opsional) di halaman Bahan Baku.
 * Data: <script type="application/json" id="bb-data"> { komponen_opsi, items }
 * Kolom form resep dibaca ResepService::siapkanBaris: punya_resep, hasil_per_produksi,
 * resep_bahan_id[], resep_jumlah[], resep_satuan[] (satu per baris, urutan sama).
 */

(function () {
    'use strict';

    var dataEl = document.getElementById('bb-data');
    var DATA = { komponen_opsi: [], items: {} };

    try {
        if (dataEl) {
            DATA = JSON.parse(dataEl.textContent);
        }
    } catch (err) {
        console.error('Data bahan baku tidak terbaca:', err);
    }

    var INPUT_CLS =
        'w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs dark:text-white focus:ring-2 focus:ring-indigo-500 outline-none';

    function $(id) {
        return document.getElementById(id);
    }

    function esc(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function fmt(n) {
        var num = Number(n) || 0;
        return String(parseFloat(num.toFixed(2)));
    }

    /* ------------------------------------------------------------
     * Baris resep
     * ---------------------------------------------------------- */

    var idSedangDiedit = 0;

    function opsiKomponenHtml(terpilih) {
        var html = '<option value="">-- Pilih Bahan --</option>';

        DATA.komponen_opsi.forEach(function (o) {
            if (idSedangDiedit && Number(o.id) === Number(idSedangDiedit)) {
                return; // tidak boleh memakai dirinya sendiri
            }

            var label = o.nama + ' (' + o.satuan + ')' + (o.punya_resep ? ' · beresep' : '');

            html +=
                '<option value="' + esc(o.id) + '" data-satuan="' + esc(o.satuan) + '"' +
                (String(o.id) === String(terpilih) ? ' selected' : '') +
                '>' + esc(label) + '</option>';
        });

        return html;
    }

    function satuanBaris(baris) {
        var select = baris.querySelector('select');
        var opt = select.options[select.selectedIndex];
        var satuan = opt && opt.dataset.satuan ? opt.dataset.satuan : '';

        baris.querySelector('.rb-satuan').textContent = satuan;
        baris.querySelector('input[name="resep_satuan[]"]').value = satuan;
    }

    function tambahBarisResep(terpilih, jumlah) {
        var container = $('bb-resep-container');
        var baris = document.createElement('div');

        baris.className = 'rb-baris flex items-center gap-2';
        baris.innerHTML =
            '<select name="resep_bahan_id[]" class="flex-1 min-w-0 ' + INPUT_CLS + '">' +
                opsiKomponenHtml(terpilih || '') +
            '</select>' +
            '<input type="number" name="resep_jumlah[]" min="0.01" step="0.01" placeholder="Jumlah" class="w-24 ' + INPUT_CLS + '" value="' + esc(jumlah || '') + '">' +
            '<input type="hidden" name="resep_satuan[]" value="">' +
            '<span class="rb-satuan w-12 text-[11px] font-semibold text-slate-500 shrink-0"></span>' +
            '<button type="button" class="rb-hapus p-2 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-xl transition" title="Hapus bahan">' +
                '<i class="fa-solid fa-trash text-xs"></i>' +
            '</button>';

        baris.querySelector('select').addEventListener('change', function () {
            satuanBaris(baris);
        });

        baris.querySelector('.rb-hapus').addEventListener('click', function () {
            if (container.querySelectorAll('.rb-baris').length > 1) {
                baris.remove();
            } else {
                baris.querySelector('select').value = '';
                baris.querySelector('input[name="resep_jumlah[]"]').value = '';
                satuanBaris(baris);
            }
        });

        container.appendChild(baris);
        satuanBaris(baris);

        return baris;
    }

    function perbaruiSatuanHasil() {
        var satuan = $('bb-satuan').value.trim();
        $('bb-hasil-satuan').textContent = satuan || 'satuan';
    }

    function toggleResepBahan() {
        var aktif = $('bb-punya-resep').checked;

        $('bb-resep-wrap').classList.toggle('hidden', !aktif);

        if (aktif && !$('bb-resep-container').querySelector('.rb-baris')) {
            tambahBarisResep();
        }

        perbaruiSatuanHasil();
    }

    /* ------------------------------------------------------------
     * Modal tambah / edit
     * ---------------------------------------------------------- */

    function ringkasanHtml(item) {
        var o = item.oto;

        if (!o) {
            return '';
        }

        var baris = [
            'Stok siap: <b>' + fmt(o.stok_siap) + '</b> ' + esc(item.satuan),
            'Bisa dibuat dari komponen sekarang: <b>' + fmt(o.jumlah_kapasitas) + '</b> ' + esc(item.satuan) +
                ' (' + o.batch_kapasitas + ' batch)',
            'Tersedia total: <b>' + fmt(o.tersedia) + '</b> ' + esc(item.satuan)
        ];

        if (o.pembatas && o.batch_kapasitas === 0) {
            baris.push('Dibatasi oleh komponen: <b>' + esc(o.pembatas) + '</b>');
        }

        return baris.map(function (b) {
            return '<p>' + b + '</p>';
        }).join('');
    }

    function bukaModalBahan(id) {
        var form = $('form-bahan');
        var item = id ? DATA.items[id] : null;

        form.reset();
        $('bb-resep-container').innerHTML = '';
        idSedangDiedit = item ? Number(item.id) : 0;

        $('bb-aksi').value = item ? 'edit' : 'tambah';
        $('bb-id').value = item ? item.id : 0;
        $('bb-judul').textContent = item ? 'Edit Bahan Baku' : 'Tambah Bahan Baku';
        $('bb-stok-label').textContent = item ? 'Stok Siap' : 'Stok Awal';
        $('bb-stok-catatan').classList.toggle('hidden', !item);

        var info = $('bb-info');
        info.classList.add('hidden');

        if (item) {
            $('bb-nama').value = item.nama;
            $('bb-satuan').value = item.satuan;
            $('bb-stok').value = fmt(item.stok);

            // Satuan terkunci selama bahan ini punya resep (BahanBakuService::edit menolak perubahannya)
            $('bb-satuan').readOnly = !!item.punya_resep;
            $('bb-satuan-catatan').classList.toggle('hidden', !item.punya_resep);

            $('bb-punya-resep').checked = !!item.punya_resep;

            if (item.punya_resep) {
                $('bb-hasil').value = fmt(item.hasil);

                item.komponen.forEach(function (k) {
                    tambahBarisResep(k.id, fmt(k.jumlah));
                });

                $('bb-info-isi').innerHTML = ringkasanHtml(item);
                info.classList.remove('hidden');
            }
        } else {
            $('bb-satuan').readOnly = false;
            $('bb-satuan-catatan').classList.add('hidden');
        }

        toggleResepBahan();
        $('modal-bahan').classList.remove('hidden');

        setTimeout(function () {
            $('bb-nama').focus();
        }, 50);
    }

    function tutupModalBahan() {
        $('modal-bahan').classList.add('hidden');
    }

    /* Periksa sebelum kirim: peringatan cepat di browser. Aturan sebenarnya dijaga server (ResepService). */
    function periksaFormBahan(e) {
        if (!$('bb-punya-resep').checked) {
            return true;
        }

        var hasil = parseFloat($('bb-hasil').value);
        var terpakai = {};
        var adaIsi = false;
        var pesan = '';

        if (!(hasil > 0)) {
            pesan = 'Isi hasil per 1 batch (lebih dari 0).';
        }

        document.querySelectorAll('#bb-resep-container .rb-baris').forEach(function (baris) {
            var bahan = baris.querySelector('select').value;
            var jumlah = parseFloat(baris.querySelector('input[name="resep_jumlah[]"]').value);

            if (!bahan && !(jumlah > 0)) {
                return; // baris kosong diabaikan server
            }

            adaIsi = true;

            if (!bahan || !(jumlah > 0)) {
                pesan = pesan || 'Lengkapi bahan dan jumlah pada setiap baris resep.';
            } else if (terpakai[bahan]) {
                pesan = pesan || 'Satu bahan hanya boleh muncul sekali dalam resep.';
            }

            terpakai[bahan] = true;
        });

        if (!pesan && !adaIsi) {
            pesan = 'Resep minimal memiliki satu bahan. Kosongkan centang "punya resep" bila tidak diperlukan.';
        }

        if (pesan) {
            alert(pesan);
            e.preventDefault();
            return false;
        }

        return true;
    }

    /* ------------------------------------------------------------
     * Bahan baru cepat (tanpa pindah halaman)
     * ---------------------------------------------------------- */

    function bukaModalBahanBaru() {
        $('form-bahan-baru').reset();
        $('modal-bahan-baru').classList.remove('hidden');

        setTimeout(function () {
            $('bbb-nama').focus();
        }, 50);
    }

    function tutupModalBahanBaru() {
        $('modal-bahan-baru').classList.add('hidden');
    }

    function submitBahanBaru(e) {
        e.preventDefault();

        var form = $('form-bahan-baru');
        var tombol = $('bbb-submit');

        tombol.disabled = true;

        fetch('../../../../process/produk-inventaris/bahan_baku_process.php', {
            method: 'POST',
            body: new FormData(form)
        })
            .then(function (res) {
                return res.text();
            })
            .then(function (teks) {
                var data;

                try {
                    data = JSON.parse(teks);
                } catch (err) {
                    throw new Error('Respons server tidak valid.');
                }

                if (data.status !== 'success') {
                    throw new Error(data.message || 'Gagal menambahkan bahan baku.');
                }

                var item = data.data;

                DATA.komponen_opsi.push({
                    id: item.id,
                    nama: item.nama_item,
                    satuan: item.satuan,
                    punya_resep: false
                });

                // Tambahkan ke semua dropdown bahan di form resep
                document
                    .querySelectorAll('#bb-resep-container select')
                    .forEach(function (sel) {
                        var opt = document.createElement('option');
                        opt.value = item.id;
                        opt.dataset.satuan = item.satuan;
                        opt.textContent = item.nama_item + ' (' + item.satuan + ')';
                        sel.appendChild(opt);
                    });

                // Pakai di baris kosong pertama, atau baris baru
                var container = $('bb-resep-container');
                var target = Array.prototype.find.call(
                    container.querySelectorAll('.rb-baris'),
                    function (row) {
                        return !row.querySelector('select').value;
                    }
                );

                if (!target) {
                    target = tambahBarisResep();
                }

                var select = target.querySelector('select');
                select.value = String(item.id);
                select.dispatchEvent(new Event('change'));
                target.querySelector('input[name="resep_jumlah[]"]').focus();

                tutupModalBahanBaru();
            })
            .catch(function (err) {
                alert(err.message || 'Gagal menambahkan bahan baku.');
            })
            .then(function () {
                tombol.disabled = false;
            });
    }

    /* ------------------------------------------------------------
     * Event
     * ---------------------------------------------------------- */

    document.addEventListener('DOMContentLoaded', function () {
        var satuan = $('bb-satuan');

        if (satuan) {
            satuan.addEventListener('input', function () {
                perbaruiSatuanHasil();
            });
        }

        ['modal-bahan', 'modal-bahan-baru'].forEach(function (id) {
            var modal = $(id);

            if (!modal) {
                return;
            }

            modal.addEventListener('mousedown', function (e) {
                if (e.target === modal) {
                    modal.classList.add('hidden');
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') {
                return;
            }

            // Modal paling atas ditutup lebih dulu
            if (!$('modal-bahan-baru').classList.contains('hidden')) {
                tutupModalBahanBaru();
            } else if (!$('modal-bahan').classList.contains('hidden')) {
                tutupModalBahan();
            }
        });
    });

    window.bukaModalBahan = bukaModalBahan;
    window.tutupModalBahan = tutupModalBahan;
    window.tambahBarisResep = tambahBarisResep;
    window.toggleResepBahan = toggleResepBahan;
    window.periksaFormBahan = periksaFormBahan;
    window.bukaModalBahanBaru = bukaModalBahanBaru;
    window.tutupModalBahanBaru = tutupModalBahanBaru;
    window.submitBahanBaru = submitBahanBaru;
})();
