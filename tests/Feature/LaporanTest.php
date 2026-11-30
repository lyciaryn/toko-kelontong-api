<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Dashboard, laporan, impor/ekspor, stok menipis. Jalankan: php artisan test --filter=LaporanTest */
class LaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Pengguna::where('peran', 'pemilik')->first(), 'sanctum');
    }

    public function test_kasir_tidak_boleh_membuka_laporan(): void
    {
        $this->actingAs(Pengguna::where('peran', 'kasir')->first(), 'sanctum')
            ->getJson('/api/laporan/ringkasan')->assertForbidden();
    }

    public function test_ringkasan_dan_dashboard(): void
    {
        $this->getJson('/api/laporan/ringkasan')->assertOk()
            ->assertJsonStructure(['data' => ['omzet', 'jumlah_transaksi', 'laba', 'per_metode', 'produk_terlaris']]);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonStructure(['data' => ['omzet', 'stok_menipis']]);
    }

    public function test_stok_menipis_hanya_berisi_produk_di_bawah_minimum(): void
    {
        Produk::query()->update(['stok' => 100, 'stok_minimum' => 5]);
        Produk::first()->update(['stok' => 2]);

        $this->getJson('/api/produk/stok-menipis')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_ekspor_csv_dan_xlsx(): void
    {
        $csv = $this->get('/api/laporan/ekspor?format=csv')->assertOk();
        $this->assertStringContainsString('No Transaksi', $csv->streamedContent());
        $this->get('/api/laporan/ekspor')->assertOk();
    }

    public function test_impor_csv_melaporkan_baris_berhasil_dan_gagal(): void
    {
        $csv = "nama_produk,kategori,satuan,harga_beli,harga_jual,stok\n"
            ."Produk Baru,Sembako,kg,1000,1500,10\n"
            ."Satuan Salah,Sembako,xyz,1000,1500,10\n"
            .",Sembako,kg,abc,1500,10\n";

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])
            ->assertOk()
            ->assertJsonPath('data.berhasil', 1)
            ->assertJsonPath('data.gagal', 2);

        $this->assertDatabaseHas('produk', ['nama_produk' => 'Produk Baru', 'stok' => 10]);
    }
}
