<?php
header('Content-Type: application/javascript; charset=UTF-8');
?>

let currentFilter = 'semua';

const SATUAN_KONVERSI = {
gram: 'Gram',
kg: 'Kilogram',
ml: 'Mililiter',
liter: 'Liter',
pcs: 'Pcs',
butir: 'Butir',
buah: 'Buah',
lembar: 'Lembar',
batang: 'Batang',
ikat: 'Ikat',
potong: 'Potong',
iris: 'Iris',
sendok_teh: 'Sendok Teh',
sendok_makan: 'Sendok Makan',
sendok_nasi: 'Sendok Nasi',
sendok_sayur: 'Sendok Sayur',
gelas: 'Gelas',
cangkir: 'Cangkir',
pinch: 'Sejumput'
};

function escapeHtml(value) {
const div = document.createElement('div');
div.textContent = value ?? '';
return div.innerHTML;
}

function formatJumlahJS(value) {
const number = Number(value);


if (!Number.isFinite(number)) {
    return '';
}

return number
    .toFixed(4)
    .replace(/\.?0+$/, '');


}

function labelSatuan(satuan) {
return SATUAN_KONVERSI[satuan] || satuan || '';
}

let currentKonversiRow = null;

function getElement(id) {
return document.getElementById(id);
}

function getBahanOption(select) {
if (!select) {
return null;
}


return select.options[select.selectedIndex] || null;


}

function getSatuanBahan(select) {
const option = getBahanOption(select);


if (!option) {
    return '';
}

return (
    option.dataset.satuanStok ||
    option.dataset.satuan ||
    ''
);


}

function getKonversiBahan(select) {
const option = getBahanOption(select);


if (!option) {
    return [];
}

const raw = option.dataset.konversi || '[]';

try {
    const data = JSON.parse(raw);

    return Array.isArray(data)
        ? data
        : [];
} catch (error) {
    return [];
}


}

function updateSatuanDasarRow(row) {
if (!row) {
return;
}


const select = row.querySelector(
    '.select-bahan-mentah'
);

const satuanInput = row.querySelector(
    '.resep-satuan-dasar'
);

if (!select || !satuanInput) {
    return;
}

satuanInput.value =
    getSatuanBahan(select);


}

function populateKonversiOptions(
row,
selectedUnit = ''
) {
if (!row) {
return;
}


const bahan = row.querySelector(
    '.select-bahan-mentah'
);

const satuan = row.querySelector(
    '.resep-konversi-satuan'
);

if (!bahan || !satuan) {
    return;
}

const list = getKonversiBahan(bahan);

const current =
    selectedUnit ||
    satuan.dataset.selected ||
    '';

satuan.innerHTML = `
    <option value="">
        -- Pilih Satuan --
    </option>
`;

if (!list.length) {
    // Bahan ini belum punya konversi: jangan tampilkan satuan lain.
    satuan.innerHTML = `
        <option value="">
            Belum ada konversi untuk bahan ini
        </option>
    `;

    satuan.dataset.selected = '';

    return;
}

list.forEach(item => {
    if (!item) {
        return;
    }

    const option =
        document.createElement('option');

    option.value =
        item.satuan_tujuan || '';

    option.textContent =
        labelSatuan(
            item.satuan_tujuan
        );

    option.dataset.konversiId =
        item.id || '';

    option.dataset.jumlahAsal =
        item.jumlah_asal || '';

    option.dataset.jumlahTujuan =
        item.jumlah_tujuan || '';

    option.dataset.satuanAsal =
        item.satuan_asal || '';

    if (
        option.value === current
    ) {
        option.selected = true;
    }

    satuan.appendChild(option);
});

satuan.dataset.selected = current;


}

function resetKonversiRow(row) {
if (!row) {
return;
}


const hidden = row.querySelector(
    '.resep-konversi-hidden'
);

const check = row.querySelector(
    '.resep-konversi-check'
);

const area = row.querySelector(
    '.resep-konversi-area'
);

const jumlahKonversi =
    row.querySelector(
        '.resep-konversi-jumlah'
    );

const satuanKonversi =
    row.querySelector(
        '.resep-konversi-satuan'
    );

const jumlahDasar =
    row.querySelector(
        '.resep-jumlah-dasar'
    );

if (hidden) {
    hidden.value = '0';
}

if (check) {
    check.checked = false;
}

if (area) {
    area.classList.add('hidden');
}

if (jumlahKonversi) {
    jumlahKonversi.value = '';
}

if (satuanKonversi) {
    satuanKonversi.value = '';
    satuanKonversi.dataset.selected = '';
}

if (jumlahDasar) {
    jumlahDasar.readOnly = false;

    jumlahDasar.classList.remove(
        'bg-slate-100',
        'dark:bg-slate-700',
        'cursor-not-allowed'
    );

    jumlahDasar.classList.add(
        'bg-white'
    );
}


}

function handleBahanChange(select) {
if (!select) {
return;
}


const row = select.closest(
    '.resep-row, .edit-resep-row'
);

if (!row) {
    return;
}

updateSatuanDasarRow(row);

populateKonversiOptions(row);

resetKonversiRow(row);


}

function toggleKonversiRow(check) {
if (!check) {
return;
}


const row = check.closest(
    '.resep-row, .edit-resep-row'
);

if (!row) {
    return;
}

const hidden = row.querySelector(
    '.resep-konversi-hidden'
);

const area = row.querySelector(
    '.resep-konversi-area'
);

const jumlahDasar =
    row.querySelector(
        '.resep-jumlah-dasar'
    );

if (check.checked) {
    if (hidden) {
        hidden.value = '1';
    }

    if (area) {
        area.classList.remove('hidden');
    }

    if (jumlahDasar) {
        jumlahDasar.readOnly = true;

        jumlahDasar.classList.remove(
            'bg-white'
        );

        jumlahDasar.classList.add(
            'bg-slate-100',
            'dark:bg-slate-700',
            'cursor-not-allowed'
        );
    }

    populateKonversiOptions(row);

    const jumlah =
        row.querySelector(
            '.resep-konversi-jumlah'
        );

    if (jumlah) {
        hitungJumlahDasarDariKonversi(
            jumlah
        );
    }
} else {
    if (hidden) {
        hidden.value = '0';
    }

    if (area) {
        area.classList.add('hidden');
    }

    if (jumlahDasar) {
        jumlahDasar.readOnly = false;

        jumlahDasar.classList.remove(
            'bg-slate-100',
            'dark:bg-slate-700',
            'cursor-not-allowed'
        );

        jumlahDasar.classList.add(
            'bg-white'
        );
    }
}


}

