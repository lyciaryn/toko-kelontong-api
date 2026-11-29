<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('satuan', function (Blueprint $table) {
            $table->id('id_satuan');
            $table->string('nama_satuan', 20)->unique();
            $table->string('singkatan', 10);
            $table->boolean('boleh_desimal')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satuan');
    }
};
