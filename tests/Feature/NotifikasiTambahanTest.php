<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Notifikasi;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Notifikasi keamanan, akun kasir, impor (ke pemilik) serta perubahan harga (ke kasir),
 * beserta saklarnya di preferensi. Jalankan: php artisan test --filter=NotifikasiTambahanTest
 */
class NotifikasiTambahanTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pemilik = Pengguna::factory()->pemilik()->create();
        $this->kasir = Pengguna::factory()->kasir()->create(['email' => 'dimas@toko.test', 'password_hash' => 'rahasia123']);
    }

    private function notifPemilik(string $tipe)
    {
        return Notifikasi::where('id_pengguna', $this->pemilik->id_pengguna)->where('tipe', $tipe)->get();
    }

    private function salahLogin(int $kali): void
    {
        for ($i = 0; $i < $kali; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'dimas@toko.test', 'password' => 'salah'])->assertUnauthorized();
        }
    }

    public function test_tiga_kali_salah_password_mengabari_pemilik(): void
    {
        $this->salahLogin(2);
        $this->assertCount(0, $this->notifPemilik('keamanan'));

        $this->salahLogin(1);
        $this->assertSame('3 kali gagal masuk', $this->notifPemilik('keamanan')->first()->judul);
    }

    public function test_akun_terkunci_mengabari_pemilik(): void
    {
        $this->salahLogin(5);

        $judul = $this->notifPemilik('keamanan')->pluck('judul');
        $this->assertCount(2, $judul);
        $this->assertStringContainsString('terkunci 15 menit', $judul->last());
    }

    public function test_akun_kasir_dibuat_dan_dinonaktifkan(): void
    {
        $this->actingAs($this->pemilik, 'sanctum');
        $this->postJson('/api/kasir', ['nama' => 'Sari Lestari', 'email' => 'sari@toko.test', 'password' => 'kasir12345', 'password_confirmation' => 'kasir12345'])->assertCreated();
        $this->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'nonaktif'])->assertOk();
        // Status sama dikirim ulang: tidak ada notifikasi baru.
        $this->patchJson("/api/kasir/{$this->kasir->id_pengguna}/status", ['status' => 'nonaktif'])->assertOk();

        $this->assertSame(
            ['Akun kasir Sari Lestari dibuat', "Akun {$this->kasir->nama} dinonaktifkan"],
            $this->notifPemilik('akun_kasir')->pluck('judul')->all(),
        );
    }

    public function test_harga_jual_berubah_mengabari_kasir(): void
    {
        $produk = Produk::factory()->create(['nama_produk' => 'Gula Pasir', 'harga_beli' => 15000, 'harga_jual' => 17500]);
        $data = [
            'nama_produk' => 'Gula Pasir',
            'id_kategori' => $produk->id_kategori ?? Kategori::factory()->create()->id_kategori,
            'id_satuan' => $produk->id_satuan ?? Satuan::factory()->create()->id_satuan,
            'harga_beli' => 15000,
            'stok' => 10,
            'stok_minimum' => 2,
        ];

        $this->actingAs($this->pemilik, 'sanctum');
        $this->putJson("/api/produk/{$produk->id_produk}", $data + ['harga_jual' => 17500])->assertOk();
        $this->assertSame(0, Notifikasi::where('tipe', 'perubahan_harga')->count());

        $this->putJson("/api/produk/{$produk->id_produk}", $data + ['harga_jual' => 18000])->assertOk();
        $n = Notifikasi::where('tipe', 'perubahan_harga')->sole();
        $this->assertSame($this->kasir->id_pengguna, $n->id_pengguna);
        $this->assertSame('Harga Gula Pasir naik', $n->judul);
        $this->assertSame($produk->id_produk, $n->id_produk);
    }

    public function test_impor_dengan_baris_gagal_mengabari_pemilik(): void
    {
        Kategori::factory()->create(['nama_kategori' => 'Sembako']);
        Satuan::factory()->create(['nama_satuan' => 'kg', 'singkatan' => 'kg']);
        $csv = "nama_produk,kategori,satuan,harga_beli,harga_jual,stok\n"
            ."Produk Baru,Sembako,kg,1000,1500,10\n"
            .",Sembako,kg,abc,1500,10\n";

        $this->actingAs($this->pemilik, 'sanctum')
            ->postJson('/api/produk/impor', ['file' => UploadedFile::fake()->createWithContent('stok_lama.csv', $csv)])
            ->assertOk();

        $this->assertSame('Impor stok_lama.csv: 1 baris gagal', $this->notifPemilik('impor')->sole()->judul);
    }

    public function test_saklar_mati_tidak_dikirim(): void
    {
        $this->pemilik->update(['preferensi_notifikasi' => ['keamanan' => false] + Pengguna::PREF_NOTIF_DEFAULT]);
        $this->salahLogin(3);
        $this->assertCount(0, $this->notifPemilik('keamanan'));

        $this->actingAs($this->kasir, 'sanctum')
            ->patchJson('/api/auth/notifikasi', ['preferensi_notifikasi' => ['perubahan_harga' => false, 'pembayaran' => false]])
            ->assertOk()
            ->assertJsonPath('data.preferensi_notifikasi.perubahan_harga', false)
            ->assertJsonPath('data.preferensi_notifikasi.keamanan', true);
    }
}
