<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-admin/footer.php
//
// Penutup area admin: menutup kerangka dari header.php, lalu modal PIN (wajib atur PIN pertama kali,
// konfirmasi PIN untuk tombol uji), dan skrip bersama. Dipakai setelah </main> halaman admin.
// Variabel dari header.php: $base_proyek, $csrf_akses, $admin_perlu_pin.
$endpoint_admin = $base_proyek . '/process/admin/admin_process.php';
?>
        </div>
    </div>

    <?php if ($admin_perlu_pin): ?>
    <!-- Wajib: admin yang PIN-nya masih kosong harus mengaturnya sebelum memakai area admin. Tidak bisa ditutup. -->
    <div id="modal-atur-pin" class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-gray-900/70 backdrop-blur-sm">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-sm p-6 space-y-4 border border-gray-100 dark:border-gray-700">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 dark:bg-gray-700 text-primary-600 dark:text-primary-400 flex items-center justify-center"><i class="fa-solid fa-key"></i></div>
                <div>
                    <h3 class="text-base font-bold text-gray-800 dark:text-white">Atur PIN Admin</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">PIN diminta setiap kali Anda mengubah data pengguna.</p>
                </div>
            </div>
            <div class="space-y-3">
                <div>
                    <label for="pin-baru" class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">PIN baru (4–8 angka)</label>
                    <input type="password" id="pin-baru" inputmode="numeric" autocomplete="new-password" maxlength="8" class="w-full px-4 py-2.5 text-sm tracking-widest bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500">
                </div>
                <div>
                    <label for="pin-baru2" class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Ulangi PIN</label>
                    <input type="password" id="pin-baru2" inputmode="numeric" autocomplete="new-password" maxlength="8" class="w-full px-4 py-2.5 text-sm tracking-widest bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500" onkeydown="if(event.key==='Enter'){simpanPinAdmin();}">
                </div>
                <p id="pesan-atur-pin" class="text-xs text-red-600 dark:text-red-400 min-h-[1rem]"></p>
            </div>
            <button type="button" id="tombol-atur-pin" onclick="simpanPinAdmin()" class="w-full py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold shadow-md shadow-primary-500/20 transition">Simpan PIN</button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Konfirmasi tombol uji: jadi owner Enterprise -->
    <div id="modal-uji-owner" class="fixed inset-0 z-[110] hidden items-center justify-center p-4 bg-gray-900/60 backdrop-blur-sm">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-sm p-6 space-y-4 border border-gray-100 dark:border-gray-700">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 flex items-center justify-center"><i class="fa-solid fa-flask"></i></div>
                <div>
                    <h3 class="text-base font-bold text-gray-800 dark:text-white">Uji sebagai Owner Enterprise</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Akun ini berubah menjadi owner utama paket Enterprise. Tombol "Kembali ke Admin" ada di header halaman owner.</p>
                </div>
            </div>
            <div>
                <label for="pin-uji" class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">PIN admin</label>
                <input type="password" id="pin-uji" inputmode="numeric" autocomplete="off" maxlength="8" class="w-full px-4 py-2.5 text-sm tracking-widest bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-amber-500" onkeydown="if(event.key==='Enter'){kirimUjiOwner();}">
                <p id="pesan-uji" class="text-xs text-red-600 dark:text-red-400 min-h-[1rem] mt-1"></p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="tutupModalUji()" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">Batal</button>
                <button type="button" id="tombol-uji" onclick="kirimUjiOwner()" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold transition">Mulai Uji</button>
            </div>
        </div>
    </div>

    <script>
        // ---- Bersama: kirim aksi ke endpoint admin (token CSRF ikut otomatis)
        const ADMIN_ENDPOINT = <?= json_encode($endpoint_admin) ?>;
        const ADMIN_CSRF = <?= json_encode($csrf_akses) ?>;

        async function kirimAdmin(data) {
            const fd = new FormData();
            Object.entries(data).forEach(([k, v]) => {
                if (Array.isArray(v)) v.forEach(x => fd.append(k + '[]', x));
                else fd.append(k, v);
            });
            fd.append('csrf', ADMIN_CSRF);
            const res = await fetch(ADMIN_ENDPOINT, { method: 'POST', body: fd, credentials: 'same-origin' });
            return res.json();
        }

        // ---- Tema (kunci sama dengan halaman lain: rinfis_theme)
        function perbaruiIkonTema() {
            const gelap = document.documentElement.classList.contains('dark');
            const ikon = document.getElementById('theme-icon');
            ikon.classList.toggle('fa-moon', gelap);
            ikon.classList.toggle('fa-sun', !gelap);
        }
        function toggleDarkAdmin() {
            const gelap = document.documentElement.classList.toggle('dark');
            localStorage.setItem('rinfis_theme', gelap ? 'dark' : 'light');
            perbaruiIkonTema();
        }
        perbaruiIkonTema();

        // ---- PIN pertama
        async function simpanPinAdmin() {
            const pesan = document.getElementById('pesan-atur-pin');
            const tombol = document.getElementById('tombol-atur-pin');
            tombol.disabled = true;
            pesan.textContent = '';
            try {
                const data = await kirimAdmin({
                    aksi: 'atur_pin',
                    pin: document.getElementById('pin-baru').value.trim(),
                    pin2: document.getElementById('pin-baru2').value.trim()
                });
                if (data.success) { window.location.reload(); return; }
                pesan.textContent = data.message || 'Gagal menyimpan PIN.';
            } catch (e) {
                pesan.textContent = 'Tidak dapat menghubungi server.';
            }
            tombol.disabled = false;
        }

        // ---- Tombol uji owner
        function bukaModalUji() {
            const m = document.getElementById('modal-uji-owner');
            m.classList.remove('hidden'); m.classList.add('flex');
            document.getElementById('pesan-uji').textContent = '';
            const pin = document.getElementById('pin-uji');
            pin.value = '';
            setTimeout(() => pin.focus(), 50);
        }
        function tutupModalUji() {
            const m = document.getElementById('modal-uji-owner');
            m.classList.add('hidden'); m.classList.remove('flex');
        }
        async function kirimUjiOwner() {
            const pesan = document.getElementById('pesan-uji');
            const tombol = document.getElementById('tombol-uji');
            const pin = document.getElementById('pin-uji').value.trim();
            if (!pin) { pesan.textContent = 'Isi PIN admin.'; return; }
            tombol.disabled = true;
            pesan.textContent = '';
            try {
                const data = await kirimAdmin({ aksi: 'uji_owner', pin: pin });
                if (data.success) { window.location.href = data.redirect; return; }
                pesan.textContent = data.message || 'Gagal memulai uji.';
            } catch (e) {
                pesan.textContent = 'Tidak dapat menghubungi server.';
            }
            tombol.disabled = false;
        }
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') tutupModalUji(); });
    </script>
</body>
</html>
