<?php

namespace App\Repositories\Toko;

use PDO;

/**
 * Akses data target penjualan (tabel target_penjualan + item_target) beserta penghitungan progresnya dari penjualan nyata
 * (transaksi + pemesanan + detail_pemesanan). Hanya SQL; aturan bisnis ada di Services/Toko/TargetService.
 *
 * NORMALISASI 02-12-2026 + 03-12-2026: kolom kategori_id / produk_id di target_penjualan sudah dibuang. Sasaran sebuah target ada di
 * tabel item_target (polimorfik: jenis_sasaran 'produk' | 'kategori' | 'bahan_baku' + id_sasaran, tanpa kunci asing pada id_sasaran;
 * keabsahannya dijaga TargetService). Cakupan sebuah target:
 *   tanpa baris item_target -> seluruh toko : jumlah transaksi dan omzet = transaksi.total_belanja
 *   satu / beberapa baris   -> penjualan BARIS PESANAN yang cocok dengan salah satu sasaran, nominal = subtotal baris itu
 *       produk     : baris pesanan produk itu
 *       kategori   : baris pesanan produk yang berkategori itu
 *       bahan_baku : baris pesanan yang memakai bahan baku itu: produk yang dijual langsung dari bahan itu (produk.bahan_baku_id),
 *                    produk yang resepnya memuat bahan itu, atau baris yang sudah memotong bahan itu (detail_pemesanan_bahan)
 *   Beberapa sasaran digabung (ATAU): satu baris pesanan dihitung sekali walau cocok dengan beberapa sasaran.
 * Penjualan yang dihitung: transaksi milik toko pada rentang tanggal target (inklusif, tanggal server MySQL), dari pesanan
 * yang tidak dibatalkan (pemesanan.status_pesanan <> 'batal'); baris detail yang dibatalkan (status_item = 'batal') tidak dihitung.
 *
 * Catatan placeholder: ATTR_EMULATE_PREPARES = false, jadi satu nama placeholder tidak boleh muncul dua kali dalam satu query.
 */
class TargetRepository
{
    public const JENIS_SASARAN = ['produk', 'kategori', 'bahan_baku'];

    private PDO $pdo;
    private ?bool $skemaAda = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Apakah tabel target_penjualan dan item_target sudah ada (migrasi normalisasi). Dicatat per permintaan. */
    public function skemaSiap(): bool
    {
        if ($this->skemaAda === null) {
            try {
                $this->skemaAda = (int)$this->pdo->query(
                    "SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('target_penjualan', 'item_target')"
                )->fetchColumn() === 2;
            } catch (\Throwable $e) {
                $this->skemaAda = false;
            }
        }

        return $this->skemaAda;
    }

    /** Kolom kode_global selalu ada pada skema baru; metode dipertahankan agar pemanggil lama tetap sederhana. */
    public function skemaGlobalSiap(): bool
    {
        return $this->skemaSiap();
    }

    /** Tanggal hari ini menurut server MySQL (sama dengan CURDATE() di semua query dashboard). */
    public function hariIniDb(): string
    {
        return (string)$this->pdo->query('SELECT CURDATE()')->fetchColumn();
    }

    private const KOLOM = 'tp.id, tp.toko_id, tp.kode_global, tp.nama_target, tp.tanggal_mulai, tp.tanggal_selesai,
                    tp.target_transaksi, tp.target_nominal, tp.status, tp.dibuat_pada';

    /**
     * Semua target satu toko, yang berjalan lebih dulu (tenggat terdekat di atas), lalu yang sudah selesai (terbaru di atas).
     * Paling banyak 100 baris. Setiap baris memuat kunci 'sasaran' (lihat sasaranBanyak).
     */
    public function daftar(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::KOLOM . "
             FROM target_penjualan tp
             WHERE tp.toko_id = :toko_id
             ORDER BY (tp.status = 'berjalan') DESC,
                      CASE WHEN tp.status = 'berjalan' THEN tp.tanggal_selesai END ASC,
                      tp.tanggal_selesai DESC, tp.id DESC
             LIMIT 100"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $this->denganSasaran($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Target yang periodenya mencakup $tanggal (inklusif), semua status; dipakai pita bilah atas dan widget dashboard. */
    public function aktifPada(int $tokoId, string $tanggal): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::KOLOM . "
             FROM target_penjualan tp
             WHERE tp.toko_id = :toko_id AND tp.tanggal_mulai <= :t1 AND tp.tanggal_selesai >= :t2
             ORDER BY (SELECT COUNT(*) FROM item_target it WHERE it.target_penjualan_id = tp.id) ASC, tp.tanggal_selesai ASC, tp.id ASC
             LIMIT 20"
        );
        $stmt->execute([':toko_id' => $tokoId, ':t1' => $tanggal, ':t2' => $tanggal]);

