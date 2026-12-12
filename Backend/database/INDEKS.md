# Indeks Database

> ## SETELAH NORMALISASI 02-12-2026 (diperbarui 03-12-2026)
>
> Skema sekarang mengikuti kamus data normalisasi (32 tabel): `users`→`pengguna`, `akses_halaman`→`fitur`, `tagihan_admin` + `mutasi_kas_admin` digabung ke `tagihan` + `mutasi_kas`,
> pembayaran tagihan dipisah ke `pelunasan_tagihan`, sasaran target di `item_target`, `meja` baru, paket langganan milik `perusahaan`, dan banyak kolom diganti nama / dibuang
> (lihat `Progress/3-12-2026.md` dan `kamus/perbandingan-kamus-data-02-12-2026.md` (kamus PDF di folder yang sama)).
>
> * **Database baru / kosong:** `skema-awal/skema_normalisasi_03-12-2026.sql` (satu berkas, urutan kunci asing benar).
> * **Database yang sudah berisi (skema 28-11-2026):** jalankan BERURUTAN dari `migrations/normalisasi/`:
>   1. `diagnosa_sebelum_normalisasi.sql` (hanya membaca; semua angka sebaiknya 0)
>   2. `migrasi_normalisasi_02-12-2026.sql` (aman diulang; membuat arsip `*_lama`)
>   3. `migrasi_lanjutan_03-12-2026.sql` (`item_target` + bahan baku, `produk.barang_jadi_id` → `bahan_baku_id`, katalog fitur Multi Cabang)
>   4. setelah aplikasi diuji penuh: `lepas_normalisasi_02-12-2026.sql` (DROP arsip)
>   Semua BELUM diuji di MySQL / MariaDB (sandbox tanpa keduanya): backup, coba di salinan dulu.
> * Migrasi nomor 1-23 di bawah adalah **riwayat** yang membentuk skema 28-11-2026. Jangan dijalankan lagi pada database baru / hasil normalisasi. Nama tabel / kolom pada bagian di bawah
>   (`users`, `akses_halaman`, `created_at`, ...) adalah nama LAMA; padanannya ada di tabel pemetaan `kamus/perbandingan-kamus-data-02-12-2026.md` (kamus PDF di folder yang sama).
> * Uji statis SQL terhadap skema baru: `python3 tools/uji/uji_skema_normalisasi.py` dari akar proyek.
> * Halaman baru (03-12-2026) dan tabelnya: `halaman-toko/transaksi/qr_order.php` → `meja`, `pemesanan`; `halaman-multicabang/produk.php` → `kategori`, `bahan_baku`, `produk`, `resep`, `item_resep`,
>   `konversi_bahan_baku`, `konversi_pemakaian_resep`; `halaman-multicabang/akun_pembayaran.php` → `akun_pembayaran`; `halaman-multicabang/diskon.php` → `diskon`, `item_diskon`;
>   `halaman-multicabang/desain_struk.php` → `pengaturan_struk`; target (toko.php + perusahaan.php) → `target_penjualan`, `item_target`.

Peta halaman -> tabel yang dipakai -> berkas SQL yang membentuk / mengubah tabel itu. Dibuat dari kode (22-10-2026; tabel endpoint, kelas, dan halaman diperbarui 31-10-2026; bidang Keuangan ditambah 01-11-2026 (Mutasi Kas ditambah 08-11-2026); feedback pelanggan (halaman `operasional/feedback.php`, kelas `Operasional`, aksi `feedback` di Kasir dan halaman publik) ditambah 09-11-2026; `qr_order.php`, halaman publik, dan kelas HalamanPublik ditambah **manual** 03-11-2026 karena `tools/indeks.py` tidak ada di zip) dengan memindai pernyataan SQL di setiap berkas; hasilnya **perkiraan**, bukan jaminan (query yang disusun dinamis bisa terlewat); dashboard toko dari data nyata, target penjualan (`target_penjualan`), halaman `operasional/toko.php`, dan unduh laporan PDF / Excel ditambah 21-11-2026.
Kolom "Berkas SQL terkait" menunjukkan migrasi yang pernah menyentuh tabel yang sama, bukan berarti halaman itu butuh berkas tersebut.

> Skema awal (`CREATE TABLE` semua tabel dasar) **belum ada sebagai berkas di repo**; hanya migrasi lanjutan di bawah. Simpan skema awal di `database/skema-awal/` bila tersedia.

## Urutan menjalankan migrasi (database yang sudah punya skema awal)

1. `produk-inventaris/setengah_jadi/migrasi_setengah_jadi.sql` (15-10-2026)
2. `produk-inventaris/mode_stok/migrasi_mode_stok_19-10-2026.sql` (19-10-2026, aman diulang)
3. `produk-inventaris/mode_stok/migrasi_manual_otomatis_24-10-2026.sql` (24-10-2026, aman diulang; **wajib sebelum memakai berkas Tahap 2**)
4. `produk-inventaris/setengah_jadi/hapus_halaman_setengah_jadi_21-10-2026.sql` (21-10-2026, aman diulang)
5. `keuangan/akun_pembayaran/migrasi_foto_qris_01-11-2026.sql` (01-11-2026, aman diulang; **wajib sebelum memakai halaman Akun Pembayaran**; kasir tetap jalan tanpanya, hanya QRIS yang tidak tampil)

6. `transaksi/pemesanan/migrasi_detail_pemesanan_06-11-2026.sql` (06-11-2026, aman diulang; **wajib sebelum memakai alur pesanan baru**: Kasir bayar / bayar nanti, Daftar Pesanan, Riwayat Transaksi, dan pemesanan dari halaman pelanggan)

7. `keuangan/mutasi_kas/migrasi_keterangan_mutasi_08-11-2026.sql` (08-11-2026, aman diulang; **wajib sebelum mencatat / mengubah mutasi manual** di halaman Mutasi Kas. Tanpa ini halaman tetap terbuka hanya-baca dengan peringatan kuning; pembayaran di Kasir tetap jalan dan saldo tetap bertambah)

8. `transaksi/pemesanan/migrasi_nama_produk_detail_08-11-2026.sql` (08-11-2026, aman diulang; **jalankan SEBELUM mengunggah kode 08-11-2026**: kode baru menulis & membaca `detail_pemesanan.nama_produk`, tanpa kolom itu Kasir error)
9. `transaksi/pemesanan/lepas_detail_transaksi_08-11-2026.sql` (08-11-2026, aman diulang; **jalankan SETELAH** kode baru terpasang dan Kasir dicoba. Mengganti nama `detail_transaksi` menjadi `detail_transaksi_lama` hanya bila isinya terbukti sama dengan `detail_pemesanan`; tabel tidak dihapus)

10. `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` (11-11-2026, aman diulang; **jalankan SEBELUM mengunggah kode 11-11-2026**: tambah `users.status_akun`, `users.role_asli`, `users.batas_toko`, nilai `'custom'` pada `users.paket`, lebarkan `users.pin_transaksi` ke VARCHAR(255), buat `akses_halaman` + `user_akses_halaman` dan isi katalog halaman. Tanpa ini login dan header tetap jalan, tetapi halaman Admin, Staf, dan Multi Cabang menampilkan peringatan merah)

