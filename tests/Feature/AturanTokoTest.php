<?php

namespace Tests\Feature;

use App\Models\PengaturanToko;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Stok minimum bawaan & batas transaksi besar di Pengaturan. Jalankan: php artisan test --filter=AturanTokoTest */
class AturanTokoTest extends TestCase
{
    use RefreshDatabase;

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function kasir(): static
    {
        return $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');
    }

    public function test_pemilik_melihat_aturan_toko(): void
    {
        PengaturanToko::factory()->create(['stok_minimum_default' => 5, 'batas_transaksi_besar' => 250000]);

        $this->pemilik()->getJson('/api/toko/aturan')
            ->assertOk()
            ->assertExactJson(['data' => ['stok_minimum_default' => 5, 'batas_transaksi_besar' => 250000]]);
    }

    public function test_pemilik_mengubah_aturan_toko(): void
    {
        PengaturanToko::factory()->create(['stok_minimum_default' => 5, 'batas_transaksi_besar' => 250000]);

        $this->pemilik()->putJson('/api/toko/aturan', ['stok_minimum_default' => 10, 'batas_transaksi_besar' => 1000000])
            ->assertOk()
            ->assertJsonPath('message', 'Aturan toko disimpan.')
            ->assertJsonPath('data.stok_minimum_default', 10)
            ->assertJsonPath('data.batas_transaksi_besar', 1000000);

        $toko = PengaturanToko::first();
        $this->assertEquals(10, (float) $toko->stok_minimum_default);
        $this->assertEquals(1000000, (float) $toko->batas_transaksi_besar);
    }

    public function test_batas_nol_boleh_untuk_mematikan_alert(): void
    {
        PengaturanToko::factory()->create();

        $this->pemilik()->putJson('/api/toko/aturan', ['stok_minimum_default' => 0, 'batas_transaksi_besar' => 0])
            ->assertOk()
            ->assertJsonPath('data.batas_transaksi_besar', 0);
    }

    public function test_nilai_negatif_atau_kosong_ditolak(): void
    {
        PengaturanToko::factory()->create();

        $this->pemilik()->putJson('/api/toko/aturan', ['stok_minimum_default' => -1, 'batas_transaksi_besar' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stok_minimum_default', 'batas_transaksi_besar']);

        $this->pemilik()->putJson('/api/toko/aturan', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.stok_minimum_default.0', 'Stok minimum bawaan wajib diisi.');
    }

    public function test_kasir_tidak_boleh_melihat_atau_mengubah(): void
    {
        PengaturanToko::factory()->create();

        $this->kasir()->getJson('/api/toko/aturan')->assertForbidden();
        $this->kasir()->putJson('/api/toko/aturan', ['stok_minimum_default' => 3, 'batas_transaksi_besar' => 100000])
            ->assertForbidden();
    }

    public function test_toko_belum_diatur(): void
    {
        $this->pemilik()->getJson('/api/toko/aturan')->assertNotFound();
        $this->pemilik()->putJson('/api/toko/aturan', ['stok_minimum_default' => 3, 'batas_transaksi_besar' => 100000])
            ->assertNotFound();
    }
}
