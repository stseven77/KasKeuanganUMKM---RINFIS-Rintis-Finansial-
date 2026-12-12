<?php

namespace App\Repositories\Admin;

use PDO;

/**
 * Akses data Tagihan ADMIN (hutang, piutang, biaya operasional admin) + pelunasannya, dan tagihan langganan paket perusahaan.
 * Hanya SQL; aturan ada di Services/Admin/TagihanAdminService.
 *
 * SEJAK NORMALISASI 02-12-2026 tabel tagihan_admin sudah digabung ke tabel tagihan:
 *
 *   tagihan ADMIN  = baris tagihan dengan toko_id IS NULL. Semua query di kelas ini memakai `toko_id IS NULL`, jadi tagihan toko tidak
 *                    pernah ikut; sebaliknya TagihanRepository (toko) selalu memakai toko_id = toko aktif.
 *   pelunasan      = baris pelunasan_tagihan (jenis_bayar 'awal' | 'bayar'). Uangnya dicatat di mutasi_kas dengan akun_pembayaran_id NULL
 *                    (kas admin) dan pelunasan_id = pelunasan itu; pelaku pembayaran = mutasi_kas.pengguna_id.
 *
 * Kolom khusus tagihan admin: sumber = 'paket' piutang langganan paket sebuah PERUSAHAAN (perusahaan_id; dulu pengguna_id owner), dibuat sistem
 * dari tabel perusahaan (paket + periode_paket) dan TIDAK bisa diubah / dihapus tangan; paket, periode_mulai, periode_akhir mengisi rinciannya.
 * sumber = 'manual' catatan admin sendiri. tagihan.pengguna_id = admin yang mencatat.
 *
 * Catatan PDO: ATTR_EMULATE_PREPARES = false, jadi setiap placeholder bernama harus unik per query.
 */
class TagihanAdminRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Pemilik (owner aktif, bukan admin yang sedang menguji) sebuah perusahaan; syarat ini dipakai di beberapa query di bawah. */
    private const OWNER_PENAGIHAN = "o.peran = 'owner' AND (o.status_akun IS NULL OR o.status_akun = 'aktif') AND (o.peran_asli IS NULL OR o.peran_asli = '')";

    /* ================================================================
       TAGIHAN
       ================================================================ */

    public function cari(int $id, bool $kunci = false): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM tagihan WHERE id = :id AND toko_id IS NULL LIMIT 1' . ($kunci ? ' FOR UPDATE' : ''));
        $stmt->execute([':id' => $id]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Tambah satu tagihan admin. Kolom sumber / perusahaan_id / paket / periode_* opsional (bawaan: tagihan manual). */
    public function buat(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tagihan
                (toko_id, pengguna_id, perusahaan_id, sumber, paket, periode_mulai, periode_akhir, nama_tagihan, pihak, nomor_telepon, keterangan,
                 jenis, total_nominal, sisa_nominal, bunga_persen, tenggat_waktu, status, frekuensi)
             VALUES
                (NULL, :pengguna_id, :perusahaan_id, :sumber, :paket, :mulai, :akhir, :nama, :pihak, :telepon, :keterangan,
                 :jenis, :total, :sisa, :bunga, :tenggat, :status, :frekuensi)'
        );
        $stmt->execute([
            ':pengguna_id' => $d['pengguna_id'] ?? null,
            ':perusahaan_id' => $d['perusahaan_id'] ?? null,
            ':sumber' => $d['sumber'] ?? 'manual',
            ':paket' => $d['paket'] ?? null,
            ':mulai' => $d['periode_mulai'] ?? null,
            ':akhir' => $d['periode_akhir'] ?? null,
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
            ':frekuensi' => $d['frekuensi'] ?? 'sekali'
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /** Ubah tagihan MANUAL yang belum punya pembayaran (nominal ikut bisa diubah). sumber = 'manual' dipasang di WHERE. */
    public function perbarui(int $id, array $d): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tagihan
             SET nama_tagihan = :nama, pihak = :pihak, nomor_telepon = :telepon, keterangan = :keterangan,
                 total_nominal = :total, sisa_nominal = :sisa, bunga_persen = :bunga,
                 tenggat_waktu = :tenggat, frekuensi = :frekuensi
             WHERE id = :id AND toko_id IS NULL AND sumber = 'manual'"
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
            ':id' => $id
        ]);
    }

    /** Ubah hanya catatan (tagihan manual yang sudah punya pembayaran): nominal dan frekuensi tidak disentuh. */
    public function perbaruiCatatan(int $id, array $d): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tagihan
             SET nama_tagihan = :nama, pihak = :pihak, nomor_telepon = :telepon, keterangan = :keterangan,
                 tenggat_waktu = :tenggat
             WHERE id = :id AND toko_id IS NULL AND sumber = 'manual'"
        );
        $stmt->execute([
            ':nama' => $d['nama_tagihan'],
            ':pihak' => $d['pihak'],
            ':telepon' => $d['nomor_telepon'],
            ':keterangan' => $d['keterangan'],
            ':tenggat' => $d['tenggat_waktu'],
            ':id' => $id
        ]);
    }

    /** Sisa & status baru setelah pembayaran. Sisa berupa teks desimal ("150000.00"). */
    public function setSisa(int $id, string $sisa, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE tagihan SET sisa_nominal = :sisa, status = :status WHERE id = :id AND toko_id IS NULL');
        $stmt->execute([':sisa' => $sisa, ':status' => $status, ':id' => $id]);
    }

    /** Hapus tagihan beserta pelunasannya (pelunasan_tagihan.tagihan_id RESTRICT, jadi dua DELETE; service memanggilnya dalam transaksi). */
    public function hapus(int $id): void
    {
        $riwayat = $this->pdo->prepare(
            'DELETE FROM pelunasan_tagihan WHERE tagihan_id IN (SELECT id FROM tagihan WHERE id = :id AND toko_id IS NULL)'
        );
        $riwayat->execute([':id' => $id]);

        $stmt = $this->pdo->prepare('DELETE FROM tagihan WHERE id = :id AND toko_id IS NULL');
        $stmt->execute([':id' => $id]);
    }

    /**
     * Daftar tagihan untuk halaman. $f: jenis ('hutang'|'piutang'|'operasional'|''), status ('belum_lunas'|'sebagian'|'lunas'|
     * 'aktif' = belum lunas + sebagian |''), sumber ('paket'|'manual'|''), q (cari nama / pihak / telepon / keterangan / email pemilik),
     * tenggat ('lewat' | 'minggu_ini' | ''). Terdekat jatuh tempo di atas.
     */
    public function daftar(array $f): array
    {
        $where = ['tg.toko_id IS NULL'];
        $param = [];

        if (in_array($f['jenis'] ?? '', ['hutang', 'piutang', 'operasional'], true)) {
            $where[] = 'tg.jenis = :jenis';
            $param[':jenis'] = $f['jenis'];
        }

        if (in_array($f['sumber'] ?? '', ['paket', 'manual'], true)) {
            $where[] = 'tg.sumber = :sumber';
            $param[':sumber'] = $f['sumber'];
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
            $where[] = '(tg.nama_tagihan LIKE :q1 OR tg.pihak LIKE :q2 OR tg.nomor_telepon LIKE :q3 OR tg.keterangan LIKE :q4 OR up.email LIKE :q5)';
            $pola = '%' . addcslashes($q, '%_\\') . '%';
            $param[':q1'] = $pola;
            $param[':q2'] = $pola;
            $param[':q3'] = $pola;
            $param[':q4'] = $pola;
            $param[':q5'] = $pola;
        }

        // up = pemilik (owner) perusahaan yang ditagih; nama / emailnya ditampilkan di daftar sebagai "pengguna".
        $stmt = $this->pdo->prepare(
            "SELECT tg.id, tg.sumber, tg.perusahaan_id, tg.paket, tg.periode_mulai, tg.periode_akhir,
                    tg.nama_tagihan, tg.pihak, tg.nomor_telepon, tg.keterangan, tg.jenis,
                    tg.total_nominal, tg.sisa_nominal, tg.bunga_persen, tg.tenggat_waktu, tg.status, tg.frekuensi, tg.dibuat_pada,
                    up.nama AS pengguna_nama, up.email AS pengguna_email,
                    (SELECT COUNT(*) FROM pelunasan_tagihan x WHERE x.tagihan_id = tg.id AND x.jenis_bayar = 'bayar') AS jumlah_bayar,
                    (SELECT COUNT(*) FROM pelunasan_tagihan y WHERE y.tagihan_id = tg.id) AS jumlah_riwayat,
                    DATEDIFF(tg.tenggat_waktu, CURDATE()) AS selisih_hari
             FROM tagihan tg
             LEFT JOIN pengguna up ON up.id = (
                 SELECT MIN(o.id) FROM pengguna o WHERE o.perusahaan_id = tg.perusahaan_id AND o.peran = 'owner'
             )
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (tg.status = 'lunas') ASC, tg.tenggat_waktu ASC, tg.id DESC
             LIMIT 300"
        );
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nama dan email pemilik (owner) sebuah perusahaan, atau null. */
    public function pemilikPerusahaan(int $perusahaanId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT nama, email FROM pengguna WHERE perusahaan_id = :id AND peran = 'owner' ORDER BY id ASC LIMIT 1");
        $stmt->execute([':id' => $perusahaanId]);
        $baris = $stmt->fetch(PDO::FETCH_ASSOC);

        return $baris ?: null;
    }

    /** Kartu ringkasan: sisa hutang, piutang (dan bagian yang dari langganan paket), biaya, dan jumlah yang lewat tenggat. */
    public function ringkasan(): array
    {
        $stmt = $this->pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_hutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_piutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND sumber = 'paket' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_piutang_paket,
                COALESCE(SUM(CASE WHEN jenis = 'operasional' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS sisa_operasional,
                COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat_tenggat,
                COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_hutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_piutang,
                COALESCE(SUM(CASE WHEN jenis = 'piutang' AND sumber = 'paket' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_piutang_paket,
                COALESCE(SUM(CASE WHEN jenis = 'operasional' AND status <> 'lunas' THEN 1 ELSE 0 END), 0) AS n_operasional
             FROM tagihan
             WHERE toko_id IS NULL"
        );

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Dua angka untuk kartu dashboard admin: jumlah piutang langganan paket yang belum lunas dan total sisanya. */
    public function ringkasanDashboard(): array
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) AS jumlah, COALESCE(SUM(sisa_nominal), 0) AS sisa,
                    COALESCE(SUM(CASE WHEN tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat
             FROM tagihan
             WHERE toko_id IS NULL AND sumber = 'paket' AND status <> 'lunas'"
        );

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['jumlah' => 0, 'sisa' => 0, 'lewat' => 0];
    }

    /* ================================================================
       PELUNASAN
       ================================================================ */

    /**
     * Catat satu pelunasan ('awal' = uang awal saat tagihan dibuat, 'bayar' = cicilan) untuk tagihan admin $tagihanId. Mengembalikan id
     * pelunasan baru (0 bila tagihannya tidak ada). Uangnya dicatat TagihanAdminService di mutasi_kas (kas admin) dengan id ini.
     */
    public function tambahPembayaran(int $tagihanId, string $jenis, string $nominal, string $tanggal, ?string $keterangan): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pelunasan_tagihan (tagihan_id, jenis_bayar, nominal_bayar, tanggal_bayar, keterangan)
             SELECT t.id, :jenis_bayar, :nominal, :tanggal, :keterangan
             FROM tagihan t
             WHERE t.id = :tagihan_id AND t.toko_id IS NULL"
        );
        $stmt->execute([
            ':jenis_bayar' => $jenis,
            ':nominal' => $nominal,
            ':tanggal' => $tanggal,
            ':keterangan' => $keterangan,
            ':tagihan_id' => $tagihanId
        ]);

        return $stmt->rowCount() > 0 ? (int)$this->pdo->lastInsertId() : 0;
    }

    /** Riwayat pelunasan sebuah tagihan (terlama di atas); pelaku dibaca dari mutasi kas pelunasan itu. */
    public function pembayaran(int $tagihanId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pl.id, pl.jenis_bayar AS jenis, pl.nominal_bayar AS nominal, pl.tanggal_bayar AS tanggal, pl.keterangan,
                    pl.dibuat_pada, u.nama AS oleh
             FROM pelunasan_tagihan pl
             JOIN tagihan tg ON tg.id = pl.tagihan_id
             LEFT JOIN mutasi_kas m ON m.id = (SELECT MIN(m2.id) FROM mutasi_kas m2 WHERE m2.pelunasan_id = pl.id)
             LEFT JOIN pengguna u ON u.id = m.pengguna_id
             WHERE pl.tagihan_id = :tagihan_id AND tg.toko_id IS NULL
             ORDER BY pl.id ASC"
        );
        $stmt->execute([':tagihan_id' => $tagihanId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Jumlah pelunasan jenis 'bayar' (cicilan) pada tagihan; > 0 berarti nominalnya tidak boleh diubah lagi. */
    public function jumlahBayar(int $tagihanId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM pelunasan_tagihan WHERE tagihan_id = :id AND jenis_bayar = 'bayar'");
        $stmt->execute([':id' => $tagihanId]);

        return (int)$stmt->fetchColumn();
    }

    /* ================================================================
       LANGGANAN PAKET (sumber = 'paket')
       ================================================================ */

    /**
     * Kunci baris sebuah perusahaan (FOR UPDATE) supaya dua sinkronisasi serentak tidak membuat tagihan paket ganda. Mengembalikan paket
     * perusahaan dan pemiliknya yang layak ditagih (owner aktif, bukan admin yang sedang menguji): nama / telepon pemilik untuk rancangan
     * tagihan, dan pemilik_id NULL bila tidak ada pemilik yang layak (perusahaan tidak ditagih).
     */
    public function kunciPerusahaan(int $perusahaanId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, paket, periode_paket FROM perusahaan WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $perusahaanId]);
        $pr = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pr) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT o.id AS pemilik_id, o.nama, o.email, o.no_telepon
             FROM pengguna o
             WHERE o.perusahaan_id = :id AND ' . self::OWNER_PENAGIHAN . '
             ORDER BY o.id ASC LIMIT 1'
        );
        $stmt->execute([':id' => $perusahaanId]);
        $pemilik = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['pemilik_id' => null, 'nama' => '', 'email' => '', 'no_telepon' => null];

        return $pr + $pemilik;
    }

    /** Tagihan paket yang masih terbuka (belum lunas) milik sebuah perusahaan, yang terlama dulu. */
    public function paketTerbuka(int $perusahaanId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.*, (SELECT COUNT(*) FROM pelunasan_tagihan b WHERE b.tagihan_id = t.id) AS n_pembayaran
             FROM tagihan t
             WHERE t.perusahaan_id = :id AND t.sumber = 'paket' AND t.toko_id IS NULL AND t.status <> 'lunas'
             ORDER BY t.id ASC
             FOR UPDATE"
        );
        $stmt->execute([':id' => $perusahaanId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Akhir periode tagihan paket terakhir sebuah perusahaan (lunas atau belum), atau null bila belum pernah ditagih. */
    public function akhirPeriodeTerakhir(int $perusahaanId): ?string
    {
        $stmt = $this->pdo->prepare(
            "SELECT MAX(periode_akhir) FROM tagihan WHERE perusahaan_id = :id AND sumber = 'paket' AND toko_id IS NULL"
        );
        $stmt->execute([':id' => $perusahaanId]);
        $nilai = $stmt->fetchColumn();

        return ($nilai === false || $nilai === null || $nilai === '') ? null : (string)$nilai;
    }

    /** Ubah rincian tagihan paket yang BELUM punya pembayaran (mengikuti perubahan paket / periode di tabel perusahaan). */
    public function sesuaikanPaket(int $id, array $d): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tagihan
             SET paket = :paket, periode_mulai = :mulai, periode_akhir = :akhir, nama_tagihan = :nama, keterangan = :keterangan,
                 total_nominal = :total, sisa_nominal = :sisa, tenggat_waktu = :tenggat, frekuensi = :frekuensi, pihak = :pihak, nomor_telepon = :telepon
             WHERE id = :id AND toko_id IS NULL AND sumber = 'paket' AND status = 'belum_lunas'"
        );
        $stmt->execute([
            ':paket' => $d['paket'],
            ':mulai' => $d['periode_mulai'],
            ':akhir' => $d['periode_akhir'],
            ':nama' => $d['nama_tagihan'],
            ':keterangan' => $d['keterangan'],
            ':total' => $d['total_nominal'],
            ':sisa' => $d['sisa_nominal'],
            ':tenggat' => $d['tenggat_waktu'],
            ':frekuensi' => $d['frekuensi'],
            ':pihak' => $d['pihak'],
            ':telepon' => $d['nomor_telepon'],
            ':id' => $id
        ]);
    }

    /**
     * Semua perusahaan yang punya pemilik (owner) yang layak ditagih, beserta tagihan paket terbukanya (bila ada), untuk sinkronSemua().
     * Satu baris per perusahaan per tagihan terbuka; perusahaan tanpa tagihan terbuka muncul sekali dengan kolom tagihan_id NULL.
     * Perusahaan internal (admin yang sedang "uji sebagai owner", peran_asli terisi) tidak ikut: itu bukan pelanggan.
     */
    public function perusahaanDenganTagihanTerbuka(): array
    {
        $stmt = $this->pdo->query(
            "SELECT pr.id, pr.paket, pr.periode_paket,
                    tg.id AS tagihan_id, tg.paket AS t_paket, tg.frekuensi AS t_frekuensi, tg.total_nominal AS t_total,
                    (SELECT COUNT(*) FROM pelunasan_tagihan b WHERE b.tagihan_id = tg.id) AS n_pembayaran
             FROM perusahaan pr
             LEFT JOIN tagihan tg ON tg.perusahaan_id = pr.id AND tg.sumber = 'paket' AND tg.toko_id IS NULL AND tg.status <> 'lunas'
             WHERE EXISTS (SELECT 1 FROM pengguna o WHERE o.perusahaan_id = pr.id AND " . self::OWNER_PENAGIHAN . ")
             ORDER BY pr.id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Perusahaan yang masih punya tagihan paket terbuka padahal tidak lagi punya pemilik yang layak ditagih (owner diubah perannya / dinonaktifkan).
     *
     * @return int[]
     */
    public function perusahaanTanpaPemilikDenganTagihanTerbuka(): array
    {
        $stmt = $this->pdo->query(
            "SELECT DISTINCT tg.perusahaan_id
             FROM tagihan tg
             WHERE tg.sumber = 'paket' AND tg.toko_id IS NULL AND tg.status <> 'lunas' AND tg.perusahaan_id IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM pengguna o WHERE o.perusahaan_id = tg.perusahaan_id AND " . self::OWNER_PENAGIHAN . ")"
        );

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
