<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MetodePembayaranRequest;
use App\Http\Requests\QrisRequest;
use App\Http\Resources\AkunQrisResource;
use App\Models\AkunQris;
use App\Models\PengaturanToko;
use App\Services\NotifikasiService;
use App\Support\Qris;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;

/**
 * Pengaturan metode bayar (tunai, transfer, QRIS) dan daftar QRIS toko. Khusus pemilik.
 * Layar kasir tetap membaca GET /api/pembayaran/metode (TokoController), yang hanya berisi QRIS aktif.
 *
 * Semua endpoint di sini membalas data pengaturan yang sama lengkapnya, jadi aplikasi cukup
 * mengganti isi layar dengan respons terakhir.
 */
class MetodePembayaranController extends Controller
{
    public function __construct(private NotifikasiService $notifikasi) {}

    #[OA\Get(
        path: '/api/toko/pembayaran',
        operationId: 'lihatMetodePembayaran',
        summary: 'Lihat pengaturan metode bayar dan daftar QRIS (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Metode Pembayaran'],
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan metode bayar', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/PengaturanPembayaran'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TokoBelumDiatur', response: 404),
        ],
    )]
    public function index(): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        return response()->json(['data' => $this->data($toko)]);
    }

    #[OA\Put(
        path: '/api/toko/pembayaran',
        operationId: 'ubahMetodePembayaran',
        summary: 'Nyalakan atau matikan metode bayar (pemilik)',
        description: 'Kirim ketiga saklar sekaligus. Minimal satu metode harus tetap bisa dipakai kasir; QRIS baru dihitung kalau sudah ada QRIS yang dipakai di kasir. Kalau ada yang berubah, kasir aktif mendapat notifikasi.',
        security: [['sanctum' => []]],
        tags: ['Metode Pembayaran'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/MetodePembayaranInput')),
        responses: [
            new OA\Response(response: 200, description: 'Disimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Metode pembayaran disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/PengaturanPembayaran'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TokoBelumDiatur', response: 404),
            new OA\Response(response: 422, description: 'Semua metode mati', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Minimal satu metode pembayaran harus tetap aktif.'),
                new OA\Property(property: 'errors', type: 'object', example: ['metode' => ['Minimal satu metode pembayaran harus tetap aktif.']]),
            ])),
        ],
    )]
    public function update(MetodePembayaranRequest $request): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        $baru = $request->validated();
        $qrisSiap = AkunQris::where('dipakai_di_kasir', true)->exists();

        if (! $baru['tunai_aktif'] && ! $baru['transfer_aktif'] && ! ($baru['qris_aktif'] && $qrisSiap)) {
            return $this->gagal('metode', $baru['qris_aktif']
                ? 'QRIS belum bisa jadi satu-satunya metode karena belum ada QRIS yang dipakai di kasir.'
                : 'Minimal satu metode pembayaran harus tetap aktif.');
        }

        $toko->fill($baru)->save();

        if ($toko->wasChanged(['tunai_aktif', 'transfer_aktif', 'qris_aktif'])) {
            $this->notifikasi->kirim('pembayaran', 'Metode pembayaran diperbarui', $this->ringkasan($toko), 'kasir');
        }

        return response()->json(['message' => 'Metode pembayaran disimpan.', 'data' => $this->data($toko)]);
    }

    #[OA\Post(
        path: '/api/toko/qris',
        operationId: 'pasangQris',
        summary: 'Pasang QRIS baru (pemilik)',
        description: 'multipart/form-data. Aplikasi membaca kode QR dari foto/poster di HP, lalu mengirim gambar QR yang sudah dipotong beserta isi kodenya (payload_qr). Server memeriksa ulang isi kode (CRC, harus QRIS statis) dan mengambil nama merchant, kota, serta NMID dari situ. QRIS pertama, atau yang dikirim dengan dipakai_di_kasir=true, langsung dipakai di kasir. QRIS yang pernah dicopot bisa dipasang lagi.',
        security: [['sanctum' => []]],
        tags: ['Metode Pembayaran'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(required: ['gambar', 'payload_qr', 'nama_qris'], properties: [
                new OA\Property(property: 'gambar', type: 'string', format: 'binary', description: 'JPG atau PNG, maksimal 2 MB'),
                new OA\Property(property: 'payload_qr', type: 'string', description: 'Isi kode QR (EMVCo), diawali 000201', example: '00020101021151440014ID.CO.QRIS.WWW0215ID10243001588230303UMI5204541153033605802ID5916TOKO BERKAH SARI6007BANDUNG63047CDD'),
                new OA\Property(property: 'nama_qris', type: 'string', example: 'QRIS BRI Toko Berkah'),
                new OA\Property(property: 'dipakai_di_kasir', type: 'boolean', example: true),
            ]),
        )),
        responses: [
            new OA\Response(response: 201, description: 'QRIS terpasang', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'QRIS BRI Toko Berkah terpasang dan dipakai di kasir.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/PengaturanPembayaran'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TokoBelumDiatur', response: 404),
            new OA\Response(response: 422, description: 'Gambar/kode tidak valid, nama atau NMID sudah dipakai', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Ini QRIS dinamis yang hanya berlaku untuk sekali bayar. Pasang QRIS statis dari bank atau e-wallet.'),
                new OA\Property(property: 'errors', type: 'object', example: ['payload_qr' => ['Ini QRIS dinamis yang hanya berlaku untuk sekali bayar. Pasang QRIS statis dari bank atau e-wallet.']]),
            ])),
        ],
    )]
    public function pasangQris(QrisRequest $request): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        $info = Qris::baca($request->validated('payload_qr'));

        // nmid unik di database, termasuk baris yang sudah dicopot (soft delete).
        $lama = AkunQris::withTrashed()->where('nmid', $info['nmid'])->first();
        if ($lama && ! $lama->trashed()) {
            return $this->gagal('payload_qr', "QRIS ini sudah terpasang dengan nama {$lama->nama_qris}.");
        }

        $pakai = $request->boolean('dipakai_di_kasir') || ! AkunQris::where('dipakai_di_kasir', true)->exists();
        $gambar = $request->file('gambar')->store('qris', 'public');

        $qris = DB::transaction(function () use ($request, $toko, $info, $lama, $pakai, $gambar) {
            if ($pakai) {
                AkunQris::where('dipakai_di_kasir', true)->update(['dipakai_di_kasir' => false]);
            }

            $data = $info + [
                'id_pengaturan' => $toko->id_pengaturan,
                'nama_qris' => $request->validated('nama_qris'),
                'payload_qr' => trim($request->validated('payload_qr')),
                'gambar_url' => $gambar,
                // Sampai di sini isi kodenya sudah lolos pemeriksaan CRC dan format QRIS.
                'terverifikasi' => true,
                'dipakai_di_kasir' => $pakai,
            ];

            if ($lama) {
                $this->hapusGambar($lama->getRawOriginal('gambar_url'));
                $lama->restore();
                $lama->update($data);

                return $lama;
            }

            return AkunQris::create($data);
        });

        if ($pakai) {
            $this->kabariQrisDiganti($qris);
        }

        return response()->json([
            'message' => $qris->nama_qris.' terpasang'.($pakai ? ' dan dipakai di kasir.' : '.'),
            'data' => $this->data($toko),
        ], 201);
    }

    #[OA\Patch(
        path: '/api/toko/qris/{id_qris}/pakai',
        operationId: 'pakaiQris',
        summary: 'Jadikan QRIS ini yang tampil di kasir (pemilik)',
        description: 'Hanya satu QRIS yang dipakai di kasir; yang sebelumnya otomatis dilepas.',
        security: [['sanctum' => []]],
        tags: ['Metode Pembayaran'],
        parameters: [new OA\Parameter(name: 'id_qris', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'QRIS dipakai di kasir', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'QRIS BRI Toko Berkah sekarang dipakai di kasir.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/PengaturanPembayaran'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
        ],
    )]
    public function pakaiQris(AkunQris $qris): JsonResponse
    {
        if (! $qris->dipakai_di_kasir) {
            DB::transaction(function () use ($qris) {
                AkunQris::where('dipakai_di_kasir', true)->update(['dipakai_di_kasir' => false]);
                $qris->update(['dipakai_di_kasir' => true]);
            });
            $this->kabariQrisDiganti($qris);
        }

        return response()->json([
            'message' => "{$qris->nama_qris} sekarang dipakai di kasir.",
            'data' => $this->data($qris->pengaturan),
        ]);
    }

    #[OA\Delete(
        path: '/api/toko/qris/{id_qris}',
        operationId: 'copotQris',
        summary: 'Copot QRIS (pemilik)',
        description: 'Soft delete: riwayat transaksi lama yang memakai QRIS ini tetap utuh. Ditolak kalau QRIS ini satu-satunya metode bayar yang masih aktif. Kalau yang dicopot sedang dipakai di kasir, pemilik perlu memilih QRIS lain.',
        security: [['sanctum' => []]],
        tags: ['Metode Pembayaran'],
        parameters: [new OA\Parameter(name: 'id_qris', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'QRIS dicopot', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'QRIS GoPay dicopot.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/PengaturanPembayaran'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/TidakDitemukan', response: 404),
            new OA\Response(response: 422, description: 'QRIS satu-satunya metode yang aktif', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'QRIS ini satu-satunya metode bayar yang aktif. Nyalakan Tunai atau Transfer dulu sebelum mencopotnya.'),
                new OA\Property(property: 'errors', type: 'object', example: ['metode' => ['QRIS ini satu-satunya metode bayar yang aktif. Nyalakan Tunai atau Transfer dulu sebelum mencopotnya.']]),
            ])),
        ],
    )]
    public function copotQris(AkunQris $qris): JsonResponse
    {
        $toko = $qris->pengaturan;

        if ($qris->dipakai_di_kasir && $toko->qris_aktif && ! $toko->tunai_aktif && ! $toko->transfer_aktif) {
            return $this->gagal('metode', 'QRIS ini satu-satunya metode bayar yang aktif. Nyalakan Tunai atau Transfer dulu sebelum mencopotnya.');
        }

        $dipakai = $qris->dipakai_di_kasir;
        // Dilepas dulu supaya kalau suatu saat dipasang lagi tidak bentrok dengan QRIS aktif lain.
        $qris->update(['dipakai_di_kasir' => false]);
        $qris->delete();

        if ($dipakai && $toko->qris_aktif) {
            $this->notifikasi->kirim('pembayaran', 'QRIS toko dicopot',
                "{$qris->nama_qris} dicopot. Pembayaran QRIS tidak tersedia sampai pemilik memilih QRIS lain.", 'kasir');
        }

        return response()->json(['message' => "{$qris->nama_qris} dicopot.", 'data' => $this->data($toko)]);
    }

    /** @return array{tunai_aktif: bool, transfer_aktif: bool, qris_aktif: bool, qris_siap: bool, akun_qris: array} */
    private function data(PengaturanToko $toko): array
    {
        $akun = AkunQris::orderByDesc('dipakai_di_kasir')->orderBy('id_qris')->get();

        return [
            'tunai_aktif' => $toko->tunai_aktif,
            'transfer_aktif' => $toko->transfer_aktif,
            'qris_aktif' => $toko->qris_aktif,
            'qris_siap' => $akun->contains('dipakai_di_kasir', true),
            'akun_qris' => AkunQrisResource::collection($akun)->resolve(),
        ];
    }

    /** "Kasir sekarang bisa menerima Tunai dan QRIS." */
    private function ringkasan(PengaturanToko $toko): string
    {
        $aktif = array_keys(array_filter([
            'Tunai' => $toko->tunai_aktif,
            'Transfer' => $toko->transfer_aktif,
            'QRIS' => $toko->qris_aktif,
        ]));

        $daftar = count($aktif) > 1
            ? implode(', ', array_slice($aktif, 0, -1)).' dan '.end($aktif)
            : $aktif[0];

        return "Kasir sekarang bisa menerima {$daftar}.";
    }

    private function kabariQrisDiganti(AkunQris $qris): void
    {
        $this->notifikasi->kirim('pembayaran', 'QRIS toko diganti',
            "Kasir sekarang menampilkan {$qris->nama_qris} untuk pembayaran QRIS.", 'kasir');
    }

    /** Gambar dari seeder berupa URL luar; yang seperti itu tidak ada berkasnya di disk. */
    private function hapusGambar(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }

    private function gagal(string $kolom, string $pesan): JsonResponse
    {
        return response()->json(['message' => $pesan, 'errors' => [$kolom => [$pesan]]], 422);
    }

    private function belumDiatur(): JsonResponse
    {
        return response()->json(['message' => 'Profil toko belum diatur. Simpan profil toko dulu.'], 404);
    }
}
