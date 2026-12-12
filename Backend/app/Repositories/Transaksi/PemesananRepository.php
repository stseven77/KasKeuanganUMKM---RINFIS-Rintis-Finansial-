<?php

namespace App\Repositories\Transaksi;

use PDO;

/**
 * Akses data pemesanan: tabel pemesanan, detail_pemesanan, detail_pemesanan_bahan,
 * riwayat_pemesanan, dan antrian_pesanan (+ baca meja). Hanya SQL; aturan bisnis ada di Services/Transaksi.
 *
 * Normalisasi 02-12-2026: detail_pemesanan tidak lagi menyimpan subtotal. Subtotal sebuah baris SELALU
 * jumlah x harga_satuan - nominal_diskon; query di sini menghitungnya dengan ekspresi itu dan tetap menyajikannya
 * pada kunci 'subtotal' / 'total' supaya pemanggil tidak berubah. pemesanan tidak lagi punya stok_terpotong: tanda itu
 * ada per ITEM (detail_pemesanan.stok_terpotong) dan pada pesanan disajikan sebagai 'ada item yang stoknya sudah dipotong'.
 *
 * Catatan PDO: ATTR_EMULATE_PREPARES = false, jadi setiap placeholder bernama harus unik per query.
 */
class PemesananRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /* ================================================================
       KUNCI & NOMOR
       ================================================================ */

    /**
     * Kunci baris toko (FOR UPDATE) sampai transaksi database selesai. Semua proses yang
     * mengubah isi / stok pesanan satu toko lewat kunci ini, jadi tidak ada dua proses yang
     * memeriksa stok yang sama bersamaan (mencegah stok terjual dua kali).
     */
    public function kunciToko(int $tokoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $tokoId]);

        return (bool)$stmt->fetchColumn();
    }

    public function nomorAntrianBerikut(int $tokoId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(MAX(nomor_antrian), 0) + 1
            FROM pemesanan
            WHERE toko_id = :toko_id AND DATE(tanggal) = CURDATE()
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        return max(1, (int)$stmt->fetchColumn());
    }

    /* ================================================================
       PEMESANAN
       ================================================================ */

    /** Pemesanan baru. Nama dan telepon pelanggan TIDAK disimpan di sini: dibaca lewat pelanggan_id (normalisasi 10-12-2026). */
    public function tambah(
        int $tokoId,
        ?int $userId,
        int $pelangganId,
        string $sumber,
        int $nomorAntrian,
        string $kodeLacak,
        ?int $mejaId = null
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO pemesanan
                (toko_id, meja_id, pengguna_id, pelanggan_id, sumber_pesanan, nomor_antrian, status_pesanan, kode_lacak)
            VALUES
                (:toko_id, :meja_id, :pengguna_id, :pelanggan_id, :sumber, :antrian, 'menunggu', :kode)
        ");
        $stmt->execute([
            ':toko_id' => $tokoId,
            ':meja_id' => $mejaId,
            ':pengguna_id' => $userId,
            ':pelanggan_id' => $pelangganId,
            ':sumber' => $sumber,
            ':antrian' => $nomorAntrian,
            ':kode' => $kodeLacak
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        // Nama & telepon pelanggan dibaca lewat JOIN (alias tetap nama_pelanggan / nomor_telepon untuk pemanggil lama).
        $stmt = $this->pdo->prepare(
            'SELECT p.*, pl.nama AS nama_pelanggan, pl.nomor_telepon
             FROM pemesanan p
             JOIN pelanggan pl ON pl.id = p.pelanggan_id
             WHERE p.id = :id AND p.toko_id = :toko_id LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    public function cariByKode(string $kode): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, pl.nama AS nama_pelanggan, pl.nomor_telepon
             FROM pemesanan p
             JOIN pelanggan pl ON pl.id = p.pelanggan_id
             WHERE p.kode_lacak = :kode LIMIT 1'
        );
        $stmt->execute([':kode' => $kode]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** $kolomWaktu: 'diproses_pada' | 'selesai_pada' | null (kolom waktu diisi sekarang) */
    public function ubahStatus(int $id, string $status, ?string $kolomWaktu): void
    {
        $tambahan = in_array($kolomWaktu, ['diproses_pada', 'selesai_pada'], true)
            ? ', ' . $kolomWaktu . ' = NOW()'
            : '';

        $stmt = $this->pdo->prepare("UPDATE pemesanan SET status_pesanan = :status $tambahan WHERE id = :id");
        $stmt->execute([':status' => $status, ':id' => $id]);
    }

    /** Meja AKTIF milik toko (null bila tidak ada / bukan milik toko / dinonaktifkan). */
    public function mejaAktif(int $mejaId, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_meja FROM meja WHERE id = :id AND toko_id = :toko_id AND aktif = 1 LIMIT 1');
        $stmt->execute([':id' => $mejaId, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /* ================================================================
       DETAIL PEMESANAN
       ================================================================ */

    /** Produk AKTIF milik toko dari daftar $ids: id => [id, nama_produk, harga_jual, mode_stok]. */
    public function produkAktif(int $tokoId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (!$ids) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT id, nama_produk, harga_jual, mode_stok
            FROM produk
            WHERE toko_id = ? AND aktif = 1 AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
        ");
        $stmt->execute(array_merge([$tokoId], $ids));

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $hasil[(int)$b['id']] = $b;
        }

        return $hasil;
    }

    /**
     * Satu baris pesanan + status pemesanannya, dibatasi pada toko tertentu (null bila bukan milik toko itu).
     * 13-11-2026: ikut status_item / stok_terpotong baris itu (status per item). $kunci = FOR UPDATE.
     */
    public function cariDetail(int $detailId, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT d.id, d.pemesanan_id, d.produk_id, d.jumlah, d.harga_satuan, d.catatan_item,
                   d.status_item, d.stok_terpotong, d.tambahan,
                   p.status_pesanan, p.nomor_antrian,
                   d.nama_produk, pr.mode_stok, pr.bahan_baku_id
            FROM detail_pemesanan d
            JOIN pemesanan p ON p.id = d.pemesanan_id
            LEFT JOIN produk pr ON pr.id = d.produk_id
            WHERE d.id = :id AND p.toko_id = :toko_id
            LIMIT 1" . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $detailId, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * $namaProduk = nama produk SAAT pesanan dibuat. Disimpan agar struk / riwayat lama tidak ikut
     * berubah bila produk kemudian diganti nama atau dihapus (migrasi_nama_produk_detail_08-11-2026).
     */
    public function tambahDetail(int $pemesananId, int $produkId, string $namaProduk, int $jumlah, float $harga, ?string $catatan, bool $tambahan = false): int
    {
        // $tambahan: baris ini ditambahkan kasir SETELAH pesanan mulai dikerjakan (lencana TAMBAHAN di dapur).
        // Kolom diskon (diskon_id, nominal_diskon) baru diisi DiskonService::terapkanKePesanan setelah baris dibuat.
        $stmt = $this->pdo->prepare("
            INSERT INTO detail_pemesanan (pemesanan_id, produk_id, nama_produk, jumlah, harga_satuan, catatan_item, tambahan)
            VALUES (:pemesanan_id, :produk_id, :nama_produk, :jumlah, :harga, :catatan, :tambahan)
        ");
        $stmt->execute([
            ':pemesanan_id' => $pemesananId,
            ':produk_id' => $produkId,
            ':nama_produk' => $namaProduk,
            ':jumlah' => $jumlah,
            ':harga' => $harga,
            ':catatan' => $catatan,
            ':tambahan' => $tambahan ? 1 : 0
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Simpan diskon sebuah baris pesanan: diskon utama dan total potongannya (subtotal dihitung dari keduanya saat dibaca). */
    public function setDiskonDetail(int $detailId, ?int $diskonId, float $nominalDiskon): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE detail_pemesanan SET diskon_id = :diskon_id, nominal_diskon = :nominal WHERE id = :id'
        );
        $stmt->execute([':diskon_id' => $diskonId, ':nominal' => $nominalDiskon, ':id' => $detailId]);
    }

    /** Status satu item: $kolomWaktu 'diproses_pada' | 'selesai_pada' | null (kolom waktu diisi sekarang). */
    public function ubahStatusItem(int $detailId, string $status, ?string $kolomWaktu): void
    {
        $tambahan = in_array($kolomWaktu, ['diproses_pada', 'selesai_pada'], true)
            ? ', ' . $kolomWaktu . ' = NOW()'
            : '';

        $stmt = $this->pdo->prepare("UPDATE detail_pemesanan SET status_item = :status $tambahan WHERE id = :id");
        $stmt->execute([':status' => $status, ':id' => $detailId]);
    }

    /** Tandai stok item ini sudah dikurangi (mencegah pengurangan ganda). */
    public function tandaiItemStokTerpotong(int $detailId): void
    {
        $stmt = $this->pdo->prepare('UPDATE detail_pemesanan SET stok_terpotong = 1 WHERE id = :id');
        $stmt->execute([':id' => $detailId]);
    }

    /** Semua item satu pesanan ikut status pesanan (dipakai saat pesanan dibatalkan). */
    public function ubahStatusSemuaItem(int $pemesananId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE detail_pemesanan SET status_item = :status WHERE pemesanan_id = :id');
        $stmt->execute([':status' => $status, ':id' => $pemesananId]);
    }

    public function perbaruiDetail(int $id, int $jumlah, ?string $catatan): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE detail_pemesanan
            SET jumlah = :jumlah, catatan_item = :catatan
            WHERE id = :id
        ");
        $stmt->execute([':jumlah' => $jumlah, ':catatan' => $catatan, ':id' => $id]);
    }

    public function hapusDetail(int $id): void
    {
        $this->hapusUbahan($id);

        $stmt = $this->pdo->prepare('DELETE FROM detail_pemesanan WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    /**
     * Id produk LANGSUNG di antara daftar produk: produk jadi / kelontong (mode stok otomatis, terhubung ke satu
     * bahan baku, dan tanpa resep). Produk ini tidak dimasak, jadi tidak pernah masuk daftar dapur.
     *
     * @return int[]
     */
    public function idProdukLangsung(array $produkIds): array
    {
        $produkIds = array_values(array_unique(array_filter(array_map('intval', $produkIds))));

        if (!$produkIds) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT pl.id
            FROM produk pl
            WHERE pl.id IN (" . implode(',', array_fill(0, count($produkIds), '?')) . ")
              AND pl.mode_stok = 'otomatis'
              AND pl.bahan_baku_id IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM resep rl WHERE rl.produk_id = pl.id)
        ");
        $stmt->execute($produkIds);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Konteks diskon pesanan: pelanggannya member atau tidak, dan diskon tukar poin yang dipilih (0 = tidak ada). */
    public function konteksDiskon(int $pemesananId, int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.tukar_diskon_id, pl.jenis
             FROM pemesanan p
             JOIN pelanggan pl ON pl.id = p.pelanggan_id
             WHERE p.id = :id AND p.toko_id = :toko_id LIMIT 1'
        );
        $stmt->execute([':id' => $pemesananId, ':toko_id' => $tokoId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'member' => ($r['jenis'] ?? '') === 'member',
            'tukar_id' => (int)($r['tukar_diskon_id'] ?? 0)
        ];
    }

    /** Pilih diskon tukar poin pada pesanan, atau lepas (null). */
    public function setTukarDiskon(int $pemesananId, ?int $diskonId): void
    {
        $stmt = $this->pdo->prepare('UPDATE pemesanan SET tukar_diskon_id = :diskon WHERE id = :id');
        $stmt->execute([':diskon' => $diskonId, ':id' => $pemesananId]);
    }

    /** Diskon tukar poin (nama dan jumlah poin) milik toko itu, atau null. */
    public function diskonTukarPoin(int $diskonId, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_diskon, poin_tukar FROM diskon WHERE id = :id AND toko_id = :toko_id LIMIT 1');
        $stmt->execute([':id' => $diskonId, ':toko_id' => $tokoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Keterangan riwayat terakhir dengan aksi tertentu, atau null. */
    public function teksRiwayat(int $pemesananId, string $aksi): ?string
    {
        $stmt = $this->pdo->prepare('SELECT keterangan FROM riwayat_pemesanan WHERE pemesanan_id = :id AND aksi = :aksi ORDER BY id DESC LIMIT 1');
        $stmt->execute([':id' => $pemesananId, ':aksi' => $aksi]);
        $teks = $stmt->fetchColumn();

        return $teks === false ? null : (string)$teks;
    }

    /** Baris pesanan + nama produk, untuk satu pemesanan. */
    public function daftarDetail(int $pemesananId, bool $kunci = false): array
    {
        $stmt = $this->pdo->prepare("
            SELECT d.id, d.produk_id, d.jumlah, d.harga_satuan, (d.jumlah * d.harga_satuan - d.nominal_diskon) AS subtotal, d.catatan_item,
                   d.status_item, d.stok_terpotong, d.tambahan, d.diproses_pada, d.selesai_pada,
                   d.diskon_id, d.nominal_diskon,
                   d.nama_produk, p.mode_stok, p.satuan, p.bahan_baku_id,
                   EXISTS (SELECT 1 FROM produk pl WHERE pl.id = d.produk_id AND pl.mode_stok = 'otomatis'
                           AND pl.bahan_baku_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM resep rl WHERE rl.produk_id = pl.id)) AS langsung
            FROM detail_pemesanan d
            LEFT JOIN produk p ON p.id = d.produk_id
            WHERE d.pemesanan_id = :id
            ORDER BY d.id ASC" . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $pemesananId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Baris pesanan banyak pemesanan sekaligus: pemesanan_id => baris[]. */
    public function daftarDetailBanyak(array $pemesananIds): array
    {
        $pemesananIds = array_values(array_unique(array_map('intval', $pemesananIds)));

        if (!$pemesananIds) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT d.id, d.pemesanan_id, d.produk_id, d.jumlah, d.harga_satuan, (d.jumlah * d.harga_satuan - d.nominal_diskon) AS subtotal, d.catatan_item,
                   d.status_item, d.stok_terpotong, d.tambahan, d.diproses_pada, d.selesai_pada,
                   d.diskon_id, d.nominal_diskon, dk.nama_diskon,
                   d.nama_produk, p.mode_stok,
                   EXISTS (SELECT 1 FROM produk pl WHERE pl.id = d.produk_id AND pl.mode_stok = 'otomatis'
                           AND pl.bahan_baku_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM resep rl WHERE rl.produk_id = pl.id)) AS langsung
            FROM detail_pemesanan d
            LEFT JOIN produk p ON p.id = d.produk_id
            LEFT JOIN diskon dk ON dk.id = d.diskon_id
            WHERE d.pemesanan_id IN (" . implode(',', array_fill(0, count($pemesananIds), '?')) . ")
            ORDER BY d.id ASC
        ");
        $stmt->execute($pemesananIds);

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $hasil[(int)$b['pemesanan_id']][] = $b;
        }

        return $hasil;
    }

    /* ================================================================
       TAKARAN BAHAN YANG DIEDIT DAPUR
       ================================================================ */

    /** detail_pemesanan_id => [[bahan_baku_id, nama_item, satuan, jumlah_pakai], ...] */
    public function ubahanBanyak(array $detailIds): array
    {
        $detailIds = array_values(array_unique(array_map('intval', $detailIds)));

        if (!$detailIds) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT o.detail_pemesanan_id, o.bahan_baku_id, o.jumlah_pakai, b.nama_item, b.satuan
            FROM detail_pemesanan_bahan o
            LEFT JOIN bahan_baku b ON b.id = o.bahan_baku_id
            WHERE o.detail_pemesanan_id IN (" . implode(',', array_fill(0, count($detailIds), '?')) . ")
            ORDER BY o.id ASC
        ");
        $stmt->execute($detailIds);

        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $hasil[(int)$o['detail_pemesanan_id']][] = $o;
        }

        return $hasil;
    }

    public function hapusUbahan(int $detailId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM detail_pemesanan_bahan WHERE detail_pemesanan_id = :id');
        $stmt->execute([':id' => $detailId]);
    }

    public function tambahUbahan(int $detailId, int $bahanId, float $jumlah): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO detail_pemesanan_bahan (detail_pemesanan_id, bahan_baku_id, jumlah_pakai)
            VALUES (:detail, :bahan, :jumlah)
        ");
        $stmt->execute([':detail' => $detailId, ':bahan' => $bahanId, ':jumlah' => round($jumlah, 2)]);
    }

    /** Resep bawaan produk: [[bahan_baku_id, nama_item, satuan, jumlah_pakai], ...] per 1 porsi. */
    public function resepProduk(int $produkId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT i.bahan_baku_id, i.jumlah_pakai, b.nama_item, b.satuan
            FROM resep r
            JOIN item_resep i ON i.resep_id = r.id
            JOIN bahan_baku b ON b.id = i.bahan_baku_id
            WHERE r.produk_id = :id
            ORDER BY i.id ASC
        ");
        $stmt->execute([':id' => $produkId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Bahan aktif toko yang boleh ditambahkan ke takaran: id, nama_item, satuan. */
    public function bahanAktif(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, nama_item, satuan
            FROM bahan_baku
            WHERE toko_id = :toko_id AND aktif = 1
            ORDER BY nama_item ASC
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function bahanMilikToko(int $bahanId, int $tokoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM bahan_baku WHERE id = :id AND toko_id = :toko_id AND aktif = 1 LIMIT 1');
        $stmt->execute([':id' => $bahanId, ':toko_id' => $tokoId]);

        return (bool)$stmt->fetchColumn();
    }

    /* ================================================================
       PIUTANG PESANAN (tagihan jenis piutang yang dibuat kasir lewat "Berhutang")
       ================================================================ */

    /** Piutang milik pesanan ini (null bila pesanan tidak berhutang). $kunci = FOR UPDATE. */
    public function piutangByPemesanan(int $pemesananId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, total_nominal, sisa_nominal, status FROM tagihan
             WHERE pemesanan_id = :id AND jenis = 'piutang' LIMIT 1" . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $pemesananId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Hapus piutang pesanan yang belum pernah dibayar (dipakai saat pesanan dibatalkan). */
    public function hapusPiutangPesanan(int $pemesananId): void
    {
        // Pelunasan piutang ini ada di pelunasan_tagihan (tagihan_id RESTRICT): hapus dulu pelunasannya, baru piutangnya.
        $anak = $this->pdo->prepare(
            "DELETE FROM pelunasan_tagihan
             WHERE tagihan_id IN (SELECT id FROM tagihan WHERE pemesanan_id = :id AND jenis = 'piutang')"
        );
        $anak->execute([':id' => $pemesananId]);

        $stmt = $this->pdo->prepare("DELETE FROM tagihan WHERE pemesanan_id = :id AND jenis = 'piutang'");
        $stmt->execute([':id' => $pemesananId]);
    }

    /* ================================================================
       RIWAYAT PEMESANAN
       ================================================================ */

    /** riwayat_pemesanan tidak punya toko_id (tokonya = toko pesanannya), jadi toko tidak ikut dicatat. */
    public function catatRiwayat(
        int $pemesananId,
        string $aksi,
        ?string $statusLama,
        ?string $statusBaru,
        string $keterangan,
        ?int $userId
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO riwayat_pemesanan (pemesanan_id, aksi, status_lama, status_baru, keterangan, pengguna_id)
            VALUES (:pemesanan_id, :aksi, :lama, :baru, :ket, :user)
        ");
        $stmt->execute([
            ':pemesanan_id' => $pemesananId,
            ':aksi' => $aksi,
            ':lama' => $statusLama,
            ':baru' => $statusBaru,
            ':ket' => function_exists('mb_substr') ? mb_substr($keterangan, 0, 255) : substr($keterangan, 0, 255),
            ':user' => $userId
        ]);
    }

    public function riwayatByPemesanan(int $pemesananId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.aksi, r.status_lama, r.status_baru, r.keterangan, r.dibuat_pada, u.nama AS oleh
            FROM riwayat_pemesanan r
            LEFT JOIN pengguna u ON u.id = r.pengguna_id
            WHERE r.pemesanan_id = :id
            ORDER BY r.id ASC
        ");
        $stmt->execute([':id' => $pemesananId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Apakah pesanan ini pernah punya riwayat dengan aksi tertentu (mis. 'poin_masuk' = poin dicatat saat dibayar). */
    public function adaRiwayat(int $pemesananId, string $aksi): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM riwayat_pemesanan WHERE pemesanan_id = :id AND aksi = :aksi LIMIT 1');
        $stmt->execute([':id' => $pemesananId, ':aksi' => $aksi]);

        return (bool)$stmt->fetchColumn();
    }

    /* ================================================================
       DAFTAR (dapur, kasir)
       ================================================================ */

    private const SELECT_DAFTAR = "
        SELECT
            p.id, p.toko_id, p.meja_id, mj.nama_meja, pl.nama AS nama_pelanggan, pl.nomor_telepon, p.sumber_pesanan, p.nomor_antrian,
            p.status_pesanan, p.tanggal, p.diproses_pada, p.selesai_pada, p.kode_lacak,
            (SELECT COUNT(*) FROM detail_pemesanan dx WHERE dx.pemesanan_id = p.id AND dx.stok_terpotong = 1) AS stok_terpotong,
            (SELECT COALESCE(SUM((d.jumlah * d.harga_satuan - d.nominal_diskon)), 0) FROM detail_pemesanan d WHERE d.pemesanan_id = p.id) AS total,
            (SELECT COUNT(*) FROM riwayat_pemesanan rp WHERE rp.pemesanan_id = p.id AND rp.aksi = 'ditambah') AS jumlah_tambahan,
            t.id AS transaksi_id, t.nomor_invoice, a.nama_akun, a.jenis AS jenis_akun,
            tg.id AS tagihan_id, tg.sisa_nominal AS piutang_sisa, tg.total_nominal AS piutang_total, tg.status AS piutang_status
        FROM pemesanan p
        JOIN pelanggan pl ON pl.id = p.pelanggan_id
        LEFT JOIN meja mj ON mj.id = p.meja_id
        LEFT JOIN transaksi t ON t.pemesanan_id = p.id
        LEFT JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
        LEFT JOIN tagihan tg ON tg.pemesanan_id = p.id AND tg.jenis = 'piutang'
    ";

    /**
     * Daftar untuk dapur.
     * $f: tab ('aktif' = menunggu + diproses | 'riwayat' = selesai), sumber, q, rentang
     * ('hari_ini' | '7_hari' | '30_hari' | 'semua', hanya dipakai tab riwayat).
     * Pesanan yang dibatalkan TIDAK pernah ikut daftar ini (sejak 08-11-2026). Jejaknya tetap ada di
     * Riwayat Transaksi (bila sempat dibayar), Mutasi Kas, riwayat_pemesanan, dan halaman lacak pelanggan.
     */
    public function daftarDapur(int $tokoId, array $f): array
    {
        $where = ['p.toko_id = :toko_id'];
        $param = [':toko_id' => $tokoId];

        if (($f['tab'] ?? 'aktif') === 'riwayat') {
            $where[] = "p.status_pesanan = 'selesai'";

            switch ($f['rentang'] ?? 'hari_ini') {
                case '7_hari':
                    $where[] = 'p.tanggal >= (CURDATE() - INTERVAL 6 DAY)';
                    break;
                case '30_hari':
                    $where[] = 'p.tanggal >= (CURDATE() - INTERVAL 29 DAY)';
                    break;
                case 'semua':
                    break;
                default:
                    $where[] = 'DATE(p.tanggal) = CURDATE()';
            }
        } else {
            $where[] = "p.status_pesanan IN ('menunggu', 'diproses')";
        }

        if (in_array($f['sumber'] ?? '', ['kasir', 'qr_order'], true)) {
            $where[] = 'p.sumber_pesanan = :sumber';
            $param[':sumber'] = $f['sumber'];
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            $where[] = '(pl.nama LIKE :q1 OR CAST(p.nomor_antrian AS CHAR) = :q2 OR t.nomor_invoice LIKE :q3 OR mj.nama_meja LIKE :q4)';
            $param[':q1'] = '%' . $q . '%';
            $param[':q2'] = ltrim($q, '#');
            $param[':q3'] = '%' . $q . '%';
            $param[':q4'] = '%' . $q . '%';
        }

        $urut = ($f['tab'] ?? 'aktif') === 'riwayat' ? 'p.id DESC' : 'p.id ASC';

        $stmt = $this->pdo->prepare(self::SELECT_DAFTAR . ' WHERE ' . implode(' AND ', $where) . " ORDER BY $urut LIMIT 150");
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Pesanan yang belum dibayar dan belum dibatalkan (untuk kasir). Terlama di atas. */
    public function daftarBelumBayar(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_DAFTAR . "
            WHERE p.toko_id = :toko_id
              AND p.status_pesanan <> 'batal'
              AND t.id IS NULL
              AND tg.id IS NULL
            ORDER BY p.id ASC
            LIMIT 100"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cariUntukDaftar(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DAFTAR . ' WHERE p.id = :id AND p.toko_id = :toko_id LIMIT 1');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    public function cariUntukDaftarByKode(string $kode): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DAFTAR . ' WHERE p.kode_lacak = :kode LIMIT 1');
        $stmt->execute([':kode' => $kode]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Hitungan untuk lencana: menunggu, diproses, selesai & batal hari ini, belum dibayar (+ dari QR). */
    public function hitungan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT status_pesanan, COUNT(*) AS n
            FROM pemesanan
            WHERE toko_id = :toko_id
              AND (status_pesanan IN ('menunggu', 'diproses') OR DATE(tanggal) = CURDATE())
            GROUP BY status_pesanan
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        $h = ['menunggu' => 0, 'diproses' => 0, 'selesai' => 0, 'batal' => 0, 'belum_bayar' => 0, 'belum_bayar_qr' => 0];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $h[$b['status_pesanan']] = (int)$b['n'];
        }

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) AS n, COALESCE(SUM(p.sumber_pesanan = 'qr_order'), 0) AS qr
            FROM pemesanan p
            LEFT JOIN transaksi t ON t.pemesanan_id = p.id
            LEFT JOIN tagihan tg ON tg.pemesanan_id = p.id AND tg.jenis = 'piutang'
            WHERE p.toko_id = :toko_id AND p.status_pesanan <> 'batal' AND t.id IS NULL AND tg.id IS NULL
        ");
        $stmt->execute([':toko_id' => $tokoId]);
        $b = $stmt->fetch(PDO::FETCH_ASSOC);

        $h['belum_bayar'] = (int)($b['n'] ?? 0);
        $h['belum_bayar_qr'] = (int)($b['qr'] ?? 0);

        // 13-11-2026: hitungan per ITEM yang masih dikerjakan dapur (pesanan menunggu / diproses).
        $h['item_menunggu'] = 0;
        $h['item_diproses'] = 0;

        $stmt = $this->pdo->prepare("
            SELECT d.status_item, COUNT(*) AS n
            FROM detail_pemesanan d
            JOIN pemesanan p ON p.id = d.pemesanan_id
            WHERE p.toko_id = :toko_id
              AND p.status_pesanan IN ('menunggu', 'diproses')
              AND d.status_item IN ('menunggu', 'diproses')
            GROUP BY d.status_item
        ");
        $stmt->execute([':toko_id' => $tokoId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $h['item_' . $b['status_item']] = (int)$b['n'];
        }

        return $h;
    }

    /* ================================================================
       ANTRIAN KIRIMAN PELANGGAN (antrian_pesanan)
       ================================================================ */

    /** Kiriman pelanggan ke antrean. pelanggan_id wajib (K6): nama & telepon dibaca lewat JOIN pelanggan. */
    public function tambahAntrian(
        int $tokoId,
        int $pelangganId,
        string $kode,
        string $isiJson,
        int $jumlahItem,
        string $ipHash
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO antrian_pesanan
                (toko_id, pelanggan_id, kode_lacak, isi_pesanan, jumlah_item, status, hash_ip)
            VALUES
                (:toko_id, :pelanggan_id, :kode, :isi, :jumlah, 'antri', :ip)
        ");
        $stmt->execute([
            ':toko_id' => $tokoId,
            ':pelanggan_id' => $pelangganId,
            ':kode' => $kode,
            ':isi' => $isiJson,
            ':jumlah' => $jumlahItem,
            ':ip' => $ipHash
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Berapa kiriman dari satu IP (hash) ke satu toko dalam $menit menit terakhir. */
    public function hitungKirimanIp(int $tokoId, string $ipHash, int $menit): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM antrian_pesanan
            WHERE toko_id = :toko_id AND hash_ip = :ip
              AND dibuat_pada >= (NOW() - INTERVAL " . (int)$menit . " MINUTE)
        ");
        $stmt->execute([':toko_id' => $tokoId, ':ip' => $ipHash]);

        return (int)$stmt->fetchColumn();
    }

    /** Kiriman yang masih menunggu giliran (belum diproses) untuk satu toko. */
    public function jumlahAntri(int $tokoId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM antrian_pesanan WHERE toko_id = :toko_id AND status IN ('antri', 'diproses')");
        $stmt->execute([':toko_id' => $tokoId]);

        return (int)$stmt->fetchColumn();
    }

    /** Foto antrean saat ini, sudah diurutkan menurut prioritas: pesanan terbanyak dulu, lalu yang lebih dulu masuk. */
    public function antrianMenunggu(int $tokoId, int $batas = 50): array
    {
        $stmt = $this->pdo->prepare("
            SELECT a.*, pl.nama AS nama_pelanggan, pl.nomor_telepon
            FROM antrian_pesanan a
            JOIN pelanggan pl ON pl.id = a.pelanggan_id
            WHERE a.toko_id = :toko_id AND a.status = 'antri'
            ORDER BY a.jumlah_item DESC, a.id ASC
            LIMIT " . (int)$batas
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Ambil satu kiriman untuk diproses. true hanya bila baris masih 'antri' (tidak diambil proses lain). */
    public function klaimAntrian(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE antrian_pesanan SET status = 'diproses', diambil_pada = NOW()
            WHERE id = :id AND status = 'antri'
        ");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() === 1;
    }

    public function selesaikanAntrian(int $id, string $status, ?int $pemesananId, ?string $pesan): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE antrian_pesanan
            SET status = :status, pemesanan_id = :pemesanan, pesan = :pesan, selesai_pada = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            ':status' => $status,
            ':pemesanan' => $pemesananId,
            ':pesan' => $pesan !== null ? (function_exists('mb_substr') ? mb_substr($pesan, 0, 255) : substr($pesan, 0, 255)) : null,
            ':id' => $id
        ]);
    }

    /**
     * Kiriman antrian yang sudah menjadi pesanan ini ikut 'gagal' bila pesanannya dibatalkan kasir (07-12-2026),
     * supaya pelanggan dan daftar antrian melihat alasannya.
     */
    public function gagalkanAntrianPesanan(int $tokoId, int $pemesananId, string $pesan): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE antrian_pesanan
            SET status = 'gagal', pesan = :pesan, selesai_pada = COALESCE(selesai_pada, NOW())
            WHERE toko_id = :toko_id AND pemesanan_id = :pemesanan
        ");
        $stmt->execute([
            ':pesan' => mb_substr($pesan, 0, 255),
            ':toko_id' => $tokoId,
            ':pemesanan' => $pemesananId
        ]);
    }

    /** Kiriman yang tersangkut 'diproses' lebih dari $detik detik (proses sebelumnya mati) dikembalikan ke antrean. */
    public function pulihkanAntrianMacet(int $tokoId, int $detik): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE antrian_pesanan SET status = 'antri'
            WHERE toko_id = :toko_id AND status = 'diproses'
              AND diambil_pada < (NOW() - INTERVAL " . (int)$detik . " SECOND)
        ");
        $stmt->execute([':toko_id' => $tokoId]);
    }

    public function cariAntrianByKode(string $kode): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, pl.nama AS nama_pelanggan, pl.nomor_telepon
             FROM antrian_pesanan a
             JOIN pelanggan pl ON pl.id = a.pelanggan_id
             WHERE a.kode_lacak = :kode LIMIT 1'
        );
        $stmt->execute([':kode' => $kode]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Posisi giliran sebuah kiriman: berapa kiriman 'antri' yang akan diproses lebih dulu. */
    public function posisiAntrian(array $antrian): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM antrian_pesanan
            WHERE toko_id = :toko_id AND status = 'antri' AND id <> :id
              AND (jumlah_item > :jumlah OR (jumlah_item = :jumlah2 AND id < :id2))
        ");
        $stmt->execute([
            ':toko_id' => (int)$antrian['toko_id'],
            ':id' => (int)$antrian['id'],
            ':jumlah' => (int)$antrian['jumlah_item'],
            ':jumlah2' => (int)$antrian['jumlah_item'],
            ':id2' => (int)$antrian['id']
        ]);

        return (int)$stmt->fetchColumn();
    }
}
