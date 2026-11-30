<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Soal" untuk endpoint GET /api/auth/me dan POST /api/auth/logout.
 * Jalankan: php artisan test --filter=LogoutDanMeTest
 */
class LogoutDanMeTest extends TestCase
{
    // Setiap tes mulai dengan database kosong (sqlite di memori, lihat phpunit.xml).
    use RefreshDatabase;

    /** Membuat token asli (bukan tiruan) supaya logout benar-benar bisa menghapusnya. */
    private function tokenUntuk(Pengguna $pengguna, string $perangkat = 'tes'): string
    {
        return $pengguna->createToken($perangkat)->plainTextToken;
    }

    public function test_me_tanpa_token_ditolak_401(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_me_mengembalikan_data_pengguna_yang_login(): void
    {
        $kasir = Pengguna::factory()->kasir()->create(['nama' => 'Budi']);

        $this->withToken($this->tokenUntuk($kasir))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id_pengguna', $kasir->id_pengguna)
            ->assertJsonPath('data.nama', 'Budi')
            ->assertJsonPath('data.peran', 'kasir')
            ->assertJsonStructure(['message', 'data' => ['id_pengguna', 'nama', 'email', 'no_hp', 'peran', 'status']])
            // Hash password tidak boleh pernah keluar di respons.
            ->assertJsonMissingPath('data.password_hash');
    }

    public function test_logout_menghapus_token_yang_sedang_dipakai(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();
        $token = $this->tokenUntuk($pemilik);

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Laravel menyimpan user yang sudah login selama satu tes berjalan.
        // Baris ini "melupakan" user itu supaya request berikutnya dicek ulang dari token.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_logout_tidak_menghapus_token_di_perangkat_lain(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();
        $tokenHp = $this->tokenUntuk($pemilik, 'hp');
        $this->tokenUntuk($pemilik, 'tablet');

        $this->withToken($tokenHp)->postJson('/api/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'tablet']);
    }

    public function test_logout_tanpa_token_ditolak_401(): void
    {
        $this->postJson('/api/auth/logout')->assertStatus(401);
    }
}
