<?php

namespace App\Services;

use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Keranjang belanja milik tiap kasir, disimpan di cache (bukan tabel)
 * sampai nanti di-checkout menjadi transaksi.
 * Isi cache: [id_produk => qty], urut sesuai waktu produk ditambahkan.
 */
class KeranjangService
{
    private const BERLAKU_JAM = 12;

    public function isi(Pengguna $pengguna): array
    {
        return Cache::get($this->kunci($pengguna), []);
    }

    /**
     * Tambah produk ke keranjang. Kalau produk sudah ada, qty-nya dijumlahkan.
     *
     * @throws ValidationException jika qty tidak sesuai satuan atau melebihi stok
     */
    public function tambah(Pengguna $pengguna, Produk $produk, float $qty): array
    {
        $produk->loadMissing('satuan');

        if (! $produk->satuan->boleh_desimal && floor($qty) != $qty) {
            throw ValidationException::withMessages([
                'qty' => "Qty untuk satuan {$produk->satuan->nama_satuan} harus bilangan bulat.",
            ]);
        }

        $isi = $this->isi($pengguna);
        $qtyBaru = ($isi[$produk->id_produk] ?? 0) + $qty;
        $stok = (float) $produk->stok;

        if ($qtyBaru > $stok) {
            throw ValidationException::withMessages([
                'qty' => sprintf('Stok %s tidak cukup. Tersedia %s %s, di keranjang sudah %s.',
                    $produk->nama_produk, $this->angka($stok), $produk->satuan->singkatan,
                    $this->angka($isi[$produk->id_produk] ?? 0)),
            ]);
        }

        $isi[$produk->id_produk] = $qtyBaru;
        Cache::put($this->kunci($pengguna), $isi, now()->addHours(self::BERLAKU_JAM));

        return $this->ringkasan($isi);
    }

    /** Ubah isi keranjang menjadi daftar item lengkap dengan harga terkini dan total. */
    public function ringkasan(array $isi): array
    {
        $produk = Produk::with('satuan')->whereKey(array_keys($isi))->get()->keyBy('id_produk');

        $items = [];
        foreach ($isi as $idProduk => $qty) {
            $p = $produk->get($idProduk);
            if (! $p) {
                continue; // produk sudah dihapus sejak dimasukkan ke keranjang
            }

            $items[] = [
                'id_produk' => $p->id_produk,
                'nama_produk' => $p->nama_produk,
                'barcode' => $p->barcode,
                'satuan' => $p->satuan->singkatan,
                'harga_jual' => (float) $p->harga_jual,
                'qty' => (float) $qty,
                'subtotal' => round($qty * (float) $p->harga_jual, 2),
                'stok_tersedia' => (float) $p->stok,
            ];
        }

        return [
            'items' => $items,
            'jumlah_item' => count($items),
            'total' => round(array_sum(array_column($items, 'subtotal')), 2),
        ];
    }

    private function kunci(Pengguna $pengguna): string
    {
        return 'keranjang:'.$pengguna->id_pengguna;
    }

    private function angka(float $nilai): string
    {
        return rtrim(rtrim(number_format($nilai, 2, ',', '.'), '0'), ',');
    }
}
