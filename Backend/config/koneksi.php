<?php
// config/koneksi.php
//
// Kredensial database dibaca dari config/.env (DB_HOST, DB_NAME, DB_USER, DB_PASS, DB_CHARSET) lewat baca_env.php.
// Contoh isian ada di config/.env.contoh. Berkas .env tidak ikut zip dan tidak pernah dikirim ke browser (folder config diblokir).

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/baca_env.php';

$host    = (string)env('DB_HOST', '');
$db      = (string)env('DB_NAME', '');
$user    = (string)env('DB_USER', '');
$pass    = (string)env('DB_PASS', '');
$charset = (string)env('DB_CHARSET', 'utf8mb4');

if ($host === '' || $db === '' || $user === '') {
    error_log('koneksi.php: DB_HOST, DB_NAME, atau DB_USER belum diisi di config/.env');
    die('Koneksi database belum dikonfigurasi. Hubungi administrator.');
}

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // Pesan asli hanya ke log server; browser tidak melihat host, nama database, atau pengguna.
    error_log('koneksi.php: ' . $e->getMessage());
    die('Koneksi database gagal. Coba lagi beberapa saat lagi.');
}
