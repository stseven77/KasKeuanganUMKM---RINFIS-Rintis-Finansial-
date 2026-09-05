// ====================================================
// RIFA AI & UI INTERACTION SCRIPT
// ====================================================

function toggleSidebarDropdown(menuId, arrowId) {
    const menu = document.getElementById(menuId);
    const arrow = document.getElementById(arrowId);
    if (menu) {
        menu.classList.toggle('hidden');
        if (arrow) arrow.classList.toggle('rotate-180');
    }
}

function toggleSidebar() {
    const sidebar = document.getElementById('mobile-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    sidebar.classList.toggle('-translate-x-full');
    overlay.classList.toggle('hidden');
}

// ----------------------------------------------------
// LOGIKA RIFA AI FAQ CHATBOT
// ----------------------------------------------------
const aiChatMessages = document.getElementById('ai-chat-messages');
const aiUserInput = document.getElementById('ai-user-input');

const knowledgeBase = [
    {
        keywords: ['gratis', 'free', 'percuma', 'biaya'],
        answer: "Ya! RINFIS menyediakan <strong>Paket Free (Gratis) selamanya</strong> dengan batasan hingga 30 produk dan 200 transaksi per hari. Cocok untuk usaha rintisan atau UMKM skala kecil yang baru memulai."
    },
    {
        keywords: ['qr', 'order', 'pesan', 'meja', 'scan'],
        answer: "Fitur <strong>QR Order</strong> memungkinkan pelanggan memindai kode QR di meja untuk melihat menu dan memesan langsung dari ponsel mereka. Pesanan akan otomatis masuk ke sistem kasir tanpa perlu memanggil pelayan satu per satu (Tersedia mulai Paket Premium)."
    },
    {
        keywords: ['aman', 'hp', 'cloud', 'handphone', 'akses', 'online', 'laptop'],
        answer: "Sangat aman! Seluruh data transaksi dan stok tersimpan di server cloud terenkripsi. Anda bisa memantau laporan omzet dan mutasi barang secara real-time langsung melalui smartphone atau laptop di mana saja."
    },
    {
        keywords: ['bisnis', 'cabang', 'multi', 'toko', 'banyak', 'enterprise'],
        answer: "Untuk multi-cabang skala besar, Anda bisa memilih <strong>Paket Enterprise seharga Rp65.000/bulan</strong> yang mendukung hingga 10 toko sekaligus, produk tanpa batas, grafik penjualan, laporan per toko, serta multi-kasir."
    },
    {
        keywords: ['premium', 'harga', '50000', 'bayar', 'fitur'],
        answer: "<strong>Paket Premium</strong> tersedia seharga <strong>Rp50.000/bulan</strong> dengan produk & transaksi tanpa batas, stok otomatis, riwayat mutasi, QR Order, serta export Excel & PDF."
    },
    {
        keywords: ['cetak', 'struk', 'printer', 'thermal', 'bluetooth'],
        answer: "RINFIS mendukung pencetakan struk transaksi secara digital! Anda bisa langsung mendownload struk menggunakan printer thermal Bluetooth standar yang terhubung ke HP atau laptop Anda."
    },
    {
        keywords: ['stok', 'barang', 'gudang', 'mutasi', 'keluar'],
        answer: "Pengelolaan stok di RINFIS bersifat otomatis. Setiap kali terjadi transaksi penjualan, stok produk di sistem akan langsung terpotong secara akurat, lengkap dengan catatan riwayat mutasi barang masuk dan keluar."
    },
    {
        keywords: ['laporan', 'keuangan', 'excel', 'pdf', 'rekap', 'omzet'],
        answer: "Anda bisa mendownload laporan rekap penjualan, laba, dan transaksi kapan saja dalam format <strong>PDF atau Excel</strong> untuk memudahkan pembukuan atau audit keuangan bulanan."
    },
    {
        keywords: ['daftar', 'mulai', 'buat', 'akun', 'registrasi'],
        answer: "Cara mulainya sangat gampang! Cukup masukkan email Anda di kolom pendaftaran cepat di bagian bawah halaman ini atau klik tombol <strong>Coba Gratis</strong> di pojok kanan atas, dan toko Anda langsung siap digunakan dalam waktu kurang dari 2 menit."
    },
    {
        keywords: ['ganti', 'pindah', 'upgrade', 'downgrade', 'paket'],
        answer: "Tentu saja bisa! Anda bebas melakukan upgrade atau downgrade paket langganan kapan saja sesuai dengan perkembangan skala bisnis Anda tanpa khawatir kehilangan data toko."
    },
    {
        keywords: ['terima kasih', 'terimakasih', 'makasih', 'thanks', 'thx', 'atur nuhun', 'suwun', 'thankyou', 'thank you'],
        answer: "Sama-sama! Senang bisa membantu Anda. Jika ada hal lain seputar RINFIS atau fitur toko yang ingin ditanyakan lagi, jangan ragu untuk bilang ya! 😊"
    },
    {
        keywords: ['kasir', 'karyawan', 'staff', 'akses', 'pemilik', 'owner'],
        answer: "Pada Paket Bisnis dan Enterprise, Anda bisa mengatur hak akses yang berbeda antara <strong>Owner (Pemilik)</strong> dan <strong>Kasir</strong>. Pemilik memiliki kontrol penuh atas laporan keuangan & pengaturan toko, sementara kasir fokus melakukan input transaksi penjualan."
    },
    {
        keywords: ['riwayat mutasi', 'mutasi', 'mutasi barang', 'mutasi stok'],
        answer: "Riwayat mutasi adalah catatan lengkap atau log historis yang merekam setiap perubahan jumlah stok barang—baik penambahan (barang masuk dari supplier atau retur) maupun pengurangan (barang keluar karena penjualan atau rusak)—secara akurat dan transparan."
    },
    {
        keywords: ['mau tanya', 'ingin tanya', 'boleh tanya', 'nanya dong', 'halo mau tanya'],
        answer: "Tentu, silakan! Ada hal apa seputar RINFIS atau fitur kasir yang ingin Anda tanyakan? 😊"
    },
    {
        keywords: ['hmm baiklah', 'baiklah', 'ok deh', 'oke deh', 'oh begitu'],
        answer: "Baik! Jika nanti ada hal lain seputar RINFIS yang ingin didiskusikan atau ditanyakan lagi, jangan ragu untuk menyapa saya ya. Semoga harinya menyenangkan! 😊"
    },
    {
        keywords: ['halo', 'hai', 'pagi', 'siang', 'malam', 'rifa', 'asisten'],
        answer: "Halo juga! Saya RIFA, asisten virtual RINFIS. Ada hal spesifik seputar fitur kasir, harga, atau cara setup toko yang ingin Anda ketahui?"
    }
];

function getAiResponse(userQuery) {
    const query = userQuery.toLowerCase();
    for (let item of knowledgeBase) {
        for (let keyword of item.keywords) {
            if (query.includes(keyword)) {
                return item.answer;
            }
        }
    }
    return "Pertanyaan yang menarik! Untuk detail lebih mendalam seputar hal tersebut atau konsultasi langsung kebutuhan tokomu, kamu bisa klik ikon WhatsApp di pojok kanan bawah untuk terhubung langsung dengan tim support RINFIS ya! 😊";
}

function appendMessage(sender, text) {
    const isUser = sender === 'user';
    const wrapperDiv = document.createElement('div');
    wrapperDiv.className = `flex items-start space-x-3 ${isUser ? 'flex-row-reverse space-x-reverse' : ''}`;

    const avatarHTML = isUser
        ? `<div class="w-8 h-8 rounded-lg bg-indigo-700 text-white flex-shrink-0 flex items-center justify-center text-xs font-bold shadow"><i class="fa-solid fa-user"></i></div>`
        : `<div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 flex-shrink-0 flex items-center justify-center text-xs font-bold shadow border border-indigo-100 dark:border-slate-700"><img src="rifakece.png" alt="Profil RIFA AI" class="w-full h-full object-cover"></div>`;

    wrapperDiv.innerHTML = `
        ${avatarHTML}
        <div class="${isUser ? 'bg-indigo-600 text-white rounded-tr-none' : 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white border border-indigo-100 dark:border-slate-700 rounded-tl-none'} p-3 rounded-2xl shadow-sm max-w-[85%] leading-relaxed text-xs sm:text-sm">
            ${text}
        </div>
    `;
    aiChatMessages.appendChild(wrapperDiv);
    aiChatMessages.scrollTop = aiChatMessages.scrollHeight;
}

function handleAiSubmit(event) {
    event.preventDefault();
    const text = aiUserInput.value.trim();
    if (!text) return;

    appendMessage('user', text);
    aiUserInput.value = '';

    const typingId = 'typing-' + Date.now();
    const typingDiv = document.createElement('div');
    typingDiv.id = typingId;
    typingDiv.className = 'flex items-start space-x-3';
    typingDiv.innerHTML = `
        <div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 flex-shrink-0 flex items-center justify-center text-xs font-bold shadow border border-indigo-100 dark:border-slate-700">
            <img src="rifakece.png" alt="Profil RIFA AI" class="w-full h-full object-cover">
        </div>
        <div class="bg-white dark:bg-slate-800 text-slate-400 p-3 rounded-2xl rounded-tl-none border border-indigo-100 dark:border-slate-700 shadow-sm text-xs italic">
            RIFA sedang mengetik<span class="animate-pulse">...</span>
        </div>
    `;
    aiChatMessages.appendChild(typingDiv);
    aiChatMessages.scrollTop = aiChatMessages.scrollHeight;

    setTimeout(() => {
        document.getElementById(typingId).remove();
        const reply = getAiResponse(text);
        appendMessage('ai', reply);
    }, 800);
}

function askAiPreset(questionText) {
    aiUserInput.value = questionText;
    const fakeEvent = { preventDefault: () => { } };
    handleAiSubmit(fakeEvent);
}

function resetAiChat() {
    aiChatMessages.innerHTML = `
        <div class="flex items-start space-x-3">
            <div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 flex-shrink-0 flex items-center justify-center text-xs font-bold shadow border border-indigo-100 dark:border-slate-700">
                <img src="rifakece.png" alt="Profil RIFA AI" class="w-full h-full object-cover">
            </div>
            <div class="bg-white dark:bg-slate-800 text-slate-900 dark:text-white p-3 rounded-2xl rounded-tl-none border border-indigo-100 dark:border-slate-700 shadow-sm max-w-[85%] leading-relaxed text-xs sm:text-sm">
                Percakapan di-reset. Halo lagi! Ada yang bisa RIFA bantu seputar sistem RINFIS? ✨
            </div>
        </div>
    `;
}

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