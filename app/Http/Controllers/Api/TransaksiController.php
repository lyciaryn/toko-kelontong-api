<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\RiwayatTransaksiResource;
use App\Http\Resources\StrukResource;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class TransaksiController extends Controller
{
    public function __construct(private CheckoutService $checkout) {}

    #[OA\Get(
        path: '/api/transaksi',
        operationId: 'riwayatTransaksi',
        summary: 'Riwayat transaksi (layar Riwayat)',
        description: <<<'TXT'
            Daftar transaksi selesai, terbaru dulu. Kasir hanya melihat transaksi yang ia catat sendiri, pemilik melihat semua.
            ringkasan dihitung dari seluruh transaksi di periode (bukan hanya halaman ini), untuk strip "Transaksi" dan "Total penjualan".
            Pengelompokan per hari ("Hari ini", "Kemarin", ...) dilakukan di aplikasi dari field waktu.
            TXT,
        security: [['sanctum' => []]],
        tags: ['Transaksi'],
        parameters: [
            new OA\Parameter(name: 'rentang', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['hari_ini', '7_hari', '30_hari'], default: 'hari_ini')),
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Cari nomor transaksi', schema: new OA\Schema(type: 'string'), example: 'TRX-261205'),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20, maximum: 100)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat (berhalaman)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Riwayat transaksi berhasil diambil.'),
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'id_transaksi', type: 'integer', example: 42),
                    new OA\Property(property: 'no_transaksi', type: 'string', example: 'TRX-261205-003'),
                    new OA\Property(property: 'waktu', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'total', type: 'number', example: 45000),
                    new OA\Property(property: 'metode_bayar', type: 'string', enum: ['tunai', 'transfer', 'qris']),
                    new OA\Property(property: 'nama_qris', type: 'string', nullable: true),
                    new OA\Property(property: 'jumlah_item', type: 'number', example: 3),
                    new OA\Property(property: 'kasir', properties: [
                        new OA\Property(property: 'id_pengguna', type: 'integer'),
                        new OA\Property(property: 'nama', type: 'string'),
                    ], type: 'object'),
                ])),
                new OA\Property(property: 'meta', properties: [
                    new OA\Property(property: 'current_page', type: 'integer'),
                    new OA\Property(property: 'last_page', type: 'integer'),
                    new OA\Property(property: 'per_page', type: 'integer'),
                    new OA\Property(property: 'total', type: 'integer'),
                ], type: 'object'),
                new OA\Property(property: 'ringkasan', properties: [
                    new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 12),
                    new OA\Property(property: 'total_penjualan', type: 'number', example: 540000),
                    new OA\Property(property: 'jumlah_item', type: 'number', example: 63),
                    new OA\Property(property: 'per_hari', type: 'object', description: 'Total penjualan per tanggal (Y-m-d) di periode ini', example: ['2026-12-05' => 137000, '2026-12-04' => 98000]),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rentang' => ['nullable', 'in:hari_ini,7_hari,30_hari'],
            'q' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $mundur = ['hari_ini' => 0, '7_hari' => 6, '30_hari' => 29][$data['rentang'] ?? 'hari_ini'];
        $dari = now()->subDays($mundur)->toDateString();
        $sampai = now()->toDateString();

        $pengguna = $request->user();
        $cari = trim($data['q'] ?? '');

        $query = Transaksi::selesaiAntara($dari, $sampai)
            ->when($pengguna->peran !== 'pemilik', fn ($q) => $q->where('id_kasir', $pengguna->id_pengguna))
            ->when($cari !== '', fn ($q) => $q->where('no_transaksi', 'like', "%{$cari}%"));

        // Dihitung dari seluruh periode, sebelum dipotong per halaman.
        $ringkasan = [
            'jumlah_transaksi' => (clone $query)->count(),
            'total_penjualan' => (float) (clone $query)->sum('total'),
            'jumlah_item' => (float) DetailTransaksi::whereIn('id_transaksi', (clone $query)->select('id_transaksi'))->sum('qty'),
            // Total per tanggal untuk judul grup "Hari ini · Rp137.000" di layar Riwayat.
            'per_hari' => (clone $query)->selectRaw('DATE(waktu) AS tanggal, SUM(total) AS total')
                ->groupBy('tanggal')->orderByDesc('tanggal')->pluck('total', 'tanggal')->map(fn ($t) => (float) $t),
        ];

        $halaman = $query
            ->with(['kasir:id_pengguna,nama', 'qris'])
            ->withSum('detail', 'qty')
            ->orderByDesc('waktu')
            ->orderByDesc('id_transaksi')
            ->paginate($data['per_page'] ?? 20)
            ->withQueryString();

        return response()->json([
            'message' => 'Riwayat transaksi berhasil diambil.',
            'data' => RiwayatTransaksiResource::collection($halaman->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $halaman->currentPage(),
                'last_page' => $halaman->lastPage(),
                'per_page' => $halaman->perPage(),
                'total' => $halaman->total(),
            ],
            'ringkasan' => $ringkasan,
        ]);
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
