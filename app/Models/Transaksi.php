<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('transaksi', key: 'id_transaksi', timestamps: false)]
#[Fillable([
    'no_transaksi', 'id_kasir', 'id_qris', 'waktu', 'metode_bayar', 'total', 'uang_diterima',
    'kembalian', 'dana_dikonfirmasi', 'catatan', 'status', 'dibatalkan_pada', 'alasan_batal',
])]
class Transaksi extends Model
{
    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'total' => 'decimal:2',
            'uang_diterima' => 'decimal:2',
            'kembalian' => 'decimal:2',
            'dana_dikonfirmasi' => 'boolean',
            'dibatalkan_pada' => 'datetime',
        ];
    }

    public function scopeSelesaiAntara($query, string $dari, string $sampai)
    {
        return $query->where('status', 'selesai')
            ->whereBetween('waktu', [$dari.' 00:00:00', $sampai.' 23:59:59']);
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_kasir');
    }

    public function qris(): BelongsTo
    {
        return $this->belongsTo(AkunQris::class, 'id_qris')->withTrashed();
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailTransaksi::class, 'id_transaksi');
    }
}
