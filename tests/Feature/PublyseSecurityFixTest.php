<?php

use App\Models\Document;
use App\Models\Publication;
use App\Models\User;

// Tes paket perbaikan 1 hasil audit Publyse 2026-12-24.

function buatPublikasiUji(): array
{
    $creator = User::factory()->create();
    $reviewer = User::factory()->create();
    $outsider = User::factory()->create();

    $publication = Publication::create([
        'name' => 'Publikasi Uji Keamanan',
        'release_date' => now()->addMonth()->toDateString(),
        'review_deadline' => now()->addWeek()->toDateString(),
        'creator_id' => $creator->id,
    ]);

    $document = Document::create([
        'publication_id' => $publication->id,
        'original_filename' => 'uji.pdf',
        'stored_path' => 'documents/uji.pdf',
        'version' => 1,
        'uploader_id' => $creator->id,
    ]);

    $publication->reviewers()->attach($reviewer->id, ['assignor_id' => $creator->id]);

    return [$creator, $reviewer, $outsider, $publication, $document];
}

it('menolak komentar dari pengguna yang bukan pemeriksa publikasi', function () {
    [, , $outsider, , $document] = buatPublikasiUji();

    $this->actingAs($outsider)
        ->postJson('/api/comments', [
            'document_id' => $document->id,
            'content' => 'Komentar orang luar',
            'page_number' => 1,
            'type' => 'point',
            'position' => json_encode(['x' => 10, 'y' => 10]),
        ])
        ->assertForbidden();
});

it('mengizinkan komentar dari pemeriksa yang ditugaskan', function () {
    [, $reviewer, , , $document] = buatPublikasiUji();

    $this->actingAs($reviewer)
        ->postJson('/api/comments', [
            'document_id' => $document->id,
            'content' => 'Komentar pemeriksa',
            'page_number' => 1,
            'type' => 'point',
            'position' => json_encode(['x' => 10, 'y' => 10]),
        ])
        ->assertCreated();
});

it('menolak cetak surat Superilis oleh pengguna yang bukan pembuat publikasi', function () {
    [, $reviewer, , $publication] = buatPublikasiUji();

    $this->actingAs($reviewer)
        ->post(route('superilis.generate', $publication), [
            'template_choice' => 'A',
            'tanggal_surat' => now()->toDateString(),
            'nama_kepala' => 'Nama Kepala',
            'nip_kepala' => '123456',
            'tipe_buku' => 'ARC',
        ])
        ->assertForbidden();
});

it('tidak mengirim email, nomor HP, dan NIP dalam JSON user', function () {
    $user = User::factory()->create();

    $data = $user->toArray();

    expect($data)->not->toHaveKeys(['email', 'no_hp', 'nip', 'password']);
});
