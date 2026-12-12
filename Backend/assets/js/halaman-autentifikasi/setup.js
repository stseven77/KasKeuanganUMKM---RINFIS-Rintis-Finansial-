let accountIndex = 1;

// Tambah baris input akun secara dinamis
function addAccountRow() {
    const container = document.getElementById('accounts-container');
    const newRow = document.createElement('div');
    newRow.className = 'account-row p-4 rounded-xl border border-indigo-100 bg-slate-50/50 relative space-y-3';
    
    newRow.innerHTML = `
        <button type="button" onclick="removeAccountRow(this)" class="absolute top-2 right-2 text-red-500 hover:text-red-700 text-xs px-2 py-1"><i class="fa-solid fa-trash"></i> Hapus</button>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-semibold">Nama Akun *</label>
                <input type="text" name="akun[${accountIndex}][nama_akun]" required placeholder="cth: Bank BCA / OVO" class="w-full px-3 py-2 rounded-lg border text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold">Jenis *</label>
                <select name="akun[${accountIndex}][jenis]" class="w-full px-3 py-2 rounded-lg border text-sm">
                    <option value="tunai">Tunai</option>
                    <option value="bank">Bank</option>
                    <option value="e-wallet">E-Wallet</option>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-semibold">No. Rekening / No HP</label>
                <input type="text" name="akun[${accountIndex}][nomor_rekening]" placeholder="Opsional" class="w-full px-3 py-2 rounded-lg border text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold">Nama Pemilik</label>
                <input type="text" name="akun[${accountIndex}][nama_pemilik]" placeholder="Opsional" class="w-full px-3 py-2 rounded-lg border text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold">Saldo Awal (Rp)</label>
                <input type="number" name="akun[${accountIndex}][saldo]" value="0" data-rupiah="desimal" class="w-full px-3 py-2 rounded-lg border text-sm">
            </div>
        </div>
    `;
    
    container.appendChild(newRow);

    // Saldo awal berformat rupiah (assets/js/umum/rupiah.js); nilai yang dikirim tetap angka mentah.
    if (window.Rupiah) {
        window.Rupiah.pasangSemua(newRow);
    }

    accountIndex++;
}

// Hapus baris akun
function removeAccountRow(btn) {
    const row = btn.closest('.account-row');
    row.remove();
}

document.addEventListener('DOMContentLoaded', function () {
    const setupForm = document.getElementById('setup-form');
    const submitBtn = document.getElementById('submit-btn');
    const btnText = document.getElementById('btn-text');
    const btnIcon = document.getElementById('btn-icon');

    if (setupForm) {
        setupForm.addEventListener('submit', async function (e) {
            e.preventDefault();

            submitBtn.disabled = true;
            const originalText = btnText ? btnText.textContent : 'Menyimpan...';
            if (btnText) btnText.textContent = 'Menyimpan Toko...';
            if (btnIcon) btnIcon.className = 'fa-solid fa-spinner fa-spin text-xs';

            const formData = new FormData(this);
            const url = '../../process/autentifikasi/setup_process.php';

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: formData
                });

                const rawText = await response.text();

                let result;
                try {
                    result = JSON.parse(rawText);
                } catch (jsonErr) {
                    console.error("Respon Server Mentah:", rawText);
                    alert("Respon Server Tidak Valid:\n" + rawText.substring(0, 300));
                    return;
                }

                if (result.success) {
                    window.location.replace(result.redirect || '../halaman-owner/halaman-toko/dashboard.php');
                } else {
                    alert(result.message || 'Gagal menyimpan data.');
                }

            } catch (err) {
                console.error("AJAX Error:", err);
                alert('Gagal terhubung ke server.');
            } finally {
                submitBtn.disabled = false;
                if (btnText) btnText.textContent = originalText;
                if (btnIcon) btnIcon.className = 'fa-solid fa-arrow-right text-xs';
            }
        });
    }
});