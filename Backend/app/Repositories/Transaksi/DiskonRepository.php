<?php

namespace App\Repositories\Transaksi;

use PDO;

/**
 * Akses data diskon (tabel diskon + item_diskon) dan data pendukung perhitungannya (produk, bahan
 * baku, resep). Hanya SQL; aturan ada di Services/Transaksi/DiskonService, hitungannya di DiskonMesin.
 *
 * Catatan placeholder: ATTR_EMULATE_PREPARES = false, jadi satu nama placeholder tidak boleh muncul dua kali dalam satu query.
 */
class DiskonRepository
{
    public const TIPE = ['paket_harga', 'potongan_produk', 'bahan_baku_kritis'];
    public const JENIS = ['nominal', 'persen', 'harga_pas'];
    /** Kedalaman maksimum bahan setengah jadi yang bersarang saat mencari bahan baku sebuah produk. */
    private const KEDALAMAN_RESEP = 6;

    private PDO $pdo;
    private ?bool $skemaAda = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Apakah tabel diskon + item_diskon dan kolom diskon di detail_pemesanan sudah ada. Dicatat per permintaan. */
    public function skemaSiap(): bool
    {
        if ($this->skemaAda === null) {
            try {
                $tabel = (int)$this->pdo->query(
                    "SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('diskon', 'item_diskon')"
                )->fetchColumn();
                $kolom = (int)$this->pdo->query(
                    "SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME IN ('diskon_id', 'nominal_diskon')"
                )->fetchColumn();
                $this->skemaAda = $tabel === 2 && $kolom === 2;
            } catch (\Throwable $e) {
                $this->skemaAda = false;
            }
        }

        return $this->skemaAda;
    }

    /** Waktu sekarang menurut server MySQL ('Y-m-d H:i:s'), sama dengan zona waktu kolom waktu_mulai / waktu_selesai. */
    public function sekarangDb(): string
    {
        return (string)$this->pdo->query('SELECT NOW()')->fetchColumn();
    }

    // ------------------------------------------------------------------------------------------------ baca

