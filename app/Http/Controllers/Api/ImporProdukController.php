<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImporProdukService;
use App\Services\NotifikasiService;
use App\Services\TemplateImporService;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImporProdukController extends Controller
{
    #[OA\Post(
        path: '/api/produk/impor',
        operationId: 'imporProduk',
        summary: 'Impor banyak produk dari Excel/CSV (pemilik)',
        description: <<<'TXT'
            Unggah berkas dengan baris judul di baris pertama. Kolom wajib: nama (atau nama_produk/produk), kategori, harga_beli, harga_jual, stok, satuan. Kolom opsional: barcode, stok_minimum, tgl_kedaluwarsa.
            Kategori dan satuan dicocokkan dengan nama yang sudah ada (tidak peka huruf besar/kecil). Baris yang gagal dilewati, baris lain tetap disimpan; alasan gagal per baris ada di baris_gagal.
            Unduh contoh berkas lewat GET /api/produk/impor/template.
            TXT,
        security: [['sanctum' => []]],
        tags: ['Impor Produk'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(required: ['file'], properties: [
                new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'xlsx, xls, csv, atau txt. Maks. 5 MB'),
            ]),
        )),
        responses: [
            new OA\Response(response: 200, description: 'Impor selesai (bisa sebagian gagal)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Impor selesai: 2 baris berhasil, 1 gagal.'),
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'berhasil', type: 'integer', example: 2),
                    new OA\Property(property: 'gagal', type: 'integer', example: 1),
                    new OA\Property(property: 'baris_gagal', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'baris', type: 'integer', example: 4, description: 'Nomor baris di berkas'),
                        new OA\Property(property: 'nama', type: 'string', example: 'Kopi Sachet'),
                        new OA\Property(property: 'alasan', type: 'string', example: 'Kategori “Minuman Dingin” tidak ditemukan'),
                    ])),
                    new OA\Property(property: 'produk_baru', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'nama_produk', type: 'string', example: 'Beras Pandan Wangi 5 kg'),
                        new OA\Property(property: 'harga_jual', type: 'number', example: 78000),
                        new OA\Property(property: 'harga_beli', type: 'number', example: 1000),
                        new OA\Property(property: 'dari_kemasan', type: 'boolean', example: false, description: 'true kalau harga_beli dihitung dari harga_beli_kemasan ÷ isi_kemasan'),
                    ])),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 422, description: 'Berkas tidak ada, terlalu besar, formatnya salah, atau kolom wajib tidak lengkap', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'File wajib diisi.'),
                new OA\Property(property: 'errors', type: 'object', example: ['file' => ['File wajib diisi.']]),
            ])),
        ],
    )]
    public function impor(Request $request, ImporProdukService $layanan): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);

        $hasil = $layanan->impor($request->file('file')->getRealPath());

        if ($hasil['gagal'] > 0) {
            $nama = $request->file('file')->getClientOriginalName();
            app(NotifikasiService::class)->kirim('impor', "Impor {$nama}: {$hasil['gagal']} baris gagal",
                "{$hasil['berhasil']} produk masuk katalog. Baris gagal: ".collect($hasil['baris_gagal'])->pluck('baris')->implode(', ').'.',
                'pemilik');
        }

        return response()->json([
            'message' => "Impor selesai: {$hasil['berhasil']} baris berhasil, {$hasil['gagal']} gagal.",
            'data' => $hasil,
        ]);
    }

    #[OA\Get(
        path: '/api/produk/impor/template',
        operationId: 'templateImporProduk',
        summary: 'Unduh template berkas impor produk (pemilik)',
        description: 'Berisi baris judul kolom dan contoh isian. Nama berkas: template_impor_produk.<format>.',
        security: [['sanctum' => []]],
        tags: ['Impor Produk'],
        parameters: [new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['xlsx', 'csv'], default: 'xlsx'))],
        responses: [
            new OA\Response(response: 200, description: 'Berkas template (diunduh)', content: [
                new OA\MediaType(mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'text/csv', schema: new OA\Schema(type: 'string', format: 'binary')),
            ]),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function template(Request $request, TemplateImporService $layanan): StreamedResponse
    {
        $format = $request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'xlsx';

        return response()->streamDownload(
            fn () => $layanan->tulis($format),
            "template_impor_produk.{$format}",
            ['Content-Type' => Format::MIME_BERKAS[$format]],
        );
    }
}
