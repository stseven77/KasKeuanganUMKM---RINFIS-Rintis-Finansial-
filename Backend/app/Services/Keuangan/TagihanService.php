<?php

namespace App\Services\Keuangan;

use DateTime;
use Exception;
use PDO;
use Throwable;
use App\Repositories\Keuangan\TagihanRepository;
use App\Repositories\Transaksi\PemesananRepository;

/**
 * Aturan bisnis Tagihan: HUTANG, PIUTANG, dan BIAYA OPERASIONAL (13-11-2026).
 *
 * Sejak normalisasi 02-12-2026 riwayat pembayaran ada di tabel pelunasan_tagihan (dulu baris anak di tabel tagihan lewat induk_id).
 * Tabel itu tidak menyimpan akun dan pelaku: keduanya dicatat di mutasi_kas.pelunasan_id (akun_pembayaran_id, pengguna_id).
 * Karena itu SETIAP pelunasan wajib memilih akun pembayaran (tidak ada lagi pelunasan "tanpa akun").
 *
 * ATURAN KAS
 *   hutang  (kita berutang)         : saat dibuat, bila uangnya MASUK ke akun pembayaran -> uang masuk (pelunasan awal + mutasi_kas + saldo);
 *                                     bila tidak lewat akun -> tidak ada pelunasan awal. Membayar = uang KELUAR dari akun.
 *   piutang (orang berutang ke kita): saat dibuat, bila ada uang KELUAR dari akun (mis. meminjamkan uang) -> uang keluar;
 *                                     bila tidak ada uang keluar (mis. pelanggan berhutang di Kasir) -> tidak ada mutasi.
 *                                     Menerima cicilan = uang MASUK ke akun.
 *   operasional (biaya: listrik, sewa) : tidak ada pergerakan kas saat dibuat. Membayar = uang KELUAR dari akun.
 *   Cicilan / penerimaan SELALU lewat akun pembayaran (dicatat di mutasi_kas dan menggeser saldo akun).
 *
 * ATURAN LAIN
 *   - Bunga adalah bunga FLAT sekali di awal: total yang harus dibayar = pokok x (1 + bunga%). Pergerakan kas awal
 *     (hutang diterima / piutang diberikan) sebesar POKOK, karena bunga bukan uang yang berpindah saat itu.
 *   - Uang keluar tidak boleh membuat saldo akun negatif (sama seperti Mutasi Kas manual).
 *   - Mutasi dari pelunasan terkunci di halaman Mutasi Kas (mutasi_kas.pelunasan_id); koreksi lewat sini.
 *   - Tagihan berulang (frekuensi bukan 'sekali'): saat LUNAS, tagihan periode berikutnya dibuat otomatis dengan
 *     tenggat dimajukan satu periode (kecuali piutang dari Kasir).
 *   - Piutang dari KASIR (pemesanan_id terisi): dibuat oleh PembayaranService::berhutang lewat buatPiutangPesanan();
 *     nominalnya tetap sama dengan total pesanan, dihapus lewat pembatalan pesanan.
 *   - Semua hitungan memakai sen (bilangan bulat).
 */
class TagihanService
{
    private const JENIS = ['hutang', 'piutang', 'operasional'];
    private const FREKUENSI = ['sekali', 'harian', 'mingguan', 'bulanan', 'enam_bulan', 'tahunan'];
    private const MAKS_SEN = 999999999999999; // DECIMAL(15,2)

