<?php

namespace App\Services\Toko;

use PDO;
use Exception;
use DateTimeImmutable;
use App\Repositories\Toko\TargetRepository;

/**
 * Aturan target penjualan toko (tabel target_penjualan + item_target): validasi isian, progres dari penjualan nyata, dan status
 * berjalan / tercapai / gagal. Sasaran target = nol atau lebih produk / kategori / bahan baku (item_target); nol = seluruh toko. Izin siapa yang boleh mengubah diperiksa pemanggil (TargetController), bukan di sini.
 *
 * Status:
 *   berjalan : belum semua sasaran terpenuhi dan tenggat belum lewat
 *   tercapai : semua sasaran yang diisi (transaksi dan / atau nominal) terpenuhi; sekali tercapai tidak turun lagi
 *   gagal    : tenggat sudah lewat dan sasaran belum terpenuhi
 * Status tidak dihitung di database; sinkronkan() menghitungnya setiap kali target ditampilkan atau diubah, memakai
 * tanggal server MySQL (CURDATE()), sama dengan semua angka dashboard. Progres yang tampil SELALU dihitung langsung
 * dari penjualan, bukan dari kolom status.
 *
 * Satu sasaran bernilai 0 berarti "tidak dipakai"; minimal satu sasaran harus lebih dari 0.
 */
class TargetService
{
    /** Batas target berstatus 'berjalan' per toko (mencegah daftar membengkak). */
    public const MAKS_BERJALAN = 20;
    /** Rentang periode terpanjang (hari). */
    public const MAKS_HARI = 400;
    /** decimal(15,2): 13 digit di depan koma. */
    private const MAKS_NOMINAL = 9999999999999.0;
    private const MAKS_TRANSAKSI = 10000000;

