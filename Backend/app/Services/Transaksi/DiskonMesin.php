<?php

namespace App\Services\Transaksi;

/**
 * Mesin hitung diskon (23-11-2026): fungsi MURNI tanpa database, supaya aturannya mudah dibaca dan diuji. DiskonService yang
 * mengambil aturan + info produk dari database lalu memanggil hitung().
 *
 * Semua uang dihitung dalam SEN (bilangan bulat; Rp 1 = 100 sen) agar tidak ada selisih pembulatan desimal; hasil diubah ke rupiah
 * di batas luar (hasilRupiah). Satu PORSI (satu unit) hanya mendapat SATU diskon: yang pertama mengklaimnya.
 *
 * URUTAN
 *   1. PAKET HARGA (tipe 'paket_harga'), diurutkan dari penghematan per paket terbesar (seri: id terkecil). Untuk tiap paket dihitung
 *      berapa paket LENGKAP yang bisa dibentuk dari porsi yang belum diklaim: min(porsi tersedia / porsi syarat) di semua produk
 *      syarat. Porsi paket diklaim dan harga seluruh paket dipaskan ke nilai paket (selisih = diskon, dibagi ke baris menurut porsi
 *      harga normalnya). Paket yang tidak lebih murah dari harga normal dilewati.
 *   2. DISKON LANGSUNG untuk porsi sisa: 'potongan_produk' dan 'bahan_baku_kritis'. Tiap baris memilih
 *      kandidat yang menghemat PALING BANYAK per porsi (seri: id terkecil) dan menerapkannya ke semua porsi sisa baris itu.
 *
 * SYARAT (item_diskon.jumlah_syarat)
 *   potongan_produk   : jumlah porsi produk itu di keranjang (semua baris produk itu dijumlah) minimal jumlah_syarat
 *   bahan_baku_kritis : tidak dipakai (produk yang resepnya memuat bahan itu langsung berhak)
 *   paket_harga       : porsi produk itu DALAM SATU PAKET
 *
 * POTONGAN per porsi: persen = harga x persen / 100 (dibulatkan ke sen terdekat), nominal = Rp tetap per porsi (tidak melebihi harga),
 * harga_pas = harga porsi menjadi nilai itu (tidak pernah menaikkan harga).
 *
 * Aturan yang masuk HARUS sudah disaring (aktif, dalam periode, hari berlaku); mesin tidak membaca jam.
 */
