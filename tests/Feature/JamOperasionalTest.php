<?php

namespace Tests\Feature;

use App\Models\JamOperasional;
use App\Models\Notifikasi;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Jam operasional di Pengaturan. Jalankan: php artisan test --filter=JamOperasionalTest */
class JamOperasionalTest extends TestCase
{
    use RefreshDatabase;

    private PengaturanToko $toko;

    protected function setUp(): void
    {
        parent::setUp();
        config(['toko.paksa_status' => null]);
        $this->toko = PengaturanToko::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function kasir(): static
    {
        return $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');
    }

    /** Senin–Sabtu 06:00–21:30, Minggu 07:00–20:00. $ubah ditimpa per hari: [7 => ['buka' => false]]. */
    private function jadwal(array $ubah = []): array
    {
        return collect(range(1, 7))->map(fn (int $hari) => array_merge([
            'hari' => $hari,
            'buka' => true,
            'jam_buka' => $hari === 7 ? '07:00' : '06:00',
            'jam_tutup' => $hari === 7 ? '20:00' : '21:30',
        ], $ubah[$hari] ?? []))->all();
    }

    private function simpanDiDatabase(array $jadwal): void
    {
        foreach ($jadwal as $baris) {
            // Format yang sama dengan yang disimpan controller (dan dikembalikan MySQL).
            $baris['jam_buka'] = $baris['jam_buka'] ? $baris['jam_buka'].':00' : null;
            $baris['jam_tutup'] = $baris['jam_tutup'] ? $baris['jam_tutup'].':00' : null;
            JamOperasional::create(['id_pengaturan' => $this->toko->id_pengaturan] + $baris);
        }
    }

    public function test_pemilik_dan_kasir_boleh_melihat_jadwal(): void
    {
        $this->simpanDiDatabase($this->jadwal([7 => ['buka' => false]]));

        foreach ([$this->pemilik(), $this->kasir()] as $akun) {
            $akun->getJson('/api/toko/jam-operasional')->assertOk()
                ->assertJsonCount(7, 'data.jadwal')
                ->assertJsonPath('data.jadwal.0', ['hari' => 1, 'nama_hari' => 'Senin', 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'])
                ->assertJsonPath('data.jadwal.6.buka', false)
                ->assertJsonStructure(['data' => ['status' => ['buka', 'keterangan', 'pesan_tutup']]]);
        }
    }

    public function test_hari_yang_belum_diatur_dianggap_libur(): void
    {
        $this->pemilik()->getJson('/api/toko/jam-operasional')->assertOk()
            ->assertJsonCount(7, 'data.jadwal')
            ->assertJsonPath('data.jadwal.2', ['hari' => 3, 'nama_hari' => 'Rabu', 'buka' => false, 'jam_buka' => null, 'jam_tutup' => null])
            ->assertJsonPath('data.status.buka', false);
    }

    public function test_pemilik_menyimpan_jadwal(): void
    {
        $this->simpanDiDatabase($this->jadwal());

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([
            1 => ['jam_buka' => '07:00', 'jam_tutup' => '22:00'],
            // Hari libur tetap menyimpan jam lamanya.
            7 => ['buka' => false],
        ])])
            ->assertOk()
            ->assertJsonPath('message', 'Jam operasional disimpan.')
            ->assertJsonPath('data.jadwal.0.jam_buka', '07:00')
            ->assertJsonPath('data.jadwal.6.buka', false);

        $this->assertSame(7, JamOperasional::count());
        $senin = JamOperasional::where('hari', 1)->first();
        $this->assertSame('07:00', substr($senin->jam_buka, 0, 5));
        $minggu = JamOperasional::where('hari', 7)->first();
        $this->assertFalse($minggu->buka);
        $this->assertSame('07:00', substr($minggu->jam_buka, 0, 5));
    }

    public function test_simpan_pertama_kali_membuat_tujuh_baris(): void
    {
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal()])->assertOk();

