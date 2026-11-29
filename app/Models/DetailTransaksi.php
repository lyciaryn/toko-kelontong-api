<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('detail_transaksi', key: 'id_detail', timestamps: false)]
#[Fillable([
    'id_transaksi', 'id_produk', 'nama_produk', 'satuan', 'qty', 'harga_jual', 'harga_beli', 'subtotal',
])]
class DetailTransaksi extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'harga_jual' => 'decimal:2',
            'harga_beli' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class, 'id_transaksi');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'id_produk')->withTrashed();
    }
}
