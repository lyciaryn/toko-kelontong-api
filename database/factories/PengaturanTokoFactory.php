<?php

namespace Database\Factories;

use App\Models\PengaturanToko;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PengaturanToko>
 */
class PengaturanTokoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama_toko' => 'Toko Kelontong '.fake()->lastName(),
            'alamat' => fake()->address(),
            'no_whatsapp' => fake()->numerify('08##########'),
            'logo_url' => null,
            'stok_minimum_default' => 10,
            'batas_transaksi_besar' => 150000,
            'modal_awal_default' => 200000,
            'tunai_aktif' => true,
            'transfer_aktif' => true,
            'qris_aktif' => true,
        ];
    }
}
