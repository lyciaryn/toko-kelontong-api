<?php

namespace App\Http\Resources;

use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris di layar Riwayat: nomor, jam, jumlah item, kasir, total, metode.
 * Detail lengkap (item per item) tetap lewat StrukResource di GET /api/transaksi/{id}.
 *
 * Butuh query dengan ->with(['kasir:id_pengguna,nama', 'qris']) dan ->withSum('detail', 'qty').
 *
 * @mixin Transaksi
 */
class RiwayatTransaksiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_transaksi' => $this->id_transaksi,
            'no_transaksi' => $this->no_transaksi,
            'waktu' => $this->waktu->toIso8601String(),
            'total' => (float) $this->total,
            'metode_bayar' => $this->metode_bayar,
            'nama_qris' => $this->qris?->nama_qris,
            'jumlah_item' => (float) $this->detail_sum_qty,
            'kasir' => [
                'id_pengguna' => $this->kasir->id_pengguna,
                'nama' => $this->kasir->nama,
            ],
        ];
    }
}
