<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProdukResource;
use App\Models\DetailTransaksi;
use App\Models\PengaturanToko;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    /** Ringkasan penjualan per periode (default 30 hari terakhir). */
    #[OA\Get(
        path: '/api/laporan/ringkasan',
        operationId: 'ringkasanLaporan',
        summary: 'Ringkasan penjualan per periode (pemilik)',
        description: 'Omzet, laba kotor, jumlah transaksi, rincian per metode bayar, 5 produk terlaris, dan 4 transaksi terbaru di periode itu. Tanpa parameter berarti 30 hari terakhir.',
        security: [['sanctum' => []]],
        tags: ['Laporan'],
        parameters: [
            new OA\Parameter(name: 'dari', in: 'query', required: false, description: 'Tanggal awal (default 29 hari sebelum hari ini)', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-11-01'),
            new OA\Parameter(name: 'sampai', in: 'query', required: false, description: 'Tanggal akhir, tidak boleh sebelum dari (default hari ini)', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-11-30'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Ringkasan periode', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Ringkasan laporan berhasil diambil.'),
                new OA\Property(property: 'data', allOf: [
                    new OA\Schema(properties: [
                        new OA\Property(property: 'dari', type: 'string', format: 'date', example: '2026-11-01'),
                        new OA\Property(property: 'sampai', type: 'string', format: 'date', example: '2026-11-30'),
                        new OA\Property(property: 'transaksi', type: 'array', description: '4 transaksi terbaru di periode ini', items: new OA\Items(properties: [
                            new OA\Property(property: 'no_transaksi', type: 'string', example: 'TRX-261130-006'),
                            new OA\Property(property: 'waktu', type: 'string', example: '2026-11-30 19:26', description: 'Format Y-m-d H:i'),
                            new OA\Property(property: 'kasir', type: 'string', example: 'Kasir Utama'),
                            new OA\Property(property: 'total', type: 'number', example: 227000),
                        ])),
                    ]),
                    new OA\Schema(ref: '#/components/schemas/RingkasanPenjualan'),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ringkasan(Request $request): JsonResponse
    {
        [$dari, $sampai] = $this->periode($request);

        return response()->json([
            'message' => 'Ringkasan laporan berhasil diambil.',
            'data' => ['dari' => $dari, 'sampai' => $sampai, 'transaksi' => $this->transaksiTerbaru($dari, $sampai)]
                + $this->hitung($dari, $sampai),
        ]);
    }

    /** Dashboard: omzet dan transaksi hari ini, plus stok menipis. */
    #[OA\Get(
        path: '/api/dashboard',
        operationId: 'dashboard',
        summary: 'Data layar Beranda pemilik (pemilik)',
        description: 'Angka hari ini (omzet, laba, jumlah transaksi, item terjual), pembanding omzet kemarin di jam yang sama, grafik omzet 30 hari, 3 produk terlaris 7 hari terakhir, dan daftar stok menipis.',
        security: [['sanctum' => []]],
        tags: ['Laporan'],
        responses: [
            new OA\Response(response: 200, description: 'Data beranda', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Dashboard berhasil diambil.'),
                new OA\Property(property: 'data', allOf: [
                    new OA\Schema(ref: '#/components/schemas/RingkasanPenjualan', description: 'Dihitung untuk hari ini saja'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'nama_toko', type: 'string', nullable: true, example: 'Toko Kelontong Wahyudi'),
                        new OA\Property(property: 'item_terjual', type: 'number', example: 23, description: 'Total qty terjual hari ini'),
                        new OA\Property(property: 'omzet_kemarin', type: 'number', example: 310000, description: 'Omzet kemarin dari 00:00 sampai jam yang sama dengan sekarang, untuk label "vs kemarin"'),
                        new OA\Property(property: 'grafik', type: 'array', description: '30 hari terakhir, urut dari yang terlama. Hari tanpa transaksi tetap ada dengan nilai 0.', items: new OA\Items(properties: [
                            new OA\Property(property: 'tanggal', type: 'string', format: 'date', example: '2026-12-05'),
                            new OA\Property(property: 'omzet', type: 'number', example: 372000),
                            new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 6),
                        ])),
                        new OA\Property(property: 'terlaris_7_hari', type: 'array', description: 'Maksimal 3 produk', items: new OA\Items(properties: [
                            new OA\Property(property: 'nama_produk', type: 'string', example: 'Permen Mint'),
                            new OA\Property(property: 'satuan', type: 'string', example: 'bks'),
                            new OA\Property(property: 'qty', type: 'number', example: 24),
                        ])),
                        new OA\Property(property: 'stok_menipis', type: 'array', items: new OA\Items(ref: '#/components/schemas/Produk')),
                    ]),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
        ],
    )]
    public function dashboard(): JsonResponse
    {
        $hari = now()->toDateString();

        return response()->json([
            'message' => 'Dashboard berhasil diambil.',
            'data' => $this->hitung($hari, $hari) + [
                'nama_toko' => PengaturanToko::query()->value('nama_toko'),
                'item_terjual' => (float) DetailTransaksi::whereHas('transaksi', fn ($q) => $q->selesaiAntara($hari, $hari))->sum('qty'),
                // Pembanding "vs kemarin di jam yang sama": omzet kemarin dari 00:00 sampai jam sekarang.
                'omzet_kemarin' => (float) Transaksi::where('status', 'selesai')
                    ->whereBetween('waktu', [now()->subDay()->startOfDay(), now()->subDay()])
                    ->sum('total'),
                'grafik' => $this->grafikHarian(30),
                'terlaris_7_hari' => $this->terlaris(now()->subDays(6)->toDateString(), $hari, 3),
                'stok_menipis' => $this->daftarStokMenipis(),
            ],
        ]);
    }

    /** Fitur inovasi: produk yang stoknya sudah sama dengan atau di bawah stok minimum. */
    #[OA\Get(
        path: '/api/produk/stok-menipis',
        operationId: 'stokMenipis',
        summary: 'Produk yang stoknya menipis atau habis',
        description: 'Produk dengan stok ≤ stok_minimum, urut dari stok paling sedikit. Bisa dipakai pemilik dan kasir (badge di beranda kasir).',
        security: [['sanctum' => []]],
        tags: ['Produk'],
        responses: [
            new OA\Response(response: 200, description: 'Daftar produk', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Daftar stok menipis berhasil diambil.'),
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Produk')),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function stokMenipis(): JsonResponse
    {
        return response()->json([
            'message' => 'Daftar stok menipis berhasil diambil.',
            'data' => $this->daftarStokMenipis(),
        ]);
    }

    /** Ekspor transaksi per periode ke CSV atau Excel. */
    #[OA\Get(
        path: '/api/laporan/ekspor',
        operationId: 'eksporLaporan',
        summary: 'Unduh laporan transaksi sebagai Excel atau CSV (pemilik)',
        description: 'Berkas berisi satu baris per transaksi selesai: No Transaksi, Waktu, Kasir, Metode Bayar, Total, Laba. Format xlsx menambah sheet "Ringkasan". Nama berkas: laporan_<dari>_<sampai>.<format>.',
        security: [['sanctum' => []]],
        tags: ['Laporan'],
        parameters: [
            new OA\Parameter(name: 'dari', in: 'query', required: false, description: 'Tanggal awal (default 29 hari sebelum hari ini)', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-11-01'),
            new OA\Parameter(name: 'sampai', in: 'query', required: false, description: 'Tanggal akhir, tidak boleh sebelum dari (default hari ini)', schema: new OA\Schema(type: 'string', format: 'date'), example: '2026-11-30'),
            new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['xlsx', 'csv'], default: 'xlsx')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Berkas laporan (diunduh)', content: [
                new OA\MediaType(mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', schema: new OA\Schema(type: 'string', format: 'binary')),
                new OA\MediaType(mediaType: 'text/csv', schema: new OA\Schema(type: 'string', format: 'binary')),
            ]),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ekspor(Request $request): StreamedResponse
    {
        [$dari, $sampai] = $this->periode($request);
        $format = $request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'xlsx';

        $baris = [['No Transaksi', 'Waktu', 'Kasir', 'Metode Bayar', 'Total', 'Laba']];
        $transaksi = Transaksi::with(['kasir:id_pengguna,nama', 'detail'])
            ->selesaiAntara($dari, $sampai)->orderBy('waktu')->get();
        foreach ($transaksi as $t) {
            $laba = $t->detail->sum(fn ($d) => ((float) $d->harga_jual - (float) $d->harga_beli) * (float) $d->qty);
            $baris[] = [$t->no_transaksi, $t->waktu->format('Y-m-d H:i'), $t->kasir?->nama ?? '-', $t->metode_bayar, (float) $t->total, $laba];
        }

        $buku = new Spreadsheet;
        $buku->getActiveSheet()->setTitle('Transaksi')->fromArray($baris);
        if ($format === 'xlsx') {
            $hasil = $this->hitung($dari, $sampai);
            $buku->createSheet()->setTitle('Ringkasan')->fromArray([
                ['periode', "{$dari} s.d. {$sampai}"],
                ['jumlah_transaksi', $hasil['jumlah_transaksi']],
                ['omzet', $hasil['omzet']],
                ['laba_kotor', $hasil['laba']],
            ], null, 'A1', true);
        }
        $writer = IOFactory::createWriter($buku, $format === 'csv' ? 'Csv' : 'Xlsx');

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            "laporan_{$dari}_{$sampai}.{$format}",
            ['Content-Type' => Format::MIME_BERKAS[$format]],
        );
    }

    private function transaksiTerbaru(string $dari, string $sampai): array
    {
        return Transaksi::with('kasir:id_pengguna,nama')
            ->selesaiAntara($dari, $sampai)
            ->orderByDesc('waktu')
            ->limit(4)
            ->get()
            ->map(fn ($t) => [
                'no_transaksi' => $t->no_transaksi,
                'waktu' => $t->waktu->format('Y-m-d H:i'),
                'kasir' => $t->kasir?->nama ?? '-',
                'total' => (float) $t->total,
            ])
            ->all();
    }

    /** Omzet per hari untuk grafik Beranda. Hari tanpa transaksi tetap dikirim dengan nilai 0. */
    private function grafikHarian(int $jumlahHari): array
    {
        $dari = now()->subDays($jumlahHari - 1)->toDateString();
        $perHari = Transaksi::selesaiAntara($dari, now()->toDateString())
            ->selectRaw('DATE(waktu) AS tanggal, SUM(total) AS omzet, COUNT(*) AS jumlah')
            ->groupBy('tanggal')
            ->get()
            ->keyBy('tanggal');

        return collect(range($jumlahHari - 1, 0))->map(function ($mundur) use ($perHari) {
            $tanggal = now()->subDays($mundur)->toDateString();

            return [
                'tanggal' => $tanggal,
                'omzet' => (float) ($perHari[$tanggal]->omzet ?? 0),
                'jumlah_transaksi' => (int) ($perHari[$tanggal]->jumlah ?? 0),
            ];
        })->all();
    }

    private function terlaris(string $dari, string $sampai, int $batas): array
    {
        return DetailTransaksi::whereHas('transaksi', fn ($q) => $q->selesaiAntara($dari, $sampai))
            ->selectRaw('nama_produk, satuan, SUM(qty) AS qty')
            ->groupBy('nama_produk', 'satuan')
            ->orderByDesc('qty')
            ->limit($batas)
            ->get()
            ->map(fn ($d) => ['nama_produk' => $d->nama_produk, 'satuan' => $d->satuan, 'qty' => (float) $d->qty])
            ->all();
    }

    private function daftarStokMenipis(): array
    {
        $produk = Produk::with(['satuan', 'kategori'])
            ->whereColumn('stok', '<=', 'stok_minimum')
            ->orderBy('stok')
            ->get();

        return ProdukResource::collection($produk)->resolve();
    }

    private function periode(Request $request): array
    {
        $d = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);

        return [$d['dari'] ?? now()->subDays(29)->toDateString(), $d['sampai'] ?? now()->toDateString()];
    }

    private function hitung(string $dari, string $sampai): array
    {
        $transaksi = fn () => Transaksi::selesaiAntara($dari, $sampai);
        $detail = fn () => DetailTransaksi::whereHas('transaksi', fn ($q) => $q->selesaiAntara($dari, $sampai));

        return [
            'omzet' => (float) $transaksi()->sum('total'),
            'jumlah_transaksi' => $transaksi()->count(),
            'laba' => (float) $detail()->sum(DB::raw('(harga_jual - harga_beli) * qty')),
            'per_metode' => $transaksi()->selectRaw('metode_bayar, COUNT(*) AS jumlah, SUM(total) AS total')
                ->groupBy('metode_bayar')->get()
                ->map(fn ($m) => ['metode_bayar' => $m->metode_bayar, 'jumlah' => (int) $m->jumlah, 'total' => (float) $m->total])
                ->all(),
            'produk_terlaris' => $detail()->selectRaw('nama_produk, SUM(qty) AS qty, SUM(subtotal) AS total')
                ->groupBy('nama_produk')->orderByDesc('qty')->limit(5)->get()
                ->map(fn ($p) => ['nama_produk' => $p->nama_produk, 'qty' => (float) $p->qty, 'total' => (float) $p->total])
                ->all(),
        ];
    }
}
