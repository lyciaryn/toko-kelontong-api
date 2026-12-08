<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * "Soal" untuk endpoint POST /api/auth/register.
 * Register hanya membuat akun PEMILIK. Akun kasir dibuat pemilik lewat fitur kelola kasir.
 * Jalankan: php artisan test --filter=RegisterTest
 */
class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /** Data register yang valid. Tiap tes bisa menimpa sebagian field-nya. */
    private function dataValid(array $timpa = []): array
    {
        return array_merge([
            'nama' => 'Siti Pemilik',
            'email' => 'siti@toko.test',
            'no_hp' => '081234567890',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ], $timpa);
    }

    public function test_register_berhasil_membuat_akun_pemilik_dan_token(): void
    {
        $respons = $this->postJson('/api/auth/register', $this->dataValid());

        $respons->assertCreated() // 201, karena ada data baru yang dibuat
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.pengguna.email', 'siti@toko.test')
            ->assertJsonPath('data.pengguna.peran', 'pemilik')
            ->assertJsonStructure(['message', 'data' => ['token', 'token_type', 'pengguna' => ['id_pengguna', 'nama', 'email', 'peran']]])
            ->assertJsonMissingPath('data.pengguna.password_hash');

        $pengguna = Pengguna::where('email', 'siti@toko.test')->firstOrFail();
        $this->assertSame('pemilik', $pengguna->peran);
        $this->assertSame('aktif', $pengguna->status);

        // Password wajib disimpan dalam bentuk hash, bukan teks asli.
        $this->assertNotSame('rahasia123', $pengguna->password_hash);
        $this->assertTrue(Hash::check('rahasia123', $pengguna->password_hash));

        // Token yang dikembalikan harus langsung bisa dipakai.
        $this->withToken($respons->json('data.token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'siti@toko.test');
    }

    public function test_register_membuat_toko_baru_kalau_belum_ada(): void
    {
        $this->postJson('/api/auth/register', $this->dataValid(['nama_toko' => 'Toko Berkah Sari']))->assertCreated();
        $this->assertDatabaseHas('pengaturan_toko', ['nama_toko' => 'Toko Berkah Sari']);

        // Registrasi berikutnya tidak mengganti toko yang sudah ada.
        $this->postJson('/api/auth/register', $this->dataValid(['email' => 'lain@toko.test', 'nama_toko' => 'Toko Lain']))->assertCreated();
        $this->assertDatabaseMissing('pengaturan_toko', ['nama_toko' => 'Toko Lain']);
    }

    public function test_register_tidak_bisa_memilih_peran_sendiri(): void
    {
        // Penyerang mencoba mendaftar sebagai kasir (atau peran lain) dengan menambah field "peran".
        $this->postJson('/api/auth/register', $this->dataValid(['peran' => 'kasir']))
            ->assertCreated()
            ->assertJsonPath('data.pengguna.peran', 'pemilik');
    }

    public function test_email_yang_sudah_terdaftar_ditolak(): void
    {
        Pengguna::factory()->kasir()->create(['email' => 'siti@toko.test']);

        $this->postJson('/api/auth/register', $this->dataValid())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_password_minimal_8_karakter_dan_harus_dikonfirmasi(): void
    {
        $this->postJson('/api/auth/register', $this->dataValid([
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ]))->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/register', $this->dataValid([
            'password_confirmation' => 'beda12345',
        ]))->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_field_wajib_tidak_boleh_kosong(): void
    {
        $this->postJson('/api/auth/register', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama', 'email', 'password'])
            // Format error seragam: {message, errors: {field: [pesan]}}
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_no_hp_boleh_kosong(): void
    {
        $this->postJson('/api/auth/register', $this->dataValid(['no_hp' => null]))
            ->assertCreated();
    }
}