function hitungJumlahDasarDariKonversi(
element
) {
if (!element) {
return;
}


const row = element.closest(
    '.resep-row, .edit-resep-row'
);

if (!row) {
    return;
}

const check = row.querySelector(
    '.resep-konversi-check'
);

if (!check || !check.checked) {
    return;
}

const jumlahTarget =
    row.querySelector(
        '.resep-konversi-jumlah'
    );

const satuanTarget =
    row.querySelector(
        '.resep-konversi-satuan'
    );

const jumlahDasar =
    row.querySelector(
        '.resep-jumlah-dasar'
    );

if (
    !jumlahTarget ||
    !satuanTarget ||
    !jumlahDasar
) {
    return;
}

const target =
    Number(jumlahTarget.value);

const option =
    satuanTarget.options[
        satuanTarget.selectedIndex
    ];

if (
    !option ||
    !option.value ||
    !Number.isFinite(target) ||
    target <= 0
) {
    jumlahDasar.value = '';
    return;
}

const jumlahAsal =
    Number(
        option.dataset.jumlahAsal
    );

const jumlahTujuan =
    Number(
        option.dataset.jumlahTujuan
    );

if (
    !Number.isFinite(jumlahAsal) ||
    !Number.isFinite(jumlahTujuan) ||
    jumlahAsal <= 0 ||
    jumlahTujuan <= 0
) {
    jumlahDasar.value = '';
    return;
}

const hasil =
    (
        target *
        jumlahAsal
    ) /
    jumlahTujuan;

jumlahDasar.value =
    formatJumlahJS(hasil);


}

/*
 * CARA STOK, dipilih paling awal:
 *   catat_sendiri = Catat Manual (tanpa bahan baku / resep)
 *   otomatis      = Otomatisasi (Produk Jadi = jual satu bahan baku langsung, atau Resep)
 */
function toggleCaraStok(val) {
const manual = getElement('section-stok-manual');
const otomatis = getElement('section-otomatis');
const manualDipilih = val === 'catat_sendiri';

if (manual) {
    manual.classList.toggle('hidden', !manualDipilih);
}

if (otomatis) {
    otomatis.classList.toggle('hidden', manualDipilih);
}

if (!manualDipilih) {
    const sub = document.querySelector(
        '#modal-tambah-produk input[name="pakai_resep"]:checked'
    );

    toggleSectionStok(sub ? sub.value : 'tidak');
}
}

function toggleEditCaraStok(val) {
const manual = getElement('edit-section-stok-manual');
const otomatis = getElement('edit-section-otomatis');
const manualDipilih = val === 'catat_sendiri';
const dariOtomatis = (window.editModeAwal || 'otomatis') !== 'catat_sendiri';

if (manual) {
    manual.classList.toggle('hidden', !manualDipilih);
}

if (otomatis) {
    otomatis.classList.toggle('hidden', manualDipilih);
}

const ubah = getElement('edit-stok-manual-ubah');
const info = getElement('edit-stok-manual-info');

// Stok awal hanya diminta saat PINDAH dari otomatis; produk yang sudah manual
// mengubah stok lewat tombol "Catat Stok".
if (ubah) {
    ubah.classList.toggle('hidden', !(manualDipilih && dariOtomatis));
}

if (info) {
    info.classList.toggle('hidden', !(manualDipilih && !dariOtomatis));
}

if (!manualDipilih) {
    const sub = document.querySelector(
        '#modal-edit-produk input[name="pakai_resep"]:checked'
    );

    toggleEditSectionStok(sub ? sub.value : 'tidak');
}
}

function toggleSectionStok(val) {
const resep =
    getElement('section-resep');

const barang =
    getElement('section-barang-jadi');

if (!resep || !barang) {
    return;
}

resep.classList.toggle('hidden', val !== 'ya');
barang.classList.toggle('hidden', val !== 'tidak');

if (val === 'ya') {
    const container =
        getElement(
            'resep-items-container'
        );

    if (
        container &&
        !container.querySelector(
            '.resep-row'
        )
    ) {
        addResepRow();
    }
}
}

function toggleEditSectionStok(val) {
const resep =
    getElement('edit-section-resep');

const barang =
    getElement('edit-section-barang-jadi');

if (!resep || !barang) {
    return;
}

resep.classList.toggle('hidden', val !== 'ya');
barang.classList.toggle('hidden', val !== 'tidak');

if (val === 'ya') {
    const container =
        getElement(
            'edit-resep-items-container'
        );

    if (
        container &&
        !container.querySelector(
            '.edit-resep-row'
        )
    ) {
        addEditResepRow();
    }
}
}

function openModalTambahProduk() {
const modal =
getElement(
'modal-tambah-produk'
);

// Mulai dari "Otomatisasi" (pilihan awal); user bisa pindah ke "Catat Manual".
const radioOto = document.querySelector(
    '#modal-tambah-produk input[name="mode_stok"][value="otomatis"]'
);

if (radioOto) {
    radioOto.checked = true;
}

toggleCaraStok('otomatis');


if (modal) {
    modal.classList.remove('hidden');
}


}

function closeModalTambahProduk() {
const modal =
getElement(
'modal-tambah-produk'
);


if (modal) {
    modal.classList.add('hidden');
}


}

function openModalTambahKategori() {
const modal =
getElement(
'modal-tambah-kategori'
);


if (modal) {
    modal.classList.remove('hidden');
}


}

function closeModalTambahKategori() {
const modal =
getElement(
'modal-tambah-kategori'
);


if (modal) {
    modal.classList.add('hidden');
}


}

