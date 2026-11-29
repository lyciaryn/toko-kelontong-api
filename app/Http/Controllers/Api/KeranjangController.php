<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TambahKeranjangRequest;
use App\Models\Produk;
use App\Services\KeranjangService;
use App\Services\TokoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class KeranjangController extends Controller
{
    public function __construct(private KeranjangService $keranjang, private TokoService $toko)
    {
    }

    #[OA\Get(
        path: '/api/keranjang',
        operationId: 'lihatKeranjang',
        summary: 'Isi keranjang kasir saat ini',
        description: 'Dipakai untuk bar keranjang di layar kasir, layar Keranjang, dan total di layar Pembayaran. Harga selalu harga jual terkini.',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        responses: [
            new OA\Response(response: 200, description: 'Isi keranjang', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Keranjang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->keranjang->ringkasan($this->keranjang->isi($request->user()))]);
    }

    #[OA\Post(
        path: '/api/keranjang',
        operationId: 'tambahKeKeranjang',
        summary: 'Tambah produk ke keranjang (tombol +, kartu produk, atau scan barcode)',
        description: 'Cari produk lewat id_produk atau barcode (hasil scan / ketik manual, minimal 8 digit). Kalau produk sudah ada di keranjang, qty-nya dijumlahkan. Ditolak jika toko tutup (423), stok habis, atau total qty melebihi stok (422).',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['qty'],
            properties: [
                new OA\Property(property: 'id_produk', type: 'integer', example: 12, description: 'Wajib jika barcode kosong'),
                new OA\Property(property: 'barcode', type: 'string', example: null, nullable: true, description: 'Wajib jika id_produk kosong. 8–20 digit.'),
                new OA\Property(property: 'qty', type: 'number', format: 'float', example: 1, minimum: 0, exclusiveMinimum: true),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Produk ditambahkan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Bihun Jagung ditambahkan ke keranjang.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Keranjang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
            new OA\Response(ref: '#/components/responses/TokoTutup', response: 423),
        ],
    )]
    public function tambah(TambahKeranjangRequest $request): JsonResponse
    {
        $this->toko->pastikanBuka();

        $produk = $request->produk();
        $keranjang = $this->keranjang->tambah($request->user(), $produk, (float) $request->input('qty'));

        return response()->json([
            'message' => "{$produk->nama_produk} ditambahkan ke keranjang.",
            'data' => $keranjang,
        ]);
    }

    #[OA\Patch(
        path: '/api/keranjang/{id_produk}',
        operationId: 'ubahQtyKeranjang',
        summary: 'Ubah qty satu produk di keranjang (tombol + / −)',
        description: 'Kirim qty akhir, bukan selisih. Untuk menghapus baris (− saat qty 1) pakai DELETE.',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 12)],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['qty'],
            properties: [new OA\Property(property: 'qty', type: 'number', format: 'float', example: 3, minimum: 0, exclusiveMinimum: true)],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Qty diubah', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Jumlah Bihun Jagung diubah.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Keranjang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ubah(Request $request, Produk $produk): JsonResponse
    {
        $data = $request->validate(['qty' => ['required', 'numeric', 'gt:0', 'max:9999']], [
            'qty.gt' => 'Qty harus lebih dari 0. Untuk menghapus produk dari keranjang, pakai DELETE.',
        ]);

        $keranjang = $this->keranjang->ubah($request->user(), $produk, (float) $data['qty']);

        return response()->json([
            'message' => "Jumlah {$produk->nama_produk} diubah.",
            'data' => $keranjang,
        ]);
    }

    #[OA\Delete(
        path: '/api/keranjang/{id_produk}',
        operationId: 'hapusDariKeranjang',
        summary: 'Hapus satu produk dari keranjang',
        description: 'Tombol "Urungkan" di aplikasi cukup memanggil POST /api/keranjang lagi dengan qty sebelumnya.',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        parameters: [new OA\Parameter(name: 'id_produk', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 12)],
        responses: [
            new OA\Response(response: 200, description: 'Produk dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Bihun Jagung dihapus dari keranjang.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Keranjang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function hapus(Request $request, int $idProduk): JsonResponse
    {
        $nama = Produk::withTrashed()->whereKey($idProduk)->value('nama_produk') ?? 'Produk';
        $keranjang = $this->keranjang->hapus($request->user(), $idProduk);

        return response()->json([
            'message' => "{$nama} dihapus dari keranjang.",
            'data' => $keranjang,
        ]);
    }

    #[OA\Delete(
        path: '/api/keranjang',
        operationId: 'kosongkanKeranjang',
        summary: 'Kosongkan keranjang',
        description: 'Juga dipakai saat kasir membatalkan penjualan (mis. uang QRIS/transfer tidak masuk). Stok tidak berubah karena transaksi belum disimpan.',
        security: [['sanctum' => []]],
        tags: ['Keranjang'],
        responses: [
            new OA\Response(response: 200, description: 'Keranjang kosong', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Keranjang dikosongkan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Keranjang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function kosongkan(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Keranjang dikosongkan.',
            'data' => $this->keranjang->kosongkan($request->user()),
        ]);
    }
}
