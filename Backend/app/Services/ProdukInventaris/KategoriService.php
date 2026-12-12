<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use App\Repositories\ProdukInventaris\KategoriRepository;

class KategoriService
{
    private KategoriRepository $kategori;

    public function __construct(PDO $pdo)
    {
        $this->kategori = new KategoriRepository($pdo);
    }

    public function tangani(string $aksi, int $tokoId, array $in): string
    {
        return match ($aksi) {
            'tambah' => $this->tambah($tokoId, $in),
            'edit' => $this->ubah($tokoId, $in),
            'hapus' => $this->hapus($tokoId, $in),
            default => throw new Exception('Aksi kategori tidak dikenali.')
        };
    }

    private function tambah(int $tokoId, array $in): string
    {
        $nama = trim($in['nama_kategori'] ?? '');

        if ($nama === '') {
            throw new Exception('Nama kategori tidak boleh kosong.');
        }

        if ($this->kategori->namaAda($tokoId, $nama)) {
            throw new Exception('Kategori tersebut sudah ada.');
        }

        $this->kategori->tambah($tokoId, $nama);

        return 'Kategori baru berhasil ditambahkan!';
    }

    private function ubah(int $tokoId, array $in): string
    {
        $id = (int)($in['kategori_id'] ?? 0);
        $nama = trim($in['nama_kategori'] ?? '');

        if ($id <= 0) {
            throw new Exception('Data kategori tidak valid.');
        }

        if ($nama === '') {
            throw new Exception('Nama kategori tidak boleh kosong.');
        }

        $lama = $this->kategori->cari($id, $tokoId);

        if (!$lama) {
            throw new Exception('Kategori tidak ditemukan.');
        }
        if ($nama !== $lama['nama_kategori'] && $this->kategori->namaAdaSelain($tokoId, $nama, $id)) {
            throw new Exception('Kategori tersebut sudah ada.');
        }

        $this->kategori->perbarui($id, $tokoId, $nama);

        return 'Perubahan kategori berhasil disimpan!';
    }

    private function hapus(int $tokoId, array $in): string
    {
        $id = (int)($in['kategori_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception('Data kategori tidak valid.');
        }

        if ($this->kategori->hapus($id, $tokoId) <= 0) {
            throw new Exception('Kategori tidak ditemukan.');
        }

        return 'Kategori berhasil dihapus!';
    }

    public function tambahCepat(int $tokoId, string $nama): array
    {
        $nama = trim($nama);

        if ($tokoId <= 0 || $nama === '') {
            throw new Exception('Nama kategori tidak boleh kosong.');
        }

        if ($this->kategori->namaAda($tokoId, $nama)) {
            throw new Exception('Kategori tersebut sudah ada.');
        }

        return [
            'id' => $this->kategori->tambah($tokoId, $nama),
            'nama_kategori' => $nama
        ];
    }
}
