<?php

namespace Database\Factories;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Produk>
 */
class ProdukFactory extends Factory
{
    public function definition(): array
    {
        $hargaBeli = fake()->numberBetween(2, 60) * 500;

        return [
            'id_kategori' => Kategori::factory(),
            'id_satuan' => Satuan::factory(),
            'barcode' => fake()->unique()->ean13(),
            'nama_produk' => ucwords(fake()->words(fake()->numberBetween(2, 3), true)),
            'foto_url' => null,
            'harga_beli' => $hargaBeli,
            'harga_jual' => self::hargaJual($hargaBeli),
            'stok' => fake()->numberBetween(0, 100),
            'stok_minimum' => fake()->randomElement([5, 10, 15]),
            'tgl_kedaluwarsa' => fake()->optional(0.7)->dateTimeBetween('+10 days', '+1 year'),
        ];
    }

    /** Harga jual = harga beli + margin 10-30%, dibulatkan ke atas ke Rp500. */
    public static function hargaJual(float $hargaBeli): float
    {
        $margin = fake()->randomFloat(2, 0.10, 0.30);

        return ceil($hargaBeli * (1 + $margin) / 500) * 500;
    }
}
