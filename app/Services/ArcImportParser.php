<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Parser data pendaftaran ARC dari sheet konfirmasi / file Excel.
 *
 * Tanpa library baru (vendor tidak ikut git, server tidak bisa composer
 * install): CSV dibaca dengan str_getcsv, xlsx dibaca dengan ZipArchive +
 * SimpleXML (sharedStrings + sheet pertama, sel inlineStr dan angka).
 *
 * Hasil akhir selalu daftar baris:
 * [name, title_en, category, language, frequency, release_date (Y-m-d)]
 * Baris tanpa judul atau tanpa jadwal rilis valid dilewati, termasuk
 * baris sampah di bawah data sheet konfirmasi.
 */
class ArcImportParser
{
    /**
     * Header template/impor yang diharapkan (mengikuti sheet konfirmasi).
     */
    public static function templateHeaders(): array
    {
        return [
            'No',
            'Judul Publikasi',
            'Judul (Inggris)',
            'Kategori',
            'Bahasa',
            'Frekuensi Terbit',
            'Jadwal Rilis (yyyy-mm-dd)',
        ];
    }

    public static function parseCsv(string $csv): array
    {
        // Buang BOM bila ada.
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $table = [];
        while (($row = fgetcsv($stream)) !== false) {
            if ($row === [null] || trim(implode('', array_map(fn ($cell) => (string) $cell, $row))) === '') {
                continue;
            }
            $table[] = $row;
        }
        fclose($stream);

        return self::mapTable($table);
    }

    public static function parseXlsx(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi ZipArchive tidak tersedia di server untuk membaca file Excel.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('File Excel tidak bisa dibuka. Pastikan formatnya .xlsx yang valid.');
        }