11. `transaksi/pemesanan/migrasi_status_detail_pesanan_13-11-2026.sql` (13-11-2026, aman diulang; **jalankan SEBELUM mengunggah kode 13-11-2026**: tambah `detail_pemesanan.status_item`, `stok_terpotong`, `diproses_pada`, `selesai_pada`, `tambahan` + indeks; status & `stok_terpotong` item lama disalin dari pesanannya **sekali saja**. Tanpa ini Kasir, Daftar Pesanan, dan halaman pesan pelanggan error)
12. `keuangan/tagihan/migrasi_tagihan_hutang_piutang_13-11-2026.sql` (13-11-2026, aman diulang; **jalankan SEBELUM mengunggah kode 13-11-2026**: tambah `tagihan.pihak / nomor_telepon / keterangan / pemesanan_id / users_id` (+ indeks unik `pemesanan_id`), buat tabel `tagihan_pembayaran`, tambah `mutasi_kas.tagihan_id`. Tanpa ini daftar pesanan Kasir error karena menggabungkan tabel `tagihan`; halaman Tagihan menampilkan peringatan kuning)
13. `pengguna/feedback-website/migrasi_feedback_website_18-11-2026.sql` (18-11-2026, SQL biasa, **sekali**; **jalankan SEBELUM mengunggah kode 18-11-2026**: tambah `feedback_website.kategori` (ENUM), `status` (ENUM), `ditinjau_pada` + indeks `idx_fw_status_kategori`. Hanya menambah kolom, tidak membuat tabel. Tanpa ini halaman Feedback Website (pengguna dan admin) menampilkan peringatan dan tidak bisa mengirim)
14. `keuangan/tagihan/migrasi_gabung_tagihan_18-11-2026.sql` (18-11-2026, SQL biasa; **syarat: migrasi 12 sudah jalan; jalankan SEBELUM mengunggah kode 18-11-2026**: menambah `tagihan.induk_id / jenis_bayar / akun_pembayaran_id / nominal_bayar / tanggal_bayar / asal_pembayaran_id` + dua indeks, lalu **menyalin** isi `tagihan_pembayaran` menjadi baris anak di `tagihan`. Tidak menghapus apa pun; `tagihan_pembayaran` tetap utuh. Langkah salin dan pemeriksaan aman diulang. Tanpa ini halaman Tagihan menampilkan peringatan kuning)
15. `keuangan/tagihan/lepas_tagihan_pembayaran_18-11-2026.sql` (18-11-2026; **jalankan SETELAH** kode 18-11-2026 terpasang dan halaman Tagihan dicoba: memeriksa jumlah / nominal lalu mengganti nama `tagihan_pembayaran` menjadi `tagihan_pembayaran_lama`; DROP-nya sengaja dikomentari)

16. `produk-inventaris/resep/migrasi_resep_universal_19-11-2026.sql` (19-11-2026, SQL biasa + PREPARE, **aman diulang**; **jalankan SEBELUM mengunggah kode 19-11-2026**: membuat tabel `resep` dan `resep_item`, menyalin `resep_produk`, `resep_setengah_jadi` + `resep_setengah_jadi_item` ke tabel baru, menambah `resep_konversi_pemakaian.resep_item_id` dan mengisinya. TIDAK menghapus / mengganti nama apa pun; kode lama tetap jalan sampai kode baru diunggah. Cek semua kolom `selisih*` = 0)
17. `produk-inventaris/resep/lepas_resep_lama_19-11-2026.sql` (19-11-2026; **jalankan SETELAH** kode 19-11-2026 terpasang dan diuji: memeriksa kelengkapan, mencadangkan `bahan_baku.tipe_item` ke `bahan_baku_tipe_lama`, membuang `resep_konversi_pemakaian.resep_produk_id` dan `bahan_baku.tipe_item`, mengganti nama `resep_produk` / `resep_setengah_jadi` / `resep_setengah_jadi_item` menjadi `*_lama`. Data utuh; `DROP` akhir sengaja dikomentari)

18. `toko/target/migrasi_target_penjualan_21-11-2026.sql` (21-11-2026, SQL biasa, **aman diulang**; **jalankan SEBELUM mengunggah kode 21-11-2026**: membuat tabel `target_penjualan` (target penjualan per toko / kategori / produk: nama, periode, target transaksi dan / atau nominal, status berjalan / tercapai / gagal; tiga kunci asing ke `toko`, `kategori`, `produk`) dan menambah baris `toko.php` ("Pengaturan Toko & Target", Operasional, urutan 32) ke `akses_halaman` agar bisa dicentang untuk karyawan / owner cabang dan paket custom. Tanpa migrasi: dashboard, Pengaturan Toko, dan Multi Cabang tetap terbuka, bagian target menampilkan peringatan dan tombol simpan target nonaktif)

19. `pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql` (23-11-2026, SQL biasa + PREPARE, **aman diulang, TIDAK menghapus data**; **jalankan SEBELUM mengunggah kode 23-11-2026**: membuat tabel `perusahaan` (semua isian awal `'-'`), menambah `'penjaga_pusat'` pada `users.role`, kolom `users.perusahaan_id` dan `toko.perusahaan_id`, memberi SETIAP owner satu perusahaan lalu mengisi `toko.perusahaan_id` dari pemilik lama (`toko.pengguna_id`) dan `users.perusahaan_id` staf dari tokonya, melepas kunci asing lama `toko.pengguna_id` dan mengizinkan NULL (kolomnya TETAP ADA dan terisi), menambah `target_penjualan.kode_global` (jika tabel target sudah ada), memperbarui katalog `akses_halaman` (halaman baru `multicabang/perusahaan.php` dan `diskon.php`, urutan disamakan dengan menu), dan memasang kunci asing baru; kueri PERIKSA di akhir)
20. `transaksi/diskon/migrasi_diskon_23-11-2026.sql` (23-11-2026, SQL biasa + PREPARE, **aman diulang**; **jalankan SEBELUM mengunggah kode 23-11-2026**: membuat `diskon` dan `diskon_item` (rancangan `dokumentasi_desain_diskon_dan_logika_sistem.md` + `potongan_kategori`, `hari_berlaku`, `created_at`), menambah `detail_pemesanan.diskon_id` dan `nominal_diskon`, baris `akses_halaman` `diskon.php`. Tanpa migrasi ini Kasir dan halaman pelanggan tetap jalan tanpa diskon)
21. `keuangan/tagihan/migrasi_piutang_lunas_transaksi_23-11-2026.sql` (23-11-2026, SQL biasa, **aman diulang**; jalankan bersama migrasi 19 / 20: menyusulkan baris `transaksi` untuk pesanan berhutang yang piutangnya SUDAH lunas (kode baru membuatnya otomatis); tidak membuat mutasi kas)
22. `pengguna/perusahaan/lepas_pengguna_id_toko_23-11-2026.sql` (23-11-2026; **jalankan SETELAH** kode 23-11-2026 terpasang dan diuji: mengisi ulang `toko.perusahaan_id` yang kosong, mencadangkan pasangan toko -> pemilik lama ke `toko_pengguna_lama`, memeriksa (bila masih ada toko tanpa perusahaan langkah berikutnya TIDAK jalan), membuang indeks + kolom `toko.pengguna_id`, mewajibkan `toko.perusahaan_id`, membuang kolom bantu `perusahaan.asal_user_id`)
23. `keuangan/keuangan-admin/migrasi_keuangan_admin_30-11-2026.sql` (30-11-2026, SQL biasa + PREPARE, **aman diulang, TIDAK menghapus data**; **jalankan SEBELUM mengunggah kode 30-11-2026**: tambah `users.periode_paket` (ENUM bulanan / enam_bulan / tahunan, DEFAULT `bulanan`, pengguna lama otomatis bulanan), tambah `'enam_bulan'` pada `tagihan.frekuensi`, dan membuat tabel `tagihan_admin` (tagihan admin + piutang langganan paket; hutang / piutang / operasional) dan `mutasi_kas_admin` (kas admin; hanya kunci asing ke `users`). Tanpa migrasi: Data Pengguna tetap terbuka (kolom periode disembunyikan), Tagihan Admin / Mutasi Kas Admin menampilkan peringatan kuning, dan Tagihan toko menolak pilihan "Setiap 6 bulan")
24. `keuangan/pembayaran_paket/lepas_pembayaran_paket_30-11-2026.sql` (30-11-2026; **jalankan SETELAH** kode 30-11-2026 terpasang: memeriksa isi tabel `pembayaran_paket`; kosong = di-DROP, ada isi = hanya diganti nama menjadi `pembayaran_paket_lama` (data utuh). Aman diulang. Kode lama dashboard admin masih menghitung tabel ini, jadi jangan dijalankan sebelum kode baru terpasang)

