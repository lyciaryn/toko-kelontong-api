<?php

namespace Tests\Feature\Katalog;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Services\KeranjangService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProdukFilterUrutTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $kasir;

    private Produk $aman;

    private Produk $menipis;

    private Produk $habis;

    private Produk $basi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kasir = Pengguna::factory()->kasir()->create();
        $this->aman = Produk::factory()->create(['nama_produk' => 'Beras', 'harga_jual' => 15000, 'stok' => 40, 'stok_minimum' => 5, 'tgl_kedaluwarsa' => null]);
        $this->menipis = Produk::factory()->create(['nama_produk' => 'Gula', 'harga_jual' => 18000, 'stok' => 3, 'stok_minimum' => 5, 'tgl_kedaluwarsa' => null]);
        $this->habis = Produk::factory()->create(['nama_produk' => 'Kopi', 'harga_jual' => 2000, 'stok' => 0, 'stok_minimum' => 5, 'tgl_kedaluwarsa' => null]);
        $this->basi = Produk::factory()->create(['nama_produk' => 'Susu', 'harga_jual' => 7000, 'stok' => 12, 'stok_minimum' => 5, 'tgl_kedaluwarsa' => today()->addDays(10)]);
        $this->actingAs($this->kasir, 'sanctum');
    }

    private function nama(string $query): array
    {
        return collect($this->getJson('/api/produk?'.$query)->assertOk()->json('data'))->pluck('nama_produk')->all();
    }

    public function test_filter_status_stok_dan_jumlah_per_status(): void
    {
        $this->assertSame(['Gula'], $this->nama('status=menipis'));
        $this->assertSame(['Kopi'], $this->nama('status=habis'));
        $this->assertSame(['Susu'], $this->nama('status=kedaluwarsa'));

        $this->getJson('/api/produk?status=habis')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.jumlah_status', ['semua' => 4, 'menipis' => 1, 'habis' => 1, 'kedaluwarsa' => 1]);
    }

    public function test_urutan_harga_dan_stok(): void
    {
        $this->assertSame(['Kopi', 'Susu', 'Beras', 'Gula'], $this->nama('urut=harga_naik'));
        $this->assertSame(['Gula', 'Beras', 'Susu', 'Kopi'], $this->nama('urut=harga_turun'));
        $this->assertSame(['Kopi', 'Gula', 'Susu', 'Beras'], $this->nama('urut=stok'));
        $this->assertSame(['Beras', 'Gula', 'Kopi', 'Susu'], $this->nama(''));
    }

    public function test_urut_terlaris_30_hari_dengan_peringkat(): void
    {
        $this->jual($this->menipis, 5, now()->subDays(3));
        $this->jual($this->basi, 2, now()->subDays(10));
        $this->jual($this->aman, 50, now()->subDays(45)); // di luar 30 hari

        $this->assertSame(['Gula', 'Susu', 'Beras', 'Kopi'], $this->nama('urut=terlaris'));
        $this->getJson('/api/produk?urut=terlaris')
            ->assertJsonPath('data.0.terjual_30_hari', 5)
            ->assertJsonPath('data.0.peringkat_terlaris', 1)
            ->assertJsonPath('data.1.peringkat_terlaris', 2)
            ->assertJsonPath('data.2.peringkat_terlaris', null);
    }

    public function test_ketersediaan_untuk_kasir(): void
    {
        app(KeranjangService::class)->tambah($this->kasir, $this->menipis, 3);
        app(KeranjangService::class)->tambah($this->kasir, $this->aman, 1);

        $this->assertSame(['Beras', 'Gula'], $this->nama('ketersediaan=di_keranjang'));
        $this->assertSame(['Beras', 'Susu'], $this->nama('ketersediaan=bisa_dijual'));
    }

    public function test_nilai_tidak_dikenal_ditolak(): void
    {
        $this->getJson('/api/produk?urut=acak')->assertUnprocessable();
        $this->getJson('/api/produk?status=rusak')->assertUnprocessable();
    }

    private function jual(Produk $produk, float $qty, $waktu): void
    {
        $t = Transaksi::create([
            'no_transaksi' => 'TRX-'.uniqid(),
            'id_kasir' => $this->kasir->id_pengguna,
            'waktu' => $waktu,
            'metode_bayar' => 'tunai',
            'total' => $qty * 1000,
            'uang_diterima' => $qty * 1000,
            'kembalian' => 0,
            'dana_dikonfirmasi' => true,
            'status' => 'selesai',
        ]);
        $t->detail()->create([
            'id_produk' => $produk->id_produk,
            'nama_produk' => $produk->nama_produk,
            'satuan' => 'pcs',
            'qty' => $qty,
            'harga_jual' => 1000,
            'harga_beli' => 800,
            'subtotal' => $qty * 1000,
        ]);
    }
}