        try {
            $sharedStrings = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXml !== false) {
                $shared = simplexml_load_string($sharedXml);
                if ($shared !== false) {
                    foreach ($shared->si as $si) {
                        $sharedStrings[] = self::sharedStringText($si);
                    }
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                // Cari sheet pertama yang ada di dalam paket xlsx.
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                        $sheetXml = $zip->getFromName($name);
                        break;
                    }
                }
            }

            if ($sheetXml === false) {
                throw new \RuntimeException('Sheet data tidak ditemukan di dalam file Excel.');
            }

            $sheet = simplexml_load_string($sheetXml);
            if ($sheet === false || !isset($sheet->sheetData)) {
                throw new \RuntimeException('Isi file Excel tidak bisa dibaca.');
            }

            $table = [];
            foreach ($sheet->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $ref = (string) $cell['r'];
                    $index = self::columnIndex($ref);
                    $cells[$index] = self::cellValue($cell, $sharedStrings);
                }
                if ($cells === []) {
                    continue;
                }
                ksort($cells);
                $max = max(array_keys($cells));
                $line = [];
                for ($i = 0; $i <= $max; $i++) {
                    $line[] = $cells[$i] ?? '';
                }
                $table[] = $line;
            }
        } finally {
            $zip->close();
        }

        return self::mapTable($table);
    }

    /**
     * Petakan tabel mentah (baris header + baris data) menjadi baris ARC.
     * Pemetaan kolom fleksibel mengikuti header sheet konfirmasi.
     */
    public static function mapTable(array $table): array
    {
        $headerIndex = null;
        $columns = [];

        foreach ($table as $i => $row) {
            $normalized = array_map(fn ($cell) => self::normalizeHeader((string) $cell), $row);
            if (!in_array('judul publikasi', $normalized, true) && !in_array('judul', $normalized, true)) {
                continue;
            }

            $headerIndex = $i;
            $columns = [
                'name' => self::findColumn($normalized, ['judul publikasi', 'judul']),
                'title_en' => self::findColumn($normalized, ['judul (inggris)', 'judul inggris']),
                // Kategori (edit) lebih rinci; fallback ke Jenis (daftar).
                'category' => self::findColumn($normalized, ['kategori (edit)', 'kategori', 'jenis (daftar)', 'jenis']),
                'language' => self::findColumn($normalized, ['bahasa']),
                'frequency' => self::findColumn($normalized, ['frekuensi terbit', 'frekuensi']),
                // Tanggal yyyy-mm-dd lebih pasti; fallback parse Jadwal Rilis.
                'release_date' => self::findColumn($normalized, ['jadwal rilis (yyyy-mm-dd)']),
                'release_date_text' => self::findColumn($normalized, ['jadwal rilis']),
            ];
            break;
        }

        if ($headerIndex === null) {
            throw new \RuntimeException('Kolom "Judul Publikasi" tidak ditemukan. Pastikan format mengikuti sheet konfirmasi ARC.');
        }

        $rows = [];
        foreach (array_slice($table, $headerIndex + 1) as $row) {
            $name = trim((string) self::cellAt($row, $columns['name']));
            if ($name === '') {
                continue;
            }

            $releaseDate = self::parseDate(self::cellAt($row, $columns['release_date']))
                ?? self::parseDate(self::cellAt($row, $columns['release_date_text']));

            if ($releaseDate === null) {
                continue;
            }

            $rows[] = [
                'name' => $name,
                'title_en' => self::nullableText(self::cellAt($row, $columns['title_en'])),
                'category' => self::nullableText(self::cellAt($row, $columns['category'])),
                'language' => self::nullableText(self::cellAt($row, $columns['language'])),
                'frequency' => self::nullableText(self::cellAt($row, $columns['frequency'])),
                'release_date' => $releaseDate,
            ];
        }

        return $rows;
    }

    /**
     * Parse tanggal dari berbagai bentuk: yyyy-mm-dd, tanggal Indonesia
     * ("26 Feb 2027", "13 Desember 2027"), dd/mm/yyyy, dan serial Excel.
     * Mengembalikan string Y-m-d atau null.
     */
    public static function parseDate($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        // Serial tanggal Excel (sel tanggal di xlsx terbaca sebagai angka).
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            // Epoch Excel 1899-12-30 (mengompensasi bug tahun kabisat 1900).
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $value))->toDateString();
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            return self::makeDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})#', $value, $m)) {
            return self::makeDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        $months = [
            'jan' => 1, 'januari' => 1,
            'feb' => 2, 'februari' => 2,
            'mar' => 3, 'maret' => 3,
            'apr' => 4, 'april' => 4,
            'mei' => 5,
            'jun' => 6, 'juni' => 6,
            'jul' => 7, 'juli' => 7,
            'agu' => 8, 'ags' => 8, 'agustus' => 8,
            'sep' => 9, 'sept' => 9, 'september' => 9,
            'okt' => 10, 'oktober' => 10,
            'nov' => 11, 'nop' => 11, 'november' => 11,
            'des' => 12, 'desember' => 12,
        ];

        if (preg_match('/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', $value, $m)) {
            $month = $months[mb_strtolower($m[2])] ?? null;
            if ($month !== null) {
                return self::makeDate((int) $m[3], $month, (int) $m[1]);
            }
        }

        return null;
    }

    /**
     * Buat file template .xlsx sederhana (tanpa library) berisi header
     * sheet konfirmasi dan satu baris contoh. Mengembalikan path file
     * sementara; pemanggil bertanggung jawab menghapusnya setelah unduh.
     */
    public static function buildTemplateXlsx(): string
    {
        $rows = [
            self::templateHeaders(),
            [
                '1',
                'Contoh Judul Publikasi 2027',
                'Example Publication Title 2027',
                'Publikasi Lainnya',
                'Indonesia',
                'Tahunan',
                '2027-02-26',
            ],
        ];

        $sheetRows = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach ($row as $c => $value) {
                $ref = self::columnLetters($c) . ($r + 1);
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
            }
            $sheetRows .= '<row r="' . ($r + 1) . '">' . $cells . '</row>';
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Pendaftaran ARC" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetData>' . $sheetRows . '</sheetData></worksheet>',
        ];

        $path = tempnam(sys_get_temp_dir(), 'template-arc-') . '.xlsx';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Template Excel tidak bisa dibuat di server.');
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private static function columnLetters(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letters = chr(ord('A') + $remainder) . $letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    private static function makeDate(int $year, int $month, int $day): ?string
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function normalizeHeader(string $header): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(trim($header))));
    }

    private static function findColumn(array $normalizedHeaders, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $index = array_search($candidate, $normalizedHeaders, true);
            if ($index !== false) {
                return $index;
            }
        }

        return null;
    }

    private static function cellAt(array $row, ?int $index): ?string
    {
        if ($index === null || !array_key_exists($index, $row)) {
            return null;
        }

        return (string) $row[$index];
    }

    private static function nullableText(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function sharedStringText(\SimpleXMLElement $si): string
    {
        if (isset($si->t)) {
            return (string) $si->t;
        }

        // Rich text: gabungkan semua potongan <r><t>.
        $text = '';
        foreach ($si->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private static function cellValue(\SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) $cell['t'];

        if ($type === 'inlineStr') {
            return isset($cell->is->t) ? (string) $cell->is->t : '';
        }

        if (!isset($cell->v)) {
            return '';
        }

        $value = (string) $cell->v;

        if ($type === 's') {
            return $sharedStrings[(int) $value] ?? '';
        }

        return $value;
    }

    private static function columnIndex(string $reference): int
    {
        if (!preg_match('/^([A-Z]+)/i', $reference, $m)) {
            return 0;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }
}
