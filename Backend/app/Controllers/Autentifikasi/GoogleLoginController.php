<?php

namespace App\Controllers\Autentifikasi;

use Google\Client;
use App\Http\Respon;

/**
 * Awal alur "Masuk dengan Google" (process/autentifikasi/google_login.php): membuat URL otorisasi Google
 * lalu mengalihkan browser ke sana. Butuh pustaka google/apiclient di vendor/ dan konstanta
 * di config/google_config.php. Penerima balasan (callback) belum dibuat.
 */
class GoogleLoginController
{
    public function arahkan(): void
    {
        require_once __DIR__ . '/../../../config/google_config.php';

        $autoload = __DIR__ . '/../../../vendor/autoload.php';

        if (!file_exists($autoload)) {
            ob_end_clean();

            die(
                'Google API Client belum terpasang. ' .
                'Silakan install google/apiclient melalui Composer.'
            );
        }

        require_once $autoload;

        $client = new Client();

        $client->setClientId(GOOGLE_CLIENT_ID);
        $client->setClientSecret(GOOGLE_CLIENT_SECRET);
        $client->setRedirectUri(GOOGLE_REDIRECT_URI);
        $client->setScopes(['openid', 'email', 'profile']);
        $client->setAccessType('online');
        $client->setPrompt('select_account');

        // State membantu mencegah CSRF pada alur OAuth.
        $state = bin2hex(random_bytes(32));
        $_SESSION['google_oauth_state'] = $state;
        $client->setState($state);

        $url = $client->createAuthUrl();

        ob_end_clean();

        Respon::alihkan($url);
    }
}
