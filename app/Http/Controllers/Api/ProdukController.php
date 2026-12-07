<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProdukRequest;
use App\Http\Resources\ProdukResource;
use App\Models\Produk;
use App\Services\KeranjangService;
use App\Services\NotifikasiService;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class ProdukController extends Controller
{
    public function __construct(private KeranjangService $keranjang) {}

    #[OA\Get(
        path: '/api/produk',
        operationId: 'daftarProduk',
        summary: 'Daftar produk untuk grid kasir (cari & filter)',
        description: 'q mencari nama produk atau barcode. Setiap produk menyertakan qty_di_keranjang dan tersedia (stok dikurangi isi keranjang kasir ini) untuk badge dan label "Tersedia N" di kartu. Hasil kosong = data [] (tampilkan "Tidak ada …").',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Nama produk atau barcode', schema: new OA\Schema(type: 'string'), example: 'gula'),
            new OA\Parameter(name: 'id_kategori', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20, maximum: 100)),
            new OA\Parameter(name: 'urut', in: 'query', required: false, description: 'nama (A-Z) atau terbaru', schema: new OA\Schema(type: 'string', enum: ['nama', 'terbaru'], default: 'nama')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Daftar produk (berhalaman)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Produk')),
                new OA\Property(property: 'links', type: 'object'),
                new OA\Property(property: 'meta', type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'id_kategori' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'urut' => ['nullable', 'in:nama,terbaru'],
        ]);

        $q = trim($data['q'] ?? '');

        $produk = Produk::with(['satuan', 'kategori'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('nama_produk', 'like', "%{$q}%")
                ->orWhere('barcode', 'like', "{$q}%")))
            ->when($data['id_kategori'] ?? null, fn ($query, $id) => $query->where('id_kategori', $id))
            ->when(
                ($data['urut'] ?? null) === 'terbaru',
                fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id_produk'),
                fn ($query) => $query->orderBy('nama_produk'),
            )
            ->paginate($data['per_page'] ?? 20)
            ->withQueryString();

        $this->isiQtyKeranjang($request, $produk->getCollection());

        return ProdukResource::collection($produk);
    }

    #[OA\Get(
        path: '/api/produk/{id_produk}',
        operationId: 'detailProduk',
        summary: 'Detail satu produk',
        description: 'Untuk lembar detail produk (kasir membuka produk dari tab Produk lalu "Tambah ke keranjang"). harga_beli hanya muncul untuk pemilik.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1)],
        responses: [
            new OA\Response(response: 200, description: 'Detail produk', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Produk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function show(Request $request, Produk $produk): ProdukResource
    {
        $produk->load(['satuan', 'kategori']);
        $this->isiQtyKeranjang($request, collect([$produk]));

        return new ProdukResource($produk);
    }

    #[OA\Post(
        path: '/api/produk',
        operationId: 'tambahProduk',
        summary: 'Tambah produk (pemilik)',
        description: 'Foto diunggah terpisah lewat POST /api/produk/{id_produk}/foto.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ProdukInput')),
        responses: [
            new OA\Response(response: 201, description: 'Produk dibuat', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Produk berhasil ditambahkan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Produk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function store(ProdukRequest $request): JsonResponse
    {
        $produk = Produk::create($request->validated());

        return $this->respons($produk, 'Produk berhasil ditambahkan.')->setStatusCode(201);
    }

    #[OA\Put(
        path: '/api/produk/{id_produk}',
        operationId: 'ubahProduk',
        summary: 'Ubah produk (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ProdukInput')),
        responses: [
            new OA\Response(response: 200, description: 'Produk diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Produk berhasil diperbarui.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Produk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function update(ProdukRequest $request, Produk $produk): JsonResponse
    {
        $hargaLama = (float) $produk->harga_jual;
        $produk->update($request->validated());

        // Kasir diberi tahu supaya tidak kaget harga di layar kasir berubah.
        if ((float) $produk->harga_jual !== $hargaLama) {
            $satuan = $produk->satuan?->nama_satuan ?? 'satuan';
            app(NotifikasiService::class)->kirim('perubahan_harga',
                "Harga {$produk->nama_produk} ".((float) $produk->harga_jual > $hargaLama ? 'naik' : 'turun'),
                'Rp'.Format::rupiah($hargaLama).' → Rp'.Format::rupiah($produk->harga_jual)." per {$satuan}. Layar kasir sudah memakai harga baru.",
                'kasir', ['id_produk' => $produk->id_produk]);
        }

        return $this->respons($produk, 'Produk berhasil diperbarui.');
    }

    #[OA\Delete(
        path: '/api/produk/{id_produk}',
        operationId: 'hapusProduk',
        summary: 'Hapus produk (pemilik)',
        description: 'Produk disembunyikan (soft delete) sehingga riwayat transaksi tetap utuh. Barcode dibebaskan untuk dipakai produk lain.',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Produk dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Produk berhasil dihapus.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function destroy(Produk $produk): JsonResponse
    {
        $produk->update(['barcode' => null]);
        $produk->delete();

        return response()->json(['message' => 'Produk berhasil dihapus.']);
    }

    private function respons(Produk $produk, string $pesan): JsonResponse
    {
        return (new ProdukResource($produk->load(['satuan', 'kategori'])))
            ->additional(['message' => $pesan])
            ->response();
    }

    private function isiQtyKeranjang(Request $request, $produk): void
    {
        $isi = $this->keranjang->isi($request->user());
        $produk->each(fn (Produk $p) => $p->qty_di_keranjang = $isi[$p->id_produk] ?? 0);
    }
}
