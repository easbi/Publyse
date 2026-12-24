<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Mengambil ekspor CSV dari link spreadsheet konfirmasi ARC.
 *
 * Keamanan (anti-SSRF): link awal hanya boleh https dari s.bps.go.id
 * (link pendek) atau docs.google.com (link Google Sheets). Redirect
 * diikuti manual satu per satu dan host setiap lompatan divalidasi:
 * dari s.bps.go.id hanya boleh ke docs.google.com; ekspor CSV dari
 * docs.google.com diarahkan Google ke *.googleusercontent.com
 * (terverifikasi 2026-12-24 pada sheet konfirmasi ARC), jadi host
 * turunan itu diizinkan hanya sebagai tujuan redirect ekspor.
 * Timeout 15 detik, respons dibatasi 2 MB, maksimal 5 redirect.
 */
class SpreadsheetFetcher
{
    private const MAX_BYTES = 2097152; // 2 MB
    private const MAX_REDIRECTS = 5;

    /**
     * Ambil isi CSV dari link spreadsheet. Melempar InvalidArgumentException
     * untuk link di luar allowlist dan RuntimeException untuk kegagalan ambil.
     */
    public static function fetchCsv(string $url): string
    {
        $spreadsheetId = self::resolveSpreadsheetId($url);

        $exportUrl = 'https://docs.google.com/spreadsheets/d/' . $spreadsheetId . '/export?format=csv';

        return self::getWithValidatedRedirects($exportUrl, function (string $host) {
            return $host === 'docs.google.com'
                || str_ends_with($host, '.googleusercontent.com');
        });
    }

    /**
     * Validasi link awal dan ekstrak spreadsheet ID.
     */
    public static function resolveSpreadsheetId(string $url): string
    {
        $url = trim($url);
        $host = self::validatedHost($url);

        if ($host === 'docs.google.com') {
            return self::extractId($url);
        }

        if ($host === 's.bps.go.id') {
            // Link pendek: ikuti redirect-nya, tujuan harus Google Sheets.
            $response = self::request($url);
            $location = $response->header('Location');

            if (!$response->redirect() || !$location) {
                throw new \RuntimeException('Link pendek tidak mengarah ke spreadsheet. Periksa kembali linknya.');
            }

            if (self::validatedHost($location) !== 'docs.google.com') {
                throw new \InvalidArgumentException('Link pendek tidak mengarah ke Google Sheets, jadi ditolak demi keamanan.');
            }

            return self::extractId($location);
        }

        throw new \InvalidArgumentException(
            'Link spreadsheet hanya boleh dari s.bps.go.id atau docs.google.com.'
        );
    }

    private static function extractId(string $url): string
    {
        if (preg_match('#/spreadsheets/d/([A-Za-z0-9_-]+)#', $url, $m)) {
            return $m[1];
        }

        throw new \InvalidArgumentException('ID spreadsheet tidak ditemukan pada link tersebut.');
    }

    /**
     * Pastikan URL https dan kembalikan host-nya (huruf kecil).
     */
    private static function validatedHost(string $url): string
    {
        $parts = parse_url($url);

        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new \InvalidArgumentException('Link spreadsheet harus berupa URL https yang valid.');
        }

        return mb_strtolower($parts['host']);
    }

    private static function getWithValidatedRedirects(string $url, callable $hostAllowed): string
    {
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $host = self::validatedHost($current);
            if (!$hostAllowed($host)) {
                throw new \InvalidArgumentException('Pengalihan ke host ' . $host . ' ditolak demi keamanan.');
            }

            $response = self::request($current);

            if ($response->redirect()) {
                $location = $response->header('Location');
                if (!$location) {
                    throw new \RuntimeException('Spreadsheet mengalihkan tanpa tujuan yang jelas.');
                }
                // Location relatif diselesaikan terhadap URL saat ini.
                $current = str_starts_with($location, 'http')
                    ? $location
                    : 'https://' . $host . '/' . ltrim($location, '/');
                continue;
            }

            if (!$response->successful()) {
                throw new \RuntimeException(
                    'Spreadsheet tidak bisa dibaca (HTTP ' . $response->status() . '). '
                    . 'Pastikan sheet dibagikan "siapa saja yang memiliki link dapat melihat".'
                );
            }

            $body = $response->body();
            if (strlen($body) > self::MAX_BYTES) {
                throw new \RuntimeException('Ukuran data spreadsheet melebihi batas 2 MB.');
            }

            // Sheet yang tidak publik membalas halaman login HTML, bukan CSV.
            if (str_contains(mb_strtolower(substr($body, 0, 512)), '<html')) {
                throw new \RuntimeException(
                    'Spreadsheet tidak bisa dibaca publik. Pastikan sheet dibagikan '
                    . '"siapa saja yang memiliki link dapat melihat", atau gunakan upload Excel.'
                );
            }

            return $body;
        }

        throw new \RuntimeException('Terlalu banyak pengalihan saat membaca spreadsheet.');
    }

    private static function request(string $url)
    {
        try {
            return Http::timeout(15)
                ->withoutRedirecting()
                ->withHeaders(['Accept' => 'text/csv, text/plain, */*'])
                ->get($url);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Gagal menghubungi server spreadsheet: ' . $e->getMessage());
        }
    }
}
