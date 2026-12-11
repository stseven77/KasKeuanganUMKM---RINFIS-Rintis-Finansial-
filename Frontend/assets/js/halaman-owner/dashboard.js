// Buka / tutup sidebar HP. Overlay dan sidebar berlapis di atas nav bawah dan panel keranjang Kasir (lihat header.php);
// gulir halaman dikunci saat terbuka; toggleSidebar(true) = paksa tutup (dipakai Esc dan saat layar melebar).
function toggleSidebar(paksaTutup) {
    const sidebar = document.getElementById('mobile-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    if (!sidebar || !overlay) return;
    const buka = paksaTutup === true ? false : sidebar.classList.contains('-translate-x-full');
    sidebar.classList.toggle('-translate-x-full', !buka);
    overlay.classList.toggle('hidden', !buka);
    document.body.classList.toggle('overflow-hidden', buka);
}

// Esc menutup sidebar HP; sidebar / overlay otomatis tertutup bila layar melebar ke desktop (sidebar permanen).
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') toggleSidebar(true); });
window.matchMedia('(min-width: 768px)').addEventListener('change', (e) => { if (e.matches) toggleSidebar(true); });

// Kunci gulir halaman di belakang modal / sidebar yang terbuka (di HP halaman di belakang modal ikut tergulir).
// "Modal" = elemen `.fixed.inset-0` berlapis tinggi (z >= 40) yang sedang tampil dan bisa diketuk; setiap modal di proyek
// ini punya keadaan tertutup lewat `hidden` atau `pointer-events-none`, jadi tidak perlu mengubah satu per satu skripnya.
(function () {
    const SEL = '.fixed.inset-0';
    let jadwal = 0;

    function terbuka(el) {
        const cs = getComputedStyle(el);
        return cs.display !== 'none' && cs.visibility !== 'hidden' && cs.pointerEvents !== 'none' && (parseInt(cs.zIndex, 10) || 0) >= 40;
    }

    function sinkron() {
        jadwal = 0;
        document.body.classList.toggle('overflow-hidden', Array.from(document.querySelectorAll(SEL)).some(terbuka));
    }

    function tunda() {
        if (!jadwal) jadwal = requestAnimationFrame(sinkron);
    }

    new MutationObserver((daftar) => {
        if (daftar.some((m) => m.target.nodeType === 1 && m.target.matches(SEL))) tunda();
    }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['class', 'style'] });

    new MutationObserver(tunda).observe(document.body, { childList: true }); // modal yang ditambah / dihapus dinamis
    tunda();
})();

// Fungsi Toggle Dropdown Sidebar sesuai gaya cabang_toko.html
function toggleSidebarDropdown(menuId, arrowId) {
    const menu = document.getElementById(menuId);
    const arrow = document.getElementById(arrowId);
    if(menu) {
        menu.classList.toggle('hidden');
        if(arrow) {
            arrow.classList.toggle('rotate-180');
        }
    }
}

function bukaModalLainnya() {
    document.getElementById('modal-lainnya').classList.remove('hidden');
}

function tutupModalLainnya() {
    document.getElementById('modal-lainnya').classList.add('hidden');
}

// Ikon tema mengikuti tema yang tersimpan.
document.addEventListener('DOMContentLoaded', () => {
    const savedTheme = localStorage.getItem('rinfis_theme');
    const icon = document.getElementById('dark-mode-icon');
    if (savedTheme === 'dark') {
        if (icon) icon.className = "fa-solid fa-moon text-sm sm:text-base text-slate-300";
    } else {
        if (icon) icon.className = "fa-solid fa-sun text-sm sm:text-base text-amber-500";
    }
});

// 21-11-2026: seluruh logika khusus dashboard (data contoh cabang, grafik, simulasi, ekspor Excel di browser) DIHAPUS dari berkas ini.
// Berkas ini dimuat footer.php di SEMUA halaman owner, jadi hanya berisi yang dipakai bersama (sidebar, kunci gulir modal, dropdown,
// mode gelap, pilih toko). Grafik dashboard ada di dashboard_toko.js, unduh laporan di laporan.js.
// (Dulu baris `document.getElementById('salesChart').getContext(...)` di sini menimbulkan galat JS di setiap halaman selain dashboard.)

function toggleDarkMode() {
    const html = document.documentElement;
    const icon = document.getElementById('dark-mode-icon');
    if (html.classList.contains('dark')) {
        html.classList.remove('dark');
        localStorage.setItem('rinfis_theme', 'light');
        icon.className = "fa-solid fa-sun text-sm sm:text-base text-amber-500";
    } else {
        html.classList.add('dark');
        localStorage.setItem('rinfis_theme', 'dark');
        icon.className = "fa-solid fa-moon text-sm sm:text-base text-slate-300";
    }
}

// Header: toko aktif menjadi state global server-side.
function pilihTokoAktif(value) {
    if (!value) return;
    const tokoId = value.replace('toko_', '');
    const url = new URL(window.location.href);
    url.searchParams.set('toko_id', tokoId);
    window.location.href = url.toString();
}
