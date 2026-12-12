<?php

namespace App\Services\Bantuan;

use DateTime;
use PDO;
use Throwable;
use App\Services\Akses\PaketService;

/**
 * Mesin analisis data RIFA: SEMUA query hanya-baca, dibatasi pada SATU toko ($tokoId), memakai parameter terikat, dan
 * dipilih oleh niat (bukan dibuat dari kalimat pengguna).
 *
 * Bentuk hasil satu analisis (array):
 *   judul   string            judul kartu jawaban
 *   ringkas string            kalimat inti (boleh memakai **tebal**)
 *   poin    array             tiap elemen ['t' => teks, 'k' => 'baik'|'perhatian'|'buruk'|'info']
 *   tabel   ?array            ['kolom' => [...], 'baris' => [[...]], 'rata' => ['l'|'r'...]]
 *   grafik  ?array            ['judul' => ..., 'label' => [...], 'nilai' => [...], 'satuan' => 'rp'|'n'|'mnt']
 *   saran   string[]          pertanyaan lanjutan yang disarankan (tombol)
 *   tautan  string[]          berkas halaman katalog terkait (mis. 'tagihan.php')
 *
 * Catatan data: tidak ada harga beli di skema, jadi LABA tidak dapat dihitung; yang dianalisis adalah omzet (nilai
 * penjualan). "Penjualan" = transaksi lunas (tidak termasuk pesanan batal) + pesanan yang dihutangkan (piutang Kasir).
 */
class RifaAnalisis
{
    private PDO $pdo;
    private int $toko;
    private bool $riwayat;
    private DateTime $sekarang;

    public function __construct(PDO $pdo, int $tokoId, bool $bolehRiwayat)
    {
        $this->pdo = $pdo;
        $this->toko = $tokoId;
        $this->riwayat = $bolehRiwayat;
        $this->sekarang = new DateTime('now');
    }

    /* ================================================================
       UTIL
       ================================================================ */

    public static function rp($n): string
    {
        return 'Rp ' . number_format((float)$n, 0, ',', '.');
    }

    private static function angka($n, int $desimal = 0): string
    {
        return number_format((float)$n, $desimal, ',', '.');
    }

    private static function akhir(string $tanggal): string
    {
        return date('Y-m-d', strtotime($tanggal . ' +1 day'));
    }

