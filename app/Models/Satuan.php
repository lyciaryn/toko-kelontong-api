<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('satuan', key: 'id_satuan', timestamps: false)]
#[Fillable(['nama_satuan', 'singkatan', 'boleh_desimal'])]
class Satuan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'boleh_desimal' => 'boolean',
        ];
    }

    public function produk(): HasMany
    {
        return $this->hasMany(Produk::class, 'id_satuan');
    }
}
