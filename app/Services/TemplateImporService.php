<?php

namespace App\Services;

use App\Models\Kategori;
use App\Models\PengaturanToko;
use App\Models\Satuan;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;

class TemplateImporService
{
    public function tulis(string $format): void
    {
        $kategori = Kategori::orderBy('id_kategori')->pluck('nama_kategori');
        $satuan = Satuan::orderBy('nama_satuan')->pluck('nama_satuan');

        $buku = new Spreadsheet;
        $produk = $buku->getActiveSheet()->setTitle('Produk');
        $this->isiProduk($produk, $kategori->all(), $satuan->all());

        if ($format === 'csv') {
            $penulis = new Csv($buku);
            $penulis->setUseBOM(true);
            $penulis->save('php://output');

            return;
        }

        $this->tambahLembar($buku, 'Panduan', [['kolom', 'status', 'aturan', 'contoh'], ...$this->panduan()], [14, 10, 70, 18]);
        $this->tambahLembar($buku, 'Kategori', [['kategori'], ...$kategori->map(fn ($n) => [$n])->all()], [24]);
        $this->tambahLembar($buku, 'Satuan', [['satuan'], ...$satuan->map(fn ($n) => [$n])->all()], [16]);
        $buku->setActiveSheetIndex(0);

        IOFactory::createWriter($buku, 'Xlsx')->save('php://output');
    }

    private function isiProduk(Worksheet $lembar, array $kategori, array $satuan): void
    {
        $cari = fn (array $daftar, string $nama) => collect($daftar)
            ->first(fn ($n) => strcasecmp($n, $nama) === 0) ?? ($daftar[0] ?? '');

        $baris = [
            ImporProdukService::KOLOM,
            ['Kopi Bubuk Robusta 165 g', $cari($kategori, 'Minuman'), 12000, 15500, 20, $cari($satuan, 'Bungkus'), '8993001000011', 6, null, null, today()->addMonths(6)->toDateString()],
            // Beli per dus: harga_beli kosong, dihitung dari 24.000 ÷ 24 = 1.000 per pcs.
            ['Air Mineral 240 ml', $cari($kategori, 'Minuman'), null, 1500, 48, $cari($satuan, 'Pcs'), null, 24, 24000, 24, null],
            ['Sikat Gigi Lembut', $cari($kategori, 'Perlengkapan Mandi & Cuci'), 4500, 7000, 24, $cari($satuan, 'Pcs'), null, 10, null, null, null],
        ];
        $lembar->fromArray($baris, null, 'A1', true);
        $lembar->setCellValueExplicit('G2', '8993001000011', DataType::TYPE_STRING);
        $this->aturLebar($lembar, [28, 24, 13, 13, 13, 13, 16, 13, 19, 13, 18]);
    }

    private function tambahLembar(Spreadsheet $buku, string $judul, array $baris, array $lebar): void
    {
        $lembar = $buku->createSheet()->setTitle($judul);
        $lembar->fromArray($baris);
        $this->aturLebar($lembar, $lebar);
    }

    private function aturLebar(Worksheet $lembar, array $lebar): void
    {
        foreach ($lebar as $i => $ukuran) {
            $lembar->getColumnDimension(chr(ord('A') + $i))->setWidth($ukuran);
        }
    }

    private function panduan(): array
    {
        $minimum = (float) (PengaturanToko::query()->value('stok_minimum_default') ?? 0);

        return [
            ['nama', 'Wajib', 'Nama produk. Tidak boleh sama dengan produk yang sudah ada.', 'Gula Pasir 1 kg'],
            ['kategori', 'Wajib', 'Harus sama persis dengan kategori yang sudah ada (lihat lembar Kategori).', 'Sembako'],
            ['harga_beli', 'Wajib', 'Harga beli per satuan. Angka saja, tanpa Rp atau titik. Boleh dikosongkan kalau harga_beli_kemasan dan isi_kemasan diisi.', '15500'],
            ['harga_jual', 'Wajib', 'Angka saja, tidak boleh lebih kecil dari harga_beli.', '17500'],
            ['stok', 'Wajib', 'Bilangan bulat, 0 atau lebih.', '24'],
            ['satuan', 'Wajib', 'Harus terdaftar di Pengaturan › Satuan (lihat lembar Satuan).', 'kg'],
            ['barcode', 'Opsional', '8 sampai 13 digit angka, tidak boleh dipakai produk lain.', '8992761100036'],
            ['stok_minimum', 'Opsional', "Batas alert stok menipis. Kosong = memakai stok minimum bawaan toko ({$minimum}).", '5'],
            ['harga_beli_kemasan', 'Opsional', 'Harga beli satu kemasan (dus, renteng, slop). Dipakai bila harga_beli kosong: harga_beli = harga_beli_kemasan ÷ isi_kemasan, dibulatkan.', '63000'],
            ['isi_kemasan', 'Opsional', 'Jumlah satuan dalam satu kemasan. Wajib diisi bila harga_beli_kemasan diisi.', '24'],
            ['tgl_kedaluwarsa', 'Opsional', 'Format TTTT-BB-HH atau HH/BB/TTTT, tidak boleh sudah lewat.', '2027-06-30'],
        ];
    }
}
