<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Layar Notifikasi: daftar, tandai satu, tandai semua. Jalankan: php artisan test --filter=NotifikasiTest */
class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function notifikasi(Pengguna $untuk, array $atribut = []): Notifikasi
    {
        return Notifikasi::create($atribut + [
            'id_pengguna' => $untuk->id_pengguna,
            'tipe' => 'pembayaran',
            'judul' => 'QRIS toko diganti',
            'pesan' => 'Kasir sekarang menampilkan QRIS BRI untuk pembayaran QRIS.',
        ]);
    }

    public function test_daftar_hanya_milik_sendiri_dan_menghitung_semua_yang_belum_dibaca(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();
        foreach (range(1, 25) as $i) {
            $this->notifikasi($kasir);
        }
        $this->notifikasi($kasir, ['dibaca_pada' => now()]);
        $this->notifikasi(Pengguna::factory()->pemilik()->create());

        $this->actingAs($kasir, 'sanctum')->getJson('/api/notifikasi')->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('total', 26)
            // Dihitung dari semua halaman, bukan hanya 20 baris pertama.
            ->assertJsonPath('jumlah_belum_dibaca', 25);

        $this->getJson('/api/notifikasi?belum_dibaca=1&per_page=50')->assertOk()->assertJsonCount(25, 'data');
    }

    public function test_tandai_semua_dibaca_hanya_menyentuh_notifikasi_sendiri(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();
        $lain = Pengguna::factory()->pemilik()->create();
        $this->notifikasi($kasir);
        $this->notifikasi($kasir);
        $punyaOrangLain = $this->notifikasi($lain);

        $this->actingAs($kasir, 'sanctum')->patchJson('/api/notifikasi/baca-semua')->assertOk()
            ->assertJsonPath('jumlah_ditandai', 2)
            ->assertJsonPath('message', '2 notifikasi ditandai dibaca.');

        $this->getJson('/api/notifikasi')->assertJsonPath('jumlah_belum_dibaca', 0);
        $this->assertNull($punyaOrangLain->fresh()->dibaca_pada);

        $this->patchJson('/api/notifikasi/baca-semua')->assertOk()
            ->assertJsonPath('jumlah_ditandai', 0)
            ->assertJsonPath('message', 'Semua notifikasi sudah dibaca.');
    }

    public function test_tandai_satu_dibaca_dan_tidak_bisa_menyentuh_milik_orang_lain(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();
        $milikSaya = $this->notifikasi($kasir);
        $punyaOrangLain = $this->notifikasi(Pengguna::factory()->pemilik()->create());

        $this->actingAs($kasir, 'sanctum')->patchJson("/api/notifikasi/{$milikSaya->id_notifikasi}/baca")->assertOk()
            ->assertJsonPath('data.dibaca', true);
        $this->patchJson("/api/notifikasi/{$punyaOrangLain->id_notifikasi}/baca")->assertNotFound();
    }
}
