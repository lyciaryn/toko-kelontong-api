<?php

namespace Database\Factories;

use App\Models\Pengguna;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Pengguna>
 */
class PenggunaFactory extends Factory
{
    /** Password bersama semua akun dummy, di-hash sekali saja. */
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'dibuat_oleh' => null,
            'nama' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'no_hp' => fake()->numerify('08##########'),
            'password_hash' => static::$password ??= Hash::make('password'),
            'peran' => 'kasir',
            'status' => 'aktif',
            'gagal_login' => 0,
            'terkunci_sampai' => null,
            'preferensi_notifikasi' => [
                'stok_menipis' => true,
                'kedaluwarsa' => true,
                'transaksi_besar' => true,
                'tutup_kas' => true,
            ],
        ];
    }

    public function pemilik(): static
    {
        return $this->state(['peran' => 'pemilik']);
    }

    public function kasir(): static
    {
        return $this->state(['peran' => 'kasir']);
    }

    public function nonaktif(): static
    {
        return $this->state(['status' => 'nonaktif']);
    }
}
