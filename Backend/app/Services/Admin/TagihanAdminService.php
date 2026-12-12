<?php

namespace App\Services\Admin;

use DateTime;
use Exception;
use PDO;
use Throwable;
use App\Repositories\Admin\MutasiKasAdminRepository;
use App\Repositories\Admin\TagihanAdminRepository;
use App\Services\Akses\PaketService;

/**
 * Aturan bisnis Tagihan ADMIN (30-11-2026): HUTANG, PIUTANG, dan BIAYA OPERASIONAL milik admin, ditambah piutang LANGGANAN
 * PAKET owner. Fiturnya mengikuti Tagihan toko (TagihanService) tanpa toko, tanpa akun pembayaran, tanpa transaksi.
 *
 * NORMALISASI 02-12-2026: tagihan admin adalah baris tabel tagihan dengan toko_id NULL (dulu tabel tagihan_admin); pembayarannya ada di
 * pelunasan_tagihan; langganan paket menunjuk PERUSAHAAN (tagihan.perusahaan_id; dulu pengguna_id owner).
 *
 * ATURAN KAS (kas = Mutasi Kas Admin = baris mutasi_kas dengan akun_pembayaran_id NULL; tidak ada "akun")
 *   hutang  : saat dibuat, bila uangnya MASUK -> centang "catat ke kas" -> pelunasan 'awal' + uang masuk. Membayar = uang KELUAR.
 *   piutang : saat dibuat, bila ada uang KELUAR (meminjamkan) -> centang -> pelunasan 'awal' + uang keluar. Menerima cicilan = uang MASUK.
 *   operasional : tidak ada pergerakan kas saat dibuat. Membayar = uang KELUAR.
 *   SETIAP pelunasan (membayar / menerima) selalu dicatat di kas admin (kolom dicatat_kas sudah dibuang).
 *   Uang keluar tidak boleh membuat saldo kas admin negatif.
 *   Mutasi dari pelunasan terkunci di Mutasi Kas Admin (mutasi_kas.pelunasan_id); koreksi lewat sini.
 *
 * LANGGANAN PAKET (sumber = 'paket')
 *   - Satu piutang per periode untuk setiap PERUSAHAAN yang punya owner AKTIF dan paketnya berbayar (starter / premium / bisnis / enterprise).
 *     Free tidak ditagih; Custom harganya hasil negosiasi, jadi dicatat tangan sebagai piutang biasa.
 *   - Nominal = harga paket per bulan x jumlah bulan periode (PaketService::hargaPeriode; bulanan 1, enam_bulan 6, tahunan 12).
 *     Frekuensi tagihan = perusahaan.periode_paket. Nama, nominal, periode, dan frekuensi MENGIKUTI tabel perusahaan: tagihan paket
 *     TIDAK bisa diubah atau dihapus tangan. Satu-satunya aksi: Terima (pembayaran) dan Detail.
 *   - Periode pertama mulai hari penagihan dibuat (atau akhir periode terakhir bila masih di depan); tenggat = awal periode + 7 hari.
 *   - Admin mengubah paket / periode di Data Pengguna: tagihan paket yang BELUM ada pembayarannya ikut disesuaikan;
 *     yang sudah dibayar sebagian dibiarkan (angkanya sudah dipakai pembayaran). Paket turun ke Free / Custom: tagihan
 *     terbuka tanpa pembayaran dihapus otomatis.
 *   - Saat tagihan paket LUNAS, tagihan periode berikutnya dibuat otomatis dari data perusahaan saat itu.
 *   - Sinkronisasi (sinkronSemua) berjalan setiap daftar / dashboard dibuka dan sesudah paket diubah; aman diulang.
 *
 * Semua hitungan memakai sen (bilangan bulat). Semua metode melempar Exception berisi pesan siap tampil.
 * PIN admin diperiksa oleh pemanggil (controller), bukan di sini.
 */
