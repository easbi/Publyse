<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\SuperilisController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ArcRegistrationController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/


// POST /login ditangani route Breeze di routes/auth.php (dengan throttle
// percobaan login). Route login kustom tanpa throttle dihapus pada paket
// perbaikan 1 hasil audit 2026-12-24.

Route::get('/sanctum/csrf-cookie', function () {
    return response()->json(['csrf' => true]);
});

Route::get('/', function () {
    // Cek apakah pengguna sudah login
    if (Auth::check()) {
        // Jika ya, arahkan ke route yang bernama 'dashboard'
        return redirect()->route('dashboard');
    }
    // Jika tidak, tampilkan halaman selamat datang
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
     ->middleware(['auth'])->name('dashboard');

Route::get('/publications/{publication}/summary', [PublicationController::class, 'summary'])
    ->name('publications.summary');

Route::middleware('auth')->group(function () {
    // Notifikasi lonceng di dalam sistem
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    // Pendaftaran publikasi ARC, khusus admin (2026-12-24)
    Route::middleware('can:admin-access')->prefix('pendaftaran-arc')->name('arc.')->group(function () {
        Route::get('/', [ArcRegistrationController::class, 'index'])->name('index');
        Route::get('/manual', [ArcRegistrationController::class, 'createManual'])->name('manual');
        Route::post('/manual', [ArcRegistrationController::class, 'storeManual'])->name('manual.store');
        Route::get('/impor', [ArcRegistrationController::class, 'importForm'])->name('import');
        Route::post('/impor/pratinjau', [ArcRegistrationController::class, 'previewImport'])->name('import.preview');
        Route::post('/impor/konfirmasi', [ArcRegistrationController::class, 'confirmImport'])->name('import.confirm');
        Route::get('/template', [ArcRegistrationController::class, 'template'])->name('template');
        Route::patch('/{publication}/pengaturan', [ArcRegistrationController::class, 'updateSettings'])->name('settings.update');
    });

    // Route untuk menampilkan semua publikasi
    Route::get('/publications', [PublicationController::class, 'index'])->name('publications.index');

    // Route untuk menampilkan detail satu publikasi (halaman reviewer)
    Route::get('/publications/{publication}', [PublicationController::class, 'show'])->name('publications.show');

    // Route untuk menampilkan halaman form tambah data
    Route::get('/publication/create', [PublicationController::class, 'create'])->name('publications.create');

    // Route untuk menyimpan data baru dari form
    Route::post('/publications', [PublicationController::class, 'store'])->name('publications.store');

    // Route untuk menyimpan file PDF versi baru ke publikasi yang sudah ada
    Route::post('/publications/{publication}/documents', [DocumentController::class, 'store'])->name('documents.store');

    // Route untuk menampilkan halaman form edit
    Route::get('/publications/{publication}/edit', [PublicationController::class, 'edit'])->name('publications.edit');

    // Route untuk memproses update dari form edit
    Route::put('/publications/{publication}', [PublicationController::class, 'update'])->name('publications.update');

    // Route untuk menghapus sebuah publikasi
    Route::delete('/publications/{publication}', [PublicationController::class, 'destroy'])->name('publications.destroy');

    // Route untuk menampilkan halaman form penugasan pemeriksa
    Route::get('/publications/{publication}/assign', [PublicationController::class, 'assignForm'])->name('publications.assign.form');

    // Route untuk menyimpan atau memperbarui daftar pemeriksa
    Route::post('/publications/{publication}/assign', [PublicationController::class, 'syncReviewers'])->name('publications.assign.sync');

    // Route::get('/publications/{publication}/summary', [PublicationController::class, 'summary'])->name('publications.summary');

    Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn(Request $request) => $request->user());

    // Routes untuk Komentar
    Route::prefix('api')->name('api.')->group(function () {
        Route::post('/comments', [CommentController::class, 'store'])->name('api.comments.store');
        Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('api.comments.update');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('api.comments.destroy');
        Route::patch('/comments/{comment}/status', [CommentController::class, 'updateStatus'])->name('api.comments.updateStatus');
    });

    // Route untuk menampilkan halaman form cetak surat
    Route::get('/publications/{publication}/superilis/create', [SuperilisController::class, 'create'])->name('superilis.create');

    // Route untuk memproses form dan menghasilkan PDF
    Route::post('/publications/{publication}/superilis/generate', [SuperilisController::class, 'generate'])->name('superilis.generate');


});

});


require __DIR__.'/auth.php'; // Jika Anda menggunakan starter kit seperti Breeze

