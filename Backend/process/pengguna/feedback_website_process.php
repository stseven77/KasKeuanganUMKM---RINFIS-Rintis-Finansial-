<?php
// process/pengguna/feedback_website_process.php
// Pintu masuk AJAX Feedback Website (kirim masukan oleh pengguna; ubah status oleh admin). Logikanya ada di
// App\Controllers\Pengguna\FeedbackWebsiteController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Pengguna\FeedbackWebsiteController($pdo))->tangani();
