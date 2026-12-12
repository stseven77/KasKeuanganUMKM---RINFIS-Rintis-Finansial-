# Perbandingan kamus data: lama (phpMyAdmin 28-11-2026) vs normalisasi 02-12-2026

Kamus lama dibaca dari PDF `Tampilan cetak - phpMyAdmin 4.9.0.1` yang diunggah. Kamus baru dibaca dari rancangan normalisasi (`kamus-data-normalisasi-02-12-2026.pdf`).

- Tabel lama: **31**, tabel baru: **32**.
- Tabel lama yang digabung: `tagihan_admin` ke `tagihan`, `mutasi_kas_admin` ke `mutasi_kas`.
- Tabel baru: `meja`, `pelunasan_tagihan`, `item_target`.
- Arsip sementara, bukan bagian desain baru: `riwayat_stok_produk_lama`, `tagihan_admin_lama`, `mutasi_kas_admin_lama`. Ketiganya di-DROP setelah uji.

## 1. Status tabel

| Tabel lama | Tabel baru | Status |
|---|---|---|
| akses_halaman | fitur | ganti nama |
| akun_pembayaran | akun_pembayaran | tetap |
| antrian_pesanan | antrian_pesanan | berubah (kolom) |
| bahan_baku | bahan_baku | tetap |
| bahan_baku_konversi | konversi_bahan_baku | ganti nama |
| detail_pemesanan | detail_pemesanan | berubah (kolom) |
| detail_pemesanan_bahan | detail_pemesanan_bahan | tetap |
| diskon | diskon | berubah (kolom) |
| diskon_item | item_diskon | ganti nama |
| feedback_pelanggan_usaha | ulasan_pelanggan | ganti nama |
| feedback_website | masukan_website | ganti nama |
| kategori | kategori | berubah (kolom) |
| mutasi_kas | mutasi_kas | berubah (kolom) |
| mutasi_kas_admin | → mutasi_kas | digabung |
| otp_tokens | kode_otp | ganti nama |
| pemesanan | pemesanan | berubah (kolom) |
| pengaturan_struk | pengaturan_struk | berubah (kolom) |
| perusahaan | perusahaan | berubah (kolom) |
| produk | produk | tetap |
| resep | resep | berubah (kolom) |
| resep_item | item_resep | ganti nama |
| resep_konversi_pemakaian | konversi_pemakaian_resep | ganti nama |
| riwayat_pemesanan | riwayat_pemesanan | berubah (kolom) |
| riwayat_stok | riwayat_stok | berubah (kolom) |
| tagihan | tagihan | berubah (kolom) |
| tagihan_admin | → tagihan | digabung |
| target_penjualan | target_penjualan | berubah (kolom) |
| toko | toko | berubah (kolom) |
| transaksi | transaksi | berubah (kolom) |
| users | pengguna | ganti nama |
| user_akses_halaman | pengguna_fitur | ganti nama |
| (baru) | meja | baru |
| (baru) | pelunasan_tagihan | baru, dari baris anak tagihan |
| (baru) | item_target | baru, dari kolom produk dan kategori di target |
| riwayat_stok (produk) | (dihapus dari desain) | data produk diarsipkan ke riwayat_stok_produk_lama, lalu di-DROP setelah uji |

## 2. Perubahan kolom per tabel

### akses_halaman → fitur

Diganti nama:

- `nama_halaman` → `nama_fitur`
- `file_path` → `path_berkas`

Dibuang: `urutan`, `aktif`

### antrian_pesanan → antrian_pesanan

Diganti nama:

- `ip_hash` → `hash_ip`

### detail_pemesanan → detail_pemesanan

Dibuang: `subtotal`

### diskon → diskon

Diganti nama:

- `created_at` → `dibuat_pada`

### diskon_item → item_diskon

Diganti nama:

- `target_tipe` → `jenis_sasaran`
- `target_id` → `id_sasaran`
- `qty_syarat` → `jumlah_syarat`

### feedback_pelanggan_usaha → ulasan_pelanggan

Diganti nama:

- `created_at` → `dibuat_pada`

Dibuang: `toko_id`, `transaksi_id`, `nama_pelanggan`

### feedback_website → masukan_website

Diganti nama:

- `users_id` → `pengguna_id`
- `created_at` → `dibuat_pada`

### kategori → kategori

Dibuang: `ikon`, `warna`

### mutasi_kas → mutasi_kas

Diganti nama:

- `users_id` → `pengguna_id`

Dibuang: `toko_id`, `tagihan_id`

Ditambahkan: `pelunasan_id`

### otp_tokens → kode_otp

Diganti nama:

- `users_id` → `pengguna_id`
- `otp_code` → `kode`
- `created_at` → `dibuat_pada`
- `expires_at` → `kedaluwarsa_pada`

### pemesanan → pemesanan

Diganti nama:

- `users_id` → `pengguna_id`

Dibuang: `stok_terpotong`

Ditambahkan: `meja_id`

### pengaturan_struk → pengaturan_struk

Diganti nama:

- `updated_at` → `diubah_pada`

### perusahaan → perusahaan

Diganti nama:

- `created_at` → `dibuat_pada`

Dibuang: `asal_user_id`

Ditambahkan: `paket`, `periode_paket`, `batas_toko`

### resep → resep

Diganti nama:

- `hasil_per_batch` → `hasil_per_produksi`
- `created_at` → `dibuat_pada`

### resep_konversi_pemakaian → konversi_pemakaian_resep

Dibuang: `satuan_konversi`, `jumlah_dasar`, `satuan_dasar`

### riwayat_pemesanan → riwayat_pemesanan

