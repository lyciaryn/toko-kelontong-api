<?php

namespace Database\Seeders;

use App\Models\AkunQris;
use App\Models\JamOperasional;
use App\Models\Kategori;
use App\Models\PengaturanToko;
use App\Models\Satuan;
use Illuminate\Database\Seeder;

/** Pengaturan toko, jam operasional, akun QRIS, kategori, dan satuan. */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $toko = PengaturanToko::factory()->create();

        // 1 = Senin ... 7 = Minggu
        foreach (range(1, 7) as $hari) {
            JamOperasional::create([
                'id_pengaturan' => $toko->id_pengaturan,
                'hari' => $hari,
                'buka' => true,
                'jam_buka' => $hari === 7 ? '07:00' : '06:00',
                'jam_tutup' => $hari === 7 ? '20:00' : '21:30',
            ]);
        }

        AkunQris::factory()->dipakai()->create([
            'id_pengaturan' => $toko->id_pengaturan,
            'nama_qris' => 'QRIS Utama',
        ]);
        AkunQris::factory()->create([
            'id_pengaturan' => $toko->id_pengaturan,
            'nama_qris' => 'QRIS Cadangan',
            'terverifikasi' => false,
        ]);

        $kategori = [
            ['Sembako', 'rice_bowl', '#F59E0B'],
            ['Makanan Instan', 'ramen_dining', '#EF4444'],
            ['Minuman', 'local_drink', '#3B82F6'],
            ['Makanan Ringan', 'cookie', '#F97316'],
            ['Bumbu Dapur', 'soup_kitchen', '#84CC16'],
            ['Perlengkapan Mandi & Cuci', 'soap', '#06B6D4'],
            ['Kebutuhan Rumah', 'home', '#8B5CF6'],
            ['Obat & Kesehatan', 'medical_services', '#10B981'],
        ];
        foreach ($kategori as [$nama, $ikon, $warna]) {
            Kategori::create(['nama_kategori' => $nama, 'ikon' => $ikon, 'warna_penanda' => $warna]);
        }

        $satuan = [
            ['Pcs', 'pcs', false],
            ['Kilogram', 'kg', true],
            ['Liter', 'L', true],
            ['Bungkus', 'bks', false],
            ['Botol', 'btl', false],
            ['Sachet', 'sct', false],
            ['Renceng', 'rcg', false],
            ['Dus', 'dus', false],
            ['Kaleng', 'klg', false],
            ['Tabung', 'tbg', false],
        ];
        foreach ($satuan as [$nama, $singkatan, $desimal]) {
            Satuan::create(['nama_satuan' => $nama, 'singkatan' => $singkatan, 'boleh_desimal' => $desimal]);
        }
    }
}