/*
 * Tambah bahan baku cepat dari form produk.
 * tujuan: 'jual'  = bahan akan dijual langsung (Produk Jadi)
 *         'resep' = bahan akan dipakai sebagai komponen resep
 * Hanya menentukan ke mana bahan baru langsung dipilih; bahan selalu masuk ke SEMUA daftar bahan.
 */
let tujuanBahanBaru = 'resep';

function openModalTambahBahan(tujuan) {
    tujuanBahanBaru = ['jual', 'komponen'].includes(tujuan) ? tujuan : 'resep';

    const title = getElement('title-modal-bahan');
    const modal = getElement('modal-tambah-bahan');

    if (title) {
        title.innerText = tujuanBahanBaru === 'jual'
            ? 'Tambah Bahan Baku yang Dijual'
            : 'Tambah Bahan Baku untuk Resep';
    }

    perbaruiTombolBahanQuick();

    if (modal) {
        modal.classList.remove('hidden');
    }
}

function closeModalTambahBahan() {
const modal =
getElement(
'modal-tambah-bahan'
);


if (modal) {
    modal.classList.add('hidden');
}


}

function getResepBahanOptions() {
const source =
document.querySelector(
'#resep-items-container .select-bahan-mentah'
);


if (!source) {
    return '<option value="">-- Pilih Bahan Baku --</option>';
}

let options =
    '<option value="">-- Pilih Bahan Baku --</option>';

Array.from(source.options)
    .forEach(option => {
        if (option.value !== '') {
            options += option.outerHTML;
        }
    });

return options;


}

function createResepRow(
selectedBahanId = '',
jumlah = '',
satuanDasar = '',
konversiAktif = false,
jumlahKonversi = '',
satuanKonversi = ''
) {
const div =
document.createElement('div');


div.className =
    'resep-row p-3 sm:p-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 space-y-3';

/* Tata letak ramah HP (26-11-2026): pilihan bahan selalu selebar baris (tombol hapus kecil di sampingnya), jumlah + satuan di bawahnya,
   dan konversi di blok sendiri; sebelumnya tombol "Tambah Konversi Baru" ikut di baris pilihan bahan sehingga pilihannya terhimpit di layar sempit. */
div.innerHTML = `
    <div class="flex items-end gap-2">
        <div class="flex-1 min-w-0">
            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                Bahan Baku
            </label>
            <select
                name="resep_bahan_id[]"
                class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs select-bahan-mentah"
                onchange="handleBahanChange(this)"
            >
                ${getResepBahanOptions()}
            </select>
        </div>

        <button
            type="button"
            onclick="removeResepRow(this)"
            class="shrink-0 w-10 h-10 flex items-center justify-center text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-xl transition"
            title="Hapus bahan"
            aria-label="Hapus bahan"
        >
            <i class="fa-solid fa-trash text-xs"></i>
        </button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

        <div class="min-w-0">
            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                Jumlah Dasar
            </label>

            <div class="flex gap-2">
                <input
                    type="number"
                    step="0.01"
                    min="0"
                    inputmode="decimal"
                    name="resep_jumlah[]"
                    value="${escapeHtml(jumlah)}"
                    placeholder="Jumlah"
                    class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-jumlah-dasar"
                >

                <input
                    type="text"
                    name="resep_satuan[]"
                    value="${escapeHtml(satuanDasar)}"
                    readonly
                    placeholder="Satuan"
                    class="w-20 shrink-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 text-xs resep-satuan-dasar"
                >
            </div>
        </div>

        <div class="min-w-0">
            <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                Konversi
            </span>

            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 min-h-[2.5rem]">
                <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer">

                    <input
                        type="hidden"
                        name="resep_konversi_aktif[]"
                        value="${konversiAktif ? '1' : '0'}"
                        class="resep-konversi-hidden"
                    >

                    <input
                        type="checkbox"
                        value="1"
                        class="resep-konversi-check rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        onchange="toggleKonversiRow(this)"
                        ${konversiAktif ? 'checked' : ''}
                    >

                    Gunakan Konversi
                </label>

                <button
                    type="button"
                    onclick="openModalKonversiBahan(this)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/30 hover:bg-indigo-100 dark:hover:bg-indigo-950/50 rounded-lg text-[10px] font-bold whitespace-nowrap transition"
                    title="Tambah / atur konversi bahan"
                >
                    <i class="fa-solid fa-scale-balanced"></i> Atur Konversi
                </button>
            </div>
        </div>
    </div>

    <div class="resep-konversi-area ${konversiAktif ? '' : 'hidden'} grid grid-cols-2 gap-2">

        <input
            type="number"
            step="0.01"
            min="0"
            inputmode="decimal"
            name="resep_konversi_jumlah[]"
            value="${escapeHtml(jumlahKonversi)}"
            placeholder="Jumlah konversi"
            class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-konversi-jumlah"
            oninput="hitungJumlahDasarDariKonversi(this)"
        >

        <select
            name="resep_konversi_satuan[]"
            class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-konversi-satuan"
            onchange="hitungJumlahDasarDariKonversi(this)"
        >
            <option value="">
                -- Pilih Satuan --
            </option>
        </select>
    </div>
`;

const select =
    div.querySelector(
        '.select-bahan-mentah'
    );

if (select && selectedBahanId) {
    select.value =
        String(selectedBahanId);
}

updateSatuanDasarRow(div);

populateKonversiOptions(
    div,
    satuanKonversi
);

if (konversiAktif) {
    const check =
        div.querySelector(
            '.resep-konversi-check'
        );

    if (check) {
        toggleKonversiRow(check);
    }
}

return div;


}

function addResepRow() {
const container =
getElement(
'resep-items-container'
);


if (!container) {
    return;
}

container.appendChild(
    createResepRow()
);


}

function addEditResepRow(
selectedBahanId = '',
jumlah = '',
satuanDasar = '',
konversiAktif = false,
jumlahKonversi = '',
satuanKonversi = ''
) {
const container =
getElement(
'edit-resep-items-container'
);


if (!container) {
    return;
}

const row =
    createResepRow(
        selectedBahanId,
        jumlah,
        satuanDasar,
        konversiAktif,
        jumlahKonversi,
        satuanKonversi
    );

row.classList.remove(
    'resep-row'
);

row.classList.add(
    'edit-resep-row'
);

container.appendChild(row);


}

