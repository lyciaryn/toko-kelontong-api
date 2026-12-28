<?php

namespace App\Http\Requests;

use App\Services\TutupKasService;
use App\Support\Format;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Form tutup kas: modal awal, jumlah lembar/keping per pecahan, dan catatan.
 *
 * Contoh rincian_pecahan: [{"pecahan": 100000, "jumlah": 2}, {"pecahan": 2000, "jumlah": 3}]
 */
class TutupKasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'modal_awal' => ['required', 'integer', 'min:0', 'max:99999999'],
            'rincian_pecahan' => ['present', 'array', 'max:'.count(TutupKasService::PECAHAN)],
            'rincian_pecahan.*.pecahan' => ['required', 'integer', 'distinct', Rule::in(TutupKasService::PECAHAN)],
            'rincian_pecahan.*.jumlah' => ['required', 'integer', 'min:0', 'max:9999'],
            'catatan' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'modal_awal.required' => 'Isi modal awal (boleh 0).',
            'modal_awal.integer' => 'Modal awal harus angka rupiah tanpa koma.',
            'modal_awal.min' => 'Modal awal tidak boleh minus.',
            'rincian_pecahan.*.pecahan.in' => 'Pecahan tidak dikenal.',
            'rincian_pecahan.*.pecahan.distinct' => 'Pecahan yang sama dikirim dua kali.',
            'rincian_pecahan.*.jumlah.min' => 'Jumlah lembar tidak boleh minus.',
            'catatan.max' => 'Catatan maksimal 120 karakter.',
        ];
    }

    /** Aturan yang butuh penjualan hari ini: uang wajib dihitung, selisih wajib diberi catatan. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $kas = app(TutupKasService::class);
            $hasil = $kas->hitung($this->modalAwal(), $this->rincian(), $kas->penjualan(today())['tunai']);

            if ($hasil['kas_dihitung'] == 0 && $hasil['kas_seharusnya'] > 0) {
                $validator->errors()->add('rincian_pecahan', 'Hitung dulu uang di laci per pecahan.');
            } elseif ($hasil['selisih'] != 0 && blank($this->catatan())) {
                $validator->errors()->add('catatan', 'Ada selisih Rp'.Format::rupiah(abs($hasil['selisih'])).'. Tulis penyebabnya.');
            }
        }];
    }

    public function modalAwal(): float
    {
        return (float) $this->integer('modal_awal');
    }

    /** @return array<int, int> pecahan => jumlah */
    public function rincian(): array
    {
        $rincian = [];
        foreach ($this->input('rincian_pecahan', []) as $baris) {
            $rincian[(int) $baris['pecahan']] = (int) $baris['jumlah'];
        }
        krsort($rincian);

        return $rincian;
    }

    public function catatan(): ?string
    {
        $catatan = trim((string) $this->input('catatan'));

        return $catatan === '' ? null : $catatan;
    }
}
