<?php

namespace App\Services;

use App\Http\Resources\ProdukResource;
use App\Http\Resources\RiwayatTransaksiResource;
use App\Models\DetailTransaksi;
use App\Models\JamOperasional;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Semua angka layar Beranda untuk satu rentang waktu (chip "Hari ini", "Kemarin", "7 hari",
 * "30 hari", "Bulan ini", "Kustom"). Pemilik melihat seluruh toko, kasir hanya transaksinya sendiri.
 */
class BerandaService
{
    public const RENTANG = ['hari_ini', 'kemarin', '7_hari', '30_hari', 'bulan_ini', 'kustom'];

    /** Batas rentang kustom, sama dengan prototype. */
    public const MAKS_HARI_KUSTOM = 90;

    public function data(Pengguna $pengguna, string $rentang, ?string $dari = null, ?string $sampai = null): array
    {
        $periode = $this->periode($rentang, $dari, $sampai);
        $pemilik = $pengguna->peran === 'pemilik';
        $kasirSaja = $pemilik ? null : $pengguna->id_pengguna;

        $transaksi = fn () => $this->transaksi($periode['dari'], $periode['sampai'], $kasirSaja);
        $detail = fn () => DetailTransaksi::whereIn('id_transaksi', $transaksi()->select('id_transaksi'));

        $omzet = (float) $transaksi()->sum('total');
        $jumlah = $transaksi()->count();
        $omzetSebelumnya = (float) $this->transaksi($periode['dari_sebelumnya'], $periode['sampai_sebelumnya'], $kasirSaja)->sum('total');

        $data = [
            'nama_toko' => PengaturanToko::query()->value('nama_toko'),
            'rentang' => $rentang,
            'label' => $periode['label'],
            'dari' => $periode['dari']->toDateString(),
            'sampai' => $periode['sampai']->toDateString(),
            'jumlah_hari' => $periode['jumlah_hari'],
            'omzet' => $omzet,
            'jumlah_transaksi' => $jumlah,
            'item_terjual' => (float) $detail()->sum('qty'),
            'rata_rata_transaksi' => $jumlah ? $omzet / $jumlah : 0.0,
            'rata_rata_harian' => $omzet / $periode['jumlah_hari'],
            'pembanding' => [
                'label' => $periode['label_pembanding'],
                'omzet' => $omzetSebelumnya,
                // Null kalau periode sebelumnya tidak ada penjualan (tidak bisa dibagi nol).
                'persen' => $omzetSebelumnya > 0 ? (int) round(($omzet - $omzetSebelumnya) / $omzetSebelumnya * 100) : null,
            ],
            'grafik' => $periode['jumlah_hari'] === 1
                ? $this->grafikPerJam($periode['dari'], $transaksi)
                : $this->grafikPerHari($periode['dari'], $periode['jumlah_hari'], $transaksi),
            'per_metode' => $this->perMetode($transaksi),
            'terlaris' => $detail()->selectRaw('nama_produk, satuan, SUM(qty) AS qty')
                ->groupBy('nama_produk', 'satuan')->orderByDesc('qty')->limit(3)->get()
                ->map(fn ($d) => ['nama_produk' => $d->nama_produk, 'satuan' => $d->satuan, 'qty' => (float) $d->qty])->all(),
            'transaksi_terbaru' => RiwayatTransaksiResource::collection(
                $transaksi()->with(['kasir:id_pengguna,nama', 'qris'])->withSum('detail', 'qty')
                    ->orderByDesc('waktu')->orderByDesc('id_transaksi')->limit(4)->get()
            )->resolve(),
            'jumlah_stok_menipis' => Produk::whereColumn('stok', '<=', 'stok_minimum')->count(),
        ];

        if ($pemilik) {
            $data['laba'] = (float) $detail()->sum(DB::raw('(harga_jual - harga_beli) * qty'));
            $data['per_kasir'] = $transaksi()
                ->join('pengguna', 'pengguna.id_pengguna', '=', 'transaksi.id_kasir')
                ->selectRaw('pengguna.id_pengguna, pengguna.nama, SUM(transaksi.total) AS total, COUNT(*) AS jumlah')
                ->groupBy('pengguna.id_pengguna', 'pengguna.nama')
                ->orderByDesc('total')->orderBy('pengguna.nama')->get()
                ->map(fn ($k) => ['id_pengguna' => $k->id_pengguna, 'nama' => $k->nama, 'total' => (float) $k->total, 'jumlah' => (int) $k->jumlah])->all();
            $data['stok_menipis'] = ProdukResource::collection(
                Produk::with(['satuan', 'kategori'])->whereColumn('stok', '<=', 'stok_minimum')->orderBy('stok')->get()
            )->resolve();
            $data['segera_kedaluwarsa'] = ProdukResource::collection(
                Produk::with(['satuan', 'kategori'])->whereNotNull('tgl_kedaluwarsa')
                    ->whereDate('tgl_kedaluwarsa', '<=', now()->addDays(30)->toDateString())
                    ->orderBy('tgl_kedaluwarsa')->get()
            )->resolve();
        }

        return $data;
    }

