<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * "Soal" untuk UC-03 Mengelola profil akun (dipakai pemilik dan kasir):
 *   PATCH /api/auth/profil   -> ubah nama dan no_hp
 *   PUT   /api/auth/password -> ganti password (wajib tahu password lama)
 * Jalankan: php artisan test --filter=ProfilTest
 */
class ProfilTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Ubah profil ----------

    public function test_ubah_nama_dan_no_hp(): void
    {
        $kasir = Pengguna::factory()->kasir()->create(['nama' => 'Budi', 'no_hp' => '0811']);

        $this->actingAs($kasir, 'sanctum')
            ->patchJson('/api/auth/profil', ['nama' => 'Budi Santoso', 'no_hp' => '0822'])
            ->assertOk()
            ->assertJsonPath('data.nama', 'Budi Santoso')
            ->assertJsonPath('data.no_hp', '0822');

        $this->assertDatabaseHas('pengguna', [
            'id_pengguna' => $kasir->id_pengguna,
            'nama' => 'Budi Santoso',
            'no_hp' => '0822',
        ]);
    }

    public function test_ubah_profil_tidak_bisa_mengganti_peran_email_atau_status(): void
    {
        $kasir = Pengguna::factory()->kasir()->create(['email' => 'budi@toko.test']);

        $this->actingAs($kasir, 'sanctum')
            ->patchJson('/api/auth/profil', [
                'nama' => 'Budi',
                'peran' => 'pemilik',          // kasir mencoba menaikkan perannya sendiri
                'email' => 'lain@toko.test',
                'status' => 'nonaktif',
            ])
            ->assertOk();

        $kasir->refresh(); // ambil ulang data terbaru dari database
        $this->assertSame('kasir', $kasir->peran);
        $this->assertSame('budi@toko.test', $kasir->email);
        $this->assertSame('aktif', $kasir->status);
    }

    public function test_nama_wajib_diisi_saat_ubah_profil(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->patchJson('/api/auth/profil', ['nama' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);
    }

    public function test_ubah_profil_tanpa_login_401(): void
    {
        $this->patchJson('/api/auth/profil', ['nama' => 'X'])->assertUnauthorized();
    }

    // ---------- Ganti password ----------
    // Tes ganti password memakai token asli (withToken), bukan actingAs,
    // karena endpoint ini perlu tahu token mana yang sedang dipakai.

    public function test_ganti_password_berhasil(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create(); // password factory: "password"

        $this->withToken($pemilik->createToken('tes')->plainTextToken)
            ->putJson('/api/auth/password', [
                'password_lama' => 'password',
                'password_baru' => 'passwordBaru99',
                'password_baru_confirmation' => 'passwordBaru99',
            ])
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertTrue(Hash::check('passwordBaru99', $pemilik->fresh()->password_hash));
    }

    public function test_ganti_password_ditolak_kalau_password_lama_salah(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->withToken($pemilik->createToken('tes')->plainTextToken)
            ->putJson('/api/auth/password', [
                'password_lama' => 'salah-tebak',
                'password_baru' => 'passwordBaru99',
                'password_baru_confirmation' => 'passwordBaru99',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_lama']);

        // Password lama masih berlaku.
        $this->assertTrue(Hash::check('password', $pemilik->fresh()->password_hash));
    }

    public function test_password_baru_minimal_8_dan_harus_dikonfirmasi(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->withToken($pemilik->createToken('tes')->plainTextToken)
            ->putJson('/api/auth/password', [
                'password_lama' => 'password',
                'password_baru' => 'pendek',
                'password_baru_confirmation' => 'lain',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_baru']);
    }

    public function test_ganti_password_mengeluarkan_perangkat_lain(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();
        $tokenHp = $pemilik->createToken('hp')->plainTextToken;
        $pemilik->createToken('tablet');
        $pemilik->createToken('laptop');

        // Pakai token asli (bukan actingAs), supaya "token saat ini" benar-benar ada.
        $this->withToken($tokenHp)
            ->putJson('/api/auth/password', [
                'password_lama' => 'password',
                'password_baru' => 'passwordBaru99',
                'password_baru_confirmation' => 'passwordBaru99',
            ])
            ->assertOk();

        // Hanya token HP (yang dipakai untuk ganti password) yang tersisa.
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'hp']);
    }
}
