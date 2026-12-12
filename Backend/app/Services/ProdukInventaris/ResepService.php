<?php

namespace App\Services\ProdukInventaris;

use PDO;
use Exception;
use Throwable;
use App\Repositories\ProdukInventaris\BahanBakuRepository;
use App\Repositories\ProdukInventaris\ResepRepository;

/**
 * Sistem resep universal (19-11-2026, spesifikasi: resep.md). Satu resep dimiliki TEPAT SATU target:
 * produk jual ATAU bahan baku. Komponennya selalu bahan baku (resep_item). Resep opsional: target tanpa baris
 * resep dianggap tidak punya resep.
 *
 * Pintu masuk:
 *   siapkanBaris()  membaca & memeriksa isian form (bahan, jumlah, konversi satuan) menjadi daftar komponen
 *   simpan()        membuat ATAU mengganti resep sebuah target, dalam satu transaksi
 *   hapus()         menghapus resep sebuah target (tidak menyentuh produk / bahan / stok)
 *   adaSiklus()     menelusuri rantai resep bahan baku (A butuh B, B butuh C, C butuh A)
 *
 * Perhitungan kebutuhan bahan dipisah dari perubahan stok: kebutuhan dihitung KetersediaanService (membaca),
 * stok hanya berubah lewat StokService.
 */
