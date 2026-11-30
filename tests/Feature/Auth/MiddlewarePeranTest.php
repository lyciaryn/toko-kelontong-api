<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * "Soal" untuk middleware peran, dipakai seperti ini di routes/api.php:
 *     Route::middleware('peran:pemilik')->group(...)        // hanya pemilik
 *     Route::middleware('peran:pemilik,kasir')->group(...)  // dua-duanya boleh
 * Jalankan: php artisan test --filter=MiddlewarePeranTest
 */
class MiddlewarePeranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Route palsu yang HANYA ada selama tes, supaya middleware bisa diuji
        // walaupun endpoint khusus pemilik yang asli belum dibuat.
        Route::middleware(['api', 'auth:sanctum', 'peran:pemilik'])
            ->get('/api/_tes/khusus-pemilik', fn () => response()->json(['message' => 'ok']));

        Route::middleware(['api', 'auth:sanctum', 'peran:pemilik,kasir'])
            ->get('/api/_tes/semua-peran', fn () => response()->json(['message' => 'ok']));
    }

    public function test_pemilik_boleh_membuka_halaman_pemilik(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->actingAs($pemilik, 'sanctum')
            ->getJson('/api/_tes/khusus-pemilik')
            ->assertOk();
    }

    public function test_kasir_ditolak_403_di_halaman_pemilik(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/_tes/khusus-pemilik')
            ->assertForbidden()
            // Tetap format JSON seragam: ada "message" yang bisa ditampilkan di aplikasi.
            ->assertJsonStructure(['message']);
    }

    public function test_tanpa_token_tetap_401_bukan_403(): void
    {
        $this->getJson('/api/_tes/khusus-pemilik')->assertUnauthorized();
    }

    public function test_route_dengan_dua_peran_bisa_dibuka_keduanya(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($pemilik, 'sanctum')->getJson('/api/_tes/semua-peran')->assertOk();
        $this->actingAs($kasir, 'sanctum')->getJson('/api/_tes/semua-peran')->assertOk();
    }
}
