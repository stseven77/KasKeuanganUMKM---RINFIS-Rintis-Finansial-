<?php

namespace App\Services\Keuangan;

use Exception;

/**
 * Unggah dan hapus foto QRIS akun pembayaran (folder upload-foto/foto-qris/, sejajar dengan
 * assets/ dan include/). Hanya nama berkas yang disimpan di database (akun_pembayaran.foto_qris).
 *
 * Lebih ketat daripada foto produk karena gambar ini dipindai pelanggan untuk membayar:
 *   - hanya JPG, PNG, atau WebP (tanpa GIF);
 *   - maksimal 2 MB;
 *   - isi berkas harus benar-benar gambar (diperiksa lewat getimagesize, bukan dari ekstensi);
 *   - ekstensi nama berkas ditentukan dari isi gambar, bukan dari nama unggahan.
 */
class FotoQrisService
{
    public const MAKS_BYTE = 2097152; // 2 MB

    private const TIPE_GAMBAR = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp'
    ];

    private static function folder(): string
    {
        return __DIR__ . '/../../../upload-foto/foto-qris/';
    }

    /**
     * Simpan berkas unggahan ($_FILES['foto_qris']).
     * Mengembalikan nama berkas, atau null bila tidak ada unggahan.
     *
     * @throws Exception bila terlalu besar, bukan gambar yang didukung, atau gagal menyimpan
     */
    public function simpan(?array $berkas, int $tokoId): ?string
    {
        $kode = $berkas['error'] ?? UPLOAD_ERR_NO_FILE;

        if (!$berkas || $kode === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($kode === UPLOAD_ERR_INI_SIZE || $kode === UPLOAD_ERR_FORM_SIZE) {
            throw new Exception('Ukuran foto QRIS melebihi batas (maksimal 2 MB).');
        }

        if ($kode !== UPLOAD_ERR_OK) {
            throw new Exception('Foto QRIS gagal diunggah. Silakan coba lagi.');
        }

        if ((int)($berkas['size'] ?? 0) > self::MAKS_BYTE) {
            throw new Exception('Ukuran foto QRIS melebihi batas (maksimal 2 MB).');
        }

        // @: berkas rusak / bukan gambar tidak boleh memunculkan peringatan PHP ke halaman.
        $info = @getimagesize($berkas['tmp_name']);
        $ekstensi = $info !== false ? (self::TIPE_GAMBAR[$info[2]] ?? null) : null;

        if ($ekstensi === null) {
            throw new Exception('Format foto QRIS tidak didukung. Gunakan JPG, PNG, atau WebP.');
        }

        if (!is_dir(self::folder())) {
            mkdir(self::folder(), 0755, true);
        }

        $nama = 'qris_' . $tokoId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ekstensi;

        if (!move_uploaded_file($berkas['tmp_name'], self::folder() . $nama)) {
            throw new Exception('Gagal menyimpan foto QRIS.');
        }

        return $nama;
    }

    /**
     * Hapus berkas foto QRIS bila ada (aman dipanggil dengan null / berkas yang sudah tidak ada).
     * Hanya berkas bernama qris_* yang boleh dihapus, jadi nilai database yang janggal
     * (mis. "../" atau "index.html") tidak bisa menghapus berkas lain.
     */
    public function hapus(?string $nama): void
    {
        if ($nama === null || $nama === '' || !preg_match('/^qris_[A-Za-z0-9._-]+$/', $nama)) {
            return;
        }

        $path = self::folder() . $nama;

        if (is_file($path)) {
            unlink($path);
        }
    }
}