        return $this->denganSasaran($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Target yang masih berjalan (status 'berjalan') milik toko; bahan sinkronisasi status. */
    public function berjalan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::KOLOM . "
             FROM target_penjualan tp
             WHERE tp.toko_id = :toko_id AND tp.status = 'berjalan'
             ORDER BY tp.tanggal_selesai ASC, tp.id ASC
             LIMIT 100"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $this->denganSasaran($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Satu target milik toko (beserta sasarannya), atau null. */
    public function cari(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::KOLOM . '
             FROM target_penjualan tp
             WHERE tp.id = :id AND tp.toko_id = :toko_id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ? $this->denganSasaran([$baris])[0] : null;
    }

    /** Jumlah target berstatus 'berjalan' milik toko (batas wajar per toko dijaga TargetService). */
    public function jumlahBerjalan(int $tokoId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM target_penjualan WHERE toko_id = :toko_id AND status = 'berjalan'");
        $stmt->execute([':toko_id' => $tokoId]);

        return (int)$stmt->fetchColumn();
    }

    /* ================================================================
       SASARAN (item_target)
       ================================================================ */

    /**
     * Sasaran banyak target sekaligus, lengkap dengan nama (nama sasaran yang sudah terhapus = '(dihapus)').
     *
     * @param int[] $targetIds
     * @return array<int, array<int, array{jenis:string, id:int, nama:string}>> kunci = target_penjualan_id
     */
    public function sasaranBanyak(array $targetIds): array
    {
        $targetIds = array_values(array_unique(array_map('intval', $targetIds)));

        if (!$targetIds) {
            return [];
        }

        $in = implode(',', $targetIds);
        $baris = $this->pdo->query(
            "SELECT it.target_penjualan_id, it.jenis_sasaran, it.id_sasaran,
                    CASE it.jenis_sasaran
                        WHEN 'produk' THEN (SELECT p.nama_produk FROM produk p WHERE p.id = it.id_sasaran)
                        WHEN 'kategori' THEN (SELECT k.nama_kategori FROM kategori k WHERE k.id = it.id_sasaran)
                        WHEN 'bahan_baku' THEN (SELECT b.nama_item FROM bahan_baku b WHERE b.id = it.id_sasaran)
                    END AS nama
             FROM item_target it
             WHERE it.target_penjualan_id IN ($in)
             ORDER BY it.id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $hasil = [];

        foreach ($baris as $r) {
            $hasil[(int)$r['target_penjualan_id']][] = [
                'jenis' => (string)$r['jenis_sasaran'],
                'id' => (int)$r['id_sasaran'],
                'nama' => $r['nama'] !== null ? (string)$r['nama'] : '(dihapus)'
            ];
        }

        return $hasil;
    }

    /** Pasang kunci 'sasaran' pada baris-baris target. */
    private function denganSasaran(array $baris): array
    {
        $peta = $this->sasaranBanyak(array_column($baris, 'id'));

        foreach ($baris as &$b) {
            $b['sasaran'] = $peta[(int)$b['id']] ?? [];
        }
        unset($b);

        return $baris;
    }

    /**
     * Ganti seluruh sasaran sebuah target. $sasaran = daftar [jenis, id]; pasangan ganda diabaikan. Pemanggil sudah memastikan
     * semua sasaran milik toko target itu.
     *
     * @param array<int, array{0:string, 1:int}> $sasaran
     */
    public function gantiSasaran(int $targetId, array $sasaran): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM item_target WHERE target_penjualan_id = :id');
        $stmt->execute([':id' => $targetId]);

        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO item_target (target_penjualan_id, jenis_sasaran, id_sasaran) VALUES (:target, :jenis, :sasaran)'
        );

        foreach ($sasaran as [$jenis, $id]) {
            if (!in_array($jenis, self::JENIS_SASARAN, true) || (int)$id <= 0) {
                continue;
            }

            $stmt->execute([':target' => $targetId, ':jenis' => $jenis, ':sasaran' => (int)$id]);
        }
    }

