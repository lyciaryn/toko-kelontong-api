<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\StrukResource;
use App\Models\Transaksi;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class TransaksiController extends Controller
{
    public function __construct(private CheckoutService $checkout)
    {
    }

    #[OA\Post(
        path: '/api/transaksi',
        operationId: 'simpanTransaksi',
        summary: 'Simpan transaksi (checkout isi keranjang)',
        description: <<<'TXT'
            Tombol "Simpan transaksi" di layar Pembayaran. Isi keranjang kasir diubah menjadi transaksi berstatus selesai, stok dikurangi, keranjang dikosongkan, lalu notifikasi stok habis/menipis (ke semua) dan transaksi besar (ke pemilik) dibuat.

            Mengikuti mockup, transaksi hanya disimpan setelah uang dipastikan masuk dan tidak bisa dibatalkan:
            - tunai: uang_diterima wajib dan tidak boleh kurang dari total.
            - qris: dana_dikonfirmasi wajib true (kasir mencentang "Dana sudah masuk").
            - transfer: kasir memastikan dana masuk sebelum menekan Simpan.
            Kalau uang tidak masuk, kasir cukup kembali ke keranjang atau mengosongkannya (DELETE /api/keranjang). Tidak ada data yang tersimpan.

            Kirim id_permintaan (UUID baru per percobaan checkout). Jika request yang sama terkirim ulang (tombol ditekan dua kali/sinyal putus), server mengembalikan transaksi yang sudah tersimpan dengan status 200, bukan membuat transaksi kedua.
            TXT,
        security: [['sanctum' => []]],
        tags: ['Transaksi'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['id_permintaan', 'metode_bayar'],
            properties: [
                new OA\Property(property: 'id_permintaan', type: 'string', format: 'uuid', example: '6f1c2b8e-3a4d-4e5f-9a7b-1c2d3e4f5a6b'),
                new OA\Property(property: 'metode_bayar', type: 'string', enum: ['tunai', 'transfer', 'qris'], example: 'tunai'),
                new OA\Property(property: 'uang_diterima', type: 'number', example: 80000, nullable: true, description: 'Wajib untuk tunai'),
                new OA\Property(property: 'dana_dikonfirmasi', type: 'boolean', example: null, nullable: true, description: 'Wajib true untuk qris'),
                new OA\Property(property: 'catatan', type: 'string', maxLength: 100, nullable: true, example: null),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Transaksi tersimpan (layar sukses)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Transaksi tersimpan.'),
                new OA\Property(property: 'data', allOf: [
                    new OA\Schema(ref: '#/components/schemas/Struk'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'jumlah_produk_berkurang', type: 'integer', example: 2),
                        new OA\Property(property: 'peringatan_stok', type: 'array', items: new OA\Items(properties: [
                            new OA\Property(property: 'id_produk', type: 'integer', example: 2),
                            new OA\Property(property: 'nama_produk', type: 'string', example: 'Gula Pasir'),
                            new OA\Property(property: 'stok', type: 'number', example: 0),
                            new OA\Property(property: 'satuan', type: 'string', example: 'kg'),
                            new OA\Property(property: 'habis', type: 'boolean', example: true),
                            new OA\Property(property: 'pesan', type: 'string', example: 'Gula Pasir: habis'),
                        ])),
                    ]),
                ]),
            ])),
            new OA\Response(response: 200, description: 'Request dengan id_permintaan yang sama dikirim ulang, transaksi lama dikembalikan'),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(response: 409, description: 'Kasir lain sedang menyimpan transaksi, coba lagi'),
            new OA\Response(
                response: 422,
                description: 'Ditolak: keranjang kosong, metode baru dimatikan pemilik, uang kurang, QRIS belum dikonfirmasi, produk dihapus, atau stok berubah',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'message', type: 'string', example: 'Uang kurang Rp23.500.'),
                    new OA\Property(property: 'errors', type: 'object', example: ['uang_diterima' => ['Uang kurang Rp23.500.']]),
                ]),
            ),
            new OA\Response(ref: '#/components/responses/TokoTutup', response: 423),
        ],
    )]
    public function store(CheckoutRequest $request): JsonResponse
    {
        $hasil = $this->checkout->proses($request->user(), $request->validated());

        $data = (new StrukResource($hasil['transaksi']))->resolve($request) + [
            'jumlah_produk_berkurang' => $hasil['jumlah_produk_berkurang'],
            'peringatan_stok' => $hasil['peringatan_stok'],
        ];

        return response()->json([
            'message' => $hasil['baru'] ? 'Transaksi tersimpan.' : 'Transaksi ini sudah tersimpan sebelumnya.',
            'data' => $data,
        ], $hasil['baru'] ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/transaksi/{id_transaksi}',
        operationId: 'struk',
        summary: 'Detail transaksi / struk',
        description: 'Tombol "Lihat struk". Kasir hanya bisa membuka transaksi yang ia catat sendiri (403). laba_kotor hanya muncul untuk pemilik. Teks "Bagikan struk" disusun di aplikasi dari data ini.',
        security: [['sanctum' => []]],
        tags: ['Transaksi'],
        parameters: [new OA\Parameter(name: 'id_transaksi', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1)],
        responses: [
            new OA\Response(response: 200, description: 'Struk', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Struk'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(response: 403, description: 'Kasir membuka transaksi kasir lain'),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function show(Request $request, Transaksi $transaksi): StrukResource|JsonResponse
    {
        $pengguna = $request->user();
        if ($pengguna->peran !== 'pemilik' && $transaksi->id_kasir !== $pengguna->id_pengguna) {
            return response()->json(['message' => 'Anda hanya bisa melihat transaksi yang Anda catat.'], 403);
        }

        return new StrukResource($transaksi);
    }
}
