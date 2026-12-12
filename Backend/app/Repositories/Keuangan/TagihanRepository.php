<?php

namespace App\Repositories\Keuangan;

use PDO;
use App\Repositories\Pelaku;
use App\Repositories\Toko\AkunPembayaranRepository;

/**
 * Akses data tagihan (hutang, piutang, biaya operasional) beserta pelunasannya, dan mutasi_kas yang berasal dari pelunasan.
 * Hanya SQL; aturan bisnis ada di Services/Keuangan/TagihanService.
 *
 * DUA TABEL (normalisasi 02-12-2026): sebelumnya satu tabel tagihan menyimpan baris tagihan DAN baris pembayarannya (induk_id).
 * Kini pembayaran / cicilan dipisah ke tabel pelunasan_tagihan (tagihan_id, jenis_bayar 'awal' | 'bayar', nominal_bayar, tanggal_bayar,
 * keterangan). Setiap pelunasan yang melewati kas dicatat di mutasi_kas (mutasi_kas.pelunasan_id + akun_pembayaran_id + pengguna_id):
 * akun dan pelaku pembayaran dibaca dari mutasi itu, bukan lagi dari tabel tagihan.
 *
 * Tabel tagihan yang sama juga memuat tagihan ADMIN (toko_id NULL, perusahaan_id terisi untuk tagihan paket); query di kelas ini selalu
 * dibatasi toko_id = toko aktif, jadi tagihan admin tidak pernah ikut. Lihat Repositories/Admin/TagihanAdminRepository.
 *
 * Catatan PDO: ATTR_EMULATE_PREPARES = false, jadi setiap placeholder bernama harus unik per query.
 */
class TagihanRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Kunci baris toko (FOR UPDATE) supaya dua pembayaran serentak untuk tagihan yang sama tidak saling menimpa. */
    public function kunciToko(int $tokoId): void
    {
        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $tokoId]);
    }

    /* ================================================================
       TAGIHAN
       ================================================================ */

    public function cari(int $id, int $tokoId, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM tagihan WHERE id = :id AND toko_id = :toko_id LIMIT 1' . ($kunci ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    public function buat(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tagihan
                (toko_id, pemesanan_id, nama_tagihan, pihak, nomor_telepon, keterangan, jenis, total_nominal,
                 sisa_nominal, bunga_persen, tenggat_waktu, status, frekuensi, pengguna_id)
             VALUES
                (:toko_id, :pemesanan_id, :nama, :pihak, :telepon, :keterangan, :jenis, :total,
                 :sisa, :bunga, :tenggat, :status, :frekuensi, :pengguna_id)'
        );
        $stmt->execute([
            ':toko_id' => $d['toko_id'],
            ':pemesanan_id' => $d['pemesanan_id'] ?? null,
            ':nama' => $d['nama_tagihan'],
            ':pihak' => $d['pihak'] ?? null,
            ':telepon' => $d['nomor_telepon'] ?? null,
            ':keterangan' => $d['keterangan'] ?? null,
            ':jenis' => $d['jenis'],
            ':total' => $d['total_nominal'],
            ':sisa' => $d['sisa_nominal'],
            ':bunga' => $d['bunga_persen'] ?? 0,
            ':tenggat' => $d['tenggat_waktu'],
            ':status' => $d['status'] ?? 'belum_lunas',
            ':frekuensi' => $d['frekuensi'] ?? 'sekali',
            ':pengguna_id' => $d['pengguna_id'] ?? null
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Ubah data tagihan yang belum punya pembayaran (nominal ikut bisa diubah). */
    public function perbarui(int $id, int $tokoId, array $d): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tagihan
             SET nama_tagihan = :nama, pihak = :pihak, nomor_telepon = :telepon, keterangan = :keterangan,
                 total_nominal = :total, sisa_nominal = :sisa, bunga_persen = :bunga,
                 tenggat_waktu = :tenggat, frekuensi = :frekuensi
             WHERE id = :id AND toko_id = :toko_id'
        );
        $stmt->execute([
            ':nama' => $d['nama_tagihan'],
            ':pihak' => $d['pihak'],
            ':telepon' => $d['nomor_telepon'],
            ':keterangan' => $d['keterangan'],
            ':total' => $d['total_nominal'],
            ':sisa' => $d['sisa_nominal'],
            ':bunga' => $d['bunga_persen'],
            ':tenggat' => $d['tenggat_waktu'],
            ':frekuensi' => $d['frekuensi'],
            ':id' => $id,
            ':toko_id' => $tokoId
        ]);
    }

    /** Ubah hanya data yang tidak menyentuh nominal (tagihan yang sudah punya pembayaran / piutang dari Kasir). */
    public function perbaruiCatatan(int $id, int $tokoId, array $d): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tagihan
             SET nama_tagihan = :nama, pihak = :pihak, nomor_telepon = :telepon, keterangan = :keterangan,
                 tenggat_waktu = :tenggat
             WHERE id = :id AND toko_id = :toko_id'
        );
        $stmt->execute([
            ':nama' => $d['nama_tagihan'],
            ':pihak' => $d['pihak'],
            ':telepon' => $d['nomor_telepon'],
            ':keterangan' => $d['keterangan'],
            ':tenggat' => $d['tenggat_waktu'],
            ':id' => $id,
            ':toko_id' => $tokoId
        ]);
    }

    /** Sisa & status baru setelah pembayaran. Sisa berupa teks desimal ("150000.00"). */
    public function setSisa(int $id, int $tokoId, string $sisa, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE tagihan SET sisa_nominal = :sisa, status = :status WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':sisa' => $sisa, ':status' => $status, ':id' => $id, ':toko_id' => $tokoId]);
    }

    /** Hapus tagihan beserta pelunasannya (pelunasan_tagihan.tagihan_id RESTRICT, jadi dua DELETE; service memanggilnya dalam transaksi). */
    public function hapus(int $id, int $tokoId): void
    {
        $riwayat = $this->pdo->prepare(
            'DELETE FROM pelunasan_tagihan WHERE tagihan_id IN (SELECT id FROM tagihan WHERE id = :id AND toko_id = :toko_id)'
        );
        $riwayat->execute([':id' => $id, ':toko_id' => $tokoId]);

        $stmt = $this->pdo->prepare('DELETE FROM tagihan WHERE id = :id AND toko_id = :toko_id');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
    }

    /**
     * Daftar tagihan toko untuk halaman. $f: jenis ('hutang'|'piutang'|'operasional'|''), status
     * ('belum_lunas'|'sebagian'|'lunas'|'aktif' = belum lunas + sebagian |''), q (cari nama / pihak / telepon / keterangan),
     * tenggat ('lewat' = sudah lewat tenggat & belum lunas | 'minggu_ini' | ''). Terdekat jatuh tempo di atas.
     */
    public function daftar(int $tokoId, array $f): array
    {
        $where = ['tg.toko_id = :toko_id'];
        $param = [':toko_id' => $tokoId];

        if (in_array($f['jenis'] ?? '', ['hutang', 'piutang', 'operasional'], true)) {
            $where[] = 'tg.jenis = :jenis';
            $param[':jenis'] = $f['jenis'];
        }

        $status = $f['status'] ?? '';

        if (in_array($status, ['belum_lunas', 'sebagian', 'lunas'], true)) {
            $where[] = 'tg.status = :status';
            $param[':status'] = $status;
        } elseif ($status === 'aktif') {
            $where[] = "tg.status <> 'lunas'";
        }

        if (($f['tenggat'] ?? '') === 'lewat') {
            $where[] = "tg.status <> 'lunas' AND tg.tenggat_waktu < CURDATE()";
        } elseif (($f['tenggat'] ?? '') === 'minggu_ini') {
            $where[] = "tg.status <> 'lunas' AND tg.tenggat_waktu BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY)";
        }

        $q = trim((string)($f['q'] ?? ''));

        if ($q !== '') {
            $where[] = '(tg.nama_tagihan LIKE :q1 OR tg.pihak LIKE :q2 OR tg.nomor_telepon LIKE :q3 OR tg.keterangan LIKE :q4)';
            $pola = '%' . $q . '%';
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
            $param[':q4'] = $pola;
        }

        $stmt = $this->pdo->prepare(
            "SELECT tg.id, tg.pemesanan_id, tg.nama_tagihan, tg.pihak, tg.nomor_telepon, tg.keterangan, tg.jenis,
                    tg.total_nominal, tg.sisa_nominal, tg.bunga_persen, tg.tenggat_waktu, tg.status, tg.frekuensi, tg.dibuat_pada,
                    p.nomor_antrian,
                    (SELECT COUNT(*) FROM pelunasan_tagihan x WHERE x.tagihan_id = tg.id AND x.jenis_bayar = 'bayar') AS jumlah_bayar,
                    DATEDIFF(tg.tenggat_waktu, CURDATE()) AS selisih_hari
             FROM tagihan tg
             LEFT JOIN pemesanan p ON p.id = tg.pemesanan_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (tg.status = 'lunas') ASC, tg.tenggat_waktu ASC, tg.id DESC
             LIMIT 300"
        );
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Empat kartu ringkasan: total hutang, total piutang, biaya operasional, dan jumlah yang lewat tenggat. */
    public function ringkasan(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_hutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_piutang,
                COALESCE(SUM(CASE WHEN jenis = 'operasional' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_operasional,
                COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat_tenggat,
                COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_hutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_piutang,
                COALESCE(SUM(CASE WHEN jenis = 'operasional' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_operasional
             FROM tagihan
             WHERE toko_id = :toko_id"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /* ================================================================
       PELUNASAN & MUTASI KAS
       ================================================================ */

    /**
     * Catat satu pelunasan ('awal' = uang awal saat tagihan dibuat, 'bayar' = cicilan) untuk tagihan $tagihanId. Hanya tagihan milik
     * toko ini yang diterima. Mengembalikan id pelunasan baru (0 bila tagihannya tidak ada di toko ini).
     */
    public function tambahPembayaran(int $tagihanId, int $tokoId, string $jenis, string $nominal, string $tanggal, ?string $keterangan): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pelunasan_tagihan (tagihan_id, jenis_bayar, nominal_bayar, tanggal_bayar, keterangan)
             SELECT t.id, :jenis_bayar, :nominal, :tanggal, :keterangan
             FROM tagihan t
             WHERE t.id = :tagihan_id AND t.toko_id = :toko_id"
        );
        $stmt->execute([
            ':jenis_bayar' => $jenis,
            ':nominal' => $nominal,
            ':tanggal' => $tanggal,
            ':keterangan' => $keterangan,
            ':tagihan_id' => $tagihanId,
            ':toko_id' => $tokoId
        ]);

        return $stmt->rowCount() > 0 ? (int)$this->pdo->lastInsertId() : 0;
    }

    /** Riwayat pelunasan sebuah tagihan (terlama di atas); akun dan pelaku dibaca dari mutasi kas pelunasan itu. */
    public function pembayaran(int $tagihanId, int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pl.id, pl.jenis_bayar AS jenis, pl.nominal_bayar AS nominal, pl.tanggal_bayar AS tanggal, pl.keterangan,
                    pl.dibuat_pada, m.akun_pembayaran_id, a.nama_akun, u.nama AS oleh
             FROM pelunasan_tagihan pl
             JOIN tagihan tg ON tg.id = pl.tagihan_id
             LEFT JOIN mutasi_kas m ON m.id = (SELECT MIN(m2.id) FROM mutasi_kas m2 WHERE m2.pelunasan_id = pl.id)
             LEFT JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
             LEFT JOIN pengguna u ON u.id = m.pengguna_id
             WHERE pl.tagihan_id = :tagihan_id AND tg.toko_id = :toko_id
             ORDER BY pl.id ASC"
        );
        $stmt->execute([':tagihan_id' => $tagihanId, ':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Jumlah pelunasan jenis 'bayar' (cicilan) pada tagihan; > 0 berarti nominalnya tidak boleh diubah lagi. */
    public function jumlahBayar(int $tagihanId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM pelunasan_tagihan WHERE tagihan_id = :id AND jenis_bayar = 'bayar'");
        $stmt->execute([':id' => $tagihanId]);

        return (int)$stmt->fetchColumn();
    }

    /**
     * Catat satu mutasi kas yang berasal dari pelunasan (terkunci di halaman Mutasi Kas) dan geser saldo akun.
     * $pelunasanId null = mutasi pembalik saat tagihan dihapus (pelunasan asalnya ikut terhapus). Dihitung dalam sen agar
     * selisihnya tidak terkena pembulatan pecahan (sama seperti TransaksiRepository). Pelaku = pengguna yang sedang login.
     */
    public function tambahMutasi(int $tokoId, ?int $pelunasanId, int $akunId, float $masuk, float $keluar, string $keterangan): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mutasi_kas (transaksi_id, pelunasan_id, akun_pembayaran_id, nominal_masuk, nominal_keluar, keterangan, pengguna_id)
             VALUES (NULL, :pelunasan_id, :akun_id, :masuk, :keluar, :keterangan, :pengguna_id)'
        );
        $stmt->execute([
            ':pelunasan_id' => $pelunasanId,
            ':akun_id' => $akunId,
            ':masuk' => $masuk,
            ':keluar' => $keluar,
            ':keterangan' => function_exists('mb_substr') ? mb_substr($keterangan, 0, 255) : substr($keterangan, 0, 255),
            ':pengguna_id' => Pelaku::id()
        ]);

        $sen = (int)round($masuk * 100) - (int)round($keluar * 100);
        $selisih = ($sen < 0 ? '-' : '') . intdiv(abs($sen), 100) . '.' . str_pad((string)(abs($sen) % 100), 2, '0', STR_PAD_LEFT);

        (new AkunPembayaranRepository($this->pdo))->ubahSaldo($akunId, $tokoId, $selisih);
    }

    /** Akun pembayaran milik toko (untuk pilihan di formulir). */
    public function akunToko(int $tokoId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, nama_akun, jenis, saldo, utama FROM akun_pembayaran
             WHERE toko_id = :toko_id ORDER BY (utama = 'iya') DESC, nama_akun ASC"
        );
        $stmt->execute([':toko_id' => $tokoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function akun(int $id, int $tokoId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, nama_akun, jenis, saldo FROM akun_pembayaran WHERE id = :id AND toko_id = :toko_id LIMIT 1');
        $stmt->execute([':id' => $id, ':toko_id' => $tokoId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /**
     * Akun yang dipakai pelunasan 'bayar' terakhir pada sebuah tagihan (dari mutasi kasnya), atau 0 bila tidak ada. Dipakai saat piutang
     * pesanan Kasir lunas untuk menentukan akun transaksi.
     */
    public function akunPelunasanTerakhir(int $tagihanId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT m.akun_pembayaran_id
             FROM pelunasan_tagihan pl
             JOIN mutasi_kas m ON m.pelunasan_id = pl.id
             WHERE pl.tagihan_id = :id AND pl.jenis_bayar = 'bayar' AND m.akun_pembayaran_id IS NOT NULL
             ORDER BY pl.id DESC, m.id DESC LIMIT 1"
        );
        $stmt->execute([':id' => $tagihanId]);

        return (int)$stmt->fetchColumn();
    }
}