    private function semua(string $sql, array $param = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($param);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function satu(string $sql, array $param = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($param);
        $b = $stmt->fetch(PDO::FETCH_ASSOC);

        return $b ?: [];
    }

    /** Perubahan relatif: ['teks' => '+12%', 'k' => 'baik'|'buruk'|'info'] */
    private static function ubah(float $kini, float $lalu): array
    {
        if ($lalu <= 0) {
            return ['teks' => $kini > 0 ? 'baru ada penjualan' : 'tidak ada data pembanding', 'k' => $kini > 0 ? 'baik' : 'info', 'persen' => null];
        }

        $p = (($kini - $lalu) / $lalu) * 100;

        return [
            'teks' => ($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%',
            'k' => $p >= 5 ? 'baik' : ($p <= -5 ? 'buruk' : 'info'),
            'persen' => $p
        ];
    }

    private static function hasil(string $judul, string $ringkas, array $poin = [], array $ekstra = []): array
    {
        return array_merge([
            'judul' => $judul,
            'ringkas' => $ringkas,
            'poin' => $poin,
            'tabel' => null,
            'grafik' => null,
            'saran' => [],
            'tautan' => []
        ], $ekstra);
    }

    private static function p(string $t, string $k = 'info'): array
    {
        return ['t' => $t, 'k' => $k];
    }

    /** Periode yang boleh dipakai: tanpa halaman riwayat (di bawah Premium) hanya HARI INI. @return array{0:array,1:?string} */
    private function batasi(array $p): array
    {
        if ($this->riwayat || ($p['dari'] === date('Y-m-d') && $p['sampai'] === date('Y-m-d'))) {
            return [$p, null];
        }

        $hari = RifaPemahaman::bangunPeriode('hari_ini', new DateTime(date('Y-m-d')), true);

        return [$hari, 'Analisis periode yang lebih panjang memakai data riwayat dan tersedia mulai paket Premium. Yang ditampilkan: hari ini.'];
    }

    /* ================================================================
       PENJUALAN
       ================================================================ */

    /** @return array{lunas_n:int, lunas:float, hutang_n:int, hutang:float, total:float, n:int} */
    private function penjualan(string $dari, string $sampai): array
    {
        $akhir = self::akhir($sampai);

        $l = $this->satu(
            "SELECT COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS total
             FROM transaksi t
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :akhir
               AND p.status_pesanan <> 'batal'",
            [':toko' => $this->toko, ':dari' => $dari, ':akhir' => $akhir]
        );

        $h = ['n' => 0, 'total' => 0];

        try {
            $h = $this->satu(
                "SELECT COUNT(*) AS n, COALESCE(SUM(tg.total_nominal), 0) AS total
                 FROM tagihan tg
                 JOIN pemesanan p ON p.id = tg.pemesanan_id
                 WHERE tg.toko_id = :toko AND tg.jenis = 'piutang' AND p.status_pesanan <> 'batal'
                   AND p.tanggal >= :dari AND p.tanggal < :akhir",
                [':toko' => $this->toko, ':dari' => $dari, ':akhir' => $akhir]
            ) ?: $h;
        } catch (Throwable $e) {
            // Migrasi tagihan belum dijalankan: tidak ada penjualan berhutang yang bisa dihitung.
        }

        return [
            'lunas_n' => (int)($l['n'] ?? 0),
            'lunas' => (float)($l['total'] ?? 0),
            'hutang_n' => (int)($h['n'] ?? 0),
            'hutang' => (float)($h['total'] ?? 0),
            'total' => (float)($l['total'] ?? 0) + (float)($h['total'] ?? 0),
            'n' => (int)($l['n'] ?? 0) + (int)($h['n'] ?? 0)
        ];
    }

    public function omzet(array $p): array
    {
        [$p, $catatan] = $this->batasi($p);

        $kini = $this->penjualan($p['dari'], $p['sampai']);
        $lalu = $this->penjualan($p['sebelum_dari'], $p['sebelum_sampai']);
        $u = self::ubah($kini['total'], $lalu['total']);
        $rata = $kini['n'] > 0 ? $kini['total'] / $kini['n'] : 0;
        $rataLalu = $lalu['n'] > 0 ? $lalu['total'] / $lalu['n'] : 0;

        $poin = [];
        $poin[] = self::p('Transaksi: **' . self::angka($kini['n']) . '** (' . self::ubah($kini['n'], $lalu['n'])['teks'] . ' dibanding periode sama sebelumnya, ' . self::angka($lalu['n']) . ').', 'info');
        $poin[] = self::p('Rata-rata per transaksi: **' . self::rp($rata) . '**' . ($rataLalu > 0 ? ' (sebelumnya ' . self::rp($rataLalu) . ')' : '') . '.', 'info');

        if ($kini['hutang'] > 0) {
            $poin[] = self::p('Termasuk penjualan berhutang **' . self::rp($kini['hutang']) . '** (' . $kini['hutang_n'] . ' pesanan) yang belum dibayar pelanggan.', 'perhatian');
        }

        if ($lalu['total'] > 0) {
            $poin[] = self::p('Periode pembanding (' . $p['sebelum_dari'] . ' s.d. ' . $p['sebelum_sampai'] . '): ' . self::rp($lalu['total']) . '.', 'info');
        }

        if ($catatan) {
            $poin[] = self::p($catatan, 'perhatian');
        }

        // Grafik: harian bila <= 31 hari, mingguan bila <= 120 hari, selain itu bulanan.
        $grafik = null;
        $akhir = self::akhir($p['sampai']);

        if ($p['hari'] > 1) {
            if ($p['hari'] <= 31) {
                $fmt = '%Y-%m-%d';
            } elseif ($p['hari'] <= 120) {
                $fmt = '%x-W%v';
            } else {
                $fmt = '%Y-%m';
            }

            $seri = $this->semua(
                "SELECT DATE_FORMAT(t.tanggal_transaksi, '$fmt') AS k, COALESCE(SUM(t.total_belanja), 0) AS total
                 FROM transaksi t
                 JOIN pemesanan p ON p.id = t.pemesanan_id
                 WHERE p.toko_id = :toko AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :akhir
                   AND p.status_pesanan <> 'batal'
                 GROUP BY k ORDER BY k ASC",
                [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
            );

            if ($seri) {
                $grafik = [
                    'judul' => 'Penjualan lunas per ' . ($p['hari'] <= 31 ? 'hari' : ($p['hari'] <= 120 ? 'minggu' : 'bulan')),
                    'label' => array_map(static fn ($r) => $p['hari'] <= 31 ? substr((string)$r['k'], 8, 2) . '/' . substr((string)$r['k'], 5, 2) : (string)$r['k'], $seri),
                    'nilai' => array_map(static fn ($r) => (float)$r['total'], $seri),
                    'satuan' => 'rp'
                ];

                $maks = max($grafik['nilai']);
                $idx = array_search($maks, $grafik['nilai'], true);

                if ($maks > 0 && $idx !== false) {
                    $poin[] = self::p('Puncak penjualan: **' . $grafik['label'][$idx] . '** (' . self::rp($maks) . ').', 'info');
                }
            }
        }

        $ringkas = $kini['total'] > 0
            ? 'Penjualan ' . $p['label'] . ' **' . self::rp($kini['total']) . '**, ' . $u['teks'] . ' dibanding periode sama sebelumnya.'
            : 'Belum ada penjualan ' . $p['label'] . ($lalu['total'] > 0 ? ' (periode sebelumnya ' . self::rp($lalu['total']) . ').' : '.');

        return self::hasil('Omzet ' . $p['label'], $ringkas, $poin, [
            'grafik' => $grafik,
            'saran' => ['Produk terlaris ' . $p['label'], 'Jam dan hari paling ramai', 'Bandingkan dengan periode lalu'],
            'tautan' => $this->riwayat ? ['riwayat_transaksi.php'] : ['kasir.php']
        ]);
    }

    public function produkTerlaris(array $p, int $n): array
    {
        [$p, $catatan] = $this->batasi($p);
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT MAX(d.nama_produk) AS nama, SUM(d.jumlah) AS qty, SUM(d.jumlah * d.harga_satuan - d.nominal_diskon) AS omzet
             FROM detail_pemesanan d
             JOIN pemesanan p ON p.id = d.pemesanan_id
             LEFT JOIN produk pr ON pr.id = d.produk_id
             WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
             GROUP BY d.produk_id
             ORDER BY qty DESC, omzet DESC
             LIMIT " . (int)$n,
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $tot = $this->satu(
            "SELECT COALESCE(SUM(d.jumlah), 0) AS qty, COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) AS omzet
             FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
             WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $poin = [];

        if ($catatan) {
            $poin[] = self::p($catatan, 'perhatian');
        }

        if (!$baris) {
            return self::hasil('Produk terlaris', 'Belum ada penjualan ' . $p['label'] . ', jadi belum ada produk terlaris.', $poin, ['saran' => ['Ringkasan toko', 'Omzet 30 hari terakhir'], 'tautan' => ['kasir.php']]);
        }

        $totQty = max(1.0, (float)$tot['qty']);
        $tabel = ['kolom' => ['#', 'Produk', 'Terjual', 'Omzet', 'Porsi'], 'rata' => ['l', 'l', 'r', 'r', 'r'], 'baris' => []];

        foreach ($baris as $i => $b) {
            $tabel['baris'][] = [(string)($i + 1), (string)$b['nama'], self::angka($b['qty']), self::rp($b['omzet']), self::angka(((float)$b['qty'] / $totQty) * 100, 1) . '%'];
        }

        $atas = $baris[0];
        $porsiTop = ((float)$atas['qty'] / $totQty) * 100;
        $poin[] = self::p('**' . $atas['nama'] . '** memimpin dengan ' . self::angka($atas['qty']) . ' terjual (' . self::angka($porsiTop, 1) . '% dari seluruh item).', 'baik');

        if (count($baris) >= 3) {
            $tiga = (float)$baris[0]['qty'] + (float)$baris[1]['qty'] + (float)$baris[2]['qty'];
            $poin[] = self::p('3 teratas menyumbang ' . self::angka(($tiga / $totQty) * 100, 1) . '% dari item terjual.' . (($tiga / $totQty) > 0.7 ? ' Penjualan sangat bertumpu pada sedikit menu; pertimbangkan promosi menu lain.' : ''), ($tiga / $totQty) > 0.7 ? 'perhatian' : 'info');
        }

        $poin[] = self::p('Total terjual ' . $p['label'] . ': ' . self::angka($tot['qty']) . ' item, nilai ' . self::rp($tot['omzet']) . ' (semua pesanan tidak batal, termasuk yang belum dibayar).', 'info');

        return self::hasil('Produk terlaris ' . $p['label'], '**' . $atas['nama'] . '** adalah produk terlaris ' . $p['label'] . '.', $poin, [
            'tabel' => $tabel,
            'grafik' => ['judul' => 'Jumlah terjual', 'label' => array_map(static fn ($b) => (string)$b['nama'], $baris), 'nilai' => array_map(static fn ($b) => (float)$b['qty'], $baris), 'satuan' => 'n'],
            'saran' => ['Produk yang kurang laku', 'Penjualan per kategori', 'Stok yang akan habis'],
            'tautan' => ['produk.php']
        ]);
    }

    public function produkSepi(array $p, int $n): array
    {
        [$p, $catatan] = $this->batasi($p);
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT pr.id, pr.nama_produk, pr.harga_jual, COALESCE(x.qty, 0) AS qty, COALESCE(x.omzet, 0) AS omzet
             FROM produk pr
             LEFT JOIN (
                SELECT d.produk_id, SUM(d.jumlah) AS qty, SUM(d.jumlah * d.harga_satuan - d.nominal_diskon) AS omzet
                FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
                WHERE p.toko_id = :toko1 AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
                GROUP BY d.produk_id
             ) x ON x.produk_id = pr.id
             WHERE pr.toko_id = :toko2 AND pr.aktif = 1
             ORDER BY qty ASC, pr.nama_produk ASC
             LIMIT " . (int)$n,
            [':toko1' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir, ':toko2' => $this->toko]
        );

        $jumlahAktif = (int)($this->satu('SELECT COUNT(*) AS n FROM produk WHERE toko_id = :toko AND aktif = 1', [':toko' => $this->toko])['n'] ?? 0);
        $nol = 0;

        foreach ($baris as $b) {
            if ((float)$b['qty'] <= 0) {
                $nol++;
            }
        }

        $semuaNol = (int)($this->satu(
            "SELECT COUNT(*) AS n FROM produk pr WHERE pr.toko_id = :toko1 AND pr.aktif = 1 AND NOT EXISTS (
                SELECT 1 FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
                WHERE d.produk_id = pr.id AND p.toko_id = :toko2 AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir)",
            [':toko1' => $this->toko, ':toko2' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        )['n'] ?? 0);

        $poin = [];

        if ($catatan) {
            $poin[] = self::p($catatan, 'perhatian');
        }

        if (!$baris) {
            return self::hasil('Produk kurang laku', 'Belum ada produk aktif di toko ini.', $poin, ['tautan' => ['produk.php']]);
        }

        $tabel = ['kolom' => ['#', 'Produk', 'Terjual', 'Omzet', 'Harga'], 'rata' => ['l', 'l', 'r', 'r', 'r'], 'baris' => []];

        foreach ($baris as $i => $b) {
            $tabel['baris'][] = [(string)($i + 1), (string)$b['nama_produk'], self::angka($b['qty']), self::rp($b['omzet']), self::rp($b['harga_jual'])];
        }

        $poin[] = self::p($semuaNol . ' dari ' . $jumlahAktif . ' produk aktif **tidak terjual sama sekali** ' . $p['label'] . '.', $semuaNol > 0 ? 'perhatian' : 'baik');

        if ($semuaNol > 0) {
            $poin[] = self::p('Pertimbangkan: promosikan, ubah harga/foto, gabungkan dalam paket, atau nonaktifkan bila memang tidak diminati. Bila produk baru, beri waktu lebih lama.', 'info');
        }

        return self::hasil('Produk kurang laku ' . $p['label'], $semuaNol > 0 ? $semuaNol . ' produk aktif belum terjual ' . $p['label'] . '.' : 'Semua produk aktif sudah terjual minimal sekali ' . $p['label'] . '.', $poin, [
            'tabel' => $tabel,
            'saran' => ['Produk terlaris ' . $p['label'], 'Ringkasan toko'],
            'tautan' => ['produk.php']
        ]);
    }

    public function jamSibuk(array $p): array
    {
        $akhir = self::akhir($p['sampai']);
        $param = [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir];
        $kondisi = "p.toko_id = :toko AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :akhir AND p.status_pesanan <> 'batal'";

        $jam = $this->semua("SELECT HOUR(t.tanggal_transaksi) AS k, COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS total FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id WHERE $kondisi GROUP BY k ORDER BY k ASC", $param);
        $hari = $this->semua("SELECT DAYOFWEEK(t.tanggal_transaksi) AS k, COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS total FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id WHERE $kondisi GROUP BY k ORDER BY k ASC", $param);

        if (!$jam) {
            return self::hasil('Jam dan hari ramai', 'Belum ada transaksi ' . $p['label'] . ' untuk dianalisis.', [], ['saran' => ['Omzet 30 hari terakhir'], 'tautan' => ['kasir.php']]);
        }

        $namaHari = [1 => 'Minggu', 2 => 'Senin', 3 => 'Selasa', 4 => 'Rabu', 5 => 'Kamis', 6 => 'Jumat', 7 => 'Sabtu'];

        usort($jam, static fn ($a, $b) => (int)$b['n'] <=> (int)$a['n']);
        $topJam = array_slice($jam, 0, 3);
        usort($hari, static fn ($a, $b) => (int)$b['n'] <=> (int)$a['n']);
        $topHari = array_slice($hari, 0, 3);
        $sepiHari = $hari ? end($hari) : null;
        usort($jam, static fn ($a, $b) => (int)$a['k'] <=> (int)$b['k']);

        $fj = static fn (array $r): string => sprintf('%02d:00-%02d:59', (int)$r['k'], (int)$r['k']) . ' (' . (int)$r['n'] . ' transaksi)';

        $poin = [];
        $poin[] = self::p('Jam tersibuk: **' . implode('**, **', array_map($fj, $topJam)) . '**.', 'baik');
        $poin[] = self::p('Hari tersibuk: **' . implode('**, **', array_map(static fn ($r) => $namaHari[(int)$r['k']] . ' (' . (int)$r['n'] . ')', $topHari)) . '**.', 'baik');

        if ($sepiHari && count($hari) > 1) {
            $poin[] = self::p('Hari paling sepi: **' . $namaHari[(int)$sepiHari['k']] . '** (' . (int)$sepiHari['n'] . ' transaksi). Cocok untuk promo atau libur bergilir.', 'info');
        }

        $poin[] = self::p('Siapkan stok dan tenaga ekstra sebelum jam puncak; hindari bahan yang diolah sendiri habis pada jam tersebut.', 'info');

        return self::hasil('Jam dan hari ramai (' . $p['label'] . ')', 'Puncak keramaian di sekitar **' . sprintf('%02d:00', (int)$topJam[0]['k']) . '** pada hari **' . $namaHari[(int)$topHari[0]['k']] . '**.', $poin, [
            'grafik' => ['judul' => 'Transaksi per jam', 'label' => array_map(static fn ($r) => sprintf('%02d', (int)$r['k']), $jam), 'nilai' => array_map(static fn ($r) => (float)$r['n'], $jam), 'satuan' => 'n'],
            'saran' => ['Omzet ' . $p['label'], 'Produk terlaris ' . $p['label']],
            'tautan' => ['riwayat_transaksi.php']
        ]);
    }

    public function metodeBayar(array $p): array
    {
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT a.nama_akun, a.jenis, COUNT(*) AS n, COALESCE(SUM(t.total_belanja), 0) AS total
             FROM transaksi t
             JOIN akun_pembayaran a ON a.id = t.akun_pembayaran_id
             JOIN pemesanan p ON p.id = t.pemesanan_id
             WHERE p.toko_id = :toko AND t.tanggal_transaksi >= :dari AND t.tanggal_transaksi < :akhir AND p.status_pesanan <> 'batal'
             GROUP BY a.id, a.nama_akun, a.jenis ORDER BY total DESC",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        if (!$baris) {
            return self::hasil('Metode pembayaran', 'Belum ada transaksi ' . $p['label'] . '.', [], ['saran' => ['Omzet 30 hari terakhir'], 'tautan' => ['akun_pembayaran.php']]);
        }

        $total = 0.0;
        $tunai = 0.0;

        foreach ($baris as $b) {
            $total += (float)$b['total'];

            if ($b['jenis'] === 'tunai') {
                $tunai += (float)$b['total'];
            }
        }

        $tabel = ['kolom' => ['Akun', 'Jenis', 'Transaksi', 'Nilai', 'Porsi'], 'rata' => ['l', 'l', 'r', 'r', 'r'], 'baris' => []];

        foreach ($baris as $b) {
            $tabel['baris'][] = [(string)$b['nama_akun'], (string)$b['jenis'], self::angka($b['n']), self::rp($b['total']), self::angka($total > 0 ? ((float)$b['total'] / $total) * 100 : 0, 1) . '%'];
        }

        $poin = [
            self::p('Tunai: **' . self::angka($total > 0 ? ($tunai / $total) * 100 : 0, 1) . '%** dari nilai penjualan; non-tunai **' . self::angka($total > 0 ? (1 - $tunai / $total) * 100 : 0, 1) . '%**.', 'info'),
            self::p('Akun terbesar: **' . $baris[0]['nama_akun'] . '** (' . self::rp($baris[0]['total']) . ').', 'baik')
        ];

        return self::hasil('Metode pembayaran ' . $p['label'], 'Akun terbanyak dipakai: **' . $baris[0]['nama_akun'] . '**.', $poin, [
            'tabel' => $tabel,
            'grafik' => ['judul' => 'Nilai per akun', 'label' => array_map(static fn ($b) => (string)$b['nama_akun'], $baris), 'nilai' => array_map(static fn ($b) => (float)$b['total'], $baris), 'satuan' => 'rp'],
            'saran' => ['Saldo semua akun', 'Arus kas ' . $p['label']],
            'tautan' => ['akun_pembayaran.php']
        ]);
    }

    public function kategori(array $p): array
    {
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT COALESCE(k.nama_kategori, 'Tanpa kategori') AS kat, SUM(d.jumlah) AS qty, SUM(d.jumlah * d.harga_satuan - d.nominal_diskon) AS omzet
             FROM detail_pemesanan d
             JOIN pemesanan p ON p.id = d.pemesanan_id
             LEFT JOIN produk pr ON pr.id = d.produk_id
             LEFT JOIN kategori k ON k.id = pr.kategori_id
             WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
             GROUP BY kat ORDER BY omzet DESC",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        if (!$baris) {
            return self::hasil('Penjualan per kategori', 'Belum ada penjualan ' . $p['label'] . '.', [], ['tautan' => ['kategori_produk.php']]);
        }

        $total = 0.0;

        foreach ($baris as $b) {
            $total += (float)$b['omzet'];
        }

        $tabel = ['kolom' => ['Kategori', 'Terjual', 'Omzet', 'Porsi'], 'rata' => ['l', 'r', 'r', 'r'], 'baris' => []];

        foreach ($baris as $b) {
            $tabel['baris'][] = [(string)$b['kat'], self::angka($b['qty']), self::rp($b['omzet']), self::angka($total > 0 ? ((float)$b['omzet'] / $total) * 100 : 0, 1) . '%'];
        }

        return self::hasil('Penjualan per kategori (' . $p['label'] . ')', 'Kategori terbesar: **' . $baris[0]['kat'] . '** (' . self::angka($total > 0 ? ((float)$baris[0]['omzet'] / $total) * 100 : 0, 1) . '% dari nilai).', [], [
            'tabel' => $tabel,
            'grafik' => ['judul' => 'Omzet per kategori', 'label' => array_map(static fn ($b) => (string)$b['kat'], $baris), 'nilai' => array_map(static fn ($b) => (float)$b['omzet'], $baris), 'satuan' => 'rp'],
            'saran' => ['Produk terlaris ' . $p['label']],
            'tautan' => ['kategori_produk.php']
        ]);
    }

    public function sumberPesanan(array $p): array
    {
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT p.sumber_pesanan AS s, COUNT(*) AS n,
                    COALESCE(SUM((SELECT COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) FROM detail_pemesanan d WHERE d.pemesanan_id = p.id)), 0) AS nilai
             FROM pemesanan p
             WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
             GROUP BY p.sumber_pesanan",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        if (!$baris) {
            return self::hasil('Sumber pesanan', 'Belum ada pesanan ' . $p['label'] . '.', [], ['tautan' => ['qr_order.php']]);
        }

