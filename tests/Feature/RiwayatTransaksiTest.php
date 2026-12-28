<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Layar Riwayat: GET /api/transaksi. Jalankan: php artisan test --filter=RiwayatTransaksiTest */
class RiwayatTransaksiTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasirA;

    private Pengguna $kasirB;

    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pemilik = Pengguna::factory()->pemilik()->create();
        $this->kasirA = Pengguna::factory()->kasir()->create(['nama' => 'Ani Kasir']);
        $this->kasirB = Pengguna::factory()->kasir()->create(['nama' => 'Budi Kasir']);
        $this->produk = Produk::factory()->create();

        // Hari ini: 2 milik Ani, 1 milik Budi. 3 hari lalu: 1 milik Ani. 10 hari lalu: 1 milik Budi.
        $this->transaksi('TRX-A1', $this->kasirA, now()->setTime(8, 0), 10000, qty: 2);
        $this->transaksi('TRX-A2', $this->kasirA, now()->setTime(9, 0), 15000, qty: 1.5);
        $this->transaksi('TRX-B1', $this->kasirB, now()->setTime(10, 0), 20000);
        $this->transaksi('TRX-A3', $this->kasirA, now()->subDays(3), 5000);
        $this->transaksi('TRX-B2', $this->kasirB, now()->subDays(10), 7000);
    }

    public function test_harus_login(): void
    {
        $this->getJson('/api/transaksi')->assertUnauthorized();
    }

    public function test_pemilik_melihat_semua_transaksi_hari_ini_terbaru_dulu(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/transaksi')
            ->assertOk()
            ->assertJsonPath('data.*.no_transaksi', ['TRX-B1', 'TRX-A2', 'TRX-A1'])
            ->assertJsonPath('ringkasan.jumlah_transaksi', 3)
            ->assertJsonPath('ringkasan.total_penjualan', 45000);
    }

    public function test_kasir_hanya_melihat_transaksi_sendiri(): void
    {
        $this->actingAs($this->kasirA, 'sanctum')
            ->getJson('/api/transaksi')
            ->assertOk()
            ->assertJsonPath('data.*.no_transaksi', ['TRX-A2', 'TRX-A1'])
            ->assertJsonPath('ringkasan.total_penjualan', 25000)
            ->assertJsonPath('ringkasan.jumlah_item', 3.5);
    }

    public function test_filter_rentang_7_dan_30_hari(): void
    {
        $this->actingAs($this->pemilik, 'sanctum');

        $this->getJson('/api/transaksi?rentang=7_hari')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/transaksi?rentang=30_hari')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson('/api/transaksi?rentang=setahun')->assertUnprocessable();
    }

    public function test_total_per_hari_untuk_judul_grup(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/transaksi?rentang=7_hari')
            ->assertOk()
            ->assertJsonPath('ringkasan.per_hari', [
                now()->toDateString() => 45000,
                now()->subDays(3)->toDateString() => 5000,
            ]);
    }

    public function test_cari_nomor_transaksi(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/transaksi?rentang=30_hari&q=b2')
            ->assertOk()
            ->assertJsonPath('data.*.no_transaksi', ['TRX-B2']);
    }

    public function test_bentuk_baris_riwayat_dan_halaman(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')
            ->getJson('/api/transaksi?per_page=2')
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'data' => [['id_transaksi', 'no_transaksi', 'waktu', 'total', 'metode_bayar', 'nama_qris', 'jumlah_item', 'kasir' => ['id_pengguna', 'nama']]],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'ringkasan' => ['jumlah_transaksi', 'total_penjualan'],
            ])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            // Ringkasan tetap menghitung seluruh periode, bukan hanya halaman ini.
            ->assertJsonPath('ringkasan.jumlah_transaksi', 3)
            ->assertJsonPath('data.1.jumlah_item', 1.5)
            ->assertJsonPath('data.0.kasir.nama', 'Budi Kasir');
    }

    private function transaksi(string $no, Pengguna $kasir, $waktu, float $total, float $qty = 1): void
    {
        $t = Transaksi::create([
            'no_transaksi' => $no,
            'id_kasir' => $kasir->id_pengguna,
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
            'nama_produk' => 'Barang',
            'satuan' => 'pcs',
            'qty' => $qty,
            'harga_jual' => $total / $qty,
            'harga_beli' => 0,
            'subtotal' => $total,
        ]);
    }
}