        $this->assertSame(7, JamOperasional::where('id_pengaturan', $this->toko->id_pengaturan)->count());
    }

    public function test_status_ikut_berubah_setelah_jadwal_disimpan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 22:00', 'Asia/Jakarta')); // Senin malam
        $this->simpanDiDatabase($this->jadwal());

        $this->pemilik()->getJson('/api/toko/jam-operasional')->assertJsonPath('data.status.buka', false);

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([1 => ['jam_tutup' => '23:00']])])
            ->assertOk()
            ->assertJsonPath('data.status.buka', true);
    }

    public function test_kasir_mendapat_notifikasi_saat_jadwal_berubah(): void
    {
        $this->simpanDiDatabase($this->jadwal());
        $kasir = Pengguna::factory()->kasir()->create();
        $kasirNonaktif = Pengguna::factory()->kasir()->create(['status' => 'nonaktif']);

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([
            6 => ['buka' => false],
            7 => ['buka' => false],
        ])])->assertOk();

        $this->assertSame(1, Notifikasi::count());
        $this->assertDatabaseHas('notifikasi', [
            'id_pengguna' => $kasir->id_pengguna,
            'tipe' => 'jam_operasional',
            'judul' => 'Jam operasional toko diperbarui',
            'pesan' => 'Sen–Jum 06.00–21.30 · Sab, Min libur',
        ]);
        $this->assertDatabaseMissing('notifikasi', ['id_pengguna' => $kasirNonaktif->id_pengguna]);
    }

    public function test_simpan_tanpa_perubahan_tidak_mengirim_notifikasi(): void
    {
        $this->simpanDiDatabase($this->jadwal());
        Pengguna::factory()->kasir()->create();

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal()])->assertOk();

        $this->assertSame(0, Notifikasi::count());
    }

    public function test_kasir_tidak_boleh_mengubah_jadwal(): void
    {
        $this->kasir()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal()])->assertForbidden();

        $this->assertSame(0, JamOperasional::count());
    }

    public function test_harus_login(): void
    {
        $this->getJson('/api/toko/jam-operasional')->assertUnauthorized();
    }

    public function test_profil_toko_belum_ada(): void
    {
        $this->toko->delete();

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal()])
            ->assertNotFound()
            ->assertJsonPath('message', 'Profil toko belum diatur. Simpan profil toko dulu.');
    }

    public function test_jadwal_harus_tujuh_hari_berbeda(): void
    {
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => array_slice($this->jadwal(), 0, 6)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jadwal' => 'Kirim jadwal lengkap untuk 7 hari, Senin sampai Minggu.']);

        $dobel = $this->jadwal();
        $dobel[6]['hari'] = 1;
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $dobel])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jadwal.6.hari']);
    }

    public function test_hari_buka_wajib_punya_jam_yang_benar(): void
    {
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([
            1 => ['jam_buka' => null],
            2 => ['jam_tutup' => '25:00'],
            3 => ['jam_buka' => '08:00', 'jam_tutup' => '08:00'],
            // Hari libur boleh tanpa jam.
            7 => ['buka' => false, 'jam_buka' => null, 'jam_tutup' => null],
        ])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'jadwal.0.jam_buka' => 'Isi jam buka Senin.',
                'jadwal.1.jam_tutup' => 'Jam tutup Selasa harus berformat JJ:MM, contoh 21:30.',
                'jadwal.2.jam_tutup' => 'Jam buka dan jam tutup tidak boleh sama.',
            ])
            ->assertJsonMissingValidationErrors(['jadwal.6.jam_buka', 'jadwal.6.jam_tutup']);
    }

    public function test_minimal_satu_hari_buka(): void
    {
        $libur = array_fill_keys(range(1, 7), ['buka' => false]);

        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal($libur)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jadwal' => 'Minimal satu hari harus buka']);
    }

    public function test_buka_lewat_tengah_malam_tidak_boleh_menabrak_hari_berikutnya(): void
    {
        // Senin buka 18:00 sampai Selasa 02:00, padahal Selasa buka 01:00.
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([
            1 => ['jam_buka' => '18:00', 'jam_tutup' => '02:00'],
            2 => ['jam_buka' => '01:00'],
        ])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jadwal.0.jam_tutup' => 'Tutup 02.00 melewati jam buka Selasa (01.00).']);

        // Kalau Selasa buka 06:00, tidak ada yang bertabrakan.
        $this->pemilik()->putJson('/api/toko/jam-operasional', ['jadwal' => $this->jadwal([
            1 => ['jam_buka' => '18:00', 'jam_tutup' => '02:00'],
        ])])->assertOk();
    }

    public function test_di_luar_jam_buka_tetap_bisa_login_tapi_transaksi_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 23:00', 'Asia/Jakarta')); // Senin, toko tutup 21:30
        $this->simpanDiDatabase($this->jadwal());
        $kasir = Pengguna::factory()->kasir()->create();
        $produk = Produk::factory()->create(['stok' => 10]);

        $this->postJson('/api/auth/login', ['email' => $kasir->email, 'password' => 'password'])->assertOk();

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/keranjang', ['id_produk' => $produk->id_produk, 'qty' => 1])
            ->assertStatus(423)
            ->assertJsonPath('data.buka', false)
            ->assertJsonPath('message', 'Toko sedang tutup. Transaksi baru bisa dicatat lagi besok 06.00.');
    }
}