function removeResepRow(btn) {
if (!btn) {
return;
}


const row =
    btn.closest(
        '.resep-row, .edit-resep-row'
    );

if (!row) {
    return;
}

const container =
    row.parentElement;

if (!container) {
    return;
}

const rows =
    container.querySelectorAll(
        '.resep-row, .edit-resep-row'
    );

if (rows.length > 1) {
    row.remove();
    return;
}

const selects =
    row.querySelectorAll(
        'select'
    );

const inputs =
    row.querySelectorAll(
        'input'
    );

selects.forEach(
    select => {
        select.selectedIndex = 0;
    }
);

inputs.forEach(
    input => {
        if (input.type === 'hidden') {
            input.value = '0';
        } else if (
            input.type === 'checkbox'
        ) {
            input.checked = false;
        } else {
            input.value = '';
        }
    }
);

resetKonversiRow(row);
updateSatuanDasarRow(row);


}

function openModalEditProduk(
produk,
resepList
) {
produk = produk || {};
resepList =
Array.isArray(resepList)
? resepList
: [];


const fields = {
    'edit-produk-id':
        produk.id || '',

    'edit-kategori-id':
        produk.kategori_id || '',

    'edit-aktif':
        produk.aktif ?? 1,

    'edit-satuan':
        produk.satuan || 'piring',

    'edit-deskripsi':
        produk.deskripsi || ''
};

Object.entries(fields)
    .forEach(
        ([id, value]) => {
            const element =
                getElement(id);

            if (element) {
                element.value =
                    value;
            }
        }
    );

// K9: nama dan harga hanya ditampilkan sebagai teks (tidak ada input, tidak dikirim saat ubah).
const teksNama = getElement('edit-nama-produk');
if (teksNama) {
    teksNama.textContent = produk.nama_produk || '';
}
const teksHarga = getElement('edit-harga-jual');
if (teksHarga) {
    teksHarga.textContent = 'Rp ' + Math.round(Number(produk.harga_jual) || 0).toLocaleString('id-ID');
}

// Mode stok produk (otomatis / catat sendiri)
const radioModeId =
    produk.mode_stok === 'catat_sendiri'
        ? 'edit-mode-stok-catat'
        : 'edit-mode-stok-otomatis';

const radioMode =
    getElement(radioModeId);

if (radioMode) {
    radioMode.checked = true;
}

const container =
    getElement(
        'edit-resep-items-container'
    );

if (!container) {
    return;
}

container.innerHTML = '';

if (resepList.length > 0) {
    const radio =
        getElement(
            'edit-resep-ya'
        );

    if (radio) {
        radio.checked = true;
    }

    toggleEditSectionStok('ya');

    resepList.forEach(
        item => {
            const konversiAktif =
                Boolean(
                    item.bahan_baku_konversi_id ||
                    item.jumlah_konversi ||
                    item.satuan_konversi
                );

            addEditResepRow(
                item.bahan_baku_id || '',
                item.jumlah_pakai || '',
                item.satuan ||
                    item.satuan_dasar ||
                    '',
                konversiAktif,
                item.jumlah_konversi ||
                    '',
                item.satuan_konversi ||
                    ''
            );
        }
    );
} else {
    const radio =
        getElement(
            'edit-resep-tidak'
        );

    if (radio) {
        radio.checked = true;
    }

    toggleEditSectionStok('tidak');
    addEditResepRow();
}

const barangJadi =
    getElement(
        'edit-select-barang-jadi'
    );

if (
    barangJadi &&
    produk.barang_jadi_id
) {
    barangJadi.value =
        produk.barang_jadi_id;
}

// Cara stok produk saat dibuka: menentukan apakah stok awal diminta (pindah dari otomatis).
window.editModeAwal =
    produk.mode_stok === 'catat_sendiri'
        ? 'catat_sendiri'
        : 'otomatis';

const angkaStok =
    getElement('edit-stok-manual-angka');

if (angkaStok) {
    angkaStok.textContent =
        formatJumlahJS(produk.stok);
}

toggleEditCaraStok(window.editModeAwal);

const modal =
    getElement(
        'modal-edit-produk'
    );

if (modal) {
    modal.classList.remove(
        'hidden'
    );
}


}

function closeModalEditProduk() {
const modal =
getElement(
'modal-edit-produk'
);


if (modal) {
    modal.classList.add(
        'hidden'
    );
}


}

function openModalKonversiBahan(button) {
    const row = button && button.closest
        ? button.closest('.resep-row, .edit-resep-row')
        : null;

    if (!row) {
        return;
    }

    const bahanSelect = row.querySelector('.select-bahan-mentah');
    const bahanOption = getBahanOption(bahanSelect);
    const bahanId = bahanSelect ? bahanSelect.value : '';

    if (!bahanId || !bahanOption) {
        alert('Pilih bahan baku terlebih dahulu.');
        return;
    }

    currentKonversiRow = row;

    const modal = getElement('modal-konversi-bahan');
    const idInput = getElement('konversi-bahan-id');
    const nama = getElement('konversi-bahan-nama');
    const satuanAsal = getElement('konversi-satuan-asal');
    const jumlahAsal = document.querySelector('#form-konversi-bahan [name="jumlah_asal"]');
    const jumlahTujuan = document.querySelector('#form-konversi-bahan [name="jumlah_tujuan"]');
    const satuanTujuan = getElement('konversi-satuan-tujuan');

    if (!modal || !idInput || !satuanAsal || !jumlahAsal || !jumlahTujuan || !satuanTujuan) {
        return;
    }

    idInput.value = bahanId;
    satuanAsal.value = getSatuanBahan(bahanSelect);
    nama.textContent = bahanOption.textContent.trim();
    jumlahAsal.value = '';
    jumlahTujuan.value = '1';

    const sourceUnit = getSatuanBahan(bahanSelect);
    const existing = getKonversiBahan(bahanSelect);

    satuanTujuan.innerHTML = '<option value="">-- Pilih Satuan Tujuan --</option>';

    Object.entries(SATUAN_KONVERSI).forEach(([value, label]) => {
        if (!value || value === sourceUnit) {
            return;
        }

        const option = document.createElement('option');
        option.value = value;
        option.textContent = label;
        satuanTujuan.appendChild(option);
    });

    const rowTarget = row.querySelector('.resep-konversi-satuan');
    const preferredTarget = rowTarget && rowTarget.value ? rowTarget.value : '';

    if (preferredTarget) {
        satuanTujuan.value = preferredTarget;
    } else if (existing.length > 0 && existing[0].satuan_tujuan) {
        satuanTujuan.value = existing[0].satuan_tujuan;
    }

    modal.classList.remove('hidden');
}

