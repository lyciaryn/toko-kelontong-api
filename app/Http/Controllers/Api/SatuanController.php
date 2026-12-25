<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SatuanRequest;
use App\Http\Resources\SatuanResource;
use App\Models\Satuan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class SatuanController extends Controller
{
    #[OA\Get(
        path: '/api/satuan',
        operationId: 'daftarSatuan',
        summary: 'Daftar satuan beserta jumlah produknya',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        responses: [
            new OA\Response(response: 200, description: 'Daftar satuan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Satuan')),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return SatuanResource::collection(Satuan::withCount('produk')->orderBy('nama_satuan')->get());
    }

    #[OA\Post(
        path: '/api/satuan',
        operationId: 'tambahSatuan',
        summary: 'Tambah satuan (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SatuanInput')),
        responses: [
            new OA\Response(response: 201, description: 'Satuan dibuat', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Satuan Karung dibuat.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Satuan'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function store(SatuanRequest $request): JsonResponse
    {
        $satuan = Satuan::create($request->validated());

        return $this->respons($satuan, "Satuan {$satuan->nama_satuan} dibuat.")->setStatusCode(201);
    }

    #[OA\Put(
        path: '/api/satuan/{id_satuan}',
        operationId: 'ubahSatuan',
        summary: 'Ubah satuan (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_satuan', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SatuanInput')),
        responses: [
            new OA\Response(response: 200, description: 'Satuan diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Satuan diperbarui.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Satuan'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function update(SatuanRequest $request, Satuan $satuan): JsonResponse
    {
        $satuan->update($request->validated());

        return $this->respons($satuan, 'Satuan diperbarui.');
    }

    #[OA\Delete(
        path: '/api/satuan/{id_satuan}',
        operationId: 'hapusSatuan',
        summary: 'Hapus satuan (pemilik)',
        description: 'Ditolak dengan 409 jika satuan masih dipakai produk.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_satuan', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Satuan dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Satuan dihapus.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(response: 409, description: 'Satuan masih dipakai produk aktif atau tercatat pada produk yang sudah dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kilogram masih dipakai 5 produk. Pindahkan produknya ke satuan lain dulu.'),
            ])),
        ],
    )]
    public function destroy(Satuan $satuan): JsonResponse
    {
        $dipakai = $satuan->produk()->count();

        if ($dipakai > 0) {
            return response()->json([
                'message' => "{$satuan->nama_satuan} masih dipakai {$dipakai} produk. Pindahkan produknya ke satuan lain dulu.",
            ], 409);
        }

        if ($satuan->produk()->onlyTrashed()->exists()) {
            return response()->json([
                'message' => "{$satuan->nama_satuan} masih tercatat pada riwayat produk yang sudah dihapus.",
            ], 409);
        }

        $satuan->delete();

        return response()->json(['message' => 'Satuan dihapus.']);
    }

    private function respons(Satuan $satuan, string $pesan): JsonResponse
    {
        return (new SatuanResource($satuan))->additional(['message' => $pesan])->response();
    }
}