**13-11-2026: setengah jadi tanpa resep, akses halaman staf, batas paket (QR Order mulai Starter, halaman riwayat mulai Premium), RIFA, dan Bantuan tidak butuh migrasi** (hanya dua berkas di atas). Akses halaman staf memakai tabel `user_akses_halaman` yang sudah ada (`users_id` = id staf); setengah jadi tanpa resep memakai baris `resep_setengah_jadi` tanpa baris `resep_setengah_jadi_item`.

**09-11-2026 (termasuk lanjutan: aturan rating, edit pesanan diproses, perbaikan HP): tidak ada migrasi baru.** Fitur feedback memakai tabel `feedback_pelanggan_usaha` yang sudah ada di database (kolom: `id, toko_id, transaksi_id, pemesanan_id, nama_pelanggan, bintang, komentar, created_at`); tabel itu belum punya indeks unik, jadi aturan "satu pesanan dinilai sekali" dijaga di `FeedbackService`. Dua jenis baris baru di `riwayat_pemesanan.aksi` (kolom varchar, bukan enum, jadi tanpa migrasi): `ditambah` (kasir menambah porsi / produk saat pesanan DIPROSES; dibaca `PemesananRepository` sebagai `jumlah_tambahan` -> lencana TAMBAHAN di dapur) dan `rating_dilewati` (kasir menutup rating: "Tidak ada rating"; menyembunyikan pesanan dari daftar Panggil & Rating).

Semua berkas boleh dijalankan ulang kecuali `migrasi_setengah_jadi.sql` (cukup sekali).

## Struktur folder
```
keuangan/akun_pembayaran/migrasi_foto_qris_01-11-2026.sql
keuangan/keuangan-admin/migrasi_keuangan_admin_30-11-2026.sql
keuangan/mutasi_kas/migrasi_keterangan_mutasi_08-11-2026.sql
keuangan/pembayaran_paket/lepas_pembayaran_paket_30-11-2026.sql
keuangan/tagihan/migrasi_tagihan_hutang_piutang_13-11-2026.sql
keuangan/tagihan/migrasi_gabung_tagihan_18-11-2026.sql
keuangan/tagihan/lepas_tagihan_pembayaran_18-11-2026.sql
keuangan/tagihan/migrasi_piutang_lunas_transaksi_23-11-2026.sql
pengguna/feedback-website/migrasi_feedback_website_18-11-2026.sql
pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql
pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql
pengguna/perusahaan/lepas_pengguna_id_toko_23-11-2026.sql
toko/target/migrasi_target_penjualan_21-11-2026.sql
transaksi/diskon/migrasi_diskon_23-11-2026.sql
transaksi/pemesanan/migrasi_detail_pemesanan_06-11-2026.sql
transaksi/pemesanan/migrasi_nama_produk_detail_08-11-2026.sql
transaksi/pemesanan/migrasi_status_detail_pesanan_13-11-2026.sql
transaksi/pemesanan/lepas_detail_transaksi_08-11-2026.sql
produk-inventaris/mode_stok/migrasi_mode_stok_19-10-2026.sql
produk-inventaris/resep/migrasi_resep_universal_19-11-2026.sql
produk-inventaris/resep/lepas_resep_lama_19-11-2026.sql
produk-inventaris/setengah_jadi/hapus_halaman_setengah_jadi_21-10-2026.sql
produk-inventaris/setengah_jadi/migrasi_setengah_jadi.sql
```

## Berkas SQL -> tabel yang disentuh

| Berkas | Tabel |
|---|---|
| `keuangan/akun_pembayaran/migrasi_foto_qris_01-11-2026.sql` | `akun_pembayaran` |
| `keuangan/mutasi_kas/migrasi_keterangan_mutasi_08-11-2026.sql` | `mutasi_kas` (kolom baru `keterangan`) |
| `keuangan/tagihan/migrasi_gabung_tagihan_18-11-2026.sql` | `tagihan` (kolom baru `induk_id`, `jenis_bayar`, `akun_pembayaran_id`, `nominal_bayar`, `tanggal_bayar`, `asal_pembayaran_id`; indeks `idx_tagihan_induk`, `uk_tagihan_asal_bayar`; isi `tagihan_pembayaran` disalin sebagai baris anak), membaca `tagihan_pembayaran` |
| `keuangan/tagihan/lepas_tagihan_pembayaran_18-11-2026.sql` | `tagihan_pembayaran` -> diganti nama `tagihan_pembayaran_lama` (tidak lagi dipakai kode) |
| `pengguna/feedback-website/migrasi_feedback_website_18-11-2026.sql` | `feedback_website` (kolom baru `kategori`, `status`, `ditinjau_pada`; indeks `idx_fw_status_kategori`) |
| `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` | `users` (kolom baru `status_akun`, `role_asli`, `batas_toko`; `paket` + `'custom'`; `pin_transaksi` -> VARCHAR(255)), **baru:** `akses_halaman`, `user_akses_halaman` |
| `transaksi/pemesanan/migrasi_nama_produk_detail_08-11-2026.sql` | `detail_pemesanan` (kolom baru `nama_produk`, snapshot nama saat pesanan dibuat; baris lama diisi dari `produk`) |
| `transaksi/pemesanan/lepas_detail_transaksi_08-11-2026.sql` | `detail_transaksi` -> diganti nama `detail_transaksi_lama` (tidak lagi dipakai kode) |
| `transaksi/pemesanan/migrasi_detail_pemesanan_06-11-2026.sql` | **baru:** `detail_pemesanan`, `detail_pemesanan_bahan`, `riwayat_pemesanan`, `antrian_pesanan`; **kolom baru di** `pemesanan` (`kode_lacak`, `diproses_pada`, `selesai_pada`, `stok_terpotong`); menyalin `detail_transaksi` lama ke `detail_pemesanan` |
| `produk-inventaris/resep/migrasi_resep_universal_19-11-2026.sql` | `resep` (baru), `resep_item` (baru), `resep_konversi_pemakaian` (kolom baru `resep_item_id`; `resep_produk_id` boleh NULL); membaca `resep_produk`, `resep_setengah_jadi`, `resep_setengah_jadi_item` |
| `produk-inventaris/resep/lepas_resep_lama_19-11-2026.sql` | `bahan_baku` (buang `tipe_item`, cadangan `bahan_baku_tipe_lama`), `resep_konversi_pemakaian` (buang `resep_produk_id`), `resep_produk` / `resep_setengah_jadi` / `resep_setengah_jadi_item` (diganti nama `*_lama`) |
| `produk-inventaris/mode_stok/migrasi_mode_stok_19-10-2026.sql` | `produk`, `resep_setengah_jadi`, `riwayat_stok` |
| `produk-inventaris/setengah_jadi/hapus_halaman_setengah_jadi_21-10-2026.sql` | `akses_halaman` |
| `produk-inventaris/setengah_jadi/migrasi_setengah_jadi.sql` | `akses_halaman`, `bahan_baku`, `resep_setengah_jadi`, `resep_setengah_jadi_item` |
| `toko/target/migrasi_target_penjualan_21-11-2026.sql` | target_penjualan (dibuat), akses_halaman (baris `toko.php`) |
| `pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql` | **baru:** `perusahaan`; `users` (+ `'penjaga_pusat'` pada `role`, kolom baru `perusahaan_id`), `toko` (kolom baru `perusahaan_id`; `pengguna_id` boleh NULL, FK lamanya dilepas), `target_penjualan` (kolom baru `kode_global`), `akses_halaman` (23 baris, urutan menu) |
| `pengguna/perusahaan/lepas_pengguna_id_toko_23-11-2026.sql` | `toko` (buang `pengguna_id`, `perusahaan_id` NOT NULL), **baru:** `toko_pengguna_lama` (cadangan), `perusahaan` (buang kolom bantu `asal_user_id`) |
| `transaksi/diskon/migrasi_diskon_23-11-2026.sql` | **baru:** `diskon`, `diskon_item`; `detail_pemesanan` (kolom baru `diskon_id`, `nominal_diskon`), `akses_halaman` (baris `diskon.php`) |
| `keuangan/keuangan-admin/migrasi_keuangan_admin_30-11-2026.sql` | **baru:** `tagihan_admin`, `mutasi_kas_admin`; `users` (kolom baru `periode_paket`); `tagihan` (`frekuensi` + `'enam_bulan'`) |
| `keuangan/pembayaran_paket/lepas_pembayaran_paket_30-11-2026.sql` | `pembayaran_paket` (dihapus bila kosong; diganti nama `pembayaran_paket_lama` bila ada isi) |
| `keuangan/tagihan/migrasi_piutang_lunas_transaksi_23-11-2026.sql` | `transaksi` (baris disusulkan untuk piutang pesanan yang sudah lunas), `riwayat_pemesanan`; membaca `tagihan`, `pemesanan`, `akun_pembayaran` |