    /**
     * Awal & akhir rentang, beserta periode pembanding dengan panjang yang sama tepat sebelumnya.
     * "Hari ini" dibandingkan dengan kemarin sampai jam yang sama.
     */
    public function periode(string $rentang, ?string $dari = null, ?string $sampai = null): array
    {
        $sekarang = CarbonImmutable::now();
        $hariIni = $sekarang->startOfDay();

        [$awal, $akhir, $label, $labelPembanding] = match ($rentang) {
            'kemarin' => [$hariIni->subDay(), $hariIni->subDay()->endOfDay(), 'Kemarin', '2 hari lalu'],
            '7_hari' => [$hariIni->subDays(6), $sekarang, '7 hari terakhir', '7 hari sebelumnya'],
            '30_hari' => [$hariIni->subDays(29), $sekarang, '30 hari terakhir', '30 hari sebelumnya'],
            'bulan_ini' => [$hariIni->startOfMonth(), $sekarang, 'Bulan ini', 'periode sebelumnya'],
            'kustom' => [
                CarbonImmutable::parse($dari)->startOfDay(),
                CarbonImmutable::parse($sampai)->endOfDay()->min($sekarang),
                CarbonImmutable::parse($dari)->translatedFormat('j M').' – '.CarbonImmutable::parse($sampai)->translatedFormat('j M'),
                'periode sebelumnya',
            ],
            default => [$hariIni, $sekarang, 'Hari ini', 'kemarin di jam yang sama'],
        };

        $jumlahHari = (int) $awal->diffInDays($akhir->startOfDay()) + 1;
        if ($rentang === 'hari_ini') {
            [$dariSebelumnya, $sampaiSebelumnya] = [$awal->subDay(), $akhir->subDay()];
        } else {
            [$dariSebelumnya, $sampaiSebelumnya] = [$awal->subDays($jumlahHari), $awal->subSecond()];
        }

        return [
            'dari' => $awal, 'sampai' => $akhir, 'jumlah_hari' => $jumlahHari,
            'label' => $label, 'label_pembanding' => $labelPembanding,
            'dari_sebelumnya' => $dariSebelumnya, 'sampai_sebelumnya' => $sampaiSebelumnya,
        ];
    }

    private function transaksi(CarbonImmutable $dari, CarbonImmutable $sampai, ?int $idKasir): Builder
    {
        return Transaksi::query()
            ->where('transaksi.status', 'selesai')
            ->whereBetween('transaksi.waktu', [$dari, $sampai])
            ->when($idKasir, fn ($q) => $q->where('transaksi.id_kasir', $idKasir));
    }

    /** Selalu tiga baris (tunai, transfer, qris) supaya legenda di aplikasi tetap lengkap. */
    private function perMetode(callable $transaksi): array
    {
        $hasil = $transaksi()->selectRaw('metode_bayar, SUM(total) AS total, COUNT(*) AS jumlah')
            ->groupBy('metode_bayar')->get()->keyBy('metode_bayar');

        return collect(['tunai', 'transfer', 'qris'])->map(fn ($m) => [
            'metode' => $m,
            'total' => (float) ($hasil[$m]->total ?? 0),
            'jumlah' => (int) ($hasil[$m]->jumlah ?? 0),
        ])->all();
    }

    /** Rentang satu hari: satu batang per jam, dari jam buka sampai jam tutup hari itu. */
    private function grafikPerJam(CarbonImmutable $hari, callable $transaksi): array
    {
        $jadwal = JamOperasional::where('hari', $hari->dayOfWeekIso)->first();
        $buka = $jadwal && $jadwal->buka ? (int) substr($jadwal->jam_buka, 0, 2) : 6;
        $tutup = $jadwal && $jadwal->buka ? (int) ceil($this->menit($jadwal->jam_tutup) / 60) : 21;
        if ($tutup <= $buka) {
            $tutup = 24; // tutup lewat tengah malam
        }

        $perJam = $transaksi()->get(['waktu', 'total'])->groupBy(fn ($t) => (int) $t->waktu->format('G'));
        // Transaksi di luar jadwal (mis. jam diubah) tetap kelihatan.
        if ($perJam->isNotEmpty()) {
            $buka = min($buka, $perJam->keys()->min());
            $tutup = max($tutup, $perJam->keys()->max() + 1);
        }

        return [
            'per' => 'jam',
            'titik' => collect(range($buka, $tutup - 1))->map(fn ($jam) => [
                'mulai' => $hari->setTime($jam, 0)->toIso8601String(),
                'omzet' => (float) ($perJam->get($jam)?->sum('total') ?? 0),
                'jumlah_transaksi' => $perJam->get($jam)?->count() ?? 0,
            ])->all(),
        ];
    }

    private function grafikPerHari(CarbonImmutable $dari, int $jumlahHari, callable $transaksi): array
    {
        $perHari = $transaksi()->selectRaw('DATE(waktu) AS tanggal, SUM(total) AS omzet, COUNT(*) AS jumlah')
            ->groupBy('tanggal')->get()->keyBy('tanggal');

        return [
            'per' => 'hari',
            'titik' => collect(range(0, $jumlahHari - 1))->map(function ($i) use ($dari, $perHari) {
                $tanggal = $dari->addDays($i);
                $baris = $perHari[$tanggal->toDateString()] ?? null;

                return [
                    'mulai' => $tanggal->toIso8601String(),
                    'omzet' => (float) ($baris->omzet ?? 0),
                    'jumlah_transaksi' => (int) ($baris->jumlah ?? 0),
                ];
            })->all(),
        ];
    }

    private function menit(string $jam): int
    {
        [$h, $m] = array_map('intval', explode(':', $jam));

        return $h * 60 + $m;
    }
}
