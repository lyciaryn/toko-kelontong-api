<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('pengaturan_toko', key: 'id_pengaturan')]
#[Fillable([
    'nama_toko', 'alamat', 'no_whatsapp', 'logo_url', 'stok_minimum_default',
    'batas_transaksi_besar', 'modal_awal_default', 'tunai_aktif', 'transfer_aktif', 'qris_aktif',
])]
class PengaturanToko extends Model
{
    use HasFactory;

    const CREATED_AT = null;

    protected function casts(): array
    {
        return [
            'stok_minimum_default' => 'decimal:2',
            'batas_transaksi_besar' => 'decimal:2',
            'modal_awal_default' => 'decimal:2',
            'tunai_aktif' => 'boolean',
            'transfer_aktif' => 'boolean',
            'qris_aktif' => 'boolean',
        ];
    }

    /** Di database tersimpan path relatif (toko/xxx.jpg); keluar sebagai URL lengkap. */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (?string $path) => match (true) {
            blank($path) => null,
            str_starts_with($path, 'http') => $path,
            default => url('storage/'.$path),
        });
    }

    public function jamOperasional(): HasMany
    {
        return $this->hasMany(JamOperasional::class, 'id_pengaturan');
    }

    public function akunQris(): HasMany
    {
        return $this->hasMany(AkunQris::class, 'id_pengaturan');
    }
}
