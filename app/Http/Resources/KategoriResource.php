<?php

namespace App\Http\Resources;

use App\Models\Kategori;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Kategori
 */
class KategoriResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_kategori' => $this->id_kategori,
            'nama_kategori' => $this->nama_kategori,
            'ikon' => $this->ikon,
            'warna_penanda' => $this->warna_penanda,
            'jumlah_produk' => $this->produk_count ?? $this->produk()->count(),
        ];
    }
}
