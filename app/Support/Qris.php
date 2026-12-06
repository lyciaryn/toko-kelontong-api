<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Membaca isi kode QRIS (format EMVCo): susunan TLV = 2 digit ID, 2 digit panjang, lalu nilainya.
 * Contoh: "5904TOKO" berarti ID 59 (nama merchant), panjang 4, nilai "TOKO".
 * Empat karakter terakhir adalah CRC16 dari seluruh isi sebelumnya (termasuk "6304").
 */
class Qris
{
    /**
     * @return array{nama_merchant: string, kota_merchant: string, nmid: string}
     *
     * @throws InvalidArgumentException dengan pesan yang bisa langsung ditampilkan ke pengguna
     */
    public static function baca(string $payload): array
    {
        $payload = trim($payload);

        // Setiap QR pembayaran EMV diawali "000201" (ID 00, panjang 02, versi 01).
        if (! str_starts_with($payload, '000201')) {
            throw new InvalidArgumentException('Kode QR ini bukan QRIS.');
        }

        if (strlen($payload) < 12 || substr($payload, -8, 4) !== '6304'
            || self::crc16(substr($payload, 0, -4)) !== strtoupper(substr($payload, -4))) {
            throw new InvalidArgumentException('Kode QRIS tidak terbaca utuh (checksum tidak cocok). Coba foto yang lebih jelas.');
        }

        $tag = self::pecah($payload);

        // ID 01: "11" = statis (bisa dipakai berkali-kali), "12" = dinamis (sekali bayar).
        if (($tag['01'] ?? '11') === '12') {
            throw new InvalidArgumentException('Ini QRIS dinamis yang hanya berlaku untuk sekali bayar. Pasang QRIS statis dari bank atau e-wallet.');
        }

        // Info akun merchant ada di ID 26 sampai 51. Yang milik jaringan QRIS berisi
        // "ID.CO.QRIS.WWW" di sub-ID 00, dan NMID-nya di sub-ID 02.
        $nmid = null;
        $adaQris = false;
        for ($id = 26; $id <= 51; $id++) {
            $sub = self::pecah($tag[(string) $id] ?? '');
            if (stripos($sub['00'] ?? '', 'QRIS') !== false) {
                $adaQris = true;
                $nmid ??= $sub['02'] ?? null;
            }
        }

        if (! $adaQris) {
            throw new InvalidArgumentException('Kode QR ini bukan QRIS.');
        }

        $nmid = strtoupper((string) $nmid);
        if (! preg_match('/^ID\d{10,15}$/', $nmid)) {
            throw new InvalidArgumentException('NMID tidak ditemukan di kode QRIS ini.');
        }

        return [
            'nama_merchant' => trim($tag['59'] ?? '') ?: 'Merchant',
            'kota_merchant' => trim($tag['60'] ?? '') ?: '-',
            'nmid' => $nmid,
        ];
    }

    /** CRC16-CCITT (polinomial 0x1021, awal 0xFFFF), ditulis 4 huruf hex besar. */
    public static function crc16(string $teks): string
    {
        $crc = 0xFFFF;
        foreach (str_split($teks) as $karakter) {
            $crc ^= ord($karakter) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /** @return array<string, string> ID => nilai. Berhenti diam-diam kalau panjangnya tidak masuk akal. */
    private static function pecah(string $tlv): array
    {
        $hasil = [];
        $i = 0;
        while ($i + 4 <= strlen($tlv)) {
            $id = substr($tlv, $i, 2);
            $panjang = substr($tlv, $i + 2, 2);
            if (! ctype_digit($panjang) || $i + 4 + (int) $panjang > strlen($tlv)) {
                break;
            }
            $hasil[$id] = substr($tlv, $i + 4, (int) $panjang);
            $i += 4 + (int) $panjang;
        }

        return $hasil;
    }
}
