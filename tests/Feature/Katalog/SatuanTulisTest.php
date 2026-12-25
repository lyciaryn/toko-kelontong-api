<?php

namespace Tests\Feature\Katalog;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SatuanTulisTest extends TestCase
{
    use RefreshDatabase;

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function input(array $ubah = []): array
    {
        return array_merge(['nama_satuan' => 'Karung', 'singkatan' => 'krg', 'boleh_desimal' => false], $ubah);
    }

    public function test_pemilik_menambah_satuan(): void
    {
        $this->pemilik()->postJson('/api/satuan', $this->input())
            ->assertCreated()
            ->assertJsonPath('data.nama_satuan', 'Karung')
            ->assertJsonPath('data.jumlah_produk', 0);
    }

    public function test_kasir_ditolak(): void
    {
        $satuan = Satuan::factory()->create();
        $kasir = $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');

        $kasir->postJson('/api/satuan', $this->input())->assertForbidden();
        $kasir->putJson("/api/satuan/{$satuan->id_satuan}", $this->input())->assertForbidden();
        $kasir->deleteJson("/api/satuan/{$satuan->id_satuan}")->assertForbidden();
    }

    public function test_isian_wajib_dan_nama_unik(): void
    {
        Satuan::factory()->create(['nama_satuan' => 'Karung']);

        $this->pemilik()->postJson('/api/satuan', ['nama_satuan' => 'Karung'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_satuan', 'singkatan', 'boleh_desimal']);
    }

    public function test_ubah_satuan_boleh_memakai_nama_sendiri(): void
    {
        $satuan = Satuan::factory()->create(['nama_satuan' => 'Karung']);

        $this->pemilik()->putJson("/api/satuan/{$satuan->id_satuan}", $this->input(['boleh_desimal' => true]))
            ->assertOk()
            ->assertJsonPath('data.boleh_desimal', true);
    }

    public function test_hapus_satuan_yang_tidak_dipakai(): void
    {
        $satuan = Satuan::factory()->create();

        $this->pemilik()->deleteJson("/api/satuan/{$satuan->id_satuan}")->assertOk();

        $this->assertDatabaseMissing('satuan', ['id_satuan' => $satuan->id_satuan]);
    }

    public function test_hapus_ditolak_bila_dipakai_produk(): void
    {
        $satuan = Satuan::factory()->create();
        Produk::factory()->create(['id_satuan' => $satuan->id_satuan]);

        $this->pemilik()->deleteJson("/api/satuan/{$satuan->id_satuan}")->assertStatus(409);

        $this->assertDatabaseHas('satuan', ['id_satuan' => $satuan->id_satuan]);
    }

    public function test_pesan_hapus_hanya_menghitung_produk_aktif(): void
    {
        $satuan = Satuan::factory()->create(['nama_satuan' => 'Karung']);
        Produk::factory()->count(2)->create(['id_satuan' => $satuan->id_satuan]);
        Produk::factory()->create(['id_satuan' => $satuan->id_satuan])->delete();

        $this->pemilik()->deleteJson("/api/satuan/{$satuan->id_satuan}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Karung masih dipakai 2 produk. Pindahkan produknya ke satuan lain dulu.');
    }

    public function test_hapus_ditolak_bila_hanya_dipakai_produk_terhapus(): void
    {
        $satuan = Satuan::factory()->create(['nama_satuan' => 'Karung']);
        Produk::factory()->create(['id_satuan' => $satuan->id_satuan])->delete();

        $this->pemilik()->deleteJson("/api/satuan/{$satuan->id_satuan}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Karung masih tercatat pada riwayat produk yang sudah dihapus.');

        $this->assertDatabaseHas('satuan', ['id_satuan' => $satuan->id_satuan]);
    }

    public function test_pesan_hapus_satuan_kosong(): void
    {
        $satuan = Satuan::factory()->create();

        $this->pemilik()->deleteJson("/api/satuan/{$satuan->id_satuan}")
            ->assertOk()
            ->assertJsonPath('message', 'Satuan dihapus.');
    }
}
