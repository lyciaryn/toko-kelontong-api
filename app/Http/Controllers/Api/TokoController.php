<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TokoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class TokoController extends Controller
{
    public function __construct(private TokoService $toko)
    {
    }

    #[OA\Get(
        path: '/api/toko/status',
        operationId: 'statusToko',
        summary: 'Status buka/tutup toko',
        description: 'Dipakai layar kasir untuk mengunci grid produk dan tombol bayar saat toko tutup. Dihitung dari jam operasional (zona Asia/Jakarta).',
        security: [['sanctum' => []]],
        tags: ['Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Status toko', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/StatusToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function status(): JsonResponse
    {
        return response()->json(['data' => $this->toko->status()]);
    }

    #[OA\Get(
        path: '/api/pembayaran/metode',
        operationId: 'metodeBayar',
        summary: 'Metode bayar yang aktif dan QRIS kasir',
        description: 'Metode yang mati tetap dikirim dengan aktif=false dan pesan untuk ditampilkan saat diketuk. Data QRIS dipakai untuk kartu QR di layar pembayaran.',
        security: [['sanctum' => []]],
        tags: ['Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Metode bayar', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/MetodeBayar'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function metodeBayar(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->toko->metodeBayar($request->user())]);
    }
}
