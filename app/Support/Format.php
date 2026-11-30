<?php

namespace App\Support;

class Format
{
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
