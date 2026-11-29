<?php

namespace Database\Factories;

use App\Models\AkunQris;
use App\Models\PengaturanToko;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AkunQris>
 */
class AkunQrisFactory extends Factory
{
    public function definition(): array
    {
        $merchant = 'Toko '.fake()->lastName();
        $kota = fake()->city();
        $nmid = 'ID'.fake()->unique()->numerify('#############');

        return [
            'id_pengaturan' => PengaturanToko::factory(),
            'nama_qris' => 'QRIS '.fake()->randomElement(['Utama', 'Cadangan']),
            'nama_merchant' => $merchant,
            'kota_merchant' => $kota,
            'nmid' => $nmid,
            'payload_qr' => self::payloadQris($merchant, $kota, $nmid),
            'gambar_url' => 'https://placehold.co/400x400/png?text=QRIS',
            'terverifikasi' => true,
            'dipakai_di_kasir' => false,
        ];
    }

    public function dipakai(): static
    {
        return $this->state(['dipakai_di_kasir' => true]);
    }

    /** Payload QRIS statis (format EMV) lengkap dengan CRC16, khusus untuk data dummy. */
    public static function payloadQris(string $merchant, string $kota, string $nmid): string
    {
        $tlv = fn (string $id, string $nilai) => $id.str_pad((string) strlen($nilai), 2, '0', STR_PAD_LEFT).$nilai;

        $payload = $tlv('00', '01')
            .$tlv('01', '11')
            .$tlv('51', $tlv('00', 'ID.CO.QRIS.WWW').$tlv('02', $nmid).$tlv('03', 'UMI'))
            .$tlv('52', '5411')
            .$tlv('53', '360')
            .$tlv('58', 'ID')
            .$tlv('59', substr(strtoupper($merchant), 0, 25))
            .$tlv('60', substr(strtoupper($kota), 0, 15))
            .'6304';

        $crc = 0xFFFF;
        foreach (str_split($payload) as $karakter) {
            $crc ^= ord($karakter) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return $payload.strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
