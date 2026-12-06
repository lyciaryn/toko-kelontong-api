<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Tiga saklar metode bayar. Aturan "minimal satu tetap aktif" dicek di controller karena butuh data QRIS. */
class MetodePembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tunai_aktif' => ['required', 'boolean'],
            'transfer_aktif' => ['required', 'boolean'],
            'qris_aktif' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.required' => 'Status semua metode (tunai, transfer, qris) wajib dikirim.',
            '*.boolean' => 'Status metode harus true atau false.',
        ];
    }
}
