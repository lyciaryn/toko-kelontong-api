<?php

namespace App\Http\Resources;

use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Produk
 */
class ProdukResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $stok = (float) $this->stok;
        $minimum = (float) $this->stok_minimum;
        $diKeranjang = (float) ($this->qty_di_keranjang ?? 0);

        return [
            'id_produk' => $this->id_produk,
            'nama_produk' => $this->nama_produk,
            'barcode' => $this->barcode,
            'foto_url' => $this->foto_url,
            'harga_jual' => (float) $this->harga_jual,
            'harga_beli' => $this->when($request->user()?->peran === 'pemilik', fn () => (float) $this->harga_beli),
            'stok' => $stok,
            'stok_minimum' => $minimum,
            'stok_habis' => $stok <= 0,
            'stok_menipis' => $stok > 0 && $stok <= $minimum,
            'qty_di_keranjang' => $diKeranjang,
            'tersedia' => max(0, $stok - $diKeranjang),
            'terjual_30_hari' => $this->when(isset($this->terjual_30_hari), fn () => (float) $this->terjual_30_hari),
            'peringkat_terlaris' => $this->when(isset($this->terjual_30_hari), fn () => $this->peringkat_terlaris),
            'tgl_kedaluwarsa' => $this->tgl_kedaluwarsa?->toDateString(),
            'satuan' => $this->whenLoaded('satuan', fn () => [
                'id_satuan' => $this->satuan->id_satuan,
                'nama_satuan' => $this->satuan->nama_satuan,
                'singkatan' => $this->satuan->singkatan,
                'boleh_desimal' => $this->satuan->boleh_desimal,
            ]),
            'kategori' => $this->whenLoaded('kategori', fn () => [
                'id_kategori' => $this->kategori->id_kategori,
                'nama_kategori' => $this->kategori->nama_kategori,
                'warna_penanda' => $this->kategori->warna_penanda,
            ]),
        ];
    }
}
