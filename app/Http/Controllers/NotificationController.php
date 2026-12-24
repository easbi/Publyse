<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    /**
     * Daftar notifikasi pengguna yang login untuk lonceng di navbar.
     */
    public function index(Request $request)
    {
        try {
            $notifications = UserNotification::where('user_id', $request->user()->id)
                ->latest()
                ->limit(20)
                ->get();

            $unreadCount = UserNotification::where('user_id', $request->user()->id)
                ->unread()
                ->count();
        } catch (\Throwable $e) {
            // Mis. tabel belum dimigrasi: lonceng tampil kosong, bukan error.
            Log::warning('Gagal memuat notifikasi in-app: ' . $e->getMessage());
            $notifications = collect();
            $unreadCount = 0;
        }

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $notifications->map(fn (UserNotification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'url' => $n->url,
                'is_read' => !is_null($n->read_at),
                'time_label' => $n->created_at?->diffForHumans(),
            ])->values(),
        ]);
    }

    public function markRead(Request $request, UserNotification $notification)
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);

        $notification->markAsRead();

        return response()->json([
            'ok' => true,
            'url' => $notification->url,
            'unread_count' => UserNotification::where('user_id', $request->user()->id)->unread()->count(),
        ]);
    }

    public function markAllRead(Request $request)
    {
        UserNotification::where('user_id', $request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true, 'unread_count' => 0]);
    }
}
