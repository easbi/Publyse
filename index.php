<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Front controller alamat tanpa /public
|--------------------------------------------------------------------------
|
| Alamat publik Publyse adalah sipalink.id/publyse, folder aplikasi ini
| sendiri. Berkas ini sama dengan public/index.php, hanya jalurnya
| disesuaikan karena letaknya di akar aplikasi, bukan di folder public.
| Dengan front controller di akar, Laravel membaca alamat tanpa awalan
| /public sehingga route ketemu (rewrite ke public/index.php membuat
| Laravel membaca path berawalan /public dan menjawab 404).
|
*/

if (file_exists($maintenance = __DIR__.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$response = $kernel->handle(
    $request = Request::capture()
)->send();

$kernel->terminate($request, $response);
