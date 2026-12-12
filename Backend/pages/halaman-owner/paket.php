<?php
// pages/halaman-owner/paket.php
//
// Pilihan paket langganan untuk owner (tampilan sama dengan kartu harga di landing page). Paket yang sedang dipakai
// ditandai ("Paket Anda Saat Ini"), paket di atasnya menjadi tombol Upgrade dan paket di bawahnya tombol Turun Paket.
// Tombol memuat WhatsApp admin dengan pesan otomatis: paket + durasi (1 bulan / 6 bulan / 1 tahun) + identitas akun.
// Terbuka untuk semua akun toko (HalamanService::UMUM); hanya owner yang bisa memesan.
// Variabel dari header.php: $user_data, $nama_user, $role_user, $paket_user, $paket_info.

require_once __DIR__ . '/../../include/halaman-owner/header.php';

use App\Services\Akses\PaketService;

$h = static fn ($teks): string => htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');

$wa_nomor = '628112224984';
$boleh_pesan = ($role_user === 'owner');
$email_akun = (string)($user_data['email'] ?? '');

// Urutan paket + isi kartu (sama dengan landing page). Harga diambil dari PaketService supaya selalu sinkron.
$kartu = [
    'free' => [
        'ikon' => '🌱', 'deskripsi' => 'Cocok untuk usaha rintisan atau UMKM skala kecil yang baru memulai.',
        'fitur' => ['1 Toko', '200 Transaksi / hari', 'Kasir, Produk & Stok Otomatis', 'Bahan Baku & Resep'],
    ],
    'starter' => [
        'ikon' => '🚀', 'deskripsi' => 'Untuk usaha berkembang yang butuh otomatisasi stok awal.',
        'fitur' => ['1 Toko', 'Transaksi Tidak Terbatas', 'QR Order untuk Pelanggan', 'Stok Otomatis & Resep'],
    ],
    'premium' => [
        'ikon' => '⭐', 'deskripsi' => 'Fitur lengkap untuk bisnis yang sedang berkembang pesat.',
        'fitur' => ['Transaksi Tidak Terbatas', 'QR Order untuk Pelanggan', 'Halaman Riwayat (Transaksi, Mutasi Kas, Stok)'],
        'populer' => true,
    ],
    'bisnis' => [
        'ikon' => '🏢', 'deskripsi' => 'Solusi maksimal untuk multi-cabang dan manajemen profesional.',
        'fitur' => ['Maks. 5 Toko (Multi Cabang)', 'Dashboard Multi Cabang', 'Manajemen Staf (Owner Cabang & Karyawan)', 'Semua fitur Premium'],
    ],
    'enterprise' => [
        'ikon' => '🌈', 'deskripsi' => 'Skala enterprise lengkap untuk manajemen multi-cabang skala besar.',
        'fitur' => ['Maks. 10 Toko (Multi Cabang)', 'Penjaga Pusat', 'Data Perusahaan & Target Pusat', 'Semua fitur Bisnis'],
    ],
];

$urutan = array_keys($kartu);
$posisi_aktif = array_search($paket_user, $urutan, true);   // false untuk paket custom
$paket_custom = ($paket_user === 'custom');

$rupiah = static fn (int $n): string => 'Rp' . number_format($n, 0, ',', '.');

