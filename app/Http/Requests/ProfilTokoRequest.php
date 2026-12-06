<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProfilTokoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_toko' => ['required', 'string', 'min:3', 'max:100'],
            'alamat' => ['required', 'string', 'min:8', 'max:255'],
            // Boleh ditulis "0812-3456-7890" atau "+62 812 3456 7890"; yang dihitung hanya angkanya.
            'no_whatsapp' => [
                'required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s-]*$/',
                function (string $kolom, string $nilai, \Closure $gagal) {
                    if (strlen(preg_replace('/\D/', '', $nilai)) < 10) {
                        $gagal('Nomor WhatsApp minimal 10 angka.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_toko.required' => 'Nama toko wajib diisi.',
            'nama_toko.min' => 'Nama toko minimal 3 huruf.',
            'alamat.required' => 'Alamat wajib diisi.',
            'alamat.min' => 'Tulis alamat lengkap, minimal 8 karakter.',
            'no_whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'no_whatsapp.regex' => 'Nomor WhatsApp hanya boleh berisi angka, spasi, dan tanda hubung.',
        ];
    }
}
