        // Menu ponsel/tablet (<details>): tutup otomatis setelah salah satu tautan diklik
        document.querySelectorAll('header details a').forEach((tautan) => {
            tautan.addEventListener('click', () => {
                const menu = tautan.closest('details');
                if (menu) menu.removeAttribute('open');
            });
        });

        const themeToggleBtn = document.getElementById('theme-toggle');
        const themeIcon = document.getElementById('theme-icon');
        const htmlRoot = document.getElementById('html-root');

        // Pengecekan saved preference localStorage jika ada
        if (localStorage.getItem('rinfis_theme') === 'dark') {
            htmlRoot.classList.remove('light');
            htmlRoot.classList.add('dark');
            themeIcon.classList.remove('fa-sun', 'text-amber-500');
            themeIcon.classList.add('fa-moon', 'text-indigo-300');
        }

        themeToggleBtn.addEventListener('click', () => {
            if (htmlRoot.classList.contains('light')) {
                htmlRoot.classList.remove('light');
                htmlRoot.classList.add('dark');
                themeIcon.classList.remove('fa-sun', 'text-amber-500');
                themeIcon.classList.add('fa-moon', 'text-indigo-300');
                localStorage.setItem('rinfis_theme', 'dark');
            } else {
                htmlRoot.classList.remove('dark');
                htmlRoot.classList.add('light');
                themeIcon.classList.remove('fa-moon', 'text-indigo-300');
                themeIcon.classList.add('fa-sun', 'text-amber-500');
                localStorage.setItem('rinfis_theme', 'light');
            }
        });

        // Logika Kalkulator Komprehensif
        const transaksiInput = document.getElementById('transaksi');
        const avgHargaInput = document.getElementById('avgHarga');
        const hppRateInput = document.getElementById('hppRate');
        const manualHoursInput = document.getElementById('manualHours');
        const errorRateInput = document.getElementById('errorRate');

        const resultOmzet = document.getElementById('resultOmzet');
        const resultProfit = document.getElementById('resultProfit');
        const resultLoss = document.getElementById('resultLoss');
        const resultTime = document.getElementById('resultTime');

        function calculateBusinessMetrics() {
            let transaksi = parseFloat(transaksiInput.value) || 0;
            let avgHarga = parseFloat(avgHargaInput.value) || 0;
            let hppRate = parseFloat(hppRateInput.value) || 0;
            let manualHours = parseFloat(manualHoursInput.value) || 0;
            let errorRate = parseFloat(errorRateInput.value) || 0;

            let monthlyOmzet = transaksi * avgHarga * 30;
            let monthlyProfit = monthlyOmzet * ((100 - hppRate) / 100);
            let monthlyLoss = monthlyOmzet * (errorRate / 100);
            let monthlyHours = manualHours * 30;

            resultOmzet.textContent = "Rp " + Math.round(monthlyOmzet).toLocaleString('id-ID');
            resultProfit.textContent = "Rp " + Math.round(monthlyProfit).toLocaleString('id-ID');
            resultLoss.textContent = "Rp " + Math.round(monthlyLoss).toLocaleString('id-ID');
            resultTime.textContent = Math.round(monthlyHours) + " Jam/bulan";
        }

        transaksiInput.addEventListener('input', calculateBusinessMetrics);
        avgHargaInput.addEventListener('input', calculateBusinessMetrics);
        hppRateInput.addEventListener('input', calculateBusinessMetrics);
        manualHoursInput.addEventListener('input', calculateBusinessMetrics);
        errorRateInput.addEventListener('input', calculateBusinessMetrics);

        calculateBusinessMetrics();

        // ----------------------------------------------------
        // LOGIKA RIFA AI FAQ CHATBOT (DIPERBARUI)
        // ----------------------------------------------------
        const aiChatMessages = document.getElementById('ai-chat-messages');
        const aiUserInput = document.getElementById('ai-user-input');

        // Basis Pengetahuan (Knowledge Base) untuk RIFA AI yang Diperbarui
        const knowledgeBase = [
            {
                keywords: ['gratis', 'free', 'percuma', 'biaya'],
                answer: "Ya! RINFIS menyediakan <strong>Paket Free (Gratis) selamanya</strong> dengan batasan hingga 30 produk dan 200 transaksi per hari. Cocok untuk usaha rintisan atau UMKM skala kecil yang baru memulai."
            },
            {
                keywords: ['qr', 'order', 'pesan', 'meja', 'scan'],
                answer: "Fitur <strong>QR Order</strong> memungkinkan pelanggan memindai kode QR di meja untuk melihat menu dan memesan langsung dari ponsel mereka. Pesanan akan otomatis masuk ke sistem kasir tanpa perlu memanggil pelayan satu per satu (Tersedia mulai Paket Starter)."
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
            return "Pertanyaan yang menarik! Untuk detail lebih mendalam seputar hal tersebut atau konsultasi langsung kebutuhan tokomu, kamu bisa klik tombol WhatsApp di pojok kanan bawah untuk terhubung langsung dengan tim support RINFIS ya! 😊";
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
                <div class="${isUser ? 'bg-indigo-600 text-white rounded-tr-none' : 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white border border-indigo-100 dark:border-slate-700 rounded-tl-none'} p-4 rounded-2xl shadow-sm max-w-[85%] leading-relaxed text-sm">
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

            // Tampilkan animasi "Sedang mengetik..." sebentar agar natural
            const typingId = 'typing-' + Date.now();
            const typingDiv = document.createElement('div');
            typingDiv.id = typingId;
            typingDiv.className = 'flex items-start space-x-3';
            typingDiv.innerHTML = `
                <div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 flex-shrink-0 flex items-center justify-center text-xs font-bold shadow border border-indigo-100 dark:border-slate-700">
                    <img src="rifakece.png" alt="Profil RIFA AI" class="w-full h-full object-cover">
                </div>
                <div class="bg-white dark:bg-slate-800 text-slate-400 p-4 rounded-2xl rounded-tl-none border border-indigo-100 dark:border-slate-700 shadow-sm text-xs italic">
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
            // Kirim otomatis
            const fakeEvent = { preventDefault: () => { } };
            handleAiSubmit(fakeEvent);
        }

        function resetAiChat() {
            aiChatMessages.innerHTML = `
                <div class="flex items-start space-x-3">
                    <div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 flex-shrink-0 flex items-center justify-center text-xs font-bold shadow border border-indigo-100 dark:border-slate-700">
                        <img src="rifakece.png" alt="Profil RIFA AI" class="w-full h-full object-cover">
                    </div>
                    <div class="bg-white dark:bg-slate-800 text-slate-900 dark:text-white p-4 rounded-2xl rounded-tl-none border border-indigo-100 dark:border-slate-700 shadow-sm max-w-[85%] leading-relaxed">
                        Percakapan di-reset. Halo lagi! Ada yang bisa RIFA bantu seputar sistem RINFIS? ✨
                    </div>
                </div>
            `;
        }

        // Simulasi Quick Signup Form
        function handleQuickSignup(event) {
            event.preventDefault();
            const email = document.getElementById('quickEmail').value.trim();
            const alertBox = document.getElementById('signupAlert');

            if (email) {
                alertBox.classList.remove('hidden');
                setTimeout(() => {
                    window.location.href = '../halaman-autentifikasi/login.php?email=' + encodeURIComponent(email);
                }, 1500);
            }
        }