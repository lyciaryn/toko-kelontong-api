<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StokMasukRequest;
use App\Http\Resources\ProdukResource;
use App\Http\Resources\StokMasukResource;
use App\Models\Produk;
use App\Models\StokMasuk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

/**
 * Isi stok produk (UC-14). Setiap pengisian dicatat di tabel stok_masuk,
 * lalu stok produk ditambah di transaksi database yang sama.
 */
class StokMasukController extends Controller
{
    #[OA\Get(
        path: '/api/produk/{id_produk}/stok-masuk',
        operationId: 'riwayatStokMasuk',
        summary: 'Riwayat isi stok satu produk (pemilik)',
        description: 'Terbaru di atas. Dipakai di form produk ("Riwayat isi stok") dan untuk mengisi awal form isi stok dengan kemasan, isi, harga, dan tempat beli terakhir.',
        security: [['sanctum' => []]],
        tags: ['Stok Masuk'],
        parameters: [
            new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10, maximum: 50)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat isi stok (berhalaman)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/StokMasuk')),
                new OA\Property(property: 'links', type: 'object'),
                new OA\Property(property: 'meta', type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function index(Request $request, Produk $produk): AnonymousResourceCollection
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $riwayat = $produk->stokMasuk()
            ->with(['satuanKemasan', 'pengguna:id_pengguna,nama'])
            ->orderByDesc('waktu')
            ->orderByDesc('id_stok_masuk')
            ->paginate($data['per_page'] ?? 10)
            ->withQueryString();

        return StokMasukResource::collection($riwayat);
    }

    #[OA\Post(
        path: '/api/produk/{id_produk}/stok-masuk',
        operationId: 'isiStok',
        summary: 'Isi stok produk (pemilik)',
        description: 'cara=satuan: kirim qty_masuk. cara=kemasan: kirim id_satuan_kemasan, jumlah_kemasan, isi_per_kemasan, dan boleh harga_per_kemasan; qty_masuk dihitung jumlah × isi dan harga beli per satuan = harga kemasan ÷ isi (dibulatkan ke rupiah). Kalau perbarui_harga_beli true dan hasilnya berbeda, harga beli produk ikut diganti. Tanpa harga kemasan, harga beli satuan dicatat sama dengan harga beli produk saat ini.',
        security: [['sanctum' => []]],
        tags: ['Stok Masuk'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1)],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/StokMasukInput')),
        responses: [
            new OA\Response(response: 201, description: 'Stok bertambah', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Stok Air Mineral 600 ml bertambah 48 pcs.'),
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'stok_masuk', ref: '#/components/schemas/StokMasuk'),
                    new OA\Property(property: 'produk', ref: '#/components/schemas/Produk'),
                    new OA\Property(property: 'harga_beli_diperbarui', type: 'boolean', example: true),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(response: 422, description: 'Input tidak valid', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Satuan Pcs tidak boleh desimal.'),
                new OA\Property(property: 'errors', type: 'object', example: ['isi_per_kemasan' => ['Satuan Pcs tidak boleh desimal.']]),
            ])),
        ],
    )]
    public function store(StokMasukRequest $request, Produk $produk): JsonResponse
    {
        $data = $request->validated();
        $perKemasan = $data['cara'] === 'kemasan';
        $qty = $request->jumlahMasuk();

        [$stokMasuk, $hargaBerubah] = DB::transaction(function () use ($request, $produk, $data, $perKemasan, $qty) {
            // Kunci baris produk supaya tidak bentrok dengan checkout kasir di waktu yang sama.
            $produk = Produk::whereKey($produk->id_produk)->lockForUpdate()->first();

            $hargaKemasan = $perKemasan ? ($data['harga_per_kemasan'] ?? null) : null;
            $hargaSatuan = $hargaKemasan !== null
                ? round($hargaKemasan / $data['isi_per_kemasan'])
                : (float) $produk->harga_beli;

            $stokMasuk = StokMasuk::create([
                'id_produk' => $produk->id_produk,
                'id_pengguna' => $request->user()->id_pengguna,
                'id_satuan_kemasan' => $perKemasan ? $data['id_satuan_kemasan'] : null,
                'jumlah_kemasan' => $perKemasan ? $data['jumlah_kemasan'] : null,
                'isi_per_kemasan' => $perKemasan ? $data['isi_per_kemasan'] : null,
                'harga_per_kemasan' => $hargaKemasan,
                'qty_masuk' => $qty,
                'harga_beli_satuan' => $hargaSatuan,
                'nama_supplier' => filled($data['nama_supplier'] ?? null) ? trim($data['nama_supplier']) : null,
                'waktu' => now(),
            ]);

            $produk->stok = (float) $produk->stok + $qty;
            $hargaBerubah = $hargaKemasan !== null
                && ($data['perbarui_harga_beli'] ?? false)
                && $hargaSatuan != (float) $produk->harga_beli;
            if ($hargaBerubah) {
                $produk->harga_beli = $hargaSatuan;
            }
            $produk->save();

            return [$stokMasuk, $hargaBerubah];
        });

        $produk->refresh()->load(['satuan', 'kategori']);
        $stokMasuk->load(['satuanKemasan', 'pengguna:id_pengguna,nama']);

        return response()->json([
            'message' => "Stok {$produk->nama_produk} bertambah {$this->angka($qty)} {$produk->satuan->singkatan}.",
            'data' => [
                'stok_masuk' => (new StokMasukResource($stokMasuk))->resolve($request),
                'produk' => (new ProdukResource($produk))->resolve($request),
                'harga_beli_diperbarui' => $hargaBerubah,
            ],
        ], 201);
    }

    /** 48 → "48", 2.5 → "2,5". */
    private function angka(float $nilai): string
    {
        return rtrim(rtrim(number_format($nilai, 2, ',', '.'), '0'), ',');
    }
}
