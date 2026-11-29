<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use Illuminate\Database\Seeder;

/**
 * Akun dummy untuk pengembangan. Semua akun memakai password: password
 *  - pemilik@toko.test (pemilik)
 *  - kasir@toko.test   (kasir)
 *  - 2 kasir acak lain, 1 di antaranya nonaktif
 */
class PenggunaSeeder extends Seeder
{
    public function run(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create([
            'nama' => 'Pemilik Toko',
            'email' => 'pemilik@toko.test',
        ]);

        Pengguna::factory()->kasir()->create([
            'nama' => 'Kasir Utama',
            'email' => 'kasir@toko.test',
            'dibuat_oleh' => $pemilik->id_pengguna,
        ]);

        Pengguna::factory()->kasir()->create(['dibuat_oleh' => $pemilik->id_pengguna]);
        Pengguna::factory()->kasir()->nonaktif()->create(['dibuat_oleh' => $pemilik->id_pengguna]);
    }
}