function closeModalKonversiBahan() {
    const modal = getElement('modal-konversi-bahan');

    if (modal) {
        modal.classList.add('hidden');
    }

    currentKonversiRow = null;
}

async function submitKonversiBahan(e) {
    e.preventDefault();

    const form = getElement('form-konversi-bahan');

    if (!form) {
        return;
    }

    const submitButton = form.querySelector('button[type="submit"]');
    const originalText = submitButton ? submitButton.innerHTML : '';

    try {
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i> Menyimpan...';
        }

        const response = await fetch(
            '../../../../process/produk-inventaris/produk_process.php',
            {
                method: 'POST',
                body: new FormData(form)
            }
        );

        const data = await parseJsonResponse(response);

        if (data.status !== 'success') {
            throw new Error(
                data.message || 'Gagal menyimpan konversi bahan.'
            );
        }

        const saved = data.data || {};
        const bahanId = String(saved.bahan_baku_id || getElement('konversi-bahan-id')?.value || '');

        document.querySelectorAll('.select-bahan-mentah').forEach(select => {
            const option = Array.from(select.options).find(
                item => String(item.value) === bahanId
            );

            if (!option) {
                return;
            }

            let list = [];

            try {
                list = JSON.parse(option.dataset.konversi || '[]');
            } catch (error) {
                list = [];
            }

            if (!Array.isArray(list)) {
                list = [];
            }

            const normalized = {
                id: saved.id || '',
                bahan_baku_id: saved.bahan_baku_id || bahanId,
                satuan_asal: saved.satuan_asal || '',
                satuan_tujuan: saved.satuan_tujuan || '',
                jumlah_asal: saved.jumlah_asal || '',
                jumlah_tujuan: saved.jumlah_tujuan || ''
            };

            const index = list.findIndex(
                item => String(item.satuan_tujuan || '').toLowerCase() ===
                    String(normalized.satuan_tujuan || '').toLowerCase()
            );

            if (index >= 0) {
                list[index] = normalized;
            } else {
                list.push(normalized);
            }

            option.dataset.konversi = JSON.stringify(list);
        });

        document.querySelectorAll('.resep-row, .edit-resep-row').forEach(row => {
            const select = row.querySelector('.select-bahan-mentah');

            if (!select || String(select.value) !== bahanId) {
                return;
            }

            const target = row.querySelector('.resep-konversi-satuan');
            const hidden = row.querySelector('.resep-konversi-hidden');
            const check = row.querySelector('.resep-konversi-check');
            const jumlah = row.querySelector('.resep-konversi-jumlah');

            populateKonversiOptions(
                row,
                saved.satuan_tujuan || (target ? target.value : '')
            );

            if (row === currentKonversiRow) {
                if (check) {
                    check.checked = true;
                }

                if (hidden) {
                    hidden.value = '1';
                }

                const area = row.querySelector('.resep-konversi-area');
                if (area) {
                    area.classList.remove('hidden');
                }

                if (jumlah) {
                    jumlah.value = '1';
                }

                if (target) {
                    target.value = saved.satuan_tujuan || '';
                    target.dataset.selected = saved.satuan_tujuan || '';
                }

                toggleKonversiRow(check);

                if (jumlah) {
                    hitungJumlahDasarDariKonversi(jumlah);
                }
            }
        });

        form.reset();
        closeModalKonversiBahan();

        alert(
            `Konversi berhasil disimpan: ${saved.jumlah_asal} ${labelSatuan(saved.satuan_asal)} = ${saved.jumlah_tujuan} ${labelSatuan(saved.satuan_tujuan)}.`
        );
    } catch (error) {
        console.error(error);
        alert(
            error.message ||
            'Gagal menyimpan konversi bahan.'
        );
    } finally {
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        }
    }
}

function filterProdukDinamis() {
const searchInput =
getElement(
'search-produk'
);


const search =
    searchInput
        ? searchInput.value
            .trim()
            .toLowerCase()
        : '';

const cards =
    document.querySelectorAll(
        '.product-card'
    );

let visibleCount = 0;

cards.forEach(
    card => {
        const nama =
            (
                card.dataset.name ||
                ''
            ).toLowerCase();

        const kategori =
            (
                card.dataset.categoryName ||
                ''
            ).toLowerCase();

        const kategoriId =
            String(
                card.dataset.categoryId ||
                '0'
            );

        const status =
            card.dataset.status ||
            '';

        const cocokSearch =
            search === '' ||
            nama.includes(search) ||
            kategori.includes(search);

        let cocokFilter = true;

        if (
            currentFilter !==
            'semua'
        ) {
            if (
                currentFilter ===
                'aktif'
            ) {
                cocokFilter =
                    status === 'aktif';
            } else if (
                currentFilter ===
                'nonaktif'
            ) {
                cocokFilter =
                    status === 'nonaktif';
            } else if (
                currentFilter.startsWith(
                    'kategori-'
                )
            ) {
                const filterId =
                    currentFilter.replace(
                        'kategori-',
                        ''
                    );

                cocokFilter =
                    kategoriId ===
                    String(filterId);
            }
        }

        if (
            cocokSearch &&
            cocokFilter
        ) {
            card.classList.remove(
                'hidden'
            );

            visibleCount++;
        } else {
            card.classList.add(
                'hidden'
            );
        }
    }
);

const empty =
    getElement(
        'empty-filter-result'
    );

if (empty) {
    empty.classList.toggle(
        'hidden',
        visibleCount !== 0
    );
}


}