Diganti nama:

- `users_id` → `pengguna_id`
- `created_at` → `dibuat_pada`

Dibuang: `toko_id`

### riwayat_stok → riwayat_stok

Diganti nama:

- `created_at` → `dibuat_pada`
- `users_id` → `pengguna_id`

Dibuang: `toko_id`, `produk_id`

### tagihan → tagihan

Diganti nama:

- `users_id` → `pengguna_id`
- `created_at` → `dibuat_pada`

Dibuang: `induk_id`, `jenis_bayar`, `akun_pembayaran_id`, `nominal_bayar`, `tanggal_bayar`, `asal_pembayaran_id`

Ditambahkan: `perusahaan_id`, `sumber`, `paket`, `periode_mulai`, `periode_akhir`

### target_penjualan → target_penjualan

Diganti nama:

- `created_at` → `dibuat_pada`

Dibuang: `kategori_id`, `produk_id`

### toko → toko

Diganti nama:

- `created_at` → `dibuat_pada`

### transaksi → transaksi

Dibuang: `toko_id`, `kembalian`

### users → pengguna

Diganti nama:

- `password` → `kata_sandi`
- `role` → `peran`
- `created_at` → `dibuat_pada`
- `google_id` → `id_google`
- `role_asli` → `peran_asli`

Dibuang: `paket`, `periode_paket`, `batas_toko`

### user_akses_halaman → pengguna_fitur

Diganti nama:

- `users_id` → `pengguna_id`
- `akses_halaman_id` → `fitur_id`
- `created_at` → `dibuat_pada`

### Tabel yang digabung

**tagihan_admin → tagihan** (lingkup admin, tidak ada toko):

- `users_id` → `pengguna_id` (pencatat).
- `pengguna_id` (owner yang berutang paket) → `perusahaan_id`.
- `sumber`, `paket`, `periode_mulai`, `periode_akhir`, `nama_tagihan`, `pihak`, `nomor_telepon`, `keterangan`, `jenis`, `total_nominal`, `sisa_nominal`, `bunga_persen`, `tenggat_waktu`, `status`, `frekuensi`, `created_at` → `dibuat_pada` disalin ke `tagihan`.
- `induk_id`, `jenis_bayar`, `nominal_bayar`, `tanggal_bayar`, `dicatat_kas`: baris pembayarannya pindah ke `pelunasan_tagihan`. `dicatat_kas` dibuang.

**mutasi_kas_admin → mutasi_kas** (kas admin, akun kosong):

- `users_id` → `pengguna_id`.
- `tagihan_admin_id` dibuang. Mutasi admin yang berasal dari pembayaran sekarang menunjuk ke `pelunasan_id`.
- `nominal_masuk`, `nominal_keluar`, `tanggal`, `keterangan` disalin apa adanya.

## 3. Perubahan aturan kolom (NULL / NOT NULL dan CHECK)

| Tabel | Kolom | Lama | Baru |
|---|---|---|---|
| detail_pemesanan | nama_produk | NULL | NOT NULL (snapshot nama wajib ada) |
| transaksi | pemesanan_id | NULL | NOT NULL |
| ulasan_pelanggan (dari feedback_pelanggan_usaha) | pemesanan_id | NULL | NOT NULL |
| riwayat_stok | bahan_baku_id | NULL | NOT NULL (baris produk dipindah) |
| perusahaan / users | users.perusahaan_id | NULL | NOT NULL untuk semua peran; super admin masuk perusahaan internal |
| users | users.toko_id | NULL | NOT NULL untuk karyawan dan owner_cabang (CHECK) |
| tagihan | toko_id | NOT NULL | NULL untuk tagihan paket dari Rinfis |
| mutasi_kas | toko_id, akun_pembayaran_id | NOT NULL | NULL untuk kas admin (akun kosong) |
| resep_konversi_pemakaian | bahan_baku_konversi_id | NULL | NOT NULL (CHECK) |
| pemesanan | meja_id | (tidak ada) | NULL, bawa pulang |

## 4. Tabel baru dan perubahan besar

- **meja**: nomor meja per toko. `pemesanan.meja_id` menunjuk ke sini.
- **pelunasan_tagihan**: setiap pembayaran atau cicilan tagihan. Dulu baris pembayaran disimpan di `tagihan` lewat `induk_id`.
- **item_target**: sasaran target (produk atau kategori), polimorfik. Dulu `kategori_id` dan `produk_id` ada di `target_penjualan`.
- **pengguna_fitur** (dari `user_akses_halaman`) dan **fitur** (dari `akses_halaman`): hak akses per fitur.
- `perusahaan` menyimpan `paket`, `periode_paket`, dan `batas_toko`. Dulu ada di `users`.
- `pelunasan_tagihan` tidak punya `dicatat_kas` dan `pengguna_id`. Pelaku pembayaran ada di `mutasi_kas.pengguna_id`.
- `mutasi_kas` menyimpan `pelunasan_id` dan tidak lagi menyimpan `tagihan_id`.

## 5. Hal yang tidak berubah

- `akun_pembayaran.saldo`, `tagihan.sisa_nominal`, dan `tagihan.status` tetap kolom tersimpan (cache). Semula sempat dibuat view lalu dibatalkan.
- `detail_pemesanan.harga_satuan`, `nominal_diskon`, dan `transaksi.total_belanja` tetap sebagai salinan saat transaksi.
- `antrian_pesanan` tetap, karena dipakai sebagai tahap masuk pesanan QR.

## 6. Catatan verifikasi

Semua kolom hasil ganti nama ada di skema baru.
