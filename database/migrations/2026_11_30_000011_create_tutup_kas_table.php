<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutup_kas', function (Blueprint $table) {
            $table->id('id_tutup_kas');
            $table->date('tanggal')->index();
            $table->unsignedBigInteger('id_pengguna');
            $table->decimal('modal_awal', 12, 2);
            $table->json('rincian_pecahan');
            $table->decimal('kas_dihitung', 12, 2);
            $table->decimal('penjualan_tunai', 12, 2);
            $table->decimal('penjualan_qris', 12, 2);
            $table->decimal('penjualan_transfer', 12, 2);
            $table->decimal('kas_seharusnya', 12, 2);
            $table->decimal('selisih', 12, 2);
            $table->string('catatan', 120)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutup_kas');
    }
};
