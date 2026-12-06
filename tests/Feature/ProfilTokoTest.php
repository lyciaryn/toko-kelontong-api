<?php

namespace Tests\Feature;

use App\Models\PengaturanToko;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Profil toko di Pengaturan. Jalankan: php artisan test --filter=ProfilTokoTest */
class ProfilTokoTest extends TestCase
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

    private function input(array $ubah = []): array
    {
        return array_merge([
            'nama_toko' => 'Toko Berkah Sari',
            'alamat' => 'Jl. Kenanga No. 12, Bandung',
            'no_whatsapp' => '0812-3456-7890',
        ], $ubah);
    }

    public function test_kasir_dan_pemilik_boleh_melihat_profil_toko(): void
    {
        PengaturanToko::factory()->create(['nama_toko' => 'Toko Berkah Sari', 'logo_url' => null]);

        foreach ([$this->pemilik(), $this->kasir()] as $akun) {
            $akun->getJson('/api/toko')->assertOk()
                ->assertJsonPath('data.nama_toko', 'Toko Berkah Sari')
                ->assertJsonPath('data.logo_url', null)
                ->assertJsonStructure(['data' => ['nama_toko', 'alamat', 'no_whatsapp', 'logo_url', 'diperbarui_pada']]);
        }
    }

    public function test_profil_belum_ada_mengembalikan_404(): void
    {
        $this->pemilik()->getJson('/api/toko')
            ->assertNotFound()
            ->assertJsonPath('message', 'Profil toko belum diatur.');
    }

    public function test_pemilik_mengubah_profil_toko(): void
    {
        $toko = PengaturanToko::factory()->create(['batas_transaksi_besar' => 150000]);

        $this->pemilik()->putJson('/api/toko', $this->input(['nama_toko' => '  Warung Bu Sari  ']))
            ->assertOk()
            ->assertJsonPath('message', 'Profil toko disimpan.')
            ->assertJsonPath('data.nama_toko', 'Warung Bu Sari')
            ->assertJsonPath('data.no_whatsapp', '0812-3456-7890');

        $toko->refresh();
        $this->assertSame('Warung Bu Sari', $toko->nama_toko);
        // Kolom pengaturan lain tidak ikut berubah.
        $this->assertEquals(150000, $toko->batas_transaksi_besar);
        $this->assertSame(1, PengaturanToko::count());
    }

    public function test_simpan_pertama_kali_membuat_baris_pengaturan(): void
    {
        $this->pemilik()->putJson('/api/toko', $this->input())->assertOk();

        $this->assertDatabaseHas('pengaturan_toko', ['nama_toko' => 'Toko Berkah Sari']);
        $this->assertSame(1, PengaturanToko::count());
    }

    public function test_kasir_tidak_boleh_mengubah_profil_toko(): void
    {
        PengaturanToko::factory()->create();
        $kasir = $this->kasir();

        $kasir->putJson('/api/toko', $this->input())->assertForbidden();
        $kasir->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
        $kasir->deleteJson('/api/toko/logo')->assertForbidden();
    }

    public function test_validasi_profil_toko(): void
    {
        PengaturanToko::factory()->create();

        $this->pemilik()->putJson('/api/toko', [
            'nama_toko' => 'AB',
            'alamat' => 'Jl. A',
            'no_whatsapp' => '0812-345',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.nama_toko.0', 'Nama toko minimal 3 huruf.')
            ->assertJsonPath('errors.alamat.0', 'Tulis alamat lengkap, minimal 8 karakter.')
            ->assertJsonPath('errors.no_whatsapp.0', 'Nomor WhatsApp minimal 10 angka.');

        $this->putJson('/api/toko', $this->input(['no_whatsapp' => '0812abc34567']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['no_whatsapp']);

        $this->putJson('/api/toko', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_toko', 'alamat', 'no_whatsapp']);
    }

    public function test_nomor_whatsapp_boleh_memakai_awalan_62_dan_spasi(): void
    {
        PengaturanToko::factory()->create();

        $this->pemilik()->putJson('/api/toko', $this->input(['no_whatsapp' => '+62 812 3456 7890']))
            ->assertOk()
            ->assertJsonPath('data.no_whatsapp', '+62 812 3456 7890');
    }

    public function test_unggah_logo_mengganti_logo_lama(): void
    {
        Storage::fake('public');
        $toko = PengaturanToko::factory()->create();
        $pemilik = $this->pemilik();

        $pemilik->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        $pertama = $toko->fresh()->getRawOriginal('logo_url');
        Storage::disk('public')->assertExists($pertama);

        $pemilik->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('b.png')])
            ->assertOk()
            ->assertJsonPath('message', 'Logo toko disimpan.')
            ->assertJsonPath('data.logo_url', url('storage/'.$toko->fresh()->getRawOriginal('logo_url')));

        Storage::disk('public')->assertMissing($pertama);
    }

    public function test_logo_harus_gambar_maksimal_2_mb(): void
    {
        Storage::fake('public');
        PengaturanToko::factory()->create();
        $pemilik = $this->pemilik();

        $pemilik->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.logo.0', 'Logo harus berformat JPG atau PNG.');

        $pemilik->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('besar.jpg')->size(3000)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.logo.0', 'Ukuran logo maksimal 2 MB.');
    }

    public function test_hapus_logo(): void
    {
        Storage::fake('public');
        $toko = PengaturanToko::factory()->create();
        $pemilik = $this->pemilik();
        $pemilik->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('a.jpg')]);
        $path = $toko->fresh()->getRawOriginal('logo_url');

        $pemilik->deleteJson('/api/toko/logo')
            ->assertOk()
            ->assertJsonPath('message', 'Logo toko dihapus.')
            ->assertJsonPath('data.logo_url', null);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_unggah_logo_sebelum_profil_diisi_ditolak(): void
    {
        Storage::fake('public');

        $this->pemilik()->postJson('/api/toko/logo', ['logo' => UploadedFile::fake()->image('a.jpg')])
            ->assertNotFound();
    }
}