function setFilter(
filter,
button
) {
currentFilter =
filter || 'semua';


document.querySelectorAll(
    '.category-filter-btn, .status-filter-btn'
).forEach(
    btn => {
        btn.classList.remove(
            'bg-indigo-600',
            'text-white'
        );

        btn.classList.add(
            'bg-slate-100',
            'dark:bg-slate-800'
        );
    }
);

if (button) {
    button.classList.remove(
        'bg-slate-100',
        'dark:bg-slate-800'
    );

    button.classList.add(
        'bg-indigo-600',
        'text-white'
    );
}

filterProdukDinamis();


}

function confirmHapusProduk(
namaProduk
) {
return confirm(
'Yakin ingin menghapus "' +
(
namaProduk ||
'produk ini'
) +
'"?\n\nProduk, resep, konversi resep, dan foto terkait akan dihapus.'
);
}

async function parseJsonResponse(
response
) {
const text =
await response.text();


try {
    return JSON.parse(text);
} catch (error) {
    console.error(
        'Response server:',
        text
    );

    throw new Error(
        'Response server tidak valid.'
    );
}


}

async function submitQuickKategori(e) {
e.preventDefault();


const form =
    getElement(
        'form-quick-kategori'
    );

if (!form) {
    return;
}

try {
    const response =
        await fetch(
            '../../../../process/produk-inventaris/produk_process.php',
            {
                method: 'POST',
                body:
                    new FormData(form)
            }
        );

    const data =
        await parseJsonResponse(
            response
        );

    if (
        data.status !==
        'success'
    ) {
        throw new Error(
            data.message ||
            'Gagal menambahkan kategori.'
        );
    }

    const selects = [
        getElement(
            'select-kategori'
        ),
        getElement(
            'edit-kategori-id'
        )
    ];

    selects.forEach(
        select => {
            if (!select) {
                return;
            }

            const exists =
                Array.from(
                    select.options
                ).some(
                    option =>
                        String(
                            option.value
                        ) ===
                        String(
                            data.data.id
                        )
                );

            if (!exists) {
                const option =
                    document.createElement(
                        'option'
                    );

                option.value =
                    data.data.id;

                option.textContent =
                    data.data.nama_kategori;

                select.appendChild(
                    option
                );
            }
        }
    );

    const selectTambah =
        getElement(
            'select-kategori'
        );

    if (selectTambah) {
        selectTambah.value =
            data.data.id;
    }

    tambahFilterKategori(
        data.data.id,
        data.data.nama_kategori
    );

    form.reset();

    closeModalTambahKategori();

} catch (error) {
    console.error(error);

    alert(
        error.message ||
        'Gagal menambahkan kategori.'
    );
}


}

function tambahFilterKategori(
id,
nama
) {
const container =
getElement(
'filter-produk-container'
);


if (!container) {
    return;
}

if (
    container.querySelector(
        `[data-filter-value="kategori-${id}"]`
    )
) {
    return;
}

const button =
    document.createElement(
        'button'
    );

button.type = 'button';

button.className =
    'filter-btn category-filter-btn px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs font-semibold shrink-0 transition';

button.dataset.filterType =
    'category';

button.dataset.filterValue =
    `kategori-${id}`;

button.textContent =
    nama;

button.onclick =
    function() {
        setFilter(
            `kategori-${id}`,
            this
        );
    };

const separator =
    container.querySelector(
        '.status-filter-btn'
    );

if (separator) {
    container.insertBefore(
        button,
        separator
    );
} else {
    container.appendChild(
        button
    );
}


}

/* =========================================================
   MODAL CATAT STOK (produk "Catat Manual")
========================================================= */

let catatStokAktif = null;

function openModalCatatStok(data) {
    const modal = getElement('modal-catat-stok-produk');

    if (!modal || !data) {
        return;
    }

    catatStokAktif = data;

    getElement('cs-produk-id').value = data.id;
    getElement('cs-judul').textContent = 'Catat Stok: ' + data.nama;
    getElement('cs-satuan').textContent = data.satuan || 'porsi';
    getElement('cs-jumlah').value = 1;

    const awal = document.querySelector(
        '#modal-catat-stok-produk input[name="jenis"][value="masuk"]'
    );

    if (awal) {
        awal.checked = true;
    }

    hitungCatatStok();

    modal.classList.remove('hidden');
}

function closeModalCatatStok() {
    const modal = getElement('modal-catat-stok-produk');

    if (modal) {
        modal.classList.add('hidden');
    }

    catatStokAktif = null;
}

function hitungCatatStok() {
    if (!catatStokAktif) {
        return;
    }

    const pilih = document.querySelector(
        '#modal-catat-stok-produk input[name="jenis"]:checked'
    );
    const jenis = pilih ? pilih.value : 'masuk';
    const qty = parseInt(getElement('cs-jumlah').value, 10);
    const valid = !isNaN(qty) && qty >= 0;
    const lama = Math.round(Number(catatStokAktif.stok) || 0);

    let baru = lama;
    let peringatan = '';

    if (valid) {
        if (jenis === 'atur') {
            baru = qty;
        } else if (jenis === 'masuk') {
            baru = lama + qty;
        } else {
            baru = lama - qty;
        }

        if (jenis !== 'atur' && qty <= 0) {
            peringatan = 'Jumlah harus lebih dari 0.';
        } else if (baru < 0) {
            peringatan = 'Stok tidak cukup untuk dikurangi sebanyak itu.';
        }
    }

    getElement('cs-stok-lama').textContent = formatJumlahJS(lama);
    getElement('cs-stok-baru').textContent = formatJumlahJS(baru);

    const kotak = getElement('cs-peringatan');

    kotak.textContent = peringatan;
    kotak.classList.toggle('hidden', peringatan === '');

    getElement('cs-submit').disabled = !valid || peringatan !== '';
}

/*
 * Tambahkan bahan baku baru ke semua daftar bahan di halaman:
 * pilihan "Produk Jadi" (tambah & edit) dan pilihan bahan di baris resep (tambah & edit).
 */
