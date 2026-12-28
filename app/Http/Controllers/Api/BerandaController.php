<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BerandaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class BerandaController extends Controller
{
    public function __construct(private BerandaService $beranda) {}

    #[OA\Get(
        path: '/api/beranda',
        operationId: 'beranda',
        summary: 'Data layar Beranda untuk rentang waktu yang dipilih (pemilik & kasir)',
        description: <<<'TXT'
            Satu endpoint untuk Beranda pemilik dan kasir, mengikuti chip rentang di prototype.
            Kasir hanya menghitung transaksi yang ia catat sendiri; laba, per_kasir, stok_menipis, dan segera_kedaluwarsa hanya dikirim ke pemilik.
            grafik.per = "jam" untuk rentang satu hari (dari jam buka sampai jam tutup), selain itu "hari".
            pembanding membandingkan omzet dengan periode sepanjang sama tepat sebelumnya ("Hari ini" dibanding kemarin sampai jam yang sama); persen null kalau periode sebelumnya tanpa penjualan.
            TXT,
        security: [['sanctum' => []]],
        tags: ['Laporan'],
        parameters: [
            new OA\Parameter(name: 'rentang', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: BerandaService::RENTANG, default: 'hari_ini')),
            new OA\Parameter(name: 'dari', in: 'query', required: false, description: 'Wajib untuk rentang kustom', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-12-01'),
            new OA\Parameter(name: 'sampai', in: 'query', required: false, description: 'Wajib untuk rentang kustom, paling lambat hari ini, maksimal 90 hari dari tanggal dari', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-12-07'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Data beranda', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Beranda berhasil diambil.'),
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'nama_toko', type: 'string', example: 'Toko Berkah Sari'),
                    new OA\Property(property: 'rentang', type: 'string', example: 'hari_ini'),
                    new OA\Property(property: 'label', type: 'string', example: 'Hari ini'),
                    new OA\Property(property: 'dari', type: 'string', format: 'date'),
                    new OA\Property(property: 'sampai', type: 'string', format: 'date'),
                    new OA\Property(property: 'jumlah_hari', type: 'integer', example: 1),
                    new OA\Property(property: 'omzet', type: 'number', example: 540000),
                    new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 12),
                    new OA\Property(property: 'item_terjual', type: 'number', example: 63),
                    new OA\Property(property: 'rata_rata_transaksi', type: 'number', example: 45000),
                    new OA\Property(property: 'rata_rata_harian', type: 'number', example: 540000),
                    new OA\Property(property: 'laba', type: 'number', example: 98000, description: 'Hanya pemilik'),
                    new OA\Property(property: 'pembanding', properties: [
                        new OA\Property(property: 'label', type: 'string', example: 'kemarin di jam yang sama'),
                        new OA\Property(property: 'omzet', type: 'number', example: 480000),
                        new OA\Property(property: 'persen', type: 'integer', nullable: true, example: 13),
                    ], type: 'object'),
                    new OA\Property(property: 'grafik', properties: [
                        new OA\Property(property: 'per', type: 'string', enum: ['jam', 'hari']),
                        new OA\Property(property: 'titik', type: 'array', items: new OA\Items(properties: [
                            new OA\Property(property: 'mulai', type: 'string', format: 'date-time'),
                            new OA\Property(property: 'omzet', type: 'number'),
                            new OA\Property(property: 'jumlah_transaksi', type: 'integer'),
                        ])),
                    ], type: 'object'),
                    new OA\Property(property: 'per_metode', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'metode', type: 'string', enum: ['tunai', 'transfer', 'qris']),
                        new OA\Property(property: 'total', type: 'number'),
                        new OA\Property(property: 'jumlah', type: 'integer'),
                    ])),
                    new OA\Property(property: 'terlaris', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'nama_produk', type: 'string'),
                        new OA\Property(property: 'satuan', type: 'string'),
                        new OA\Property(property: 'qty', type: 'number'),
                    ])),
                    new OA\Property(property: 'per_kasir', type: 'array', description: 'Hanya pemilik', items: new OA\Items(properties: [
                        new OA\Property(property: 'id_pengguna', type: 'integer'),
                        new OA\Property(property: 'nama', type: 'string'),
                        new OA\Property(property: 'total', type: 'number'),
                        new OA\Property(property: 'jumlah', type: 'integer'),
                    ])),
                    new OA\Property(property: 'transaksi_terbaru', type: 'array', description: '4 transaksi terbaru di rentang ini, bentuknya sama dengan baris Riwayat', items: new OA\Items(type: 'object')),
                    new OA\Property(property: 'jumlah_stok_menipis', type: 'integer', example: 3),
                    new OA\Property(property: 'stok_menipis', type: 'array', description: 'Hanya pemilik', items: new OA\Items(ref: '#/components/schemas/Produk')),
                    new OA\Property(property: 'segera_kedaluwarsa', type: 'array', description: 'Hanya pemilik: kedaluwarsa dalam 30 hari (termasuk yang sudah lewat)', items: new OA\Items(ref: '#/components/schemas/Produk')),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rentang' => ['nullable', Rule::in(BerandaService::RENTANG)],
            'dari' => ['required_if:rentang,kustom', 'nullable', 'date'],
            'sampai' => ['required_if:rentang,kustom', 'nullable', 'date', 'after_or_equal:dari', 'before_or_equal:today'],
        ], [
            'rentang.in' => 'Rentang tidak dikenal.',
            'dari.required_if' => 'Isi tanggal mulai.',
            'sampai.required_if' => 'Isi tanggal selesai.',
            'sampai.after_or_equal' => 'Tanggal mulai harus sebelum tanggal selesai.',
            'sampai.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
        ]);

        $rentang = $data['rentang'] ?? 'hari_ini';
        if ($rentang === 'kustom'
            && CarbonImmutable::parse($data['dari'])->diffInDays(CarbonImmutable::parse($data['sampai'])) >= BerandaService::MAKS_HARI_KUSTOM) {
            $pesan = 'Rentang maksimal '.BerandaService::MAKS_HARI_KUSTOM.' hari.';

            return response()->json(['message' => $pesan, 'errors' => ['sampai' => [$pesan]]], 422);
        }

        return response()->json([
            'message' => 'Beranda berhasil diambil.',
            'data' => $this->beranda->data($request->user(), $rentang, $data['dari'] ?? null, $data['sampai'] ?? null),
        ]);
    }
}
