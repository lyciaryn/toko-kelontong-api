<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('stok_masuk', key: 'id_stok_masuk', timestamps: false)]
#[Fillable([
    'id_produk', 'id_pengguna', 'id_satuan_kemasan', 'jumlah_kemasan', 'isi_per_kemasan',
    'harga_per_kemasan', 'qty_masuk', 'harga_beli_satuan', 'nama_supplier', 'waktu',
])]
class StokMasuk extends Model
{
    protected function casts(): array
    {
        return [
            'jumlah_kemasan' => 'integer',
            'isi_per_kemasan' => 'decimal:2',
            'harga_per_kemasan' => 'decimal:2',
            'qty_masuk' => 'decimal:2',
            'harga_beli_satuan' => 'decimal:2',
            'waktu' => 'datetime',
        ];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'id_produk')->withTrashed();
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna');
    }

    public function satuanKemasan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'id_satuan_kemasan');
    }
}
