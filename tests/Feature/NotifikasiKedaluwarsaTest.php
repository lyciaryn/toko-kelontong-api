<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\Pengguna;
use App\Models\Produk;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotifikasiKedaluwarsaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Produk $produk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notifikasi::query()->delete();
        Produk::query()->update(['tgl_kedaluwarsa' => null]);

        $this->pemilik = Pengguna::where('peran', 'pemilik')->firstOrFail();
        $this->produk = Produk::firstOrFail();
        Sanctum::actingAs($this->pemilik);
    }

    public function test_dibuat_sekali_untuk_produk_yang_mendekati_kedaluwarsa(): void
    {
        $this->atur(today()->addDays(7)->toDateString());

        $this->getJson('/api/notifikasi')->assertOk()
            ->assertJsonPath('data.0.tipe', 'kedaluwarsa')
            ->assertJsonPath('data.0.judul', 'Produk segera kedaluwarsa')
            ->assertJsonPath('data.0.id_produk', $this->produk->id_produk);
        $this->getJson('/api/notifikasi')->assertJsonPath('total', 1);

        $this->assertSame(Pengguna::where('status', 'aktif')->count(), Notifikasi::count());
    }

    public function test_tanggal_baru_membuat_notifikasi_baru(): void
    {
        $this->atur(today()->addDays(5)->toDateString());
        $this->getJson('/api/notifikasi');

        $this->atur(today()->subDay()->toDateString());

        $this->getJson('/api/notifikasi')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.judul', 'Produk sudah kedaluwarsa');
    }

    public function test_tidak_dibuat_untuk_tanggal_jauh_atau_stok_habis(): void
    {
        $this->atur(today()->addDays(8)->toDateString());
        $this->getJson('/api/notifikasi')->assertJsonPath('total', 0);

        $this->atur(today()->toDateString(), stok: 0);
        $this->getJson('/api/notifikasi')->assertJsonPath('total', 0);
    }

    public function test_menghormati_preferensi_notifikasi(): void
    {
        $this->pemilik->update(['preferensi_notifikasi' => ['kedaluwarsa' => false]]);
        $this->atur(today()->addDays(2)->toDateString());

        $this->getJson('/api/notifikasi')->assertJsonPath('total', 0);
    }

    private function atur(string $tanggal, int $stok = 10): void
    {
        $this->produk->update(['tgl_kedaluwarsa' => $tanggal, 'stok' => $stok]);
    }
}
