<?php

use App\Models\Publication;
use App\Models\User;

// Filter tahun Dashboard & Daftar Publikasi (2026-12-24): bawaan tahun
// berjalan agar publikasi ARC tahun depan tidak memenuhi tampilan tahun ini.
// Admin adalah user id 1, jadi admin dibuat pertama.

function buatDataFilterTahun(): array
{
    $admin = User::factory()->create();
    expect($admin->id)->toBe(1);
    $user = User::factory()->create();

    $tahunIni = (int) now()->year;
    $tahunDepan = $tahunIni + 1;

    $publikasiTahunIni = Publication::create([
        'name' => 'Publikasi Tahun Berjalan',
        'release_date' => $tahunIni . '-06-01',
        'creator_id' => $user->id,
    ]);

    // ARC tahun depan: tahun efektif dari arc_year.
    $arcTahunDepan = Publication::create([
        'name' => 'Publikasi ARC Tahun Depan',
        'type' => 'arc',
        'arc_year' => $tahunDepan,
        'release_date' => $tahunDepan . '-02-26',
        'creator_id' => $user->id,
    ]);

    // Non-ARC tahun depan: tahun efektif dari release_date.
    $publikasiTahunDepan = Publication::create([
        'name' => 'Publikasi Rilis Tahun Depan',
        'release_date' => $tahunDepan . '-03-01',
        'creator_id' => $user->id,
    ]);

    // ARC tahun berjalan walau rilisnya tahun depan: tetap tahun berjalan.
    $arcTahunIniRilisDepan = Publication::create([
        'name' => 'Publikasi ARC Tahun Ini Rilis Depan',
        'type' => 'arc',
        'arc_year' => $tahunIni,
        'release_date' => $tahunDepan . '-01-15',
        'creator_id' => $user->id,
    ]);

    // User jadi pemeriksa publikasi tahun depan untuk menguji kolom tugas.
    $arcTahunDepan->reviewers()->attach($user->id, ['assignor_id' => $admin->id]);

    return compact(
        'admin',
        'user',
        'tahunIni',
        'tahunDepan',
        'publikasiTahunIni',
        'arcTahunDepan',
        'publikasiTahunDepan',
        'arcTahunIniRilisDepan'
    );
}

it('daftar publikasi secara bawaan hanya menampilkan tahun berjalan', function () {
    ['user' => $user, 'tahunIni' => $tahunIni] = buatDataFilterTahun();

    $this->actingAs($user)
        ->get(route('publications.index'))
        ->assertOk()
        ->assertSee('Publikasi tahun ' . $tahunIni)
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertSee('Publikasi ARC Tahun Ini Rilis Depan')
        ->assertDontSee('Publikasi ARC Tahun Depan')
        ->assertDontSee('Publikasi Rilis Tahun Depan');
});

it('daftar publikasi bisa difilter ke tahun depan dan semua tahun', function () {
    ['user' => $user, 'tahunDepan' => $tahunDepan] = buatDataFilterTahun();

    $this->actingAs($user)
        ->get(route('publications.index', ['tahun' => $tahunDepan]))
        ->assertOk()
        ->assertSee('Publikasi tahun ' . $tahunDepan)
        ->assertSee('Publikasi ARC Tahun Depan')
        ->assertSee('Publikasi Rilis Tahun Depan')
        ->assertDontSee('Publikasi Tahun Berjalan')
        ->assertDontSee('Publikasi ARC Tahun Ini Rilis Depan');

    $this->actingAs($user)
        ->get(route('publications.index', ['tahun' => 'semua']))
        ->assertOk()
        ->assertSee('Publikasi semua tahun')
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertSee('Publikasi ARC Tahun Depan')
        ->assertSee('Publikasi Rilis Tahun Depan');
});

it('filter tahun tidak valid jatuh ke tahun berjalan', function () {
    ['user' => $user, 'tahunIni' => $tahunIni] = buatDataFilterTahun();

    $this->actingAs($user)
        ->get(route('publications.index', ['tahun' => 'bukan-tahun']))
        ->assertOk()
        ->assertSee('Publikasi tahun ' . $tahunIni)
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertDontSee('Publikasi ARC Tahun Depan');
});

it('dashboard user secara bawaan terfilter tahun berjalan', function () {
    ['user' => $user, 'tahunIni' => $tahunIni] = buatDataFilterTahun();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Publikasi tahun ' . $tahunIni)
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertDontSee('Publikasi ARC Tahun Depan')
        ->assertDontSee('Publikasi Rilis Tahun Depan');
});

it('dashboard admin secara bawaan terfilter tahun berjalan dan bisa semua tahun', function () {
    ['admin' => $admin] = buatDataFilterTahun();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertDontSee('Publikasi ARC Tahun Depan');

    $this->actingAs($admin)
        ->get(route('dashboard', ['tahun' => 'semua']))
        ->assertOk()
        ->assertSee('Publikasi Tahun Berjalan')
        ->assertSee('Publikasi ARC Tahun Depan');
});
