<?php

namespace App\Services\Perusahaan;

use Exception;

/**
 * Unggah dan hapus LOGO perusahaan (26-11-2026): folder upload-foto/foto-logo/ (sejajar dengan foto-produk dan foto-qris). Hanya nama berkas yang
 * disimpan di database (perusahaan.logo). Logo tampil di struk pembayaran semua toko perusahaan itu (lihat PembayaranService::struk).
 *
 * Aturan sama ketatnya dengan foto QRIS (berkas ini dimuat di halaman publik dan dicetak):
 *   - hanya JPG, PNG, atau WebP (tanpa GIF / SVG, karena SVG dapat memuat skrip);
 *   - maksimal 2 MB, dan sisi terpanjang gambar paling banyak 4000 px (mencegah gambar raksasa memakan memori saat dicetak);
 *   - isi berkas harus benar-benar gambar (getimagesize), ekstensi ditentukan dari isi, bukan dari nama unggahan.
 */
class FotoLogoService
{
    public const MAKS_BYTE = 2097152; // 2 MB
    public const MAKS_SISI = 4000;

    private const TIPE_GAMBAR = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp'
    ];

    public static function folder(): string
    {
        return __DIR__ . '/../../../upload-foto/foto-logo/';
    }

    /** Nama berkas logo yang sah (dipakai juga untuk memeriksa nilai database sebelum dihapus / ditampilkan). */
    public static function namaSah(?string $nama): bool
    {
        return $nama !== null && (bool)preg_match('/^logo_[A-Za-z0-9._-]+$/', $nama);
    }

    /**
     * Simpan berkas unggahan ($_FILES['logo']). Mengembalikan nama berkas, atau null bila tidak ada unggahan.
     *
     * @throws Exception bila terlalu besar, bukan gambar yang didukung, atau gagal menyimpan
     */
    public function simpan(?array $berkas, int $perusahaanId): ?string
    {
        $kode = $berkas['error'] ?? UPLOAD_ERR_NO_FILE;

        if (!$berkas || $kode === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($kode === UPLOAD_ERR_INI_SIZE || $kode === UPLOAD_ERR_FORM_SIZE || (int)($berkas['size'] ?? 0) > self::MAKS_BYTE) {
            throw new Exception('Ukuran logo melebihi batas (maksimal 2 MB).');
        }

        if ($kode !== UPLOAD_ERR_OK) {
            throw new Exception('Logo gagal diunggah. Silakan coba lagi.');
        }

        // @: berkas rusak / bukan gambar tidak boleh memunculkan peringatan PHP ke halaman.
        $info = @getimagesize($berkas['tmp_name']);
        $ekstensi = $info !== false ? (self::TIPE_GAMBAR[$info[2]] ?? null) : null;

        if ($ekstensi === null) {
            throw new Exception('Format logo tidak didukung. Gunakan JPG, PNG, atau WebP.');
        }

        if ($info[0] > self::MAKS_SISI || $info[1] > self::MAKS_SISI) {
            throw new Exception('Dimensi logo terlalu besar (maksimal ' . self::MAKS_SISI . ' px pada sisi terpanjang).');
        }

        if (!is_dir(self::folder())) {
            mkdir(self::folder(), 0755, true);
        }

        $nama = 'logo_' . $perusahaanId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ekstensi;

        if (!move_uploaded_file($berkas['tmp_name'], self::folder() . $nama)) {
            throw new Exception('Gagal menyimpan logo.');
        }

        return $nama;
    }

    /**
     * Hapus berkas logo bila ada (aman dipanggil dengan null / berkas yang sudah tidak ada). Hanya berkas bernama logo_* yang boleh dihapus,
     * jadi nilai database yang janggal (mis. "../" atau "index.html") tidak bisa menghapus berkas lain.
     */
    public function hapus(?string $nama): void
    {
        if (!self::namaSah($nama)) {
            return;
        }

        $path = self::folder() . $nama;

        if (is_file($path)) {
            unlink($path);
        }
    }
}
