<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CorsMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Publyse berjalan satu domain, jadi tidak perlu header CORS longgar
     * (Access-Control-Allow-Origin: *). Versi sebelumnya juga memanggil
     * $next($request) dua kali sehingga handler POST dieksekusi dobel —
     * sangat mungkin akar bug "double save" lama (audit Publyse 2026-12-24).
     * Middleware ini dipertahankan sebagai pass-through agar pendaftaran di
     * Kernel tidak perlu diubah; boleh dihapus sekalian di kemudian hari.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }
}
