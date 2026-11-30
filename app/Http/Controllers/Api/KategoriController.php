<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class KategoriController extends Controller
{
    #[OA\Get(
        path: '/api/kategori',
        operationId: 'daftarKategori',
        summary: 'Daftar kategori beserta jumlah produknya',
        description: 'Untuk chip filter di layar kasir, mis. "Semua 18", "Sembako 6".',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        responses: [
            new OA\Response(response: 200, description: 'Daftar kategori', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'id_kategori', type: 'integer', example: 1),
                    new OA\Property(property: 'nama_kategori', type: 'string', example: 'Sembako'),
                    new OA\Property(property: 'ikon', type: 'string', example: 'rice_bowl', nullable: true),
                    new OA\Property(property: 'warna_penanda', type: 'string', example: '#F59E0B', nullable: true),
                    new OA\Property(property: 'jumlah_produk', type: 'integer', example: 7),
                ])),
                new OA\Property(property: 'total_produk', type: 'integer', example: 42, description: 'Angka untuk chip "Semua"'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(): JsonResponse
    {
        $kategori = Kategori::withCount('produk')->orderBy('id_kategori')->get()
            ->map(fn (Kategori $k) => [
                'id_kategori' => $k->id_kategori,
                'nama_kategori' => $k->nama_kategori,
                'ikon' => $k->ikon,
                'warna_penanda' => $k->warna_penanda,
                'jumlah_produk' => $k->produk_count,
            ]);

        return response()->json([
            'data' => $kategori,
            'total_produk' => Produk::count(),
        ]);
    }
}
