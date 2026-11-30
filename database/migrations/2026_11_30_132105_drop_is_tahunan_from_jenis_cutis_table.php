<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * is_tahunan tidak pernah dibaca logika apa pun — 16 kemunculan di
     * seluruh repo, semuanya penulisan atau tampilan (form, tabel, filter,
     * seeder, factory, test). Tidak ada satu pun percabangan atau query
     * yang memakainya.
     *
     * Lebih buruk dari sekadar mati: isinya berbohong. Cuti Tahunan punya
     * is_tahunan = true sementara periode_kuota = 'semesteran', dan helper
     * text-nya menjanjikan "kuota di-reset tiap tahun". Sementara
     * periode_kuota, yang benar-benar menentukan perilaku, tidak muncul di
     * panel sama sekali — admin memegang tuas yang tidak tersambung.
     */
    public function up(): void
    {
        Schema::table('jenis_cutis', function (Blueprint $table) {
            $table->dropColumn('is_tahunan');
        });
    }

    public function down(): void
    {
        Schema::table('jenis_cutis', function (Blueprint $table) {
            $table->boolean('is_tahunan')->default(true)->after('nama');
        });
    }
};
