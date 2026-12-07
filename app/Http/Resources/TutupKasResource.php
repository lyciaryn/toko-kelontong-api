<?php

namespace App\Http\Resources;

use App\Models\TutupKas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu hasil tutup kas. Angka penjualan adalah catatan saat kas ditutup,
 * jadi tidak berubah walaupun ada transaksi lain setelahnya.
 *
 * jumlah_transaksi hanya ada kalau query memakai ->denganJumlahTransaksi().
 *
 * @mixin TutupKas
 */
class TutupKasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $dihitung = (float) $this->kas_dihitung;
        $modal = (float) $this->modal_awal;
        $qris = (float) $this->penjualan_qris;
        $transfer = (float) $this->penjualan_transfer;

        $rincian = collect($this->rincian_pecahan)
            ->map(fn ($jumlah, $pecahan) => [
                'pecahan' => (int) $pecahan,
                'jumlah' => (int) $jumlah,
                'subtotal' => (int) $pecahan * (int) $jumlah,
            ])
            ->sortByDesc('pecahan')
            ->values();

        return [
            'id_tutup_kas' => $this->id_tutup_kas,
            'tanggal' => $this->tanggal->toDateString(),
            'modal_awal' => $modal,
            'rincian_pecahan' => $rincian,
            'kas_dihitung' => $dihitung,
            'penjualan' => [
                'tunai' => (float) $this->penjualan_tunai,
                'qris' => $qris,
                'transfer' => $transfer,
                'total' => (float) $this->penjualan_tunai + $qris + $transfer,
            ],
            'jumlah_transaksi' => $this->when($this->jumlah_transaksi !== null, fn () => (int) $this->jumlah_transaksi),
            'kas_seharusnya' => (float) $this->kas_seharusnya,
            'selisih' => (float) $this->selisih,
            // Kas bersih = uang yang benar-benar didapat hari ini di laci.
            'kas_bersih' => $dihitung - $modal,
            'omzet' => $dihitung - $modal + $qris + $transfer,
            'catatan' => $this->catatan,
            'ditutup_pada' => $this->created_at->toIso8601String(),
            'ditutup_oleh' => $this->whenLoaded('pengguna', fn () => [
                'id_pengguna' => $this->pengguna->id_pengguna,
                'nama' => $this->pengguna->nama,
            ]),
        ];
    }
}
