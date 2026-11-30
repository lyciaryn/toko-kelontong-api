<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * "Soal" UC-18 Mengelola akun kasir, bagian 2 (khusus pemilik):
 *   PATCH  /api/kasir/{id}/status          -> aktifkan / nonaktifkan
 *   POST   /api/kasir/{id}/reset-password  -> reset password + buka kunci akun
 *   DELETE /api/kasir/{id}                 -> hapus (hanya jika belum punya transaksi)
 * Jalankan: php artisan test --filter=KelolaKasirLanjutanTest
 */
class KelolaKasirLanjutanTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pemilik = Pengguna::factory()->pemilik()->create();
        $this->kasir = Pengguna::factory()->kasir()->create(['dibuat_oleh' => $this->pemilik->id_pengguna]);
    }

    private function sebagaiPemilik(): static
    {
        return $this->actingAs($this->pemilik, 'sanctum');
    }

    // ---------- Aktif / nonaktif ----------

    public function test_menonaktifkan_kasir_juga_mengeluarkannya_dari_semua_perangkat(): void
    {
        $this->kasir->createToken('hp-kasir');

        $this->sebagaiPemilik()
            ->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'nonaktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'nonaktif');

        $this->assertSame('nonaktif', $this->kasir->fresh()->status);
        $this->assertSame(0, $this->kasir->tokens()->count());
    }

    public function test_kasir_nonaktif_tidak_bisa_login(): void
    {
        $this->sebagaiPemilik()
            ->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'nonaktif'])
            ->assertOk();

        // Login yang sudah ada (buatan Rayhan) menolak akun nonaktif dengan 403.
        $this->postJson('/api/auth/login', ['email' => $this->kasir->email, 'password' => 'password'])
            ->assertForbidden();
    }

    public function test_mengaktifkan_kembali_kasir(): void
    {
        $this->kasir->update(['status' => 'nonaktif']);

        $this->sebagaiPemilik()
            ->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'aktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'aktif');
    }

    public function test_status_hanya_boleh_aktif_atau_nonaktif(): void
    {
        $this->sebagaiPemilik()
            ->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'dipecat'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    // ---------- Reset password ----------

    public function test_reset_password_mengganti_password_dan_membuka_kunci(): void
    {
        // Kasir sedang terkunci karena 5x salah password, dan masih login di HP-nya.
        $this->kasir->update(['gagal_login' => 3, 'terkunci_sampai' => now()->addMinutes(10)]);
        $this->kasir->createToken('hp-kasir');

        $this->sebagaiPemilik()
            ->postJson("/api/kasir/{$this->kasir->id_pengguna}/reset-password", [
                'password_baru' => 'kasirBaru123',
                'password_baru_confirmation' => 'kasirBaru123',
            ])
            ->assertOk()
            ->assertJsonStructure(['message']);

        $kasir = $this->kasir->fresh();
        $this->assertTrue(Hash::check('kasirBaru123', $kasir->password_hash));
        $this->assertSame(0, $kasir->gagal_login);
        $this->assertNull($kasir->terkunci_sampai);
        $this->assertSame(0, $kasir->tokens()->count());

        // Kasir langsung bisa login dengan password baru.
        $this->postJson('/api/auth/login', ['email' => $kasir->email, 'password' => 'kasirBaru123'])
            ->assertOk();
    }

    public function test_reset_password_divalidasi(): void
    {
        $this->sebagaiPemilik()
            ->postJson("/api/kasir/{$this->kasir->id_pengguna}/reset-password", [
                'password_baru' => 'pendek',
                'password_baru_confirmation' => 'beda',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_baru']);
    }

    // ---------- Hapus ----------

    public function test_hapus_kasir_yang_belum_punya_transaksi(): void
    {
        $this->kasir->createToken('hp-kasir');

        $this->sebagaiPemilik()
            ->deleteJson("/api/kasir/{$this->kasir->id_pengguna}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseMissing('pengguna', ['id_pengguna' => $this->kasir->id_pengguna]);
        // Token kasir yang dihapus juga harus ikut hilang.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_kasir_yang_sudah_punya_transaksi_tidak_boleh_dihapus(): void
    {
        DB::table('transaksi')->insert([
            'no_transaksi' => 'TRX-TES-0001',
            'id_kasir' => $this->kasir->id_pengguna,
            'metode_bayar' => 'tunai',
            'total' => 10000,
        ]);

        $this->sebagaiPemilik()
            ->deleteJson("/api/kasir/{$this->kasir->id_pengguna}")
            ->assertStatus(409) // 409 Conflict: permintaan bentrok dengan kondisi data
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('pengguna', ['id_pengguna' => $this->kasir->id_pengguna]);
    }

    // ---------- Hak akses & id ----------

    public function test_kasir_tidak_boleh_mengakses_ketiga_endpoint(): void
    {
        $kasirLain = Pengguna::factory()->kasir()->create();
        $id = $this->kasir->id_pengguna;

        $this->actingAs($kasirLain, 'sanctum')->patchJson("/api/kasir/{$id}/status", ['status' => 'nonaktif'])->assertForbidden();
        $this->actingAs($kasirLain, 'sanctum')->postJson("/api/kasir/{$id}/reset-password", [])->assertForbidden();
        $this->actingAs($kasirLain, 'sanctum')->deleteJson("/api/kasir/{$id}")->assertForbidden();
    }

    public function test_akun_pemilik_tidak_bisa_dihapus_atau_dinonaktifkan_lewat_endpoint_kasir(): void
    {
        $id = $this->pemilik->id_pengguna;

        $this->sebagaiPemilik()->patchJson("/api/kasir/{$id}/status", ['status' => 'nonaktif'])->assertNotFound();
        $this->sebagaiPemilik()->deleteJson("/api/kasir/{$id}")->assertNotFound();
        $this->assertSame('aktif', $this->pemilik->fresh()->status);
    }
}
