<?php

namespace Tests\Feature\Katalog;

use App\Models\Kategori;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KategoriTulisTest extends TestCase
{
    use RefreshDatabase;

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    public function test_pemilik_menambah_kategori(): void
    {
        $this->pemilik()->postJson('/api/kategori', ['nama_kategori' => 'Frozen Food', 'warna_penanda' => '#3B82F6'])
            ->assertCreated()
            ->assertJsonPath('data.nama_kategori', 'Frozen Food')
            ->assertJsonPath('data.jumlah_produk', 0);
    }

    public function test_kasir_ditolak(): void
    {
        $kategori = Kategori::factory()->create();
        $kasir = $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');

        $kasir->postJson('/api/kategori', ['nama_kategori' => 'Baru'])->assertForbidden();
        $kasir->putJson("/api/kategori/{$kategori->id_kategori}", ['nama_kategori' => 'Baru'])->assertForbidden();
        $kasir->deleteJson("/api/kategori/{$kategori->id_kategori}")->assertForbidden();
    }

    public function test_nama_wajib_unik_dan_warna_berformat_hex(): void
    {
        Kategori::factory()->create(['nama_kategori' => 'Minuman']);

        $this->pemilik()->postJson('/api/kategori', ['nama_kategori' => 'Minuman', 'warna_penanda' => 'merah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_kategori', 'warna_penanda']);

        $this->pemilik()->postJson('/api/kategori', [])->assertJsonValidationErrors('nama_kategori');
    }

    public function test_ubah_kategori_boleh_memakai_nama_sendiri(): void
    {
        $kategori = Kategori::factory()->create(['nama_kategori' => 'Minuman']);

        $this->pemilik()->putJson("/api/kategori/{$kategori->id_kategori}", ['nama_kategori' => 'Minuman', 'warna_penanda' => '#EF4444'])
            ->assertOk()
            ->assertJsonPath('data.warna_penanda', '#EF4444');
    }

    public function test_hapus_kategori_kosong(): void
    {
        $kategori = Kategori::factory()->create();

        $this->pemilik()->deleteJson("/api/kategori/{$kategori->id_kategori}")->assertOk();

        $this->assertDatabaseMissing('kategori', ['id_kategori' => $kategori->id_kategori]);
    }

    public function test_kategori_yang_dipakai_produk_tidak_bisa_dihapus(): void
    {
        $kategori = Kategori::factory()->create(['nama_kategori' => 'Sembako']);
        Produk::factory()->count(2)->create(['id_kategori' => $kategori->id_kategori]);

        $this->pemilik()->deleteJson("/api/kategori/{$kategori->id_kategori}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Sembako masih dipakai 2 produk. Pindahkan produknya ke kategori lain dulu.');
    }

    public function test_kategori_dengan_produk_terhapus_tetap_ditolak(): void
    {
        $kategori = Kategori::factory()->create();
        Produk::factory()->create(['id_kategori' => $kategori->id_kategori])->delete();

        $this->pemilik()->deleteJson("/api/kategori/{$kategori->id_kategori}")->assertStatus(409);
    }

    public function test_daftar_kategori_memuat_jumlah_produk(): void
    {
        $kategori = Kategori::factory()->create();
        Produk::factory()->count(3)->create(['id_kategori' => $kategori->id_kategori]);

        $this->pemilik()->getJson('/api/kategori')
            ->assertOk()
            ->assertJsonPath('data.0.jumlah_produk', 3)
            ->assertJsonPath('total_produk', 3);
    }
}
