<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Data tambahan untuk layar Beranda. Jalankan: php artisan test --filter=DashboardBerandaTest */
class DashboardBerandaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasir;

    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 14:00:00');
        $this->pemilik = Pengguna::factory()->pemilik()->create();
        $this->kasir = Pengguna::factory()->kasir()->create();
        $this->produk = Produk::factory()->create(['stok' => 50, 'stok_minimum' => 5]);

        // Hari ini 2 transaksi, kemarin 1 sebelum jam 14 dan 1 sesudahnya, 3 hari lalu 1.
        $this->transaksi('TRX-1', '2026-12-05 08:00', 10000, 'Beras', 'kg', 2);
        $this->transaksi('TRX-2', '2026-12-05 09:00', 15000, 'Telur', 'butir', 3);
        $this->transaksi('TRX-3', '2026-12-04 10:00', 8000, 'Beras', 'kg', 1);
        $this->transaksi('TRX-4', '2026-12-04 20:00', 50000, 'Beras', 'kg', 1);
        $this->transaksi('TRX-5', '2026-12-02 10:00', 7000, 'Gula', 'kg', 4);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_mengirim_data_beranda(): void
    {
        $respons = $this->actingAs($this->pemilik, 'sanctum')->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.omzet', 25000)
            ->assertJsonPath('data.item_terjual', 5)
            // Kemarin hanya dihitung sampai jam 14:00, jadi TRX-4 (20:00) tidak ikut.
            ->assertJsonPath('data.omzet_kemarin', 8000)
            ->assertJsonCount(30, 'data.grafik')
            ->assertJsonPath('data.grafik.29', ['tanggal' => '2026-12-05', 'omzet' => 25000, 'jumlah_transaksi' => 2])
            ->assertJsonPath('data.grafik.28.omzet', 58000)
            ->assertJsonPath('data.grafik.27.omzet', 0)
            ->assertJsonPath('data.terlaris_7_hari.0', ['nama_produk' => 'Beras', 'satuan' => 'kg', 'qty' => 4]);

        $this->assertCount(3, $respons->json('data.terlaris_7_hari'));
    }

    public function test_kasir_boleh_melihat_stok_menipis_tapi_tidak_dashboard(): void
    {
        $this->actingAs($this->kasir, 'sanctum');
        $this->getJson('/api/produk/stok-menipis')->assertOk();
        $this->getJson('/api/dashboard')->assertForbidden();
    }

    private function transaksi(string $no, string $waktu, float $total, string $nama, string $satuan, float $qty): void
    {
        $t = Transaksi::create([
            'no_transaksi' => $no,
            'id_kasir' => $this->kasir->id_pengguna,
            'waktu' => $waktu,
            'metode_bayar' => 'tunai',
            'total' => $total,
            'uang_diterima' => $total,
            'kembalian' => 0,
            'dana_dikonfirmasi' => true,
            'status' => 'selesai',
        ]);
        $t->detail()->create([
            'id_produk' => $this->produk->id_produk,
            'nama_produk' => $nama,
            'satuan' => $satuan,
            'qty' => $qty,
            'harga_jual' => $total / $qty,
            'harga_beli' => 0,
            'subtotal' => $total,
        ]);
    }
}