## Halaman -> tabel

**Struktur folder halaman owner (18-11-2026).** Semua halaman owner satu kerangka (`include/halaman-owner/header.php` + `footer.php`):

```
pages/halaman-owner/
  bantuan.php  profil.php  feedback.php     halaman umum (Feedback Website), sejajar dengan dua folder di bawah
  halaman-multicabang/                      dashboard.php  multicabang.php  staf.php  feedback.php   (mode Multi Cabang)
  halaman-toko/                             dashboard.php  keuangan/  operasional/  produk-inventaris/  transaksi/   (mode Toko)
include/halaman-owner/
  header.php  footer.php                    kerangka bersama (gerbang akses, sidebar dua kelompok, bilah atas)
  halaman-multicabang/                      menu.php  bilah_atas.php
  halaman-toko/                             menu.php  bilah_atas.php  modal_pilih_toko.php  modal_bahan_baku.php
```

Kunci hak akses (`akses_halaman.file_path`) **tidak berubah** karena pemindahan folder; yang berganti hanya path di `HalamanService::KATALOG`. Kunci `feedback_website.php` (halaman umum) baru dan tidak masuk daftar centang akses.

Baca = `SELECT` (FROM / JOIN). Tulis = `INSERT` / `UPDATE` / `DELETE`. Kelas di `app/` ikut dipakai halaman yang memanggilnya (tabel kelas di bawah).

### Dashboard

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `dashboard.php` (`halaman-toko/`, 21-11-2026: SEMUA widget dari data nyata; sebelumnya angka contoh) | transaksi, pemesanan, detail_pemesanan, produk, kategori, mutasi_kas, akun_pembayaran, riwayat_pemesanan, riwayat_stok, bahan_baku, users, toko, target_penjualan (lewat `DashboardService` / `TargetService`; grafik diminta lewat `toko/dashboard_process.php`) | - (hanya baca; `TargetService::sinkronkan` menulis `target_penjualan.status` otomatis) | `toko/target/migrasi_target_penjualan_21-11-2026.sql` (hanya widget target; sisanya jalan tanpa migrasi) |

**Definisi angka dashboard (21-11-2026):** omzet = `transaksi` dari pesanan yang tidak dibatalkan; pengeluaran = `mutasi_kas.nominal_keluar` yang bukan pembalikan penjualan (`transaksi_id IS NULL`); uang masuk bersih = masuk dikurangi pembalikan; laba bersih = omzet dikurangi pengeluaran (laba KAS; database belum punya harga pokok); produk hampir habis = produk aktif dengan stok tersedia <= 5 (sama dengan "Menipis" di halaman Produk) dan banner menambah bahan baku aktif yang habis. Staf di widget "Kasir & Staf" = `users` berpenugasan toko ini + jumlah pesanan yang mereka input hari ini (`pemesanan.users_id`); database tidak mencatat shift / jam masuk.

### Produk & Inventaris

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `bahan_baku.php` | bahan_baku, resep, resep_item (stok tersedia & modal resep lewat `KetersediaanService` / `ResepService`) | - | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_setengah_jadi.sql` ; `migrasi_resep_universal_19-11-2026.sql`; `lepas_resep_lama_19-11-2026.sql` |
| `kategori_produk.php` | kategori, produk | - | `migrasi_mode_stok_19-10-2026.sql` |
| `konversi_bahan.php` | bahan_baku, bahan_baku_konversi | - | `migrasi_setengah_jadi.sql` ; `migrasi_resep_universal_19-11-2026.sql`; `lepas_resep_lama_19-11-2026.sql` |
| `produk.php` | bahan_baku, bahan_baku_konversi, kategori, produk, resep_konversi_pemakaian, resep, resep_item | - | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_setengah_jadi.sql` ; `migrasi_resep_universal_19-11-2026.sql`; `lepas_resep_lama_19-11-2026.sql` |
| `resep_produk.php` | bahan_baku, bahan_baku_konversi, kategori, produk, resep_konversi_pemakaian, resep, resep_item | - | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_setengah_jadi.sql` ; `migrasi_resep_universal_19-11-2026.sql`; `lepas_resep_lama_19-11-2026.sql` |
| `riwayat_stok.php` | bahan_baku, produk, riwayat_stok | - | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_setengah_jadi.sql` ; `migrasi_resep_universal_19-11-2026.sql`; `lepas_resep_lama_19-11-2026.sql` |
Halaman Bahan Baku, Kategori Produk, dan Konversi Bahan kini hanya membaca; semua aksi tulisnya lewat endpoint di bawah.

### Keuangan

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `akun_pembayaran.php` | akun_pembayaran (lewat `AkunPembayaranRepository`) | - | `migrasi_foto_qris_01-11-2026.sql` |
| `mutasi_kas.php` | lewat `keuangan/mutasi_kas_process.php`: mutasi_kas, akun_pembayaran, transaksi, pemesanan | - (catat / ubah mutasi manual lewat endpoint yang sama) | `migrasi_keterangan_mutasi_08-11-2026.sql` |
| `tagihan.php` | lewat `keuangan/tagihan_process.php`: **tagihan** (baris tagihan `induk_id IS NULL` + baris pembayaran `induk_id` terisi, satu tabel sejak 18-11-2026), akun_pembayaran, pemesanan | - (simpan / hapus / bayar lewat endpoint yang sama: tagihan, mutasi_kas, akun_pembayaran.saldo) | `migrasi_tagihan_hutang_piutang_13-11-2026.sql` lalu `migrasi_gabung_tagihan_18-11-2026.sql` (**wajib**) |

Halaman Mutasi Kas (08-11-2026) memuat data lewat JSON. Baris dengan `mutasi_kas.transaksi_id` terisi (dari pembayaran / pembatalan di Kasir) **terkunci**; baris `transaksi_id IS NULL` (manual) bisa diubah owner. Setiap mutasi menggeser `akun_pembayaran.saldo`.

**Tagihan = satu tabel (18-11-2026).** `tagihan_pembayaran` dilebur ke `tagihan`: baris dengan `induk_id IS NULL` adalah hutang / piutang / biaya; baris dengan `induk_id` terisi adalah riwayat pembayarannya (`jenis_bayar` `awal` | `bayar`, `akun_pembayaran_id`, `nominal_bayar`, `tanggal_bayar`). Baris pembayaran berstatus `lunas` dengan sisa 0 dan menyalin `nama_tagihan / jenis / tenggat_waktu` induknya. **Aturan: setiap query yang mendaftar atau menjumlah tagihan wajib memakai `induk_id IS NULL`** (`TagihanRepository::daftar / ringkasan / cari`, tiga query `RifaAnalisis`). `mutasi_kas.tagihan_id` tetap menunjuk ke baris tagihan induk.

