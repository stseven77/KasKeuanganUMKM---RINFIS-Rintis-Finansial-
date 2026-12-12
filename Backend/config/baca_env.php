<?php
// config/baca_env.php
//
// Pembaca berkas config/.env (format KEY=VALUE, satu per baris) tanpa Composer / vlucas/phpdotenv.
// Nilai dimasukkan ke $_ENV dan getenv(). Kunci yang sudah ada di lingkungan server tidak ditimpa.
// Aman dipanggil berulang kali. Nilai rahasia tidak pernah dikirim ke browser.
//
// Pemakaian: muat berkas ini sekali dengan require_once (jalur relatif terhadap lokasi pemanggil),
// lalu panggil env('WA_key') atau env('KUNCI', 'nilai cadangan') untuk nilai yang kosong / tidak ada.

if (!function_exists('muatEnv')) {

    /**
     * @return array<string,string> kunci => nilai dari berkas (kosong bila berkas tidak ada)
     */
    function muatEnv(string $berkas = __DIR__ . '/.env'): array
    {
        static $cache = [];

        if (isset($cache[$berkas])) {
            return $cache[$berkas];
        }

        $hasil = [];

        if (!is_file($berkas) || !is_readable($berkas)) {
            return $cache[$berkas] = $hasil;
        }

        $baris_baris = file($berkas, FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($baris_baris as $baris) {
            $baris = trim($baris);

            // Kosong atau komentar (#) dilewati. Kata "export " di depan juga diterima.
            if ($baris === '' || $baris[0] === '#') {
                continue;
            }
            if (strncmp($baris, 'export ', 7) === 0) {
                $baris = trim(substr($baris, 7));
            }

            $posisi_sama = strpos($baris, '=');
            if ($posisi_sama === false) {
                continue;
            }

            $kunci = trim(substr($baris, 0, $posisi_sama));
            $nilai = trim(substr($baris, $posisi_sama + 1));

            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $kunci)) {
                continue;
            }

            // Nilai dalam tanda kutip: ambil isinya saja. Tanpa kutip: buang komentar " # ..." di belakangnya.
            if (preg_match('/^(["\'])(.*)\1$/', $nilai, $cocok)) {
                $nilai = $cocok[2];
            } elseif (($pos_komentar = strpos($nilai, ' #')) !== false) {
                $nilai = rtrim(substr($nilai, 0, $pos_komentar));
            }

            $hasil[$kunci] = $nilai;

            if (!array_key_exists($kunci, $_ENV) && getenv($kunci) === false) {
                $_ENV[$kunci] = $nilai;
                putenv($kunci . '=' . $nilai);
            }
        }

        return $cache[$berkas] = $hasil;
    }
}

if (!function_exists('env')) {

    /**
     * Ambil satu nilai konfigurasi. Membaca $_ENV, lalu getenv(), lalu berkas .env.
     * Nilai kosong diperlakukan sama seperti tidak ada (mengembalikan $cadangan).
     */
    function env(string $kunci, $cadangan = null)
    {
        muatEnv();

        $nilai = $_ENV[$kunci] ?? getenv($kunci);

        if ($nilai === false || $nilai === null || $nilai === '') {
            return $cadangan;
        }

        return $nilai;
    }
}
