<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** GET /api/beranda dengan chip rentang. Jalankan: php artisan test --filter=BerandaTest */
class BerandaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasirA;

    private Pengguna $kasirB;

    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 14:00:00'); // Senin
        $this->pemilik = Pengguna::factory()->pemilik()->create();
        $this->kasirA = Pengguna::factory()->kasir()->create(['nama' => 'Dimas Pratama']);
        $this->kasirB = Pengguna::factory()->kasir()->create(['nama' => 'Sari Lestari']);
        $this->produk = Produk::factory()->create(['stok' => 50, 'stok_minimum' => 5, 'tgl_kedaluwarsa' => null]);

        // Hari ini
        $this->transaksi($this->kasirA, '2026-12-07 08:15', 10000, 'tunai', 'Beras', 2);
        $this->transaksi($this->kasirA, '2026-12-07 09:30', 20000, 'qris', 'Telur', 4);
        $this->transaksi($this->kasirB, '2026-12-07 09:45', 30000, 'transfer', 'Beras', 3);
        // Kemarin: satu sebelum jam 14, satu sesudahnya
        $this->transaksi($this->kasirA, '2026-12-06 10:00', 40000, 'tunai', 'Gula', 1);
        $this->transaksi($this->kasirB, '2026-12-06 20:00', 5000, 'tunai', 'Gula', 1);
        // 10 hari lalu
        $this->transaksi($this->kasirA, '2026-11-27 10:00', 7000, 'tunai', 'Gula', 1);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pemilik_hari_ini(): void
    {
        $r = $this->actingAs($this->pemilik, 'sanctum')->getJson('/api/beranda')->assertOk()
            ->assertJsonPath('data.label', 'Hari ini')
            ->assertJsonPath('data.omzet', 60000)
            ->assertJsonPath('data.jumlah_transaksi', 3)
            ->assertJsonPath('data.item_terjual', 9)
            ->assertJsonPath('data.rata_rata_transaksi', 20000)
            // harga beli 1000 per satuan, jadi laba = 60000 - 9 x 1000
            ->assertJsonPath('data.laba', 51000)
            // Kemarin hanya dihitung sampai jam 14:00: 40000. Naik 50%.
            ->assertJsonPath('data.pembanding', ['label' => 'kemarin di jam yang sama', 'omzet' => 40000, 'persen' => 50])
            ->assertJsonPath('data.grafik.per', 'jam')
            ->assertJsonPath('data.per_metode.0', ['metode' => 'tunai', 'total' => 10000, 'jumlah' => 1])
            ->assertJsonPath('data.per_metode.2', ['metode' => 'qris', 'total' => 20000, 'jumlah' => 1])
            ->assertJsonPath('data.terlaris.0', ['nama_produk' => 'Beras', 'satuan' => 'kg', 'qty' => 5])
            // Total sama, jadi diurutkan menurut nama.
            ->assertJsonPath('data.per_kasir.0', ['id_pengguna' => $this->kasirA->id_pengguna, 'nama' => 'Dimas Pratama', 'total' => 30000, 'jumlah' => 2])
            ->assertJsonPath('data.per_kasir.1.nama', 'Sari Lestari')
            ->assertJsonCount(3, 'data.transaksi_terbaru');

        // Tanpa jadwal: jam 06 sampai 21, satu batang per jam.
        $titik = collect($r->json('data.grafik.titik'));
        $this->assertCount(15, $titik);
        $this->assertStringStartsWith('2026-12-07T06:00', $titik->first()['mulai']);
        $jamSembilan = $titik->first(fn ($t) => str_starts_with($t['mulai'], '2026-12-07T09:00'));
        $this->assertEquals(['omzet' => 50000, 'jumlah_transaksi' => 2], ['omzet' => $jamSembilan['omzet'], 'jumlah_transaksi' => $jamSembilan['jumlah_transaksi']]);
    }

    public function test_kasir_hanya_melihat_transaksinya_sendiri(): void
    {
        $r = $this->actingAs($this->kasirA, 'sanctum')->getJson('/api/beranda')->assertOk()
            ->assertJsonPath('data.omzet', 30000)
            ->assertJsonPath('data.jumlah_transaksi', 2)
            ->assertJsonPath('data.pembanding.omzet', 40000)
            ->assertJsonCount(2, 'data.transaksi_terbaru')
            ->assertJsonPath('data.transaksi_terbaru.0.kasir.nama', 'Dimas Pratama');

        foreach (['laba', 'per_kasir', 'stok_menipis', 'segera_kedaluwarsa'] as $khususPemilik) {
            $this->assertArrayNotHasKey($khususPemilik, $r->json('data'));
        }
    }

    public function test_tujuh_hari_per_hari_dan_dibanding_tujuh_hari_sebelumnya(): void
    {
        $r = $this->actingAs($this->pemilik, 'sanctum')->getJson('/api/beranda?rentang=7_hari')->assertOk()
            ->assertJsonPath('data.label', '7 hari terakhir')
            ->assertJsonPath('data.jumlah_hari', 7)
            ->assertJsonPath('data.omzet', 105000)
            ->assertJsonPath('data.pembanding.omzet', 7000)
            ->assertJsonPath('data.pembanding.persen', 1400)
            ->assertJsonPath('data.grafik.per', 'hari')
            ->assertJsonCount(7, 'data.grafik.titik');

        $this->assertStringStartsWith('2026-12-01', $r->json('data.grafik.titik.0.mulai'));
        $this->assertEquals(45000, $r->json('data.grafik.titik.5.omzet'));
    }

    public function test_kemarin_utuh_tanpa_pembanding(): void
    {
        $this->actingAs($this->pemilik, 'sanctum')->getJson('/api/beranda?rentang=kemarin')->assertOk()
            ->assertJsonPath('data.dari', '2026-12-06')
            ->assertJsonPath('data.omzet', 45000)
            ->assertJsonPath('data.pembanding.label', '2 hari lalu')
            ->assertJsonPath('data.pembanding.persen', null)
            ->assertJsonPath('data.grafik.per', 'jam');
    }

    public function test_kustom_valid_dan_ditolak(): void
    {
        $this->actingAs($this->pemilik, 'sanctum');

        $this->getJson('/api/beranda?rentang=kustom&dari=2026-11-27&sampai=2026-12-06')->assertOk()
            ->assertJsonPath('data.jumlah_hari', 10)
            ->assertJsonPath('data.omzet', 52000);

        $this->getJson('/api/beranda?rentang=kustom')->assertStatus(422)->assertJsonValidationErrors(['dari', 'sampai']);
        $this->getJson('/api/beranda?rentang=kustom&dari=2026-12-07&sampai=2026-12-08')->assertStatus(422)
            ->assertJsonPath('errors.sampai.0', 'Tanggal tidak boleh melewati hari ini.');
        $this->getJson('/api/beranda?rentang=kustom&dari=2026-08-01&sampai=2026-12-07')->assertStatus(422)
            ->assertJsonPath('message', 'Rentang maksimal 90 hari.');
        $this->getJson('/api/beranda?rentang=tahun_ini')->assertStatus(422);
    }

    public function test_segera_kedaluwarsa_untuk_pemilik(): void
    {
        $tigaHari = Produk::factory()->create(['nama_produk' => 'Roti Tawar', 'tgl_kedaluwarsa' => '2026-12-10']);
        Produk::factory()->create(['nama_produk' => 'Susu UHT', 'tgl_kedaluwarsa' => '2027-03-01']);

        $this->actingAs($this->pemilik, 'sanctum')->getJson('/api/beranda')->assertOk()
            ->assertJsonCount(1, 'data.segera_kedaluwarsa')
            ->assertJsonPath('data.segera_kedaluwarsa.0.id_produk', $tigaHari->id_produk);
    }

    private function transaksi(Pengguna $kasir, string $waktu, float $total, string $metode, string $nama, float $qty): void
    {
        $satuan = $nama === 'Telur' ? 'butir' : 'kg';
        $t = Transaksi::create([
            'no_transaksi' => 'TRX-'.uniqid(),
            'id_kasir' => $kasir->id_pengguna,
            'waktu' => $waktu,
            'metode_bayar' => $metode,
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
            'harga_beli' => 1000,
            'subtotal' => $total,
        ]);
    }
}
