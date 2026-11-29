<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Isi database dengan data dummy toko kelontong.
     * Jalankan ulang dari nol: php artisan migrate:fresh --seed
     */
    public function run(): void
    {
        $this->call([
            MasterDataSeeder::class,
            PenggunaSeeder::class,
            ProdukSeeder::class,
            TransaksiSeeder::class,
            NotifikasiSeeder::class,
        ]);
    }
}