    private PDO $pdo;
    private TargetRepository $target;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->target = new TargetRepository($pdo);
    }

    /** Apakah tabel target_penjualan dan item_target sudah ada (migrasi normalisasi). */
    public function skemaSiap(): bool
    {
        return $this->target->skemaSiap();
    }

    public function hariIniDb(): string
    {
        return $this->target->hariIniDb();
    }

    /**
     * Teks ringkas sasaran: "Produk: A, B | Kategori: C | Bahan baku: D". Paling banyak 3 nama per jenis, sisanya "+N lagi".
     *
     * @param array<int, array{jenis:string, id:int, nama:string}> $sasaran
     */
    public static function labelSasaran(array $sasaran): string
    {
        $judul = ['produk' => 'Produk', 'kategori' => 'Kategori', 'bahan_baku' => 'Bahan baku'];
        $per = [];

        foreach ($sasaran as $s) {
            $per[$s['jenis']][] = (string)($s['nama'] ?? '-');
        }

        $bagian = [];

        foreach ($judul as $jenis => $nama) {
            if (empty($per[$jenis])) {
                continue;
            }

            $tampil = array_slice($per[$jenis], 0, 3);
            $sisa = count($per[$jenis]) - count($tampil);
            $bagian[] = $nama . ': ' . implode(', ', $tampil) . ($sisa > 0 ? ' +' . $sisa . ' lagi' : '');
        }

        return implode(' | ', $bagian);
    }

    /**
     * Lengkapi satu baris target dengan progres dan turunannya.
     *
     * Tambahan kunci: nominal_capai, transaksi_capai, persen_nominal / persen_transaksi (null bila sasarannya tidak dipakai),
     * persen (sasaran yang paling tertinggal, tanpa batas atas), persen_tampil (0..100; 100 hanya bila semua sasaran terpenuhi),
     * terpenuhi (semua sasaran terpenuhi sekarang), sisa_nominal, sisa_transaksi, sisa_hari (negatif = sudah lewat),
     * hari_ke / total_hari, cakupan ('toko'|'sasaran') dan cakupan_label.
     */
    public function hitung(array $t, string $hariIni): array
    {
        $sasaranTarget = $t['sasaran'] ?? [];
        $p = $this->target->progres((int)$t['toko_id'], $sasaranTarget, (string)$t['tanggal_mulai'], (string)$t['tanggal_selesai']);

        $sasaranNominal = (float)$t['target_nominal'];
        $sasaranTransaksi = (int)$t['target_transaksi'];
        $persenNominal = $sasaranNominal > 0 ? $p['nominal'] / $sasaranNominal * 100 : null;
        $persenTransaksi = $sasaranTransaksi > 0 ? $p['transaksi'] / $sasaranTransaksi * 100 : null;

        $dipakai = array_values(array_filter([$persenNominal, $persenTransaksi], static fn ($v): bool => $v !== null));
        $persen = $dipakai ? min($dipakai) : 0.0;
        $terpenuhi = $dipakai !== [] && $persen >= 100;
        $tercapai = ($t['status'] ?? '') === 'tercapai' || $terpenuhi;

        $hari = new DateTimeImmutable($hariIni);
        $mulai = new DateTimeImmutable((string)$t['tanggal_mulai']);
        $selesai = new DateTimeImmutable((string)$t['tanggal_selesai']);
        $totalHari = (int)$mulai->diff($selesai)->days + 1;
        $hariKe = (int)$mulai->diff($hari)->format('%r%a') + 1;

        if (!$sasaranTarget) {
            $cakupan = 'toko';
            $label = 'Seluruh penjualan toko ini';
        } else {
            $cakupan = 'sasaran';
            $label = self::labelSasaran($sasaranTarget);
        }

        return $t + [
            'nominal_capai' => $p['nominal'],
            'transaksi_capai' => $p['transaksi'],
            'persen_nominal' => $persenNominal,
            'persen_transaksi' => $persenTransaksi,
            'persen' => $persen,
            'persen_tampil' => $tercapai ? 100 : max(0, min(99, (int)floor($persen))),
            'terpenuhi' => $terpenuhi,
            'sisa_nominal' => max(0.0, $sasaranNominal - $p['nominal']),
            'sisa_transaksi' => max(0, $sasaranTransaksi - $p['transaksi']),
            'sisa_hari' => (int)$hari->diff($selesai)->format('%r%a'),
            'hari_ke' => max(0, min($totalHari, $hariKe)),
            'total_hari' => $totalHari,
            'cakupan' => $cakupan,
            'cakupan_label' => $label,
            // Baris yang berasal dari target global halaman Perusahaan (hanya diubah / dihapus dari sana).
            'dari_pusat' => !empty($t['kode_global'])
        ];
    }

    /**
     * Hitung ulang status semua target 'berjalan' milik toko: terpenuhi -> 'tercapai'; tenggat lewat dan belum
     * terpenuhi -> 'gagal'. Tanpa migrasi: tidak melakukan apa pun.
     */
    public function sinkronkan(int $tokoId): void
    {
        if (!$this->target->skemaSiap()) {
            return;
        }

        $hariIni = $this->target->hariIniDb();

        foreach ($this->target->berjalan($tokoId) as $t) {
            $h = $this->hitung($t, $hariIni);

            if ($h['terpenuhi']) {
                $this->target->setStatus((int)$t['id'], $tokoId, 'tercapai');
            } elseif ((string)$t['tanggal_selesai'] < $hariIni) {
                $this->target->setStatus((int)$t['id'], $tokoId, 'gagal');
            }
        }
    }

    /**
     * Semua target toko (status sudah disinkronkan) dengan progresnya, untuk halaman Pengaturan Toko.
     *
     * @return array<int, array>
     */
    public function daftar(int $tokoId): array
    {
        if (!$this->target->skemaSiap()) {
            return [];
        }

        $this->sinkronkan($tokoId);
        $hariIni = $this->target->hariIniDb();
        $hasil = [];

        foreach ($this->target->daftar($tokoId) as $t) {
            $hasil[] = $this->hitung($t, $hariIni);
        }

        return $hasil;
    }

    /**
     * Target yang periodenya mencakup hari ini (dengan progres): seluruh toko lebih dulu, lalu yang tenggatnya terdekat.
     *
     * @return array<int, array>
     */
    public function aktifHariIni(int $tokoId): array
    {
        if (!$this->target->skemaSiap()) {
            return [];
        }

        $this->sinkronkan($tokoId);
        $hariIni = $this->target->hariIniDb();
        $hasil = [];

        foreach ($this->target->aktifPada($tokoId, $hariIni) as $t) {
            $hasil[] = $this->hitung($t, $hariIni);
        }

        return $hasil;
    }

    /** Satu target utama yang ditampilkan di pita bilah atas / kartu cabang (null bila tidak ada yang berlaku hari ini). */
    public function utama(int $tokoId): ?array
    {
        $aktif = $this->aktifHariIni($tokoId);

        return $aktif[0] ?? null;
    }

    /**
     * Target utama banyak toko sekaligus (kartu Daftar Cabang).
     *
     * @param int[] $tokoIds
     * @return array<int, array|null> kunci = toko_id
     */
    public function utamaBanyak(array $tokoIds): array
    {
        $hasil = [];

        foreach ($tokoIds as $id) {
            $hasil[(int)$id] = $this->utama((int)$id);
        }

        return $hasil;
    }

    /** Pilihan kategori, produk, dan bahan baku toko untuk formulir. @return array{kategori: array, produk: array, bahan_baku: array} */
    public function opsiFormulir(int $tokoId): array
    {
        return [
            'kategori' => $this->target->kategoriToko($tokoId),
            'produk' => $this->target->produkToko($tokoId),
            'bahan_baku' => $this->target->bahanToko($tokoId)
        ];
    }

    /**
     * Simpan target baru ($id null) atau ubah target milik toko.
     *
     * @param array $in isi $_POST: nama_target, cakupan (toko|sasaran), sasaran[] (teks "jenis:id", mis. "produk:12"),
     *                  tanggal_mulai, tanggal_selesai, target_transaksi, target_nominal
     * @return int id target
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    public function simpan(int $tokoId, array $in, ?int $id = null): int
    {
        if (!$this->target->skemaSiap()) {
            throw new Exception('Tabel target belum ada. Jalankan migrasi normalisasi 02-12-2026 dan migrasi lanjutan 03-12-2026 dulu.');
        }

        [$nama, $mulai, $selesai, $transaksi, $nominalTeks] = $this->bacaIsian($in);
        $sasaran = $this->sasaranDariIsian($tokoId, $in);

        if ($id === null && $this->target->jumlahBerjalan($tokoId) >= self::MAKS_BERJALAN) {
            throw new Exception('Target yang sedang berjalan sudah ' . self::MAKS_BERJALAN . '. Hapus atau selesaikan beberapa dulu.');
        }

        $this->denganTransaksi(function () use (&$id, $tokoId, $nama, $mulai, $selesai, $transaksi, $nominalTeks, $sasaran): void {
            if ($id === null) {
                $id = $this->target->tambah($tokoId, $nama, $mulai, $selesai, $transaksi, $nominalTeks, $sasaran);

                return;
            }

            $ada = $this->target->cari($id, $tokoId);

            if ($ada === null) {
                throw new Exception('Target tidak ditemukan.');
            }

            // Target multi cabang diubah dari halaman Perusahaan & Target Pusat supaya semua cabangnya tetap sama.
            if (!empty($ada['kode_global'])) {
                throw new Exception('Ini target multi cabang. Ubah lewat halaman Perusahaan & Target Pusat.');
            }

            $this->target->perbarui($id, $tokoId, $nama, $mulai, $selesai, $transaksi, $nominalTeks, $sasaran);
        });

        $this->sinkronkan($tokoId);

        return (int)$id;
    }

    /**
     * Baca dan periksa isian umum target (nama, periode, sasaran) dari $in.
     *
     * @return array{0: string, 1: string, 2: string, 3: int, 4: string} nama, mulai, selesai, target transaksi, target nominal (teks desimal)
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    private function bacaIsian(array $in): array
    {
        $nama = trim((string)($in['nama_target'] ?? ''));

        if ($nama === '') {
            throw new Exception('Nama target wajib diisi.');
        }

        if (mb_strlen($nama) > 255) {
            throw new Exception('Nama target paling panjang 255 karakter.');
        }

        $mulai = $this->tanggal((string)($in['tanggal_mulai'] ?? ''), 'Tanggal mulai');
        $selesai = $this->tanggal((string)($in['tanggal_selesai'] ?? ''), 'Tanggal selesai');

        if ($selesai < $mulai) {
            throw new Exception('Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        }

        $lama = (new DateTimeImmutable($mulai))->diff(new DateTimeImmutable($selesai))->days + 1;

        if ($lama > self::MAKS_HARI) {
            throw new Exception('Periode target paling lama ' . self::MAKS_HARI . ' hari.');
        }

        $nominal = $this->nominal((string)($in['target_nominal'] ?? ''));
        $transaksi = $this->bilangan((string)($in['target_transaksi'] ?? ''));

        if ($nominal <= 0 && $transaksi <= 0) {
            throw new Exception('Isi target nominal dan / atau target jumlah transaksi (minimal salah satunya lebih dari 0).');
        }

        return [$nama, $mulai, $selesai, $transaksi, number_format($nominal, 2, '.', '')];
    }

    // -----------------------------------------------------------------------------------------------------------------
    // TARGET MULTI CABANG: satu target yang sama diberlakukan ke cabang-cabang YANG DIPILIH (03-12-2026; sebelumnya selalu semua
    // cabang). Sasarannya (produk / kategori / bahan baku) dipilih berdasarkan NAMA, karena id-nya berbeda di tiap cabang: untuk
    // setiap cabang terpilih, nama itu dicari di cabang tersebut. Cabang yang tidak punya salah satu nama dilewati untuk sasaran itu;
    // bila SEMUA sasaran sebuah cabang tidak ditemukan, cabang itu tidak dibuatkan target (supaya tidak berubah menjadi "seluruh
    // toko" tanpa disadari). Dikelola dari halaman Perusahaan & Target Pusat; pemanggil memastikan $tokoIds adalah toko perusahaan pelaku.
    // -----------------------------------------------------------------------------------------------------------------

    public function skemaGlobalSiap(): bool
    {
        return $this->target->skemaGlobalSiap();
    }

    /** Gabungan nama sasaran dari toko-toko untuk formulir multi cabang. @param int[] $tokoIds @return array{produk: string[], kategori: string[], bahan_baku: string[]} */
    public function opsiGlobal(array $tokoIds): array
    {
        return $this->target->namaSasaranGabungan($tokoIds);
    }

    /**
     * Daftar target multi cabang perusahaan: satu elemen per target, berisi ringkasan, sasaran, dan progres tiap cabang.
     *
     * @param int[] $tokoIds semua toko perusahaan
     * @return array<int, array{kode:string, nama_target:string, tanggal_mulai:string, tanggal_selesai:string, target_transaksi:int,
     *         target_nominal:float, jumlah_toko:int, tercapai:int, gagal:int, berjalan:int, status:string, sasaran:array, cakupan_label:string,
     *         toko_ids:int[], cabang:array}>
     */
    public function daftarGlobal(array $tokoIds): array
    {
        if (!$this->target->skemaGlobalSiap() || !$tokoIds) {
            return [];
        }

        foreach ($tokoIds as $tokoId) {
            $this->sinkronkan((int)$tokoId);
        }

        $hariIni = $this->target->hariIniDb();
        $kelompok = [];

        foreach ($this->target->daftarGlobal($tokoIds) as $baris) {
            $kode = (string)$baris['kode_global'];
            $h = $this->hitung($baris, $hariIni);

            if (!isset($kelompok[$kode])) {
                $kelompok[$kode] = [
                    'kode' => $kode,
                    'nama_target' => (string)$baris['nama_target'],
                    'tanggal_mulai' => (string)$baris['tanggal_mulai'],
                    'tanggal_selesai' => (string)$baris['tanggal_selesai'],
                    'target_transaksi' => (int)$baris['target_transaksi'],
                    'target_nominal' => (float)$baris['target_nominal'],
                    'jumlah_toko' => 0, 'tercapai' => 0, 'gagal' => 0, 'berjalan' => 0,
                    'status' => 'berjalan',
                    'sasaran' => [],
                    'cakupan_label' => 'Seluruh penjualan toko',
                    'toko_ids' => [],
                    'cabang' => []
                ];
            }

            // Sasaran ditampilkan sebagai gabungan NAMA dari semua cabang (tanpa duplikat).
            foreach ($baris['sasaran'] as $s) {
                $kunci = $s['jenis'] . ':' . mb_strtolower($s['nama']);
                $kelompok[$kode]['sasaran'][$kunci] = ['jenis' => $s['jenis'], 'nama' => $s['nama']];
            }

            $kelompok[$kode]['jumlah_toko']++;
            $kelompok[$kode][(string)$baris['status']] = ($kelompok[$kode][(string)$baris['status']] ?? 0) + 1;
            $kelompok[$kode]['toko_ids'][] = (int)$baris['toko_id'];
            $kelompok[$kode]['cabang'][] = [
                'toko_id' => (int)$baris['toko_id'],
                'nama_toko' => (string)$baris['nama_toko'],
                'status' => (string)$baris['status'],
                'persen_tampil' => (int)$h['persen_tampil'],
                'nominal_capai' => (float)$h['nominal_capai'],
                'transaksi_capai' => (int)$h['transaksi_capai']
            ];
        }

        foreach ($kelompok as &$k) {
            $k['status'] = $k['berjalan'] > 0 ? 'berjalan' : ($k['gagal'] > 0 ? 'gagal' : 'tercapai');
            $k['sasaran'] = array_values($k['sasaran']);

            if ($k['sasaran']) {
                $k['cakupan_label'] = self::labelSasaran($k['sasaran']);
            }
        }
        unset($k);

        return array_values($kelompok);
    }

    /**
     * Simpan target multi cabang baru ($kode null) atau ubah yang ada.
     *
     * @param int[] $tokoSemua  semua toko perusahaan (batas pilihan yang sah)
     * @param array $in nama_target, tanggal_mulai, tanggal_selesai, target_transaksi, target_nominal, toko_terpilih[] (id toko),
     *                  sasaran_nama[] (teks "jenis:Nama", mis. "produk:Kopi Susu"; kosong = seluruh toko)
     * @return array{kode:string, dilewati:string[]} kode target dan catatan cabang / sasaran yang dilewati
     * @throws Exception pesan siap tampil bila isian tidak sah
     */
    public function simpanGlobal(array $tokoSemua, array $in, ?string $kode = null): array
    {
        if (!$this->target->skemaGlobalSiap()) {
            throw new Exception('Fitur target multi cabang belum siap. Jalankan migrasi normalisasi 02-12-2026 dan migrasi lanjutan 03-12-2026 dulu.');
        }

        $tokoSemua = array_values(array_unique(array_map('intval', $tokoSemua)));

        if (!$tokoSemua) {
            throw new Exception('Belum ada cabang yang dapat diberi target.');
        }

        [$nama, $mulai, $selesai, $transaksi, $nominalTeks] = $this->bacaIsian($in);

        $dipilih = array_values(array_unique(array_filter(
            array_map('intval', (array)($in['toko_terpilih'] ?? [])),
            static fn (int $id): bool => $id > 0
        )));

        foreach ($dipilih as $id) {
            if (!in_array($id, $tokoSemua, true)) {
                throw new Exception('Ada cabang terpilih yang bukan milik perusahaan Anda.');
            }
        }

        if (!$dipilih) {
            throw new Exception('Pilih minimal satu cabang tempat target ini berlaku.');
        }

        $namaSasaran = $this->namaSasaranDariIsian($in);
        $dilewati = [];

        if ($kode !== null && (!preg_match('/^[0-9a-f]{32}$/', $kode) || !$this->target->barisGlobal($kode, $tokoSemua))) {
            throw new Exception('Target multi cabang tidak ditemukan.');
        }

        $sasaranPerToko = [];

        foreach ($dipilih as $tokoId) {
            $sasaran = [];

            foreach ($namaSasaran as [$jenis, $nm]) {
                $id = $this->target->idSasaranByNama($jenis, $nm, $tokoId);

                if ($id !== null) {
                    $sasaran[] = [$jenis, $id];
                }
            }

            if ($namaSasaran && !$sasaran) {
                $dilewati[] = $this->namaToko($tokoId) . ': tidak punya satu pun sasaran yang dipilih, dilewati';

                continue;
            }

            if ($namaSasaran && count($sasaran) < count($namaSasaran)) {
                $dilewati[] = $this->namaToko($tokoId) . ': sebagian sasaran tidak ada di cabang ini';
            }

            $sasaranPerToko[$tokoId] = $sasaran;
        }

        if (!$sasaranPerToko) {
            throw new Exception('Tidak ada cabang terpilih yang memiliki sasaran yang dipilih. ' . implode('; ', $dilewati));
        }

        if ($kode === null) {
            foreach (array_keys($sasaranPerToko) as $tokoId) {
                if ($this->target->jumlahBerjalan($tokoId) >= self::MAKS_BERJALAN) {
                    throw new Exception($this->namaToko($tokoId) . ' sudah punya ' . self::MAKS_BERJALAN . ' target berjalan. Hapus atau selesaikan beberapa dulu.');
                }
            }

            $kode = TargetRepository::kodeGlobalBaru();
        }

        $kodeAkhir = $kode;

        $this->denganTransaksi(function () use ($kodeAkhir, $tokoSemua, $sasaranPerToko, $nama, $mulai, $selesai, $transaksi, $nominalTeks): void {
            // Cabang yang tidak dipilih lagi dilepas dari target ini; yang dipilih diperbarui atau dibuatkan barisnya.
            $this->target->lepasGlobalDariToko($kodeAkhir, array_values(array_diff($tokoSemua, array_keys($sasaranPerToko))));
            $ada = $this->target->barisGlobal($kodeAkhir, array_keys($sasaranPerToko));
            $adaPerToko = [];

            foreach ($ada as $b) {
                $adaPerToko[(int)$b['toko_id']] = (int)$b['id'];
            }

            $this->target->perbaruiGlobal($kodeAkhir, array_keys($adaPerToko), $nama, $mulai, $selesai, $transaksi, $nominalTeks);

            foreach ($sasaranPerToko as $tokoId => $sasaran) {
                if (isset($adaPerToko[$tokoId])) {
                    $this->target->gantiSasaran($adaPerToko[$tokoId], $sasaran);
                } else {
                    $this->target->tambah($tokoId, $nama, $mulai, $selesai, $transaksi, $nominalTeks, $sasaran, $kodeAkhir);
                }
            }
        });

        foreach (array_keys($sasaranPerToko) as $tokoId) {
            $this->sinkronkan($tokoId);
        }

        return ['kode' => $kodeAkhir, 'dilewati' => $dilewati];
    }

    /**
     * Hapus target multi cabang dari semua cabangnya.
     *
     * @param int[] $tokoIds semua toko perusahaan
     * @throws Exception bila kodenya tidak sah / bukan milik perusahaan itu
     */
    public function hapusGlobal(array $tokoIds, string $kode): void
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $kode) || $this->target->hapusGlobal($kode, $tokoIds) === 0) {
            throw new Exception('Target multi cabang tidak ditemukan.');
        }
    }

    /**
     * Cabang baru: salin target multi cabang yang masih berjalan, tanpa sasaran tertentu, dan yang berlaku di SEMUA cabang lain
     * perusahaannya, supaya daftar target semua cabang tetap sama. Target bersasaran / hanya untuk sebagian cabang tidak disalin
     * (pilih ulang cabangnya di Perusahaan & Target Pusat). Tanpa target multi cabang: tidak melakukan apa pun.
     */
    public function terapkanGlobalKeToko(int $perusahaanId, int $tokoId): void
    {
        if (!$this->target->skemaGlobalSiap()) {
            return;
        }

        $stmt = $this->pdo->prepare('SELECT id FROM toko WHERE perusahaan_id = ? AND id <> ?');
        $stmt->execute([$perusahaanId, $tokoId]);
        $lain = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        foreach ($this->target->wakilGlobalBerjalan($lain) as $t) {
            if ($this->target->adaGlobalDiToko((string)$t['kode_global'], $tokoId)
                || $this->target->jumlahBerjalan($tokoId) >= self::MAKS_BERJALAN) {
                continue;
            }

            $this->target->tambah(
                $tokoId,
                (string)$t['nama_target'],
                (string)$t['tanggal_mulai'],
                (string)$t['tanggal_selesai'],
                (int)$t['target_transaksi'],
                number_format((float)$t['target_nominal'], 2, '.', ''),
                [],
                (string)$t['kode_global']
            );
        }

        $this->sinkronkan($tokoId);
    }

    private function namaToko(int $tokoId): string
    {
        $stmt = $this->pdo->prepare('SELECT nama_toko FROM toko WHERE id = ?');
        $stmt->execute([$tokoId]);

        return (string)($stmt->fetchColumn() ?: 'Cabang #' . $tokoId);
    }

    /** Jalankan $kerja dalam transaksi database (memakai yang sudah ada bila pemanggil sudah membukanya). */
    private function denganTransaksi(callable $kerja): void
    {
        $sendiri = !$this->pdo->inTransaction();

        if ($sendiri) {
            $this->pdo->beginTransaction();
        }

        try {
            $kerja();

            if ($sendiri) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($sendiri && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /** @throws Exception bila target tidak ada / bukan milik toko */
    public function hapus(int $id, int $tokoId): void
    {
        $ada = $this->target->cari($id, $tokoId);

        if ($ada !== null && !empty($ada['kode_global'])) {
            throw new Exception('Ini target multi cabang. Hapus lewat halaman Perusahaan & Target Pusat.');
        }

        if ($this->target->hapus($id, $tokoId) === 0) {
            throw new Exception('Target tidak ditemukan.');
        }
    }

    /** Batas jumlah sasaran per target (mencegah query dan tampilan membengkak). */
    public const MAKS_SASARAN = 30;

    /**
     * Sasaran target satu toko dari isian formulir: cakupan 'toko' = tanpa sasaran; cakupan 'sasaran' = daftar "jenis:id" pada
     * sasaran[]. Semua sasaran harus milik toko.
     *
     * @return array<int, array{0:string, 1:int}> pasangan [jenis, id]
     * @throws Exception
     */
    private function sasaranDariIsian(int $tokoId, array $in): array
    {
        $cakupan = (string)($in['cakupan'] ?? 'toko');

        if ($cakupan === 'toko') {
            return [];
        }

        if ($cakupan !== 'sasaran') {
            throw new Exception('Cakupan target tidak valid.');
        }

        $sasaran = [];

        foreach ((array)($in['sasaran'] ?? []) as $mentah) {
            if (!is_string($mentah) || !preg_match('/^(produk|kategori|bahan_baku):(\d{1,10})$/', $mentah, $m)) {
                continue;
            }

            $sasaran[$m[1] . ':' . (int)$m[2]] = [$m[1], (int)$m[2]];
        }

        if (!$sasaran) {
            throw new Exception('Pilih minimal satu produk, kategori, atau bahan baku untuk target ini, atau pilih "Seluruh penjualan toko".');
        }

        if (count($sasaran) > self::MAKS_SASARAN) {
            throw new Exception('Sasaran target paling banyak ' . self::MAKS_SASARAN . '.');
        }

        foreach ($sasaran as [$jenis, $id]) {
            if (!$this->target->sasaranMilikToko($jenis, $id, $tokoId)) {
                throw new Exception('Ada sasaran target yang bukan milik toko ini.');
            }
        }

        return array_values($sasaran);
    }

    /**
     * Sasaran target multi cabang dari isian: daftar "jenis:Nama" pada sasaran_nama[] (kosong = seluruh toko).
     *
     * @return array<int, array{0:string, 1:string}> pasangan [jenis, nama]
     * @throws Exception
     */
    private function namaSasaranDariIsian(array $in): array
    {
        $hasil = [];

        foreach ((array)($in['sasaran_nama'] ?? []) as $mentah) {
            if (!is_string($mentah) || !preg_match('/^(produk|kategori|bahan_baku):(.{1,255})$/su', $mentah, $m)) {
                continue;
            }

            $nama = trim($m[2]);

            if ($nama !== '') {
                $hasil[$m[1] . ':' . mb_strtolower($nama)] = [$m[1], $nama];
            }
        }

        if (count($hasil) > self::MAKS_SASARAN) {
            throw new Exception('Sasaran target paling banyak ' . self::MAKS_SASARAN . '.');
        }

        return array_values($hasil);
    }

    /** @throws Exception bila bukan tanggal Y-m-d yang nyata */
    private function tanggal(string $nilai, string $nama): string
    {
        $nilai = trim($nilai);

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new Exception($nama . ' tidak valid.');
        }

        return $nilai;
    }

    /**
     * Nominal rupiah dari isian: "1750000", "1.750.000", "1750000,50". Hasil 0..MAKS_NOMINAL, kosong = 0.
     *
     * @throws Exception
     */
    private function nominal(string $mentah): float
    {
        $v = preg_replace('/[^0-9.,]/', '', trim($mentah));

        if ($v === '' || $v === null) {
            return 0.0;
        }

        if (strpos($v, ',') !== false) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (substr_count($v, '.') > 1 || preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v);
        }

        if (!is_numeric($v)) {
            throw new Exception('Target nominal harus berupa angka.');
        }

        $angka = round((float)$v, 2);

        if ($angka < 0 || $angka > self::MAKS_NOMINAL) {
            throw new Exception('Target nominal di luar batas yang diizinkan.');
        }

        return $angka;
    }

    /** @throws Exception */
    private function bilangan(string $mentah): int
    {
        $v = preg_replace('/[^0-9]/', '', trim($mentah));

        if ($v === '' || $v === null) {
            return 0;
        }

        if (strlen($v) > 8 || (int)$v > self::MAKS_TRANSAKSI) {
            throw new Exception('Target jumlah transaksi paling banyak ' . number_format(self::MAKS_TRANSAKSI, 0, ',', '.') . '.');
        }

        return (int)$v;
    }
}