    /* ================================================================
       TARGET TOKO
       ================================================================ */

    /**
     * Tambah target (status awal 'berjalan'). Nominal berupa teks desimal ("1750000.00"). $sasaran lihat gantiSasaran.
     *
     * @param array<int, array{0:string, 1:int}> $sasaran
     * @return int id baru
     */
    public function tambah(
        int $tokoId,
        string $nama,
        string $mulai,
        string $selesai,
        int $targetTransaksi,
        string $targetNominal,
        array $sasaran = [],
        ?string $kodeGlobal = null
    ): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO target_penjualan
                (toko_id, kode_global, nama_target, tanggal_mulai, tanggal_selesai, target_transaksi, target_nominal, status)
             VALUES
                (:toko_id, :kode, :nama, :mulai, :selesai, :target_transaksi, :target_nominal, 'berjalan')"
        );
        $stmt->execute([
            ':toko_id' => $tokoId,
            ':kode' => $kodeGlobal,
            ':nama' => $nama,
            ':mulai' => $mulai,
            ':selesai' => $selesai,
            ':target_transaksi' => $targetTransaksi,
            ':target_nominal' => $targetNominal
        ]);

        $id = (int)$this->pdo->lastInsertId();
        $this->gantiSasaran($id, $sasaran);

        return $id;
    }

    /**
     * Ubah target milik toko beserta sasarannya; status dikembalikan ke 'berjalan' lalu dihitung ulang TargetService::sinkronkan.
     *
     * @param array<int, array{0:string, 1:int}> $sasaran
     */
    public function perbarui(
        int $id,
        int $tokoId,
        string $nama,
        string $mulai,
        string $selesai,
        int $targetTransaksi,
        string $targetNominal,
        array $sasaran
    ): void {
        $stmt = $this->pdo->prepare(
            "UPDATE target_penjualan
             SET nama_target = :nama, tanggal_mulai = :mulai,
                 tanggal_selesai = :selesai, target_transaksi = :target_transaksi, target_nominal = :target_nominal,
                 status = 'berjalan'
             WHERE id = :id AND toko_id = :toko_id"
        );
        $stmt->execute([
            ':nama' => $nama,
            ':mulai' => $mulai,
            ':selesai' => $selesai,
            ':target_transaksi' => $targetTransaksi,
            ':target_nominal' => $targetNominal,
            ':id' => $id,
            ':toko_id' => $tokoId
        ]);

        $this->gantiSasaran($id, $sasaran);
    }

    /** Ubah status target (hasil sinkronisasi). */
    public function setStatus(int $id, int $tokoId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE target_penjualan SET status = :status WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':status' => $status, ':id' => $id, ':toko_id' => $tokoId]);
    }

    /** Hapus target milik toko (item_target ikut terhapus lewat ON DELETE CASCADE). @return int jumlah baris terhapus */
    public function hapus(int $id, int $tokoId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM target_penjualan WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return $stmt->rowCount();
    }

    // -----------------------------------------------------------------------------------------------------------------
    // TARGET MULTI CABANG: satu target yang sama diberlakukan ke cabang-cabang YANG DIPILIH. Tiap cabang tetap punya baris
    // sendiri di target_penjualan (jadi progres, pita, dan dashboard per toko tidak berubah); baris-baris itu diikat oleh kolom
    // kode_global (CHAR(32), sama di semua cabang terpilih) dan hanya dikelola dari halaman Perusahaan & Target Pusat.
    // -----------------------------------------------------------------------------------------------------------------

    /** Kode unik baru untuk satu target multi cabang (32 heksadesimal). */
    public static function kodeGlobalBaru(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Semua baris target multi cabang pada $tokoIds, dengan nama toko, dikelompokkan per kode oleh pemanggil. Yang berjalan lebih
     * dulu, lalu yang terbaru; paling banyak 500 baris.
     *
     * @param int[] $tokoIds
     */
    public function daftarGlobal(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_map('intval', $tokoIds));

        return $this->denganSasaran($this->pdo->query(
            "SELECT tp.id, tp.toko_id, tp.kode_global, tp.nama_target, tp.tanggal_mulai, tp.tanggal_selesai,
                    tp.target_transaksi, tp.target_nominal, tp.status, tk.nama_toko
             FROM target_penjualan tp
             JOIN toko tk ON tk.id = tp.toko_id
             WHERE tp.kode_global IS NOT NULL AND tp.toko_id IN ($in)
             ORDER BY (tp.status = 'berjalan') DESC, tp.tanggal_selesai DESC, tp.kode_global ASC, tk.tipe ASC, tk.id ASC
             LIMIT 500"
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Baris-baris satu target multi cabang pada $tokoIds (kosong bila kodenya bukan milik perusahaan itu). @param int[] $tokoIds */
    public function barisGlobal(string $kode, array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $stmt = $this->pdo->prepare(
            "SELECT tp.id, tp.toko_id, tp.kode_global, tp.nama_target, tp.tanggal_mulai, tp.tanggal_selesai,
                    tp.target_transaksi, tp.target_nominal, tp.status
             FROM target_penjualan tp
             WHERE tp.kode_global = :kode AND tp.toko_id IN ($in)
             ORDER BY tp.toko_id ASC"
        );
        $stmt->execute([':kode' => $kode]);

        return $this->denganSasaran($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Ubah isian umum semua baris satu target multi cabang pada $tokoIds; status kembali 'berjalan'. @param int[] $tokoIds */
    public function perbaruiGlobal(string $kode, array $tokoIds, string $nama, string $mulai, string $selesai, int $targetTransaksi, string $targetNominal): void
    {
        if (!$tokoIds) {
            return;
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $stmt = $this->pdo->prepare(
            "UPDATE target_penjualan
             SET nama_target = :nama, tanggal_mulai = :mulai, tanggal_selesai = :selesai,
                 target_transaksi = :target_transaksi, target_nominal = :target_nominal, status = 'berjalan'
             WHERE kode_global = :kode AND toko_id IN ($in)"
        );
        $stmt->execute([
            ':nama' => $nama,
            ':mulai' => $mulai,
            ':selesai' => $selesai,
            ':target_transaksi' => $targetTransaksi,
            ':target_nominal' => $targetNominal,
            ':kode' => $kode
        ]);
    }

    /** Hapus semua baris satu target multi cabang pada $tokoIds. @param int[] $tokoIds @return int jumlah baris terhapus */
    public function hapusGlobal(string $kode, array $tokoIds): int
    {
        if (!$tokoIds) {
            return 0;
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $stmt = $this->pdo->prepare("DELETE FROM target_penjualan WHERE kode_global = :kode AND toko_id IN ($in)");
        $stmt->execute([':kode' => $kode]);

        return $stmt->rowCount();
    }

    /** Hapus baris satu target multi cabang hanya pada toko-toko $tokoIds (cabang yang tidak dipilih lagi). @param int[] $tokoIds */
    public function lepasGlobalDariToko(string $kode, array $tokoIds): void
    {
        if (!$tokoIds) {
            return;
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $stmt = $this->pdo->prepare("DELETE FROM target_penjualan WHERE kode_global = :kode AND toko_id IN ($in)");
        $stmt->execute([':kode' => $kode]);
    }

    /**
     * Satu baris wakil dari setiap target multi cabang yang masih BERJALAN, TANPA sasaran tertentu, dan yang mencakup SEMUA toko
     * lain perusahaan itu (untuk disalin ke cabang baru). Target bersasaran atau yang hanya untuk sebagian cabang tidak disalin.
     *
     * @param int[] $tokoIds semua toko lain milik perusahaan (selain cabang baru)
     */
    public function wakilGlobalBerjalan(array $tokoIds): array
    {
        if (!$tokoIds) {
            return [];
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $jumlah = count($tokoIds);

        return $this->pdo->query(
            "SELECT tp.kode_global, tp.nama_target, tp.tanggal_mulai, tp.tanggal_selesai, tp.target_transaksi, tp.target_nominal
             FROM target_penjualan tp
             JOIN (
                 SELECT MIN(g.id) AS id FROM target_penjualan g
                 WHERE g.kode_global IS NOT NULL AND g.status = 'berjalan' AND g.toko_id IN ($in)
                   AND NOT EXISTS (SELECT 1 FROM item_target x WHERE x.target_penjualan_id = g.id)
                 GROUP BY g.kode_global
                 HAVING COUNT(DISTINCT g.toko_id) = $jumlah
             ) w ON w.id = tp.id
             ORDER BY tp.id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Apakah toko sudah punya baris untuk kode global ini (agar tidak ganda). */
    public function adaGlobalDiToko(string $kode, int $tokoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM target_penjualan WHERE kode_global = :kode AND toko_id = :toko LIMIT 1');
        $stmt->execute([':kode' => $kode, ':toko' => $tokoId]);

        return (bool)$stmt->fetchColumn();
    }

    /* ================================================================
       PROGRES
       ================================================================ */

    /**
     * Progres sebuah target: jumlah transaksi dan nominal penjualan pada rentang $mulai..$selesai (inklusif).
     *
     * @param array<int, array{jenis:string, id:int}> $sasaran sasaran target (kosong = seluruh toko)
     * @return array{transaksi:int, nominal:float}
     */
    public function progres(int $tokoId, array $sasaran, string $mulai, string $selesai): array
    {
        $param = [':toko_id' => $tokoId, ':mulai' => $mulai, ':selesai' => $selesai];

        if (!$sasaran) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS nominal
                 FROM transaksi t
                 JOIN pemesanan p ON p.id = t.pemesanan_id
                 WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal'
                   AND DATE(t.tanggal_transaksi) >= :mulai AND DATE(t.tanggal_transaksi) <= :selesai"
            );
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(DISTINCT t.id) AS n,
                        COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) AS nominal
                 FROM transaksi t
                 JOIN pemesanan p ON p.id = t.pemesanan_id
                 JOIN detail_pemesanan d ON d.pemesanan_id = p.id
                 JOIN produk pr ON pr.id = d.produk_id
                 WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND d.status_item <> 'batal'
                   AND DATE(t.tanggal_transaksi) >= :mulai AND DATE(t.tanggal_transaksi) <= :selesai
                   AND (" . $this->kondisiSasaran($sasaran) . ")"
            );
        }

        $stmt->execute($param);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'nominal' => 0];

        return ['transaksi' => (int)$r['n'], 'nominal' => (float)$r['nominal']];
    }

    /**
     * Potongan WHERE (diawali alias d = detail_pemesanan, pr = produk) yang benar bila baris pesanan cocok dengan SALAH SATU sasaran.
     * Id disaring ke bilangan bulat, jadi aman dituliskan langsung ke SQL.
     *
     * @param array<int, array{jenis:string, id:int}> $sasaran
     */
    private function kondisiSasaran(array $sasaran): string
    {
        $per = ['produk' => [], 'kategori' => [], 'bahan_baku' => []];

        foreach ($sasaran as $s) {
            if (isset($per[$s['jenis']]) && (int)$s['id'] > 0) {
                $per[$s['jenis']][] = (int)$s['id'];
            }
        }

        $atau = [];

        if ($per['produk']) {
            $atau[] = 'd.produk_id IN (' . implode(',', $per['produk']) . ')';
        }

        if ($per['kategori']) {
            $atau[] = 'pr.kategori_id IN (' . implode(',', $per['kategori']) . ')';
        }

        if ($per['bahan_baku']) {
            $in = implode(',', $per['bahan_baku']);
            $atau[] = "pr.bahan_baku_id IN ($in)";
            $atau[] = "EXISTS (SELECT 1 FROM resep rs JOIN item_resep ir ON ir.resep_id = rs.id WHERE rs.produk_id = d.produk_id AND ir.bahan_baku_id IN ($in))";
            $atau[] = "EXISTS (SELECT 1 FROM detail_pemesanan_bahan dpb WHERE dpb.detail_pemesanan_id = d.id AND dpb.bahan_baku_id IN ($in))";
        }

        return $atau ? implode(' OR ', $atau) : '1 = 0';
    }

    /* ================================================================
       PILIHAN FORMULIR & KEPEMILIKAN
       ================================================================ */

    /** Kategori toko untuk pilihan di formulir target. @return array<int, array{id:int, nama_kategori:string}> */
    public function kategoriToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_kategori FROM kategori WHERE toko_id = :toko_id ORDER BY nama_kategori ASC');
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Produk aktif toko untuk pilihan di formulir target. @return array<int, array{id:int, nama_produk:string}> */
    public function produkToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_produk FROM produk WHERE toko_id = :toko_id AND aktif = 1 ORDER BY nama_produk ASC');
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Bahan baku aktif toko untuk pilihan di formulir target. @return array<int, array{id:int, nama_item:string}> */
    public function bahanToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_item FROM bahan_baku WHERE toko_id = :toko_id AND aktif = 1 ORDER BY nama_item ASC');
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Apakah sasaran ($jenis, $id) milik toko. */
    public function sasaranMilikToko(string $jenis, int $id, int $tokoId): bool
    {
        $tabel = ['produk' => 'produk', 'kategori' => 'kategori', 'bahan_baku' => 'bahan_baku'][$jenis] ?? null;

        if ($tabel === null) {
            return false;
        }

        $stmt = $this->pdo->prepare("SELECT id FROM $tabel WHERE id = :id AND toko_id = :toko_id LIMIT 1");
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Id sasaran di sebuah toko berdasarkan NAMA (tanpa membedakan huruf besar / kecil), atau null bila toko itu tidak punya yang
     * bernama sama. Dipakai target multi cabang: id produk / kategori / bahan berbeda di tiap cabang, namanya yang menyamakan.
     */
    public function idSasaranByNama(string $jenis, string $nama, int $tokoId): ?int
    {
        $peta = [
            'produk' => ['produk', 'nama_produk'],
            'kategori' => ['kategori', 'nama_kategori'],
            'bahan_baku' => ['bahan_baku', 'nama_item']
        ];

        if (!isset($peta[$jenis])) {
            return null;
        }

        [$tabel, $kolom] = $peta[$jenis];
        $stmt = $this->pdo->prepare("SELECT id FROM $tabel WHERE toko_id = :toko_id AND LOWER($kolom) = LOWER(:nama) ORDER BY id ASC LIMIT 1");
        $stmt->execute([':toko_id' => $tokoId, ':nama' => $nama]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    /**
     * Gabungan nama sasaran dari beberapa toko untuk pilihan formulir multi cabang (nama unik tanpa membedakan huruf besar / kecil).
     *
     * @param int[] $tokoIds
     * @return array{produk: string[], kategori: string[], bahan_baku: string[]}
     */
    public function namaSasaranGabungan(array $tokoIds): array
    {
        $hasil = ['produk' => [], 'kategori' => [], 'bahan_baku' => []];

        if (!$tokoIds) {
            return $hasil;
        }

        $in = implode(',', array_map('intval', $tokoIds));
        $sumber = [
            'produk' => "SELECT MIN(nama_produk) AS nama FROM produk WHERE toko_id IN ($in) AND aktif = 1 GROUP BY LOWER(nama_produk) ORDER BY nama ASC",
            'kategori' => "SELECT MIN(nama_kategori) AS nama FROM kategori WHERE toko_id IN ($in) GROUP BY LOWER(nama_kategori) ORDER BY nama ASC",
            'bahan_baku' => "SELECT MIN(nama_item) AS nama FROM bahan_baku WHERE toko_id IN ($in) AND aktif = 1 GROUP BY LOWER(nama_item) ORDER BY nama ASC"
        ];

        foreach ($sumber as $jenis => $sql) {
            $hasil[$jenis] = array_map('strval', $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
        }

        return $hasil;
    }
}
