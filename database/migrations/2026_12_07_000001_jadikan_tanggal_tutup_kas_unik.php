<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu tutup kas per hari untuk toko (sesuai ERD uk_tutup_kas_tanggal).
 * Hitung ulang memperbarui baris hari itu, bukan menambah baris baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutup_kas', function (Blueprint $table) {
            $table->dropIndex(['tanggal']);
            $table->unique('tanggal');
        });
    }

    public function down(): void
    {
        Schema::table('tutup_kas', function (Blueprint $table) {
            $table->dropUnique(['tanggal']);
            $table->index('tanggal');
        });
    }
};
