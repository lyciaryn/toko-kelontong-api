<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProdukResource;
use App\Models\DetailTransaksi;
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
            'data' => $this->hitung($hari, $hari) + ['stok_menipis' => $this->daftarStokMenipis()],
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
