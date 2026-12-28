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
        $csv = $this->get('/api/laporan/ekspor?format=csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('No Transaksi', $csv->streamedContent());
        $this->get('/api/laporan/ekspor')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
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

    public function test_impor_harga_beli_per_kemasan(): void
    {
        $csv = "nama,kategori,harga_beli,harga_jual,stok,satuan,harga_beli_kemasan,isi_kemasan\n"
            ."Air Dus,Sembako,,1500,48,kg,24000,24\n"
            ."Tanpa Isi,Sembako,,1500,10,kg,24000,\n"
            ."Isi Nol,Sembako,,1500,10,kg,24000,0\n"
            ."Tanpa Harga,Sembako,,1500,10,kg,,\n";

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])
            ->assertOk()
            ->assertJsonPath('data.berhasil', 1)
            ->assertJsonPath('data.produk_baru.0.harga_beli', 1000)
            ->assertJsonPath('data.produk_baru.0.dari_kemasan', true)
            ->assertJsonPath('data.baris_gagal.0.alasan', 'harga_beli_kemasan terisi tapi isi_kemasan kosong')
            ->assertJsonPath('data.baris_gagal.1.alasan', 'isi_kemasan harus angka lebih dari 0 (0)')
            ->assertJsonPath('data.baris_gagal.2.alasan', 'Harga beli kosong. Isi harga_beli, atau harga_beli_kemasan + isi_kemasan');

        $this->assertDatabaseHas('produk', ['nama_produk' => 'Air Dus', 'harga_beli' => 1000]);
    }

    public function test_impor_menolak_kategori_tidak_dikenal_dan_nama_ganda(): void
    {
        $csv = "nama,kategori,harga_beli,harga_jual,stok,satuan\n"
            ."Barang Impor,Sembako,1000,1500,10,kg\n"
            ."Barang Impor,Sembako,1000,1500,10,kg\n"
            ."Barang Lain,Tidak Ada,1000,1500,10,kg\n"
            ."Barang Rugi,Sembako,2000,1500,10,kg\n";

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])
            ->assertOk()
            ->assertJsonPath('data.berhasil', 1)
            ->assertJsonPath('data.gagal', 3)
            ->assertJsonPath('data.baris_gagal.0.alasan', 'Produk dengan nama ini sudah terdaftar')
            ->assertJsonPath('data.baris_gagal.1.nama', 'Barang Lain')
            ->assertJsonPath('data.produk_baru.0.nama_produk', 'Barang Impor');

        $this->assertDatabaseMissing('kategori', ['nama_kategori' => 'Tidak Ada']);
    }

    public function test_impor_menyimpan_dan_memvalidasi_tanggal_kedaluwarsa(): void
    {
        $nanti = today()->addDays(10);
        $csv = 'nama,kategori,harga_beli,harga_jual,stok,satuan,tgl_kedaluwarsa
'
            ."Exp Iso,Sembako,1000,1500,10,kg,{$nanti->format('Y-m-d')}
"
            ."Exp Lokal,Sembako,1000,1500,10,kg,{$nanti->format('d/m/Y')}
"
            .'Exp Lewat,Sembako,1000,1500,10,kg,2020-01-01
'
            .'Exp Ngawur,Sembako,1000,1500,10,kg,31/02/2030
';

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])
            ->assertOk()
            ->assertJsonPath('data.berhasil', 2)
            ->assertJsonPath('data.gagal', 2);

        foreach (['Exp Iso', 'Exp Lokal'] as $nama) {
            $this->assertSame($nanti->toDateString(), Produk::firstWhere('nama_produk', $nama)->tgl_kedaluwarsa->toDateString());
        }
    }

    public function test_impor_menolak_file_tanpa_kolom_wajib(): void
    {
        $csv = "nama,kategori\nBarang,Sembako\n";

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_template_impor_bisa_diunduh_lalu_diimpor_kembali(): void
    {
        $csv = $this->get('/api/produk/impor/template?format=csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('stok_minimum', $csv);

        $this->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('t.csv', $csv)])
            ->assertOk()
            ->assertJsonPath('data.berhasil', 3);

        $this->get('/api/produk/impor/template?format=xlsx')->assertOk()
            ->assertDownload('template_impor_produk.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_ringkasan_menyertakan_transaksi_terbaru(): void
    {
        $this->getJson('/api/laporan/ringkasan')->assertOk()->assertJsonStructure(['data' => ['transaksi']]);
    }
}
