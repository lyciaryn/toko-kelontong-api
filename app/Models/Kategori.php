<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('kategori', key: 'id_kategori', timestamps: false)]
#[Fillable(['nama_kategori', 'ikon', 'warna_penanda'])]
class Kategori extends Model
{
    use HasFactory;

    public function produk(): HasMany
    {
        return $this->hasMany(Produk::class, 'id_kategori');
    }
}
