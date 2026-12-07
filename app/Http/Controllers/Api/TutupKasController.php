<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TutupKasRequest;
use App\Http\Resources\TutupKasResource;
use App\Models\TutupKas;
use App\Services\TutupKasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * Tutup kas harian (UC-28 s/d UC-31). Pemilik dan kasir sama-sama bisa menutup kas.
 * Satu tutup kas per hari untuk toko; menyimpan lagi di hari yang sama berarti hitung ulang.
 */
class TutupKasController extends Controller
{
    public function __construct(private TutupKasService $kas) {}

    #[OA\Get(
        path: '/api/tutup-kas/hari-ini',
        operationId: 'tutupKasHariIni',
        summary: 'Data untuk layar tutup kas hari ini',
        description: 'Penjualan hari ini per metode bayar, modal awal yang disarankan (dari tutup kas terakhir, atau modal awal bawaan toko), daftar pecahan, dan hasil tutup kas hari ini kalau sudah ditutup (null kalau belum).',
        security: [['sanctum' => []]],
        tags: ['Tutup Kas'],
        responses: [
            new OA\Response(response: 200, description: 'Ringkasan hari ini', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/TutupKasHariIni'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function hariIni(Request $request): JsonResponse
    {
        $tutupKas = TutupKas::denganJumlahTransaksi()->with('pengguna:id_pengguna,nama')
            ->whereDate('tanggal', today())
            ->first();

        return response()->json(['data' => [
            'tanggal' => today()->toDateString(),
            'penjualan' => $this->kas->penjualan(today()),
            'modal_awal_saran' => $this->kas->modalAwalSaran(),
            'pecahan' => TutupKasService::PECAHAN,
            'tutup_kas' => $tutupKas ? (new TutupKasResource($tutupKas))->resolve($request) : null,
        ]]);
    }

    #[OA\Post(
        path: '/api/tutup-kas',
        operationId: 'simpanTutupKas',
        summary: 'Simpan (atau hitung ulang) tutup kas hari ini',
        description: 'Server menghitung sendiri penjualan tunai/QRIS/transfer hari ini. seharusnya = modal_awal + penjualan tunai; selisih = uang fisik − seharusnya. Uang wajib dihitung (kecuali seharusnya Rp0) dan catatan wajib diisi kalau ada selisih. Kalau hari ini sudah ditutup, hasil lama ditimpa (200). Selisih dari kasir dikirim sebagai notifikasi tutup_kas ke pemilik.',
        security: [['sanctum' => []]],
        tags: ['Tutup Kas'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/TutupKasInput')),
        responses: [
            new OA\Response(response: 201, description: 'Tutup kas tersimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Tutup kas tersimpan dengan selisih lebih Rp6.000.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/TutupKas'),
            ])),
            new OA\Response(response: 200, description: 'Hitung ulang: tutup kas hari ini diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Tutup kas diperbarui. Uang di laci pas.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/TutupKas'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(response: 422, description: 'Input tidak valid', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Ada selisih Rp6.000. Tulis penyebabnya.'),
                new OA\Property(property: 'errors', type: 'object', example: ['catatan' => ['Ada selisih Rp6.000. Tulis penyebabnya.']]),
            ])),
        ],
    )]
    public function store(TutupKasRequest $request): JsonResponse
    {
        [$tutupKas, $baru] = $this->kas->simpan(
            $request->user(), $request->modalAwal(), $request->rincian(), $request->catatan(),
        );

        $tutupKas = TutupKas::denganJumlahTransaksi()->with('pengguna:id_pengguna,nama')->find($tutupKas->id_tutup_kas);
        $awal = $baru ? 'Tutup kas tersimpan' : 'Tutup kas diperbarui';
        $pesan = $tutupKas->selisih == 0
            ? "{$awal}. Uang di laci pas."
            : "{$awal} dengan selisih ".TutupKasService::keteranganSelisih((float) $tutupKas->selisih).'.';

        return response()->json([
            'message' => $pesan,
            'data' => (new TutupKasResource($tutupKas))->resolve($request),
        ], $baru ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/tutup-kas',
        operationId: 'riwayatTutupKas',
        summary: 'Riwayat tutup kas hari-hari sebelumnya',
        description: 'Tutup kas sebelum hari ini, terbaru di atas. Pemilik melihat semua; kasir hanya yang ia tutup sendiri. Tutup kas hari ini ada di /api/tutup-kas/hari-ini.',
        security: [['sanctum' => []]],
        tags: ['Tutup Kas'],
        parameters: [
            new OA\Parameter(name: 'hari', in: 'query', required: false, description: 'Berapa hari ke belakang', schema: new OA\Schema(type: 'integer', default: 7, minimum: 1, maximum: 31)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat tutup kas', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/TutupKas')),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['hari' => ['nullable', 'integer', 'min:1', 'max:31']]);
        $pengguna = $request->user();

        $riwayat = TutupKas::denganJumlahTransaksi()->with('pengguna:id_pengguna,nama')
            ->whereDate('tanggal', '>=', today()->subDays($data['hari'] ?? 7))
            ->whereDate('tanggal', '<', today())
            ->when($pengguna->peran === 'kasir', fn ($q) => $q->where('id_pengguna', $pengguna->id_pengguna))
            ->orderByDesc('tanggal')
            ->get();

        return TutupKasResource::collection($riwayat);
    }
}