class ResepService
{
    private PDO $pdo;
    private ResepRepository $resep;
    private BahanBakuRepository $bahan;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->resep = new ResepRepository($pdo);
        $this->bahan = new BahanBakuRepository($pdo);
    }

    /**
     * Ubah isian form (array paralel per baris) menjadi daftar komponen yang sudah diperiksa.
     * Kunci input: resep_bahan_id[], resep_jumlah[], resep_satuan[], resep_konversi_aktif[],
     * resep_konversi_jumlah[], resep_konversi_satuan[] (empat terakhir opsional).
     * Jumlah dasar SELALU dihitung ulang di sini; angka hasil hitungan dari browser tidak dipercaya.
     *
     * @param int|null $targetBahanId id bahan baku yang sedang diberi resep (bahan tidak boleh memakai dirinya sendiri)
     * @return array<int, array{bahan_baku_id:int, jumlah_pakai:float, konversi:?array}>
     */
    public function siapkanBaris(int $tokoId, array $in, ?int $targetBahanId = null): array
    {
        $bahanIds = (array)($in['resep_bahan_id'] ?? []);
        $jumlahs = (array)($in['resep_jumlah'] ?? []);
        $satuans = (array)($in['resep_satuan'] ?? []);
        $konversiAktif = (array)($in['resep_konversi_aktif'] ?? []);
        $jumlahKonversi = (array)($in['resep_konversi_jumlah'] ?? []);
        $satuanKonversi = (array)($in['resep_konversi_satuan'] ?? []);

        $stmtKonversiDef = $this->pdo->prepare("
            SELECT id, satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan
            FROM konversi_bahan_baku
            WHERE bahan_baku_id = :bahan_baku_id
              AND LOWER(satuan_tujuan) = LOWER(:satuan_tujuan)
            LIMIT 1
        ");

        $hasil = [];
        $sudah = [];
        $jumlahBaris = count($bahanIds);

        for ($i = 0; $i < $jumlahBaris; $i++) {
            $bahanId = (int)($bahanIds[$i] ?? 0);
            $jumlahDasar = (float)($jumlahs[$i] ?? 0);
            $satuanDasar = SatuanService::normalisasiSatuan((string)($satuans[$i] ?? ''));
            $pakaiKonversi = !empty($konversiAktif[$i]);
            $jumlahTarget = (float)($jumlahKonversi[$i] ?? 0);
            $satuanTarget = SatuanService::normalisasiSatuan((string)($satuanKonversi[$i] ?? ''));

            if ($bahanId <= 0) {
                if ($jumlahDasar > 0 || $jumlahTarget > 0) {
                    throw new Exception('Ada baris resep yang sudah diisi jumlahnya tetapi bahannya belum dipilih.');
                }

                continue; // baris kosong
            }

            $bahan = $this->bahan->cariAktif($bahanId, $tokoId);

            if (!$bahan) {
                throw new Exception('Ada bahan resep yang tidak valid atau tidak aktif.');
            }

            if ($targetBahanId !== null && $bahanId === $targetBahanId) {
                throw new Exception('Bahan baku tidak boleh memakai dirinya sendiri sebagai komponen resep.');
            }

            if (isset($sudah[$bahanId])) {
                throw new Exception('Bahan "' . $bahan['nama_item'] . '" dipilih lebih dari sekali dalam satu resep. Gabungkan jumlahnya dalam satu baris.');
            }

            $satuanBahan = SatuanService::normalisasiSatuan((string)$bahan['satuan']);
            $konversi = null;

            if ($pakaiKonversi) {
                if ($jumlahTarget <= 0 || $satuanTarget === '') {
                    throw new Exception('Data konversi untuk "' . $bahan['nama_item'] . '" belum lengkap.');
                }

                $stmtKonversiDef->execute([
                    ':bahan_baku_id' => $bahanId,
                    ':satuan_tujuan' => $satuanTarget
                ]);

                $def = $stmtKonversiDef->fetch(PDO::FETCH_ASSOC);

                if (!$def) {
                    throw new Exception('Konversi ' . $satuanTarget . ' untuk "' . $bahan['nama_item'] . '" belum tersedia.');
                }

                if (SatuanService::normalisasiSatuan((string)$def['satuan_asal']) !== $satuanBahan) {
                    throw new Exception('Satuan dasar konversi "' . $bahan['nama_item'] . '" tidak sesuai dengan satuan bahan baku.');
                }

                $jumlahDasar = SatuanService::hitungDariKonversiBahan(
                    $jumlahTarget,
                    (float)$def['jumlah_asal'],
                    (float)$def['jumlah_tujuan']
                );

                if ($jumlahDasar === null || $jumlahDasar <= 0) {
                    throw new Exception('Jumlah konversi untuk "' . $bahan['nama_item'] . '" tidak valid.');
                }

                $konversi = [
                    'bahan_baku_konversi_id' => (int)$def['id'],
                    'jumlah_konversi' => $jumlahTarget
                ];
            } else {
                if ($jumlahDasar <= 0) {
                    throw new Exception('Jumlah pakai "' . $bahan['nama_item'] . '" harus lebih dari 0.');
                }

                if ($satuanDasar === '') {
                    $satuanDasar = $satuanBahan;
                }

                if ($satuanDasar !== $satuanBahan) {
                    $dikonversi = SatuanService::hitungKonversiResep($jumlahDasar, $satuanDasar, $satuanBahan);

                    if ($dikonversi === null) {
                        throw new Exception(
                            'Satuan resep ' . $satuanDasar . ' untuk "' . $bahan['nama_item'] .
                            '" tidak sesuai dengan satuan bahan baku ' . $bahan['satuan'] . '.'
                        );
                    }

                    $jumlahDasar = $dikonversi;
                }
            }

            $jumlahPakai = round($jumlahDasar, 2);

            if ($jumlahPakai <= 0) {
                throw new Exception('Jumlah pakai "' . $bahan['nama_item'] . '" terlalu kecil (minimal 0,01).');
            }

            $sudah[$bahanId] = true;
            $hasil[] = [
                'bahan_baku_id' => $bahanId,
                'jumlah_pakai' => $jumlahPakai,
                'konversi' => $konversi
            ];
        }

        return $hasil;
    }

    /**
     * Buat resep sebuah target, atau ganti isinya bila target sudah punya resep. Seluruh langkah dalam satu
     * transaksi (memakai transaksi pemanggil bila sudah ada). Stok tidak disentuh.
     *
     * @param string $tipe  ResepRepository::TARGET_PRODUK | TARGET_BAHAN
     * @param array  $baris keluaran siapkanBaris()
     * @return int id resep
     */
    public function simpan(int $tokoId, string $tipe, int $targetId, float $hasilPerBatch, array $baris): int
    {
        $transaksiSendiri = !$this->pdo->inTransaction();

        try {
            if ($transaksiSendiri) {
                $this->pdo->beginTransaction();
            }

            $this->pastikanTargetMilikToko($tokoId, $tipe, $targetId);

            if (!$baris) {
                throw new Exception('Resep minimal memiliki satu bahan.');
            }

            // Resep produk selalu per 1 porsi; hasil per batch hanya bermakna untuk resep bahan baku.
            $hasil = $tipe === ResepRepository::TARGET_PRODUK ? 1.0 : round($hasilPerBatch, 2);

            if ($hasil <= 0) {
                throw new Exception('Hasil per batch harus lebih dari 0 bila resep diisi.');
            }

            if ($tipe === ResepRepository::TARGET_BAHAN) {
                $komponenIds = array_map(fn($b) => (int)$b['bahan_baku_id'], $baris);

                if (in_array($targetId, $komponenIds, true)) {
                    throw new Exception('Bahan baku tidak boleh memakai dirinya sendiri sebagai komponen resep.');
                }

                if ($this->adaSiklus($targetId, $komponenIds)) {
                    throw new Exception('Resep melingkar: salah satu komponen ternyata memakai bahan baku ini juga.');
                }
            }

            $ada = $this->resep->cariByTarget($tipe, $targetId, true);

            if ($ada) {
                $resepId = (int)$ada['id'];
                $this->resep->ubahHasil($resepId, $hasil);
                $this->resep->hapusItem($resepId);
            } else {
                $resepId = $this->resep->buat($tipe, $targetId, $hasil);
            }

            foreach ($baris as $b) {
                $itemId = $this->resep->tambahItem($resepId, (int)$b['bahan_baku_id'], (float)$b['jumlah_pakai']);

                if (!empty($b['konversi'])) {
                    $this->resep->tambahPemakaianKonversi($itemId, $b['konversi']);
                }
            }

            if ($transaksiSendiri) {
                $this->pdo->commit();
            }

            return $resepId;
        } catch (Throwable $e) {
            if ($transaksiSendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /** Hapus resep sebuah target. Tidak error bila target memang tidak punya resep. */
    public function hapus(int $tokoId, string $tipe, int $targetId): void
    {
        $transaksiSendiri = !$this->pdo->inTransaction();

        try {
            if ($transaksiSendiri) {
                $this->pdo->beginTransaction();
            }

            $this->pastikanTargetMilikToko($tokoId, $tipe, $targetId);
            $this->resep->hapusByTarget($tipe, $targetId);

            if ($transaksiSendiri) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($transaksiSendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Apakah salah satu komponen (langsung atau lewat rantai resep) menuju kembali ke $targetBahanId.
     * Penelusuran menyeluruh (DFS), bukan hanya memeriksa komponen langsung.
     */
    public function adaSiklus(int $targetBahanId, array $komponenIds): bool
    {
        $dikunjungi = [];
        $tumpukan = array_map('intval', $komponenIds);

        while ($tumpukan) {
            $id = array_pop($tumpukan);

            if ($id === $targetBahanId) {
                return true;
            }

            if (isset($dikunjungi[$id])) {
                continue;
            }

            $dikunjungi[$id] = true;

            foreach ($this->resep->komponenIdsBahan($id) as $anak) {
                $tumpukan[] = $anak;
            }
        }

        return false;
    }

    /** Target harus ada DAN milik toko ini (isolasi toko); jenis target selain produk / bahan_baku ditolak. */
    private function pastikanTargetMilikToko(int $tokoId, string $tipe, int $targetId): void
    {
        $tabel = match ($tipe) {
            ResepRepository::TARGET_PRODUK => 'produk',
            ResepRepository::TARGET_BAHAN => 'bahan_baku',
            default => throw new Exception('Jenis target resep tidak dikenal.')
        };

        $stmt = $this->pdo->prepare("SELECT id FROM {$tabel} WHERE id = :id AND toko_id = :toko_id LIMIT 1");
        $stmt->execute([':id' => $targetId, ':toko_id' => $tokoId]);

        if (!$stmt->fetch()) {
            throw new Exception(
                $tipe === ResepRepository::TARGET_PRODUK
                    ? 'Produk tidak ditemukan pada toko ini.'
                    : 'Bahan baku tidak ditemukan pada toko ini.'
            );
        }
    }

    /**
     * Data JSON untuk modal Tambah / Edit Bahan Baku (halaman Bahan Baku), seluruhnya dari graf stok yang
     * sudah dimuat (tanpa query tambahan): daftar komponen yang boleh dipilih + ringkasan per bahan.
     */
    public static function dataModalBahan(array $graf): array
    {
        $opsi = [];
        $items = [];

        foreach ($graf['bahan'] as $id => $b) {
            if ((int)$b['aktif'] !== 1) {
                continue;
            }

            $oto = KetersediaanService::ringkasanResepBahan($graf, (int)$id);
            $punyaResep = $oto !== null && $oto['punya_resep'];

            $opsi[] = [
                'id' => (int)$id,
                'nama' => $b['nama_item'],
                'satuan' => $b['satuan'],
                'punya_resep' => $punyaResep
            ];

            $items[(int)$id] = [
                'id' => (int)$id,
                'nama' => $b['nama_item'],
                'satuan' => $b['satuan'],
                'stok' => (float)$b['stok'],
                'punya_resep' => $punyaResep,
                'hasil' => (float)($b['hasil_per_produksi'] ?? 0),
                'komponen' => $b['komponen'],
                'oto' => $punyaResep ? [
                    'stok_siap' => $oto['stok_siap'],
                    'batch_kapasitas' => $oto['batch_kapasitas'],
                    'jumlah_kapasitas' => $oto['jumlah_kapasitas'],
                    'tersedia' => $oto['tersedia'],
                    'pembatas' => $oto['pembatas']
                ] : null
            ];
        }

        usort($opsi, fn($a, $b) => strcasecmp($a['nama'], $b['nama']));

        return ['komponen_opsi' => $opsi, 'items' => $items];
    }
}
