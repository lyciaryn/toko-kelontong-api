<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AturanTokoRequest;
use App\Models\PengaturanToko;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Dua aturan di layar Pengaturan (khusus pemilik):
 * - stok_minimum_default: isian awal "Stok minimum" di form produk baru dan impor Excel.
 * - batas_transaksi_besar: transaksi dengan total sebesar ini atau lebih mengirim notifikasi ke pemilik. 0 = tidak pernah.
 */
#[OA\Schema(
    schema: 'AturanToko',
    properties: [
        new OA\Property(property: 'stok_minimum_default', type: 'number', example: 5),
        new OA\Property(property: 'batas_transaksi_besar', type: 'number', example: 250000),
    ],
)]
class AturanTokoController extends Controller
{
    #[OA\Get(
        path: '/api/toko/aturan',
        operationId: 'lihatAturanToko',
        summary: 'Lihat stok minimum bawaan dan batas transaksi besar (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Aturan toko', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/AturanToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TokoBelumDiatur', response: 404),
        ],
    )]
    public function show(): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        return response()->json(['data' => $this->data($toko)]);
    }

    #[OA\Put(
        path: '/api/toko/aturan',
        operationId: 'ubahAturanToko',
        summary: 'Ubah stok minimum bawaan dan batas transaksi besar (pemilik)',
        description: 'Kirim keduanya sekaligus. Stok minimum bawaan hanya mengisi otomatis produk baru; produk lama tetap memakai stok minimumnya sendiri. Batas 0 berarti notifikasi transaksi besar tidak pernah dikirim.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AturanToko')),
        responses: [
            new OA\Response(response: 200, description: 'Disimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Aturan toko disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/AturanToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TokoBelumDiatur', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function update(AturanTokoRequest $request): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        $toko->fill($request->validated())->save();

        return response()->json(['message' => 'Aturan toko disimpan.', 'data' => $this->data($toko)]);
    }

    private function data(PengaturanToko $toko): array
    {
        return [
            'stok_minimum_default' => (float) $toko->stok_minimum_default,
            'batas_transaksi_besar' => (float) $toko->batas_transaksi_besar,
        ];
    }

    private function belumDiatur(): JsonResponse
    {
        return response()->json(['message' => 'Profil toko belum diatur. Simpan profil toko dulu.'], 404);
    }
}
