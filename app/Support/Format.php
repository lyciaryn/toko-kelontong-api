<?php

namespace App\Support;

class Format
{
    /** Jenis isi (Content-Type) untuk berkas unduhan CSV/Excel. */
    public const MIME_BERKAS = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** 73500 → "73.500" */
    public static function rupiah(float|int|string $nilai): string
    {
        return number_format((float) $nilai, 0, ',', '.');
    }

    /** 1.50 → "1,5", 4.00 → "4" */
    public static function angka(float|int|string $nilai): string
    {
        return rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',');
    }
}
