<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table('produk', key: 'id_produk')]
#[Fillable([
    'id_kategori', 'id_satuan', 'barcode', 'nama_produk', 'foto_url', 'harga_beli',
    'harga_jual', 'stok', 'stok_minimum', 'tgl_kedaluwarsa',
])]
class Produk extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'harga_beli' => 'decimal:2',
            'harga_jual' => 'decimal:2',
            'stok' => 'decimal:2',
            'stok_minimum' => 'decimal:2',
            'tgl_kedaluwarsa' => 'date',
        ];
    }

    protected function fotoUrl(): Attribute
    {
        return Attribute::get(fn (?string $path) => match (true) {
            blank($path) => null,
            str_starts_with($path, 'http') => $path,
            default => url('storage/'.$path),
        });
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'id_kategori');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'id_satuan');
    }

    public function detailTransaksi(): HasMany
    {
        return $this->hasMany(DetailTransaksi::class, 'id_produk');
    }

    public function stokMasuk(): HasMany
    {
        return $this->hasMany(StokMasuk::class, 'id_produk');
    }
}