$identitas = trim($nama_user . ($email_akun !== '' ? ' (' . $email_akun . ')' : ''));
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 space-y-8">

    <div class="text-center max-w-3xl mx-auto">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Paket Langganan 🎯</h1>
        <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
            Paket Anda saat ini:
            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-900">
                <i class="fa-solid fa-crown text-yellow-500"></i> <?= $h($paket_info['label']) ?>
            </span>
        </p>
        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Pilih paket dan durasi, lalu lanjutkan pemesanan lewat WhatsApp admin RINFIS.</p>
    </div>

    <?php if ($paket_custom): ?>
    <div class="max-w-3xl mx-auto rounded-2xl border border-indigo-200 dark:border-indigo-900 bg-indigo-50/60 dark:bg-indigo-950/30 p-4 text-sm text-slate-700 dark:text-slate-200 text-center">
        <i class="fa-solid fa-wand-magic-sparkles text-indigo-600 dark:text-indigo-400 mr-1"></i>
        Anda memakai <strong>paket Custom</strong> yang diatur khusus oleh admin. Untuk mengubahnya, hubungi admin RINFIS lewat WhatsApp.
    </div>
    <?php endif; ?>

    <?php if (!$boleh_pesan): ?>
    <div class="max-w-3xl mx-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-4 text-xs text-slate-600 dark:text-slate-300 text-center">
        Paket diatur oleh owner toko. Hubungi owner Anda jika ingin mengubah paket.
    </div>
    <?php endif; ?>

    <div class="flex overflow-x-auto gap-6 pb-6 -my-4 py-4 snap-x snap-mandatory px-2 -mx-2">
        <?php foreach ($kartu as $kunci => $k):
            $label = PaketService::label($kunci);
            $harga = PaketService::harga($kunci);
            $aktif = ($kunci === $paket_user);
            $posisi = array_search($kunci, $urutan, true);
            $lebih_tinggi = ($posisi_aktif !== false && $posisi > $posisi_aktif);
            $berbayar = $harga > 0;
            $populer = !empty($k['populer']);

            $kelas_kartu = 'bg-white dark:bg-slate-800 border border-indigo-100 dark:border-slate-700';
            if ($aktif) {
                $kelas_kartu = 'bg-indigo-50/70 dark:bg-indigo-950/40 border-2 border-emerald-500 dark:border-emerald-400 ring-4 ring-emerald-500/10';
            } elseif ($populer) {
                $kelas_kartu = 'bg-white dark:bg-slate-800 border-2 border-indigo-600 dark:border-indigo-500';
            }
        ?>
        <div class="relative min-w-[280px] sm:min-w-[300px] flex-1 snap-start rounded-2xl p-6 shadow-sm flex flex-col justify-between <?= $kelas_kartu ?>"
             data-paket="<?= $h($kunci) ?>" data-label="<?= $h($label) ?>" data-base-price="<?= (int)$harga ?>"
             data-aktif="<?= $aktif ? '1' : '0' ?>" data-arah="<?= $aktif ? 'aktif' : ($lebih_tinggi ? 'upgrade' : 'turun') ?>">

            <?php if ($aktif): ?>
            <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 bg-emerald-600 text-white text-xs font-bold uppercase tracking-wider py-1 px-3 rounded-full shadow whitespace-nowrap">
                <i class="fa-solid fa-circle-check mr-1"></i> Paket Anda Saat Ini
            </div>
            <?php elseif ($populer): ?>
            <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 bg-indigo-600 text-white text-xs font-bold uppercase tracking-wider py-1 px-3 rounded-full shadow whitespace-nowrap">🔥 Terpopuler</div>
            <?php endif; ?>

            <div>
                <div class="text-sm font-semibold uppercase tracking-wider mb-2 <?= ($aktif || $populer) ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-600 dark:text-slate-300' ?>">
                    <?= $k['ikon'] ?> <?= $h($label) ?>
                </div>
                <?php if ($berbayar): ?>
                <div class="text-3xl font-extrabold text-slate-900 dark:text-white mb-1">
                    <span class="price-display"><?= $rupiah($harga) ?></span>
                    <span class="text-sm font-normal text-slate-600 dark:text-slate-300 billing-cycle">/ bulan</span>
                </div>
                <p class="text-xs text-indigo-600 dark:text-indigo-400 font-medium mb-4 discount-note">Harga Normal</p>
                <?php else: ?>
                <div class="text-3xl font-extrabold text-slate-900 dark:text-white mb-1">Rp0 <span class="text-sm font-normal text-slate-600 dark:text-slate-300">/ selamanya</span></div>
                <p class="text-xs text-indigo-600 dark:text-indigo-400 font-medium mb-4">Gratis Tanpa Komitmen</p>
                <?php endif; ?>
                <p class="text-sm text-slate-700 dark:text-slate-200 mb-6"><?= $h($k['deskripsi']) ?></p>
                <ul class="space-y-3.5 text-sm text-slate-800 dark:text-slate-200 mb-8">
                    <?php foreach ($k['fitur'] as $f): ?>
                    <li class="flex items-center"><i class="fa-solid fa-check text-indigo-600 dark:text-indigo-400 mr-3"></i> <?= $h($f) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div>
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">
                        <?= $berbayar ? 'Pilih Durasi' : 'Durasi Langganan' ?>
                    </label>
                    <?php if ($berbayar): ?>
                    <div class="relative">
                        <select class="duration-select w-full text-xs py-2.5 pl-3 pr-8 rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 text-slate-900 dark:text-white appearance-none focus:outline-none focus:ring-2 focus:ring-indigo-600 cursor-pointer">
                            <option value="1">1 Bulan (Normal)</option>
                            <option value="6">6 Bulan (Hemat 10%)</option>
                            <option value="12">1 Tahun (Hemat 15%)</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2.5 text-slate-500 dark:text-slate-400">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                        </div>
                    </div>
                    <div class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 mt-1.5 total-payment-display">
                        Total Tagihan: <?= $rupiah($harga) ?> / 1 bulan
                    </div>
                    <?php else: ?>
                    <select disabled class="w-full text-xs py-2.5 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700/60 text-slate-500 dark:text-slate-400 cursor-not-allowed">
                        <option>Selamanya Gratis</option>
                    </select>
                    <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-1.5 font-medium">Total: Rp0 / bulan</div>
                    <?php endif; ?>
                </div>

                <?php if ($aktif): ?>
                <span class="block w-full py-3 px-4 rounded-xl bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 font-semibold text-center text-sm cursor-default">
                    <i class="fa-solid fa-circle-check mr-1"></i> Paket Aktif
                </span>
                <?php elseif (!$boleh_pesan): ?>
                <span class="block w-full py-3 px-4 rounded-xl bg-slate-100 dark:bg-slate-700/60 text-slate-400 dark:text-slate-500 font-semibold text-center text-sm cursor-not-allowed">Hanya Owner</span>
                <?php else: ?>
                <a href="#" data-wa-tombol target="_blank" rel="noopener noreferrer"
                   class="block w-full py-3 px-4 rounded-xl <?= $lebih_tinggi ? 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-md' : 'bg-indigo-50 dark:bg-slate-700 hover:bg-indigo-100 dark:hover:bg-slate-600 text-indigo-700 dark:text-indigo-300' ?> font-semibold text-center text-sm transition">
                    <i class="fa-brands fa-whatsapp mr-1"></i>
                    <?= $lebih_tinggi || $posisi_aktif === false ? 'Upgrade ke ' : 'Turun ke ' ?><?= $h($label) ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
    // Tabel perbandingan paket: dibaca langsung dari PaketService supaya selalu sama dengan aturan sistem.
    $kolom_paket = ['free', 'starter', 'premium', 'bisnis', 'enterprise'];
    $baris_banding = [
        ['Harga per Bulan', static fn (string $p): string => PaketService::harga($p) > 0 ? $rupiah(PaketService::harga($p)) : 'Gratis'],
        ['Jumlah Toko', static fn (string $p): string => PaketService::maksToko($p) > 1 ? 'Maks. ' . PaketService::maksToko($p) : '1'],
        ['Transaksi Kasir per Hari', static fn (string $p): string => PaketService::batasTransaksiHarian($p) === null ? 'Tidak terbatas' : PaketService::batasTransaksiHarian($p) . ' / hari'],
        ['Kasir, Produk, Bahan Baku, Stok Otomatis & Resep', static fn (string $p): bool => true],
        ['Diskon, Desain Struk, Akun Pembayaran & Tagihan', static fn (string $p): bool => true],
        ['QR Order untuk Pelanggan Memesan', static fn (string $p): bool => PaketService::punyaFitur($p, PaketService::FITUR_QR_ORDER)],
        ['Halaman Riwayat (Riwayat Transaksi, Mutasi Kas, Riwayat Stok)', static fn (string $p): bool => PaketService::punyaFitur($p, PaketService::FITUR_RIWAYAT)],
        ['Manajemen Staf (Owner Cabang & Karyawan)', static fn (string $p): bool => PaketService::punyaFitur($p, PaketService::FITUR_MULTI_KASIR)],
        ['Dashboard Multi Cabang & Tambah Cabang', static fn (string $p): bool => PaketService::punyaFitur($p, PaketService::FITUR_DASHBOARD_GABUNGAN)],
        ['Penjaga Pusat', static fn (string $p): bool => PaketService::bolehPenjagaPusat($p)],
        ['Data Perusahaan (detail perusahaan)', static fn (string $p): bool => PaketService::punyaDataPerusahaan($p)],
    ];
    ?>
    <section class="rounded-2xl bg-white dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 overflow-hidden shadow-sm">
        <div class="p-5 bg-indigo-50/50 dark:bg-slate-700/50 border-b border-indigo-100 dark:border-slate-700">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Perbandingan Fitur Lengkap</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="border-b border-indigo-100 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-indigo-50/30 dark:bg-slate-800/80">
                        <th class="py-3.5 px-5 font-semibold">Fitur</th>
                        <?php foreach ($kolom_paket as $kp): ?>
                        <th class="py-3.5 px-5 font-semibold text-center <?= $kp === $paket_user ? 'text-emerald-600 dark:text-emerald-400' : '' ?>">
                            <?= $h(PaketService::label($kp)) ?><?= $kp === $paket_user ? ' <span class="block text-[10px] font-bold uppercase">Paket Anda</span>' : '' ?>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700 text-slate-800 dark:text-slate-200">
                    <?php foreach ($baris_banding as [$nama_baris, $nilai]): ?>
                    <tr>
                        <td class="py-3.5 px-5 font-medium"><?= $h($nama_baris) ?></td>
                        <?php foreach ($kolom_paket as $kp):
                            $v = $nilai($kp);
                            $sorot = ($kp === $paket_user) ? 'bg-emerald-50/60 dark:bg-emerald-950/20' : '';
                        ?>
                        <td class="py-3.5 px-5 text-center <?= $sorot ?>">
                            <?php if ($v === true): ?><span class="text-indigo-600 dark:text-indigo-400 font-bold">✓</span>
                            <?php elseif ($v === false): ?><span class="text-slate-400">✕</span>
                            <?php else: ?><?= $h($v) ?><?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="px-5 py-4 text-xs text-slate-500 dark:text-slate-400 border-t border-indigo-100 dark:border-slate-700">
            Paket Bisnis mendukung multi cabang dan staf (Owner Cabang &amp; Karyawan), tetapi tidak dapat menambah atau memiliki Penjaga Pusat:
            peran itu khusus Enterprise dan Custom. Paket Custom disusun khusus oleh admin sesuai kebutuhan.
        </p>
    </section>
