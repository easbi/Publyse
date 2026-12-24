<?php

use App\Models\Comment;
use App\Models\Document;
use App\Models\Publication;
use App\Models\User;
use App\Models\UserNotification;

// Tes lonceng notifikasi di dalam sistem (2026-12-24):
// pembuat publikasi diberi tahu saat pemeriksa memberi poin pemeriksaan.

function buatPublikasiNotifikasi(): array
{
    $creator = User::factory()->create();
    $reviewer = User::factory()->create();

    $publication = Publication::create([
        'name' => 'Publikasi Uji Notifikasi',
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

    return [$creator, $reviewer, $publication, $document];
}

it('memberi notifikasi ke pembuat saat pemeriksa memberi poin pemeriksaan', function () {
    [$creator, $reviewer, $publication, $document] = buatPublikasiNotifikasi();

    $this->actingAs($reviewer)
        ->postJson('/api/comments', [
            'document_id' => $document->id,
            'content' => 'Poin pemeriksaan pertama',
            'page_number' => 3,
            'type' => 'point',
            'position' => json_encode(['x' => 10, 'y' => 10]),
        ])
        ->assertCreated();

    $notification = UserNotification::where('user_id', $creator->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('comment_created')
        ->and($notification->actor_id)->toBe($reviewer->id)
        ->and($notification->publication_id)->toBe($publication->id)
        ->and($notification->read_at)->toBeNull();

    // Pemeriksa yang berkomentar juga menerima notifikasi sebagai pihak
    // yang terlibat (tidak harus beda akun).
    expect(UserNotification::where('user_id', $reviewer->id)->count())->toBe(1);
});

it('memberi notifikasi ke pembuat dan pemeriksa saat pembuat berkomentar', function () {
    [$creator, $reviewer, , $document] = buatPublikasiNotifikasi();

    $this->actingAs($creator)
        ->postJson('/api/comments', [
            'document_id' => $document->id,
            'content' => 'Komentar pembuat sendiri',
            'page_number' => 1,
            'type' => 'point',
            'position' => json_encode(['x' => 10, 'y' => 10]),
        ])
        ->assertCreated();

    expect(UserNotification::where('user_id', $creator->id)->count())->toBe(1)
        ->and(UserNotification::where('user_id', $reviewer->id)->count())->toBe(1);
});

it('memberi notifikasi ke pemilik komentar saat ada balasan', function () {
    [$creator, $reviewer, , $document] = buatPublikasiNotifikasi();

    $parent = Comment::create([
        'document_id' => $document->id,
        'user_id' => $reviewer->id,
        'page_number' => 2,
        'type' => 'point',
        'position' => ['x' => 10, 'y' => 10],
        'content' => 'Poin awal',
        'status' => 'open',
    ]);

    $this->actingAs($creator)
        ->postJson('/api/comments', [
            'document_id' => $document->id,
            'content' => 'Sudah diperbaiki',
            'parent_id' => $parent->id,
        ])
        ->assertCreated();

    $notification = UserNotification::where('user_id', $reviewer->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('comment_reply');
});

it('memberi notifikasi ke pemeriksa saat poin ditandai selesai', function () {
    [$creator, $reviewer, , $document] = buatPublikasiNotifikasi();

    $comment = Comment::create([
        'document_id' => $document->id,
        'user_id' => $reviewer->id,
        'page_number' => 2,
        'type' => 'point',
        'position' => ['x' => 10, 'y' => 10],
        'content' => 'Poin awal',
        'status' => 'open',
    ]);

    $this->actingAs($creator)
        ->patchJson("/api/comments/{$comment->id}/status", ['status' => 'done'])
        ->assertOk();

    $notification = UserNotification::where('user_id', $reviewer->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('comment_status');
});

it('hanya menampilkan notifikasi milik sendiri dan bisa ditandai terbaca', function () {
    [$creator, $reviewer, $publication] = buatPublikasiNotifikasi();

    $mine = UserNotification::create([
        'user_id' => $creator->id,
        'actor_id' => $reviewer->id,
        'type' => 'comment_created',
        'publication_id' => $publication->id,
        'title' => 'Poin pemeriksaan baru',
        'message' => 'Ada poin baru',
        'url' => route('publications.show', $publication),
    ]);
    UserNotification::create([
        'user_id' => $reviewer->id,
        'actor_id' => $creator->id,
        'type' => 'comment_reply',
        'publication_id' => $publication->id,
        'title' => 'Balasan komentar',
        'message' => 'Ada balasan',
    ]);

    $this->actingAs($creator)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonCount(1, 'notifications');

    // Notifikasi orang lain tidak bisa ditandai terbaca.
    $others = UserNotification::where('user_id', $reviewer->id)->first();
    $this->actingAs($creator)
        ->postJson(route('notifications.read', $others))
        ->assertNotFound();

    $this->actingAs($creator)
        ->postJson(route('notifications.read', $mine))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($mine->fresh()->read_at)->not->toBeNull();
});
