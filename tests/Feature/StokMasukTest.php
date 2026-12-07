<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Satuan;
use App\Models\StokMasuk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Isi stok per satuan atau per kemasan. Jalankan: php artisan test --filter=StokMasukTest */
class StokMasukTest extends TestCase
{
    use RefreshDatabase;

    private Satuan $pcs;

    private Satuan $kg;

    private Satuan $dus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pcs = Satuan::factory()->create(['nama_satuan' => 'Pcs', 'singkatan' => 'pcs', 'boleh_desimal' => false]);
        $this->kg = Satuan::factory()->create(['nama_satuan' => 'Kilogram', 'singkatan' => 'kg', 'boleh_desimal' => true]);
        $this->dus = Satuan::factory()->create(['nama_satuan' => 'Dus', 'singkatan' => 'dus', 'boleh_desimal' => false]);
    }

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function produk(array $atribut = []): Produk
    {
        return Produk::factory()->create(array_merge([
            'nama_produk' => 'Air Mineral 600 ml',
            'id_satuan' => $this->pcs->id_satuan,
            'harga_beli' => 2500,
            'harga_jual' => 3500,
            'stok' => 3,
        ], $atribut));
    }

    private function isi(Produk $produk, array $body): TestResponse
    {
        return $this->postJson("/api/produk/{$produk->id_produk}/stok-masuk", $body);
    }

    /** 2 dus × 24 pcs, Rp63.000 per dus. */
    private function perDus(array $ubah = []): array
    {
        return array_merge([
            'cara' => 'kemasan',
            'id_satuan_kemasan' => $this->dus->id_satuan,
            'jumlah_kemasan' => 2,
            'isi_per_kemasan' => 24,
            'harga_per_kemasan' => 63000,
            'nama_supplier' => 'Toko Tri Wijaya',
        ], $ubah);
    }

    // ---- Per satuan ----

    public function test_isi_per_satuan_menambah_stok_dan_mencatat_riwayat(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 10, 'nama_supplier' => '  Pasar LA '])
            ->assertCreated()
            ->assertJsonPath('message', 'Stok Air Mineral 600 ml bertambah 10 pcs.')
            ->assertJsonPath('data.produk.stok', 13)
            ->assertJsonPath('data.stok_masuk.cara', 'satuan')
            ->assertJsonPath('data.stok_masuk.kemasan', null)
            ->assertJsonPath('data.stok_masuk.harga_beli_satuan', 2500)
            ->assertJsonPath('data.stok_masuk.total_belanja', 25000)
            ->assertJsonPath('data.stok_masuk.nama_supplier', 'Pasar LA')
            ->assertJsonPath('data.harga_beli_diperbarui', false);

        $this->assertEquals(13, $produk->fresh()->stok);
        $this->assertDatabaseHas('stok_masuk', ['id_produk' => $produk->id_produk, 'qty_masuk' => 10, 'jumlah_kemasan' => null]);
    }

    public function test_satuan_desimal_boleh_isi_pecahan(): void
    {
        $telur = $this->produk(['nama_produk' => 'Telur Ayam', 'id_satuan' => $this->kg->id_satuan, 'stok' => 1.5]);

        $this->pemilik()->isi($telur, ['cara' => 'satuan', 'qty_masuk' => 2.5])
            ->assertCreated()
            ->assertJsonPath('message', 'Stok Telur Ayam bertambah 2,5 kg.')
            ->assertJsonPath('data.produk.stok', 4);
    }

    public function test_satuan_bukan_desimal_menolak_pecahan(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 1.5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['qty_masuk' => 'Satuan Pcs tidak boleh desimal.']);
        $this->assertEquals(3, $produk->fresh()->stok);
    }

    public function test_jumlah_wajib_dan_lebih_dari_nol(): void
    {
        $produk = $this->produk();
        $this->pemilik();

        $this->isi($produk, ['cara' => 'satuan'])->assertJsonValidationErrors('qty_masuk');
        $this->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 0])->assertJsonValidationErrors('qty_masuk');
        $this->isi($produk, ['cara' => 'borongan', 'qty_masuk' => 5])->assertJsonValidationErrors('cara');
        $this->assertDatabaseCount('stok_masuk', 0);
    }

    // ---- Per kemasan ----

    public function test_isi_per_kemasan_menghitung_qty_dan_harga_per_satuan(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, $this->perDus())
            ->assertCreated()
            ->assertJsonPath('message', 'Stok Air Mineral 600 ml bertambah 48 pcs.')
            ->assertJsonPath('data.produk.stok', 51)
            ->assertJsonPath('data.stok_masuk.qty_masuk', 48)
            // 63.000 ÷ 24 = 2.625
            ->assertJsonPath('data.stok_masuk.harga_beli_satuan', 2625)
            ->assertJsonPath('data.stok_masuk.total_belanja', 126000)
            ->assertJsonPath('data.stok_masuk.kemasan.nama_satuan', 'Dus')
            ->assertJsonPath('data.stok_masuk.kemasan.jumlah', 2)
            ->assertJsonPath('data.stok_masuk.kemasan.isi', 24)
            ->assertJsonPath('data.stok_masuk.kemasan.harga', 63000)
            // Tanpa perbarui_harga_beli, harga beli produk tidak berubah.
            ->assertJsonPath('data.harga_beli_diperbarui', false)
            ->assertJsonPath('data.produk.harga_beli', 2500);
    }

    public function test_perbarui_harga_beli_dari_harga_kemasan(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, $this->perDus(['perbarui_harga_beli' => true]))
            ->assertCreated()
            ->assertJsonPath('data.harga_beli_diperbarui', true)
            ->assertJsonPath('data.produk.harga_beli', 2625);

        $this->assertEquals(2625, $produk->fresh()->harga_beli);
    }

    public function test_harga_per_satuan_dibulatkan_ke_rupiah(): void
    {
        $produk = $this->produk();

        // 50.000 ÷ 12 = 4.166,67 → 4.167
        $this->pemilik()->isi($produk, $this->perDus(['jumlah_kemasan' => 1, 'isi_per_kemasan' => 12, 'harga_per_kemasan' => 50000, 'perbarui_harga_beli' => true]))
            ->assertCreated()
            ->assertJsonPath('data.stok_masuk.harga_beli_satuan', 4167)
            ->assertJsonPath('data.stok_masuk.total_belanja', 50000)
            ->assertJsonPath('data.produk.harga_beli', 4167);
    }

    public function test_tanpa_harga_kemasan_harga_beli_tetap(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, $this->perDus(['harga_per_kemasan' => null, 'perbarui_harga_beli' => true]))
            ->assertCreated()
            ->assertJsonPath('data.stok_masuk.harga_beli_satuan', 2500)
            ->assertJsonPath('data.stok_masuk.kemasan.harga', null)
            ->assertJsonPath('data.harga_beli_diperbarui', false);
    }

    public function test_kemasan_harus_lengkap(): void
    {
        $produk = $this->produk();

        $this->pemilik()->isi($produk, ['cara' => 'kemasan'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_satuan_kemasan', 'jumlah_kemasan', 'isi_per_kemasan']);

        $this->isi($produk, $this->perDus(['jumlah_kemasan' => 1.5]))
            ->assertJsonValidationErrors(['jumlah_kemasan' => 'Jumlah kemasan harus bilangan bulat.']);
    }

    public function test_kemasan_tidak_boleh_satuan_produk_atau_satuan_desimal(): void
    {
        $produk = $this->produk();
        $this->pemilik();

        $this->isi($produk, $this->perDus(['id_satuan_kemasan' => $this->pcs->id_satuan]))
            ->assertJsonValidationErrors(['id_satuan_kemasan' => 'Pilih kemasan seperti dus atau renteng, bukan Pcs.']);
        $this->isi($produk, $this->perDus(['id_satuan_kemasan' => $this->kg->id_satuan]))
            ->assertJsonValidationErrors('id_satuan_kemasan');
    }

    public function test_isi_kemasan_desimal_hanya_untuk_satuan_desimal(): void
    {
        $this->pemilik();

        $this->isi($this->produk(), $this->perDus(['isi_per_kemasan' => 2.5]))
            ->assertJsonValidationErrors(['isi_per_kemasan' => 'Satuan Pcs tidak boleh desimal.']);

        // Beras 1 karung isi 25 kg boleh, 2 karung × 12,5 kg juga boleh.
        $beras = $this->produk(['nama_produk' => 'Beras', 'id_satuan' => $this->kg->id_satuan, 'stok' => 0]);
        $this->isi($beras, $this->perDus(['isi_per_kemasan' => 12.5, 'harga_per_kemasan' => 170000]))
            ->assertCreated()
            ->assertJsonPath('data.produk.stok', 25)
            ->assertJsonPath('data.stok_masuk.harga_beli_satuan', 13600);
    }

    public function test_stok_tidak_boleh_melewati_batas_kolom(): void
    {
        $produk = $this->produk(['stok' => 99999990]);

        $this->pemilik()->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 20])
            ->assertJsonValidationErrors(['qty_masuk' => 'Stok jadi terlalu besar.']);
    }

    // ---- Riwayat ----

    public function test_riwayat_terbaru_di_atas(): void
    {
        $produk = $this->produk();
        $lain = $this->produk(['nama_produk' => 'Produk Lain']);
        $this->pemilik();

        $this->travel(-2)->days();
        $this->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 5])->assertCreated();
        $this->travelBack();
        $this->isi($produk, $this->perDus())->assertCreated();
        $this->isi($lain, ['cara' => 'satuan', 'qty_masuk' => 7])->assertCreated();

        $this->getJson("/api/produk/{$produk->id_produk}/stok-masuk")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.cara', 'kemasan')
            ->assertJsonPath('data.0.nama_supplier', 'Toko Tri Wijaya')
            ->assertJsonPath('data.1.qty_masuk', 5)
            ->assertJsonStructure(['data' => [['dicatat_oleh' => ['id_pengguna', 'nama']]], 'meta' => ['last_page', 'total']]);
    }

    public function test_riwayat_berhalaman(): void
    {
        $produk = $this->produk();
        $pemilik = Pengguna::factory()->pemilik()->create();
        foreach (range(1, 12) as $i) {
            StokMasuk::create([
                'id_produk' => $produk->id_produk, 'id_pengguna' => $pemilik->id_pengguna,
                'qty_masuk' => $i, 'harga_beli_satuan' => 2500, 'waktu' => now()->subMinutes($i),
            ]);
        }

        $this->actingAs($pemilik, 'sanctum')->getJson("/api/produk/{$produk->id_produk}/stok-masuk?per_page=5&page=3")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 3);
    }

    // ---- Akses ----

    public function test_kasir_tidak_boleh_isi_stok(): void
    {
        $produk = $this->produk();
        $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');

        $this->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 10])->assertForbidden();
        $this->getJson("/api/produk/{$produk->id_produk}/stok-masuk")->assertForbidden();
        $this->assertEquals(3, $produk->fresh()->stok);
    }

    public function test_produk_terhapus_atau_tidak_ada_404(): void
    {
        $produk = $this->produk();
        $produk->delete();
        $this->pemilik();

        $this->isi($produk, ['cara' => 'satuan', 'qty_masuk' => 10])->assertNotFound();
        $this->postJson('/api/produk/9999/stok-masuk', ['cara' => 'satuan', 'qty_masuk' => 1])->assertNotFound();
    }

    public function test_tamu_harus_login(): void
    {
        $this->postJson("/api/produk/{$this->produk()->id_produk}/stok-masuk", ['cara' => 'satuan', 'qty_masuk' => 1])
            ->assertUnauthorized();
    }
}
