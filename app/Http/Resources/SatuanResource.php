<?php

namespace App\Http\Resources;

use App\Models\Satuan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Satuan
 */
class SatuanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_satuan' => $this->id_satuan,
            'nama_satuan' => $this->nama_satuan,
            'singkatan' => $this->singkatan,
            'boleh_desimal' => $this->boleh_desimal,
            'jumlah_produk' => $this->produk_count ?? $this->produk()->count(),
        ];
    }
}