    private PDO $pdo;
    private TagihanRepository $repo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new TagihanRepository($pdo);
    }

    /* ================================================================
       UTIL SEN
       ================================================================ */

    public static function kesen($nilai): int
    {
        return (int)round(((float)$nilai) * 100);
    }

    public static function dariSen(int $sen): string
    {
        return ($sen < 0 ? '-' : '') . intdiv(abs($sen), 100) . '.' . str_pad((string)(abs($sen) % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function rupiah(int $sen): string
    {
        return 'Rp ' . number_format($sen / 100, 0, ',', '.');
    }

    private static function potong(string $teks, int $maks): string
    {
        return function_exists('mb_substr') ? mb_substr($teks, 0, $maks) : substr($teks, 0, $maks);
    }

    /** Teks nominal dari browser (mis. "1.500.000" atau "1500000.50") -> sen. Null bila tidak valid. */
    private static function nominalKeSen($teks): ?int
    {
        $t = trim((string)$teks);

        if ($t === '') {
            return null;
        }

        // Format Indonesia "1.500.000,50": titik = ribuan, koma = desimal. Format "1500000.50" dibiarkan.
        if (strpos($t, ',') !== false) {
            $t = str_replace('.', '', $t);
            $t = str_replace(',', '.', $t);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);
        }

        if (!preg_match('/^\d+(\.\d{1,2})?$/', $t)) {
            return null;
        }

        return self::kesen($t);
    }

    private static function tanggalValid(string $t): ?string
    {
        $d = DateTime::createFromFormat('Y-m-d', $t);

        return ($d && $d->format('Y-m-d') === $t) ? $t : null;
    }

    private function denganTransaksi(callable $kerja)
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $hasil = $kerja();

            if ($sendiri) {
                $this->pdo->commit();
            }

            return $hasil;
        } catch (Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /* ================================================================
       BACA
       ================================================================ */

    public function skemaSiap(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM pelunasan_tagihan LIMIT 1')->fetchAll();

            return true;
        } catch (Throwable $e) {
            error_log('TagihanService::skemaSiap: ' . $e->getMessage());

            return false;
        }
    }

    /** Bentuk JSON satu tagihan untuk halaman. */
    public static function keJson(array $t): array
    {
        $sisa = (float)$t['sisa_nominal'];
        $total = (float)$t['total_nominal'];
        $selisih = isset($t['selisih_hari']) ? (int)$t['selisih_hari'] : null;
        $lunas = (string)$t['status'] === 'lunas';

        return [
            'id' => (int)$t['id'],
            'nama' => (string)$t['nama_tagihan'],
            'pihak' => (string)($t['pihak'] ?? ''),
            'telepon' => (string)($t['nomor_telepon'] ?? ''),
            'keterangan' => (string)($t['keterangan'] ?? ''),
            'jenis' => (string)$t['jenis'],
            'total' => $total,
            'sisa' => $sisa,
            'dibayar' => max(0.0, $total - $sisa),
            'bunga' => (float)($t['bunga_persen'] ?? 0),
            'tenggat' => (string)$t['tenggat_waktu'],
            'status' => (string)$t['status'],
            'frekuensi' => (string)$t['frekuensi'],
            'dari_kasir' => !empty($t['pemesanan_id']),
            'antrian' => isset($t['nomor_antrian']) ? (int)$t['nomor_antrian'] : null,
            'jumlah_bayar' => (int)($t['jumlah_bayar'] ?? 0),
            // Sisa hari ke tenggat (negatif = sudah lewat). Tagihan lunas tidak dihitung terlambat.
            'selisih_hari' => $selisih,
            'terlambat' => !$lunas && $selisih !== null && $selisih < 0
        ];
    }

    /**
     * @return array{tagihan: array, ringkasan: array, akun: array}
     */
    public function daftar(int $tokoId, array $filter): array
    {
        $baris = array_map([self::class, 'keJson'], $this->repo->daftar($tokoId, $filter));
        $r = $this->repo->ringkasan($tokoId);

        return [
            'tagihan' => $baris,
            'ringkasan' => [
                'sisa_hutang' => (float)($r['sisa_hutang'] ?? 0),
                'sisa_piutang' => (float)($r['sisa_piutang'] ?? 0),
                'sisa_operasional' => (float)($r['sisa_operasional'] ?? 0),
                'lewat_tenggat' => (int)($r['lewat_tenggat'] ?? 0),
                'n_hutang' => (int)($r['n_hutang'] ?? 0),
                'n_piutang' => (int)($r['n_piutang'] ?? 0),
                'n_operasional' => (int)($r['n_operasional'] ?? 0)
            ],
            'akun' => array_map(static fn (array $a): array => [
                'id' => (int)$a['id'],
                'nama' => (string)$a['nama_akun'],
                'jenis' => (string)$a['jenis'],
                'saldo' => (float)$a['saldo'],
                'utama' => $a['utama'] === 'iya'
            ], $this->repo->akunToko($tokoId))
        ];
    }

    /** Satu tagihan + riwayat pembayarannya. */
    public function detail(int $tokoId, int $id): array
    {
        $t = $this->repo->cari($id, $tokoId);

        if (!$t) {
            throw new Exception('Tagihan tidak ditemukan.');
        }

        $bayar = [];

        foreach ($this->repo->pembayaran($id, $tokoId) as $b) {
            $bayar[] = [
                'id' => (int)$b['id'],
                'jenis' => (string)$b['jenis'],
                'nominal' => (float)$b['nominal'],
                'tanggal' => (string)$b['tanggal'],
                'keterangan' => (string)($b['keterangan'] ?? ''),
                'akun' => (string)($b['nama_akun'] ?? ''),
                'oleh' => (string)($b['oleh'] ?? ''),
                'waktu' => (string)($b['dibuat_pada'] ?? '')
            ];
        }

        $t['jumlah_bayar'] = $this->repo->jumlahBayar($id);

        return ['tagihan' => self::keJson($t), 'pembayaran' => $bayar];
    }

    /* ================================================================
       TULIS
       ================================================================ */

    /** Baca & validasi isian umum formulir tagihan. */
    private function bacaIsian(array $in): array
    {
        $nama = trim((string)($in['nama_tagihan'] ?? ''));

        if ($nama === '') {
            throw new Exception('Nama tagihan wajib diisi.');
        }

        $pihak = trim((string)($in['pihak'] ?? ''));
        $telepon = trim((string)($in['nomor_telepon'] ?? ''));

        if ($telepon !== '' && !preg_match('/^[0-9+\-\s()]{5,20}$/', $telepon)) {
            throw new Exception('Nomor telepon tidak valid (angka, 5 sampai 20 karakter).');
        }

        $tenggat = self::tanggalValid(trim((string)($in['tenggat_waktu'] ?? '')));

        if ($tenggat === null) {
            throw new Exception('Tenggat waktu wajib diisi dengan tanggal yang valid.');
        }

        $frekuensi = (string)($in['frekuensi'] ?? 'sekali');

        if (!in_array($frekuensi, self::FREKUENSI, true)) {
            throw new Exception('Frekuensi tagihan tidak valid.');
        }

        return [
            'nama_tagihan' => self::potong($nama, 255),
            'pihak' => $pihak !== '' ? self::potong($pihak, 255) : null,
            'nomor_telepon' => $telepon !== '' ? $telepon : null,
            'keterangan' => ($k = trim((string)($in['keterangan'] ?? ''))) !== '' ? self::potong($k, 500) : null,
            'tenggat_waktu' => $tenggat,
            'frekuensi' => $frekuensi
        ];
    }

    /**
     * Buat (id = 0) atau ubah (id > 0) tagihan.
     * Input buat: jenis, nama_tagihan, pihak, nomor_telepon, keterangan, pokok, bunga_persen, tenggat_waktu, frekuensi,
     *             catat_kas (1 = uang benar-benar masuk [hutang] / keluar [piutang] lewat akun), akun_pembayaran_id.
     *
     * @return string pesan hasil
     */
    public function simpan(int $tokoId, ?int $userId, array $in): string
    {
        $id = (int)($in['id'] ?? 0);

        return $this->denganTransaksi(function () use ($tokoId, $userId, $in, $id): string {
            $this->repo->kunciToko($tokoId);

            $isian = $this->bacaIsian($in);

            if ($id > 0) {
                return $this->ubah($tokoId, $id, $isian, $in);
            }

            $jenis = (string)($in['jenis'] ?? '');

            if (!in_array($jenis, self::JENIS, true)) {
                throw new Exception('Jenis tagihan tidak valid.');
            }

            $pokokSen = self::nominalKeSen($in['pokok'] ?? '');

            if ($pokokSen === null || $pokokSen <= 0 || $pokokSen > self::MAKS_SEN) {
                throw new Exception('Nominal harus berupa angka lebih dari 0.');
            }

            $bunga = (float)str_replace(',', '.', (string)($in['bunga_persen'] ?? 0));

            if ($bunga < 0 || $bunga > 100) {
                throw new Exception('Bunga harus antara 0 dan 100 persen.');
            }

            $totalSen = (int)round($pokokSen * (1 + $bunga / 100));

            if ($totalSen > self::MAKS_SEN) {
                throw new Exception('Total tagihan terlalu besar.');
            }

            // Pergerakan kas awal hanya untuk hutang (uang masuk) dan piutang (uang keluar).
            $catatKas = !empty($in['catat_kas']) && in_array($jenis, ['hutang', 'piutang'], true);
            $akunId = (int)($in['akun_pembayaran_id'] ?? 0);
            $akun = null;

            if ($catatKas) {
                $akun = $this->repo->akun($akunId, $tokoId);

                if (!$akun) {
                    throw new Exception('Pilih akun pembayaran untuk mencatat pergerakan uangnya.');
                }

                if ($jenis === 'piutang') {
                    $this->pastikanSaldoCukup($akun, $pokokSen);
                }
            }

            $tagihanId = $this->repo->buat($isian + [
                'toko_id' => $tokoId,
                'pemesanan_id' => null,
                'jenis' => $jenis,
                'total_nominal' => self::dariSen($totalSen),
                'sisa_nominal' => self::dariSen($totalSen),
                'bunga_persen' => $bunga,
                'status' => 'belum_lunas',
                'pengguna_id' => $userId
            ]);

            $pesan = ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Tagihan biaya'][$jenis] . ' berhasil dicatat.';

            if ($catatKas && $akun) {
                $masuk = $jenis === 'hutang';

                $pelunasanId = $this->repo->tambahPembayaran($tagihanId, $tokoId, 'awal', self::dariSen($pokokSen), date('Y-m-d'), null);
                $this->repo->tambahMutasi(
                    $tokoId,
                    $pelunasanId,
                    $akunId,
                    $masuk ? $pokokSen / 100 : 0.0,
                    $masuk ? 0.0 : $pokokSen / 100,
                    ($masuk ? 'Hutang diterima: ' : 'Piutang diberikan: ') . $isian['nama_tagihan']
                );

                $pesan .= $masuk
                    ? ' Uang masuk ' . self::rupiah($pokokSen) . ' ke ' . $akun['nama_akun'] . '.'
                    : ' Uang keluar ' . self::rupiah($pokokSen) . ' dari ' . $akun['nama_akun'] . '.';
            } elseif (in_array($jenis, ['hutang', 'piutang'], true)) {
                $pesan .= ' Tidak ada pergerakan kas yang dicatat.';
            }

            return $pesan;
        });
    }

    /** Ubah tagihan yang ada. Dipanggil dari simpan() di dalam transaksi. */
    private function ubah(int $tokoId, int $id, array $isian, array $in): string
    {
        $t = $this->repo->cari($id, $tokoId, true);

        if (!$t) {
            throw new Exception('Tagihan tidak ditemukan.');
        }

        // Nominal terkunci bila sudah ada pembayaran / pergerakan kas awal, atau piutang dari Kasir (angka = total pesanan).
        $terkunci = !empty($t['pemesanan_id']) || count($this->repo->pembayaran($id, $tokoId)) > 0;

        if ($terkunci) {
            $this->repo->perbaruiCatatan($id, $tokoId, $isian);

            return 'Catatan tagihan diperbarui. Nominal tidak bisa diubah karena sudah ada pembayaran, pergerakan kas, atau berasal dari pesanan Kasir.';
        }

        $pokokSen = self::nominalKeSen($in['pokok'] ?? '');

        if ($pokokSen === null || $pokokSen <= 0 || $pokokSen > self::MAKS_SEN) {
            throw new Exception('Nominal harus berupa angka lebih dari 0.');
        }

        $bunga = (float)str_replace(',', '.', (string)($in['bunga_persen'] ?? 0));

        if ($bunga < 0 || $bunga > 100) {
            throw new Exception('Bunga harus antara 0 dan 100 persen.');
        }

        $totalSen = (int)round($pokokSen * (1 + $bunga / 100));

        if ($totalSen > self::MAKS_SEN) {
            throw new Exception('Total tagihan terlalu besar.');
        }

        $this->repo->perbarui($id, $tokoId, $isian + [
            'total_nominal' => self::dariSen($totalSen),
            'sisa_nominal' => self::dariSen($totalSen),
            'bunga_persen' => $bunga
        ]);

        return 'Tagihan diperbarui.';
    }

    /** Tolak uang keluar yang membuat saldo akun negatif. */
    private function pastikanSaldoCukup(array $akun, int $nominalSen): void
    {
        $saldo = self::kesen($akun['saldo']);

        if ($saldo - $nominalSen < 0) {
            throw new Exception(
                'Saldo ' . $akun['nama_akun'] . ' (' . self::rupiah($saldo) . ') tidak cukup untuk uang keluar '
                . self::rupiah($nominalSen) . '. Perbarui saldo di Akun Pembayaran bila saldo sebenarnya berbeda.'
            );
        }
    }

    /**
     * Catat pembayaran (hutang / biaya) atau penerimaan cicilan (piutang).
     * Input: tagihan_id, nominal, akun_pembayaran_id (wajib), tanggal, keterangan.
     *
     * @return string pesan hasil
     */
    public function bayar(int $tokoId, ?int $userId, array $in): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $userId, $in): string {
            $this->repo->kunciToko($tokoId);

            $t = $this->repo->cari((int)($in['tagihan_id'] ?? 0), $tokoId, true);

            if (!$t) {
                throw new Exception('Tagihan tidak ditemukan.');
            }

            if ($t['status'] === 'lunas') {
                throw new Exception('Tagihan ini sudah lunas.');
            }

            $nominalSen = self::nominalKeSen($in['nominal'] ?? '');

            if ($nominalSen === null || $nominalSen <= 0) {
                throw new Exception('Nominal pembayaran harus berupa angka lebih dari 0.');
            }

            $sisaSen = self::kesen($t['sisa_nominal']);

            if ($nominalSen > $sisaSen) {
                throw new Exception('Nominal melebihi sisa tagihan (' . self::rupiah($sisaSen) . ').');
            }

            $tanggal = self::tanggalValid(trim((string)($in['tanggal'] ?? ''))) ?? date('Y-m-d');
            $keterangan = trim((string)($in['keterangan'] ?? ''));
            $keterangan = $keterangan !== '' ? self::potong($keterangan, 255) : null;

            $masuk = $t['jenis'] === 'piutang';
            $akunId = (int)($in['akun_pembayaran_id'] ?? 0);
            $akun = $akunId > 0 ? $this->repo->akun($akunId, $tokoId) : null;

            if (!$akun) {
                throw new Exception('Pilih akun pembayaran tempat uangnya ' . ($masuk ? 'masuk.' : 'keluar.'));
            }

            if (!$masuk) {
                $this->pastikanSaldoCukup($akun, $nominalSen);
            }

            $pelunasanId = $this->repo->tambahPembayaran((int)$t['id'], $tokoId, 'bayar', self::dariSen($nominalSen), $tanggal, $keterangan);

            $this->repo->tambahMutasi(
                $tokoId,
                $pelunasanId,
                $akunId,
                $masuk ? $nominalSen / 100 : 0.0,
                $masuk ? 0.0 : $nominalSen / 100,
                ($masuk ? 'Terima cicilan piutang: ' : ($t['jenis'] === 'hutang' ? 'Bayar hutang: ' : 'Bayar tagihan: ')) . $t['nama_tagihan']
            );

            $sisaBaru = $sisaSen - $nominalSen;
            $status = $sisaBaru <= 0 ? 'lunas' : 'sebagian';

            $this->repo->setSisa((int)$t['id'], $tokoId, self::dariSen($sisaBaru), $status);

            $pesan = ($masuk ? 'Penerimaan ' : 'Pembayaran ') . self::rupiah($nominalSen) . ' dicatat.';
            $pesan .= ($masuk ? ' Uang masuk ke ' : ' Uang keluar dari ') . $akun['nama_akun'] . '.';
            $pesan .= $status === 'lunas' ? ' Tagihan LUNAS.' : ' Sisa ' . self::rupiah($sisaBaru) . '.';

            if ($status === 'lunas' && $t['frekuensi'] !== 'sekali' && empty($t['pemesanan_id'])) {
                $pesan .= ' ' . $this->buatBerikutnya($t, $userId);
            }

            // 23-11-2026: piutang dari pesanan Kasir yang LUNAS = pesanan itu kini dibayar penuh, jadi transaksinya dicatat selesai.
            if ($status === 'lunas' && $masuk && !empty($t['pemesanan_id'])) {
                $pesan .= $this->tuntaskanPesananPiutang($tokoId, $userId, $t, $akunId);
            }

            return $pesan;
        });
    }

    /**
     * Piutang pesanan Kasir sudah lunas -> buat baris `transaksi` untuk pesanannya (sebelumnya pesanan berhutang TIDAK pernah
     * mendapat transaksi, sehingga tetap dianggap belum dibayar: tidak masuk Riwayat Transaksi, omzet, dan
     * tidak bisa diberi rating).
     *
     * Tidak membuat mutasi kas: uangnya sudah tercatat tiap kali cicilan diterima (mutasi_kas.pelunasan_id), jadi saldo tidak
     * berubah. Status dapur (menunggu / diproses / selesai) tidak disentuh: stok dan alur dapur berjalan sendiri.
     * Aman dipanggil berulang (tidak membuat transaksi ganda) dan dipanggil DI DALAM transaksi database bayar().
     * Akun transaksi = akun pembayaran pelunasan ini; bila tidak ada: akun cicilan terakhir, lalu akun utama toko, lalu akun terkecil.
     *
     * @param array $t baris tagihan induk (piutang)
     * @param int $akunBayarId akun yang dipakai pembayaran pelunasan ini
     * @return string kalimat tambahan untuk pesan hasil ('' bila tidak ada yang dicatat)
     */
    private function tuntaskanPesananPiutang(int $tokoId, ?int $userId, array $t, int $akunBayarId): string
    {
        $pemesananId = (int)$t['pemesanan_id'];

        $stmt = $this->pdo->prepare('SELECT id, status_pesanan FROM pemesanan WHERE id = ? AND toko_id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$pemesananId, $tokoId]);
        $pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pesanan || $pesanan['status_pesanan'] === 'batal') {
            return '';
        }

        $stmt = $this->pdo->prepare('SELECT id FROM transaksi WHERE pemesanan_id = ? LIMIT 1');
        $stmt->execute([$pemesananId]);

        if ($stmt->fetchColumn()) {
            return '';
        }

        $akunId = $akunBayarId;

        if ($akunId <= 0) {
            $akunId = $this->repo->akunPelunasanTerakhir((int)$t['id']);
        }

        if ($akunId <= 0) {
            $stmt = $this->pdo->prepare("SELECT id FROM akun_pembayaran WHERE toko_id = ? ORDER BY (utama = 'iya') DESC, id ASC LIMIT 1");
            $stmt->execute([$tokoId]);
            $akunId = (int)$stmt->fetchColumn();
        }

        if ($akunId <= 0) {
            return ' Transaksi pesanan belum dicatat karena toko belum punya akun pembayaran.';
        }

        $total = (float)$t['total_nominal'];
        $invoice = 'INV-' . date('Ymd') . '-' . str_pad((string)$pemesananId, 6, '0', STR_PAD_LEFT);

        $stmt = $this->pdo->prepare(
            'INSERT INTO transaksi (pemesanan_id, akun_pembayaran_id, nomor_invoice, total_belanja, jumlah_bayar)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$pemesananId, $akunId, $invoice, $total, $total]);

        (new PemesananRepository($this->pdo))->catatRiwayat(
            $pemesananId,
            'piutang_lunas',
            (string)$pesanan['status_pesanan'],
            (string)$pesanan['status_pesanan'],
            'Piutang lunas, transaksi dicatat selesai (' . $invoice . ')',
            $userId
        );

        return ' Pesanan #' . $pemesananId . ' kini tercatat sebagai transaksi selesai (' . $invoice . ').';
    }

    /** Tagihan berulang lunas -> buat periode berikutnya. Mengembalikan kalimat untuk pesan hasil. */
    private function buatBerikutnya(array $t, ?int $userId): string
    {
        $intervalan = ['harian' => 'P1D', 'mingguan' => 'P7D', 'bulanan' => 'P1M', 'enam_bulan' => 'P6M', 'tahunan' => 'P1Y'];

        if (!isset($intervalan[$t['frekuensi']])) {
            return '';
        }

        $tenggat = new DateTime((string)$t['tenggat_waktu']);
        $tenggat->add(new \DateInterval($intervalan[$t['frekuensi']]));

        $this->repo->buat([
            'toko_id' => (int)$t['toko_id'],
            'pemesanan_id' => null,
            'nama_tagihan' => $t['nama_tagihan'],
            'pihak' => $t['pihak'],
            'nomor_telepon' => $t['nomor_telepon'],
            'keterangan' => $t['keterangan'],
            'jenis' => $t['jenis'],
            'total_nominal' => $t['total_nominal'],
            'sisa_nominal' => $t['total_nominal'],
            'bunga_persen' => $t['bunga_persen'],
            'tenggat_waktu' => $tenggat->format('Y-m-d'),
            'status' => 'belum_lunas',
            'frekuensi' => $t['frekuensi'],
            'pengguna_id' => $userId
        ]);

        return 'Tagihan periode berikutnya dibuat otomatis (tenggat ' . $tenggat->format('d-m-Y') . ').';
    }

    /**
     * Hapus tagihan. Hanya yang BELUM ada cicilan dan BUKAN piutang dari Kasir (itu dihapus lewat pembatalan pesanan).
     * Bila tagihan sempat menggerakkan kas saat dibuat (hutang diterima / piutang diberikan), gerakan itu dibalik
     * otomatis dengan mutasi lawan, supaya saldo akun kembali dan jejak di Mutasi Kas tetap ada.
     */
    public function hapus(int $tokoId, ?int $userId, int $id): string
    {
        return $this->denganTransaksi(function () use ($tokoId, $userId, $id): string {
            $this->repo->kunciToko($tokoId);

            $t = $this->repo->cari($id, $tokoId, true);

            if (!$t) {
                throw new Exception('Tagihan tidak ditemukan.');
            }

            if (!empty($t['pemesanan_id'])) {
                throw new Exception('Piutang ini berasal dari pesanan Kasir. Batalkan pesanannya bila memang ingin menghapus piutang ini.');
            }

            $pembayaran = $this->repo->pembayaran($id, $tokoId);

            foreach ($pembayaran as $b) {
                if ($b['jenis'] === 'bayar') {
                    throw new Exception('Tagihan ini sudah punya pembayaran / penerimaan, jadi tidak bisa dihapus (riwayat uang harus tetap utuh).');
                }
            }

            $pesan = 'Tagihan dihapus.';

            foreach ($pembayaran as $b) {
                if ($b['jenis'] !== 'awal') {
                    continue;
                }

                $akun = $this->repo->akun((int)($b['akun_pembayaran_id'] ?? 0), $tokoId);

                if (!$akun) {
                    continue;
                }

                $nominalSen = self::kesen($b['nominal']);
                $awalMasuk = $t['jenis'] === 'hutang';

                // Membalik hutang diterima = uang keluar lagi; membalik piutang diberikan = uang masuk lagi.
                if ($awalMasuk) {
                    $this->pastikanSaldoCukup($akun, $nominalSen);
                }

                $this->repo->tambahMutasi(
                    $tokoId,
                    null,
                    (int)$akun['id'],
                    $awalMasuk ? 0.0 : $nominalSen / 100,
                    $awalMasuk ? $nominalSen / 100 : 0.0,
                    'Pembatalan ' . ($awalMasuk ? 'hutang' : 'piutang') . ': ' . $t['nama_tagihan']
                );

                $pesan .= ' Pergerakan kas awal dibalik (' . ($awalMasuk ? 'uang keluar ' : 'uang masuk ') . self::rupiah($nominalSen) . ' pada ' . $akun['nama_akun'] . ').';
            }

            $this->repo->hapus($id, $tokoId);

            return $pesan;
        });
    }

    /* ================================================================
       PIUTANG DARI KASIR
       ================================================================ */

    /**
     * Catat piutang pelanggan untuk sebuah pesanan (kasir memilih "Berhutang"). Dipanggil DI DALAM transaksi database
     * milik PembayaranService::berhutang. Tidak ada pergerakan kas: pelanggan membawa pesanan tanpa membayar dulu.
     *
     * @param float $total total pesanan saat ini
     * @return int id tagihan
     */
    public function buatPiutangPesanan(
        int $tokoId,
        int $pemesananId,
        int $nomorAntrian,
        float $total,
        string $nama,
        string $telepon,
        string $tenggat,
        string $keterangan,
        ?int $userId
    ): int {
        $nama = trim($nama);
        $telepon = trim($telepon);

        if ($nama === '') {
            throw new Exception('Nama pelanggan wajib diisi untuk pesanan yang berhutang.');
        }

        if (!preg_match('/^[0-9+\-\s()]{5,20}$/', $telepon)) {
            throw new Exception('Nomor telepon pelanggan wajib diisi (angka, 5 sampai 20 karakter) untuk pesanan yang berhutang.');
        }

        $tenggat = self::tanggalValid(trim($tenggat)) ?? date('Y-m-d', strtotime('+7 days'));
        $totalSen = self::kesen($total);

        if ($totalSen <= 0) {
            throw new Exception('Total pesanan tidak valid.');
        }

        $keterangan = trim($keterangan);

        $deskripsi = 'Pelanggan: ' . $nama . ' (' . $telepon . '). Pesanan kasir #' . $nomorAntrian . '.'
            . ($keterangan !== '' ? ' ' . $keterangan : '');

        return $this->repo->buat([
            'toko_id' => $tokoId,
            'pemesanan_id' => $pemesananId,
            'nama_tagihan' => self::potong('Pesanan #' . $nomorAntrian . ' - ' . $nama, 255),
            'pihak' => self::potong($nama, 255),
            'nomor_telepon' => $telepon,
            'keterangan' => self::potong($deskripsi, 500),
            'jenis' => 'piutang',
            'total_nominal' => self::dariSen($totalSen),
            'sisa_nominal' => self::dariSen($totalSen),
            'bunga_persen' => 0,
            'tenggat_waktu' => $tenggat,
            'status' => 'belum_lunas',
            'frekuensi' => 'sekali',
            'pengguna_id' => $userId
        ]);
    }
}
