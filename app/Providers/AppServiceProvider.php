<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Publyse di-deploy di subfolder (sipalink.id/publyse, tanpa
        // /public; permintaan diteruskan internal ke public/ oleh
        // .htaccess root). Tanpa ini Laravel bisa membuat alamat
        // route()/redirect()/asset() yang masih mengandung /public
        // atau kehilangan awalan subfolder. Paksa root URL dari
        // APP_URL agar selalu konsisten. APP_URL localhost
        // (pengembangan lokal dan tes) tidak dipaksa.
        $appUrl = trim((string) config('app.url'));
        $host = $appUrl !== '' ? parse_url($appUrl, PHP_URL_HOST) : null;
        if ($host && ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
            URL::forceRootUrl(rtrim($appUrl, '/'));
            $skema = parse_url($appUrl, PHP_URL_SCHEME);
            if ($skema) {
                URL::forceScheme($skema);
            }
        }
    }
}
