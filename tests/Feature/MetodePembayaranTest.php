<?php

namespace Tests\Feature;

use App\Models\AkunQris;
use App\Models\Notifikasi;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Support\Qris;
use Database\Factories\AkunQrisFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/** Metode pembayaran & QRIS di Pengaturan. Jalankan: php artisan test --filter=MetodePembayaranTest */
class MetodePembayaranTest extends TestCase
{
    use RefreshDatabase;

    private PengaturanToko $toko;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->toko = PengaturanToko::factory()->create([
            'tunai_aktif' => true, 'transfer_aktif' => false, 'qris_aktif' => true,
        ]);
    }

    private function pemilik(): static
    {
        return $this->actingAs(Pengguna::factory()->pemilik()->create(), 'sanctum');
    }

    private function qris(array $atribut = []): AkunQris
    {
        return AkunQris::factory()->create(['id_pengaturan' => $this->toko->id_pengaturan] + $atribut);
    }

    private function saklar(bool $tunai, bool $transfer, bool $qris): array
    {
        return ['tunai_aktif' => $tunai, 'transfer_aktif' => $transfer, 'qris_aktif' => $qris];
    }

    /** Isi form "Pasang QRIS" yang dikirim aplikasi. */
    private function formQris(array $ubah = []): array
    {
        return array_merge([
            'gambar' => UploadedFile::fake()->image('qris.png', 400, 400),
            'payload_qr' => AkunQrisFactory::payloadQris('Toko Berkah Sari', 'Bandung', 'ID1024300158823'),
            'nama_qris' => 'QRIS BRI',
        ], $ubah);
    }

    // ---- Membaca isi QRIS ----

    public function test_payload_qris_statis_terbaca_lengkap(): void
    {
        $info = Qris::baca(AkunQrisFactory::payloadQris('Toko Berkah Sari', 'Bandung', 'ID1024300158823'));

        $this->assertSame(['nama_merchant' => 'TOKO BERKAH SARI', 'kota_merchant' => 'BANDUNG', 'nmid' => 'ID1024300158823'], $info);
    }

    public function test_payload_yang_bukan_qris_atau_rusak_ditolak(): void
    {
        $asli = AkunQrisFactory::payloadQris('Toko', 'Bandung', 'ID1024300158823');
        $dinamis = str_replace('010211', '010212', substr($asli, 0, -4));
        $dinamis .= Qris::crc16($dinamis);

        $kasus = [
            'https://contoh.com' => 'bukan QRIS',
            substr($asli, 0, -4).'0000' => 'checksum',
            $dinamis => 'dinamis',
        ];

        foreach ($kasus as $payload => $kataKunci) {
            try {
                Qris::baca($payload);
                $this->fail("Payload seharusnya ditolak ($kataKunci)");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($kataKunci, $e->getMessage());
            }
        }
    }

    // ---- Hak akses ----

    public function test_kasir_tidak_boleh_membuka_pengaturan_pembayaran(): void
    {
        $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum');

        $this->getJson('/api/toko/pembayaran')->assertForbidden();
        $this->putJson('/api/toko/pembayaran', $this->saklar(true, true, true))->assertForbidden();
        $this->postJson('/api/toko/qris', $this->formQris())->assertForbidden();
    }

    public function test_pemilik_melihat_saklar_dan_daftar_qris_yang_dipakai_paling_atas(): void
    {
        $cadangan = $this->qris(['nama_qris' => 'Cadangan']);
        $utama = $this->qris(['nama_qris' => 'Utama', 'dipakai_di_kasir' => true]);
        $this->qris(['nama_qris' => 'Lama'])->delete();

        $this->pemilik()->getJson('/api/toko/pembayaran')->assertOk()
            ->assertJsonPath('data.tunai_aktif', true)
            ->assertJsonPath('data.transfer_aktif', false)
            ->assertJsonPath('data.qris_siap', true)
            ->assertJsonCount(2, 'data.akun_qris')
            ->assertJsonPath('data.akun_qris.0.id_qris', $utama->id_qris)
            ->assertJsonPath('data.akun_qris.1.id_qris', $cadangan->id_qris);
    }

    // ---- Saklar metode ----

    public function test_saklar_disimpan_dan_kasir_mendapat_notifikasi(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();

        $this->pemilik()->putJson('/api/toko/pembayaran', $this->saklar(true, true, false))->assertOk()
            ->assertJsonPath('data.transfer_aktif', true)
            ->assertJsonPath('data.qris_aktif', false);

        $this->assertFalse($this->toko->fresh()->qris_aktif);
        $notif = Notifikasi::where('id_pengguna', $kasir->id_pengguna)->sole();
        $this->assertSame('pembayaran', $notif->tipe);
        $this->assertSame('Kasir sekarang bisa menerima Tunai dan Transfer.', $notif->pesan);
    }

    public function test_menyimpan_tanpa_perubahan_tidak_mengirim_notifikasi(): void
    {
        Pengguna::factory()->kasir()->create();

        $this->pemilik()->putJson('/api/toko/pembayaran', $this->saklar(true, false, true))->assertOk();

        $this->assertSame(0, Notifikasi::count());
    }

    public function test_semua_metode_tidak_boleh_mati(): void
    {
        $this->pemilik()->putJson('/api/toko/pembayaran', $this->saklar(false, false, false))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Minimal satu metode pembayaran harus tetap aktif.');

        $this->assertTrue($this->toko->fresh()->tunai_aktif);
    }

    public function test_qris_tanpa_akun_terpasang_tidak_dihitung_sebagai_metode_aktif(): void
    {
        $this->pemilik()->putJson('/api/toko/pembayaran', $this->saklar(false, false, true))
            ->assertUnprocessable()->assertJsonValidationErrors('metode');

        $this->qris(['dipakai_di_kasir' => true]);
        $this->putJson('/api/toko/pembayaran', $this->saklar(false, false, true))->assertOk();
    }

    public function test_kasir_mengikuti_saklar_di_layar_bayar(): void
    {
        $this->qris(['dipakai_di_kasir' => true]);
        $this->pemilik()->putJson('/api/toko/pembayaran', $this->saklar(false, true, true))->assertOk();

        $this->actingAs(Pengguna::factory()->kasir()->create(), 'sanctum')
            ->getJson('/api/pembayaran/metode')->assertOk()
            ->assertJsonPath('data.tunai.aktif', false)
            ->assertJsonPath('data.transfer.aktif', true)
            ->assertJsonPath('data.qris.aktif', true);
    }

    // ---- Pasang QRIS ----

    public function test_qris_pertama_langsung_dipakai_di_kasir(): void
    {
        $this->pemilik()->post('/api/toko/qris', $this->formQris(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('message', 'QRIS BRI terpasang dan dipakai di kasir.')
            ->assertJsonPath('data.akun_qris.0.nmid', 'ID1024300158823')
            ->assertJsonPath('data.akun_qris.0.nama_merchant', 'TOKO BERKAH SARI')
            ->assertJsonPath('data.akun_qris.0.dipakai_di_kasir', true);

        $qris = AkunQris::sole();
        Storage::disk('public')->assertExists($qris->getRawOriginal('gambar_url'));
        $this->assertStringEndsWith('/storage/'.$qris->getRawOriginal('gambar_url'), $qris->gambar_url);
    }

    public function test_qris_kedua_tidak_menggeser_yang_aktif_kecuali_diminta(): void
    {
        $utama = $this->qris(['dipakai_di_kasir' => true]);

        $this->pemilik()->post('/api/toko/qris', $this->formQris(), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('message', 'QRIS BRI terpasang.');
        $this->assertTrue($utama->fresh()->dipakai_di_kasir);

        $this->post('/api/toko/qris', $this->formQris([
            'nama_qris' => 'QRIS GoPay',
            'payload_qr' => AkunQrisFactory::payloadQris('Toko', 'Bandung', 'ID2021187730041'),
            'dipakai_di_kasir' => '1',
        ]), ['Accept' => 'application/json'])->assertCreated();

        $this->assertFalse($utama->fresh()->dipakai_di_kasir);
        $this->assertSame(1, AkunQris::where('dipakai_di_kasir', true)->count());
    }

    public function test_pasang_qris_ditolak_kalau_kode_bukan_qris_atau_nama_sudah_dipakai(): void
    {
        $this->qris(['nama_qris' => 'QRIS BRI']);

        $this->pemilik()->post('/api/toko/qris', $this->formQris(['payload_qr' => 'https://contoh.com']), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payload_qr' => 'Kode QR ini bukan QRIS.', 'nama_qris']);

        $this->assertSame(1, AkunQris::count());
    }

    public function test_qris_yang_sama_tidak_bisa_dipasang_dua_kali(): void
    {
        $this->qris(['nama_qris' => 'QRIS Lama', 'nmid' => 'ID1024300158823']);

        $this->pemilik()->post('/api/toko/qris', $this->formQris(), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'QRIS ini sudah terpasang dengan nama QRIS Lama.');
    }

    public function test_qris_yang_pernah_dicopot_bisa_dipasang_lagi(): void
    {
        $lama = $this->qris(['nama_qris' => 'QRIS Lama', 'nmid' => 'ID1024300158823']);
        $lama->delete();

        $this->pemilik()->post('/api/toko/qris', $this->formQris(), ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(1, AkunQris::count());
        $this->assertSame('QRIS BRI', $lama->fresh()->nama_qris);
        $this->assertFalse($lama->fresh()->trashed());
    }

    // ---- Pilih & copot QRIS ----

    public function test_memilih_qris_untuk_kasir_melepas_yang_lama_dan_mengabari_kasir(): void
    {
        $kasir = Pengguna::factory()->kasir()->create();
        $utama = $this->qris(['dipakai_di_kasir' => true]);
        $cadangan = $this->qris(['nama_qris' => 'QRIS GoPay']);

        $this->pemilik()->patchJson("/api/toko/qris/{$cadangan->id_qris}/pakai")->assertOk()
            ->assertJsonPath('data.akun_qris.0.id_qris', $cadangan->id_qris);

        $this->assertFalse($utama->fresh()->dipakai_di_kasir);
        $this->assertTrue($cadangan->fresh()->dipakai_di_kasir);
        $this->assertStringContainsString('QRIS GoPay', Notifikasi::where('id_pengguna', $kasir->id_pengguna)->sole()->pesan);
    }

    public function test_copot_qris_memakai_soft_delete(): void
    {
        $utama = $this->qris(['dipakai_di_kasir' => true]);

        $this->pemilik()->deleteJson("/api/toko/qris/{$utama->id_qris}")->assertOk()
            ->assertJsonPath('data.qris_siap', false)
            ->assertJsonCount(0, 'data.akun_qris');

        $this->assertSoftDeleted($utama);
        $this->deleteJson("/api/toko/qris/{$utama->id_qris}")->assertNotFound();
    }

    public function test_qris_satu_satunya_metode_aktif_tidak_bisa_dicopot(): void
    {
        $this->toko->update($this->saklar(false, false, true));
        $utama = $this->qris(['dipakai_di_kasir' => true]);
        $cadangan = $this->qris(['nama_qris' => 'Cadangan']);

        $this->pemilik()->deleteJson("/api/toko/qris/{$utama->id_qris}")
            ->assertUnprocessable()->assertJsonValidationErrors('metode');

        // QRIS yang tidak sedang dipakai tetap boleh dicopot.
        $this->deleteJson("/api/toko/qris/{$cadangan->id_qris}")->assertOk();
    }
}
