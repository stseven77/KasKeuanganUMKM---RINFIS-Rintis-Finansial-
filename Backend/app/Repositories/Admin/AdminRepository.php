<?php

namespace App\Repositories\Admin;

use PDO;

/**
 * Data untuk area admin (pages/halaman-admin/): statistik platform dan daftar pengguna.
 * Halaman admin memeriksa SkemaAksesService lebih dulu, jadi query di sini boleh memakai skema baru (normalisasi 02-12-2026) langsung.
 *
 * Paket langganan (paket, periode_paket, batas_toko) kini milik PERUSAHAAN (tabel perusahaan), bukan pengguna. Untuk baris pengguna,
 * paket yang ditampilkan adalah paket perusahaannya dan hanya bermakna bagi owner.
 */
class AdminRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function satuNilai(string $sql): int
    {
        return (int)$this->pdo->query($sql)->fetchColumn();
    }

    /**
     * Angka ringkasan dashboard admin. Angka tagihan paket admin ada di TagihanAdminRepository::ringkasanDashboard().
     *
     * @return array{toko_aktif:int, toko_total:int, toko_baru_bulan_ini:int, kas_total:float,
     *               pengguna_total:int, per_role:array<string,int>, owner_per_paket:array<string,int>}
     */
    public function statistik(): array
    {
        $perRole = [];

        foreach ($this->pdo->query('SELECT peran, COUNT(*) AS n FROM pengguna GROUP BY peran')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $perRole[(string)$r['peran']] = (int)$r['n'];
        }

        $perPaket = [];

        foreach ($this->pdo->query(
            "SELECT COALESCE(pr.paket, 'free') AS p, COUNT(*) AS n
             FROM pengguna u
             JOIN perusahaan pr ON pr.id = u.perusahaan_id
             WHERE u.peran = 'owner'
             GROUP BY COALESCE(pr.paket, 'free')"
        )->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $perPaket[(string)$r['p']] = (int)$r['n'];
        }

        return [
            'toko_aktif' => $this->satuNilai("SELECT COUNT(*) FROM toko WHERE status_operasional = 'aktif'"),
            'toko_total' => $this->satuNilai('SELECT COUNT(*) FROM toko'),
            'toko_baru_bulan_ini' => $this->satuNilai(
                "SELECT COUNT(*) FROM toko WHERE dibuat_pada >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
            ),
            'kas_total' => (float)$this->pdo->query('SELECT COALESCE(SUM(saldo), 0) FROM akun_pembayaran')->fetchColumn(),
            'pengguna_total' => array_sum($perRole),
            'per_role' => $perRole,
            'owner_per_paket' => $perPaket
        ];
    }

    /** Toko terbaru dengan nama pemiliknya. */
    public function tokoTerbaru(int $jumlah): array
    {
        $jumlah = max(1, min(50, $jumlah));

        return $this->pdo->query(
            "SELECT t.id, t.nama_toko, t.tipe, t.status_operasional, t.dibuat_pada, u.nama AS pemilik
             FROM toko t
             LEFT JOIN pengguna u ON u.perusahaan_id = t.perusahaan_id AND u.peran IN ('owner', 'super_admin')
             ORDER BY t.id DESC
             LIMIT $jumlah"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Daftar pengguna untuk halaman Data Pengguna. Baris berkunci role (= pengguna.peran), paket, periode_paket, batas_toko
     * (paket PERUSAHAAN; hanya diisi untuk owner), status_akun, toko_id, dibuat_pada, jumlah_toko, toko_tugas.
     *
     * @param string $q     kata kunci nama / email ('' = semua)
     * @param string $peran '' atau salah satu peran
     * @param string $paket '' atau nama paket (khusus owner; 'free' juga memuat paket kosong)
     * @return array{baris: array, total: int}
     */
    public function daftarPengguna(string $q, string $peran, string $paket, int $halaman, int $perHalaman): array
    {
        $where = [];
        $param = [];

        if ($q !== '') {
            $where[] = '(u.nama LIKE :q_nama OR u.email LIKE :q_email)';
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $param[':q_nama'] = $like;
            $param[':q_email'] = $like;
        }

        if ($peran !== '') {
            $where[] = 'u.peran = :peran';
            $param[':peran'] = $peran;
        }

        if ($paket !== '') {
            $where[] = "(u.peran = 'owner' AND COALESCE(pr.paket, 'free') = :paket)";
            $param[':paket'] = $paket;
        }

        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM pengguna u JOIN perusahaan pr ON pr.id = u.perusahaan_id $sqlWhere");
        $stmt->execute($param);
        $total = (int)$stmt->fetchColumn();

        $perHalaman = max(1, min(100, $perHalaman));
        $offset = max(0, ($halaman - 1) * $perHalaman);

        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.nama, u.email, u.peran AS role, u.perusahaan_id,
                    (CASE WHEN u.peran = 'owner' THEN pr.paket ELSE NULL END) AS paket,
                    (CASE WHEN u.peran = 'owner' THEN pr.periode_paket ELSE 'bulanan' END) AS periode_paket,
                    u.status_akun,
                    (CASE WHEN u.peran = 'owner' THEN pr.batas_toko ELSE NULL END) AS batas_toko,
                    u.toko_id, u.dibuat_pada,
                    (CASE WHEN u.peran IN ('owner', 'super_admin') THEN (SELECT COUNT(*) FROM toko tk WHERE tk.perusahaan_id = u.perusahaan_id) ELSE 0 END) AS jumlah_toko,
                    st.nama_toko AS toko_tugas
             FROM pengguna u
             JOIN perusahaan pr ON pr.id = u.perusahaan_id
             LEFT JOIN toko st ON st.id = u.toko_id
             $sqlWhere
             ORDER BY FIELD(u.peran, 'super_admin', 'owner', 'penjaga_pusat', 'owner_cabang', 'karyawan'), u.id DESC
             LIMIT $perHalaman OFFSET $offset"
        );
        $stmt->execute($param);

        return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * Ubah paket PERUSAHAAN seorang owner (paket berlaku untuk seluruh perusahaan). $batasToko hanya bermakna untuk paket custom
     * (selain itu null). $periode (bulanan | enam_bulan | tahunan) ikut disimpan bila diberikan; null = periode tidak disentuh.
     */
    public function setPaket(int $userId, string $paket, ?int $batasToko, ?string $periode = null): void
    {
        if ($periode !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE perusahaan SET paket = ?, batas_toko = ?, periode_paket = ?
                 WHERE id = (SELECT perusahaan_id FROM pengguna WHERE id = ?)'
            );
            $stmt->execute([$paket, $batasToko, $periode, $userId]);

            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE perusahaan SET paket = ?, batas_toko = ?
             WHERE id = (SELECT perusahaan_id FROM pengguna WHERE id = ?)'
        );
        $stmt->execute([$paket, $batasToko, $userId]);
    }

    // ---- Pengumuman email (10-12-2026). Penerima = pengguna AKTIF (status_akun = 'aktif') beralamat email; opsional satu perusahaan.

    /**
     * Jumlah penerima potensial per peran.
     *
     * @param int|null $perusahaanId batasi ke satu perusahaan (null = semua)
     * @return array<string,int> peran => jumlah
     */
    public function jumlahPenerimaPerPeran(?int $perusahaanId = null): array
    {
        $sql = "SELECT u.peran, COUNT(*) AS n FROM pengguna u
                WHERE u.status_akun = 'aktif' AND u.email <> ''";
        $param = [];

        if ($perusahaanId !== null) {
            $sql .= ' AND u.perusahaan_id = ?';
            $param[] = $perusahaanId;
        }

        $stmt = $this->pdo->prepare($sql . ' GROUP BY u.peran');
        $stmt->execute($param);
        $hasil = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hasil[(string)$r['peran']] = (int)$r['n'];
        }

        return $hasil;
    }

    /**
     * Penerima (id, nama, email) untuk peran-peran yang dipilih.
     *
     * @param string[] $peran kode peran (sudah divalidasi pemanggil)
     * @return array<int, array{id:int|string, nama:string, email:string}>
     */
    public function penerimaByPeran(array $peran, ?int $perusahaanId = null): array
    {
        if (!$peran) {
            return [];
        }

        $in = implode(',', array_fill(0, count($peran), '?'));
        $sql = "SELECT u.id, u.nama, u.email FROM pengguna u
                WHERE u.status_akun = 'aktif' AND u.email <> '' AND u.peran IN ($in)";
        $param = array_values($peran);

        if ($perusahaanId !== null) {
            $sql .= ' AND u.perusahaan_id = ?';
            $param[] = $perusahaanId;
        }

        $stmt = $this->pdo->prepare($sql . ' ORDER BY u.id');
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ambil ULANG penerima menurut id, hanya yang MASIH aktif dan masih berperan salah satu dari $peran
     * (dan masih di perusahaan yang dipilih). Dipanggil tepat sebelum tiap kelompok dikirim.
     *
     * @param int[] $ids
     * @param string[] $peran
     */
    public function penerimaByIds(array $ids, array $peran, ?int $perusahaanId = null): array
    {
        if (!$ids || !$peran) {
            return [];
        }

        $inId = implode(',', array_fill(0, count($ids), '?'));
        $inPeran = implode(',', array_fill(0, count($peran), '?'));
        $sql = "SELECT u.id, u.nama, u.email FROM pengguna u
                WHERE u.status_akun = 'aktif' AND u.email <> '' AND u.id IN ($inId) AND u.peran IN ($inPeran)";
        $param = array_merge(array_map('intval', array_values($ids)), array_values($peran));

        if ($perusahaanId !== null) {
            $sql .= ' AND u.perusahaan_id = ?';
            $param[] = $perusahaanId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Daftar perusahaan untuk pilihan penerima (id, nama). */
    public function daftarPerusahaan(): array
    {
        return $this->pdo->query(
            'SELECT id, nama_perusahaan AS nama FROM perusahaan ORDER BY nama_perusahaan, id LIMIT 1000'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nama perusahaan (untuk ringkasan konfirmasi), atau null bila tidak ada. */
    public function namaPerusahaan(int $perusahaanId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT nama_perusahaan FROM perusahaan WHERE id = ?');
        $stmt->execute([$perusahaanId]);
        $n = $stmt->fetchColumn();

        return $n === false ? null : (string)$n;
    }
}
