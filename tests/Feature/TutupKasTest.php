<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Transaksi;
use App\Models\TutupKas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tutup kas harian. Jalankan: php artisan test --filter=TutupKasTest */
class TutupKasTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $pemilik;

    private Pengguna $kasir;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 21:00', 'Asia/Jakarta'));

        PengaturanToko::factory()->create(['modal_awal_default' => 200000]);
        $this->pemilik = Pengguna::factory()->pemilik()->create(['nama' => 'Fathin Abrar']);
        $this->kasir = Pengguna::factory()->kasir()->create(['nama' => 'Dimas Prasetyo']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function transaksi(string $metode, float $total, string $waktu = '2026-12-07 10:00', string $status = 'selesai'): void
    {
        Transaksi::create([
            'no_transaksi' => 'TRX-'.(++$this->nomor),
            'id_kasir' => $this->kasir->id_pengguna,
            'waktu' => $waktu,
            'metode_bayar' => $metode,
            'total' => $total,
            'uang_diterima' => $total,
            'kembalian' => 0,
            'dana_dikonfirmasi' => true,
            'status' => $status,
        ]);
    }

    private function sebagai(Pengguna $pengguna): static
    {
        return $this->actingAs($pengguna, 'sanctum');
    }

    /** 2 × 100.000 + 1 × 50.000 + 3 × 2.000 = Rp256.000 */
    private function tutup(array $ubah = []): TestResponse
    {
        return $this->postJson('/api/tutup-kas', array_merge([
            'modal_awal' => 250000,
            'rincian_pecahan' => [
                ['pecahan' => 100000, 'jumlah' => 2],
                ['pecahan' => 50000, 'jumlah' => 1],
                ['pecahan' => 2000, 'jumlah' => 3],
                ['pecahan' => 500, 'jumlah' => 0],
            ],
            'catatan' => null,
        ], $ubah));
    }

    private function tutupKasLama(Pengguna $oleh, string $tanggal, float $modal = 250000): TutupKas
    {
        return TutupKas::forceCreate([
            'tanggal' => $tanggal,
            'id_pengguna' => $oleh->id_pengguna,
            'modal_awal' => $modal,
            'rincian_pecahan' => [100000 => 3],
            'kas_dihitung' => 300000,
            'penjualan_tunai' => 50000,
            'penjualan_qris' => 0,
            'penjualan_transfer' => 0,
            'kas_seharusnya' => $modal + 50000,
            'selisih' => 300000 - $modal - 50000,
            'catatan' => null,
            'created_at' => $tanggal.' 21:10:00',
        ]);
    }

    // ---- Layar hari ini ----

    public function test_hari_ini_menampilkan_penjualan_per_metode(): void
    {
        $this->transaksi('tunai', 4000);
        $this->transaksi('tunai', 2000);
        $this->transaksi('qris', 42000);
        $this->transaksi('transfer', 15000);
        $this->transaksi('tunai', 99000, status: 'dibatalkan');
        $this->transaksi('tunai', 77000, '2026-12-06 20:00');

        $this->sebagai($this->kasir)->getJson('/api/tutup-kas/hari-ini')
            ->assertOk()
            ->assertJsonPath('data.tanggal', '2026-12-07')
            ->assertJsonPath('data.penjualan.tunai', 6000)
            ->assertJsonPath('data.penjualan.qris', 42000)
            ->assertJsonPath('data.penjualan.transfer', 15000)
            ->assertJsonPath('data.penjualan.total', 63000)
            ->assertJsonPath('data.penjualan.jumlah_transaksi', 4)
            ->assertJsonPath('data.modal_awal_saran', 200000)
            ->assertJsonPath('data.pecahan', [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500])
            ->assertJsonPath('data.tutup_kas', null);
    }

    public function test_modal_awal_disarankan_dari_tutup_kas_terakhir(): void
    {
        $this->tutupKasLama($this->kasir, '2026-12-05', 300000);
        $this->tutupKasLama($this->kasir, '2026-12-06', 250000);

        $this->sebagai($this->kasir)->getJson('/api/tutup-kas/hari-ini')
            ->assertJsonPath('data.modal_awal_saran', 250000);
    }

    // ---- Simpan ----

    public function test_uang_pas_tersimpan_tanpa_catatan_dan_tanpa_notifikasi(): void
    {
        $this->transaksi('tunai', 6000);
        $this->transaksi('qris', 42000);

        $this->sebagai($this->kasir)->tutup(['catatan' => 'tidak dipakai'])
            ->assertCreated()
            ->assertJsonPath('message', 'Tutup kas tersimpan. Uang di laci pas.')
            ->assertJsonPath('data.kas_dihitung', 256000)
            ->assertJsonPath('data.kas_seharusnya', 256000)
            ->assertJsonPath('data.selisih', 0)
            ->assertJsonPath('data.kas_bersih', 6000)
            ->assertJsonPath('data.omzet', 48000)
            ->assertJsonPath('data.catatan', null)
            ->assertJsonPath('data.jumlah_transaksi', 2)
            ->assertJsonPath('data.ditutup_oleh.nama', 'Dimas Prasetyo')
            // Pecahan kosong tidak disimpan.
            ->assertJsonCount(3, 'data.rincian_pecahan')
            ->assertJsonPath('data.rincian_pecahan.2', ['pecahan' => 2000, 'jumlah' => 3, 'subtotal' => 6000]);

        $this->assertDatabaseCount('tutup_kas', 1);
        $this->assertSame(0, Notifikasi::count());
    }

    public function test_selisih_tanpa_catatan_ditolak(): void
    {
        $this->sebagai($this->kasir)->tutup()
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catatan' => 'Ada selisih Rp6.000. Tulis penyebabnya.']);

        $this->assertDatabaseCount('tutup_kas', 0);
    }

    public function test_uang_belum_dihitung_ditolak(): void
    {
        $this->sebagai($this->kasir)->tutup(['rincian_pecahan' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rincian_pecahan' => 'Hitung dulu uang di laci per pecahan.']);
    }

    public function test_laci_kosong_boleh_ditutup_kalau_memang_seharusnya_nol(): void
    {
        $this->transaksi('qris', 42000);

        $this->sebagai($this->kasir)->tutup(['modal_awal' => 0, 'rincian_pecahan' => []])
            ->assertCreated()
            ->assertJsonPath('data.selisih', 0)
            ->assertJsonPath('data.omzet', 42000);
    }

    public function test_selisih_dari_kasir_dikirim_ke_pemilik(): void
    {
        $this->sebagai($this->kasir)->tutup(['catatan' => '  Pembeli tidak mau kembalian '])
            ->assertCreated()
            ->assertJsonPath('message', 'Tutup kas tersimpan dengan selisih lebih Rp6.000.')
            ->assertJsonPath('data.selisih', 6000)
            ->assertJsonPath('data.catatan', 'Pembeli tidak mau kembalian');

        $notif = Notifikasi::sole();
        $this->assertSame($this->pemilik->id_pengguna, $notif->id_pengguna);
        $this->assertSame('tutup_kas', $notif->tipe);
        $this->assertSame('Selisih kas lebih Rp6.000', $notif->judul);
        $this->assertSame('Dimas menutup kas: fisik Rp256.000, seharusnya Rp250.000. Catatan: Pembeli tidak mau kembalian', $notif->pesan);
    }

    public function test_kas_kurang_ditulis_kurang(): void
    {
        $this->transaksi('tunai', 8000);

        $this->sebagai($this->kasir)->tutup(['catatan' => 'Uang Rp2.000 terselip'])
            ->assertJsonPath('data.selisih', -2000)
            ->assertJsonPath('message', 'Tutup kas tersimpan dengan selisih kurang Rp2.000.');

        $this->assertSame('Selisih kas kurang Rp2.000', Notifikasi::sole()->judul);
    }

    public function test_pemilik_yang_menutup_tidak_diberi_notifikasi_sendiri(): void
    {
        $this->sebagai($this->pemilik)->tutup(['catatan' => 'Dicek besok'])->assertCreated();

        $this->assertSame(0, Notifikasi::count());
    }

    public function test_hitung_ulang_menimpa_tutup_kas_hari_ini(): void
    {
        $this->sebagai($this->kasir)->tutup(['catatan' => 'Belum ketemu'])->assertCreated();

        // Dihitung ulang oleh pemilik, ternyata ada transaksi tunai Rp6.000 yang baru dicatat.
        $this->transaksi('tunai', 6000);
        $this->sebagai($this->pemilik)->tutup(['catatan' => 'Belum ketemu'])
            ->assertOk()
            ->assertJsonPath('message', 'Tutup kas diperbarui. Uang di laci pas.')
            ->assertJsonPath('data.selisih', 0)
            ->assertJsonPath('data.catatan', null)
            ->assertJsonPath('data.ditutup_oleh.nama', 'Fathin Abrar');

        $this->assertDatabaseCount('tutup_kas', 1);

        $this->getJson('/api/tutup-kas/hari-ini')
            ->assertJsonPath('data.tutup_kas.kas_dihitung', 256000)
            ->assertJsonPath('data.tutup_kas.jumlah_transaksi', 1)
            ->assertJsonPath('data.modal_awal_saran', 250000);
    }

    public function test_input_tidak_valid(): void
    {
        $this->sebagai($this->kasir);

        $this->tutup(['modal_awal' => -1])->assertJsonValidationErrors(['modal_awal' => 'Modal awal tidak boleh minus.']);
        $this->tutup(['modal_awal' => ''])->assertJsonValidationErrors(['modal_awal' => 'Isi modal awal (boleh 0).']);
        $this->tutup(['rincian_pecahan' => [['pecahan' => 75000, 'jumlah' => 1]]])
            ->assertJsonValidationErrors(['rincian_pecahan.0.pecahan' => 'Pecahan tidak dikenal.']);
        $this->tutup(['rincian_pecahan' => [['pecahan' => 2000, 'jumlah' => 1], ['pecahan' => 2000, 'jumlah' => 2]]])
            ->assertJsonValidationErrors('rincian_pecahan.1.pecahan');
        $this->tutup(['rincian_pecahan' => [['pecahan' => 2000, 'jumlah' => -1]]])
            ->assertJsonValidationErrors('rincian_pecahan.0.jumlah');
        $this->tutup(['catatan' => str_repeat('a', 121)])
            ->assertJsonValidationErrors(['catatan' => 'Catatan maksimal 120 karakter.']);
    }

    public function test_harus_login(): void
    {
        $this->getJson('/api/tutup-kas/hari-ini')->assertUnauthorized();
        $this->postJson('/api/tutup-kas', [])->assertUnauthorized();
        $this->getJson('/api/tutup-kas')->assertUnauthorized();
    }

    // ---- Riwayat ----

    public function test_riwayat_tujuh_hari_sebelum_hari_ini(): void
    {
        $kasirLain = Pengguna::factory()->kasir()->create();
        $this->tutupKasLama($this->kasir, '2026-11-29'); // lebih dari 7 hari
        $this->tutupKasLama($this->kasir, '2026-11-30');
        $this->tutupKasLama($kasirLain, '2026-12-05');
        $this->tutupKasLama($this->kasir, '2026-12-06');
        $this->tutupKasLama($this->kasir, '2026-12-07'); // hari ini ada di /hari-ini
        $this->transaksi('tunai', 50000, '2026-12-06 09:00');

        $this->sebagai($this->pemilik)->getJson('/api/tutup-kas')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.tanggal', '2026-12-06')
            ->assertJsonPath('data.0.jumlah_transaksi', 1)
            ->assertJsonPath('data.0.selisih', 0)
            ->assertJsonPath('data.2.tanggal', '2026-11-30');

        $this->sebagai($this->kasir)->getJson('/api/tutup-kas')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.ditutup_oleh.nama', 'Dimas Prasetyo');

        $this->sebagai($this->pemilik)->getJson('/api/tutup-kas?hari=31')->assertJsonCount(4, 'data');
        $this->getJson('/api/tutup-kas?hari=40')->assertJsonValidationErrors('hari');
    }
}
