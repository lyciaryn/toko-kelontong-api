<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\Pengguna;

/** Membuat notifikasi untuk pengguna sesuai preferensi_notifikasi masing-masing. */
class NotifikasiService
{
    /** Tipe notifikasi → kunci di preferensi_notifikasi. */
    private const PREFERENSI = [
        'stok_habis' => 'stok_menipis',
        'stok_menipis' => 'stok_menipis',
        'kedaluwarsa' => 'kedaluwarsa',
        'transaksi_besar' => 'transaksi_besar',
        'tutup_kas' => 'tutup_kas',
        'keamanan' => 'keamanan',
        'akun_kasir' => 'akun_kasir',
        'impor' => 'impor',
        'perubahan_harga' => 'perubahan_harga',
        'pembayaran' => 'pembayaran',
    ];

    /**
     * @param  'semua'|'pemilik'|'kasir'  $untuk
     * @param  array{id_produk?: int, id_transaksi?: int}  $relasi
     */
    public function kirim(string $tipe, string $judul, string $pesan, string $untuk, array $relasi = []): void
    {
        $kunci = self::PREFERENSI[$tipe] ?? null;

        Pengguna::where('status', 'aktif')
            ->when($untuk !== 'semua', fn ($q) => $q->where('peran', $untuk))
            ->get()
            ->filter(fn (Pengguna $p) => ! $kunci || ($p->preferensi_notifikasi[$kunci] ?? true))
            ->each(fn (Pengguna $p) => Notifikasi::create($relasi + [
                'id_pengguna' => $p->id_pengguna,
                'tipe' => $tipe,
                'judul' => $judul,
                'pesan' => $pesan,
            ]));
    }
}
