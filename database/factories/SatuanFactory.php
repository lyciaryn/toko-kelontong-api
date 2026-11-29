<?php

namespace Database\Factories;

use App\Models\Satuan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Satuan>
 */
class SatuanFactory extends Factory
{
    public function definition(): array
    {
        $nama = ucfirst(fake()->unique()->lexify('??????'));

        return [
            'nama_satuan' => $nama,
            'singkatan' => strtolower(substr($nama, 0, 3)),
            'boleh_desimal' => fake()->boolean(20),
        ];
    }
}