    /**
     * Semua diskon toko beserta syaratnya (item) dan pemakaian (jumlah baris pesanan + total potongan, pesanan batal tidak dihitung).
     * Yang terbaru lebih dulu.
     *
     * @return array<int, array<string, mixed>> setiap baris memuat 'item' = [[tipe, id, qty, nama], ...]
     */
    public function daftar(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.toko_id, d.nama_diskon, d.tipe_diskon, d.jenis_potongan, d.nilai_potongan,
                    d.waktu_mulai, d.waktu_selesai, d.hari_berlaku, d.aktif, d.dibuat_pada, d.khusus_member, d.poin_tukar,
                    (SELECT COUNT(*) FROM detail_pemesanan dp JOIN pemesanan pm ON pm.id = dp.pemesanan_id
                      WHERE dp.diskon_id = d.id AND pm.status_pesanan <> 'batal') AS dipakai_baris,
                    (SELECT COALESCE(SUM(dp2.nominal_diskon), 0) FROM detail_pemesanan dp2 JOIN pemesanan pm2 ON pm2.id = dp2.pemesanan_id
                      WHERE dp2.diskon_id = d.id AND pm2.status_pesanan <> 'batal') AS total_potongan
             FROM diskon d
             WHERE d.toko_id = :toko_id
             ORDER BY d.aktif DESC, d.id DESC
             LIMIT 200"
        );
        $stmt->execute([':toko_id' => $tokoId]);
        $baris = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->lengkapiItem($baris);
    }

    /** Satu diskon toko beserta itemnya, atau null. */
    public function cari(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari_berlaku, aktif, dibuat_pada,
                    khusus_member, poin_tukar
             FROM diskon WHERE id = :id AND toko_id = :toko_id LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return $this->lengkapiItem([$row])[0];
    }

    /** Jumlah diskon milik toko (batas jumlah promo). */
    public function jumlah(int $tokoId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM diskon WHERE toko_id = :toko_id');
        $stmt->execute([':toko_id' => $tokoId]);

        return (int)$stmt->fetchColumn();
    }

    /** Apakah diskon pernah dipakai di baris pesanan mana pun (termasuk pesanan batal: riwayat uangnya harus utuh). */
    public function pernahDipakai(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM detail_pemesanan WHERE diskon_id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Diskon AKTIF toko (aktif = 1) beserta itemnya dalam bentuk yang diminta DiskonMesin. Penyaringan periode dan hari dilakukan
     * pemanggil (DiskonService::aturanBerlaku) terhadap waktu server. $denganNama = sertakan nama target (untuk tampilan promo).
     *
     * @return array<int, array<string, mixed>>
     */
    public function aktif(int $tokoId, bool $denganNama = false): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, toko_id, nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari_berlaku, aktif,
                    khusus_member, poin_tukar
             FROM diskon WHERE toko_id = :toko_id AND aktif = 1 ORDER BY id ASC'
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $this->lengkapiItem($stmt->fetchAll(PDO::FETCH_ASSOC), $denganNama);
    }

    /** Tambahkan 'item' ke setiap baris diskon ($denganNama: sertakan nama target untuk tampilan). */
    private function lengkapiItem(array $baris, bool $denganNama = true): array
    {
        if (!$baris) {
            return [];
        }

        $ids = array_map(static fn (array $b): int => (int)$b['id'], $baris);
        $in = implode(',', array_fill(0, count($ids), '?'));

        $nama = $denganNama ? 'COALESCE(p.nama_produk, b.nama_item)' : 'NULL';

        $stmt = $this->pdo->prepare(
            "SELECT di.diskon_id, di.produk_id, di.bahan_baku_id, di.jumlah_syarat, $nama AS nama
             FROM item_diskon di
             LEFT JOIN produk p ON p.id = di.produk_id
             LEFT JOIN bahan_baku b ON b.id = di.bahan_baku_id
             WHERE di.diskon_id IN ($in)
             ORDER BY di.id ASC"
        );
        $stmt->execute($ids);
        $perDiskon = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $it) {
            // 'tipe' hanya penanda lokal untuk DiskonMesin: 'produk' bila produk_id terisi, selain itu 'bahan_baku'.
            $adaProduk = $it['produk_id'] !== null;
            $perDiskon[(int)$it['diskon_id']][] = [
                'tipe' => $adaProduk ? 'produk' : 'bahan_baku',
                'id' => (int)($adaProduk ? $it['produk_id'] : $it['bahan_baku_id']),
                'qty' => max(1, (int)$it['jumlah_syarat']),
                'nama' => (string)($it['nama'] ?? '')
            ];
        }

        foreach ($baris as &$b) {
            $b['item'] = $perDiskon[(int)$b['id']] ?? [];
        }
        unset($b);

        return $baris;
    }

    // ------------------------------------------------------------------------------------------------ tulis

    /** @return int id diskon baru */
    public function tambah(int $tokoId, string $nama, string $tipe, string $jenis, string $nilai, ?string $mulai, ?string $selesai, ?string $hari, bool $khususMember = false, int $poinTukar = 0): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO diskon (toko_id, nama_diskon, tipe_diskon, jenis_potongan, nilai_potongan, waktu_mulai, waktu_selesai, hari_berlaku, aktif, khusus_member, poin_tukar)
             VALUES (:toko_id, :nama, :tipe, :jenis, :nilai, :mulai, :selesai, :hari, 1, :khusus, :poin)'
        );
        $stmt->execute([
            ':toko_id' => $tokoId, ':nama' => $nama, ':tipe' => $tipe, ':jenis' => $jenis, ':nilai' => $nilai,
            ':mulai' => $mulai, ':selesai' => $selesai, ':hari' => $hari,
            ':khusus' => $khususMember ? 1 : 0, ':poin' => $poinTukar
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function perbarui(int $id, int $tokoId, string $nama, string $tipe, string $jenis, string $nilai, ?string $mulai, ?string $selesai, ?string $hari, bool $khususMember = false, int $poinTukar = 0): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE diskon
             SET nama_diskon = :nama, tipe_diskon = :tipe, jenis_potongan = :jenis, nilai_potongan = :nilai,
                 waktu_mulai = :mulai, waktu_selesai = :selesai, hari_berlaku = :hari,
                 khusus_member = :khusus, poin_tukar = :poin
             WHERE id = :id AND toko_id = :toko_id'
        );
        $stmt->execute([
            ':nama' => $nama, ':tipe' => $tipe, ':jenis' => $jenis, ':nilai' => $nilai,
            ':mulai' => $mulai, ':selesai' => $selesai, ':hari' => $hari,
            ':khusus' => $khususMember ? 1 : 0, ':poin' => $poinTukar,
            ':id' => $id, ':toko_id' => $tokoId
        ]);
    }

    /** Ganti seluruh syarat sebuah diskon. @param array<int, array{tipe:string, id:int, qty:int}> $item */
    public function gantiItem(int $diskonId, array $item): void
    {
        $hapus = $this->pdo->prepare('DELETE FROM item_diskon WHERE diskon_id = :diskon_id');
        $hapus->execute([':diskon_id' => $diskonId]);

        $stmt = $this->pdo->prepare('INSERT INTO item_diskon (diskon_id, produk_id, bahan_baku_id, jumlah_syarat) VALUES (:diskon_id, :produk_id, :bahan_baku_id, :qty)');

        foreach ($item as $it) {
            // Tepat satu sasaran per baris: produk_id ATAU bahan_baku_id.
            $stmt->execute([
                ':diskon_id' => $diskonId,
                ':produk_id' => $it['tipe'] === 'produk' ? $it['id'] : null,
                ':bahan_baku_id' => $it['tipe'] === 'bahan_baku' ? $it['id'] : null,
                ':qty' => $it['qty']
            ]);
        }
    }

    public function setAktif(int $id, int $tokoId, bool $aktif): int
    {
        $stmt = $this->pdo->prepare('UPDATE diskon SET aktif = :aktif WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':aktif' => $aktif ? 1 : 0, ':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    /** @return int jumlah baris terhapus (syarat ikut terhapus lewat ON DELETE CASCADE) */
    public function hapus(int $id, int $tokoId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM diskon WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    // ------------------------------------------------------------------------------------------------ data pendukung

    /** Produk aktif toko untuk pilihan formulir dan simulasi harga. @return array<int, array{id:int, nama_produk:string, harga_jual:float}> */
    public function produkToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_produk, harga_jual FROM produk WHERE toko_id = :toko_id AND aktif = 1 ORDER BY nama_produk ASC');
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Bahan baku aktif toko beserta stok (membantu memilih bahan yang perlu dihabiskan). */
    public function bahanToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_item, stok, satuan FROM bahan_baku WHERE toko_id = :toko_id AND aktif = 1 ORDER BY nama_item ASC');
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Id yang benar-benar milik toko dari daftar $ids pada tabel $tabel ('produk' | 'bahan_baku'). @return int[] */
    public function milikToko(string $tabel, array $ids, int $tokoId): array
    {
        if (!in_array($tabel, ['produk', 'bahan_baku'], true) || !$ids) {
            return [];
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT id FROM $tabel WHERE toko_id = ? AND id IN ($in)");
        $stmt->execute(array_merge([$tokoId], $ids));

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Bahan baku (termasuk komponen bahan setengah jadi yang bersarang) untuk produk-produk $produkIds.
     * Bahan sebuah produk = komponen resep produk itu (resep.produk_id -> resep_item), bahan barang jadinya (produk.bahan_baku_id),
     * serta, untuk setiap bahan yang sendiri punya resep (resep.bahan_baku_id -> resep_item), komponen-komponennya, sampai
     * KEDALAMAN_RESEP tingkat (dengan penjaga putaran).
     *
     * @param int[] $produkIds
     * @return array<int, array{bahan:int[]}> produk_id => info (hanya produk milik toko)
     */
    public function infoProduk(int $tokoId, array $produkIds): array
    {
        $produkIds = array_values(array_unique(array_map('intval', $produkIds)));

        if (!$produkIds) {
            return [];
        }

        $in = implode(',', array_fill(0, count($produkIds), '?'));
        $stmt = $this->pdo->prepare("SELECT id, bahan_baku_id FROM produk WHERE toko_id = ? AND id IN ($in)");
        $stmt->execute(array_merge([$tokoId], $produkIds));
        $info = [];
        $bahanAwal = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $pid = (int)$p['id'];
            $info[$pid] = ['bahan' => []];
            $bahanAwal[$pid] = [];

            if (!empty($p['bahan_baku_id'])) {
                $bahanAwal[$pid][(int)$p['bahan_baku_id']] = true;
            }
        }

        if (!$info) {
            return [];
        }

        $in = implode(',', array_fill(0, count($info), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT r.produk_id, ri.bahan_baku_id
             FROM resep r JOIN item_resep ri ON ri.resep_id = r.id
             WHERE r.produk_id IN ($in)"
        );
        $stmt->execute(array_keys($info));

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $bahanAwal[(int)$r['produk_id']][(int)$r['bahan_baku_id']] = true;
        }

        // Resep bahan setengah jadi milik toko: bahan target => komponen.
        $stmt = $this->pdo->prepare(
            'SELECT r.bahan_baku_id AS target, ri.bahan_baku_id AS komponen
             FROM resep r
             JOIN item_resep ri ON ri.resep_id = r.id
             JOIN bahan_baku b ON b.id = r.bahan_baku_id
             WHERE b.toko_id = ?'
        );
        $stmt->execute([$tokoId]);
        $komponenBahan = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $komponenBahan[(int)$r['target']][] = (int)$r['komponen'];
        }

        foreach ($bahanAwal as $pid => $set) {
            $semua = $set;
            $antri = array_keys($set);

            for ($tingkat = 0; $tingkat < self::KEDALAMAN_RESEP && $antri; $tingkat++) {
                $berikut = [];

                foreach ($antri as $bahanId) {
                    foreach ($komponenBahan[$bahanId] ?? [] as $komp) {
                        if (!isset($semua[$komp])) {
                            $semua[$komp] = true;
                            $berikut[] = $komp;
                        }
                    }
                }

                $antri = $berikut;
            }

            $info[$pid]['bahan'] = array_map('intval', array_keys($semua));
        }

        return $info;
    }
}
