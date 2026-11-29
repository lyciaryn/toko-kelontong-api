<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stok_masuk', function (Blueprint $table) {
            $table->id('id_stok_masuk');
            $table->unsignedBigInteger('id_produk');
            $table->unsignedBigInteger('id_pengguna');
            $table->unsignedBigInteger('id_satuan_kemasan')->nullable();
            $table->integer('jumlah_kemasan')->nullable();
            $table->decimal('isi_per_kemasan', 10, 2)->nullable();
            $table->decimal('harga_per_kemasan', 12, 2)->nullable();
            $table->decimal('qty_masuk', 10, 2);
            $table->decimal('harga_beli_satuan', 12, 2);
            $table->string('nama_supplier', 100)->nullable();
            $table->dateTime('waktu')->useCurrent();

            $table->foreign('id_produk')->references('id_produk')->on('produk')->restrictOnDelete();
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->restrictOnDelete();
            $table->foreign('id_satuan_kemasan')->references('id_satuan')->on('satuan')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_masuk');
    }
};
