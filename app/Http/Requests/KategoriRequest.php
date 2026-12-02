<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KategoriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_kategori' => [
                'required', 'string', 'max:50',
                Rule::unique('kategori', 'nama_kategori')->ignore($this->route('kategori')?->id_kategori, 'id_kategori'),
            ],
            'ikon' => ['nullable', 'string', 'max:30'],
            'warna_penanda' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_kategori.required' => 'Nama kategori wajib diisi.',
            'nama_kategori.unique' => 'Kategori ini sudah ada.',
            'warna_penanda.regex' => 'Warna penanda harus berformat #RRGGBB.',
        ];
    }
}
