<?php

namespace App\Http\Requests;

use App\Services\TokoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Body PUT /api/toko/jam-operasional: jadwal lengkap Senin sampai Minggu sekaligus.
 * Jam tutup yang lebih awal dari jam buka berarti toko buka sampai lewat tengah malam.
 */
class JamOperasionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jadwal' => ['required', 'array', 'size:7'],
            'jadwal.*.hari' => ['required', 'integer', 'between:1,7', 'distinct'],
            'jadwal.*.buka' => ['required', 'boolean'],
            // Hari libur boleh tetap membawa jam lamanya, supaya saat dibuka lagi jamnya tidak hilang.
            'jadwal.*.jam_buka' => ['nullable', 'required_if_accepted:jadwal.*.buka', 'date_format:H:i'],
            'jadwal.*.jam_tutup' => ['nullable', 'required_if_accepted:jadwal.*.buka', 'date_format:H:i', 'different:jadwal.*.jam_buka'],
        ];
    }

    public function messages(): array
    {
        return [
            'jadwal.required' => 'Jadwal wajib diisi.',
            'jadwal.size' => 'Kirim jadwal lengkap untuk 7 hari, Senin sampai Minggu.',
            'jadwal.*.hari.between' => 'Hari harus 1 (Senin) sampai 7 (Minggu).',
            'jadwal.*.hari.distinct' => 'Setiap hari hanya boleh muncul sekali.',
            'jadwal.*.jam_buka.required_if_accepted' => 'Isi :attribute.',
            'jadwal.*.jam_tutup.required_if_accepted' => 'Isi :attribute.',
            'jadwal.*.jam_buka.date_format' => ':Attribute harus berformat JJ:MM, contoh 06:00.',
            'jadwal.*.jam_tutup.date_format' => ':Attribute harus berformat JJ:MM, contoh 21:30.',
            'jadwal.*.jam_tutup.different' => 'Jam buka dan jam tutup tidak boleh sama.',
        ];
    }

    /** Nama kolom di pesan error memakai nama harinya, misalnya "jam buka Senin". */
    public function attributes(): array
    {
        $nama = [];
        foreach ((array) $this->input('jadwal', []) as $i => $baris) {
            $hari = TokoService::HARI[(int) ($baris['hari'] ?? 0)] ?? 'hari ke-'.($i + 1);
            $nama["jadwal.$i.jam_buka"] = "jam buka $hari";
            $nama["jadwal.$i.jam_tutup"] = "jam tutup $hari";
        }

        return $nama;
    }

    /** Aturan yang melihat beberapa hari sekaligus, dicek setelah aturan per kolom lolos. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $jadwal = collect($this->input('jadwal'));

            if (! $jadwal->contains(fn ($baris) => filter_var($baris['buka'], FILTER_VALIDATE_BOOLEAN))) {
                $validator->errors()->add('jadwal', 'Minimal satu hari harus buka, kalau tidak transaksi tidak pernah bisa dicatat.');

                return;
            }

            // Toko yang tutup lewat tengah malam tidak boleh masih buka saat jam buka hari berikutnya.
            $perHari = $jadwal->keyBy('hari');
            foreach ($jadwal as $i => $baris) {
                if (! filter_var($baris['buka'], FILTER_VALIDATE_BOOLEAN) || $baris['jam_tutup'] > $baris['jam_buka']) {
                    continue;
                }

                $hariBerikut = $baris['hari'] % 7 + 1;
                $besok = $perHari->get($hariBerikut);
                if ($besok && filter_var($besok['buka'], FILTER_VALIDATE_BOOLEAN) && $baris['jam_tutup'] > $besok['jam_buka']) {
                    $validator->errors()->add("jadwal.$i.jam_tutup", sprintf(
                        'Tutup %s melewati jam buka %s (%s).',
                        str_replace(':', '.', $baris['jam_tutup']),
                        TokoService::HARI[$hariBerikut],
                        str_replace(':', '.', $besok['jam_buka']),
                    ));
                }
            }
        }];
    }
}
