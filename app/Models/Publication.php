<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Publication extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'release_date',
        'review_deadline',
        'creator_id',
        // Metadata pendaftaran ARC (2026-12-24)
        'type',
        'arc_year',
        'title_en',
        'category',
        'language',
        'frequency',
        'registered_by',
        'ready_at',
    ];

    protected $casts = [
        'arc_year' => 'integer',
        'ready_at' => 'datetime',
    ];

    /**
     * User yang membuat publikasi ini. Untuk publikasi ARC ini adalah PJ
     * yang dipilih admin; boleh null bila PJ belum ditentukan.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Admin yang mendaftarkan publikasi ARC ini.
     */
    public function registeredBy()
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /**
     * Semua dokumen (PDF) yang terkait dengan publikasi ini.
     */
    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Para pemeriksa (reviewer) yang ditugaskan untuk publikasi ini.
     */
    public function reviewers()
    {
        return $this->belongsToMany(User::class, 'publication_user', 'publication_id', 'reviewer_id')
                    ->withTimestamps();
    }

    public function scopeArc($query)
    {
        return $query->where('type', 'arc');
    }

    /**
     * Status turunan publikasi ARC:
     * surat siap rilis sudah dicetak = Siap rilis, sudah ada naskah =
     * Dalam pemeriksaan, belum ada naskah = Menunggu naskah.
     */
    public function statusLabel(): string
    {
        if ($this->ready_at) {
            return 'Siap rilis';
        }

        $documentsCount = $this->documents_count ?? $this->documents()->count();

        return $documentsCount > 0 ? 'Dalam pemeriksaan' : 'Menunggu naskah';
    }

    /**
     * Normalisasi judul untuk deteksi duplikat impor (huruf kecil,
     * spasi berlebih dan tanda baca dirapikan).
     */
    public static function normalizeTitle(?string $title): string
    {
        $title = mb_strtolower(trim((string) $title));
        $title = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $title);

        return trim(preg_replace('/\s+/', ' ', $title));
    }
}