class DiskonMesin
{
    /**
     * @param array<int, array{id:int, nama:string, tipe:string, jenis:string, nilai:float, item:array<int, array{tipe:string, id:int, qty:int}>}> $aturan
     * @param array<int, array{kunci:mixed, produk_id:int, jumlah:int, harga:float}> $baris baris keranjang / pesanan
     * @param array<int, array{bahan:int[]}> $infoProduk produk_id => bahan baku yang dipakai resepnya
     * @return array{baris: array<string|int, array{diskon_id:?int, nominal:float, rincian:array<int, float>}>, total:float,
     *               ringkas: array<int, array{id:int, nama:string, nominal:float}>}
     */
    public static function hitung(array $aturan, array $baris, array $infoProduk): array
    {
        $n = count($baris);
        $harga = [];   // sen per porsi, per indeks baris
        $sisa = [];    // porsi yang belum diklaim diskon
        $nominal = []; // sen diskon terkumpul per baris
        $rincian = []; // per baris: id diskon => sen

        for ($i = 0; $i < $n; $i++) {
            $harga[$i] = (int)round($baris[$i]['harga'] * 100);
            $sisa[$i] = max(0, (int)$baris[$i]['jumlah']);
            $nominal[$i] = 0;
            $rincian[$i] = [];
        }

        // Jumlah porsi per produk (utuh, bukan sisa): dasar syarat minimal porsi.
        $porsiProduk = [];

        for ($i = 0; $i < $n; $i++) {
            $pid = (int)$baris[$i]['produk_id'];
            $porsiProduk[$pid] = ($porsiProduk[$pid] ?? 0) + $sisa[$i];
        }

        // ---- 1. PAKET HARGA
        $paket = [];

        foreach ($aturan as $a) {
            if ($a['tipe'] === 'paket_harga') {
                $a['komponen'] = self::komponenPaket($a['item']);
                $a['hemat'] = self::hematPerPaket($a, $baris, $harga);
                $paket[] = $a;
            }
        }

        usort($paket, static function (array $x, array $y): int {
            if ($x['hemat'] !== $y['hemat']) {
                return $y['hemat'] <=> $x['hemat'];
            }

            return $x['id'] <=> $y['id'];
        });

        foreach ($paket as $a) {
            if (!$a['komponen'] || $a['hemat'] <= 0) {
                continue;
            }

            // Jumlah paket lengkap yang bisa dibentuk dari porsi yang belum diklaim.
            $jumlahPaket = null;

            foreach ($a['komponen'] as $pid => $qty) {
                $tersedia = 0;

                for ($i = 0; $i < $n; $i++) {
                    if ((int)$baris[$i]['produk_id'] === $pid) {
                        $tersedia += $sisa[$i];
                    }
                }

                $dapat = intdiv($tersedia, $qty);
                $jumlahPaket = $jumlahPaket === null ? $dapat : min($jumlahPaket, $dapat);
            }

            if ($jumlahPaket === null || $jumlahPaket <= 0) {
                continue;
            }

            // Ambil porsi dari baris menurut urutan, hitung harga normal yang diambil.
            $ambil = [];
            $normal = 0;

            foreach ($a['komponen'] as $pid => $qty) {
                $butuh = $jumlahPaket * $qty;

                for ($i = 0; $i < $n && $butuh > 0; $i++) {
                    if ((int)$baris[$i]['produk_id'] !== $pid || $sisa[$i] <= 0) {
                        continue;
                    }

                    $pakai = min($butuh, $sisa[$i]);
                    $ambil[$i] = ($ambil[$i] ?? 0) + $pakai;
                    $normal += $pakai * $harga[$i];
                    $butuh -= $pakai;
                }
            }

            $hargaPaket = (int)round($a['nilai'] * 100) * $jumlahPaket;

            if ($normal <= $hargaPaket) {
                continue;
            }

            $diskon = $normal - $hargaPaket;
            $terbagi = 0;
            $terakhir = null;

            foreach ($ambil as $i => $unit) {
                $terakhir = $i;
                $bagian = self::bagiProporsi($diskon, $unit * $harga[$i], $normal);
                $nominal[$i] += $bagian;
                $rincian[$i][$a['id']] = ($rincian[$i][$a['id']] ?? 0) + $bagian;
                $terbagi += $bagian;
                $sisa[$i] -= $unit;
            }

            // Selisih pembulatan (kurang dari jumlah baris sen) dikembalikan ke / diambil dari baris terakhir, supaya jumlahnya pas.
            if ($terakhir !== null && $terbagi !== $diskon) {
                $nominal[$terakhir] += $diskon - $terbagi;
                $rincian[$terakhir][$a['id']] += $diskon - $terbagi;
            }
        }

        // ---- 2. DISKON LANGSUNG untuk porsi sisa
        for ($i = 0; $i < $n; $i++) {
            if ($sisa[$i] <= 0) {
                continue;
            }

            $pid = (int)$baris[$i]['produk_id'];
            $bahan = $infoProduk[$pid]['bahan'] ?? [];
            $terbaik = null;
            $hematTerbaik = 0;

            foreach ($aturan as $a) {
                if ($a['tipe'] === 'paket_harga' || !self::berhak($a, $pid, $bahan, $porsiProduk)) {
                    continue;
                }

                $hemat = self::hematPerPorsi($a['jenis'], $a['nilai'], $harga[$i]);

                if ($hemat > $hematTerbaik || ($hemat === $hematTerbaik && $hemat > 0 && $terbaik !== null && $a['id'] < $terbaik['id'])) {
                    $terbaik = $a;
                    $hematTerbaik = $hemat;
                }
            }

            if ($terbaik !== null && $hematTerbaik > 0) {
                $potong = $hematTerbaik * $sisa[$i];
                $nominal[$i] += $potong;
                $rincian[$i][$terbaik['id']] = ($rincian[$i][$terbaik['id']] ?? 0) + $potong;
                $sisa[$i] = 0;
            }
        }

        // ---- Hasil: tidak ada baris yang diskonnya melebihi harga normalnya.
        $hasilBaris = [];
        $ringkas = [];
        $namaAturan = [];
        $total = 0;

        foreach ($aturan as $a) {
            $namaAturan[$a['id']] = $a['nama'];
        }

        for ($i = 0; $i < $n; $i++) {
            $maks = $harga[$i] * max(0, (int)$baris[$i]['jumlah']);

            if ($nominal[$i] > $maks) {
                $nominal[$i] = $maks;
            }

            $utama = null;
            $terbesar = -1;

            foreach ($rincian[$i] as $id => $sen) {
                if ($sen > $terbesar || ($sen === $terbesar && $id < $utama)) {
                    $utama = $id;
                    $terbesar = $sen;
                }

                if (!isset($ringkas[$id])) {
                    $ringkas[$id] = ['id' => $id, 'nama' => $namaAturan[$id] ?? '', 'nominal' => 0];
                }

                $ringkas[$id]['nominal'] += $sen;
            }

            $hasilBaris[$baris[$i]['kunci']] = [
                'diskon_id' => $nominal[$i] > 0 ? $utama : null,
                'nominal' => self::hasilRupiah($nominal[$i]),
                'rincian' => array_map([self::class, 'hasilRupiah'], $nominal[$i] > 0 ? $rincian[$i] : [])
            ];
            $total += $nominal[$i];
        }

        foreach ($ringkas as $id => $r) {
            $ringkas[$id]['nominal'] = self::hasilRupiah($r['nominal']);
        }

        ksort($ringkas);

        return ['baris' => $hasilBaris, 'total' => self::hasilRupiah($total), 'ringkas' => $ringkas];
    }

