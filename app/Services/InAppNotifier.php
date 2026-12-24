<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Publication;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi lonceng di dalam sistem.
 *
 * Kegagalan membuat notifikasi (mis. tabel belum dimigrasi saat deploy)
 * tidak boleh menggagalkan aksi utama seperti menyimpan komentar,
 * jadi semua error ditangkap dan hanya dicatat di log.
 */
class InAppNotifier
{
    /**
     * Kirim notifikasi ke beberapa penerima sekaligus.
     * Pelaku tidak pernah menerima notifikasi dari aksinya sendiri,
     * dan penerima ganda hanya menerima satu notifikasi.
     *
     * @param  array<int, int|null>  $recipientIds
     */
    public static function send(
        array $recipientIds,
        ?User $actor,
        string $type,
        string $title,
        string $message,
        ?Publication $publication = null,
        ?Comment $comment = null,
        ?string $url = null
    ): void {
        try {
            $ids = collect($recipientIds)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->reject(fn ($id) => $actor && $id === (int) $actor->id)
                ->unique();

            foreach ($ids as $recipientId) {
                UserNotification::create([
                    'user_id' => $recipientId,
                    'actor_id' => $actor?->id,
                    'type' => $type,
                    'publication_id' => $publication?->id,
                    'comment_id' => $comment?->id,
                    'title' => $title,
                    'message' => $message,
                    'url' => $url,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi in-app: ' . $e->getMessage(), [
                'type' => $type,
            ]);
        }
    }

    public static function actorName(?User $actor): string
    {
        if (!$actor) {
            return 'Pengguna';
        }

        return $actor->fullname ?? $actor->username ?? $actor->name ?? 'Pengguna';
    }
}
