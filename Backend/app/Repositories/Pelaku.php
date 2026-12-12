<?php

namespace App\Repositories;

/**
 * Pelaku sebuah catatan riwayat: siapa (pengguna.id) yang melakukan kegiatan yang dicatat di mutasi_kas dan riwayat_stok, supaya
 * halaman Mutasi Kas dan Riwayat Stok dapat menampilkan kolom "Oleh". (Riwayat Transaksi memakai riwayat_pemesanan.pengguna_id.)
 *
 * Pelaku diambil dari SESI pengguna yang sedang login saat catatan ditulis, jadi semua jalur penulisan (pembayaran Kasir, pembatalan, mutasi manual,
 * pelunasan tagihan, catat stok, produksi setengah jadi, pemakaian stok oleh pesanan) tercatat tanpa mengubah puluhan tanda tangan metode.
 * Tanpa sesi (mis. proses otomatis) = NULL, ditampilkan "-".
 *
 * Sejak normalisasi 02-12-2026 kolom pengguna_id selalu ada di mutasi_kas dan riwayat_stok, jadi tidak ada lagi pemeriksaan kolom.
 */
final class Pelaku
{
    /** Id pengguna yang sedang login, atau null bila tidak ada sesi. */
    public static function id(): ?int
    {
        $id = (int)($_SESSION['user_id'] ?? 0);

        return $id > 0 ? $id : null;
    }
}
