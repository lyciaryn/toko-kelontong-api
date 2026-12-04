<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\Produk;
use Illuminate\Support\Facades\Cache;

class NotifikasiKedaluwarsaService
{
    private const HARI_SEBELUMNYA = 7;

    public function __construct(private NotifikasiService $notifikasi) {}

    public function periksa(): void
    {
        Cache::lock('notifikasi-kedaluwarsa', 10)->get(function () {
            Produk::whereNotNull('tgl_kedaluwarsa')
                ->whereDate('tgl_kedaluwarsa', '<=', today()->addDays(self::HARI_SEBELUMNYA))
                ->where('stok', '>', 0)
                ->get()
                ->each(fn (Produk $produk) => $this->kirimSekali($produk));
        });
    }

    private function kirimSekali(Produk $produk): void
    {
        $lewat = $produk->tgl_kedaluwarsa->lt(today());
        $tanggal = $produk->tgl_kedaluwarsa->locale('id')->translatedFormat('d F Y');
        $pesan = $lewat
            ? "{$produk->nama_produk} sudah kedaluwarsa sejak {$tanggal}."
            : "{$produk->nama_produk} akan kedaluwarsa pada {$tanggal}.";

        $sudahAda = Notifikasi::where('tipe', 'kedaluwarsa')
            ->where('id_produk', $produk->id_produk)
            ->where('pesan', $pesan)
            ->exists();

        if ($sudahAda) {
            return;
        }

        $this->notifikasi->kirim(
            'kedaluwarsa',
            $lewat ? 'Produk sudah kedaluwarsa' : 'Produk segera kedaluwarsa',
            $pesan,
            'semua',
            ['id_produk' => $produk->id_produk],
        );
    }
}
