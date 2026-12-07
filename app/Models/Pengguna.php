<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Table('pengguna', key: 'id_pengguna')]
#[Fillable([
    'dibuat_oleh', 'nama', 'email', 'no_hp', 'password_hash', 'peran', 'status',
    'gagal_login', 'terkunci_sampai', 'preferensi_notifikasi',
])]
#[Hidden(['password_hash'])]
class Pengguna extends Authenticatable
{
    use HasApiTokens, HasFactory;

    public const PREF_NOTIF_DEFAULT = [
        'stok_menipis' => true,
        'kedaluwarsa' => true,
        'transaksi_besar' => true,
        'tutup_kas' => true,
        // Pemilik: 3 kali gagal masuk, akun kasir dibuat/diaktifkan/dinonaktifkan, impor dengan baris gagal.
        'keamanan' => true,
        'akun_kasir' => true,
        'impor' => true,
        // Kasir: harga jual diubah pemilik, metode bayar/QRIS diubah pemilik.
        'perubahan_harga' => true,
        'pembayaran' => true,
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'gagal_login' => 'integer',
            'terkunci_sampai' => 'datetime',
            'preferensi_notifikasi' => 'array',
        ];
    }

    /** Kolom password di tabel ini bernama password_hash. */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** Tabel pengguna tidak punya kolom remember_token. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'id_kasir');
    }

    public function stokMasuk(): HasMany
    {
        return $this->hasMany(StokMasuk::class, 'id_pengguna');
    }

    public function tutupKas(): HasMany
    {
        return $this->hasMany(TutupKas::class, 'id_pengguna');
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'id_pengguna');
    }
}