class TagihanAdminService
{
    /** Hari tenggang dari awal periode sampai tenggat tagihan paket. */
    public const TENGGANG_HARI = 7;

    private const JENIS = ['hutang', 'piutang', 'operasional'];
    private const FREKUENSI = ['sekali', 'harian', 'mingguan', 'bulanan', 'enam_bulan', 'tahunan'];
    private const MAKS_SEN = 999999999999999; // DECIMAL(15,2)

    private PDO $pdo;
    private TagihanAdminRepository $repo;
    private MutasiKasAdminRepository $kas;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->repo = new TagihanAdminRepository($pdo);
        $this->kas = new MutasiKasAdminRepository($pdo);
    }

    /* ================================================================
       UTIL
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

    /**
     * Tambah $bulan bulan ke tanggal Y-m-d. Hari dijaga di akhir bulan: 31 Agustus + 6 bulan = 28 / 29 Februari,
     * bukan melompat ke Maret (perilaku bawaan DateTime::add).
     */
    public static function tambahBulan(string $tanggal, int $bulan): string
    {
        $d = new DateTime($tanggal);
        $hari = (int)$d->format('j');
        $d->setDate((int)$d->format('Y'), (int)$d->format('n'), 1);
        $d->modify('+' . $bulan . ' months');
        $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($hari, (int)$d->format('t')));

        return $d->format('Y-m-d');
    }

    private static function tglID(string $t): string
    {
        $d = DateTime::createFromFormat('Y-m-d', substr($t, 0, 10));

        return $d ? $d->format('d/m/Y') : $t;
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

    /** Tolak uang keluar yang membuat saldo kas admin negatif. Panggil SETELAH kunciKas(). */
    private function pastikanSaldoCukup(int $nominalSen): void
    {
        $saldo = $this->kas->saldoSen();

        if ($saldo - $nominalSen < 0) {
            throw new Exception(
                'Saldo kas admin (' . self::rupiah($saldo) . ') tidak cukup untuk uang keluar ' . self::rupiah($nominalSen)
                . '. Catat dulu uang masuk di Mutasi Kas Admin, atau hilangkan centang "catat ke kas".'
            );
        }
    }

    /* ================================================================
       BACA
       ================================================================ */

    /** Bentuk JSON satu tagihan untuk halaman. */
    public static function keJson(array $t): array
    {
        $sisa = (float)$t['sisa_nominal'];
        $total = (float)$t['total_nominal'];
        $selisih = isset($t['selisih_hari']) ? (int)$t['selisih_hari'] : null;
        $lunas = (string)$t['status'] === 'lunas';
        $dariPaket = (string)($t['sumber'] ?? 'manual') === 'paket';
        $jumlahBayar = (int)($t['jumlah_bayar'] ?? 0);
        $yatim = $dariPaket && empty($t['perusahaan_id']);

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
            'dari_paket' => $dariPaket,
            'paket' => $dariPaket ? PaketService::label($t['paket'] ?? null) : '',
            'periode_mulai' => (string)($t['periode_mulai'] ?? ''),
            'periode_akhir' => (string)($t['periode_akhir'] ?? ''),
            'pengguna_nama' => (string)($t['pengguna_nama'] ?? ''),
            'pengguna_email' => (string)($t['pengguna_email'] ?? ''),
            'jumlah_bayar' => $jumlahBayar,
            'jumlah_riwayat' => (int)($t['jumlah_riwayat'] ?? $jumlahBayar),
            // Tagihan paket mengikuti tabel perusahaan: tidak bisa diubah. Yang pemiliknya sudah terhapus boleh dihapus (bila belum dibayar).
            'bisa_ubah' => !$dariPaket,
            'bisa_hapus' => $jumlahBayar === 0 && (!$dariPaket || $yatim),
            'selisih_hari' => $selisih,
            'terlambat' => !$lunas && $selisih !== null && $selisih < 0
        ];
    }

    /**
     * @return array{tagihan: array, ringkasan: array, saldo_kas: float}
     */
    public function daftar(array $filter): array
    {
        // Pastikan tagihan paket sesuai data perusahaan sebelum daftar dibaca. Kegagalan sinkronisasi tidak boleh menutup halaman.
        try {
            $this->sinkronSemua();
        } catch (Throwable $e) {
            error_log('TagihanAdminService::sinkronSemua: ' . $e->getMessage());
        }

        $baris = array_map([self::class, 'keJson'], $this->repo->daftar($filter));
        $r = $this->repo->ringkasan();

        return [
            'tagihan' => $baris,
            'ringkasan' => [
                'sisa_hutang' => (float)($r['sisa_hutang'] ?? 0),
                'sisa_piutang' => (float)($r['sisa_piutang'] ?? 0),
                'sisa_piutang_paket' => (float)($r['sisa_piutang_paket'] ?? 0),
                'sisa_operasional' => (float)($r['sisa_operasional'] ?? 0),
                'lewat_tenggat' => (int)($r['lewat_tenggat'] ?? 0),
                'n_hutang' => (int)($r['n_hutang'] ?? 0),
                'n_piutang' => (int)($r['n_piutang'] ?? 0),
                'n_piutang_paket' => (int)($r['n_piutang_paket'] ?? 0),
                'n_operasional' => (int)($r['n_operasional'] ?? 0)
            ],
            'saldo_kas' => $this->kas->saldoSen() / 100
        ];
    }

    /** Satu tagihan + riwayat pembayarannya. */
    public function detail(int $id): array
    {
        $t = $this->repo->cari($id);

        if (!$t) {
            throw new Exception('Tagihan tidak ditemukan.');
        }

        $bayar = [];

        foreach ($this->repo->pembayaran($id) as $b) {
            $bayar[] = [
                'id' => (int)$b['id'],
                'jenis' => (string)$b['jenis'],
                'nominal' => (float)$b['nominal'],
                'tanggal' => (string)$b['tanggal'],
                'keterangan' => (string)($b['keterangan'] ?? ''),
                'oleh' => (string)($b['oleh'] ?? ''),
                'waktu' => (string)($b['dibuat_pada'] ?? '')
            ];
        }

        $t['jumlah_bayar'] = $this->repo->jumlahBayar($id);

        // Sisa hari ke tenggat (cari() tidak menghitungnya; daftar() menghitungnya lewat SQL).
        $t['selisih_hari'] = (int)floor((strtotime((string)$t['tenggat_waktu']) - strtotime(date('Y-m-d'))) / 86400);

        // Nama / email pemilik perusahaan yang ditagih dibaca langsung (cari() tidak menggabungkan tabel pengguna).
        if (!empty($t['perusahaan_id'])) {
            $u = $this->repo->pemilikPerusahaan((int)$t['perusahaan_id']);

            if ($u) {
                $t['pengguna_nama'] = $u['nama'];
                $t['pengguna_email'] = $u['email'];
            }
        }

        return ['tagihan' => self::keJson($t), 'pembayaran' => $bayar];
    }

    /* ================================================================
       TULIS: TAGIHAN MANUAL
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

    /** Pokok + bunga flat -> [pokokSen, bunga, totalSen]; melempar Exception bila tidak valid. */
    private function hitungNominal(array $in): array
    {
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

        return [$pokokSen, $bunga, $totalSen];
    }

    /**
     * Buat (id = 0) atau ubah (id > 0) tagihan MANUAL.
     * Input buat: jenis, nama_tagihan, pihak, nomor_telepon, keterangan, pokok, bunga_persen, tenggat_waktu, frekuensi,
     *             catat_kas (1 = uang benar-benar masuk [hutang] / keluar [piutang]; dicatat di Mutasi Kas Admin).
     *
     * @return string pesan hasil
     */
    public function simpan(int $adminId, array $in): string
    {
        $id = (int)($in['id'] ?? 0);

        return $this->denganTransaksi(function () use ($adminId, $in, $id): string {
            $isian = $this->bacaIsian($in);

            if ($id > 0) {
                return $this->ubah($id, $isian, $in);
            }

            $jenis = (string)($in['jenis'] ?? '');

            if (!in_array($jenis, self::JENIS, true)) {
                throw new Exception('Jenis tagihan tidak valid.');
            }

            [$pokokSen, $bunga, $totalSen] = $this->hitungNominal($in);

            // Pergerakan kas awal hanya untuk hutang (uang masuk) dan piutang (uang keluar).
            $catatKas = !empty($in['catat_kas']) && in_array($jenis, ['hutang', 'piutang'], true);

            if ($catatKas) {
                $this->kas->kunciKas();

                if ($jenis === 'piutang') {
                    $this->pastikanSaldoCukup($pokokSen);
                }
            }

            $tagihanId = $this->repo->buat($isian + [
                'pengguna_id' => $adminId > 0 ? $adminId : null,
                'sumber' => 'manual',
                'jenis' => $jenis,
                'total_nominal' => self::dariSen($totalSen),
                'sisa_nominal' => self::dariSen($totalSen),
                'bunga_persen' => $bunga,
                'status' => 'belum_lunas'
            ]);

            $pesan = ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Tagihan biaya'][$jenis] . ' berhasil dicatat.';

            if ($catatKas) {
                $masuk = $jenis === 'hutang';

                $pelunasanId = $this->repo->tambahPembayaran($tagihanId, 'awal', self::dariSen($pokokSen), date('Y-m-d'), null);
                $this->kas->tambah(
                    $adminId > 0 ? $adminId : null,
                    $pelunasanId,
                    self::dariSen($masuk ? $pokokSen : 0),
                    self::dariSen($masuk ? 0 : $pokokSen),
                    ($masuk ? 'Hutang diterima: ' : 'Piutang diberikan: ') . $isian['nama_tagihan']
                );

                $pesan .= $masuk
                    ? ' Uang masuk ' . self::rupiah($pokokSen) . ' dicatat di Mutasi Kas Admin.'
                    : ' Uang keluar ' . self::rupiah($pokokSen) . ' dicatat di Mutasi Kas Admin.';
            } elseif (in_array($jenis, ['hutang', 'piutang'], true)) {
                $pesan .= ' Tidak ada pergerakan kas yang dicatat.';
            }

            return $pesan;
        });
    }

    /** Ubah tagihan manual. Dipanggil dari simpan() di dalam transaksi. */
    private function ubah(int $id, array $isian, array $in): string
    {
        $t = $this->repo->cari($id, true);

        if (!$t) {
            throw new Exception('Tagihan tidak ditemukan.');
        }

        if ($t['sumber'] === 'paket') {
            throw new Exception('Tagihan langganan paket mengikuti data perusahaan (paket dan periode) dan tidak bisa diubah. Ubah paket atau periodenya di Data Pengguna.');
        }

        // Nominal terkunci bila sudah ada pembayaran / pergerakan kas awal.
        if (count($this->repo->pembayaran($id)) > 0) {
            $this->repo->perbaruiCatatan($id, $isian);

            return 'Catatan tagihan diperbarui. Nominal tidak bisa diubah karena sudah ada pembayaran atau pergerakan kas.';
        }

        [, $bunga, $totalSen] = $this->hitungNominal($in);

        $this->repo->perbarui($id, $isian + [
            'total_nominal' => self::dariSen($totalSen),
            'sisa_nominal' => self::dariSen($totalSen),
            'bunga_persen' => $bunga
        ]);

        return 'Tagihan diperbarui.';
    }

    /**
     * Catat pembayaran (hutang / biaya) atau penerimaan cicilan (piutang, termasuk langganan paket).
     * Input: tagihan_id, nominal, tanggal, keterangan. Selalu dicatat di Mutasi Kas Admin.
     *
     * @return string pesan hasil
     */
    public function bayar(int $adminId, array $in): string
    {
        return $this->denganTransaksi(function () use ($adminId, $in): string {
            $this->kas->kunciKas();

            $t = $this->repo->cari((int)($in['tagihan_id'] ?? 0), true);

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

            if (!$masuk) {
                $this->pastikanSaldoCukup($nominalSen);
            }

            $adminOrNull = $adminId > 0 ? $adminId : null;

            $pelunasanId = $this->repo->tambahPembayaran((int)$t['id'], 'bayar', self::dariSen($nominalSen), $tanggal, $keterangan);

            if ($t['sumber'] === 'paket') {
                $label = 'Terima pembayaran langganan: ' . $t['nama_tagihan'] . ($t['pihak'] ? ' (' . $t['pihak'] . ')' : '');
            } else {
                $label = ($masuk ? 'Terima cicilan piutang: ' : ($t['jenis'] === 'hutang' ? 'Bayar hutang: ' : 'Bayar tagihan: ')) . $t['nama_tagihan'];
            }

            $this->kas->tambah(
                $adminOrNull,
                $pelunasanId,
                self::dariSen($masuk ? $nominalSen : 0),
                self::dariSen($masuk ? 0 : $nominalSen),
                $label
            );

            $sisaBaru = $sisaSen - $nominalSen;
            $status = $sisaBaru <= 0 ? 'lunas' : 'sebagian';

            $this->repo->setSisa((int)$t['id'], self::dariSen($sisaBaru), $status);

            $pesan = ($masuk ? 'Penerimaan ' : 'Pembayaran ') . self::rupiah($nominalSen) . ' dicatat.';
            $pesan .= $masuk ? ' Uang masuk dicatat di Mutasi Kas Admin.' : ' Uang keluar dicatat di Mutasi Kas Admin.';
            $pesan .= $status === 'lunas' ? ' Tagihan LUNAS.' : ' Sisa ' . self::rupiah($sisaBaru) . '.';

            if ($status === 'lunas') {
                if ($t['sumber'] === 'paket') {
                    // Periode berikutnya dibuat dari data perusahaan saat ini (bukan salinan tagihan lama).
                    if (!empty($t['perusahaan_id'])) {
                        $baru = $this->sinkronkanPerusahaan((int)$t['perusahaan_id'], $adminOrNull);

                        if ($baru !== '') {
                            $pesan .= ' ' . $baru;
                        }
                    }
                } elseif ($t['frekuensi'] !== 'sekali') {
                    $pesan .= ' ' . $this->buatBerikutnya($t, $adminOrNull);
                }
            }

            return $pesan;
        });
    }

    /** Tagihan manual berulang lunas -> buat periode berikutnya. Mengembalikan kalimat untuk pesan hasil. */
    private function buatBerikutnya(array $t, ?int $adminId): string
    {
        $bulan = ['bulanan' => 1, 'enam_bulan' => 6, 'tahunan' => 12];

        if (isset($bulan[$t['frekuensi']])) {
            $tenggat = self::tambahBulan((string)$t['tenggat_waktu'], $bulan[$t['frekuensi']]);
        } else {
            $hari = ['harian' => 'P1D', 'mingguan' => 'P7D'];

            if (!isset($hari[$t['frekuensi']])) {
                return '';
            }

            $d = new DateTime((string)$t['tenggat_waktu']);
            $d->add(new \DateInterval($hari[$t['frekuensi']]));
            $tenggat = $d->format('Y-m-d');
        }

        $this->repo->buat([
            'pengguna_id' => $adminId,
            'sumber' => 'manual',
            'nama_tagihan' => $t['nama_tagihan'],
            'pihak' => $t['pihak'],
            'nomor_telepon' => $t['nomor_telepon'],
            'keterangan' => $t['keterangan'],
            'jenis' => $t['jenis'],
            'total_nominal' => $t['total_nominal'],
            'sisa_nominal' => $t['total_nominal'],
            'bunga_persen' => $t['bunga_persen'],
            'tenggat_waktu' => $tenggat,
            'status' => 'belum_lunas',
            'frekuensi' => $t['frekuensi']
        ]);

        return 'Tagihan periode berikutnya dibuat otomatis (tenggat ' . self::tglID($tenggat) . ').';
    }

    /**
     * Hapus tagihan manual. Hanya yang BELUM ada cicilan. Bila tagihan sempat menggerakkan kas saat dibuat (hutang diterima /
     * piutang diberikan), gerakan itu dibalik otomatis dengan mutasi lawan, supaya saldo kas kembali dan jejaknya tetap ada.
     * Tagihan langganan paket tidak bisa dihapus (mengikuti data perusahaan), kecuali perusahaannya sudah terhapus dan belum dibayar.
     */
    public function hapus(int $adminId, int $id): string
    {
        return $this->denganTransaksi(function () use ($adminId, $id): string {
            $this->kas->kunciKas();

            $t = $this->repo->cari($id, true);

            if (!$t) {
                throw new Exception('Tagihan tidak ditemukan.');
            }

            if ($t['sumber'] === 'paket' && !empty($t['perusahaan_id'])) {
                throw new Exception('Tagihan langganan paket mengikuti data perusahaan dan tidak bisa dihapus. Ia hilang sendiri bila paket perusahaan menjadi Free / Custom dan belum ada pembayaran.');
            }

            $pembayaran = $this->repo->pembayaran($id);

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

                $nominalSen = self::kesen($b['nominal']);
                $awalMasuk = $t['jenis'] === 'hutang';

                // Membalik hutang diterima = uang keluar lagi; membalik piutang diberikan = uang masuk lagi.
                if ($awalMasuk) {
                    $this->pastikanSaldoCukup($nominalSen);
                }

                $this->kas->tambah(
                    $adminId > 0 ? $adminId : null,
                    null,
                    self::dariSen($awalMasuk ? 0 : $nominalSen),
                    self::dariSen($awalMasuk ? $nominalSen : 0),
                    'Pembatalan ' . ($awalMasuk ? 'hutang' : 'piutang') . ': ' . $t['nama_tagihan']
                );

                $pesan .= ' Pergerakan kas awal dibalik (' . ($awalMasuk ? 'uang keluar ' : 'uang masuk ') . self::rupiah($nominalSen) . ').';
            }

            $this->repo->hapus($id);

            return $pesan;
        });
    }

    /* ================================================================
       LANGGANAN PAKET OTOMATIS
       ================================================================ */

    /**
     * Rancangan tagihan paket sebuah perusahaan untuk periode yang mulai $mulai (Y-m-d), dari data perusahaan.
     *
     * @param array $u dari kunciPerusahaan(): nama + no_telepon (pemilik), paket, periode_paket (perusahaan)
     */
    private function rancangPaket(array $u, string $mulai): array
    {
        $paket = PaketService::normalisasi($u['paket'] ?? null);
        $periode = PaketService::normalisasiPeriode($u['periode_paket'] ?? null);
        $akhir = self::tambahBulan($mulai, PaketService::bulanPeriode($periode));

        $tenggat = new DateTime($mulai);
        $tenggat->add(new \DateInterval('P' . self::TENGGANG_HARI . 'D'));

        $total = self::dariSen(PaketService::hargaPeriode($paket, $periode) * 100);
        $telepon = trim((string)($u['no_telepon'] ?? ''));

        return [
            'paket' => $paket,
            'periode_mulai' => $mulai,
            'periode_akhir' => $akhir,
            'nama_tagihan' => 'Langganan ' . PaketService::label($paket) . ' (' . PaketService::labelPeriode($periode) . ')',
            'keterangan' => self::potong(
                'Periode ' . self::tglID($mulai) . ' s.d. ' . self::tglID($akhir) . '. Dibuat otomatis dari data perusahaan (paket dan periode); tidak bisa diubah manual.',
                500
            ),
            'total_nominal' => $total,
            'sisa_nominal' => $total,
            'tenggat_waktu' => $tenggat->format('Y-m-d'),
            'frekuensi' => $periode,
            'pihak' => self::potong((string)$u['nama'], 255),
            'nomor_telepon' => ($telepon !== '' && preg_match('/^[0-9+\-\s()]{5,20}$/', $telepon)) ? $telepon : null
        ];
    }

    /** Apakah tagihan paket terbuka $t sudah beda dari rancangan $r (paket, periode, atau nominal). */
    private function perluDisesuaikan(array $t, array $r): bool
    {
        return (string)$t['paket'] !== $r['paket']
            || (string)$t['frekuensi'] !== $r['frekuensi']
            || self::kesen($t['total_nominal']) !== self::kesen($r['total_nominal']);
    }

    /**
     * Samakan tagihan langganan sebuah perusahaan dengan tabel perusahaan (paket + periode). Aman diulang.
     *
     *  - perusahaan beserta owner aktif dan berpaket berbayar, belum punya tagihan terbuka -> buat periode berikutnya
     *  - sudah punya tagihan terbuka tanpa pembayaran               -> sesuaikan bila paket / periode / nominal berubah
     *  - sudah ada pembayaran sebagian                              -> dibiarkan
     *  - tidak lagi berbayar (Free / Custom / tanpa owner aktif)    -> tagihan terbuka tanpa pembayaran dihapus
     *
     * @return string kalimat hasil ('' bila tidak ada yang berubah)
     */
    public function sinkronkanPerusahaan(int $perusahaanId, ?int $adminId = null): string
    {
        return $this->denganTransaksi(function () use ($perusahaanId, $adminId): string {
            $u = $this->repo->kunciPerusahaan($perusahaanId);

            if (!$u) {
                return '';
            }

            $terbuka = $this->repo->paketTerbuka($perusahaanId);
            $paket = PaketService::normalisasi($u['paket'] ?? null);
            $ditagih = $u['pemilik_id'] !== null && PaketService::ditagih($paket);

            if (!$ditagih) {
                $dihapus = 0;

                foreach ($terbuka as $t) {
                    if ((int)$t['n_pembayaran'] === 0) {
                        $this->repo->hapus((int)$t['id']);
                        $dihapus++;
                    }
                }

                return $dihapus > 0 ? 'Tagihan langganan ' . ($u['nama'] !== '' ? $u['nama'] : 'perusahaan #' . $perusahaanId) . ' dihapus karena paketnya tidak lagi berbayar.' : '';
            }

            if ($terbuka) {
                $utama = $terbuka[0];

                // Tagihan terbuka berlebih (tidak seharusnya ada) dan belum dibayar dibuang; yang pertama dipertahankan.
                foreach (array_slice($terbuka, 1) as $lebih) {
                    if ((int)$lebih['n_pembayaran'] === 0) {
                        $this->repo->hapus((int)$lebih['id']);
                    }
                }

                if ((int)$utama['n_pembayaran'] > 0) {
                    return '';
                }

                $mulai = $utama['periode_mulai'] ? (string)$utama['periode_mulai'] : date('Y-m-d');
                $rancang = $this->rancangPaket($u, $mulai);

                if ($this->perluDisesuaikan($utama, $rancang)) {
                    $this->repo->sesuaikanPaket((int)$utama['id'], $rancang);

                    return 'Tagihan langganan ' . ($u['nama'] !== '' ? $u['nama'] : 'perusahaan #' . $perusahaanId) . ' disesuaikan: ' . $rancang['nama_tagihan'] . ' ' . self::rupiah(self::kesen($rancang['total_nominal'])) . '.';
                }

                return '';
            }

            // Belum ada tagihan terbuka: buat periode berikutnya. Mulai dari akhir periode terakhir bila masih di depan
            // (sudah dibayar di muka); bila sudah lewat / belum pernah, mulai hari ini (tidak menagih bulan-bulan yang lalu).
            $akhir = $this->repo->akhirPeriodeTerakhir($perusahaanId);
            $hariIni = date('Y-m-d');
            $mulai = ($akhir !== null && $akhir > $hariIni) ? $akhir : $hariIni;
            $rancang = $this->rancangPaket($u, $mulai);

            $this->repo->buat($rancang + [
                'pengguna_id' => $adminId,
                'perusahaan_id' => (int)$u['id'],
                'sumber' => 'paket',
                'jenis' => 'piutang',
                'bunga_persen' => 0,
                'status' => 'belum_lunas'
            ]);

            return 'Tagihan langganan ' . ($u['nama'] !== '' ? $u['nama'] : 'perusahaan #' . $perusahaanId) . ' dibuat: ' . $rancang['nama_tagihan'] . ' ' . self::rupiah(self::kesen($rancang['total_nominal']))
                . ', tenggat ' . self::tglID($rancang['tenggat_waktu']) . '.';
        });
    }

    /**
     * Sinkronkan SEMUA perusahaan yang perlu (hanya yang benar-benar beda; perusahaan yang sudah sesuai tidak disentuh).
     *
     * @return int jumlah perusahaan yang diproses
     */
    public function sinkronSemua(): int
    {
        $perlu = [];

        foreach ($this->repo->perusahaanDenganTagihanTerbuka() as $r) {
            $paket = PaketService::normalisasi($r['paket'] ?? null);
            $ditagih = PaketService::ditagih($paket);
            $id = (int)$r['id'];

            if ($r['tagihan_id'] === null) {
                if ($ditagih) {
                    $perlu[$id] = true;
                }

                continue;
            }

            if ((int)$r['n_pembayaran'] > 0) {
                continue;
            }

            if (!$ditagih) {
                $perlu[$id] = true;

                continue;
            }

            $periode = PaketService::normalisasiPeriode($r['periode_paket'] ?? null);
            $total = PaketService::hargaPeriode($paket, $periode) * 100;

            if ((string)$r['t_paket'] !== $paket || (string)$r['t_frekuensi'] !== $periode || self::kesen($r['t_total']) !== $total) {
                $perlu[$id] = true;
            }
        }

        foreach ($this->repo->perusahaanTanpaPemilikDenganTagihanTerbuka() as $id) {
            $perlu[$id] = true;
        }

        foreach (array_keys($perlu) as $id) {
            try {
                $this->sinkronkanPerusahaan((int)$id);
            } catch (Throwable $e) {
                error_log('TagihanAdminService::sinkronkanPerusahaan(' . (int)$id . '): ' . $e->getMessage());
            }
        }

        return count($perlu);
    }

    /**
     * Angka kartu dashboard admin (jumlah + sisa piutang paket yang belum lunas). Menyinkronkan dulu supaya angkanya
     * tidak menunggu admin membuka halaman Tagihan; kegagalan sinkronisasi tidak menggagalkan dashboard.
     *
     * @return array{jumlah:int, sisa:float, lewat:int}
     */
    public function ringkasDashboard(): array
    {
        try {
            $this->sinkronSemua();
        } catch (Throwable $e) {
            error_log('TagihanAdminService::ringkasDashboard: ' . $e->getMessage());
        }

        $r = $this->repo->ringkasanDashboard();

        return ['jumlah' => (int)$r['jumlah'], 'sisa' => (float)$r['sisa'], 'lewat' => (int)$r['lewat']];
    }
}
