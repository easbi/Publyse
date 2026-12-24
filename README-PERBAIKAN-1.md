# Publyse — Paket Perbaikan 1 (Audit 24 Desember 2026)

Paket ini menutup temuan kritis dan tinggi dari laporan audit
`laporan-audit-publyse-2026-12-24.md`. Isinya file pengganti (overlay)
dengan struktur folder sama seperti repo `easbi/publyse`.

## Isi perubahan

| File | Perbaikan |
|---|---|
| `resources/js/components/CommentManagement.vue` | Isi komentar di-escape sebelum `v-html` — menutup stored XSS. Highlight pencarian tetap jalan. |
| `app/Http/Controllers/Api/CommentController.php` | Simpan komentar wajib Gate `view-publication`; balasan wajib satu dokumen dengan komentar induk; isi komentar tidak lagi ditulis ke log. |
| `app/Http/Controllers/SuperilisController.php` | Cetak surat wajib Gate `manage-publication`. |
| `routes/web.php` | `POST /login` kustom tanpa throttle dihapus; login kembali ke route Breeze yang membatasi percobaan. |
| `app/Http/Middleware/CorsMiddleware.php` | `$next` dipanggil sekali (sebelumnya dua kali — handler POST jalan dobel, sangat mungkin akar bug double-save); header CORS `*` dibuang. |
| `app/Models/User.php` | `email`, `no_hp`, `nip` disembunyikan dari JSON. Akses server-side tetap berfungsi. |
| `database/seeders/MainSeeder.php` | Kata sandi akun contoh dibaca dari `.env` (`SEED_PEMBUAT_PASSWORD`, `SEED_PEMERIKSA_PASSWORD`); seeder berhenti bila belum diisi. |
| `tests/Feature/PublyseSecurityFixTest.php` | Tes baru: orang luar ditolak berkomentar, pemeriksa diizinkan, Superilis ditolak untuk bukan pembuat, JSON user tanpa data pribadi. |

## Wajib dilakukan manual di server (tidak bisa dari kode)

1. **Cek akun seeder di database live** (`pembuat@bps.go.id`, `pemeriksa@bps.go.id`).
   Bila ada dan kata sandinya masih bawaan seeder lama, **ganti sekarang juga** —
   kata sandi lama sudah terlanjur ada di riwayat repo publik, jadi mengganti
   file saja tidak cukup. Bila akunnya tidak dipakai, nonaktifkan/hapus.
2. Setelah deploy, uji: login normal, pemeriksa berkomentar, unggah versi PDF,
   cetak surat Superilis sebagai pembuat publikasi.

## Cara pasang

Jalur GitHub (disarankan): salin isi paket ini menimpa repo lokal Publyse,
commit, push, lalu di cPanel lakukan Update from Remote + Deploy seperti biasa,
dan build ulang aset frontend (`npm run build`) karena ada perubahan Vue.
Bila build dilakukan di PC, ikutkan hasil `public/build` dalam commit.

Jalur langsung: ekstrak zip ini di folder aplikasi Publyse di cPanel
(menimpa file lama), lalu build aset dan bersihkan cache:
`php artisan route:clear && php artisan config:clear`.

Tidak ada migrasi database pada paket ini.

## Belum termasuk (paket berikutnya)

Tutup registrasi umum/login KHI, link ringkasan bertoken, PDF ke disk privat,
pagination daftar publikasi, naik versi Laravel dan PDF.js, migrasi notifikasi
WA ke Notify WA.
