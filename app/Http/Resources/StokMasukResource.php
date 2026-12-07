<?php

namespace App\Http\Resources;

use App\Models\StokMasuk;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris "Riwayat isi stok". kemasan bernilai null kalau stok diisi per satuan.
 *
 * Butuh query dengan ->with(['satuanKemasan', 'pengguna:id_pengguna,nama']).
 *
 * @mixin StokMasuk
 */
class StokMasukResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $perKemasan = $this->jumlah_kemasan !== null;
        $hargaKemasan = $this->harga_per_kemasan !== null ? (float) $this->harga_per_kemasan : null;

        return [
            'id_stok_masuk' => $this->id_stok_masuk,
            'waktu' => $this->waktu->toIso8601String(),
            'cara' => $perKemasan ? 'kemasan' : 'satuan',
            'qty_masuk' => (float) $this->qty_masuk,
            'harga_beli_satuan' => (float) $this->harga_beli_satuan,
            // Kalau harga dus diisi, total belanja = harga dus × jumlah dus (bukan hasil pembulatan per satuan).
            'total_belanja' => $hargaKemasan !== null
                ? $hargaKemasan * $this->jumlah_kemasan
                : round((float) $this->qty_masuk * (float) $this->harga_beli_satuan, 2),
            'kemasan' => $perKemasan ? [
                'id_satuan' => $this->id_satuan_kemasan,
                'nama_satuan' => $this->satuanKemasan?->nama_satuan,
                'singkatan' => $this->satuanKemasan?->singkatan,
                'jumlah' => $this->jumlah_kemasan,
                'isi' => (float) $this->isi_per_kemasan,
                'harga' => $hargaKemasan,
            ] : null,
            'nama_supplier' => $this->nama_supplier,
            'dicatat_oleh' => $this->whenLoaded('pengguna', fn () => [
                'id_pengguna' => $this->pengguna->id_pengguna,
                'nama' => $this->pengguna->nama,
            ]),
        ];
    }
}
