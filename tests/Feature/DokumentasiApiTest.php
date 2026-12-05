<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Menjaga dokumentasi API tetap lengkap:
 *  - setiap route /api ada di storage/api-docs/api-docs.json (Swagger),
 *  - endpoint yang butuh login ditandai memakai token Sanctum,
 *  - koleksi Postman di docs/postman berisi request yang sama.
 * Kalau tes ini gagal setelah menambah route: jalankan
 *   php artisan l5-swagger:generate && php artisan dokumentasi:postman
 */
class DokumentasiApiTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIK = ['POST /api/auth/login', 'POST /api/auth/register'];

    public function test_setiap_route_api_terdokumentasi_di_swagger(): void
    {
        $terdokumentasi = $this->operasiSwagger();

        $belum = $this->routeApi()->reject(fn ($kunci) => isset($terdokumentasi[$kunci]));

        $this->assertEmpty($belum->all(), 'Route belum ada di Swagger: '.$belum->implode(', '));
    }

    public function test_endpoint_selain_login_dan_register_memakai_token_sanctum(): void
    {
        foreach ($this->operasiSwagger() as $kunci => $operasi) {
            if (in_array($kunci, self::PUBLIK, true)) {
                continue;
            }
            $this->assertSame([['sanctum' => []]], $operasi['security'] ?? null, "{$kunci} tidak memakai security sanctum");
            $this->assertArrayHasKey('401', $operasi['responses'], "{$kunci} belum mendokumentasikan respons 401");
        }
    }

    public function test_koleksi_postman_berisi_semua_route_api(): void
    {
        $koleksi = json_decode(File::get(base_path('docs/postman/toko-kelontong-api.postman_collection.json')), true);

        $diPostman = collect($koleksi['item'])
            ->flatMap(fn ($folder) => $folder['item'])
            ->map(fn ($item) => $item['request']['method'].' '.$this->samakanParameter('/'.implode('/', $item['request']['url']['path'])))
            ->flip();

        $belum = $this->routeApi()->reject(fn ($kunci) => isset($diPostman[$kunci]));

        $this->assertEmpty($belum->all(), 'Route belum ada di Postman: '.$belum->implode(', '));
    }

    public function test_get_user_memakai_bentuk_respons_yang_sama_dengan_auth_me(): void
    {
        $pengguna = Pengguna::factory()->kasir()->create();

        $me = $this->actingAs($pengguna, 'sanctum')->getJson('/api/auth/me')->assertOk()->json();

        $this->actingAs($pengguna, 'sanctum')->getJson('/api/user')
            ->assertOk()
            ->assertExactJson($me)
            ->assertJsonMissingPath('data.password_hash');
    }

    /** "GET /api/produk/{x}" => data operasi dari api-docs.json */
    private function operasiSwagger(): array
    {
        $spec = json_decode(File::get(storage_path('api-docs/api-docs.json')), true);
        $hasil = [];
        foreach ($spec['paths'] as $path => $daftar) {
            foreach ($daftar as $method => $operasi) {
                $hasil[strtoupper($method).' '.$this->samakanParameter($path)] = $operasi;
            }
        }

        return $hasil;
    }

    private function routeApi()
    {
        return collect(Route::getRoutes()->getRoutes())
            // Hanya route dari routes/api.php; halaman Swagger UI sendiri (api/documentation) tidak dihitung.
            ->filter(fn ($route) => in_array('api', $route->gatherMiddleware(), true))
            ->map(fn ($route) => $route->methods()[0].' '.$this->samakanParameter('/'.$route->uri()))
            ->values();
    }

    /** Nama parameter boleh beda ({produk} vs {id_produk} vs :id_produk), yang dicek posisinya saja. */
    private function samakanParameter(string $path): string
    {
        return preg_replace(['/\{[^}]+\}/', '/:[a-z_]+/'], '{x}', $path);
    }
}