</main>

<script>
(function () {
    const WA_NOMOR = '<?= $h($wa_nomor) ?>';
    const PAKET_SAAT_INI = <?= json_encode($paket_info['label'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const IDENTITAS = <?= json_encode($identitas, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const rp = (n) => 'Rp' + Math.round(n).toLocaleString('id-ID');

    function perbarui(card) {
        const dasar = parseFloat(card.dataset.basePrice) || 0;
        const pilih = card.querySelector('.duration-select');
        const bulan = pilih ? parseInt(pilih.value, 10) : 1;
        const diskon = bulan === 12 ? 0.15 : (bulan === 6 ? 0.10 : 0);
        const perBulan = dasar * (1 - diskon);
        const total = Math.round(perBulan * bulan);
        const durasi = bulan === 12 ? '1 tahun' : bulan + ' bulan';

        if (pilih) {
            card.querySelector('.price-display').textContent = rp(perBulan);
            card.querySelector('.billing-cycle').textContent = bulan === 1 ? '/ bulan' : (bulan === 6 ? '/ bulan (ditagih 6 bln)' : '/ bulan (ditagih 1 thn)');
            card.querySelector('.discount-note').textContent = bulan === 1 ? 'Harga Normal'
                : 'Diskon ' + (diskon * 100) + '% Hemat ' + rp(dasar * bulan * diskon);
            card.querySelector('.total-payment-display').textContent = 'Total Tagihan: ' + rp(total) + ' / ' + (bulan === 12 ? '1 tahun' : bulan + ' bulan');
        }

        const tombol = card.querySelector('[data-wa-tombol]');
        if (!tombol) return;

        const label = card.dataset.label;
        const arah = card.dataset.arah === 'upgrade' ? 'upgrade' : 'ganti';
        let pesan = 'halo, saya mau ' + (arah === 'upgrade' ? 'upgrade' : 'berlangganan') + ' paket ' + label;
        pesan += dasar > 0 ? ' selama ' + durasi : '';
        pesan += ' (paket saat ini: ' + PAKET_SAAT_INI + ')';
        if (IDENTITAS) pesan += '. Akun: ' + IDENTITAS;
        tombol.href = 'https://wa.me/' + WA_NOMOR + '?text=' + encodeURIComponent(pesan);
    }

    document.querySelectorAll('[data-base-price]').forEach((card) => {
        const pilih = card.querySelector('.duration-select');
        if (pilih) pilih.addEventListener('change', () => perbarui(card));
        perbarui(card);
    });
})();
</script>

<?php require_once __DIR__ . '/../../include/halaman-owner/footer.php'; ?>
