<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Semua pesan error API tampil langsung ke pengguna di aplikasi Android,
 * jadi harus berbahasa Indonesia.
 */
class PesanIndonesiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesan_validasi_berbahasa_indonesia_dengan_nama_kolom_yang_ramah(): void
    {
        Pengguna::factory()->kasir()->create(['email' => 'dipakai@toko.test']);

        $this->postJson('/api/auth/register', [
            'nama' => '',
            'email' => 'dipakai@toko.test',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Nama wajib diisi.')
            ->assertJsonPath('errors.email.0', 'Email sudah dipakai.')
            ->assertJsonPath('errors.password.0', 'Password minimal 8 karakter.');
    }

    public function test_password_lama_salah_berbahasa_indonesia(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->withToken($pemilik->createToken('tes')->plainTextToken)
            ->putJson('/api/auth/password', [
                'password_lama' => 'salah-tebak',
                'password_baru' => 'passwordBaru99',
                'password_baru_confirmation' => 'passwordBaru99',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_lama.0', 'Password lama salah.');
    }

    public function test_tanpa_token_pesannya_berbahasa_indonesia(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi berakhir. Silakan login kembali.');
    }

    public function test_tanpa_header_accept_json_tetap_401_bukan_error_500(): void
    {
        // Mis. dibuka dari browser/curl biasa: tidak boleh dialihkan ke route "login".
        $this->get('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi berakhir. Silakan login kembali.');
    }

    public function test_data_tidak_ditemukan_berbahasa_indonesia(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->actingAs($pemilik, 'sanctum')
            ->patchJson('/api/kasir/99999', ['nama' => 'X'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }
}
