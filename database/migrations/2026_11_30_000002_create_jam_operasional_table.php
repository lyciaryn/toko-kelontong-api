<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jam_operasional', function (Blueprint $table) {
            $table->tinyIncrements('id_jam');
            $table->unsignedTinyInteger('id_pengaturan');
            $table->unsignedTinyInteger('hari'); // 1 = Senin ... 7 = Minggu
            $table->boolean('buka')->default(true);
            $table->time('jam_buka')->nullable();
            $table->time('jam_tutup')->nullable();
            $table->dateTime('updated_at')->useCurrent();

            $table->foreign('id_pengaturan')->references('id_pengaturan')->on('pengaturan_toko')->cascadeOnDelete();
            $table->unique(['id_pengaturan', 'hari']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jam_operasional');
    }
};