Halaman Akun Pembayaran hanya membaca; tambah / ubah / hapus / jadikan utama lewat endpoint `keuangan/akun_pembayaran_process.php`. Foto QRIS (opsional) disimpan di `upload-foto/foto-qris/`, nama berkasnya di `akun_pembayaran.foto_qris`.

### Operasional

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `staf.php` (`operasional/`, 11-11-2026; 23-11-2026: juga untuk penjaga pusat dan owner cabang) | users LEFT JOIN toko (`StafRepository::daftarUntukPerusahaan`: `users.perusahaan_id` = perusahaan pelaku, peran yang boleh dikelolanya, filter `users.toko_id` = **toko aktif**), toko, `information_schema` (cek migrasi) | - (tulis lewat `staf/staf_process.php`: users, user_akses_halaman; owner -> penjaga pusat / owner cabang / karyawan, penjaga pusat -> owner cabang / karyawan, owner cabang -> karyawan di tokonya). Tampilan di `include/bersama/staf_panel.php` | `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` (**wajib**: `users.status_akun`) dan `pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql` (**wajib**: `users.perusahaan_id`, `'penjaga_pusat'`) |
| `feedback.php` (`operasional/`) | feedback_pelanggan_usaha (`WHERE toko_id` = toko aktif header), pemesanan, transaksi (lewat `FeedbackService` / `FeedbackRepository`) | - (hanya baca) | - (tabel sudah ada) |
| `toko.php` (`operasional/`, 21-11-2026: Pengaturan Toko & Target) | toko (`$active_toko` dari header), target_penjualan (+ kategori, produk untuk nama cakupan; 23-11-2026: baris `kode_global` ditandai "Target Pusat" dan terkunci), transaksi, pemesanan, detail_pemesanan (progres target) | `toko/toko_process.php` (`action_toko=edit_toko`: toko; owner / owner cabang / penjaga pusat) dan `toko/target_process.php` (`simpan` / `hapus`: target_penjualan satu toko; target pusat ditolak dan hanya dikelola dari halaman Perusahaan) | `toko/target/migrasi_target_penjualan_21-11-2026.sql`, `pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql` (`kode_global`) |

**Aturan rating (lanjutan 09-11-2026):** hanya untuk pesanan **selesai dan lunas**. Pesanan *kasir*: kasir mencatatnya di jendela Pembayaran Berhasil (bayar nanti, dibayar setelah selesai) atau dari daftar **Panggil & Rating** di Kasir (bayar di depan, tunggu selesai, panggil pelanggan); "Tidak ada rating" menutupnya. Pesanan *QR Order*: hanya pelanggan, di halaman pesan setelah selesai dan dibayar ("Tidak ada rating" menyembunyikan formulir di perangkatnya); tidak muncul di Kasir.

Halaman Feedback Pelanggan (09-11-2026) dirender di server (filter `q`, `bintang`, `hal` lewat GET). Feedback toko lain tidak pernah terbaca: semua query membawa `toko_id` toko aktif yang sudah divalidasi `header.php` terhadap daftar toko milik user. Feedback **ditulis** dari dua tempat: jendela "Pembayaran Berhasil" di Kasir (`kasir_process.php`, aksi `feedback`) dan kartu "Pesanan Saya" di halaman publik (`pesan_process.php`, aksi `feedback`, hanya setelah pesanan selesai).

### Admin (`pages/halaman-admin/`, 11-11-2026; hanya `role = super_admin`)

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `dashboard_admin.php` (30-11-2026: tidak lagi membaca `pembayaran_paket`) | toko, users, akun_pembayaran (SUM saldo), tagihan_admin (kartu "Tagihan Paket Belum Lunas", lewat `TagihanAdminService::ringkasDashboard`) | tagihan_admin (sinkronisasi tagihan paket otomatis) | `keuangan/keuangan-admin/migrasi_keuangan_admin_30-11-2026.sql` (hanya kartu tagihan; sisanya jalan tanpa migrasi) |
| `dtpengguna.php` (30-11-2026: + periode langganan) | users (+ `periode_paket`) LEFT JOIN toko, akses_halaman, user_akses_halaman, `information_schema` | - (tulis lewat `admin/admin_process.php`: users.paket / periode_paket / batas_toko, user_akses_halaman; lalu tagihan_admin disinkronkan) | `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` (**wajib**) |
| `tagihan_admin.php` (30-11-2026) | tagihan_admin LEFT JOIN users, mutasi_kas_admin (saldo), users (owner + paket untuk sinkronisasi) | - (tulis lewat `admin/tagihan_admin_process.php`: tagihan_admin, mutasi_kas_admin; tagihan `sumber = 'paket'` dibuat / disesuaikan otomatis dari users dan terkunci) | `keuangan/keuangan-admin/migrasi_keuangan_admin_30-11-2026.sql` (**wajib**) |
| `mutasi_kas_admin.php` (30-11-2026) | mutasi_kas_admin LEFT JOIN users, tagihan_admin | - (tulis lewat `admin/mutasi_kas_admin_process.php`: mutasi_kas_admin manual; yang berasal dari tagihan terkunci) | idem |

PIN admin = `users.pin_transaksi` (hash). Endpoint `admin/admin_process.php` juga memegang tombol uji "jadi owner Enterprise" / "kembali ke admin" (`users.role`, `users.paket`, `users.role_asli`).

### Multi Cabang (`pages/halaman-owner/halaman-multicabang/`, 11-11-2026, dipindah 18-11-2026; owner utama paket Bisnis / Enterprise / Custom; 4 halaman, tab di header)

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `multicabang.php` (daftar & kelola cabang; tujuan login) | toko (milik owner), transaksi (omzet + jumlah hari ini), users (jumlah staf), `information_schema` | - (tambah / ubah / aktif-nonaktif lewat `toko/toko_process.php`: toko) | `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` (batas toko paket custom) |
| `dashboard.php` (perbandingan antar cabang) | toko, transaksi (hari ini + 7 hari terakhir), bahan_baku (stok), users (jumlah staf), feedback_pelanggan_usaha (rating per cabang; dibaca terpisah) | - (hanya baca) | - |
| `staf.php` (staf SEMUA cabang) | users LEFT JOIN toko (semua staf PERUSAHAAN owner, termasuk penjaga pusat tanpa toko), toko, `information_schema` | - (tulis lewat `staf/staf_process.php`: users) | `pengguna/hak-akses/migrasi_peran_paket_11-11-2026.sql` (**wajib**: `users.status_akun`) |
| `feedback.php` (feedback SEMUA cabang) | feedback_pelanggan_usaha JOIN toko (+ pemesanan, transaksi) untuk semua toko milik owner, filter cabang / bintang / cari | - (hanya baca) | - (tabel sudah ada) |
| `perusahaan.php` (23-11-2026: Perusahaan & Target Pusat; bagian detail perusahaan hanya paket Enterprise / Custom) | perusahaan (`users.perusahaan_id`), toko (`perusahaan_id`), target_penjualan WHERE `kode_global` IS NOT NULL (+ progres per cabang lewat `TargetService`), transaksi, pemesanan, detail_pemesanan | lewat `perusahaan/perusahaan_process.php`: `simpan` (perusahaan), `target_simpan` / `target_hapus` (satu baris `target_penjualan` per cabang, diikat `kode_global`); modal isi data saat login (`modal_perusahaan.php`) memakai endpoint yang sama | `pengguna/perusahaan/migrasi_perusahaan_23-11-2026.sql` (**wajib**) |

