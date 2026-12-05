<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\KategoriRequest;
use App\Http\Resources\KategoriResource;
use App\Models\Kategori;
use App\Models\Produk;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Kategori')),
                new OA\Property(property: 'total_produk', type: 'integer', example: 42, description: 'Angka untuk chip "Semua"'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return KategoriResource::collection(Kategori::withCount('produk')->orderBy('id_kategori')->get())
            ->additional(['total_produk' => Produk::count()]);
    }

    #[OA\Post(
        path: '/api/kategori',
        operationId: 'tambahKategori',
        summary: 'Tambah kategori (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/KategoriInput')),
        responses: [
            new OA\Response(response: 201, description: 'Kategori dibuat', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kategori Frozen Food dibuat.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Kategori'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function store(KategoriRequest $request): JsonResponse
    {
        $kategori = Kategori::create($request->validated());

        return $this->respons($kategori, "Kategori {$kategori->nama_kategori} dibuat.")->setStatusCode(201);
    }

    #[OA\Put(
        path: '/api/kategori/{id_kategori}',
        operationId: 'ubahKategori',
        summary: 'Ubah kategori (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_kategori', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/KategoriInput')),
        responses: [
            new OA\Response(response: 200, description: 'Kategori diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kategori diperbarui.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Kategori'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function update(KategoriRequest $request, Kategori $kategori): JsonResponse
    {
        $kategori->update($request->validated());

        return $this->respons($kategori, 'Kategori diperbarui.');
    }

    #[OA\Delete(
        path: '/api/kategori/{id_kategori}',
        operationId: 'hapusKategori',
        summary: 'Hapus kategori (pemilik)',
        description: 'Ditolak dengan 409 jika kategori masih dipakai produk.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_kategori', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Kategori dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kategori dihapus.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(response: 409, description: 'Kategori masih dipakai produk', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Sembako masih dipakai 6 produk. Pindahkan produknya ke kategori lain dulu.'),
            ])),
        ],
    )]
    public function destroy(Kategori $kategori): JsonResponse
    {
        $dipakai = $kategori->produk()->count();

        if ($dipakai > 0) {
            return $this->konflik("{$kategori->nama_kategori} masih dipakai {$dipakai} produk. Pindahkan produknya ke kategori lain dulu.");
        }

        try {
            $kategori->delete();
        } catch (QueryException) {
            return $this->konflik("{$kategori->nama_kategori} masih tercatat pada riwayat produk yang sudah dihapus.");
        }

        return response()->json(['message' => 'Kategori dihapus.']);
    }

    private function respons(Kategori $kategori, string $pesan): JsonResponse
    {
        return (new KategoriResource($kategori))->additional(['message' => $pesan])->response();
    }

    private function konflik(string $pesan): JsonResponse
    {
        return response()->json(['message' => $pesan], 409);
    }
}
