<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Publication;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

         $isAdmin = $user->id === 1;

        // Filter tahun: bawaan tahun berjalan, ?tahun=semua untuk semua.
        $tahunTerpilih = Publication::tahunFilterDariInput($request->query('tahun'));
        $daftarTahun = Publication::daftarTahunEfektif();

        if ($isAdmin) {
            // Admin melihat semua publikasi pada tahun terpilih
            $myCreations = Publication::with('reviewers', 'creator')
                                    ->tahunEfektif($tahunTerpilih)
                                    ->latest()
                                    ->get();

            $myAssignments = Publication::with('creator', 'reviewers')
                                      ->tahunEfektif($tahunTerpilih)
                                      ->latest()
                                      ->get();
        } else {
            // User biasa hanya melihat publikasi mereka sendiri
            $myCreations = $user->createdPublications()
                                ->with('reviewers')
                                ->tahunEfektif($tahunTerpilih)
                                ->latest()
                                ->get();

            $myAssignments = $user->assignedPublications()
                                  ->with('creator')
                                  ->tahunEfektif($tahunTerpilih)
                                  ->latest()
                                  ->get();
        }

        // Kirim data ke view beserta status admin dan filter tahun
        return view('dashboard', compact(
            'myCreations',
            'myAssignments',
            'isAdmin',
            'tahunTerpilih',
            'daftarTahun'
        ));
    }
}
