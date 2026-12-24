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
     * Filter publikasi berdasarkan tahun efektif: arc_year bila terisi,
     * selain itu tahun dari release_date. Rentang tanggal dipakai agar
     * aman di MySQL maupun SQLite (tanpa fungsi YEAR()).
     */
    public function scopeTahunEfektif($query, ?int $tahun)
    {
        if ($tahun === null) {
            return $query;
        }

        return $query->where(function ($q) use ($tahun) {
            $q->where('publications.arc_year', $tahun)
                ->orWhere(function ($q2) use ($tahun) {
                    $q2->whereNull('publications.arc_year')
                        ->whereBetween('publications.release_date', [
                            $tahun . '-01-01',
                            $tahun . '-12-31',
                        ]);
                });
        });
    }

    /**
     * Tahun-tahun efektif yang benar-benar ada datanya, urut menurun.
     * Tahun berjalan selalu disertakan walau belum ada publikasi,
     * karena itu pilihan bawaan filter.
     *
     * @return int[]
     */
    public static function daftarTahunEfektif(): array
    {
        $tahun = static::query()
            ->select(['arc_year', 'release_date'])
            ->get()
            ->map(function ($publication) {
                if ($publication->arc_year) {
                    return (int) $publication->arc_year;
                }

                return $publication->release_date
                    ? (int) substr((string) $publication->release_date, 0, 4)
                    : null;
            })
            ->filter()
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return $tahun;
    }

    /**
     * Baca pilihan filter tahun dari query string (?tahun=2027|semua).
     * Mengembalikan tahun terpilih, atau null untuk "semua tahun".
     * Input tidak valid jatuh ke tahun berjalan.
     */
    public static function tahunFilterDariInput($input): ?int
    {
        if ($input === 'semua') {
            return null;
        }

        if (is_string($input) && preg_match('/^\d{4}$/', $input)) {
            $tahun = (int) $input;

            if ($tahun >= 1900 && $tahun <= 2100) {
                return $tahun;
            }
        }

        return (int) now()->year;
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