        $n = 0;

        foreach ($baris as $b) {
            $n += (int)$b['n'];
        }

        $tabel = ['kolom' => ['Sumber', 'Pesanan', 'Nilai', 'Porsi'], 'rata' => ['l', 'r', 'r', 'r'], 'baris' => []];
        $qr = 0;

        foreach ($baris as $b) {
            if ($b['s'] === 'qr_order') {
                $qr = (int)$b['n'];
            }

            $tabel['baris'][] = [$b['s'] === 'qr_order' ? 'QR Order (pelanggan)' : 'Kasir', self::angka($b['n']), self::rp($b['nilai']), self::angka($n > 0 ? ((int)$b['n'] / $n) * 100 : 0, 1) . '%'];
        }

        $poin = [self::p('QR Order menyumbang **' . self::angka($n > 0 ? ($qr / $n) * 100 : 0, 1) . '%** dari pesanan ' . $p['label'] . '.', $qr > 0 ? 'baik' : 'info')];

        if ($qr === 0) {
            $poin[] = self::p('Belum ada pesanan lewat QR. Cetak kode QR dari halaman QR Order (paket Starter ke atas) dan taruh di meja agar kasir lebih ringan.', 'info');
        }

        return self::hasil('Sumber pesanan (' . $p['label'] . ')', 'Dari ' . $n . ' pesanan, ' . $qr . ' masuk lewat QR Order.', $poin, ['tabel' => $tabel, 'saran' => ['Jam dan hari paling ramai'], 'tautan' => ['qr_order.php', 'daftar_pesanan.php']]);
    }

    public function pembatalan(array $p): array
    {
        $akhir = self::akhir($p['sampai']);

        $r = $this->satu(
            "SELECT COUNT(*) AS n, COALESCE(SUM(status_pesanan = 'batal'), 0) AS batal
             FROM pemesanan WHERE toko_id = :toko AND tanggal >= :dari AND tanggal < :akhir",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $n = (int)($r['n'] ?? 0);
        $batal = (int)($r['batal'] ?? 0);

        if ($n === 0) {
            return self::hasil('Pembatalan pesanan', 'Belum ada pesanan ' . $p['label'] . '.', [], ['tautan' => ['daftar_pesanan.php']]);
        }

        $persen = ($batal / $n) * 100;
        $poin = [self::p('Tingkat pembatalan **' . self::angka($persen, 1) . '%** (' . $batal . ' dari ' . $n . ' pesanan).', $persen > 10 ? 'buruk' : ($persen > 5 ? 'perhatian' : 'baik'))];

        $alasan = $this->semua(
            "SELECT r.keterangan, r.dibuat_pada FROM riwayat_pemesanan r
             JOIN pemesanan p ON p.id = r.pemesanan_id
             WHERE p.toko_id = :toko AND r.aksi = 'dibatalkan' AND r.dibuat_pada >= :dari AND r.dibuat_pada < :akhir
             ORDER BY r.id DESC LIMIT 5",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        foreach ($alasan as $a) {
            $poin[] = self::p(substr((string)$a['dibuat_pada'], 5, 11) . ': ' . (string)$a['keterangan'], 'info');
        }

        if ($persen > 10) {
            $poin[] = self::p('Pembatalan tinggi biasanya karena stok habis atau waktu tunggu lama. Cek stok dan kecepatan dapur.', 'perhatian');
        }

        return self::hasil('Pembatalan pesanan (' . $p['label'] . ')', $batal . ' pesanan dibatalkan dari ' . $n . ' (' . self::angka($persen, 1) . '%).', $poin, ['saran' => ['Stok yang akan habis', 'Kecepatan dapur'], 'tautan' => ['daftar_pesanan.php']]);
    }

    public function pelanggan(array $p, int $n): array
    {
        $akhir = self::akhir($p['sampai']);

        $baris = $this->semua(
            "SELECT MAX(x.nama_asli) AS nama, MAX(x.telp) AS telp, COUNT(*) AS kunjungan, COALESCE(SUM(x.nilai), 0) AS belanja
             FROM (
                SELECT LOWER(TRIM(pl.nama)) AS kunci, TRIM(pl.nama) AS nama_asli, pl.nomor_telepon AS telp,
                       (SELECT COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) FROM detail_pemesanan d WHERE d.pemesanan_id = p.id) AS nilai
                FROM pemesanan p
                JOIN pelanggan pl ON pl.id = p.pelanggan_id
                WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
                  AND LOWER(TRIM(pl.nama)) NOT IN ('pelanggan umum', 'umum', '')
             ) x
             GROUP BY x.kunci
             ORDER BY kunjungan DESC, belanja DESC
             LIMIT " . (int)$n,
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $ringkas = $this->satu(
            "SELECT COUNT(*) AS n, COALESCE(SUM(LOWER(TRIM(pl.nama)) IN ('pelanggan umum', 'umum', '')), 0) AS anonim
             FROM pemesanan p JOIN pelanggan pl ON pl.id = p.pelanggan_id
             WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $total = (int)($ringkas['n'] ?? 0);
        $anonim = (int)($ringkas['anonim'] ?? 0);

        if (!$baris) {
            return self::hasil('Pelanggan', $total > 0 ? 'Semua pesanan ' . $p['label'] . ' atas nama "Pelanggan Umum", jadi belum ada pelanggan yang bisa dikenali.' : 'Belum ada pesanan ' . $p['label'] . '.', [
                self::p('Isi nama (dan nomor telepon) pelanggan di Kasir agar RIFA bisa mengenali pelanggan setia.', 'info')
            ], ['tautan' => ['kasir.php']]);
        }

        $tabel = ['kolom' => ['#', 'Pelanggan', 'Telepon', 'Kunjungan', 'Belanja'], 'rata' => ['l', 'l', 'l', 'r', 'r'], 'baris' => []];

        foreach ($baris as $i => $b) {
            $tabel['baris'][] = [(string)($i + 1), (string)$b['nama'], (string)($b['telp'] ?? '-') ?: '-', self::angka($b['kunjungan']), self::rp($b['belanja'])];
        }

        $poin = [];

        if ($total > 0) {
            $poin[] = self::p(self::angka(($anonim / $total) * 100, 1) . '% pesanan ' . $p['label'] . ' atas nama "Pelanggan Umum". Semakin banyak nama terisi, semakin akurat analisis pelanggan.', $anonim / $total > 0.7 ? 'perhatian' : 'info');
        }

        return self::hasil('Pelanggan paling sering (' . $p['label'] . ')', '**' . $baris[0]['nama'] . '** pelanggan tersering dengan ' . (int)$baris[0]['kunjungan'] . ' pesanan.', $poin, [
            'tabel' => $tabel,
            'saran' => ['Siapa yang berhutang', 'Rating pelanggan'],
            'tautan' => ['kasir.php']
        ]);
    }

    /** Penjualan satu produk yang disebut pengguna + peringkat + stoknya. @param array{id:int,nama:string} $produk */
    public function produkDetail(array $produk, array $p): array
    {
        [$p, $catatan] = $this->batasi($p);
        $akhir = self::akhir($p['sampai']);

        $hitung = function (string $dari, string $akhirTanggal) use ($produk): array {
            return $this->satu(
                "SELECT COALESCE(SUM(d.jumlah), 0) AS qty, COALESCE(SUM(d.jumlah * d.harga_satuan - d.nominal_diskon), 0) AS omzet, COUNT(DISTINCT p.id) AS pesanan
                 FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
                 WHERE p.toko_id = :toko AND d.produk_id = :pid AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir",
                [':toko' => $this->toko, ':pid' => $produk['id'], ':dari' => $dari, ':akhir' => $akhirTanggal]
            );
        };

        $kini = $hitung($p['dari'], $akhir);
        $lalu = $hitung($p['sebelum_dari'], self::akhir($p['sebelum_sampai']));
        $u = self::ubah((float)$kini['qty'], (float)$lalu['qty']);

        $peringkat = (int)($this->satu(
            "SELECT COUNT(*) AS n FROM (
                SELECT d.produk_id FROM detail_pemesanan d JOIN pemesanan p ON p.id = d.pemesanan_id
                WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
                GROUP BY d.produk_id HAVING SUM(d.jumlah) > :qty
             ) x",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir, ':qty' => (float)$kini['qty']]
        )['n'] ?? 0) + 1;

        $poin = [];

        if ($catatan) {
            $poin[] = self::p($catatan, 'perhatian');
        }

        if ((float)$kini['qty'] > 0) {
            $poin[] = self::p('Terjual **' . self::angka($kini['qty']) . '** (' . $u['teks'] . ' dibanding periode sama sebelumnya: ' . self::angka($lalu['qty']) . '), nilai **' . self::rp($kini['omzet']) . '** dari ' . (int)$kini['pesanan'] . ' pesanan.', $u['k']);
            $poin[] = self::p('Peringkat penjualan ' . $p['label'] . ': **#' . $peringkat . '**.', $peringkat <= 3 ? 'baik' : 'info');
        } else {
            $poin[] = self::p('Belum terjual ' . $p['label'] . ((float)$lalu['qty'] > 0 ? ' (periode sebelumnya ' . self::angka($lalu['qty']) . ').' : '.'), 'perhatian');
        }

        $grafik = null;

        if ($p['hari'] > 1 && $p['hari'] <= 31) {
            $seri = $this->semua(
                "SELECT DATE(p.tanggal) AS d, SUM(dd.jumlah) AS qty
                 FROM detail_pemesanan dd JOIN pemesanan p ON p.id = dd.pemesanan_id
                 WHERE p.toko_id = :toko AND dd.produk_id = :pid AND p.status_pesanan <> 'batal' AND p.tanggal >= :dari AND p.tanggal < :akhir
                 GROUP BY d ORDER BY d ASC",
                [':toko' => $this->toko, ':pid' => $produk['id'], ':dari' => $p['dari'], ':akhir' => $akhir]
            );

            if (count($seri) > 1) {
                $grafik = ['judul' => 'Terjual per hari', 'label' => array_map(static fn ($r) => substr((string)$r['d'], 8, 2) . '/' . substr((string)$r['d'], 5, 2), $seri), 'nilai' => array_map(static fn ($r) => (float)$r['qty'], $seri), 'satuan' => 'n'];
            }
        }

        $stok = $this->stokInfo(null, $produk);

        if (!empty($stok['ringkas'])) {
            $poin[] = self::p($stok['ringkas'], 'info');
        }

        foreach ($stok['poin'] as $x) {
            $poin[] = $x;
        }

        return self::hasil($produk['nama'] . ' (' . $p['label'] . ')', '**' . $produk['nama'] . '** terjual **' . self::angka($kini['qty']) . '** ' . $p['label'] . '.', $poin, [
            'grafik' => $grafik,
            'saran' => ['Produk terlaris ' . $p['label'], 'Produk yang kurang laku'],
            'tautan' => ['produk.php', 'resep_produk.php']
        ]);
    }

    /* ================================================================
       STOK
       ================================================================ */

    /** Pemakaian harian rata-rata per bahan dari riwayat_stok (jenis keluar) dalam $hari terakhir. @return array<int,float> */
    private function pemakaianHarian(int $hari): array
    {
        $dari = date('Y-m-d', strtotime('-' . max(1, $hari) . ' days'));
        $rows = $this->semua(
            "SELECT rs.bahan_baku_id, SUM(rs.jumlah) AS pakai FROM riwayat_stok rs
             JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             WHERE bb.toko_id = :toko AND rs.jenis_pergerakan = 'keluar' AND rs.dibuat_pada >= :dari
             GROUP BY rs.bahan_baku_id",
            [':toko' => $this->toko, ':dari' => $dari]
        );
        $hasil = [];

        foreach ($rows as $r) {
            $hasil[(int)$r['bahan_baku_id']] = (float)$r['pakai'] / max(1, $hari);
        }

        return $hasil;
    }

    public function stokMenipis(int $n): array
    {
        $bahan = $this->semua(
            "SELECT bb.id, bb.nama_item, bb.stok, bb.satuan,
                    (SELECT COUNT(*) FROM resep r JOIN item_resep i ON i.resep_id = r.id WHERE r.bahan_baku_id = bb.id) AS komp
             FROM bahan_baku bb
             WHERE bb.toko_id = :toko AND bb.aktif = 1",
            [':toko' => $this->toko]
        );

        $pakai = $this->riwayat ? $this->pemakaianHarian(14) : [];
        $daftar = [];
        $habis = 0;
        $kritis = 0;

        foreach ($bahan as $b) {
            // Bahan baku beresep dibuat sendiri dari komponennya saat dipakai: stok siap 0 bukan masalah.
            if ((int)$b['komp'] > 0) {
                continue;
            }

            $stok = (float)$b['stok'];
            $harian = $pakai[(int)$b['id']] ?? 0.0;
            $sisaHari = $harian > 0 ? $stok / $harian : null;

            if ($stok <= 0) {
                $habis++;
                $status = 'habis';
            } elseif ($sisaHari !== null && $sisaHari <= 3) {
                $kritis++;
                $status = 'kritis';
            } elseif ($sisaHari !== null && $sisaHari <= 7) {
                $status = 'perhatian';
            } else {
                continue;
            }

            $butuh7 = $harian > 0 ? max(0, $harian * 7 - $stok) : 0;
            $daftar[] = [
                'urut' => $status === 'habis' ? -1 : (float)$sisaHari,
                'baris' => [(string)$b['nama_item'], self::angka($stok, 2) . ' ' . $b['satuan'], $sisaHari === null ? '-' : self::angka($sisaHari, 1) . ' hari', $harian > 0 ? self::angka($harian, 2) . '/hari' : '-', $butuh7 > 0 ? self::angka($butuh7, 1) . ' ' . $b['satuan'] : '-', $status === 'habis' ? 'HABIS' : ($status === 'kritis' ? 'Kritis' : 'Perhatian')]
            ];
        }

        usort($daftar, static fn ($a, $b) => $a['urut'] <=> $b['urut']);
        $daftar = array_slice($daftar, 0, $n);

        // Produk yang stoknya dicatat sendiri dan sudah habis.
        $produkHabis = $this->semua(
            "SELECT nama_produk FROM produk WHERE toko_id = :toko AND aktif = 1 AND mode_stok = 'catat_sendiri' AND stok <= 0 ORDER BY nama_produk ASC LIMIT 10",
            [':toko' => $this->toko]
        );

        $poin = [];
        $poin[] = self::p($habis . ' bahan **habis**' . ($this->riwayat ? ', ' . $kritis . ' bahan diperkirakan habis dalam 3 hari.' : '.'), $habis > 0 ? 'buruk' : 'baik');

        if (!$this->riwayat) {
            $poin[] = self::p('Perkiraan "berapa hari lagi habis" memakai riwayat pemakaian stok dan tersedia mulai paket Premium.', 'perhatian');
        } else {
            $poin[] = self::p('Perkiraan dihitung dari rata-rata pemakaian 14 hari terakhir. Kolom "Beli untuk 7 hari" adalah jumlah yang perlu ditambah agar cukup seminggu.', 'info');
        }

        if ($produkHabis) {
            $poin[] = self::p('Produk stok-catat-sendiri yang habis: **' . implode('**, **', array_map(static fn ($r) => (string)$r['nama_produk'], $produkHabis)) . '**.', 'buruk');
        }

        $tabel = $daftar ? [
            'kolom' => ['Bahan', 'Stok', 'Cukup untuk', 'Pemakaian', 'Beli untuk 7 hari', 'Status'],
            'rata' => ['l', 'r', 'r', 'r', 'r', 'l'],
            'baris' => array_map(static fn ($d) => $d['baris'], $daftar)
        ] : null;

        $ringkas = ($habis + $kritis) > 0 || $produkHabis
            ? 'Ada **' . ($habis + $kritis + count($produkHabis)) . '** item yang perlu segera diisi ulang.'
            : 'Stok aman: tidak ada bahan yang habis' . ($this->riwayat ? ' atau diperkirakan habis dalam 3 hari.' : '.');

        return self::hasil('Stok yang perlu diisi', $ringkas, $poin, [
            'tabel' => $tabel,
            'saran' => ['Pemakaian bahan paling banyak', 'Produk terlaris 7 hari terakhir'],
            'tautan' => ['bahan_baku.php']
        ]);
    }

    /** Info stok satu bahan / produk yang disebut pengguna. $bahan / $produk = ['id' => ..., 'nama' => ...]|null */
    public function stokInfo(?array $bahan, ?array $produk): array
    {
        if ($bahan) {
            $b = $this->satu('SELECT id, nama_item, stok, satuan, aktif, (SELECT COUNT(*) FROM resep r JOIN item_resep i ON i.resep_id = r.id WHERE r.bahan_baku_id = bahan_baku.id) AS komp FROM bahan_baku WHERE id = :id AND toko_id = :toko', [':id' => $bahan['id'], ':toko' => $this->toko]);

            if ($b) {
                $poin = [self::p(((int)$b['komp'] > 0 ? 'Punya resep (stok kurang dibuat otomatis dari komponennya)' : 'Tanpa resep (memakai stok tercatat)') . ($b['aktif'] ? '' : ', nonaktif') . '.', 'info')];
                $harian = $this->riwayat ? ($this->pemakaianHarian(14)[(int)$b['id']] ?? 0.0) : 0.0;

                if ($this->riwayat) {
                    $poin[] = $harian > 0
                        ? self::p('Rata-rata terpakai **' . self::angka($harian, 2) . ' ' . $b['satuan'] . '/hari**; stok cukup sekitar **' . self::angka((float)$b['stok'] / $harian, 1) . ' hari**.', ((float)$b['stok'] / $harian) <= 3 ? 'buruk' : 'info')
                        : self::p('Tidak ada pemakaian tercatat dalam 14 hari terakhir.', 'info');
                }

                $dipakai = $this->semua(
                    "SELECT pr.nama_produk, ri.jumlah_pakai FROM resep rs JOIN item_resep ri ON ri.resep_id = rs.id JOIN produk pr ON pr.id = rs.produk_id
                     WHERE ri.bahan_baku_id = :bahan AND pr.toko_id = :toko AND pr.aktif = 1 ORDER BY pr.nama_produk ASC LIMIT 8",
                    [':bahan' => $b['id'], ':toko' => $this->toko]
                );

                if ($dipakai) {
                    $poin[] = self::p('Dipakai pada resep: ' . implode(', ', array_map(static fn ($r) => (string)$r['nama_produk'] . ' (' . self::angka($r['jumlah_pakai'], 2) . ' ' . '/porsi)', $dipakai)) . '.', 'info');
                }

                return self::hasil('Stok ' . $b['nama_item'], '**' . $b['nama_item'] . '**: stok **' . self::angka($b['stok'], 2) . ' ' . $b['satuan'] . '**.', $poin, ['saran' => ['Stok yang akan habis', 'Pemakaian bahan paling banyak'], 'tautan' => ['bahan_baku.php']]);
            }
        }

        if ($produk) {
            $pr = $this->satu('SELECT id, nama_produk, stok, mode_stok, harga_jual, satuan FROM produk WHERE id = :id AND toko_id = :toko', [':id' => $produk['id'], ':toko' => $this->toko]);

            if ($pr) {
                $poin = [self::p('Harga jual ' . self::rp($pr['harga_jual']) . '; mode stok: ' . ($pr['mode_stok'] === 'otomatis' ? 'otomatis (mengikuti resep / bahan baku yang dijual)' : 'catat sendiri') . '.', 'info')];

                if ($pr['mode_stok'] === 'otomatis') {
                    $resep = $this->semua(
                        "SELECT bb.nama_item, bb.stok, bb.satuan, ri.jumlah_pakai
                         FROM resep rs JOIN item_resep ri ON ri.resep_id = rs.id JOIN bahan_baku bb ON bb.id = ri.bahan_baku_id
                         WHERE rs.produk_id = :p AND bb.toko_id = :toko",
                        [':p' => $pr['id'], ':toko' => $this->toko]
                    );

                    if ($resep) {
                        $min = null;
                        $penentu = '';

                        foreach ($resep as $r) {
                            $kap = (float)$r['jumlah_pakai'] > 0 ? floor((float)$r['stok'] / (float)$r['jumlah_pakai']) : null;

                            if ($kap !== null && ($min === null || $kap < $min)) {
                                $min = $kap;
                                $penentu = (string)$r['nama_item'];
                            }
                        }

                        if ($min !== null) {
                            $poin[] = self::p('Perkiraan bisa dibuat **' . self::angka($min) . ' porsi**, dibatasi oleh **' . $penentu . '** (perkiraan kasar: belum menghitung bahan beresep yang dibuat otomatis).', $min <= 5 ? 'perhatian' : 'info');
                        }
                    } else {
                        $poin[] = self::p('Produk ini belum punya resep bahan.', 'perhatian');
                    }
                }

                return self::hasil('Stok ' . $pr['nama_produk'], '**' . $pr['nama_produk'] . '**' . ($pr['mode_stok'] === 'catat_sendiri' ? ': stok tercatat **' . self::angka($pr['stok']) . '**.' : ': stok mengikuti bahan resepnya.'), $poin, ['saran' => ['Stok yang akan habis'], 'tautan' => ['produk.php', 'resep_produk.php']]);
            }
        }

        return $this->stokMenipis(10);
    }

    public function stokPergerakan(array $p, int $n): array
    {
        $akhir = self::akhir($p['sampai']);

        $jenis = $this->semua(
            "SELECT rs.jenis_pergerakan AS j, COUNT(*) AS n FROM riwayat_stok rs JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id WHERE bb.toko_id = :toko AND rs.dibuat_pada >= :dari AND rs.dibuat_pada < :akhir GROUP BY j",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $terpakai = $this->semua(
            "SELECT bb.nama_item, bb.satuan, SUM(rs.jumlah) AS jml
             FROM riwayat_stok rs JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             WHERE bb.toko_id = :toko AND rs.jenis_pergerakan = 'keluar' AND rs.dibuat_pada >= :dari AND rs.dibuat_pada < :akhir
             GROUP BY rs.bahan_baku_id, bb.nama_item, bb.satuan ORDER BY jml DESC LIMIT " . (int)$n,
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $penyesuaian = $this->semua(
            "SELECT bb.nama_item, bb.satuan, rs.jumlah, rs.stok_sebelum, rs.stok_sesudah, rs.keterangan, rs.dibuat_pada
             FROM riwayat_stok rs JOIN bahan_baku bb ON bb.id = rs.bahan_baku_id
             WHERE bb.toko_id = :toko AND rs.jenis_pergerakan = 'penyesuaian' AND rs.jumlah > 0 AND rs.dibuat_pada >= :dari AND rs.dibuat_pada < :akhir
             ORDER BY rs.id DESC LIMIT 5",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        if (!$jenis) {
            return self::hasil('Pergerakan stok', 'Belum ada pergerakan stok ' . $p['label'] . '.', [], ['tautan' => ['riwayat_stok.php']]);
        }

        $peta = [];

        foreach ($jenis as $j) {
            $peta[(string)$j['j']] = (int)$j['n'];
        }

        $poin = [self::p('Catatan: masuk ' . ($peta['masuk'] ?? 0) . ', keluar ' . ($peta['keluar'] ?? 0) . ', penyesuaian ' . ($peta['penyesuaian'] ?? 0) . ', retur ' . ($peta['retur'] ?? 0) . '.', 'info')];

        if (($peta['penyesuaian'] ?? 0) > ($peta['keluar'] ?? 0) * 0.3 && ($peta['penyesuaian'] ?? 0) >= 5) {
            $poin[] = self::p('Penyesuaian stok cukup sering. Bila itu koreksi hasil hitung fisik, bagus; bila karena selisih tak jelas, periksa takaran resep dan pemborosan.', 'perhatian');
        }

        foreach ($penyesuaian as $x) {
            $poin[] = self::p(substr((string)$x['dibuat_pada'], 5, 11) . ' ' . $x['nama_item'] . ': ' . self::angka($x['stok_sebelum'], 2) . ' -> ' . self::angka($x['stok_sesudah'], 2) . ' ' . $x['satuan'] . ((string)$x['keterangan'] !== '' ? ' (' . $x['keterangan'] . ')' : ''), 'info');
        }

        $tabel = $terpakai ? ['kolom' => ['#', 'Bahan', 'Terpakai'], 'rata' => ['l', 'l', 'r'], 'baris' => []] : null;

        foreach ($terpakai as $i => $t) {
            $tabel['baris'][] = [(string)($i + 1), (string)$t['nama_item'], self::angka($t['jml'], 2) . ' ' . $t['satuan']];
        }

        return self::hasil('Pergerakan stok (' . $p['label'] . ')', $terpakai ? 'Bahan paling banyak terpakai: **' . $terpakai[0]['nama_item'] . '**.' : 'Ringkasan pergerakan stok ' . $p['label'] . '.', $poin, [
            'tabel' => $tabel,
            'saran' => ['Stok yang akan habis', 'Produk terlaris ' . $p['label']],
            'tautan' => ['riwayat_stok.php']
        ]);
    }

    /* ================================================================
       KEUANGAN
       ================================================================ */

    public function kas(array $p): array
    {
        $akun = $this->semua("SELECT id, nama_akun, jenis, saldo FROM akun_pembayaran WHERE toko_id = :toko ORDER BY (utama = 'iya') DESC, nama_akun ASC", [':toko' => $this->toko]);
        $totalSaldo = 0.0;

        foreach ($akun as $a) {
            $totalSaldo += (float)$a['saldo'];
        }

        $tabel = ['kolom' => ['Akun', 'Jenis', 'Saldo'], 'rata' => ['l', 'l', 'r'], 'baris' => array_map(static fn ($a) => [(string)$a['nama_akun'], (string)$a['jenis'], self::rp($a['saldo'])], $akun)];
        $poin = [self::p('Total saldo semua akun: **' . self::rp($totalSaldo) . '** (' . count($akun) . ' akun).', 'info')];
        $ringkas = 'Total saldo kas **' . self::rp($totalSaldo) . '**.';
        $grafik = null;

        if ($this->riwayat) {
            $akhir = self::akhir($p['sampai']);
            $adaTagihan = true;

            try {
                $m = $this->satu(
                    "SELECT COALESCE(SUM(m.nominal_masuk), 0) AS masuk, COALESCE(SUM(m.nominal_keluar), 0) AS keluar,
                            COALESCE(SUM(CASE WHEN m.transaksi_id IS NOT NULL THEN m.nominal_masuk - m.nominal_keluar ELSE 0 END), 0) AS penjualan,
                            COALESCE(SUM(CASE WHEN m.pelunasan_id IS NOT NULL THEN m.nominal_masuk - m.nominal_keluar ELSE 0 END), 0) AS tagihan
                     FROM mutasi_kas m JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
                     WHERE a.toko_id = :toko AND m.tanggal >= :dari AND m.tanggal < :akhir",
                    [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
                );
            } catch (Throwable $e) {
                $adaTagihan = false;
                $m = $this->satu(
                    "SELECT COALESCE(SUM(m.nominal_masuk), 0) AS masuk, COALESCE(SUM(m.nominal_keluar), 0) AS keluar,
                            COALESCE(SUM(CASE WHEN m.transaksi_id IS NOT NULL THEN m.nominal_masuk - m.nominal_keluar ELSE 0 END), 0) AS penjualan, 0 AS tagihan
                     FROM mutasi_kas m JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
                     WHERE a.toko_id = :toko AND m.tanggal >= :dari AND m.tanggal < :akhir",
                    [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
                );
            }

            $bersih = (float)$m['masuk'] - (float)$m['keluar'];
            $poin[] = self::p('Arus kas ' . $p['label'] . ': masuk **' . self::rp($m['masuk']) . '**, keluar **' . self::rp($m['keluar']) . '**, bersih **' . self::rp($bersih) . '**.', $bersih >= 0 ? 'baik' : 'buruk');
            $poin[] = self::p('Dari penjualan: ' . self::rp($m['penjualan']) . ($adaTagihan ? '; dari tagihan (hutang/piutang/biaya): ' . self::rp($m['tagihan']) : '') . '; lainnya (manual): ' . self::rp($bersih - (float)$m['penjualan'] - (float)$m['tagihan']) . '.', 'info');

            $seri = $this->semua(
                "SELECT DATE(m.tanggal) AS d, COALESCE(SUM(m.nominal_masuk - m.nominal_keluar), 0) AS bersih
                 FROM mutasi_kas m JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id
                 WHERE a.toko_id = :toko AND m.tanggal >= :dari AND m.tanggal < :akhir GROUP BY d ORDER BY d ASC LIMIT 62",
                [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
            );

            if (count($seri) > 1) {
                $grafik = ['judul' => 'Arus kas bersih per hari', 'label' => array_map(static fn ($r) => substr((string)$r['d'], 8, 2) . '/' . substr((string)$r['d'], 5, 2), $seri), 'nilai' => array_map(static fn ($r) => (float)$r['bersih'], $seri), 'satuan' => 'rp'];
            }

            $ringkas = 'Saldo **' . self::rp($totalSaldo) . '**; ' . $p['label'] . ' arus kas bersih **' . self::rp($bersih) . '**.';
        } else {
            $poin[] = self::p('Rincian arus kas per periode (mutasi kas) tersedia mulai paket Premium.', 'perhatian');
        }

        return self::hasil('Kas dan saldo', $ringkas, $poin, [
            'tabel' => $akun ? $tabel : null,
            'grafik' => $grafik,
            'saran' => ['Tagihan yang jatuh tempo', 'Metode pembayaran terbanyak'],
            'tautan' => $this->riwayat ? ['akun_pembayaran.php', 'mutasi_kas.php'] : ['akun_pembayaran.php']
        ]);
    }

    public function tagihan(): array
    {
        try {
            $r = $this->satu(
                "SELECT
                    COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN sisa_nominal END), 0) AS hutang,
                    COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN sisa_nominal END), 0) AS piutang,
                    COALESCE(SUM(CASE WHEN jenis = 'operasional' AND status <> 'lunas' THEN sisa_nominal END), 0) AS biaya,
                    COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat,
                    COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS minggu
                 FROM tagihan WHERE toko_id = :toko",
                [':toko' => $this->toko]
            );

            $rinci = $this->semua(
                "SELECT nama_tagihan, pihak, nomor_telepon, jenis, sisa_nominal, tenggat_waktu, DATEDIFF(tenggat_waktu, CURDATE()) AS selisih
                 FROM tagihan WHERE toko_id = :toko AND status <> 'lunas'
                 ORDER BY tenggat_waktu ASC, id ASC LIMIT 10",
                [':toko' => $this->toko]
            );
        } catch (Throwable $e) {
            return self::hasil('Tagihan', 'Data tagihan belum siap. Jalankan migrasi normalisasi 02-12-2026 (database/migrations/normalisasi).', [], ['tautan' => ['tagihan.php']]);
        }

        $poin = [
            self::p('Sisa hutang kita: **' . self::rp($r['hutang']) . '**.', (float)$r['hutang'] > 0 ? 'perhatian' : 'baik'),
            self::p('Sisa piutang (belum diterima): **' . self::rp($r['piutang']) . '**.', (float)$r['piutang'] > 0 ? 'perhatian' : 'baik'),
            self::p('Biaya operasional belum dibayar: **' . self::rp($r['biaya']) . '**.', 'info')
        ];

        if ((int)$r['lewat'] > 0) {
            $poin[] = self::p('**' . (int)$r['lewat'] . ' tagihan lewat tenggat.** Tindak lanjuti segera.', 'buruk');
        }

        if ((int)$r['minggu'] > 0) {
            $poin[] = self::p((int)$r['minggu'] . ' tagihan jatuh tempo dalam 7 hari ke depan.', 'perhatian');
        }

        $tabel = null;

        if ($rinci) {
            $tabel = ['kolom' => ['Tagihan', 'Pihak / Telepon', 'Jenis', 'Sisa', 'Tenggat'], 'rata' => ['l', 'l', 'l', 'r', 'l'], 'baris' => []];

            foreach ($rinci as $x) {
                $s = (int)$x['selisih'];
                $tabel['baris'][] = [
                    (string)$x['nama_tagihan'],
                    trim((string)($x['pihak'] ?? '') . ((string)($x['nomor_telepon'] ?? '') !== '' ? ' / ' . $x['nomor_telepon'] : '')) ?: '-',
                    ['hutang' => 'Hutang', 'piutang' => 'Piutang', 'operasional' => 'Biaya'][(string)$x['jenis']] ?? (string)$x['jenis'],
                    self::rp($x['sisa_nominal']),
                    $x['tenggat_waktu'] . ($s < 0 ? ' (lewat ' . abs($s) . ' hari)' : ($s === 0 ? ' (hari ini)' : ''))
                ];
            }
        }

        $ringkas = ((int)$r['lewat'] > 0)
            ? '**' . (int)$r['lewat'] . '** tagihan sudah lewat tenggat; hutang ' . self::rp($r['hutang']) . ', piutang ' . self::rp($r['piutang']) . '.'
            : 'Tidak ada tagihan yang lewat tenggat. Hutang ' . self::rp($r['hutang']) . ', piutang ' . self::rp($r['piutang']) . '.';

        return self::hasil('Tagihan, hutang, dan piutang', $ringkas, $poin, [
            'tabel' => $tabel,
            'saran' => ['Saldo semua akun', 'Pelanggan paling sering'],
            'tautan' => ['tagihan.php']
        ]);
    }

    /* ================================================================
       DAPUR & PESANAN
       ================================================================ */

    public function pesananAktif(): array
    {
        $st = $this->semua(
            "SELECT status_pesanan AS s, COUNT(*) AS n, MIN(tanggal) AS tertua
             FROM pemesanan WHERE toko_id = :toko AND status_pesanan IN ('menunggu', 'diproses') GROUP BY status_pesanan",
            [':toko' => $this->toko]
        );

        $n = ['menunggu' => 0, 'diproses' => 0];
        $tertua = null;

        foreach ($st as $r) {
            $n[(string)$r['s']] = (int)$r['n'];

            if ($tertua === null || (string)$r['tertua'] < $tertua) {
                $tertua = (string)$r['tertua'];
            }
        }

        $item = $this->semua(
            "SELECT MAX(d.nama_produk) AS nama,
                    SUM(CASE WHEN d.status_item = 'menunggu' THEN d.jumlah ELSE 0 END) AS menunggu,
                    SUM(CASE WHEN d.status_item = 'diproses' THEN d.jumlah ELSE 0 END) AS diproses
             FROM detail_pemesanan d
             JOIN pemesanan p ON p.id = d.pemesanan_id
             LEFT JOIN produk pr ON pr.id = d.produk_id
             WHERE p.toko_id = :toko AND p.status_pesanan IN ('menunggu', 'diproses') AND d.status_item IN ('menunggu', 'diproses')
             GROUP BY d.produk_id
             ORDER BY (SUM(CASE WHEN d.status_item = 'menunggu' THEN d.jumlah ELSE 0 END) + SUM(CASE WHEN d.status_item = 'diproses' THEN d.jumlah ELSE 0 END)) DESC
             LIMIT 12",
            [':toko' => $this->toko]
        );

        $tunggu = $tertua ? (int)round((time() - strtotime($tertua)) / 60) : 0;
        $poin = [self::p('Pesanan menunggu: **' . $n['menunggu'] . '**, sedang diproses: **' . $n['diproses'] . '**.', 'info')];

        if ($tertua) {
            $poin[] = self::p('Pesanan aktif tertua sudah menunggu **' . $tunggu . ' menit**.', $tunggu > 30 ? 'buruk' : ($tunggu > 15 ? 'perhatian' : 'baik'));
        }

        $tabel = null;

        if ($item) {
            $tabel = ['kolom' => ['Item', 'Menunggu', 'Dimasak'], 'rata' => ['l', 'r', 'r'], 'baris' => array_map(static fn ($r) => [(string)$r['nama'], self::angka($r['menunggu']), self::angka($r['diproses'])], $item)];
        }

        try {
            $bb = $this->satu(
                "SELECT COUNT(*) AS n FROM pemesanan p
                 LEFT JOIN transaksi t ON t.pemesanan_id = p.id
                 LEFT JOIN tagihan tg ON tg.pemesanan_id = p.id AND tg.jenis = 'piutang'
                 WHERE p.toko_id = :toko AND p.status_pesanan <> 'batal' AND t.id IS NULL AND tg.id IS NULL",
                [':toko' => $this->toko]
            );
            $poin[] = self::p('Pesanan yang belum dibayar & belum dicatat berhutang: **' . (int)($bb['n'] ?? 0) . '**.', (int)($bb['n'] ?? 0) > 0 ? 'perhatian' : 'baik');
        } catch (Throwable $e) {
            // tabel tagihan belum ada: lewati hitungan ini
        }

        $total = $n['menunggu'] + $n['diproses'];

        return self::hasil('Pesanan aktif di dapur', $total > 0 ? $total . ' pesanan sedang dikerjakan (' . $n['menunggu'] . ' menunggu, ' . $n['diproses'] . ' diproses).' : 'Tidak ada pesanan aktif. Dapur sedang kosong.', $poin, [
            'tabel' => $tabel,
            'saran' => ['Kecepatan dapur 7 hari terakhir', 'Stok yang akan habis'],
            'tautan' => ['daftar_pesanan.php']
        ]);
    }

    public function kecepatanDapur(array $p, int $n): array
    {
        $akhir = self::akhir($p['sampai']);

        $r = $this->satu(
            "SELECT COUNT(*) AS n,
                    AVG(TIMESTAMPDIFF(SECOND, tanggal, diproses_pada)) / 60 AS tunggu,
                    AVG(CASE WHEN selesai_pada IS NOT NULL THEN TIMESTAMPDIFF(SECOND, diproses_pada, selesai_pada) END) / 60 AS masak,
                    AVG(CASE WHEN selesai_pada IS NOT NULL THEN TIMESTAMPDIFF(SECOND, tanggal, selesai_pada) END) / 60 AS total
             FROM pemesanan
             WHERE toko_id = :toko AND diproses_pada IS NOT NULL AND status_pesanan <> 'batal' AND tanggal >= :dari AND tanggal < :akhir",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        if ((int)($r['n'] ?? 0) === 0) {
            return self::hasil('Kecepatan dapur', 'Belum ada pesanan yang diproses ' . $p['label'] . '.', [], ['tautan' => ['daftar_pesanan.php']]);
        }

        $item = $this->semua(
            "SELECT MAX(d.nama_produk) AS nama, COUNT(*) AS n,
                    AVG(TIMESTAMPDIFF(SECOND, d.diproses_pada, d.selesai_pada)) / 60 AS menit
             FROM detail_pemesanan d
             JOIN pemesanan p ON p.id = d.pemesanan_id
             LEFT JOIN produk pr ON pr.id = d.produk_id
             WHERE p.toko_id = :toko AND d.diproses_pada IS NOT NULL AND d.selesai_pada IS NOT NULL
               AND p.tanggal >= :dari AND p.tanggal < :akhir
             GROUP BY d.produk_id HAVING COUNT(*) >= 1
             ORDER BY menit DESC LIMIT " . (int)$n,
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $tunggu = (float)$r['tunggu'];
        $poin = [
            self::p('Rata-rata menunggu sebelum diproses: **' . self::angka($tunggu, 1) . ' menit**.', $tunggu > 10 ? 'perhatian' : 'baik'),
            self::p('Rata-rata waktu memasak (diproses sampai selesai): **' . self::angka((float)$r['masak'], 1) . ' menit**.', 'info'),
            self::p('Rata-rata total dari dipesan sampai selesai: **' . self::angka((float)$r['total'], 1) . ' menit**.', (float)$r['total'] > 30 ? 'perhatian' : 'baik')
        ];

        if ($tunggu > 10) {
            $poin[] = self::p('Pesanan lama menunggu sebelum dimulai. Pertimbangkan menambah tenaga di jam ramai atau memakai tampilan Per Item di Daftar Pesanan.', 'perhatian');
        }

        $tabel = null;

        if ($item) {
            $tabel = ['kolom' => ['#', 'Menu', 'Dikerjakan', 'Rata-rata'], 'rata' => ['l', 'l', 'r', 'r'], 'baris' => []];

            foreach ($item as $i => $x) {
                $tabel['baris'][] = [(string)($i + 1), (string)$x['nama'], self::angka($x['n']) . 'x', self::angka((float)$x['menit'], 1) . ' menit'];
            }
        }

        return self::hasil('Kecepatan dapur (' . $p['label'] . ')', 'Rata-rata pesanan selesai dalam **' . self::angka((float)$r['total'], 1) . ' menit** (' . (int)$r['n'] . ' pesanan).', $poin, [
            'tabel' => $tabel,
            'saran' => ['Pesanan aktif sekarang', 'Jam dan hari paling ramai'],
            'tautan' => ['daftar_pesanan.php']
        ]);
    }

    /* ================================================================
       PELANGGAN, STAF, PAKET
       ================================================================ */

    public function feedback(array $p): array
    {
        $akhir = self::akhir($p['sampai']);

        $r = $this->satu(
            "SELECT COUNT(*) AS n, COALESCE(AVG(f.bintang), 0) AS rata,
                    COALESCE(SUM(f.bintang = 5), 0) AS b5, COALESCE(SUM(f.bintang = 4), 0) AS b4, COALESCE(SUM(f.bintang = 3), 0) AS b3,
                    COALESCE(SUM(f.bintang = 2), 0) AS b2, COALESCE(SUM(f.bintang = 1), 0) AS b1
             FROM ulasan_pelanggan f JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE p.toko_id = :toko AND f.dibuat_pada >= :dari AND f.dibuat_pada < :akhir",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        $n = (int)($r['n'] ?? 0);

        if ($n === 0) {
            return self::hasil('Rating pelanggan', 'Belum ada penilaian ' . $p['label'] . '.', [self::p('Pesanan yang sudah selesai dan dibayar bisa dinilai lewat Panggil & Rating di Kasir, atau oleh pelanggan QR Order sendiri.', 'info')], ['tautan' => ['feedback.php', 'kasir.php']]);
        }

        $lalu = $this->satu(
            "SELECT COALESCE(AVG(f.bintang), 0) AS rata, COUNT(*) AS n FROM ulasan_pelanggan f JOIN pemesanan p ON p.id = f.pemesanan_id
             WHERE p.toko_id = :toko AND f.dibuat_pada >= :dari AND f.dibuat_pada < :akhir",
            [':toko' => $this->toko, ':dari' => $p['sebelum_dari'], ':akhir' => self::akhir($p['sebelum_sampai'])]
        );

        $rata = (float)$r['rata'];
        $poin = [self::p('Rata-rata **' . self::angka($rata, 2) . ' / 5** dari ' . $n . ' penilaian.' . ((int)$lalu['n'] > 0 ? ' Periode sebelumnya ' . self::angka((float)$lalu['rata'], 2) . '.' : ''), $rata >= 4.3 ? 'baik' : ($rata >= 3.5 ? 'info' : 'buruk'))];
        $poin[] = self::p('Sebaran: 5★ ' . (int)$r['b5'] . ', 4★ ' . (int)$r['b4'] . ', 3★ ' . (int)$r['b3'] . ', 2★ ' . (int)$r['b2'] . ', 1★ ' . (int)$r['b1'] . '.', 'info');

        $rendah = $this->semua(
            "SELECT pl.nama AS nama_pelanggan, f.bintang, f.komentar, f.dibuat_pada FROM ulasan_pelanggan f JOIN pemesanan p ON p.id = f.pemesanan_id
             LEFT JOIN pelanggan pl ON pl.id = p.pelanggan_id
             WHERE p.toko_id = :toko AND f.bintang <= 2 AND f.dibuat_pada >= :dari AND f.dibuat_pada < :akhir ORDER BY f.id DESC LIMIT 5",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );

        foreach ($rendah as $x) {
            $poin[] = self::p('Perlu perhatian: ' . $x['nama_pelanggan'] . ' memberi ' . (int)$x['bintang'] . '★' . ((string)$x['komentar'] !== '' ? ' - "' . $x['komentar'] . '"' : '') . ' (' . substr((string)$x['dibuat_pada'], 0, 10) . ').', 'buruk');
        }

        return self::hasil('Rating pelanggan (' . $p['label'] . ')', 'Rating rata-rata **' . self::angka($rata, 2) . ' / 5** dari ' . $n . ' penilaian.', $poin, [
            'grafik' => ['judul' => 'Jumlah per bintang', 'label' => ['1★', '2★', '3★', '4★', '5★'], 'nilai' => [(float)$r['b1'], (float)$r['b2'], (float)$r['b3'], (float)$r['b4'], (float)$r['b5']], 'satuan' => 'n'],
            'saran' => ['Kecepatan dapur', 'Pembatalan pesanan'],
            'tautan' => ['feedback.php']
        ]);
    }

    public function paket(array $profil, bool $pemilik): array
    {
        $kode = PaketService::normalisasi($profil['paket'] ?? null);
        $label = PaketService::label($kode);
        $poin = [];
        $fitur = [
            PaketService::FITUR_QR_ORDER => 'QR Order',
            PaketService::FITUR_RIWAYAT => 'Halaman riwayat (transaksi, mutasi kas, stok)',
            PaketService::FITUR_MULTI_KASIR => 'Staf & multi kasir',
            PaketService::FITUR_DASHBOARD_GABUNGAN => 'Dashboard gabungan multi cabang',
            PaketService::FITUR_PENJAGA_PUSAT => 'Penjaga Pusat (tidak tersedia di Bisnis)'
        ];

        $poin[] = self::p('Paket Anda: **' . $label . '**' . ($kode === 'custom' ? ' (daftar halaman diatur admin).' : ' (' . (PaketService::harga($kode) > 0 ? self::rp(PaketService::harga($kode)) . '/bulan' : 'gratis') . ').'), 'info');

        if ($kode !== 'custom') {
            $batas = PaketService::batasTransaksiHarian($kode);
            $poin[] = self::p('Batas transaksi harian: ' . ($batas === null ? 'tanpa batas' : self::angka($batas) . ' per hari') . '; jumlah toko maksimum: ' . PaketService::maksToko($kode, (int)($profil['batas_toko'] ?? 0)) . '.', 'info');

            if ($batas !== null) {
                $hari = $this->satu(
                    "SELECT COUNT(*) AS n FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id
                     WHERE p.toko_id = :toko AND t.tanggal_transaksi >= CURDATE() AND t.tanggal_transaksi < (CURDATE() + INTERVAL 1 DAY)",
                    [':toko' => $this->toko]
                );
                $dipakai = (int)($hari['n'] ?? 0);
                $poin[] = self::p('Transaksi hari ini: **' . $dipakai . ' / ' . $batas . '**.', $dipakai >= $batas * 0.8 ? 'perhatian' : 'baik');
            }
        }

        $tabel = ['kolom' => array_merge(['Fitur'], array_map(static fn ($k) => PaketService::label($k), ['free', 'starter', 'premium', 'bisnis', 'enterprise'])), 'rata' => ['l', 'l', 'l', 'l', 'l', 'l'], 'baris' => []];

        $tabel['baris'][] = array_merge(['Harga / bulan'], array_map(static fn ($k) => PaketService::harga($k) > 0 ? self::rp(PaketService::harga($k)) : 'Gratis', ['free', 'starter', 'premium', 'bisnis', 'enterprise']));
        $tabel['baris'][] = array_merge(['Jumlah toko'], array_map(static fn ($k) => (string)PaketService::maksToko($k), ['free', 'starter', 'premium', 'bisnis', 'enterprise']));
        $tabel['baris'][] = array_merge(['Transaksi / hari'], array_map(static fn ($k) => PaketService::batasTransaksiHarian($k) === null ? 'Tanpa batas' : (string)PaketService::batasTransaksiHarian($k), ['free', 'starter', 'premium', 'bisnis', 'enterprise']));

        foreach ($fitur as $kunci => $nama) {
            $tabel['baris'][] = array_merge([$nama], array_map(static fn ($k) => PaketService::punyaFitur($k, $kunci) ? 'Ya' : '-', ['free', 'starter', 'premium', 'bisnis', 'enterprise']));

            if ($kode !== 'custom') {
                $poin[] = self::p($nama . ': ' . (PaketService::punyaFitur($kode, $kunci) ? 'tersedia' : 'belum tersedia di paket Anda'), PaketService::punyaFitur($kode, $kunci) ? 'baik' : 'info');
            }
        }

        if ($pemilik && $kode !== 'custom' && $kode !== 'enterprise') {
            $poin[] = self::p('Butuh fitur yang terkunci? Hubungi tim RINFIS lewat tombol WhatsApp di halaman ini untuk upgrade; data toko tetap utuh saat ganti paket.', 'info');
        }

        return self::hasil('Paket & fitur', 'Anda memakai paket **' . $label . '**.', $poin, ['tabel' => $tabel, 'saran' => ['Cara kerja QR Order', 'Cara mengatur akses staf'], 'tautan' => []]);
    }

    /** @param array<int,array<string,mixed>> $staf hasil StafService::daftar() */
    public function staf(array $staf, array $p): array
    {
        if (!$staf) {
            return self::hasil('Staf', 'Belum ada staf di toko ini.', [self::p('Tambahkan staf di Manajemen Staf (paket Bisnis ke atas) dan atur akses halamannya.', 'info')], ['tautan' => ['staf.php']]);
        }

        $akhir = self::akhir($p['sampai']);
        $aktivitas = $this->semua(
            "SELECT r.pengguna_id, COUNT(*) AS n FROM riwayat_pemesanan r JOIN pemesanan p ON p.id = r.pemesanan_id
             WHERE p.toko_id = :toko AND r.pengguna_id IS NOT NULL AND r.dibuat_pada >= :dari AND r.dibuat_pada < :akhir GROUP BY r.pengguna_id",
            [':toko' => $this->toko, ':dari' => $p['dari'], ':akhir' => $akhir]
        );
        $peta = [];

        foreach ($aktivitas as $a) {
            $peta[(int)$a['pengguna_id']] = (int)$a['n'];
        }

        $tabel = ['kolom' => ['Nama', 'Peran', 'Status', 'Akses halaman', 'Aksi tercatat'], 'rata' => ['l', 'l', 'l', 'l', 'r'], 'baris' => []];
        $aktifN = 0;
        $kustom = 0;

        foreach ($staf as $s) {
            $berkas = $s['akses_berkas'] ?? [];

            if (($s['status_akun'] ?? '') === 'aktif') {
                $aktifN++;
            }

            if ($berkas) {
                $kustom++;
            }

            $tabel['baris'][] = [
                (string)$s['nama'],
                ['karyawan' => 'Karyawan', 'owner_cabang' => 'Owner Cabang', 'penjaga_pusat' => 'Penjaga Pusat'][(string)$s['role']] ?? (string)$s['role'],
                (string)$s['status_akun'],
                $berkas ? 'Diatur sendiri (' . count($berkas) . ' halaman)' : 'Bawaan peran',
                self::angka($peta[(int)$s['id']] ?? 0)
            ];
        }

        return self::hasil('Staf (' . $p['label'] . ')', count($staf) . ' staf, ' . $aktifN . ' aktif; ' . $kustom . ' memakai akses halaman yang diatur sendiri.', [
            self::p('"Aksi tercatat" = jumlah catatan di riwayat pemesanan oleh staf itu pada ' . $p['label'] . ' (pesanan dibuat, diproses, selesai, dibayar, dsb.).', 'info')
        ], ['tabel' => $tabel, 'saran' => ['Cara mengatur akses staf'], 'tautan' => ['staf.php']]);
    }

    /* ================================================================
       RINGKASAN (INSIGHT OTOMATIS)
       ================================================================ */

    public function ringkasan(array $profil): array
    {
        $poin = [];
        $hariIni = date('Y-m-d');
        $kemarin = date('Y-m-d', strtotime('-1 day'));

        $a = $this->penjualan($hariIni, $hariIni);
        $b = $this->penjualan($kemarin, $kemarin);
        $u = self::ubah($a['total'], $b['total']);
        $poin[] = self::p('Penjualan hari ini **' . self::rp($a['total']) . '** (' . $a['n'] . ' transaksi); kemarin ' . self::rp($b['total']) . ' (' . $u['teks'] . ').', $a['total'] > 0 ? $u['k'] : 'info');

        if ($this->riwayat) {
            $m7 = RifaPemahaman::bangunPeriode('7_hari', new DateTime($hariIni));
            $k = $this->penjualan($m7['dari'], $m7['sampai']);
            $l = $this->penjualan($m7['sebelum_dari'], $m7['sebelum_sampai']);
            $uu = self::ubah($k['total'], $l['total']);
            $poin[] = self::p('7 hari terakhir **' . self::rp($k['total']) . '**, ' . $uu['teks'] . ' dibanding 7 hari sebelumnya (' . self::rp($l['total']) . ').', $uu['k']);
        }

        $aktif = $this->satu("SELECT COUNT(*) AS n FROM pemesanan WHERE toko_id = :toko AND status_pesanan IN ('menunggu', 'diproses')", [':toko' => $this->toko]);

        if ((int)($aktif['n'] ?? 0) > 0) {
            $poin[] = self::p((int)$aktif['n'] . ' pesanan sedang aktif di dapur.', 'info');
        }

        $stok = $this->stokMenipis(50);
        $barisStok = $stok['tabel']['baris'] ?? [];

        if ($barisStok) {
            $nama = array_slice(array_map(static fn ($r) => (string)$r[0], $barisStok), 0, 4);
            $poin[] = self::p('**' . count($barisStok) . ' bahan** perlu diisi: ' . implode(', ', $nama) . (count($barisStok) > 4 ? ', dll.' : '.'), 'buruk');
        } elseif (strpos($stok['ringkas'], 'Ada') === 0) {
            $poin[] = self::p($stok['ringkas'], 'buruk');
        } else {
            $poin[] = self::p('Stok bahan aman.', 'baik');
        }

        try {
            $t = $this->satu(
                "SELECT COALESCE(SUM(CASE WHEN status <> 'lunas' AND tenggat_waktu < CURDATE() THEN 1 ELSE 0 END), 0) AS lewat,
                        COALESCE(SUM(CASE WHEN jenis = 'piutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS piutang,
                        COALESCE(SUM(CASE WHEN jenis = 'hutang' AND status <> 'lunas' THEN sisa_nominal ELSE 0 END), 0) AS hutang
                 FROM tagihan WHERE toko_id = :toko",
                [':toko' => $this->toko]
            );

            if ((int)$t['lewat'] > 0) {
                $poin[] = self::p('**' . (int)$t['lewat'] . ' tagihan lewat tenggat** (hutang ' . self::rp($t['hutang']) . ', piutang ' . self::rp($t['piutang']) . ').', 'buruk');
            } elseif ((float)$t['piutang'] > 0 || (float)$t['hutang'] > 0) {
                $poin[] = self::p('Hutang ' . self::rp($t['hutang']) . ' dan piutang ' . self::rp($t['piutang']) . ' masih berjalan, belum ada yang lewat tenggat.', 'info');
            }
        } catch (Throwable $e) {
            // migrasi tagihan belum dijalankan
        }

        if ($this->riwayat) {
            $p30 = RifaPemahaman::bangunPeriode('n_hari:30', new DateTime($hariIni));
            $f = $this->satu(
                "SELECT COUNT(*) AS n, COALESCE(AVG(f.bintang), 0) AS rata FROM ulasan_pelanggan f JOIN pemesanan p ON p.id = f.pemesanan_id
                 WHERE p.toko_id = :toko AND f.dibuat_pada >= :dari AND f.dibuat_pada < :akhir",
                [':toko' => $this->toko, ':dari' => $p30['dari'], ':akhir' => self::akhir($p30['sampai'])]
            );

            if ((int)$f['n'] > 0) {
                $poin[] = self::p('Rating 30 hari terakhir **' . self::angka((float)$f['rata'], 2) . ' / 5** (' . (int)$f['n'] . ' penilaian).', (float)$f['rata'] >= 4.3 ? 'baik' : ((float)$f['rata'] >= 3.5 ? 'info' : 'buruk'));
            }

            $sepi = $this->produkSepi($p30, 3);
            $nol = $sepi['poin'][0]['t'] ?? '';

            if ($nol !== '' && strpos($nol, '**tidak terjual sama sekali**') !== false && strpos($nol, '0 dari') !== 0) {
                $poin[] = self::p(str_replace('**', '', $nol), 'perhatian');
            }

            $top = $this->produkTerlaris(RifaPemahaman::bangunPeriode('7_hari', new DateTime($hariIni)), 3);
            $tabel = $top['tabel']['baris'] ?? [];

            if ($tabel) {
                $poin[] = self::p('Terlaris 7 hari: ' . implode(', ', array_map(static fn ($r) => $r[1] . ' (' . $r[2] . ')', $tabel)) . '.', 'baik');
            }
        } else {
            $poin[] = self::p('Analisis tren, produk terlaris, dan rating periode panjang tersedia mulai paket Premium.', 'info');
        }

        $buruk = count(array_filter($poin, static fn ($x) => $x['k'] === 'buruk'));
        $perhatian = count(array_filter($poin, static fn ($x) => $x['k'] === 'perhatian'));

        return self::hasil(
            'Ringkasan toko hari ini',
            $buruk > 0 ? 'Ada **' . $buruk . ' hal mendesak**' . ($perhatian ? ' dan ' . $perhatian . ' yang perlu diperhatikan.' : '.') : ($perhatian > 0 ? 'Kondisi baik, dengan **' . $perhatian . '** hal yang perlu diperhatikan.' : 'Kondisi toko baik, tidak ada hal mendesak.'),
            $poin,
            ['saran' => ['Stok yang akan habis', 'Tagihan yang jatuh tempo', 'Omzet minggu ini', 'Produk terlaris 7 hari terakhir'], 'tautan' => ['kasir.php', 'daftar_pesanan.php']]
        );
    }
}
