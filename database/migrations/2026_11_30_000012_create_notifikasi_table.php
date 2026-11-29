<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id('id_notifikasi');
            $table->unsignedBigInteger('id_pengguna');
            $table->unsignedBigInteger('id_produk')->nullable();
            $table->unsignedBigInteger('id_transaksi')->nullable();
            $table->string('tipe', 30);
            $table->string('judul', 150);
            $table->text('pesan');
            $table->dateTime('dibaca_pada')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
            $table->foreign('id_produk')->references('id_produk')->on('produk')->nullOnDelete();
            $table->foreign('id_transaksi')->references('id_transaksi')->on('transaksi')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
