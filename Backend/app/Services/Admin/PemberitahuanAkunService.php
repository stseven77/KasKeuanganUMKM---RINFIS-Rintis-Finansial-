<?php

namespace App\Services\Admin;

use App\Services\Akses\PaketService;
use App\Services\Email\PengirimEmail;
use App\Services\Email\TemplateEmail;

/**
 * Email pemberitahuan ke pengguna saat admin mengubah peran atau paket akunnya (24-11-2026).
 *
 * Dipanggil SETELAH perubahan tersimpan di database. Kegagalan email tidak pernah melempar galat
 * dan tidak membatalkan perubahan: hasilnya dikembalikan sebagai status (terkirim / gagal / dilewati)
 * dan admin diberi tahu di layar.
 *
 * Yang dianggap perubahan:
 *   - peran berbeda (users.role);
 *   - paket owner berbeda (free, starter, premium, bisnis, enterprise, custom; NULL dibaca free);
 *   - paket custom yang sama tetapi batas toko atau daftar halamannya berubah.
 * Tidak ada perubahan -> dilewati (tidak mengirim email kosong). Akun nonaktif dan alamat email
 * yang formatnya salah juga dilewati.
 *
 * Tombol uji admin ("Uji sebagai Owner" / "Kembali ke Admin") TIDAK memakai layanan ini: itu admin
 * mengubah akunnya sendiri dan email-nya hanya akan menjadi gangguan.
 */
class PemberitahuanAkunService
{
    public const LABEL_PERAN = [
        'super_admin' => 'Super Admin',
        'owner' => 'Owner Utama',
        'owner_cabang' => 'Owner Cabang',
        'karyawan' => 'Karyawan'
    ];

    public const TERKIRIM = 'terkirim';
    public const GAGAL = 'gagal';
    public const DILEWATI = 'dilewati';

    /** Paling banyak nama halaman yang dicantumkan di email paket custom (sisanya ditulis "dan N lainnya"). */
    private const MAKS_HALAMAN_DITULIS = 25;

    private PengirimEmail $pengirim;

    public function __construct(?PengirimEmail $pengirim = null)
    {
        $this->pengirim = $pengirim ?? new PengirimEmail();
    }

    public static function labelPeran(string $role): string
    {
        return self::LABEL_PERAN[$role] ?? ucfirst(str_replace('_', ' ', $role));
    }

    /**
     * Beri tahu pengguna bahwa peran / paket akunnya berubah.
     *
     * @param array $sebelum keadaan lama: nama, email, role, paket, batas_toko, status_akun,
     *                       halaman (string[] nama halaman yang diizinkan; hanya dipakai paket custom)
     * @param array $sesudah keadaan baru, bentuk sama
     * @param string $awalanSubjek teks di depan subjek (email uji memakai "[UJI] ")
     * @return array{status:string, alasan:string} status = TERKIRIM | GAGAL | DILEWATI; alasan siap tampil
     */
    public function perubahanAkun(array $sebelum, array $sesudah, string $awalanSubjek = ''): array
    {
        $beda = $this->bandingkan($sebelum, $sesudah);

        if (!$beda['peran'] && !$beda['paket'] && !$beda['custom']) {
            return ['status' => self::DILEWATI, 'alasan' => 'Tidak ada perubahan peran atau paket yang perlu diberitahukan.'];
        }

        if (($sesudah['status_akun'] ?? 'aktif') !== 'aktif') {
            return ['status' => self::DILEWATI, 'alasan' => 'Akun sedang nonaktif, jadi email tidak dikirim.'];
        }

        $email = trim((string)($sesudah['email'] ?? ''));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['status' => self::DILEWATI, 'alasan' => 'Alamat email akun tidak valid.'];
        }

