<?php

namespace App\Http\Resources;

use App\Models\PengaturanToko;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bagian "profil" dari tabel pengaturan_toko. Kolom lain (metode bayar, batas transaksi,
 * modal awal) punya layarnya sendiri, jadi tidak ikut dikirim di sini.
 *
 * @mixin PengaturanToko
 */
class ProfilTokoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'nama_toko' => $this->nama_toko,
            'alamat' => $this->alamat,
            'no_whatsapp' => $this->no_whatsapp,
            'logo_url' => $this->logo_url,
            'diperbarui_pada' => $this->updated_at?->toIso8601String(),
        ];
    }
}
