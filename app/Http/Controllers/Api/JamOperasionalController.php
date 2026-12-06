<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\JamOperasionalRequest;
use App\Http\Resources\JamOperasionalResource;
use App\Models\JamOperasional;
use App\Models\PengaturanToko;
use App\Services\NotifikasiService;
use App\Services\TokoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

/**
 * Jadwal buka toko Senin sampai Minggu. Di luar jadwal ini semua akun tetap bisa login,
 * tetapi transaksi baru ditolak (lihat TokoService::pastikanBuka).
 */
class JamOperasionalController extends Controller
{
    public function __construct(private TokoService $toko, private NotifikasiService $notifikasi) {}

    #[OA\Get(
        path: '/api/toko/jam-operasional',
        operationId: 'lihatJamOperasional',
        summary: 'Lihat jam operasional',
        description: 'Selalu berisi 7 hari (1 = Senin sampai 7 = Minggu). Hari yang belum pernah diatur dianggap libur. Boleh untuk pemilik dan kasir.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Jadwal dan status toko saat ini', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/JamOperasional'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->data()]);
    }

    #[OA\Put(
        path: '/api/toko/jam-operasional',
        operationId: 'ubahJamOperasional',
        summary: 'Ubah jam operasional (pemilik)',
        description: 'Kirim jadwal ketujuh hari sekaligus. Kalau ada yang berubah, semua kasir aktif mendapat notifikasi berisi ringkasan jadwal baru. Jam tutup yang lebih awal dari jam buka berarti buka sampai lewat tengah malam, asalkan tidak melewati jam buka hari berikutnya.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/JamOperasionalInput')),
        responses: [
            new OA\Response(response: 200, description: 'Jadwal disimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Jam operasional disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/JamOperasional'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Profil toko belum diisi, simpan profil dulu', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil toko belum diatur. Simpan profil toko dulu.'),
            ])),
            new OA\Response(response: 422, description: 'Input tidak valid', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Tutup 02.00 melewati jam buka Selasa (01.00).'),
                new OA\Property(property: 'errors', type: 'object', example: ['jadwal.0.jam_tutup' => ['Tutup 02.00 melewati jam buka Selasa (01.00).']]),
            ])),
        ],
    )]
    public function update(JamOperasionalRequest $request): JsonResponse
    {
        // Jadwal menempel ke baris pengaturan_toko, jadi profil toko harus ada dulu.
        $toko = PengaturanToko::first();
        if (! $toko) {
            return response()->json(['message' => 'Profil toko belum diatur. Simpan profil toko dulu.'], 404);
        }

        $berubah = DB::transaction(function () use ($request, $toko) {
            $berubah = false;
            foreach ($request->validated('jadwal') as $baris) {
                $jam = JamOperasional::updateOrCreate(
                    ['id_pengaturan' => $toko->id_pengaturan, 'hari' => $baris['hari']],
                    [
                        'buka' => $baris['buka'],
                        // Ditulis lengkap "06:00:00" seperti yang dikembalikan MySQL, supaya
                        // jam yang tidak diubah tidak terhitung sebagai perubahan.
                        'jam_buka' => isset($baris['jam_buka']) ? $baris['jam_buka'].':00' : null,
                        'jam_tutup' => isset($baris['jam_tutup']) ? $baris['jam_tutup'].':00' : null,
                    ],
                );
                $berubah = $berubah || $jam->wasRecentlyCreated || $jam->wasChanged();
            }

            return $berubah;
        });

        // Kasir perlu tahu kalau jam buka berubah, karena transaksinya bisa tiba-tiba dikunci.
        if ($berubah) {
            $this->notifikasi->kirim('jam_operasional', 'Jam operasional toko diperbarui', $this->ringkasan(), 'kasir');
        }

        return response()->json(['message' => 'Jam operasional disimpan.', 'data' => $this->data()]);
    }

    /** "Sen–Sab 06.00–21.30 · Min libur": hari berurutan dengan jam yang sama digabung. */
    private function ringkasan(): string
    {
        $singkat = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $jam = fn (string $t) => str_replace(':', '.', substr($t, 0, 5));

        $kelompok = [];
        foreach (JamOperasional::orderBy('hari')->get() as $h) {
            $kunci = $h->buka ? $jam($h->jam_buka).'–'.$jam($h->jam_tutup) : 'libur';
            $akhir = array_key_last($kelompok);
            if ($akhir !== null && $kelompok[$akhir]['kunci'] === $kunci && $kelompok[$akhir]['sampai'] === $h->hari - 1) {
                $kelompok[$akhir]['sampai'] = $h->hari;
            } else {
                $kelompok[] = ['dari' => $h->hari, 'sampai' => $h->hari, 'kunci' => $kunci];
            }
        }

        return collect($kelompok)->map(function (array $k) use ($singkat) {
            $hari = match ($k['sampai'] - $k['dari']) {
                0 => $singkat[$k['dari']],
                1 => $singkat[$k['dari']].', '.$singkat[$k['sampai']],
                default => $singkat[$k['dari']].'–'.$singkat[$k['sampai']],
            };

            return "$hari {$k['kunci']}";
        })->implode(' · ');
    }

    /** Jadwal 7 hari (yang belum ada di database diisi libur) beserta status buka/tutup sekarang. */
    private function data(): array
    {
        $tersimpan = JamOperasional::all()->keyBy('hari');
        $jadwal = collect(range(1, 7))->map(
            fn (int $hari) => $tersimpan->get($hari) ?? new JamOperasional(['hari' => $hari, 'buka' => false]),
        );

        return [
            'jadwal' => JamOperasionalResource::collection($jadwal)->resolve(),
            'status' => $this->toko->status(),
        ];
    }
}
