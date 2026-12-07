<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Dua aturan toko di Pengaturan: stok minimum bawaan produk baru dan batas transaksi besar. */
class AturanTokoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stok_minimum_default' => ['required', 'numeric', 'min:0', 'max:99999'],
            'batas_transaksi_besar' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'stok_minimum_default.required' => 'Stok minimum bawaan wajib diisi.',
            'stok_minimum_default.numeric' => 'Stok minimum bawaan harus berupa angka.',
            'stok_minimum_default.min' => 'Stok minimum bawaan tidak boleh negatif.',
            'stok_minimum_default.max' => 'Stok minimum bawaan terlalu besar.',
            'batas_transaksi_besar.required' => 'Batas transaksi besar wajib diisi.',
            'batas_transaksi_besar.numeric' => 'Batas transaksi besar harus berupa angka.',
            'batas_transaksi_besar.min' => 'Batas transaksi besar tidak boleh negatif.',
            'batas_transaksi_besar.max' => 'Batas transaksi besar terlalu besar.',
        ];
    }
}
