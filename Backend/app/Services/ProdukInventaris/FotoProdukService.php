<?php

namespace App\Services\ProdukInventaris;

use Exception;

/**
 * Unggah dan hapus foto produk (folder upload-foto/foto-produk/, sejajar dengan assets/ dan include/).
 * Aturan sama dengan produk_process.php sebelumnya: jpg, jpeg, png, webp, gif.
 */
class FotoProdukService
{
    private static function folder(): string
    {
        return __DIR__ . '/../../../upload-foto/foto-produk/';
    }

    /**
     * Simpan berkas unggahan ($_FILES['foto_produk']).
     * Mengembalikan nama berkas, atau null bila tidak ada unggahan.
     *
     * @throws Exception bila format tidak didukung atau gagal menyimpan
     */
    public function simpan(?array $berkas, string $pesanGagal): ?string
    {
        if (!$berkas || ($berkas['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $ekstensi = strtolower(pathinfo($berkas['name'], PATHINFO_EXTENSION));

        if (!in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            throw new Exception('Format foto tidak didukung.');
        }

        $nama = 'produk_' . time() . '_' . random_int(100, 999) . '.' . $ekstensi;

        if (!is_dir(self::folder())) {
            mkdir(self::folder(), 0755, true);
        }

        if (!move_uploaded_file($berkas['tmp_name'], self::folder() . $nama)) {
            throw new Exception($pesanGagal);
        }

        return $nama;
    }

    /** Hapus berkas foto bila ada (aman dipanggil dengan null / berkas yang sudah tidak ada). */
    public function hapus(?string $nama): void
    {
        if (empty($nama)) {
            return;
        }

        $path = self::folder() . $nama;

        if (is_file($path)) {
            unlink($path);
        }
    }
}