function sebarkanBahanBaru(item) {
    // Daftar komponen modal resep (#sumber-komponen-resep) juga perlu bahan baru.
    const sumberKomponen = getElement('sumber-komponen-resep');

    if (sumberKomponen && !Array.from(sumberKomponen.options).some(
        option => String(option.value) === String(item.id)
    )) {
        const opsi = document.createElement('option');
        opsi.value = item.id;
        opsi.dataset.satuan = item.satuan || '';
        opsi.textContent = `${item.nama_item} (${item.satuan})`;
        sumberKomponen.appendChild(opsi);
    }

    ['select-barang-jadi', 'edit-select-barang-jadi'].forEach(id => {
        const select = getElement(id);

        if (!select) {
            return;
        }

        const option = document.createElement('option');
        option.value = item.id;
        option.textContent = `${item.nama_item} (Tersedia: ${item.stok} ${item.satuan})`;
        select.appendChild(option);
    });

    document.querySelectorAll('.select-bahan-mentah').forEach(select => {
        const ada = Array.from(select.options).some(
            option => String(option.value) === String(item.id)
        );

        if (!ada) {
            const option = document.createElement('option');
            option.value = item.id;
            option.dataset.satuanStok = item.satuan || '';
            option.dataset.konversi = '[]';
            option.textContent = `${item.nama_item} (${item.satuan})`;
            select.appendChild(option);
        }
    });
}

/* Pilih bahan baru langsung di form yang sedang terbuka (tambah atau edit) sesuai tujuannya. */
function pilihBahanBaru(item) {
    const editTerbuka = !getElement('modal-edit-produk')?.classList.contains('hidden');

    if (tujuanBahanBaru === 'jual') {
        const select = getElement(editTerbuka ? 'edit-select-barang-jadi' : 'select-barang-jadi');

        if (select) {
            select.value = item.id;
        }

        return;
    }

    const container = getElement(editTerbuka ? 'edit-resep-items-container' : 'resep-items-container');

    if (!container) {
        return;
    }

    const kosong = Array.from(container.querySelectorAll('.select-bahan-mentah'))
        .find(select => !select.value);

    if (kosong) {
        kosong.value = item.id;
        handleBahanChange(kosong);
    }
}

async function submitQuickBahan(e) {
    e.preventDefault();

    const form = getElement('form-quick-bahan');

    if (!form) {
        return;
    }

    try {
        const response = await fetch(
            '../../../../process/produk-inventaris/produk_process.php',
            {
                method: 'POST',
                body: new FormData(form)
            }
        );

        const data = await parseJsonResponse(response);

        if (data.status !== 'success') {
            throw new Error(data.message || 'Gagal menambahkan bahan baku.');
        }

        const item = data.data || {};
        const punyaResep = new FormData(form).get('punya_resep') === 'ya';

        sebarkanBahanBaru(item);

        form.reset();
        closeModalTambahBahan();

        // Tambah bahan dari dalam modal resep: jadi baris komponen. Bila bahan ini juga punya resep,
        // modal resep dibuka lagi di atas modal resep yang sekarang (sesi luar disimpan dulu).
        if (tujuanBahanBaru === 'komponen' && sesiResepBahan) {
            if (punyaResep) {
                simpanSesiResepKeTumpukan();
                bukaModalResepBahan(item, item.id);
            } else {
                buatBarisKomponen(item.id);
            }

            return;
        }

        pilihBahanBaru(item);

        if (punyaResep) {
            bukaModalResepBahan(item, null);
        }
    } catch (error) {
        console.error(error);

        alert(error.message || 'Gagal menambahkan bahan baku.');
    }
}

document.addEventListener(
'click',
function(e) {
const modalTambah =
getElement(
'modal-tambah-produk'
);


    const modalEdit =
        getElement(
            'modal-edit-produk'
        );

    const modalKategori =
        getElement(
            'modal-tambah-kategori'
        );

    const modalBahan =
        getElement(
            'modal-tambah-bahan'
        );

    const modalKonversi =
        getElement(
            'modal-konversi-bahan'
        );

    if (
        e.target ===
        modalTambah
    ) {
        closeModalTambahProduk();
    }

    if (
        e.target ===
        modalEdit
    ) {
        closeModalEditProduk();
    }

    if (
        e.target ===
        modalKategori
    ) {
        closeModalTambahKategori();
    }

    if (
        e.target ===
        modalBahan
    ) {
        closeModalTambahBahan();
    }

    if (
        e.target ===
        modalKonversi
    ) {
        closeModalKonversiBahan();
    }
}


);

document.addEventListener(
'keydown',
function(e) {
if (e.key !== 'Escape') {
return;
}


    closeModalTambahProduk();
    closeModalEditProduk();
    closeModalTambahKategori();
    closeModalTambahBahan();
    closeModalKonversiBahan();
}


);

document.addEventListener(
'DOMContentLoaded',
function() {


    document
        .querySelectorAll(
            '.resep-row, .edit-resep-row'
        )
        .forEach(
            row => {
                const bahan =
                    row.querySelector(
                        '.select-bahan-mentah'
                    );

                if (bahan) {
                    updateSatuanDasarRow(
                        row
                    );

                    populateKonversiOptions(
                        row
                    );
                }
            }
        );

    filterProdukDinamis();
}


);

/* =========================================================
 * Modal resep bahan baku baru.
 * Dibuka setelah bahan tersimpan dan dijawab "punya resep: ya".
 * Bila bahan komponen (dari dalam modal resep) juga punya resep, sesi luar disimpan di tumpukan
 * lalu modal dibuka lagi untuk bahan itu; selesai, sesi luar dipulihkan.
 * ========================================================= */

// Sesi resep yang sedang diisi: { bahanId, namaBahan, satuan, komponenId }
let sesiResepBahan = null;
// Sesi luar yang ditunda (bahan komponen yang juga punya resep)
const tumpukanSesiResep = [];

