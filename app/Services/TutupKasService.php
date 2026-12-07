<?php

namespace App\Services;

use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Transaksi;
use App\Models\TutupKas;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hitungan tutup kas harian (UC-28).
 *
 * seharusnya = modal awal + penjualan tunai hari itu
 * selisih    = uang fisik di laci − seharusnya
 * QRIS dan transfer tidak masuk laci, jadi hanya ikut dihitung ke omzet.
 */
class TutupKasService
{
    /** Pecahan yang dihitung di laci, dari Rp100.000 sampai Rp500. */
    public const PECAHAN = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500];

    public function __construct(private NotifikasiService $notifikasi) {}

    /**
     * Penjualan selesai pada satu tanggal, dipecah per metode bayar.
     *
     * @return array{tunai: float, qris: float, transfer: float, total: float, jumlah_transaksi: int}
     */
    public function penjualan(Carbon $tanggal): array
    {
        $hari = $tanggal->toDateString();
        $perMetode = Transaksi::selesaiAntara($hari, $hari)
            ->selectRaw('metode_bayar, SUM(total) AS jumlah, COUNT(*) AS banyak')
            ->groupBy('metode_bayar')
            ->get()
            ->keyBy('metode_bayar');

        $jumlah = fn (string $metode) => (float) ($perMetode[$metode]->jumlah ?? 0);

        return [
            'tunai' => $jumlah('tunai'),
            'qris' => $jumlah('qris'),
            'transfer' => $jumlah('transfer'),
            'total' => (float) $perMetode->sum('jumlah'),
            'jumlah_transaksi' => (int) $perMetode->sum('banyak'),
        ];
    }

    /** Modal awal yang diisikan ke form: dari tutup kas terakhir, kalau belum ada pakai bawaan toko. */
    public function modalAwalSaran(): float
    {
        $terakhir = TutupKas::orderByDesc('tanggal')->value('modal_awal');

        return (float) ($terakhir ?? PengaturanToko::value('modal_awal_default') ?? 0);
    }

    /**
     * @param  array<int, int>  $rincian  pecahan => jumlah lembar/keping
     * @return array{kas_dihitung: float, kas_seharusnya: float, selisih: float}
     */
    public function hitung(float $modalAwal, array $rincian, float $penjualanTunai): array
    {
        $dihitung = 0;
        foreach ($rincian as $pecahan => $jumlah) {
            $dihitung += $pecahan * $jumlah;
        }
        $seharusnya = $modalAwal + $penjualanTunai;

        return [
            'kas_dihitung' => (float) $dihitung,
            'kas_seharusnya' => $seharusnya,
            'selisih' => round($dihitung - $seharusnya, 2),
        ];
    }

    /**
     * Simpan tutup kas hari ini. Kalau hari ini sudah ditutup, barisnya ditimpa (hitung ulang).
     *
     * @param  array<int, int>  $rincian
     * @return array{0: TutupKas, 1: bool} tutup kas dan apakah baris baru
     */
    public function simpan(Pengguna $pengguna, float $modalAwal, array $rincian, ?string $catatan): array
    {
        $hariIni = today();

        [$tutupKas, $baru] = DB::transaction(function () use ($pengguna, $modalAwal, $rincian, $catatan, $hariIni) {
            $penjualan = $this->penjualan($hariIni);
            $hasil = $this->hitung($modalAwal, $rincian, $penjualan['tunai']);

            $tutupKas = TutupKas::whereDate('tanggal', $hariIni)->lockForUpdate()->first() ?? new TutupKas;
            $baru = ! $tutupKas->exists;

            $tutupKas->forceFill($hasil + [
                'tanggal' => $hariIni,
                'id_pengguna' => $pengguna->id_pengguna,
                'modal_awal' => $modalAwal,
                // Simpan hanya pecahan yang ada isinya, mis. {"100000": 2, "2000": 3}.
                'rincian_pecahan' => array_filter($rincian),
                'penjualan_tunai' => $penjualan['tunai'],
                'penjualan_qris' => $penjualan['qris'],
                'penjualan_transfer' => $penjualan['transfer'],
                'catatan' => $hasil['selisih'] != 0 ? $catatan : null,
                // Jam tutup kas ikut diperbarui kalau dihitung ulang.
                'created_at' => now(),
            ])->save();

            return [$tutupKas, $baru];
        });

        // Pemilik perlu tahu kalau kasir menutup kas dengan selisih.
        // Kalau pemilik sendiri yang menutup, ia sudah melihatnya di layar.
        if ($tutupKas->selisih != 0 && $pengguna->peran === 'kasir') {
            $this->kirimNotifikasiSelisih($tutupKas, $pengguna);
        }

        return [$tutupKas, $baru];
    }

    /** "Selisih kas lebih Rp6.000" atau "Selisih kas kurang Rp2.000". */
    public static function keteranganSelisih(float $selisih): string
    {
        return ($selisih > 0 ? 'lebih' : 'kurang').' Rp'.Format::rupiah(abs($selisih));
    }

    private function kirimNotifikasiSelisih(TutupKas $tutupKas, Pengguna $pengguna): void
    {
        $nama = strtok($pengguna->nama, ' ');

        $this->notifikasi->kirim(
            'tutup_kas',
            'Selisih kas '.self::keteranganSelisih((float) $tutupKas->selisih),
            sprintf('%s menutup kas: fisik Rp%s, seharusnya Rp%s. Catatan: %s',
                $nama, Format::rupiah($tutupKas->kas_dihitung), Format::rupiah($tutupKas->kas_seharusnya), $tutupKas->catatan),
            'pemilik',
        );
    }
}
