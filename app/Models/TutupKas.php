<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('tutup_kas', key: 'id_tutup_kas')]
#[Fillable([
    'tanggal', 'id_pengguna', 'modal_awal', 'rincian_pecahan', 'kas_dihitung', 'penjualan_tunai',
    'penjualan_qris', 'penjualan_transfer', 'kas_seharusnya', 'selisih', 'catatan',
])]
class TutupKas extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'modal_awal' => 'decimal:2',
            'rincian_pecahan' => 'array',
            'kas_dihitung' => 'decimal:2',
            'penjualan_tunai' => 'decimal:2',
            'penjualan_qris' => 'decimal:2',
            'penjualan_transfer' => 'decimal:2',
            'kas_seharusnya' => 'decimal:2',
            'selisih' => 'decimal:2',
        ];
    }

    /** Tambah kolom jumlah_transaksi: transaksi selesai pada tanggal tutup kas itu. */
    #[Scope]
    protected function denganJumlahTransaksi(Builder $query): void
    {
        $query->select('tutup_kas.*')->selectSub(
            Transaksi::query()
                ->selectRaw('COUNT(*)')
                ->where('status', 'selesai')
                ->whereRaw('DATE(transaksi.waktu) = DATE(tutup_kas.tanggal)'),
            'jumlah_transaksi',
        );
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna');
    }
}
