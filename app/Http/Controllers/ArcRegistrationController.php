<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Publication;
use App\Models\User;
use App\Services\ArcImportParser;
use App\Services\InAppNotifier;
use App\Services\SpreadsheetFetcher;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Pendaftaran publikasi ARC oleh admin (2026-12-24).
 *
 * Tiga tab: Daftar ARC, Input Manual, Impor Data (link spreadsheet atau
 * upload Excel, selalu lewat pratinjau). PJ yang dipilih admin menjadi
 * creator_id; PJ dan tanggal pemeriksaan boleh kosong dan diatur
 * belakangan dari daftar. Semua route dibatasi gate admin-access.
 */
class ArcRegistrationController extends Controller
{
    private const SESSION_PREVIEW = 'arc_import_preview';

    /**
     * Tab Daftar ARC: ringkasan, filter, dan tabel publikasi ARC.
     */
    public function index(Request $request)
    {
        $years = Publication::arc()
            ->whereNotNull('arc_year')
            ->distinct()
            ->orderByDesc('arc_year')
            ->pluck('arc_year');

        $year = (int) $request->query('year', $years->first() ?? (now()->year + 1));
        $status = $request->query('status');
        $search = trim((string) $request->query('q', ''));

        $publications = Publication::arc()
            ->where('arc_year', $year)
            ->with('creator')
            ->withCount('documents')
            ->orderBy('release_date')
            ->get();

        $summary = [
            'total' => $publications->count(),
            'menunggu' => $publications->filter(fn ($p) => $p->statusLabel() === 'Menunggu naskah')->count(),
            'pemeriksaan' => $publications->filter(fn ($p) => $p->statusLabel() === 'Dalam pemeriksaan')->count(),
            'siap' => $publications->filter(fn ($p) => $p->statusLabel() === 'Siap rilis')->count(),
        ];

        if ($status) {
            $publications = $publications->filter(fn ($p) => $p->statusLabel() === $status)->values();
        }

        if ($search !== '') {
            $publications = $publications->filter(
                fn ($p) => mb_stripos($p->name, $search) !== false
            )->values();
        }

        return view('arc.index', [
            'publications' => $publications,
            'summary' => $summary,
            'years' => $years,
            'year' => $year,
            'status' => $status,
            'search' => $search,
            'users' => $this->pjOptions(),
        ]);
    }

    /**
     * Tab Input Manual.
     */
    public function createManual()
    {
        return view('arc.manual', [
            'users' => $this->pjOptions(),
            'defaultYear' => now()->year + 1,
        ]);
    }