    /** floor($diskon x $bagian / $normal) tanpa melewati batas bilangan bulat PHP (jatuh ke pecahan hanya untuk angka sangat besar). */
    private static function bagiProporsi(int $diskon, int $bagian, int $normal): int
    {
        if ($diskon <= 0 || $bagian <= 0) {
            return 0;
        }

        if ($bagian <= intdiv(PHP_INT_MAX, $diskon)) {
            return intdiv($diskon * $bagian, $normal);
        }

        return (int)floor($diskon * ($bagian / $normal));
    }

    /** Sen -> rupiah (dua desimal). */
    public static function hasilRupiah(int $sen): float
    {
        return round($sen / 100, 2);
    }

    /** Penghematan sen per SATU porsi seharga $hargaSen untuk potongan $jenis bernilai $nilai. */
    public static function hematPerPorsi(string $jenis, float $nilai, int $hargaSen): int
    {
        if ($hargaSen <= 0 || $nilai <= 0) {
            return 0;
        }

        if ($jenis === 'persen') {
            return min($hargaSen, (int)round($hargaSen * min(100.0, $nilai) / 100));
        }

        $nilaiSen = (int)round($nilai * 100);

        if ($jenis === 'nominal') {
            return min($hargaSen, $nilaiSen);
        }

        // harga_pas: harga porsi menjadi $nilai; tidak pernah menaikkan harga.
        return max(0, $hargaSen - $nilaiSen);
    }

    /** Komponen paket: produk_id => porsi per paket (item bertipe produk, porsi yang sama dijumlah). @return array<int,int> */
    private static function komponenPaket(array $item): array
    {
        $komponen = [];

        foreach ($item as $it) {
            if ($it['tipe'] === 'produk' && $it['qty'] > 0) {
                $komponen[(int)$it['id']] = ($komponen[(int)$it['id']] ?? 0) + (int)$it['qty'];
            }
        }

        return $komponen;
    }

    /**
     * Perkiraan penghematan sen untuk SATU paket (dasar pengurutan): harga normal komponen (harga baris pertama tiap produk)
     * dikurangi harga paket. 0 bila ada komponen yang tidak ada di keranjang.
     */
    private static function hematPerPaket(array $a, array $baris, array $harga): int
    {
        $normal = 0;

        foreach ($a['komponen'] as $pid => $qty) {
            $ketemu = false;

            for ($i = 0, $n = count($baris); $i < $n; $i++) {
                if ((int)$baris[$i]['produk_id'] === $pid) {
                    $normal += $qty * $harga[$i];
                    $ketemu = true;
                    break;
                }
            }

            if (!$ketemu) {
                return 0;
            }
        }

        return max(0, $normal - (int)round($a['nilai'] * 100));
    }

    /** Apakah aturan langsung $a berlaku untuk produk $pid (bahan $bahan) dengan porsi di keranjang yang ada. */
    private static function berhak(array $a, int $pid, array $bahan, array $porsiProduk): bool
    {
        foreach ($a['item'] as $it) {
            if ($a['tipe'] === 'potongan_produk' && $it['tipe'] === 'produk' && (int)$it['id'] === $pid) {
                if (($porsiProduk[$pid] ?? 0) >= max(1, (int)$it['qty'])) {
                    return true;
                }
            }

            if ($a['tipe'] === 'bahan_baku_kritis' && $it['tipe'] === 'bahan_baku' && in_array((int)$it['id'], $bahan, true)) {
                return true;
            }
        }

        return false;
    }
}