**21-11-2026 (Multi Cabang):** `multicabang.php` menampilkan target utama tiap cabang di kartunya dan tombol **Target** (modal daftar + tambah / ubah / hapus target cabang itu, lewat `toko/target_process.php`; `TargetController` mengizinkan owner utama yang boleh membuka halaman Daftar Cabang). `multicabang.php` dan `dashboard.php` Multi Cabang punya tombol **Unduh Laporan Semua Cabang** (`laporan/laporan_process.php?mode=semua`, hanya owner utama; memuat SEMUA toko milik owner). Catatan lama yang belum diubah: omzet hari ini di kartu cabang dan perbandingan Multi Cabang masih menghitung transaksi dari pesanan yang dibatalkan, sedangkan dashboard toko mengecualikannya, jadi angkanya bisa berbeda bila ada pembatalan.

Kunci hak akses: `multicabang.php`, `multicabang/dashboard.php`, `multicabang/staf.php`, `multicabang/feedback.php` (awalan `multicabang/` karena nama `staf.php` / `feedback.php` sama dengan halaman owner).

### Transaksi

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `kasir.php` (23-11-2026: potongan diskon ditampilkan dari `diskon_pratinjau`, dihitung server) | diskon, diskon_item (lewat `DiskonService`), akun_pembayaran, kategori, produk (+ stok tampil: bahan_baku, resep_*, pemesanan, detail_pemesanan, detail_pemesanan_bahan) | - (sejak 06-11-2026 semua aksi tulis lewat `transaksi/kasir_process.php`; 09-11-2026 termasuk penilaian pelanggan -> feedback_pelanggan_usaha, "Tidak ada rating" -> riwayat_pemesanan, dan tambah porsi / produk pada pesanan DIPROSES -> detail_pemesanan + stok lewat `PemesananService::perbaruiItem`) | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_foto_qris_01-11-2026.sql` (opsional: QRIS); `migrasi_detail_pemesanan_06-11-2026.sql` |
| `daftar_pesanan.php` | lewat `transaksi/pesanan_process.php`. **Pesanan berstatus batal tidak ditampilkan** (tab Riwayat Pemesanan = selesai saja) | - | `migrasi_detail_pemesanan_06-11-2026.sql`, `migrasi_nama_produk_detail_08-11-2026.sql` |
| `riwayat_transaksi.php` | akun_pembayaran (filter); data lewat `transaksi/riwayat_process.php` | - | `migrasi_detail_pemesanan_06-11-2026.sql` |
| `qr_order.php` | - (data toko aktif dari header: toko, users) | - | - |
| `diskon.php` (23-11-2026: Diskon & Promo) | diskon, diskon_item (+ produk, kategori, bahan_baku, resep, resep_item untuk nama target dan produk terdampak), detail_pemesanan (+ pemesanan: pemakaian dan total potongan, pesanan batal tidak dihitung) | lewat `transaksi/diskon_process.php`: `simpan` / `aktif` / `hapus` (diskon, diskon_item; yang sudah pernah dipakai tidak dihapus). Diskon DITERAPKAN oleh `PemesananService` (`detail_pemesanan.diskon_id`, `nominal_diskon`, `subtotal`) | `transaksi/diskon/migrasi_diskon_23-11-2026.sql` (**wajib**) |

`qr_order.php` hanya membuat tautan dan tombol QR Code ke halaman publik (bagian berikut); tidak membaca atau menulis tabel sendiri.

### Halaman publik (tanpa login)

Folder `pages/halaman-publik/`. Tidak memakai sesi owner dan tidak menulis apa pun. Toko dipilih lewat `?toko_id=`.

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `pesan_makanan.php` (23-11-2026: potongan diskon di keranjang lewat `diskon` di `pesan_process.php`) | diskon, diskon_item (lewat `DiskonService`), bahan_baku, kategori, produk, resep, resep_item, toko, pemesanan, detail_pemesanan (lewat `MenuPublikService`; stok tampil) | - (kirim / lacak / stok / feedback lewat `halaman-publik/pesan_process.php`) | `migrasi_mode_stok_19-10-2026.sql`; `migrasi_setengah_jadi.sql`; `migrasi_detail_pemesanan_06-11-2026.sql` |

### Profil (`pages/halaman-owner/profil.php`, 15-11-2026; semua peran toko, `HalamanService::UMUM`)

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `profil.php` | users (`UserRepository::profilLengkap`), toko (daftar dari header) | - (tulis lewat `pengguna/profil_process.php`: users.nama, users.no_telepon, users.password; otp_tokens) | `pengguna/migrasi_otp_15-11-2026.sql` (kolom `otp_tokens.otp_code` VARCHAR(255) dan `percobaan`) |

Email tidak bisa diubah dari profil (identitas login dan tujuan OTP). Ganti sandi = sandi lama + kode OTP 6 digit yang dikirim ke email akun (tabel dan aturan sama dengan lupa sandi).

### Feedback Website (`pages/halaman-owner/feedback.php` dan `pages/halaman-admin/feedback_admin.php`, 18-11-2026; masukan pengguna untuk website Rinfis, BUKAN feedback pelanggan toko)

| Halaman | Baca | Tulis | Berkas SQL terkait |
|---|---|---|---|
| `halaman-owner/feedback.php` | feedback_website (riwayat milik sendiri, 10 terakhir) | - (kirim lewat `pengguna/feedback_website_process.php`, aksi `kirim`: feedback_website.users_id / kategori / bintang / komentar; batas 5 per hari) | `pengguna/feedback-website/migrasi_feedback_website_18-11-2026.sql` (**wajib**) |
| `halaman-admin/feedback_admin.php` | feedback_website LEFT JOIN users (nama, email, role, paket), ringkasan + sebaran bintang / kategori | - (aksi `ubah_status`: feedback_website.status / ditinjau_pada; hanya `role = super_admin`) | idem |

Kategori: `saran_fitur`, `laporan_bug`, `performa`, `pujian`, `lainnya`. Kelompok admin "Perlu Diperbaiki" = semua kategori selain `pujian`.

### Endpoint (process)

Semua berkas `process/` hanya pintu masuk tipis (muat koneksi + autoload, lalu satu pemanggilan Controller di `app/Controllers`), dikelompokkan per bidang seperti `pages/`: `autentifikasi/`, `keuangan/`, `produk-inventaris/`, `toko/` (`transaksi/` menyusul setelah kasir dipindah). Kolom Baca / Tulis diturunkan dari graf pemanggilan (Controller -> Service -> Repository), sudah termasuk gerbang akses (`users`, `toko`).

| Endpoint | Controller | Baca | Tulis |
|---|---|---|---|
| `admin/tagihan_admin_process.php` | TagihanAdminController | tagihan_admin, mutasi_kas_admin, users | tagihan_admin, mutasi_kas_admin |
| `admin/mutasi_kas_admin_process.php` | MutasiKasAdminController | mutasi_kas_admin, tagihan_admin, users | mutasi_kas_admin |
| `admin/admin_process.php` | AdminController | akses_halaman, information_schema, toko, user_akses_halaman, users | user_akses_halaman, users |
| `autentifikasi/google_login.php` | GoogleLoginController | - | - |
| `autentifikasi/login_process.php` | AuthController | akses_halaman, toko, user_akses_halaman, users | - |
| `autentifikasi/logout.php` | AuthController | - | - |
| `autentifikasi/register_process.php` | AuthController | users | users |
| `autentifikasi/forgot_password_process.php` | AuthController | otp_tokens, users | otp_tokens |
| `autentifikasi/verify_otp_process.php` | AuthController | otp_tokens | otp_tokens |
| `autentifikasi/reset_password_process.php` | AuthController | users | otp_tokens, users |
| `pengguna/profil_process.php` | ProfilController | otp_tokens, users | otp_tokens, users |
| `pengguna/feedback_website_process.php` | FeedbackWebsiteController | feedback_website, users | feedback_website |
| `autentifikasi/setup_process.php` | AuthController | akses_halaman, toko, user_akses_halaman, users | akun_pembayaran, toko, users |
| `keuangan/akun_pembayaran_process.php` | AkunPembayaranController | akun_pembayaran, mutasi_kas, toko, transaksi, users | akun_pembayaran |
| `keuangan/mutasi_kas_process.php` | MutasiKasController | akun_pembayaran, mutasi_kas, users | akun_pembayaran, mutasi_kas |
| `laporan/laporan_process.php` | LaporanController | akses_halaman, akun_pembayaran, bahan_baku, detail_pemesanan, mutasi_kas, pemesanan, produk, riwayat_stok, tagihan, toko, transaksi, user_akses_halaman, users | - |
| `produk-inventaris/bahan_baku_process.php` | BahanBakuController | bahan_baku, produk, resep, resep_item, toko, users | bahan_baku, riwayat_stok |
| `produk-inventaris/kategori_process.php` | KategoriController | kategori, toko, users | kategori |
| `produk-inventaris/konversi_process.php` | KonversiBahanController | bahan_baku, bahan_baku_konversi, toko, users | bahan_baku_konversi |
| `produk-inventaris/produk_process.php` | ProdukController | bahan_baku, bahan_baku_konversi, kategori, produk, resep, resep_item, toko, users | bahan_baku, bahan_baku_konversi, kategori, produk, resep_konversi_pemakaian, resep, resep_item, riwayat_stok |
| `staf/staf_process.php` | StafController | akses_halaman, information_schema, toko, user_akses_halaman, users | user_akses_halaman, users |
| `toko/dashboard_process.php` | DashboardController | akses_halaman, detail_pemesanan, mutasi_kas, pemesanan, toko, transaksi, user_akses_halaman, users | - |
| `toko/target_process.php` | TargetController | akses_halaman, detail_pemesanan, kategori, pemesanan, produk, target_penjualan, toko, transaksi, user_akses_halaman, users | target_penjualan |
| `toko/toko_process.php` | TokoController | toko, users | toko |
| `transaksi/kasir_process.php` | KasirController | akun_pembayaran, antrian_pesanan, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, feedback_pelanggan_usaha, pemesanan, produk, resep, resep_item, riwayat_pemesanan, tagihan, toko, transaksi, users | akun_pembayaran, detail_pemesanan, detail_pemesanan_bahan, feedback_pelanggan_usaha, mutasi_kas, pemesanan, riwayat_pemesanan, tagihan, transaksi |
| `transaksi/pesanan_process.php` | PesananController | akun_pembayaran, antrian_pesanan, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, feedback_pelanggan_usaha, pemesanan, produk, resep, resep_item, riwayat_pemesanan, tagihan, toko, transaksi, users | akun_pembayaran, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, mutasi_kas, pemesanan, produk, riwayat_pemesanan, riwayat_stok, tagihan |
| `transaksi/riwayat_process.php` | RiwayatTransaksiController | akun_pembayaran, detail_pemesanan, pemesanan, produk, riwayat_pemesanan, tagihan, toko, transaksi, users | akun_pembayaran, detail_pemesanan, mutasi_kas, pemesanan, riwayat_pemesanan, tagihan |
| `halaman-publik/pesan_process.php` | PesananPublikController | akun_pembayaran, antrian_pesanan, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, feedback_pelanggan_usaha, pemesanan, produk, resep, resep_item, riwayat_pemesanan, tagihan, toko, transaksi | antrian_pesanan, detail_pemesanan, feedback_pelanggan_usaha, pemesanan, riwayat_pemesanan |

### Footer (`include/halaman-owner/footer.php`, dipakai semua halaman owner: mode Multi Cabang, mode Toko, dan halaman umum; footer Multi Cabang lama sudah digabung 18-11-2026)

Baca: - (tidak menyentuh database). Navigasi bawah (ponsel) dan tautan footer **disusun dari berkas yang ada** di `pages/halaman-owner/` (`is_file`) dan mengikuti mode sidebar (menu toko atau menu cabang), jadi halaman yang belum dibuat tidak tampil sebagai tautan mati. Navigasi bawah tidak dirender di `transaksi/kasir.php` (penanda `$tampilkan_nav_bawah` dari `header.php`).

### Header (`include/halaman-owner/header.php`, dipakai semua halaman owner, termasuk Multi Cabang sejak 18-11-2026)

Baca: users (profil, peran, paket, `status_akun`, `role_asli`), toko, transaksi (hanya `COUNT` hari ini untuk paket yang dibatasi), akses_halaman + user_akses_halaman (paket custom)

Tulis: -

Sejak 11-11-2026 header juga menjadi **gerbang hak akses**: peran + paket dibaca dari database (`HalamanService`), menu sidebar dan footer hanya memuat halaman yang boleh dibuka, halaman yang dibuka paksa dikembalikan ke halaman utama user, owner cabang dan karyawan tidak punya tombol ubah / pindah toko, satu-satunya jalan kembali ke Multi Cabang adalah tautan "Semua Cabang" di **sidebar**, dan tombol "Kembali ke Admin" muncul bila `users.role_asli = 'super_admin'`. Tambah / ubah toko tetap lewat `toko/toko_process.php`.

**18-11-2026: satu header untuk Multi Cabang dan Toko.** Sidebar punya dua kelompok menu; hanya satu yang aktif menurut folder halaman yang dibuka: halaman di `halaman-multicabang/` mengaktifkan kelompok "Semua Cabang" (menu toko terkunci sampai owner memilih cabang di Daftar Cabang), halaman di `halaman-toko/` mengaktifkan kelompok Toko (kelompok "Semua Cabang" redup tetapi tetap bisa diklik untuk kembali). Halaman umum (bantuan, profil, feedback) mengikuti mode terakhir yang disimpan di `$_SESSION['mode_owner']`. Kunci halaman dibaca dari path lewat `HalamanService::kunciDariPath()`, karena `dashboard.php`, `staf.php`, dan `feedback.php` ada di kedua folder.

### Header / footer area admin (`include/halaman-admin/`)

Terpisah dari header owner. Admin: sidebar + bilah atas + tombol uji + PIN; membaca users (peran dari database) dan memeriksa migrasi lewat `information_schema`. (Header Multi Cabang yang dulu terpisah, `include/halaman-multicabang/`, sudah dihapus: halamannya memakai header owner.)

### Kelas (`app/`)

Lapisan: `Controllers` (baca input -> gerbang akses -> Service -> JSON / redirect), `Services` (aturan bisnis), `Repositories` (hanya SQL), `Http` (respons dan sesi). Tiap lapisan dikelompokkan per bidang: `Autentifikasi/`, `HalamanPublik/` (hanya `Services/`), `Keuangan/`, `ProdukInventaris/`, `Toko/` (`Http/` dipakai bersama; `Repositories/Toko/AkunPembayaranRepository` tetap di `Toko/` karena dipakai juga oleh setup toko). Tabel diturunkan dari SQL di tiap kelas.

| Kelas | Baca | Tulis |
|---|---|---|
| `Controllers/Autentifikasi/AuthController` | - | - |
| `Controllers/Autentifikasi/GoogleLoginController` | - | - |
| `Controllers/Keuangan/AkunPembayaranController` | - | - |
| `Controllers/Keuangan/MutasiKasController` | - | - |
| `Controllers/Laporan/LaporanController` | - | - |
| `Controllers/ProdukInventaris/BahanBakuController` | - | - |
| `Controllers/ProdukInventaris/KategoriController` | - | - |
| `Controllers/ProdukInventaris/KonversiBahanController` | - | - |
| `Controllers/ProdukInventaris/ProdukController` | - | - |
| `Controllers/HalamanPublik/PesananPublikController` | - | - |
| `Controllers/Toko/DashboardController` | - | - |
| `Controllers/Toko/TargetController` | - | - |
| `Controllers/Toko/TokoController` | - | - |
| `Controllers/Transaksi/DasarTransaksiController` | - | - |
| `Controllers/Transaksi/KasirController` | - | - |
| `Controllers/Transaksi/PesananController` | - | - |
| `Controllers/Transaksi/RiwayatTransaksiController` | - | - |
| `Http/Respon` | - | - |
| `Http/Sesi` | - | - |
| `Repositories/Autentifikasi/UserRepository` | toko, users | users |
| `Repositories/ProdukInventaris/BahanBakuRepository` | bahan_baku | bahan_baku |
| `Repositories/ProdukInventaris/KategoriRepository` | kategori | kategori |
| `Repositories/ProdukInventaris/KonversiBahanRepository` | bahan_baku, bahan_baku_konversi | bahan_baku_konversi |
| `Repositories/ProdukInventaris/ProdukRepository` | kategori, produk | produk |
| `Repositories/ProdukInventaris/ResepRepository` | resep, resep_item | resep, resep_item, resep_konversi_pemakaian |
| `Repositories/Operasional/FeedbackRepository` | feedback_pelanggan_usaha, pemesanan, riwayat_pemesanan, transaksi | feedback_pelanggan_usaha |
| `Repositories/Keuangan/MutasiKasRepository` | akun_pembayaran, mutasi_kas | mutasi_kas |
| `Repositories/Toko/AkunPembayaranRepository` | akun_pembayaran, mutasi_kas, transaksi | akun_pembayaran |
| `Repositories/Laporan/LaporanRepository` | akun_pembayaran, bahan_baku, detail_pemesanan, mutasi_kas, pemesanan, produk, riwayat_stok, tagihan, toko, transaksi, users | - |
| `Repositories/Toko/DashboardRepository` | akun_pembayaran, bahan_baku, detail_pemesanan, kategori, mutasi_kas, pemesanan, produk, riwayat_pemesanan, riwayat_stok, transaksi, users | - |
| `Repositories/Toko/TargetRepository` | detail_pemesanan, kategori, pemesanan, produk, target_penjualan, transaksi | target_penjualan |
| `Repositories/Toko/TokoRepository` | bahan_baku, toko, transaksi, users | toko |
| `Repositories/Transaksi/PemesananRepository` | antrian_pesanan, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, pemesanan, produk, resep, resep_item, riwayat_pemesanan, tagihan, toko, transaksi, users | antrian_pesanan, detail_pemesanan, detail_pemesanan_bahan, pemesanan, riwayat_pemesanan, tagihan |
| `Repositories/Transaksi/TransaksiRepository` | akun_pembayaran, detail_pemesanan, pemesanan, produk, riwayat_pemesanan, transaksi, users | mutasi_kas, transaksi |
| `Services/Autentifikasi/AuthService` | - | - |
| `Services/HalamanPublik/MenuPublikService` | - | - |
| `Services/Keuangan/AkunPembayaranService` | - | - |
| `Services/Keuangan/FotoQrisService` | - | - |
| `Services/Keuangan/MutasiKasService` | - | - |
| `Services/Operasional/FeedbackService` | - | - |
| `Services/Transaksi/AntrianPesananService` | - | - |
| `Services/Transaksi/PembayaranService` | - | - |
| `Services/Transaksi/PemesananService` | - | - |
| `Services/Transaksi/ReservasiStokService` | detail_pemesanan, detail_pemesanan_bahan, pemesanan, produk | - |
| `Services/Transaksi/SinyalService` | antrian_pesanan, bahan_baku, detail_pemesanan, detail_pemesanan_bahan, feedback_pelanggan_usaha, pemesanan, produk, riwayat_pemesanan, tagihan, transaksi | - |
| `Services/ProdukInventaris/BahanBakuService` | - | - |
| `Services/ProdukInventaris/BahanService` | bahan_baku, produk, resep, resep_item | - |
| `Services/ProdukInventaris/FotoProdukService` | - | - |
| `Services/ProdukInventaris/KategoriService` | - | - |
| `Services/ProdukInventaris/KetersediaanService` | bahan_baku, produk, resep, resep_item | - |
| `Services/ProdukInventaris/KonversiBahanService` | - | - |
| `Services/ProdukInventaris/ProdukService` | - | - |
| `Services/ProdukInventaris/SatuanService` | - | - |
| `Services/ProdukInventaris/StokService` | bahan_baku, produk, resep, resep_item | bahan_baku, produk, riwayat_stok |
| `Services/Laporan/FontHelvetica` | - | - |
| `Services/Laporan/FormatLaporan` | - | - |
| `Services/Laporan/LaporanService` | - | - |
| `Services/Laporan/PdfLaporan` | - | - |
| `Services/Laporan/XlsxLaporan` | - | - |
| `Services/Laporan/ZipPenulis` | - | - |
| `Services/Toko/AksesService` | toko, users | - |
| `Services/Toko/DashboardService` | - | - |
| `Services/Toko/TargetService` | - | - |
| `Services/Akses/BatasPaketService` | transaksi | - |
| `Services/Akses/HalamanService` | - | - |
| `Services/Akses/PaketService` | - | - |
| `Services/Akses/SkemaAksesService` | information_schema | - |
| `Services/Admin/AdminService` | - | - |
| `Services/Admin/TagihanAdminService` | (lewat repository) | (lewat repository) |
| `Services/Admin/MutasiKasAdminService` | (lewat repository) | (lewat repository) |
| `Services/Admin/SkemaKeuanganAdminService` | information_schema | - |
| `Services/Staf/StafService` | - | - |
| `Repositories/Admin/AdminRepository` | akun_pembayaran, toko, users | users |
| `Repositories/Admin/TagihanAdminRepository` | tagihan_admin, users | tagihan_admin |
| `Repositories/Admin/MutasiKasAdminRepository` | mutasi_kas_admin, tagihan_admin, users | mutasi_kas_admin |
| `Repositories/Akses/AksesRepository` | akses_halaman, user_akses_halaman | user_akses_halaman |
| `Repositories/Staf/StafRepository` | toko, users | users |
| `Controllers/Admin/AdminController` | - | - |
| `Controllers/Admin/DasarKeuanganAdminController` | - | - |
| `Controllers/Admin/TagihanAdminController` | - | - |
| `Controllers/Admin/MutasiKasAdminController` | - | - |
| `Controllers/Staf/StafController` | - | - |
| `Services/Toko/TokoService` | - | - |
| `Services/Keuangan/TagihanService` | - | - |
| `Repositories/Keuangan/TagihanRepository` | akun_pembayaran, pemesanan, tagihan, toko, users | mutasi_kas, tagihan |
| `Controllers/Keuangan/TagihanController` | - | - |
| `Services/Pengguna/FeedbackWebsiteService` | - | - |
| `Repositories/Pengguna/FeedbackWebsiteRepository` | feedback_website, users | feedback_website |
| `Controllers/Pengguna/FeedbackWebsiteController` | - | - |
| `Services/Bantuan/RifaService` | bahan_baku, produk | - |
| `Services/Bantuan/RifaAnalisis` | akun_pembayaran, bahan_baku, detail_pemesanan, feedback_pelanggan_usaha, kategori, mutasi_kas, pemesanan, produk, resep, resep_item, riwayat_pemesanan, riwayat_stok, tagihan, transaksi | - |
| `Services/Bantuan/RifaPemahaman`, `RifaPanduan` | - (murni bahasa / pengetahuan) | - |
| `Controllers/Bantuan/RifaController` | - | - |
