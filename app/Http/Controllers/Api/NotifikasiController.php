<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Services\NotifikasiKedaluwarsaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class NotifikasiController extends Controller
{
    #[OA\Get(
        path: '/api/notifikasi',
        operationId: 'daftarNotifikasi',
        summary: 'Notifikasi milik pengguna yang login',
        description: 'Untuk pop-up setelah transaksi (mis. "Gula Pasir habis") dan badge lonceng. Ambil yang belum dibaca dengan belum_dibaca=1. Urut terbaru dulu. Notifikasi kedaluwarsa (7 hari sebelumnya) dibuat saat daftar ini diminta.',
        security: [['sanctum' => []]],
        tags: ['Notifikasi'],
        parameters: [
            new OA\Parameter(name: 'belum_dibaca', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), example: 1),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20, maximum: 100)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Daftar notifikasi', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Notifikasi')),
                new OA\Property(property: 'jumlah_belum_dibaca', type: 'integer', example: 4),
                new OA\Property(property: 'current_page', type: 'integer', example: 1),
                new OA\Property(property: 'last_page', type: 'integer', example: 1),
                new OA\Property(property: 'total', type: 'integer', example: 4),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(Request $request, NotifikasiKedaluwarsaService $kedaluwarsa): JsonResponse
    {
        $data = $request->validate([
            'belum_dibaca' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $kedaluwarsa->periksa();

        $milikSaya = Notifikasi::where('id_pengguna', $request->user()->id_pengguna);

        $halaman = (clone $milikSaya)
            ->when($request->boolean('belum_dibaca'), fn ($q) => $q->whereNull('dibaca_pada'))
            ->orderByDesc('created_at')->orderByDesc('id_notifikasi')
            ->paginate($data['per_page'] ?? 20)
            ->through(fn (Notifikasi $n) => $this->bentuk($n));

        return response()->json([
            'data' => $halaman->items(),
            'jumlah_belum_dibaca' => (clone $milikSaya)->whereNull('dibaca_pada')->count(),
            'current_page' => $halaman->currentPage(),
            'last_page' => $halaman->lastPage(),
            'total' => $halaman->total(),
        ]);
    }

    #[OA\Patch(
        path: '/api/notifikasi/{id_notifikasi}/baca',
        operationId: 'bacaNotifikasi',
        summary: 'Tandai satu notifikasi sudah dibaca',
        description: 'Dipanggil saat pop-up atau baris notifikasi diketuk.',
        security: [['sanctum' => []]],
        tags: ['Notifikasi'],
        parameters: [new OA\Parameter(name: 'id_notifikasi', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1)],
        responses: [
            new OA\Response(response: 200, description: 'Sudah dibaca', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Notifikasi'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function baca(Request $request, int $idNotifikasi): JsonResponse
    {
        $notifikasi = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)->findOrFail($idNotifikasi);
        if (! $notifikasi->dibaca_pada) {
            $notifikasi->update(['dibaca_pada' => now()]);
        }

        return response()->json(['data' => $this->bentuk($notifikasi)]);
    }

    #[OA\Patch(
        path: '/api/notifikasi/baca-semua',
        operationId: 'bacaSemuaNotifikasi',
        summary: 'Tandai semua notifikasi sudah dibaca',
        description: 'Untuk tombol "Tandai semua dibaca" di layar Notifikasi. Hanya notifikasi milik pengguna yang login.',
        security: [['sanctum' => []]],
        tags: ['Notifikasi'],
        responses: [
            new OA\Response(response: 200, description: 'Semua sudah dibaca', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: '3 notifikasi ditandai dibaca.'),
                new OA\Property(property: 'jumlah_ditandai', type: 'integer', example: 3),
                new OA\Property(property: 'jumlah_belum_dibaca', type: 'integer', example: 0),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function bacaSemua(Request $request): JsonResponse
    {
        $jumlah = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)
            ->whereNull('dibaca_pada')
            ->update(['dibaca_pada' => now()]);

        return response()->json([
            'message' => $jumlah ? "{$jumlah} notifikasi ditandai dibaca." : 'Semua notifikasi sudah dibaca.',
            'jumlah_ditandai' => $jumlah,
            'jumlah_belum_dibaca' => 0,
        ]);
    }

    private function bentuk(Notifikasi $n): array
    {
        return [
            'id_notifikasi' => $n->id_notifikasi,
            'tipe' => $n->tipe,
            'judul' => $n->judul,
            'pesan' => $n->pesan,
            'id_produk' => $n->id_produk,
            'id_transaksi' => $n->id_transaksi,
            'dibaca' => $n->dibaca_pada !== null,
            'dibaca_pada' => $n->dibaca_pada?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
