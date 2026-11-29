<?php

namespace Database\Seeders;

use App\Models\Kategori;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Satuan;
use App\Models\StokMasuk;
use Database\Factories\ProdukFactory;
use Illuminate\Database\Seeder;

/** Produk kelontong beserta riwayat stok masuk-nya. Stok produk = total stok masuk. */
class ProdukSeeder extends Seeder
{
    /** [nama produk, kategori, singkatan satuan, harga beli, punya tanggal kedaluwarsa] */
    private const KATALOG = [
        ['Beras Premium', 'Sembako', 'kg', 13000, false],
        ['Gula Pasir', 'Sembako', 'kg', 15500, true],
        ['Minyak Goreng Curah', 'Sembako', 'L', 16000, true],
        ['Minyak Goreng Kemasan 2 L', 'Sembako', 'pcs', 34000, true],
        ['Telur Ayam', 'Sembako', 'kg', 26000, true],
        ['Tepung Terigu', 'Sembako', 'kg', 11000, true],
        ['Garam Dapur 250 g', 'Sembako', 'bks', 3000, false],
        ['Mie Instan Goreng', 'Makanan Instan', 'bks', 2800, true],
        ['Mie Instan Kuah Ayam Bawang', 'Makanan Instan', 'bks', 2600, true],
        ['Mie Instan Kari', 'Makanan Instan', 'bks', 2700, true],
        ['Sarden Saus Tomat', 'Makanan Instan', 'klg', 9500, true],
        ['Bihun Jagung', 'Makanan Instan', 'bks', 4500, true],
        ['Air Mineral 600 ml', 'Minuman', 'btl', 2500, true],
        ['Teh Kotak 200 ml', 'Minuman', 'pcs', 3000, true],
        ['Kopi Hitam Sachet', 'Minuman', 'sct', 1200, true],
        ['Kopi Susu Sachet', 'Minuman', 'rcg', 13000, true],
        ['Susu Kental Manis', 'Minuman', 'klg', 11000, true],
        ['Minuman Bersoda 390 ml', 'Minuman', 'btl', 4500, true],
        ['Teh Celup isi 25', 'Minuman', 'dus', 5500, true],
        ['Keripik Kentang', 'Makanan Ringan', 'bks', 8000, true],
        ['Biskuit Kelapa', 'Makanan Ringan', 'bks', 5000, true],
        ['Wafer Cokelat', 'Makanan Ringan', 'bks', 1500, true],
        ['Kacang Kulit 100 g', 'Makanan Ringan', 'bks', 7000, true],
        ['Permen Mint', 'Makanan Ringan', 'bks', 4000, true],
        ['Kecap Manis 520 ml', 'Bumbu Dapur', 'btl', 18000, true],
        ['Saus Sambal 335 ml', 'Bumbu Dapur', 'btl', 9000, true],
        ['Penyedap Rasa', 'Bumbu Dapur', 'sct', 400, true],
        ['Merica Bubuk', 'Bumbu Dapur', 'sct', 900, true],
        ['Bawang Merah', 'Bumbu Dapur', 'kg', 30000, false],
        ['Bawang Putih', 'Bumbu Dapur', 'kg', 28000, false],
        ['Sabun Mandi Batang', 'Perlengkapan Mandi & Cuci', 'pcs', 3500, false],
        ['Sampo Sachet', 'Perlengkapan Mandi & Cuci', 'rcg', 9000, false],
        ['Pasta Gigi 120 g', 'Perlengkapan Mandi & Cuci', 'pcs', 9000, false],
        ['Deterjen Bubuk 800 g', 'Perlengkapan Mandi & Cuci', 'bks', 18000, false],
        ['Sabun Cuci Piring 780 ml', 'Perlengkapan Mandi & Cuci', 'bks', 12000, false],
        ['Gas LPG 3 kg', 'Kebutuhan Rumah', 'tbg', 18000, false],
        ['Baterai AA', 'Kebutuhan Rumah', 'pcs', 3000, false],
        ['Korek Api Gas', 'Kebutuhan Rumah', 'pcs', 2000, false],
        ['Tisu Wajah 250 lembar', 'Kebutuhan Rumah', 'bks', 9000, false],
        ['Obat Sakit Kepala', 'Obat & Kesehatan', 'pcs', 2500, true],
        ['Minyak Angin 15 ml', 'Obat & Kesehatan', 'btl', 8000, true],
        ['Plester Luka', 'Obat & Kesehatan', 'bks', 3000, true],
    ];

