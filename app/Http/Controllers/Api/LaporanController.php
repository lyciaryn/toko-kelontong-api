<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProdukResource;
use App\Models\DetailTransaksi;
use App\Models\PengaturanToko;
use App\Models\Produk;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    /** Ringkasan penjualan per periode (default 30 hari terakhir). */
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
    public function stokMenipis(): JsonResponse
    {
        return response()->json([
            'message' => 'Daftar stok menipis berhasil diambil.',
            'data' => $this->daftarStokMenipis(),
        ]);
    }

    /** Ekspor transaksi per periode ke CSV atau Excel. */
    public function ekspor(Request $request): StreamedResponse
    {
        [$dari, $sampai] = $this->periode($request);
        $format = $request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'xlsx';

        $baris = [['No Transaksi', 'Waktu', 'Kasir', 'Metode Bayar', 'Total', 'Laba']];
        $transaksi = Transaksi::with(['kasir:id_pengguna,nama', 'detail'])
            ->selesaiAntara($dari, $sampai)->orderBy('waktu')->get();
        foreach ($transaksi as $t) {
            $laba = $t->detail->sum(fn ($d) => ((float) $d->harga_jual - (float) $d->harga_beli) * (float) $d->qty);
            $baris[] = [$t->no_transaksi, $t->waktu->format('Y-m-d H:i'), $t->kasir->nama, $t->metode_bayar, (float) $t->total, $laba];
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

        return response()->streamDownload(fn () => $writer->save('php://output'), "laporan_{$dari}_{$sampai}.{$format}");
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
                'kasir' => $t->kasir->nama,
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
                ->groupBy('metode_bayar')->get(),
            'produk_terlaris' => $detail()->selectRaw('nama_produk, SUM(qty) AS qty, SUM(subtotal) AS total')
                ->groupBy('nama_produk')->orderByDesc('qty')->limit(5)->get(),
        ];
    }
}
