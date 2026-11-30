<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * "Soal" UC-18 Mengelola akun kasir, bagian 1 (khusus pemilik):
 *   GET   /api/kasir        -> daftar kasir (+ ?cari=)
 *   POST  /api/kasir        -> tambah kasir
 *   PATCH /api/kasir/{id}   -> ubah nama / no_hp kasir
 * Jalankan: php artisan test --filter=KelolaKasirTest
 */
class KelolaKasirTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pemilik = Pengguna::factory()->pemilik()->create();
    }

    // ---------- Hak akses ----------

    public function test_kasir_tidak_boleh_mengelola_kasir(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')->getJson('/api/kasir')->assertForbidden();
        $this->actingAs($kasir, 'sanctum')->postJson('/api/kasir', [])->assertForbidden();
    }

    public function test_tanpa_login_401(): void
    {
        $this->getJson('/api/kasir')->assertUnauthorized();
    }

    // ---------- Daftar kasir ----------

    public function test_daftar_hanya_berisi_kasir_bukan_pemilik(): void
    {
        Pengguna::factory()->kasir()->count(2)->create();

        $respons = $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/kasir')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['message', 'data' => [['id_pengguna', 'nama', 'email', 'no_hp', 'status', 'terkunci_sampai']]])
            ->assertJsonMissingPath('data.0.password_hash');

        $this->assertNotContains('pemilik', array_column($respons->json('data'), 'peran'));
    }

    public function test_daftar_kasir_bisa_dicari_lewat_nama_atau_email(): void
    {
        Pengguna::factory()->kasir()->create(['nama' => 'Budi Santoso', 'email' => 'budi@toko.test']);
        Pengguna::factory()->kasir()->create(['nama' => 'Ani', 'email' => 'ani@toko.test']);

        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/kasir?cari=budi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama', 'Budi Santoso');

        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/kasir?cari=ani@')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'ani@toko.test');
    }

    // ---------- Tambah kasir ----------

    public function test_pemilik_menambah_kasir(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->postJson('/api/kasir', [
                'nama' => 'Kasir Baru',
                'email' => 'baru@toko.test',
                'no_hp' => '0813',
                'password' => 'kasir12345',
                'password_confirmation' => 'kasir12345',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'baru@toko.test')
            ->assertJsonMissingPath('data.password_hash');

        $kasir = Pengguna::where('email', 'baru@toko.test')->firstOrFail();
        $this->assertSame('kasir', $kasir->peran);
        $this->assertSame('aktif', $kasir->status);
        // Tercatat siapa pemilik yang membuat akun ini.
        $this->assertSame($this->pemilik->id_pengguna, $kasir->dibuat_oleh);
        $this->assertTrue(Hash::check('kasir12345', $kasir->password_hash));
    }

    public function test_tambah_kasir_tidak_bisa_membuat_pemilik(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->postJson('/api/kasir', [
                'nama' => 'Pura-pura Pemilik',
                'email' => 'palsu@toko.test',
                'password' => 'kasir12345',
                'password_confirmation' => 'kasir12345',
                'peran' => 'pemilik',
            ])
            ->assertCreated();

        $this->assertSame('kasir', Pengguna::where('email', 'palsu@toko.test')->value('peran'));
    }

    public function test_tambah_kasir_divalidasi(): void
    {
        Pengguna::factory()->kasir()->create(['email' => 'dipakai@toko.test']);

        $this->actingAs($this->pemilik, 'sanctum')
            ->postJson('/api/kasir', [
                'nama' => '',
                'email' => 'dipakai@toko.test',
                'password' => 'pendek',
                'password_confirmation' => 'pendek',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama', 'email', 'password']);
    }

    // ---------- Ubah kasir ----------

    public function test_pemilik_mengubah_nama_dan_no_hp_kasir(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($this->pemilik, 'sanctum')
            ->patchJson("/api/kasir/{$kasir->id_pengguna}", ['nama' => 'Nama Baru', 'no_hp' => '0899'])
            ->assertOk()
            ->assertJsonPath('data.nama', 'Nama Baru');

        $this->assertDatabaseHas('pengguna', ['id_pengguna' => $kasir->id_pengguna, 'nama' => 'Nama Baru', 'no_hp' => '0899']);
    }

    public function test_id_pemilik_tidak_bisa_diubah_lewat_endpoint_kasir(): void
    {
        $pemilikLain = Pengguna::factory()->pemilik()->create();

        // Endpoint ini hanya mengurus kasir. Id milik pemilik dianggap "tidak ditemukan".
        $this->actingAs($this->pemilik, 'sanctum')
            ->patchJson("/api/kasir/{$pemilikLain->id_pengguna}", ['nama' => 'Diretas'])
            ->assertNotFound();
    }

    public function test_ubah_kasir_yang_tidak_ada_404(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->patchJson('/api/kasir/99999', ['nama' => 'X'])
            ->assertNotFound();
    }
}
