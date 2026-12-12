<?php

/*
| Autoloader sederhana untuk kelas di folder app/ (tanpa Composer).
| Namespace App\Services\ProdukInventaris\StokService -> app/Services/ProdukInventaris/StokService.php
| (nama folder = nama namespace, huruf besar-kecil harus persis sama: hosting Linux peka huruf)
*/
spl_autoload_register(function (string $kelas): void {
    $prefix = 'App\\';

    if (strncmp($kelas, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $berkas = __DIR__ . '/' . str_replace('\\', '/', substr($kelas, strlen($prefix))) . '.php';

    if (is_file($berkas)) {
        require_once $berkas;
    }
});
