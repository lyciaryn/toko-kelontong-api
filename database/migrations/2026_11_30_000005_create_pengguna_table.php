<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengguna', function (Blueprint $table) {
            $table->id('id_pengguna');
            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->string('nama', 100);
            $table->string('email', 150)->unique();
            $table->string('no_hp', 20)->nullable();
            $table->string('password_hash', 255);
            $table->enum('peran', ['pemilik', 'kasir']);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->unsignedTinyInteger('gagal_login')->default(0);
            $table->dateTime('terkunci_sampai')->nullable();
            $table->json('preferensi_notifikasi');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('pengguna')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna');
    }
};
