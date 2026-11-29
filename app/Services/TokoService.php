<?php

namespace App\Services;

use App\Models\AkunQris;
use App\Models\JamOperasional;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Status buka/tutup toko dan metode pembayaran yang aktif. */
class TokoService
{
    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    public const METODE = ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'];

    /**
     * @return array{buka: bool, dipaksa: bool, tutup_pada: ?string, buka_lagi_pada: ?string, keterangan: string, pesan_tutup: ?string}
     */
    public function status(?Carbon $sekarang = null): array
    {
        $sekarang ??= now();
        $jadwal = JamOperasional::all()->keyBy('hari');
        $hariIni = $sekarang->copy()->startOfDay();

        // Jendela hari kemarin dicek juga, untuk toko yang tutup lewat tengah malam.
        $aktif = null;
        foreach ([-1, 0] as $geser) {
            $w = $this->jendela($jadwal, $hariIni->copy()->addDays($geser));
            if ($w && $sekarang->gte($w[0]) && $sekarang->lt($w[1])) {
                $aktif = $w;
                break;
            }
        }

        $paksa = config('toko.paksa_status');
        if ($paksa === 'buka') {
            return $this->hasil(true, true, null, null, $sekarang);
        }

        $mulaiCari = ($paksa === 'tutup') ? 1 : 0;
        $berikut = null;
        if (! $aktif || $paksa === 'tutup') {
            for ($k = $mulaiCari; $k <= 8; $k++) {
                $w = $this->jendela($jadwal, $hariIni->copy()->addDays($k));
                if ($w && $w[0]->gt($sekarang)) {
                    $berikut = $w[0];
                    break;
                }
            }
        }

        if ($paksa === 'tutup') {
            return $this->hasil(false, true, null, $berikut, $sekarang);
        }

        return $this->hasil((bool) $aktif, false, $aktif[1] ?? null, $aktif ? null : $berikut, $sekarang);
    }

    public function buka(): bool
    {
        return $this->status()['buka'];
    }

    /** Hentikan request dengan 423 jika toko sedang tutup. */
    public function pastikanBuka(): void
    {
        $status = $this->status();

        if (! $status['buka']) {
            throw new HttpResponseException(response()->json([
                'message' => $status['pesan_tutup'],
                'data' => $status,
            ], 423));
        }
    }

    public function metodeBayar(?Pengguna $pengguna = null): array
    {
        $pengaturan = PengaturanToko::firstOrFail();
        $qris = AkunQris::where('dipakai_di_kasir', true)->first();

        $aktif = [
            'tunai' => $pengaturan->tunai_aktif,
            'transfer' => $pengaturan->transfer_aktif,
            'qris' => $pengaturan->qris_aktif && $qris !== null,
        ];

        $hasil = [];
        foreach (self::METODE as $kode => $nama) {
            $hasil[$kode] = [
                'nama' => $nama,
                'aktif' => $aktif[$kode],
                'pesan' => $aktif[$kode] ? null : ($kode === 'qris' && $pengaturan->qris_aktif
                    ? 'Belum ada QRIS yang aktif.'
                    : "Pembayaran {$nama} sedang dimatikan pemilik."),
            ];
        }

        $hasil['qris']['akun'] = $qris ? [
            'id_qris' => $qris->id_qris,
            'nama_qris' => $qris->nama_qris,
            'nama_merchant' => $qris->nama_merchant,
            'kota_merchant' => $qris->kota_merchant,
            'nmid' => $qris->nmid,
            'payload_qr' => $qris->payload_qr,
            'gambar_url' => $qris->gambar_url,
        ] : null;

        $mati = array_values(array_map(fn ($k) => self::METODE[$k], array_keys(array_filter($aktif, fn ($a) => ! $a))));
        $hasil['keterangan_nonaktif'] = $mati
            ? implode(' & ', $mati).' sedang tidak aktif. '.($pengguna?->peran === 'pemilik'
                ? 'Atur di Pengaturan › Pembayaran.'
                : 'Pemilik mengaturnya di Pengaturan.')
            : null;

        return $hasil;
    }

    /** @throws ValidationException jika metode sedang dimatikan pemilik */
    public function pastikanMetodeAktif(string $metode): void
    {
        $info = $this->metodeBayar()[$metode] ?? null;

        if (! $info || ! $info['aktif']) {
            throw ValidationException::withMessages([
                'metode_bayar' => 'Metode '.(self::METODE[$metode] ?? $metode).' baru saja dimatikan pemilik. Pilih metode lain.',
            ]);
        }
    }

    /** @return array{0: Carbon, 1: Carbon}|null */
    private function jendela($jadwal, Carbon $hari): ?array
    {
        $j = $jadwal->get($hari->dayOfWeekIso);
        if (! $j || ! $j->buka || ! $j->jam_buka || ! $j->jam_tutup) {
            return null;
        }

        $buka = $hari->copy()->setTimeFromTimeString($j->jam_buka);
        $tutup = $hari->copy()->setTimeFromTimeString($j->jam_tutup);
        if ($tutup->lte($buka)) {
            $tutup->addDay();
        }

        return [$buka, $tutup];
    }

    private function hasil(bool $buka, bool $dipaksa, ?Carbon $tutupPada, ?Carbon $bukaLagi, Carbon $sekarang): array
    {
        if ($buka) {
            $keterangan = $dipaksa ? 'Buka (dipaksa)' : 'Buka · tutup '.$this->kapan($tutupPada, $sekarang);
        } else {
            $keterangan = ($dipaksa ? 'Tutup (dipaksa)' : 'Tutup')
                .($bukaLagi ? ' · buka lagi '.$this->kapan($bukaLagi, $sekarang) : ' · belum ada jadwal buka');
        }

        return [
            'buka' => $buka,
            'dipaksa' => $dipaksa,
            'tutup_pada' => $tutupPada?->toIso8601String(),
            'buka_lagi_pada' => $bukaLagi?->toIso8601String(),
            'keterangan' => $keterangan,
            'pesan_tutup' => $buka ? null : 'Toko sedang tutup. '.($bukaLagi
                ? 'Transaksi baru bisa dicatat lagi '.$this->kapan($bukaLagi, $sekarang).'.'
                : 'Belum ada jadwal buka.'),
        ];
    }

    /** "pukul 06.00", "besok 06.00", atau "Senin 06.00". */
    private function kapan(Carbon $waktu, Carbon $sekarang): string
    {
        $selisihHari = (int) $sekarang->copy()->startOfDay()->diffInDays($waktu->copy()->startOfDay());
        $jam = $waktu->format('H.i');

        return match ($selisihHari) {
            0 => "pukul {$jam}",
            1 => "besok {$jam}",
            default => self::HARI[$waktu->dayOfWeekIso]." {$jam}",
        };
    }
}
