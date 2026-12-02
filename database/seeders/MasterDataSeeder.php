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
            ['Sembako', 'rice_bowl', '#CFDECA'],
            ['Makanan Instan', 'ramen_dining', '#D8DFE9'],
            ['Minuman', 'local_drink', '#EFF0A3'],
            ['Makanan Ringan', 'cookie', '#E3EBDF'],
            ['Bumbu Dapur', 'soup_kitchen', '#E7EBF2'],
            ['Perlengkapan Mandi & Cuci', 'soap', '#F5F6D0'],
            ['Kebutuhan Rumah', 'home', '#CFDECA'],
            ['Obat & Kesehatan', 'medical_services', '#D8DFE9'],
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
