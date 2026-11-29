<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akun_qris', function (Blueprint $table) {
            $table->id('id_qris');
            $table->unsignedTinyInteger('id_pengaturan');
            $table->string('nama_qris', 100);
            $table->string('nama_merchant', 100);
            $table->string('kota_merchant', 50);
            $table->string('nmid', 20)->unique();
            $table->text('payload_qr');
            $table->string('gambar_url', 255);
            $table->boolean('terverifikasi')->default(false);
            $table->boolean('dipakai_di_kasir')->default(false);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('id_pengaturan')->references('id_pengaturan')->on('pengaturan_toko')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akun_qris');
    }
};
