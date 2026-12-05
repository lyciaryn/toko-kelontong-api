<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FotoProdukRequest;
use App\Http\Resources\ProdukResource;
use App\Models\Produk;
use App\Services\FotoProdukService;
use OpenApi\Attributes as OA;

class FotoProdukController extends Controller
{
    public function __construct(private FotoProdukService $foto) {}

    #[OA\Post(
        path: '/api/produk/{id_produk}/foto',
        operationId: 'unggahFotoProduk',
        summary: 'Unggah atau ganti foto produk (pemilik)',
        description: 'multipart/form-data dengan kolom foto (JPG atau PNG, maksimal 2 MB). Foto lama otomatis dihapus.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(required: ['foto'], properties: [
                new OA\Property(property: 'foto', type: 'string', format: 'binary'),
            ]),
        )),
        responses: [
            new OA\Response(response: 200, description: 'Foto tersimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Foto produk disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Produk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function store(FotoProdukRequest $request, Produk $produk): ProdukResource
    {
        $this->foto->simpan($produk, $request->file('foto'));

        return $this->respons($produk, 'Foto produk disimpan.');
    }

    #[OA\Delete(
        path: '/api/produk/{id_produk}/foto',
        operationId: 'hapusFotoProduk',
        summary: 'Hapus foto produk (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Foto dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Foto produk dihapus.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Produk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function destroy(Produk $produk): ProdukResource
    {
        $this->foto->hapus($produk);

        return $this->respons($produk, 'Foto produk dihapus.');
    }

    private function respons(Produk $produk, string $pesan): ProdukResource
    {
        return (new ProdukResource($produk->load(['satuan', 'kategori'])))->additional(['message' => $pesan]);
    }
}
