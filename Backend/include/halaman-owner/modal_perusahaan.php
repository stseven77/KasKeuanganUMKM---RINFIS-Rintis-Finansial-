<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-owner/modal_perusahaan.php
//
// Modal "Lengkapi data perusahaan" (23-11-2026). Dimuat header.php hanya untuk OWNER utama berpaket Enterprise / Custom yang
// nama perusahaannya masih '-' (PerusahaanService::perluModalIsi), sekali per login: "Nanti saja" atau menyimpan menyembunyikannya
// sampai login berikutnya (penanda di sesi). Data yang sama juga bisa diubah kapan saja di halaman Perusahaan.
//
// Variabel dari header.php: $base_proyek, $csrf_akses. Pengiriman: process/perusahaan/perusahaan_process.php (JSON).
$ph = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div id="modal-perusahaan" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[105] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="modal-perusahaan-judul">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto no-scrollbar">
        <form id="form-perusahaan-modal" class="p-5 sm:p-6 space-y-4" autocomplete="off" novalidate>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="csrf" value="<?= $ph($csrf_akses) ?>">

            <div class="flex items-start gap-3">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-building text-lg"></i>
                </div>
                <div>
                    <h3 id="modal-perusahaan-judul" class="text-base font-bold text-slate-900 dark:text-white">Lengkapi data perusahaan</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Paket Anda mencakup banyak cabang. Isi data perusahaan sekali saja; bisa diubah kapan saja di halaman Perusahaan.</p>
                </div>
            </div>

            <div class="space-y-1">
                <label for="mp-nama" class="text-xs font-bold text-slate-600 dark:text-slate-300">Nama perusahaan <span class="text-rose-500">*</span></label>
                <input id="mp-nama" name="nama_perusahaan" type="text" maxlength="255" required placeholder="mis. PT Kopi Nusantara" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
            </div>
            <div class="space-y-1">
                <label for="mp-alamat" class="text-xs font-bold text-slate-600 dark:text-slate-300">Alamat pusat</label>
                <textarea id="mp-alamat" name="alamat_pusat" rows="2" maxlength="1000" placeholder="Alamat kantor pusat" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40"></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label for="mp-telepon" class="text-xs font-bold text-slate-600 dark:text-slate-300">Telepon</label>
                    <input id="mp-telepon" name="telepon" type="tel" maxlength="20" placeholder="08xxxxxxxxxx" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                </div>
                <div class="space-y-1">
                    <label for="mp-email" class="text-xs font-bold text-slate-600 dark:text-slate-300">Email bisnis</label>
                    <input id="mp-email" name="email_bisnis" type="email" maxlength="255" placeholder="info@perusahaan.com" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                </div>
            </div>

            <div class="space-y-1">
                <label for="mp-logo" class="text-xs font-bold text-slate-600 dark:text-slate-300">Logo perusahaan <span class="font-normal text-slate-400">(opsional &middot; tampil di struk &middot; JPG, PNG, WebP maks 2 MB)</span></label>
                <div class="flex items-center gap-3">
                    <span class="w-14 h-14 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex items-center justify-center overflow-hidden shrink-0">
                        <img id="mp-logo-pratinjau" alt="Pratinjau logo" class="max-w-full max-h-full object-contain hidden">
                        <i id="mp-logo-ikon" class="fa-regular fa-image text-lg text-slate-300 dark:text-slate-600"></i>
                    </span>
                    <input id="mp-logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp"
                           class="block w-full min-w-0 text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:text-xs file:font-bold hover:file:bg-indigo-100 dark:file:bg-indigo-950/40 dark:file:text-indigo-300">
                </div>
            </div>

            <p id="mp-pesan" class="hidden text-xs font-semibold rounded-lg px-3 py-2" role="alert"></p>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-1">
                <button type="button" id="mp-nanti" class="px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold hover:bg-slate-200 dark:hover:bg-slate-700 transition">Nanti saja</button>
                <button type="submit" id="mp-simpan" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition active:scale-95 disabled:opacity-60">Simpan data perusahaan</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    const URL_PROSES = <?= json_encode($base_proyek . '/process/perusahaan/perusahaan_process.php', JSON_UNESCAPED_SLASHES) ?>;
    const modal = document.getElementById('modal-perusahaan');
    const form = document.getElementById('form-perusahaan-modal');
    const pesan = document.getElementById('mp-pesan');
    const tombol = document.getElementById('mp-simpan');
    const csrf = form.querySelector('[name=csrf]').value;

    function tampilPesan(teks, galat) {
        pesan.textContent = teks;
        pesan.className = 'text-xs font-semibold rounded-lg px-3 py-2 ' + (galat
            ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300');
    }

    function kirim(data) {
        return fetch(URL_PROSES, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }

    // "Nanti saja": disembunyikan sampai login berikutnya (penanda sesi disimpan server).
    document.getElementById('mp-nanti').addEventListener('click', function () {
        modal.classList.add('hidden');
        const d = new FormData();
        d.append('aksi', 'tutup');
        d.append('csrf', csrf);
        kirim(d).catch(function () {});
    });

    // Pratinjau logo + pemeriksaan cepat (server tetap memeriksa isi berkas).
    var inputLogo = document.getElementById('mp-logo');
    inputLogo.addEventListener('change', function () {
        var f = inputLogo.files && inputLogo.files[0];
        var img = document.getElementById('mp-logo-pratinjau');
        var ikon = document.getElementById('mp-logo-ikon');

        if (!f) { img.classList.add('hidden'); ikon.classList.remove('hidden'); return; }

        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) === -1) {
            tampilPesan('Format logo harus JPG, PNG, atau WebP.', true); inputLogo.value = ''; return;
        }

        if (f.size > 2097152) {
            tampilPesan('Ukuran logo maksimal 2 MB.', true); inputLogo.value = ''; return;
        }

        img.src = URL.createObjectURL(f);
        img.classList.remove('hidden');
        ikon.classList.add('hidden');
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        tombol.disabled = true;
        kirim(new FormData(form)).then(function (hasil) {
            if (hasil && hasil.success) {
                tampilPesan(hasil.message, false);
                setTimeout(function () { window.location.reload(); }, 700);
            } else {
                tampilPesan((hasil && hasil.message) || 'Gagal menyimpan.', true);
                tombol.disabled = false;
            }
        }).catch(function () {
            tampilPesan('Koneksi bermasalah. Coba lagi.', true);
            tombol.disabled = false;
        });
    });
})();
</script>
