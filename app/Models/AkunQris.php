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

#[Table('akun_qris', key: 'id_qris')]
#[Fillable([
    'id_pengaturan', 'nama_qris', 'nama_merchant', 'kota_merchant', 'nmid',
    'payload_qr', 'gambar_url', 'terverifikasi', 'dipakai_di_kasir',
])]
class AkunQris extends Model
{
    use HasFactory, SoftDeletes;

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'terverifikasi' => 'boolean',
            'dipakai_di_kasir' => 'boolean',
        ];
    }

    /** Di database tersimpan path relatif (qris/xxx.png); keluar sebagai URL lengkap. */
    protected function gambarUrl(): Attribute
    {
        return Attribute::get(fn (?string $path) => match (true) {
            blank($path) => null,
            str_starts_with($path, 'http') => $path,
            default => url('storage/'.$path),
        });
    }

    public function pengaturan(): BelongsTo
    {
        return $this->belongsTo(PengaturanToko::class, 'id_pengaturan');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'id_qris');
    }
}
