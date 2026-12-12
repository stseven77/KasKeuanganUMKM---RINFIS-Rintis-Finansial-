# tools/ (hanya untuk pengembangan, JANGAN diunggah ke hosting)

Pemeriksa statis untuk PHP karena sandbox tanpa PHP. Butuh Python 3 dan `pip install pygments`.
Jalankan dari folder proyek (argumen pertama = folder proyek):

    python3 tools/phpscan.py .          # kurung, kelas/metode, jumlah argumen, use, SQL placeholder, metode menganggur
    python3 tools/jangkau.py .          # keterjangkauan: metode/kelas app/ yang tak terpanggil dari process/pages/include
    python3 tools/indeks.py .           # tabel endpoint & kelas untuk database/INDEKS.md
    python3 tools/jalur.py .            # path require __DIR__ dan semua rujukan process/ (form action, fetch, tautan) menuju berkas yang ada; sejak 19-11-2026 juga ../process/ di assets/ dan include/ (JS, modal) dipecahkan dari SETIAP halaman pemuatnya

`jalur.py` memuat daftar `DIKETAHUI` (temuan yang sudah dicatat dan sengaja dibiarkan); sisanya harus 0.

Batas: membaca teks kode, tidak menjalankan PHP. Kesalahan yang baru muncul saat runtime
(tipe data, hasil SQL) tidak terdeteksi, jadi daftar tes di Progress/*.md tetap wajib.

## tools/uji/ (09-11-2026)

Uji perilaku fitur Feedback Pelanggan. Butuh Python 3; dua yang terakhir juga butuh `pip install playwright` + `playwright install chromium`. Semua dijalankan dari folder proyek:

    python3 tools/uji/uji_feedback_sql.py .      # SQL FeedbackRepository di sqlite (skema dari PDF phpMyAdmin): isolasi toko, JOIN, dedup, placeholder unik
    python3 tools/uji/uji_feedback_kasir.py .    # kasir.js + markup modalSuccess asli kasir.php di Chromium, endpoint di-mock
    python3 tools/uji/uji_feedback_publik.py .   # pesan_makanan.js di Chromium, status pesanan di-mock bertahap

Batas: PHP-nya sendiri tidak dijalankan (sandbox tanpa PHP); endpoint di-mock, jadi yang diuji adalah SQL dan JavaScript, bukan Controller / Service.

Tambahan lanjutan 09-11-2026:

    python3 tools/uji/uji_sidebar_lapisan.py .   # urutan lapisan HP: sidebar di atas nav bawah dan keranjang Kasir (shim CSS dari kelas asli)
    python3 tools/uji/uji_gulir_modal.py .       # penguncian gulir otomatis di belakang modal / sidebar (dashboard.js)
    python3 tools/mobile_scan.py . [-v]          # pemindai statis pola masalah HP (tabel tanpa gulir, modal tanpa batas tinggi, vh, input kecil, tombol kecil)

`uji_feedback_kasir.py` kini juga menguji aturan rating (hanya selesai + lunas; QR Order tidak di Kasir; Panggil & Rating; Tidak ada rating) dan aturan edit pesanan (menunggu bebas, diproses hanya tambah, selesai terkunci) memakai fungsi keranjang asli dari `kasir.php`.


Tambahan 11-11-2026 (lanjutan):

    python3 tools/uji/uji_multicabang_sql.py .   # sifat query Multi Cabang di sqlite: isolasi antar owner (feedback gabungan, staf per toko), agregasi per cabang, jendela omzet 7 hari; juga memeriksa kerangka SQL di berkas PHP belum berubah

Fungsi khusus MySQL (`FIELD`, `CURDATE`, `DATEDIFF`, `DATE_SUB`) diganti padanan sqlite di uji ini; yang diuji logikanya, bukan fungsi MySQL-nya.

Tambahan 18-11-2026:

    python3 tools/uji/uji_gabung_tagihan_sql.py .   # SQL penggabungan tagihan_pembayaran ke tabel tagihan di sqlite: perintah salin dari berkas migrasi dijalankan apa adanya (aman diulang, yatim tidak ikut), kerangka query TagihanRepository masih sama dengan yang diuji, baris pembayaran tidak masuk daftar / ringkasan, hapus ikut menghapus riwayat

Batas: sqlite, bukan MySQL; INSERT ... SELECT dari tabel yang sama dan DELETE self-join di MySQL belum dijalankan di sandbox.

Tambahan 19-11-2026:

    python3 tools/uji/uji_resep_universal_sql.py .  # SQL resep universal di sqlite: pernyataan salin dari berkas migrasi dijalankan apa adanya (aman diulang, setengah jadi tanpa komponen tidak dipindah, konversi menunjuk resep_item yang benar, semua selisih = 0), kerangka query ResepRepository / KetersediaanService / StokService / BahanService / PemesananRepository masih sama dengan yang diuji, aturan satu target satu resep, RESTRICT komponen
    python3 tools/uji/uji_modal_bahan_resep.py .    # modal Tambah / Edit Bahan Baku (markup + JS asli) di Chromium: resep opsional, array form sejajar, validasi bahan dobel / jumlah kosong / hasil 0, edit bahan beresep (satuan terkunci, ringkasan), bahan baru cepat, Escape

`uji_konversi_setengah_jadi.py` dihapus bersama modal Setengah Jadi. Batas sama seperti di atas: PHP (ResepService, BahanBakuService, StokService) tidak dijalankan di sandbox; yang diuji adalah SQL dan JavaScript.

Tambahan 21-11-2026 (target penjualan, dashboard nyata, unduh laporan):

    python3 tools/uji/uji_target_dashboard_laporan_sql.py .   # SQL ASLI (diekstrak dari berkas PHP oleh ekstrak_sql_php.py, bukan salinan) di sqlite: progres target (seluruh toko / kategori / produk, batas tanggal inklusif, pesanan dan baris detail batal tidak dihitung, isolasi toko), semua query dashboard (omzet, arus kas dengan pembalikan dipisah, komposisi bayar, pelanggan kembali, jam teramai, terlaris, aktivitas, staf, deret grafik per jam / hari / bulan), semua query laporan untuk BANYAK toko (daftar IN, periode inklusif, batas baris + 1, tidak bocor ke owner lain); juga memastikan DDL target_penjualan di migrasi identik dengan yang diminta
    python3 tools/uji/uji_laporan_dokumen.py . [folder_keluaran]   # penulis PDF / XLSX: SALINAN algoritma PHP (ZipPenulis, XlsxLaporan, PdfLaporan, FormatLaporan; lebar huruf dibaca dari FontHelvetica.php asli) dalam Python, hasilnya diuji pembaca independen: zipfile (CRC), openpyxl (tab, tipe sel, rumus Total, filter, pane beku, judul cetak), LibreOffice (membuka xlsx), pypdf mode ketat (xref sah), pdfplumber (margin, halaman, teks), pdftotext, pdftoppm; satu topik per halaman baru + judul kolom diulang + "Halaman i dari N". Dengan folder_keluaran, berkas contoh dan PNG halaman disimpan di sana
    python3 tools/uji/uji_dashboard_laporan_js.py .            # JS ASLI di Chromium, endpoint di-mock: laporan.js (preset periode dari hari server, validasi klien tanpa permintaan jaringan, parameter permintaan, unduhan + nama berkas, galat JSON di modal, mode semua tanpa toko_id, Escape / klik latar) dan dashboard_toko.js (data tanam, ganti metrik tanpa permintaan, rentang diminta sekali lalu cache, galat endpoint, respons lama yang terlambat diabaikan); Chart.js diganti kelas tiruan karena CDN tidak ada offline
    python3 tools/uji/uji_diskon_mesin.py .                    # logika DiskonMesin (23-11-2026; terjemahan 1:1 ke Python karena sandbox tanpa PHP; berkas PHP diperiksa masih memuat tiap langkah): paket harga (3 NG + 2 ET = 2 paket), persen / nominal / harga pas, syarat minimal porsi (produk / kategori), bahan baku kritis, kategori, satu porsi satu diskon (paling hemat, seri id kecil), paket diutamakan, pembulatan sen pas, tidak melebihi harga
    python3 tools/uji/uji_perusahaan_diskon_sql.py .           # SQL 23-11-2026 di sqlite: pernyataan ASLI migrasi perusahaan (INSERT / UPDATE ... JOIN diubah ke UPDATE ... FROM) pada data seperti database nyata (satu perusahaan per owner, toko dan staf ikut, super_admin tanpa toko NULL, aman diulang, toko dari kode lama terisi pada ulangan), migrasi piutang lunas -> transaksi (akun / tanggal / invoice, batal / belum lunas / sudah ada / tanpa akun dilewati, aman diulang), SQL ASLI StafRepository / TokoRepository / PerusahaanRepository / TargetRepository (target global) / DiskonRepository (isolasi perusahaan, bahan baku bersarang), DDL diskon sama dengan rancangan, katalog akses_halaman = KATALOG PHP
    python3 tools/uji/uji_diskon_ui.py .                       # JS di Chromium, endpoint di-mock: fungsi keranjang diskon dari kasir.php ASLI (total = normal - potongan server, potongan usang tidak dipakai, balapan permintaan, gagal = normal, penundaan 250 ms) dan formulir diskon.js dengan markup modal asli diskon.php (empat jenis promo, contoh hemat, validasi, isi permintaan, isi awal saat ubah, HTML pada nama tampil sebagai teks)
    python3 tools/uji/uji_rupiah_input.py .                    # rupiah.js ASLI di Chromium (26-11-2026): tampil "Rp 1.500.000", .value / FormData tetap angka mentah, kursor, nilai dari kode, desimal, tanpa Rp, reset form, mode persen <-> rupiah, kembaran tersembunyi, input dinamis; serta tiap input harga di halaman memakai data-rupiah dengan tag PHP-nya utuh
    python3 tools/uji/uji_desain_struk.py .                    # struk.js + desain_struk.js ASLI di Chromium (26-11-2026): tiap pilihan isi struk menyembunyikan / menampilkan bagiannya, 58 / 80 mm, teks atas / bawah, HTML dibuang, logo dari upload-foto/foto-logo/, PNG, pratinjau mengikuti formulir, gaya siap pakai, isi permintaan simpan / reset; id yang dipakai JS ada di halaman
    python3 tools/uji/uji_tata_letak_hp.py . [folder_versi_lama]   # CSS Kasir ASLI (produk tidak terpotong, keranjang sticky) dan template baris resep ASLI pada HP 360 px; dengan folder versi lama membuktikan bug lama (terpotong / terhimpit)
    python3 tools/uji/uji_akses_promo_target.py .              # hak akses halaman per peran + paket (terjemahan HalamanService yang membaca KATALOG dari PHP: penjaga pusat boleh Multi Cabang, urutan katalog = urutan menu), info diskon di kartu produk (terjemahan infoTampilan), modal Target karyawan ASLI di Chromium, pemeriksaan berkas
    python3 tools/uji/uji_pelaku_logo_sql.py .                 # SQL ASLI di sqlite: kasir struk (namaKasir), pelaku mutasi kas (COALESCE + kasir pesanan), logo perusahaan; migrasi pelaku aman diulang dan tidak mengubah data; setiap jalur tulis mutasi_kas / riwayat_stok mencatat pelaku
    python3 tools/buat_lebar_huruf.py                          # buat ulang app/Services/Laporan/FontHelvetica.php (lebar huruf Helvetica) dari metrik reportlab

Batas yang harus diingat: sandbox tanpa PHP. SQL diuji pada kode PHP yang sebenarnya, tetapi yang menjalankan PDF / XLSX di uji dokumen adalah SALINAN Python-nya; salah ketik atau perilaku PHP khusus (mis. konversi tipe, urutan evaluasi argumen) hanya ditangkap phpscan.py dan pembacaan ulang kode. `tools/jalur.py` diperbaiki 21-11-2026: skrip `assets/` hanya dianggap dimuat halaman yang punya `src="...nama-skrip"` (sebelumnya cukup menyebut namanya, sehingga `dashboard.php` yang memuat tautan `produk.php` dituduh memuat `assets/js/halaman-owner/produk.php`).

## Normalisasi database (03-12-2026)

    python3 tools/uji/uji_skema_normalisasi.py   # SEMUA literal SQL di app/ pages/ include/ process/ dicocokkan dengan database/skema-awal/skema_normalisasi_03-12-2026.sql:
                                                 #   alias.kolom ada di tabelnya, kolom INSERT / UPDATE SET ada, kolom tanpa alias ada di tabel pernyataannya,
                                                 #   tabel FROM / JOIN ada, dan tidak ada nama LAMA (users_id, created_at, tagihan_admin, ...). Keluar 0 = bersih.

Heuristik (token pygments, bukan penguji MySQL): tidak menangkap SQL yang disusun dari variabel penuh. Dijalankan setiap mengubah skema atau query.

**Uji SQL berbasis sqlite lama DIHAPUS** (tertulis untuk skema 28-11-2026 dan berkas migrasi lama; tidak bisa jalan di skema baru):
`uji_resep_universal_sql`, `uji_perusahaan_diskon_sql`, `uji_multicabang_sql`, `uji_feedback_sql`, `uji_target_dashboard_laporan_sql`, `uji_pelaku_logo_sql`,
`uji_gabung_tagihan_sql`, `uji_pengumuman_sql`; juga `uji_konversi_setengah_jadi` (modulnya sudah dihapus). Uji JavaScript / markup di bawah tetap berlaku dan sudah
disesuaikan nama barunya (mis. `hasil_per_produksi`, pembayaran tagihan selalu lewat akun). Bagian riwayat di atas yang menyebut uji-uji itu hanya catatan sejarah.

Keadaan lulus 03-12-2026: `phpscan.py` (242 ERROR = baseline sebelum perubahan 256; satu-satunya yang baru, `PengaturanStrukService::tangani`, positif palsu pemindai),
`jalur.py` (hanya berkas `config/` dan `upload-foto/` yang memang tidak ada di zip), `uji_skema_normalisasi.py` 0 temuan, `node --check` semua JS, uji Chromium
`uji_modal_bahan_resep`, `uji_tata_letak_hp`, `uji_tagihan_dapur`. `uji_rupiah_input.py` punya 2 kegagalan yang SUDAH ADA di zip asli (`tgPokok`, `tgBayarNominal` di tagihan.php:
tag PHP dalam atribut; bukan akibat perubahan ini).
