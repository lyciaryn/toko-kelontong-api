<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('jam_operasional', key: 'id_jam')]
#[Fillable(['id_pengaturan', 'hari', 'buka', 'jam_buka', 'jam_tutup'])]
class JamOperasional extends Model
{
    const CREATED_AT = null;

    protected function casts(): array
    {
        return [
            'hari' => 'integer',
            'buka' => 'boolean',
        ];
    }

    public function pengaturan(): BelongsTo
    {
        return $this->belongsTo(PengaturanToko::class, 'id_pengaturan');
    }
}
