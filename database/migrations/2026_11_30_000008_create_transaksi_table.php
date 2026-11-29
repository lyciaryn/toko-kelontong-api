<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi', function (Blueprint $table) {
            $table->id('id_transaksi');
            $table->string('no_transaksi', 20)->unique();
            $table->unsignedBigInteger('id_kasir');
            $table->unsignedBigInteger('id_qris')->nullable();
            $table->dateTime('waktu')->useCurrent()->index();
            $table->enum('metode_bayar', ['tunai', 'transfer', 'qris']);
            $table->decimal('total', 12, 2);
            $table->decimal('uang_diterima', 12, 2)->default(0);
            $table->decimal('kembalian', 12, 2)->default(0);
            $table->boolean('dana_dikonfirmasi')->default(false);
            $table->string('catatan', 100)->nullable();
            $table->enum('status', ['menunggu', 'selesai', 'dibatalkan'])->default('selesai');
            $table->dateTime('dibatalkan_pada')->nullable();
            $table->string('alasan_batal', 150)->nullable();

            $table->foreign('id_kasir')->references('id_pengguna')->on('pengguna')->restrictOnDelete();
            $table->foreign('id_qris')->references('id_qris')->on('akun_qris')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi');
    }
};
