<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan_toko', function (Blueprint $table) {
            $table->tinyIncrements('id_pengaturan');
            $table->string('nama_toko', 100);
            $table->string('alamat', 255);
            $table->string('no_whatsapp', 20);
            $table->string('logo_url', 255)->nullable();
            $table->decimal('stok_minimum_default', 10, 2)->default(0);
            $table->decimal('batas_transaksi_besar', 12, 2)->default(0);
            $table->decimal('modal_awal_default', 12, 2)->default(0);
            $table->boolean('tunai_aktif')->default(true);
            $table->boolean('transfer_aktif')->default(false);
            $table->boolean('qris_aktif')->default(false);
            $table->dateTime('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_toko');
    }
};
