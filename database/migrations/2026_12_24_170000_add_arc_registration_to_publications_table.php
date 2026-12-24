<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran ARC oleh admin (2026-12-24).
 *
 * Kolom baru menyimpan metadata ARC dari sheet konfirmasi. PJ yang dipilih
 * admin masuk ke creator_id, tetapi PJ dan tanggal pemeriksaan boleh
 * dikosongkan dulu dan diatur admin belakangan, jadi keduanya nullable.
 *
 * ready_at menandai surat pernyataan siap rilis (Superilis) sudah dicetak;
 * tabel superilis sendiri hanya key-value pengaturan, tidak punya relasi
 * per publikasi, jadi status "Siap rilis" tidak bisa diturunkan darinya.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('type')->nullable(); // 'arc' untuk pendaftaran ARC
            $table->integer('arc_year')->nullable();
            $table->string('title_en')->nullable();
            $table->string('category')->nullable();
            $table->string('language')->nullable();
            $table->string('frequency')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ready_at')->nullable();
        });

        Schema::table('publications', function (Blueprint $table) {
            $table->foreignId('creator_id')->nullable()->change();
            $table->date('review_deadline')->nullable()->change();
        });
    }

    public function down()
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropForeign(['registered_by']);
            $table->dropColumn([
                'type',
                'arc_year',
                'title_en',
                'category',
                'language',
                'frequency',
                'registered_by',
                'ready_at',
            ]);
        });

        // Mengembalikan NOT NULL hanya aman bila tidak ada baris dengan
        // creator_id / review_deadline kosong.
        Schema::table('publications', function (Blueprint $table) {
            $table->foreignId('creator_id')->nullable(false)->change();
            $table->date('review_deadline')->nullable(false)->change();
        });
    }
};