/* Satu baris komponen: pilihan bahan (dari #sumber-komponen-resep), jumlah, dan satuan bahan otomatis. */
function buatBarisKomponen(bahanId = '', jumlah = '') {
    const kontainer = getElement('resep-komponen-container');
    const sumber = getElement('sumber-komponen-resep');

    if (!kontainer || !sumber) {
        return null;
    }

    const baris = document.createElement('div');
    baris.className = 'resep-komponen-row flex flex-wrap sm:flex-nowrap items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800';

    const pilih = document.createElement('select');
    pilih.name = 'resep_bahan_id[]';
    pilih.className = 'flex-1 min-w-0 w-full sm:w-auto px-2.5 py-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs';
    Array.from(sumber.options).forEach(opsi => pilih.appendChild(opsi.cloneNode(true)));
    pilih.value = bahanId ? String(bahanId) : '';

    const inputJumlah = document.createElement('input');
    inputJumlah.type = 'number';
    inputJumlah.name = 'resep_jumlah[]';
    inputJumlah.step = '0.01';
    inputJumlah.min = '0';
    inputJumlah.placeholder = 'Jumlah';
    inputJumlah.value = jumlah;
    inputJumlah.className = 'w-24 px-2.5 py-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs';

    const inputSatuan = document.createElement('input');
    inputSatuan.type = 'hidden';
    inputSatuan.name = 'resep_satuan[]';

    const labelSatuan = document.createElement('span');
    labelSatuan.className = 'text-[11px] font-bold text-slate-500 dark:text-slate-400 w-12 shrink-0';

    const hapus = document.createElement('button');
    hapus.type = 'button';
    hapus.className = 'ml-auto text-slate-400 hover:text-rose-500 p-1';
    hapus.setAttribute('aria-label', 'Hapus baris');
    hapus.innerHTML = '<i class="fa-solid fa-trash-can"></i>';
    hapus.addEventListener('click', () => baris.remove());

    const segarkanSatuan = () => {
        const satuan = pilih.selectedOptions[0]?.dataset.satuan || '';
        inputSatuan.value = satuan;
        labelSatuan.textContent = satuan;
    };

    pilih.addEventListener('change', segarkanSatuan);
    segarkanSatuan();

    baris.append(pilih, inputJumlah, labelSatuan, inputSatuan, hapus);
    kontainer.appendChild(baris);

    return baris;
}

function tampilkanJudulResep() {
    if (!sesiResepBahan) {
        return;
    }

    const teks = (id, nilai) => {
        const el = getElement(id);

        if (el) {
            el.textContent = nilai;
        }
    };

    teks('resep-nama-bahan', sesiResepBahan.namaBahan);
    teks('resep-hasil-satuan', sesiResepBahan.satuan || 'satuan');

    const idInput = getElement('resep-bahan-id');

    if (idInput) {
        idInput.value = sesiResepBahan.bahanId;
    }
}

function bukaModalResepBahan(bahan, komponenId = null) {
    sesiResepBahan = {
        bahanId: Number(bahan.id),
        namaBahan: bahan.nama_item || '',
        satuan: bahan.satuan || '',
        komponenId: komponenId
    };

    getElement('resep-komponen-container')?.replaceChildren();

    const hasil = getElement('resep-hasil');

    if (hasil) {
        hasil.value = '';
    }

    tampilkanJudulResep();
    buatBarisKomponen();

    getElement('modal-resep-bahan')?.classList.remove('hidden');
}

/* Simpan sesi yang sedang terbuka (baris dan hasil) ke tumpukan, supaya bisa dilanjutkan nanti. */
function simpanSesiResepKeTumpukan() {
    const kontainer = getElement('resep-komponen-container');
    const fragmen = document.createDocumentFragment();

    if (kontainer) {
        while (kontainer.firstChild) {
            fragmen.appendChild(kontainer.firstChild);
        }
    }

    tumpukanSesiResep.push({
        sesi: sesiResepBahan,
        hasil: getElement('resep-hasil')?.value ?? '',
        fragmen: fragmen
    });
}

function pulihSesiResepDariTumpukan() {
    const atas = tumpukanSesiResep.pop();

    if (!atas) {
        return;
    }

    sesiResepBahan = atas.sesi;
    getElement('resep-komponen-container')?.replaceChildren(atas.fragmen);

    const hasil = getElement('resep-hasil');

    if (hasil) {
        hasil.value = atas.hasil;
    }

    tampilkanJudulResep();
}

function closeModalResepBahan() {
    sesiResepBahan = null;
    tumpukanSesiResep.length = 0;

    getElement('resep-komponen-container')?.replaceChildren();
    getElement('modal-resep-bahan')?.classList.add('hidden');
}

/* Sesi ini selesai (disimpan atau dilewati): kembali ke sesi luar bila ada, kalau tidak modal ditutup. */
function selesaiSesiResep() {
    const selesai = sesiResepBahan;

    if (tumpukanSesiResep.length === 0) {
        closeModalResepBahan();
        return;
    }

    pulihSesiResepDariTumpukan();

    if (selesai && selesai.komponenId) {
        buatBarisKomponen(selesai.komponenId);
    }
}

function lewatiResepBahan() {
    selesaiSesiResep();
}

/* Tombol simpan pada modal tambah bahan mengikuti pilihan "punya resep". */
function perbaruiTombolBahanQuick() {
    const ya = document.querySelector('#form-quick-bahan input[name="punya_resep"]:checked')?.value === 'ya';
    const teks = getElement('teks-simpan-bahan-quick');

    if (teks) {
        teks.textContent = ya ? 'Simpan lalu Isi Resep' : 'Simpan Item';
    }
}

async function submitResepBahan(e) {
    e.preventDefault();

    const form = getElement('form-resep-bahan');
    const tombol = getElement('btn-simpan-resep-bahan');

    if (!form || !sesiResepBahan) {
        return;
    }

    const adaKomponen = Array.from(form.querySelectorAll('select[name="resep_bahan_id[]"]'))
        .some(select => select.value !== '');

    if (!adaKomponen) {
        alert('Pilih minimal satu bahan untuk komponen resep.');
        return;
    }

    if (tombol) {
        tombol.disabled = true;
    }

    try {
        const response = await fetch(
            '../../../../process/produk-inventaris/produk_process.php',
            {
                method: 'POST',
                body: new FormData(form)
            }
        );

        const data = await parseJsonResponse(response);

        if (data.status !== 'success') {
            throw new Error(data.message || 'Gagal menyimpan resep.');
        }

        selesaiSesiResep();
    } catch (error) {
        console.error(error);

        alert(error.message || 'Gagal menyimpan resep.');
    } finally {
        if (tombol) {
            tombol.disabled = false;
        }
    }
}
