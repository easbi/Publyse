<?php

// app/Http/Controllers/Api/CommentController.php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Document;
use App\Services\InAppNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CommentController extends Controller
{
    public function store(Request $request)
    {
        $requestId = $request->get('_debug_request_id', 'unknown');
        Log::info("Comment store request [{$requestId}]", [
            'user_id' => auth()->id(),
            'parent_id' => $request->get('parent_id'),
            'timestamp' => now(),
        ]);

        // Check for recent duplicate (within 5 seconds)
        $recentDuplicate = Comment::where('user_id', auth()->id())
            ->where('document_id', $request->document_id)
            ->where('content', $request->content)
            ->when($request->parent_id, function ($query, $parentId) {
                return $query->where('parent_id', $parentId);
            })
            ->where('created_at', '>', now()->subSeconds(5))
            ->first();

        if ($recentDuplicate) {
            Log::warning("Duplicate comment detected [{$requestId}]", [
                'original_id' => $recentDuplicate->id,
                'user_id' => auth()->id()
            ]);

            // Return existing comment instead of creating new
            return response()->json($recentDuplicate->load('user'), 200);
        }
        // Validasi data dasar yang selalu ada
        $validated = $request->validate([
            'document_id' => 'required|exists:documents,id',
            'content' => 'required|string',
            'parent_id' => 'nullable|exists:comments,id',
            'created_at_scale' => 'nullable|numeric|between:0.1,10.0',
            'page_dimensions' => 'nullable|array',
            'original_position' => 'nullable|string',
        ]);

        $document = Document::findOrFail($validated['document_id']);

        // Otorisasi: hanya pembuat publikasi, pemeriksa yang ditugaskan, atau admin
        // yang boleh berkomentar (audit Publyse 2026-12-24).
        Gate::authorize('view-publication', $document->publication);

        // --- LOGIKA PEMERIKSAAN BATAS WAKTU ---

        // Tanpa tanggal pemeriksaan, komentar tidak terkunci tanggal
        // (publikasi ARC boleh didaftarkan tanpa deadline, 2026-12-24).
        $reviewDeadline = $document->publication->review_deadline;

        // Set batas waktu ke akhir hari (23:59:59) sebelum membandingkan
        $deadline = $reviewDeadline ? Carbon::parse($reviewDeadline)->endOfDay() : null;

        // Cek jika waktu saat ini sudah melewati akhir hari dari tanggal deadline
        if ($deadline && Carbon::now()->isAfter($deadline)) {
            // Jika sudah lewat, kirim respons error 403 (Forbidden)
            return response()->json(['message' => 'Batas waktu pemeriksaan untuk publikasi ini telah berakhir.'], 403);
        }
        // --- AKHIR LOGIKA BATAS WAKTU ---

        // Siapkan data dasar untuk disimpan
        $dataToCreate = [
            'user_id' => auth()->id(),
            'status' => 'open',
            'content' => $validated['content'],
            'document_id' => $validated['document_id'],
            'created_at_scale' => $validated['created_at_scale'] ?? 1.0,
            'page_dimensions' => isset($validated['page_dimensions'])
                ? json_encode($validated['page_dimensions'])
                : null,
            'original_position' => $validated['original_position'] ?? null,
        ];

        // Cek apakah ini sebuah balasan (reply)
        if (!empty($validated['parent_id'])) {
            $parentComment = Comment::find($validated['parent_id']);
            if (!$parentComment) {
                return response()->json(['message' => 'Komentar induk tidak ditemukan.'], 404);
            }
            if ((int) $parentComment->document_id !== (int) $document->id) {
                return response()->json(['message' => 'Komentar induk berasal dari dokumen lain.'], 422);
            }
            // Warisi atribut dari komentar induk
            $dataToCreate['parent_id'] = $parentComment->id;
            $dataToCreate['page_number'] = $parentComment->page_number;
            $dataToCreate['type'] = $parentComment->type;
            $dataToCreate['position'] = $parentComment->position;
            if (!isset($validated['created_at_scale']) && $parentComment->created_at_scale) {
                $dataToCreate['created_at_scale'] = $parentComment->created_at_scale;
            }

        } else {
            // Jika ini komentar utama, validasi atribut anotasi
            $annotationData = $request->validate([
                'page_number' => 'required|integer',
                'type' => 'required|in:point,area',
                'position' => 'required|json',
            ]);
            // Gabungkan data anotasi
            $dataToCreate = array_merge($dataToCreate, $annotationData);
        }

        // Buat komentar baru
        $comment = Comment::create($dataToCreate);

        Log::info("Comment created successfully [{$requestId}]", [
            'comment_id' => $comment->id
        ]);

        // Notifikasi lonceng: pembuat dan semua pemeriksa publikasi diberi
        // tahu ada pemeriksaan/balasan, termasuk pelaku sendiri bila ia
        // pembuat atau pemeriksa (tidak harus beda akun).
        $publication = $document->publication;
        $actorName = InAppNotifier::actorName(auth()->user());
        if (!empty($validated['parent_id'])) {
            InAppNotifier::send(
                $this->involvedUserIds($publication, [$parentComment->user_id]),
                auth()->user(),
                'comment_reply',
                'Balasan komentar',
                "{$actorName} membalas komentar pada publikasi \"{$publication->name}\".",
                $publication,
                $comment,
                route('publications.show', $publication)
            );
        } else {
            InAppNotifier::send(
                $this->involvedUserIds($publication),
                auth()->user(),
                'comment_created',
                'Poin pemeriksaan baru',
                "{$actorName} memberi poin pemeriksaan pada publikasi \"{$publication->name}\" halaman {$comment->page_number}.",
                $publication,
                $comment,
                route('publications.show', $publication)
            );
        }

        try {
            $this->autoKirimKeAplikasiB(auth()->user());
        } catch (\Exception $e) {
            // Log error tapi jangan gagalkan proses utama
            Log::error('Gagal kirim ke Aplikasi B: ' . $e->getMessage());
        }

        $comment->load('user');
        return response()->json($comment, 201);
    }

    /**
     * Auto kirim ke Aplikasi B setiap ada comment/pemeriksaan
     * 1 kali per hari per NIP (tidak duplikat)
     */
    private function autoKirimKeAplikasiB($user)
    {
        $today = Carbon::now()->format('Y-m-d');

        $latestComment = Comment::where('user_id', auth()->id())
            ->whereDate('created_at', $today)
            ->with('document.publication')
            ->latest()
            ->first();

        $publicationName = '';
        $publicationId = null;
        $linkBukti = 'https://sipalink.id/publyse/public/';

        if ($latestComment && $latestComment->document && $latestComment->document->publication) {
            $publication = $latestComment->document->publication;
            $publicationName = $publication->name ?? '';
            $publicationId = $publication->id;
            $linkBukti = url($publicationId ? "/publications/{$publicationId}/summary" : '/');
        }

        $namaKegiatan = !empty($publicationName)
            ? "Melakukan Pemeriksaan Publikasi {$publicationName} di Platform Publyse "
            : "Melakukan Pemeriksaan Publikasi di Platform Publyse";

        $sudahAda = DB::connection('khi')
            ->table('daily_activity')
            ->where('nip', $user->nip)
            ->where('tgl', $today)
            ->where('kegiatan', 'LIKE', 'Melakukan Pemeriksaan Publikasi%')
            ->exists();

        if (!$sudahAda) {
            DB::connection('khi')
                ->table('daily_activity')
                ->insert([
                    'nip' => $user->nip,
                    'wfo_wfh' => $user->wfo_wfh ?? 'WFO',
                    'satuan' => 'kali',
                    'kuantitas' => 1,
                    'is_done' => 1,
                    'tgl' => $today,
                    'created_by' => $user->nip,
                    'is_reminded' => 0,
                    'tim_kerja_id' => 15,
                    'project_id' => 14,
                    'kegiatan_utama_id' => 27,
                    'fungsional' => $user->fungsional ?? null,
                    'kegiatan' => $namaKegiatan,
                    'keterangan' => !empty($publicationName)
                        ? "Auto generate dari comment/poin pemeriksaan publikasi: {$publicationName} - " . ($user->name ?? $user->nip)
                        : "Auto generate dari comment/poin pemeriksaan - " . ($user->name ?? $user->nip),
                    'jenis_kegiatan' => 'UTAMA',
                    'berkas' => null,
                    'link' => $linkBukti,
                    'tgl_selesai' => null,
                    'reminder_at' => null,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

            $logMessage = !empty($publicationName)
                ? "Berhasil kirim data pemeriksaan publikasi '{$publicationName}' ke KHI untuk NIP: {$user->nip}"
                : "Berhasil kirim data pemeriksaan ke KHI untuk NIP: {$user->nip}";

            Log::info($logMessage);
        } else {
            Log::info("Data pemeriksaan untuk NIP: {$user->nip} hari ini sudah ada");
        }
    }




    public function update(Request $request, Comment $comment)
    {
        Gate::authorize('update-comment', $comment);

        $validated = $request->validate(['content' => 'required|string']);
        $comment->update($validated);

        $comment->load('user');
        return response()->json($comment);
    }

    public function destroy(Comment $comment)
    {
        Gate::authorize('delete-comment', $comment);

        $comment->delete();
        return response()->json(null, 204); // 204 No Content
    }

    /**
     * Mengubah status sebuah komentar (misal: dari 'open' ke 'done').
     */
    public function updateStatus(Request $request, Comment $comment)
    {
        // Otorisasi: Pastikan user yang login boleh melihat publikasi ini
        // Ini mencegah user sembarangan mengubah status komentar di publikasi lain
        Gate::authorize('view-publication', $comment->document->publication);

        // Hanya yang membuat komen dan pemilik publikasi yang bisa mengubah status komentar
        Gate::authorize('resolve-comment', $comment);

        // Validasi input
        $validated = $request->validate([
            'status' => 'required|in:open,done',
        ]);

        // Update status dan simpan
        $comment->status = $validated['status'];
        $comment->save();

        // Notifikasi lonceng ke pemilik komentar, pembuat, dan semua pemeriksa.
        $publication = $comment->document->publication;
        $actorName = InAppNotifier::actorName(auth()->user());
        $statusLabel = $validated['status'] === 'done' ? 'selesai' : 'dibuka kembali';
        InAppNotifier::send(
            $this->involvedUserIds($publication, [$comment->user_id]),
            auth()->user(),
            'comment_status',
            $validated['status'] === 'done' ? 'Poin pemeriksaan selesai' : 'Poin pemeriksaan dibuka kembali',
            "{$actorName} menandai poin pemeriksaan pada publikasi \"{$publication->name}\" halaman {$comment->page_number} sebagai {$statusLabel}.",
            $publication,
            $comment,
            route('publications.show', $publication)
        );

        // Kirim respons sukses
        return response()->json(['message' => 'Status berhasil diperbarui.']);
    }

    /**
     * Semua pihak yang terlibat di publikasi: pembuat + seluruh pemeriksa,
     * ditambah penerima ekstra (mis. pemilik komentar induk).
     *
     * @param  array<int, int|null>  $extraIds
     * @return array<int, int|null>
     */
    private function involvedUserIds($publication, array $extraIds = []): array
    {
        $reviewerIds = $publication->reviewers()->pluck('users.id')->all();

        return array_merge([$publication->creator_id], $reviewerIds, $extraIds);
    }
}
