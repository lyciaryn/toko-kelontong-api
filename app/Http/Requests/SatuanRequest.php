<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SatuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_satuan' => [
                'required', 'string', 'max:20',
                Rule::unique('satuan', 'nama_satuan')->ignore($this->route('satuan')?->id_satuan, 'id_satuan'),
            ],
            'singkatan' => ['required', 'string', 'max:10'],
            'boleh_desimal' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_satuan.required' => 'Nama satuan wajib diisi.',
            'nama_satuan.unique' => 'Satuan ini sudah ada.',
            'singkatan.required' => 'Singkatan wajib diisi.',
            'boleh_desimal.required' => 'Pilih apakah satuan ini boleh berdesimal.',
        ];
    }
}
