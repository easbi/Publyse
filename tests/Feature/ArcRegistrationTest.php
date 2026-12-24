<?php

use App\Models\Publication;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ArcImportParser;
use App\Services\SpreadsheetFetcher;

// Tes pendaftaran ARC oleh admin (2026-12-24).
// Admin adalah user id 1 (gate admin-access), jadi admin dibuat pertama.

function buatAdminArc(): User
{
    $admin = User::factory()->create();
    expect($admin->id)->toBe(1);

    return $admin;
}

function dataManualArc(array $override = []): array
{
    return array_merge([
        'name' => 'Kota Padang Panjang Dalam Angka 2027',
        'title_en' => 'Padang Panjang Municipality in Figures 2027',
        'category' => 'Daerah Dalam Angka',
        'language' => 'Indonesia dan Inggris',
        'frequency' => 'Tahunan',
        'arc_year' => 2027,
        'release_date' => '2027-02-26',
    ], $override);
}

it('menolak non-admin membuka pendaftaran ARC', function () {
    buatAdminArc();
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('arc.index'))->assertForbidden();
    $this->actingAs($user)->get(route('arc.manual'))->assertForbidden();
    $this->actingAs($user)->get(route('arc.import'))->assertForbidden();
    $this->actingAs($user)
        ->post(route('arc.manual.store'), dataManualArc())
        ->assertForbidden();

    expect(Publication::count())->toBe(0);
});

it('admin bisa daftar manual tanpa PJ dan tanpa tanggal pemeriksaan', function () {
    $admin = buatAdminArc();

    $this->actingAs($admin)
        ->post(route('arc.manual.store'), dataManualArc())
        ->assertRedirect(route('arc.index', ['year' => 2027]));

    $publication = Publication::first();
    expect($publication)->not->toBeNull()
        ->and($publication->type)->toBe('arc')
        ->and($publication->arc_year)->toBe(2027)
        ->and($publication->creator_id)->toBeNull()
        ->and($publication->review_deadline)->toBeNull()
        ->and($publication->registered_by)->toBe($admin->id)
        ->and($publication->statusLabel())->toBe('Menunggu naskah');
});

it('admin daftar manual dengan PJ mengisi creator dan mengirim lonceng ke PJ', function () {
    $admin = buatAdminArc();
    $pj = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('arc.manual.store'), dataManualArc([
            'pj_id' => $pj->id,
            'review_deadline' => '2027-02-10',
        ]))
        ->assertRedirect(route('arc.index', ['year' => 2027]));

    $publication = Publication::first();
    expect($publication->creator_id)->toBe($pj->id);

    $notification = UserNotification::where('user_id', $pj->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('arc_registered')
        ->and($notification->publication_id)->toBe($publication->id);
});

it('admin bisa mengatur PJ belakangan dan PJ menerima lonceng', function () {
    $admin = buatAdminArc();
    $pj = User::factory()->create();

    $publication = Publication::create(array_merge(dataManualArc(), [
        'type' => 'arc',
        'creator_id' => null,
        'review_deadline' => null,
        'registered_by' => $admin->id,
    ]));

    $this->actingAs($admin)
        ->patch(route('arc.settings.update', $publication), [
            'pj_id' => $pj->id,
            'review_deadline' => '2027-02-10',
        ])
        ->assertRedirect();

    $publication->refresh();
    expect($publication->creator_id)->toBe($pj->id)
        ->and($publication->review_deadline)->toBe('2027-02-10');

    $notification = UserNotification::where('user_id', $pj->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('pj_assigned');
});

it('parser CSV sheet konfirmasi membaca publikasi dan melewati baris sampah', function () {
    $csv = implode("\n", [
        'No,Judul Publikasi,Judul (Inggris),Jenis (daftar),Kategori (edit),Bahasa,Frekuensi Terbit,Jadwal Rilis,Jadwal Rilis (yyyy-mm-dd),Konfirmasi,Catatan',
        '1,Kota Padang Panjang Dalam Angka 2027,Padang Panjang Municipality in Figures 2027,Daerah Dalam Angka,Daerah Dalam Angka,Indonesia dan Inggris,Tahunan,26 Feb 2027,2027-02-26,Setuju,',
        '9,Statistik Pengeluaran Konsumsi Penduduk Kota Padang Panjang 2027,Population Consumption Expenditure Statistics of Padang Panjang Municipality 2027,Publikasi Lainnya,Publikasi Lainnya,Indonesia,Tahunan,13 Des 2027,2027-12-13,Setuju,',
        ',,,,,,,,,,',
        ',Tampilan Portal Publikasi BPS - Pendaftaran,,,,,,,,,',
        ',Pendaftaran Sudah di Lakukan,,,,,,,,,',
    ]);

    $rows = ArcImportParser::parseCsv($csv);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['name'])->toBe('Kota Padang Panjang Dalam Angka 2027')
        ->and($rows[0]['category'])->toBe('Daerah Dalam Angka')
        ->and($rows[0]['release_date'])->toBe('2027-02-26')
        ->and($rows[1]['release_date'])->toBe('2027-12-13');
});

it('parser tanggal Indonesia dan serial Excel benar', function () {
    expect(ArcImportParser::parseDate('13 Des 2027'))->toBe('2027-12-13')
        ->and(ArcImportParser::parseDate('4 Juni 2027'))->toBe('2027-06-04')
        ->and(ArcImportParser::parseDate('2027-02-26'))->toBe('2027-02-26')
        // Serial Excel untuk 2027-02-26.
        ->and(ArcImportParser::parseDate('46444'))->toBe('2027-02-26')
        ->and(ArcImportParser::parseDate(''))->toBeNull()
        ->and(ArcImportParser::parseDate('bukan tanggal'))->toBeNull();
});

it('konfirmasi impor melewati duplikat judul dan tahun yang sama', function () {
    $admin = buatAdminArc();

    Publication::create(array_merge(dataManualArc(), [
        'type' => 'arc',
        'creator_id' => null,
        'review_deadline' => null,
        'registered_by' => $admin->id,
    ]));

    session()->put('arc_import_preview', [
        'arc_year' => 2027,
        'rows' => [
            [
                'name' => 'Kota Padang Panjang Dalam Angka 2027',
                'title_en' => null,
                'category' => 'Daerah Dalam Angka',
                'language' => 'Indonesia dan Inggris',
                'frequency' => 'Tahunan',
                'release_date' => '2027-02-26',
                'duplicate' => true,
            ],
            [
                'name' => 'Peta Tematik Kota Padang Panjang 2026',
                'title_en' => null,
                'category' => 'Publikasi Lainnya',
                'language' => 'Indonesia',
                'frequency' => 'Tahunan',
                'release_date' => '2027-03-31',
                'duplicate' => false,
            ],
        ],
    ]);

    $this->actingAs($admin)
        ->post(route('arc.import.confirm'), ['selected' => [0, 1]])
        ->assertRedirect(route('arc.index', ['year' => 2027]));

    expect(Publication::arc()->where('arc_year', 2027)->count())->toBe(2)
        ->and(Publication::where('name', 'Peta Tematik Kota Padang Panjang 2026')->exists())->toBeTrue();
});

it('link spreadsheet di luar allowlist ditolak', function () {
    expect(fn () => SpreadsheetFetcher::fetchCsv('https://example.com/spreadsheets/d/abc123'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => SpreadsheetFetcher::fetchCsv('http://docs.google.com/spreadsheets/d/abc123'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => SpreadsheetFetcher::resolveSpreadsheetId('https://docs.google.com/document/d/abc123'))
        ->toThrow(InvalidArgumentException::class);
});