    public function storeManual(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'title_en' => 'nullable|string|max:200',
            'category' => 'required|string|max:100',
            'language' => 'required|string|max:100',
            'frequency' => 'required|string|max:50',
            'arc_year' => 'required|integer|min:2000|max:2100',
            'release_date' => 'required|date',
            'review_deadline' => 'nullable|date',
            'pj_id' => 'nullable|exists:users,id',
            'document_file' => 'nullable|file|mimes:pdf|max:30720', // maks 30 MB
        ]);

        $publication = Publication::create([
            'name' => $validated['name'],
            'title_en' => $validated['title_en'] ?? null,
            'category' => $validated['category'],
            'language' => $validated['language'],
            'frequency' => $validated['frequency'],
            'type' => 'arc',
            'arc_year' => $validated['arc_year'],
            'release_date' => $validated['release_date'],
            'review_deadline' => $validated['review_deadline'] ?? null,
            'creator_id' => $validated['pj_id'] ?? null,
            'registered_by' => auth()->id(),
        ]);

        if ($request->hasFile('document_file')) {
            $this->storeManuscript($request, $publication);
        }

        if ($publication->creator_id) {
            $this->notifyPj($publication, 'arc_registered');
        }

        return redirect()
            ->route('arc.index', ['year' => $publication->arc_year])
            ->with('success', 'Publikasi ARC "' . $publication->name . '" berhasil didaftarkan.');
    }

    /**
     * Tab Impor Data (form link spreadsheet / upload Excel).
     */
    public function importForm()
    {
        $preview = session()->get(self::SESSION_PREVIEW);

        return view('arc.import', [
            'users' => $this->pjOptions(),
            'defaultYear' => $preview['arc_year'] ?? (now()->year + 1),
            'preview' => $preview ? [
                'arc_year' => $preview['arc_year'],
                'rows' => $preview['rows'],
                'source' => 'pratinjau sebelumnya',
            ] : null,
        ]);
    }

    /**
     * Baca spreadsheet/Excel lalu tampilkan pratinjau.
     * Belum ada data yang tersimpan pada tahap ini.
     */
    public function previewImport(Request $request)
    {
        $validated = $request->validate([
            'arc_year' => 'required|integer|min:2000|max:2100',
            'spreadsheet_url' => 'nullable|url|max:500',
            'excel_file' => 'nullable|file|mimes:xlsx|max:5120',
        ]);

        if (empty($validated['spreadsheet_url']) && !$request->hasFile('excel_file')) {
            return back()
                ->withInput()
                ->withErrors(['spreadsheet_url' => 'Tempel link spreadsheet atau unggah file Excel terlebih dahulu.']);
        }

        try {
            if (!empty($validated['spreadsheet_url'])) {
                $rows = ArcImportParser::parseCsv(
                    SpreadsheetFetcher::fetchCsv($validated['spreadsheet_url'])
                );
                $source = 'link spreadsheet';
            } else {
                $rows = ArcImportParser::parseXlsx($request->file('excel_file')->getRealPath());
                $source = 'file Excel';
            }
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return back()->withInput()->withErrors(['spreadsheet_url' => $e->getMessage()]);
        }

        if ($rows === []) {
            return back()
                ->withInput()
                ->withErrors(['spreadsheet_url' => 'Tidak ada baris publikasi yang terbaca dari ' . $source . '.']);
        }

        $year = (int) $validated['arc_year'];
        $rows = $this->markDuplicates($rows, $year);

        session()->put(self::SESSION_PREVIEW, [
            'arc_year' => $year,
            'rows' => $rows,
        ]);

        return view('arc.import', [
            'users' => $this->pjOptions(),
            'defaultYear' => $year,
            'preview' => [
                'arc_year' => $year,
                'rows' => $rows,
                'source' => $source,
            ],
        ]);
    }

    /**
     * Simpan baris pratinjau yang dicentang admin.
     */
    public function confirmImport(Request $request)
    {
        $preview = session()->get(self::SESSION_PREVIEW);

        if (!$preview || empty($preview['rows'])) {
            return redirect()
                ->route('arc.import')
                ->withErrors(['spreadsheet_url' => 'Pratinjau impor sudah tidak tersedia. Baca ulang spreadsheet atau Excel-nya.']);
        }

        $validated = $request->validate([
            'selected' => 'nullable|array',
            'selected.*' => 'integer',
            'pj_id' => 'nullable|array',
            'pj_id.*' => 'nullable|exists:users,id',
            'review_deadline' => 'nullable|array',
            'review_deadline.*' => 'nullable|date',
        ]);

        $year = (int) $preview['arc_year'];
        $selected = array_map('intval', $validated['selected'] ?? []);
        $created = 0;
        $skipped = 0;

        // Cek ulang duplikat saat konfirmasi, untuk berjaga-jaga data
        // berubah di antara pratinjau dan konfirmasi.
        $existingTitles = $this->existingArcTitles($year);

        foreach ($preview['rows'] as $index => $row) {
            if (!in_array($index, $selected, true)) {
                continue;
            }

            $normalized = Publication::normalizeTitle($row['name']);
            if (!empty($row['duplicate']) || isset($existingTitles[$normalized])) {
                $skipped++;
                continue;
            }

            $publication = Publication::create([
                'name' => $row['name'],
                'title_en' => $row['title_en'],
                'category' => $row['category'],
                'language' => $row['language'],
                'frequency' => $row['frequency'],
                'type' => 'arc',
                'arc_year' => $year,
                'release_date' => $row['release_date'],
                'review_deadline' => $validated['review_deadline'][$index] ?? null,
                'creator_id' => $validated['pj_id'][$index] ?? null,
                'registered_by' => auth()->id(),
            ]);

            $existingTitles[$normalized] = true;
            $created++;

            if ($publication->creator_id) {
                $this->notifyPj($publication, 'arc_registered');
            }
        }

        session()->forget(self::SESSION_PREVIEW);

        return redirect()
            ->route('arc.index', ['year' => $year])
            ->with('success', 'Impor selesai: ' . $created . ' publikasi ARC ' . $year
                . ' berhasil didaftarkan, ' . $skipped . ' dilewati karena sudah terdaftar.');
    }

    /**
     * Unduh template Excel impor.
     */
    public function template()
    {
        $path = ArcImportParser::buildTemplateXlsx();

        return response()
            ->download($path, 'template-pendaftaran-arc.xlsx')
            ->deleteFileAfterSend(true);
    }

    /**
     * Atur PJ dan tanggal pemeriksaan belakangan dari daftar ARC.
     */
    public function updateSettings(Request $request, Publication $publication)
    {
        $validated = $request->validate([
            'pj_id' => 'nullable|exists:users,id',
            'review_deadline' => 'nullable|date',
        ]);

        $previousPjId = $publication->creator_id;

        $publication->update([
            'creator_id' => $validated['pj_id'] ?? null,
            'review_deadline' => $validated['review_deadline'] ?? null,
        ]);

        if ($publication->creator_id && (int) $publication->creator_id !== (int) $previousPjId) {
            $this->notifyPj($publication, 'pj_assigned');
        }

        return back()->with('success', 'Pengaturan publikasi "' . $publication->name . '" berhasil diperbarui.');
    }

    private function pjOptions()
    {
        return User::orderBy('fullname')->get(['id', 'fullname', 'username']);
    }

    private function existingArcTitles(int $year): array
    {
        return Publication::arc()
            ->where('arc_year', $year)
            ->pluck('name')
            ->mapWithKeys(fn ($name) => [Publication::normalizeTitle($name) => true])
            ->all();
    }

    private function markDuplicates(array $rows, int $year): array
    {
        $existing = $this->existingArcTitles($year);
        $seenInFile = [];

        foreach ($rows as $index => $row) {
            $normalized = Publication::normalizeTitle($row['name']);
            $rows[$index]['duplicate'] = isset($existing[$normalized]) || isset($seenInFile[$normalized]);
            $seenInFile[$normalized] = true;
        }

        return $rows;
    }

    /**
     * Unggah naskah PDF versi pertama, pola yang sama dengan
     * PublicationController@store.
     */
    private function storeManuscript(Request $request, Publication $publication): void
    {
        $path = $request->file('document_file')->store('documents', 'public');

        $source = storage_path('app/public/' . $path);
        $destination = public_path('storage/' . $path);

        if (!file_exists(dirname($destination))) {
            mkdir(dirname($destination), 0755, true);
        }

        if (file_exists($source)) {
            copy($source, $destination);
        }

        Document::create([
            'publication_id' => $publication->id,
            'original_filename' => $request->file('document_file')->getClientOriginalName(),
            'stored_path' => $path,
            'version' => 1,
            'uploader_id' => $publication->creator_id ?? auth()->id(),
        ]);
    }

    private function notifyPj(Publication $publication, string $type): void
    {
        $releaseDate = Carbon::parse($publication->release_date)
            ->locale('id')
            ->translatedFormat('d F Y');

        $title = $type === 'pj_assigned'
            ? 'Anda ditetapkan sebagai PJ publikasi ARC'
            : 'Publikasi ARC didaftarkan untuk Anda';

        InAppNotifier::send(
            [$publication->creator_id],
            auth()->user(),
            $type,
            $title,
            'Publikasi "' . $publication->name . '" (ARC ' . $publication->arc_year
                . ') dijadwalkan rilis ' . $releaseDate
                . '. Silakan unggah naskah dan atur pemeriksa di Publyse.',
            $publication,
            null,
            route('publications.show', $publication)
        );
    }
}
