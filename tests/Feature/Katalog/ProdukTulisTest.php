<?php

namespace Tests\Feature\Katalog;

use App\Models\Kategori;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProdukTulisTest extends TestCase
{
    use RefreshDatabase;

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function data(array $ubah = []): array
    {
        return array_merge([
            'nama_produk' => 'Gula Pasir 1 kg',
            'id_kategori' => Kategori::factory()->create()->id_kategori,
            'id_satuan' => Satuan::factory()->create()->id_satuan,
            'harga_beli' => 15500,
            'harga_jual' => 17500,
            'stok' => 24,
            'stok_minimum' => 5,
            'barcode' => '8992761100036',
        ], $ubah);
    }

    public function test_pemilik_menambah_produk(): void
    {
        $this->pemilik()->postJson('/api/produk', $this->data())
            ->assertCreated()
            ->assertJsonPath('message', 'Produk berhasil ditambahkan.')
            ->assertJsonPath('data.nama_produk', 'Gula Pasir 1 kg')
            ->assertJsonPath('data.harga_beli', 15500);

        $this->assertDatabaseHas('produk', ['barcode' => '8992761100036']);
    }

    public function test_kasir_ditolak_mengubah_produk(): void
    {
        $produk = Produk::factory()->create();

        $kasir = $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');

        $kasir->postJson('/api/produk', $this->data())->assertForbidden();
        $kasir->putJson("/api/produk/{$produk->id_produk}", $this->data())->assertForbidden();
        $kasir->deleteJson("/api/produk/{$produk->id_produk}")->assertForbidden();
    }

    public function test_daftar_produk_bisa_diurutkan_dari_yang_terbaru(): void
    {
        Produk::factory()->create(['nama_produk' => 'Abon Sapi', 'created_at' => now()->subDay()]);
        Produk::factory()->create(['nama_produk' => 'Zaitun', 'created_at' => now()]);

        $this->pemilik()->getJson('/api/produk?urut=terbaru')
            ->assertOk()
            ->assertJsonPath('data.0.nama_produk', 'Zaitun');

        $this->pemilik()->getJson('/api/produk')
            ->assertOk()
            ->assertJsonPath('data.0.nama_produk', 'Abon Sapi');
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->postJson('/api/produk', $this->data())->assertUnauthorized();
    }

    public function test_validasi_menolak_input_tidak_benar(): void
    {
        Produk::factory()->create(['nama_produk' => 'Kopi Hitam', 'barcode' => '8992761100099']);

        $this->pemilik()->postJson('/api/produk', $this->data([
            'nama_produk' => 'Kopi Hitam',
            'harga_jual' => 1000,
            'barcode' => '8992761100099',
            'tgl_kedaluwarsa' => '2020-01-01',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_produk', 'harga_jual', 'barcode', 'tgl_kedaluwarsa']);
    }

    public function test_kolom_wajib_diisi(): void
    {
        $this->pemilik()->postJson('/api/produk', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_produk', 'id_kategori', 'id_satuan', 'harga_beli', 'harga_jual', 'stok', 'stok_minimum']);
    }

    public function test_ubah_produk_boleh_memakai_nama_dan_barcode_sendiri(): void
    {
        $produk = Produk::factory()->create(['nama_produk' => 'Teh Botol', 'barcode' => '8992761100123']);

        $this->pemilik()->putJson("/api/produk/{$produk->id_produk}", $this->data([
            'nama_produk' => 'Teh Botol',
            'barcode' => '8992761100123',
            'harga_beli' => 8000,
            'harga_jual' => 9000,
        ]))
            ->assertOk()
            ->assertJsonPath('data.harga_jual', 9000);
    }

    public function test_hapus_produk_menyembunyikan_dan_membebaskan_barcode(): void
    {
        $produk = Produk::factory()->create(['barcode' => '8992761100456']);

        $this->pemilik()->deleteJson("/api/produk/{$produk->id_produk}")->assertOk();

        $this->assertSoftDeleted('produk', ['id_produk' => $produk->id_produk]);
        $this->pemilik()->postJson('/api/produk', $this->data(['barcode' => '8992761100456']))->assertCreated();
    }

    public function test_unggah_foto_mengganti_foto_lama(): void
    {
        Storage::fake('public');
        $produk = Produk::factory()->create();

        $this->pemilik()->postJson("/api/produk/{$produk->id_produk}/foto", [
            'foto' => UploadedFile::fake()->image('a.jpg'),
        ])->assertOk();

        $pertama = $produk->fresh()->getRawOriginal('foto_url');
        Storage::disk('public')->assertExists($pertama);

        $this->pemilik()->postJson("/api/produk/{$produk->id_produk}/foto", [
            'foto' => UploadedFile::fake()->image('b.png'),
        ])->assertOk()->assertJsonPath('data.foto_url', url('storage/'.$produk->fresh()->getRawOriginal('foto_url')));

        Storage::disk('public')->assertMissing($pertama);
    }

    public function test_foto_ditolak_jika_bukan_gambar_atau_terlalu_besar(): void
    {
        Storage::fake('public');
        $produk = Produk::factory()->create();

        $this->pemilik()->postJson("/api/produk/{$produk->id_produk}/foto", [
            'foto' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('foto');

        $this->pemilik()->postJson("/api/produk/{$produk->id_produk}/foto", [
            'foto' => UploadedFile::fake()->image('besar.jpg')->size(3000),
        ])->assertUnprocessable()->assertJsonValidationErrors('foto');
    }

    public function test_hapus_foto(): void
    {
        Storage::fake('public');
        $produk = Produk::factory()->create();
        $this->pemilik()->postJson("/api/produk/{$produk->id_produk}/foto", ['foto' => UploadedFile::fake()->image('a.jpg')]);
        $path = $produk->fresh()->getRawOriginal('foto_url');

        $this->pemilik()->deleteJson("/api/produk/{$produk->id_produk}/foto")
            ->assertOk()
            ->assertJsonPath('data.foto_url', null);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_daftar_satuan(): void
    {
        Satuan::factory()->count(3)->create();

        $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum')
            ->getJson('/api/satuan')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }
}
