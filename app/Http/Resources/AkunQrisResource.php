<?php

namespace App\Http\Resources;

use App\Models\AkunQris;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AkunQris */
class AkunQrisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_qris' => $this->id_qris,
            'nama_qris' => $this->nama_qris,
            'nama_merchant' => $this->nama_merchant,
            'kota_merchant' => $this->kota_merchant,
            'nmid' => $this->nmid,
            'payload_qr' => $this->payload_qr,
            'gambar_url' => $this->gambar_url,
            'terverifikasi' => $this->terverifikasi,
            'dipakai_di_kasir' => $this->dipakai_di_kasir,
            'dibuat_pada' => $this->created_at?->toIso8601String(),
        ];
    }
}