    public function run(): void
    {
        $kategori = Kategori::pluck('id_kategori', 'nama_kategori');
        $satuan = Satuan::all()->keyBy('singkatan');
        $idDus = $satuan['dus']->id_satuan;
        $idPemilik = Pengguna::where('peran', 'pemilik')->value('id_pengguna');

        $produkTipis = collect(array_keys(self::KATALOG))->random(6)->all();

        foreach (self::KATALOG as $indeks => [$nama, $namaKategori, $singkatan, $hargaBeli, $kedaluwarsa]) {
            $sat = $satuan[$singkatan];
            $stokMinimum = fake()->randomElement([5, 10, 15]);

            $produk = Produk::factory()->create([
                'id_kategori' => $kategori[$namaKategori],
                'id_satuan' => $sat->id_satuan,
                'nama_produk' => $nama,
                'barcode' => $sat->boleh_desimal ? null : fake()->unique()->ean13(),
                'foto_url' => 'https://placehold.co/300x300/png?text='.urlencode($nama),
                'harga_beli' => $hargaBeli,
                'harga_jual' => ProdukFactory::hargaJual($hargaBeli),
                'stok' => 0,
                'stok_minimum' => $stokMinimum,
                'tgl_kedaluwarsa' => $kedaluwarsa
                    ? now()->addDays(fake()->randomElement([7, 14, 21, 60, 120, 180, 365]))->toDateString()
                    : null,
            ]);

            // Beberapa produk sengaja stoknya tipis supaya ada notifikasi stok menipis.
            $kiriman = in_array($indeks, $produkTipis, true) ? 1 : fake()->numberBetween(1, 3);
            $total = 0;

            for ($k = 0; $k < $kiriman; $k++) {
                $waktu = $k === 0
                    ? now()->subDays(fake()->numberBetween(31, 45))
                    : now()->subDays(fake()->numberBetween(1, 29));
                $waktu->setTime(fake()->numberBetween(7, 17), fake()->randomElement([0, 15, 30, 45]));

                $data = [
                    'id_produk' => $produk->id_produk,
                    'id_pengguna' => $idPemilik,
                    'nama_supplier' => fake()->optional(0.8)->company(),
                    'waktu' => $waktu,
                ];

                if (in_array($indeks, $produkTipis, true)) {
                    $data += ['qty_masuk' => $stokMinimum + 2, 'harga_beli_satuan' => $hargaBeli];
                } elseif (! $sat->boleh_desimal && fake()->boolean(60)) {
                    // Beli per dus dari supplier.
                    $jumlahDus = fake()->numberBetween(1, 3);
                    $isi = fake()->randomElement([12, 20, 24, 40]);
                    $hargaDus = round($hargaBeli * $isi * 0.97, -2);
                    $data += [
                        'id_satuan_kemasan' => $idDus,
                        'jumlah_kemasan' => $jumlahDus,
                        'isi_per_kemasan' => $isi,
                        'harga_per_kemasan' => $hargaDus,
                        'qty_masuk' => $jumlahDus * $isi,
                        'harga_beli_satuan' => round($hargaDus / $isi, 2),
                    ];
                } else {
                    $data += [
                        'qty_masuk' => $sat->boleh_desimal ? fake()->numberBetween(20, 50) : fake()->numberBetween(20, 60),
                        'harga_beli_satuan' => $hargaBeli,
                    ];
                }

                StokMasuk::create($data);
                $total += $data['qty_masuk'];
            }

            $produk->update(['stok' => $total]);
        }
    }
}
