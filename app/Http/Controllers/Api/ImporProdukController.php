<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class ImporProdukController extends Controller
{
    /** Nama kolom lain yang diterima, mis. dari warung.xlsx ("Product", "Harga Satuan"). */
    private const ALIAS = [
        'product' => 'nama_produk', 'nama' => 'nama_produk', 'produk' => 'nama_produk',
        'harga_satuan' => 'harga_beli', 'harga_jual_satuan' => 'harga_jual',
    ];

    public function impor(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);

        $baris = IOFactory::load($request->file('file')->getRealPath())
            ->getActiveSheet()->toArray(null, true, true, false);
        $header = array_map(function ($h) {
            $k = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $h)), '_');

            return self::ALIAS[$k] ?? $k;
        }, array_shift($baris) ?? []);

        $kategori = Kategori::pluck('id_kategori', 'nama_kategori')
            ->mapWithKeys(fn ($id, $nama) => [strtolower($nama) => $id])->all();
        $satuan = Satuan::all()->flatMap(fn ($s) => [
            strtolower($s->singkatan) => $s->id_satuan,
            strtolower($s->nama_satuan) => $s->id_satuan,
        ])->all();

        $berhasil = 0;
        $gagal = [];

        foreach ($baris as $i => $sel) {
            $nomor = $i + 2; // baris 1 = header
            $data = array_combine($header, array_pad(array_slice($sel, 0, count($header)), count($header), null))
                + array_fill_keys(['kategori', 'satuan', 'barcode', 'stok', 'stok_minimum', 'tgl_kedaluwarsa'], null);
            if (! array_filter($data, fn ($v) => $v !== null && $v !== '')) {
                continue; // baris kosong
            }
            if (is_numeric($data['tgl_kedaluwarsa'] ?? null)) {
                $data['tgl_kedaluwarsa'] = Date::excelToDateTimeObject($data['tgl_kedaluwarsa'])->format('Y-m-d');
            }

            $v = Validator::make($data, [
                'nama_produk' => ['required', 'string', 'max:100'],
                'kategori' => ['required', 'string'],
                'satuan' => ['required', 'string'],
                'harga_beli' => ['required', 'numeric', 'min:0'],
                'harga_jual' => ['required', 'numeric', 'min:0'],
                'stok' => ['nullable', 'numeric', 'min:0'],
                'stok_minimum' => ['nullable', 'numeric', 'min:0'],
                'barcode' => ['nullable', 'max:20'],
                'tgl_kedaluwarsa' => ['nullable', 'date'],
            ]);

            $idSatuan = $satuan[strtolower((string) ($data['satuan'] ?? ''))] ?? null;
            $alasan = $v->errors()->all();
            if (! $idSatuan && ! $v->errors()->has('satuan')) {
                $alasan[] = "Satuan '{$data['satuan']}' tidak dikenal.";
            }
            if ($alasan) {
                $gagal[] = ['baris' => $nomor, 'alasan' => implode(' ', $alasan)];

                continue;
            }

            $namaKategori = trim($data['kategori']);
            $idKategori = $kategori[strtolower($namaKategori)]
                ??= Kategori::create(['nama_kategori' => $namaKategori])->id_kategori;

            Produk::withTrashed()->updateOrCreate(['nama_produk' => $data['nama_produk']], [
                'id_kategori' => $idKategori,
                'id_satuan' => $idSatuan,
                'barcode' => $data['barcode'] ?: null,
                'harga_beli' => $data['harga_beli'],
                'harga_jual' => $data['harga_jual'],
                'stok' => $data['stok'] ?? 0,
                'stok_minimum' => $data['stok_minimum'] ?? 0,
                'tgl_kedaluwarsa' => $data['tgl_kedaluwarsa'] ?: null,
                'deleted_at' => null,
            ]);
            $berhasil++;
        }

        return response()->json([
            'message' => "Impor selesai: {$berhasil} baris berhasil, ".count($gagal).' gagal.',
            'data' => ['berhasil' => $berhasil, 'gagal' => count($gagal), 'baris_gagal' => $gagal],
        ]);
    }
}
