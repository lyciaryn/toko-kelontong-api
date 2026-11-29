<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TambahKeranjangRequest;
use App\Services\KeranjangService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class KeranjangController extends Controller
{
    public function __construct(private KeranjangService $keranjang)
    {
    }

    #[OA\Post(
        path: '/api/keranjang',
        operationId: 'tambahKeKeranjang',
        summary: 'Tambah produk ke keranjang kasir',
        description: 'Cari produk lewat id_produk atau barcode (hasil scan). Kalau produk sudah ada di keranjang, qty-nya dijumlahkan. Qty desimal hanya boleh untuk satuan yang boleh_desimal (mis. kg, liter), dan total qty di keranjang tidak boleh melebihi stok.',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['qty'],
                properties: [
                    new OA\Property(property: 'id_produk', type: 'integer', example: 8, description: 'Wajib jika barcode kosong'),
                    new OA\Property(property: 'barcode', type: 'string', example: null, nullable: true, description: 'Wajib jika id_produk kosong'),
                    new OA\Property(property: 'qty', type: 'number', format: 'float', example: 2, minimum: 0, exclusiveMinimum: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Produk ditambahkan, isi keranjang terbaru dikembalikan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Mie Instan Goreng ditambahkan ke keranjang.'),
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [
                                new OA\Property(property: 'id_produk', type: 'integer', example: 8),
                                new OA\Property(property: 'nama_produk', type: 'string', example: 'Mie Instan Goreng'),
                                new OA\Property(property: 'barcode', type: 'string', example: '8991234567890', nullable: true),
                                new OA\Property(property: 'satuan', type: 'string', example: 'bks'),
                                new OA\Property(property: 'harga_jual', type: 'number', example: 3500),
                                new OA\Property(property: 'qty', type: 'number', example: 2),
                                new OA\Property(property: 'subtotal', type: 'number', example: 7000),
                                new OA\Property(property: 'stok_tersedia', type: 'number', example: 46),
                            ])),
                            new OA\Property(property: 'jumlah_item', type: 'integer', example: 1),
                            new OA\Property(property: 'total', type: 'number', example: 7000),
                        ]),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Belum login / token tidak valid'),
            new OA\Response(
                response: 422,
                description: 'Produk tidak ditemukan, qty tidak valid, atau stok tidak cukup',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Stok Gula Pasir tidak cukup. Tersedia 3 kg, di keranjang sudah 2.'),
                        new OA\Property(property: 'errors', type: 'object', example: ['qty' => ['Stok Gula Pasir tidak cukup. Tersedia 3 kg, di keranjang sudah 2.']]),
                    ],
                ),
            ),
        ],
    )]
    public function tambah(TambahKeranjangRequest $request): JsonResponse
    {
        $produk = $request->produk();
        $keranjang = $this->keranjang->tambah($request->user(), $produk, (float) $request->input('qty'));

        return response()->json([
            'message' => "{$produk->nama_produk} ditambahkan ke keranjang.",
            'data' => $keranjang,
        ]);
    }
}
