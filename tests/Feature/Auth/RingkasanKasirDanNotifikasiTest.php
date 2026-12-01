<?php

namespace Tests\Feature\Auth;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Data tambahan untuk tampilan sesuai prototype:
 *   GET   /api/kasir            -> ringkasan transaksi hari ini + jumlah gagal login per kasir
 *   GET   /api/auth/me          -> ikut mengirim preferensi_notifikasi
 *   PATCH /api/auth/notifikasi  -> nyalakan/matikan jenis notifikasi akun sendiri
 */
class RingkasanKasirDanNotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function transaksi(Pengguna $kasir, int $total, string $waktu, string $status = 'selesai'): void
    {
        static $no = 0;
        DB::table('transaksi')->insert([
            'no_transaksi' => 'TRX-TES-'.(++$no),
            'id_kasir' => $kasir->id_pengguna,
            'metode_bayar' => 'tunai',
            'total' => $total,
            'waktu' => $waktu,
            'status' => $status,
        ]);
    }

    public function test_daftar_kasir_berisi_ringkasan_hari_ini(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();
        $kasir = Pengguna::factory()->kasir()->create(['gagal_login' => 2]);

        $this->transaksi($kasir, 15000, now()->toDateTimeString());
        $this->transaksi($kasir, 32000, now()->toDateTimeString());
        $this->transaksi($kasir, 99000, now()->toDateTimeString(), 'dibatalkan'); // tidak dihitung
        $this->transaksi($kasir, 50000, now()->subDays(2)->toDateTimeString());   // bukan hari ini

        $this->actingAs($pemilik, 'sanctum')
            ->getJson('/api/kasir')
            ->assertOk()
            ->assertJsonPath('data.0.transaksi_hari_ini', 2)
            ->assertJsonPath('data.0.omzet_hari_ini', 47000)
            ->assertJsonPath('data.0.total_transaksi', 4)
            ->assertJsonPath('data.0.gagal_login', 2)
            ->assertJsonMissingPath('data.0.password_hash')
            ->assertJsonMissingPath('data.0.preferensi_notifikasi');
    }

    public function test_me_mengirim_preferensi_notifikasi(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.preferensi_notifikasi.stok_menipis', true);
    }

    public function test_mengubah_satu_preferensi_tidak_mengubah_yang_lain(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->actingAs($pemilik, 'sanctum')
            ->patchJson('/api/auth/notifikasi', ['preferensi_notifikasi' => ['transaksi_besar' => false]])
            ->assertOk()
            ->assertJsonPath('data.preferensi_notifikasi.transaksi_besar', false)
            ->assertJsonPath('data.preferensi_notifikasi.tutup_kas', true);

        $this->assertFalse($pemilik->fresh()->preferensi_notifikasi['transaksi_besar']);
    }

    public function test_kunci_preferensi_yang_tidak_dikenal_ditolak(): void
    {
        $pemilik = Pengguna::factory()->pemilik()->create();

        $this->actingAs($pemilik, 'sanctum')
            ->patchJson('/api/auth/notifikasi', ['preferensi_notifikasi' => ['sembarang' => true]])
            ->assertUnprocessable();
    }
}
