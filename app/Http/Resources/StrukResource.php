<?php

namespace App\Http\Resources;

use App\Models\DetailTransaksi;
use App\Models\PengaturanToko;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transaksi dalam bentuk struk (layar sukses & "Lihat struk").
 *
 * @mixin Transaksi
 */
class StrukResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['detail', 'kasir', 'qris']);
        $toko = PengaturanToko::first();

        return [
            'id_transaksi' => $this->id_transaksi,
            'no_transaksi' => $this->no_transaksi,
            'waktu' => $this->waktu->toIso8601String(),
            'status' => $this->status,
            'toko' => [
                'nama_toko' => $toko?->nama_toko,
                'alamat' => $toko?->alamat,
                'no_whatsapp' => $toko?->no_whatsapp,
                'logo_url' => $toko?->logo_url,
            ],
            'kasir' => [
                'id_pengguna' => $this->kasir->id_pengguna,
                'nama' => $this->kasir->nama,
            ],
            'items' => $this->detail->map(fn (DetailTransaksi $d) => [
                'id_produk' => $d->id_produk,
                'nama_produk' => $d->nama_produk,
                'satuan' => $d->satuan,
                'qty' => (float) $d->qty,
                'harga_jual' => (float) $d->harga_jual,
                'subtotal' => (float) $d->subtotal,
            ]),
            'jumlah_item' => (float) $this->detail->sum('qty'),
            'total' => (float) $this->total,
            'metode_bayar' => $this->metode_bayar,
            'nama_qris' => $this->qris?->nama_qris,
            'uang_diterima' => (float) $this->uang_diterima,
            'kembalian' => (float) $this->kembalian,
            'catatan' => $this->catatan,
            'laba_kotor' => $this->when($request->user()?->peran === 'pemilik', fn () => (float) $this->detail
                ->sum(fn (DetailTransaksi $d) => ((float) $d->harga_jual - (float) $d->harga_beli) * (float) $d->qty)),
        ];
    }
}