        try {
            $isi = $this->susun($sebelum, $sesudah, $beda);
            $isi['subjek'] = $awalanSubjek . $isi['subjek'];

            $this->pengirim->kirim($email, (string)($sesudah['nama'] ?? ''), $isi['subjek'], $isi['html'], $isi['teks']);
            $this->pengirim->tutup();

            return ['status' => self::TERKIRIM, 'alasan' => 'Email pemberitahuan dikirim ke ' . $email . '.'];
        } catch (\Throwable $e) {
            $this->pengirim->tutup();

            // Penyebab asli (galat PHPMailer / galat PHP saat menyusun email) ditampilkan ke admin supaya mudah dilacak.
            // Pesan PHPMailer tidak memuat sandi. Dipotong agar layar tidak penuh.
            $asli = $e->getPrevious() ?? $e;
            $sebab = mb_substr(get_class($asli) . ': ' . $asli->getMessage(), 0, 220, 'UTF-8');
            error_log('PemberitahuanAkunService: ' . $sebab);

            return ['status' => self::GAGAL, 'alasan' => 'Email pemberitahuan ke ' . $email . ' gagal dikirim. Perubahan tetap tersimpan. Penyebab: ' . $sebab];
        }
    }

    /** @return array{peran:bool, paket:bool, custom:bool, paketLama:string, paketBaru:string, arah:string} */
    private function bandingkan(array $a, array $b): array
    {
        $paketLama = PaketService::normalisasi($a['paket'] ?? null);
        $paketBaru = PaketService::normalisasi($b['paket'] ?? null);
        $owner = ($b['role'] ?? '') === 'owner';

        $halamanLama = array_values(array_map('strval', (array)($a['halaman'] ?? [])));
        $halamanBaru = array_values(array_map('strval', (array)($b['halaman'] ?? [])));
        sort($halamanLama);
        sort($halamanBaru);

        $customBeda = $owner && $paketLama === 'custom' && $paketBaru === 'custom'
            && ((int)($a['batas_toko'] ?? 0) !== (int)($b['batas_toko'] ?? 0) || $halamanLama !== $halamanBaru);

        $paketBeda = $owner && $paketLama !== $paketBaru;

        return [
            'peran' => ($a['role'] ?? '') !== ($b['role'] ?? ''),
            'paket' => $paketBeda,
            'custom' => $customBeda,
            'paketLama' => $paketLama,
            'paketBaru' => $paketBaru,
            'arah' => $paketBeda ? $this->arahPaket($paketLama, $paketBaru) : ''
        ];
    }

    /**
     * Naik atau turun menurut urutan PaketService::SEMUA (free < starter < premium < bisnis < enterprise).
     * 'custom' tidak punya tingkat (isinya diatur per akun), jadi perpindahan dari / ke custom bernilai netral ('').
     *
     * @return string 'naik' | 'turun' | ''
     */
    private function arahPaket(string $lama, string $baru): string
    {
        if ($lama === 'custom' || $baru === 'custom') {
            return '';
        }

        $urutan = array_values(array_diff(PaketService::SEMUA, ['custom']));
        $iLama = array_search($lama, $urutan, true);
        $iBaru = array_search($baru, $urutan, true);

        if ($iLama === false || $iBaru === false || $iLama === $iBaru) {
            return '';
        }

        return $iBaru > $iLama ? 'naik' : 'turun';
    }

    /** @return array{subjek:string, html:string, teks:string} */
    private function susun(array $a, array $b, array $beda): array
    {
        $owner = ($b['role'] ?? '') === 'owner';
        $nama = trim((string)($b['nama'] ?? ''));
        $email = (string)($b['email'] ?? '');

        if ($beda['peran'] && $beda['paket']) {
            $subjek = 'Peran dan paket akun RINFIS Anda diubah';
            $yangDiubah = 'peran dan paket';
        } elseif ($beda['peran']) {
            $subjek = 'Peran akun RINFIS Anda diubah';
            $yangDiubah = 'peran';
        } elseif ($beda['paket']) {
            $subjek = $beda['arah'] === 'naik'
                ? 'Selamat! Paket akun RINFIS Anda naik ke ' . PaketService::label($beda['paketBaru'])
                : 'Paket akun RINFIS Anda diubah';
            $yangDiubah = 'paket';
        } else {
            $subjek = 'Pengaturan paket Custom akun RINFIS Anda diperbarui';
            $yangDiubah = 'pengaturan paket Custom';
        }

        // Rincian perubahan: [label, nilai].
        $perubahan = [];

        if ($beda['peran']) {
            $perubahan[] = ['Peran', self::labelPeran((string)($a['role'] ?? '')) . ' → ' . self::labelPeran((string)($b['role'] ?? ''))];
        }

        if ($beda['paket']) {
            $perubahan[] = ['Paket', PaketService::label($beda['paketLama']) . ' → ' . PaketService::label($beda['paketBaru'])];
        }

        // Rincian paket baru (hanya owner). Custom: batas toko + halaman; selain itu: harga, toko, transaksi, fitur.
        $rincian = [];

        if ($owner && ($beda['paket'] || $beda['peran'] || $beda['custom'])) {
            $paket = $beda['paketBaru'];

            if ($paket === 'custom') {
                $rincian[] = ['Batas jumlah toko', (string)PaketService::maksToko('custom', (int)($b['batas_toko'] ?? 0)) . ' toko'];
                $rincian[] = ['Halaman yang dapat dibuka', $this->daftarHalaman((array)($b['halaman'] ?? []))];
            } else {
                $harga = PaketService::harga($paket);
                $batas = PaketService::batasTransaksiHarian($paket);

                $rincian[] = ['Harga', $harga === 0 ? 'Gratis' : 'Rp' . number_format($harga, 0, ',', '.') . ' / bulan'];
                $rincian[] = ['Jumlah toko', PaketService::maksToko($paket) . ' toko'];
                $rincian[] = ['Transaksi kasir', $batas === null ? 'Tanpa batas' : $batas . ' transaksi / hari'];
                $rincian[] = ['Fitur', $this->daftarFitur($paket)];
            }
        }

        // Kalimat pembuka menurut arah perubahan paket. UBAH KALIMAT DI SINI bila ingin bahasa lain.
        $namaLama = PaketService::label($beda['paketLama']);
        $namaBaru = PaketService::label($beda['paketBaru']);

        if ($beda['paket'] && !$beda['peran'] && $beda['arah'] === 'naik') {
            $pembuka = 'Selamat! Paket akun Anda naik dari ' . $namaLama . ' menjadi ' . $namaBaru
                . '. Terima kasih telah mempercayai RINFIS; fitur paket baru Anda sudah bisa dipakai mulai sekarang.';
        } elseif ($beda['paket'] && !$beda['peran'] && $beda['arah'] === 'turun') {
            $pembuka = 'Sesuai perjanjian, paket akun Anda diubah dari ' . $namaLama . ' menjadi ' . $namaBaru
                . '. Menu dan fitur kini mengikuti paket baru tersebut.';
        } else {
            $pembuka = 'Administrator RINFIS baru saja mengubah ' . $yangDiubah . ' akun Anda (' . $email . ').';
        }

        $waktu = date('d-m-Y H:i');
        $kaki = 'Jika Anda tidak mengharapkan perubahan ini, balas email ini atau hubungi admin RINFIS. Diubah pada ' . $waktu . ' (waktu server).';

        $html = '<p style="margin:0 0 14px;line-height:1.6">Halo, <strong>' . TemplateEmail::h($nama !== '' ? $nama : 'pengguna RINFIS') . '</strong>.</p>'
            . '<p style="margin:0 0 14px;line-height:1.6">' . TemplateEmail::h($pembuka) . '</p>';

        if ($perubahan) {
            $html .= TemplateEmail::tabel($perubahan);
        }

        if ($rincian) {
            $html .= '<p style="margin:0 0 8px;font-weight:bold">' . ($beda['paketBaru'] === 'custom' ? 'Pengaturan paket Custom Anda' : 'Rincian paket baru Anda') . '</p>'
                . TemplateEmail::tabel($rincian);
        }

        $html .= '<p style="margin:0;line-height:1.6">Perubahan berlaku mulai sekarang. Menu dan fitur menyesuaikan; muat ulang halaman bila belum berubah. Data toko, produk, dan transaksi Anda tidak dihapus.</p>';

        $teks = 'Halo, ' . ($nama !== '' ? $nama : 'pengguna RINFIS') . ".\n\n"
            . $pembuka . "\n\n";

        foreach ($perubahan as $baris) {
            $teks .= $baris[0] . ': ' . $baris[1] . "\n";
        }

        if ($rincian) {
            $teks .= "\n" . ($beda['paketBaru'] === 'custom' ? 'Pengaturan paket Custom Anda' : 'Rincian paket baru Anda') . ":\n";

            foreach ($rincian as $baris) {
                $teks .= '- ' . $baris[0] . ': ' . $baris[1] . "\n";
            }
        }

        $teks .= "\nPerubahan berlaku mulai sekarang. Menu dan fitur menyesuaikan; muat ulang halaman bila belum berubah. "
            . "Data toko, produk, dan transaksi Anda tidak dihapus.\n\n" . $kaki;

        return [
            'subjek' => $subjek,
            'html' => TemplateEmail::bungkus($subjek, $html, $kaki),
            'teks' => $teks
        ];
    }

    private function daftarFitur(string $paket): string
    {
        $fitur = [];

        if (PaketService::punyaFitur($paket, PaketService::FITUR_QR_ORDER)) {
            $fitur[] = 'QR Order';
        }

        if (PaketService::punyaFitur($paket, PaketService::FITUR_RIWAYAT)) {
            $fitur[] = 'Halaman riwayat (Riwayat Transaksi, Mutasi Kas, Riwayat Stok)';
        }

        if (PaketService::punyaFitur($paket, PaketService::FITUR_MULTI_KASIR)) {
            $fitur[] = 'Multi kasir & staf';
        }

        if (PaketService::punyaFitur($paket, PaketService::FITUR_DASHBOARD_GABUNGAN)) {
            $fitur[] = 'Dashboard Multi Cabang';
        }

        if (PaketService::punyaFitur($paket, PaketService::FITUR_PENJAGA_PUSAT)) {
            $fitur[] = 'Penjaga Pusat';
        }

        return 'Fitur dasar' . ($fitur ? ' + ' . implode(', ', $fitur) : '');
    }

    /** @param string[] $nama nama halaman */
    private function daftarHalaman(array $nama): string
    {
        $nama = array_values(array_filter(array_map('strval', $nama), static fn (string $n): bool => $n !== ''));

        if (!$nama) {
            return '(belum ada)';
        }

        $tampil = array_slice($nama, 0, self::MAKS_HALAMAN_DITULIS);
        $sisa = count($nama) - count($tampil);

        return implode(', ', $tampil) . ($sisa > 0 ? ' dan ' . $sisa . ' lainnya' : '');
    }
}
