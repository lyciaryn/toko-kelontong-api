<?php

namespace App\Http\Resources;

use App\Models\JamOperasional;
use App\Services\TokoService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Jadwal satu hari. Jam dikirim sebagai "06:00" (MySQL menyimpannya sebagai "06:00:00").
 *
 * @mixin JamOperasional
 */
class JamOperasionalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'hari' => $this->hari,
            'nama_hari' => TokoService::HARI[$this->hari],
            'buka' => (bool) $this->buka,
            'jam_buka' => $this->jam_buka ? substr($this->jam_buka, 0, 5) : null,
            'jam_tutup' => $this->jam_tutup ? substr($this->jam_tutup, 0, 5) : null,
        ];
    }
}
