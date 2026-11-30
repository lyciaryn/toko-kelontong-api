<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_permintaan' => ['required', 'uuid'],
            'metode_bayar' => ['required', 'in:tunai,transfer,qris'],
            'uang_diterima' => ['required_if:metode_bayar,tunai', 'nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'dana_dikonfirmasi' => ['accepted_if:metode_bayar,qris', 'nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_permintaan.required' => 'id_permintaan (UUID) wajib dikirim agar transaksi tidak tersimpan dua kali.',
            'id_permintaan.uuid' => 'id_permintaan harus berupa UUID.',
            'metode_bayar.required' => 'Pilih metode bayar.',
            'metode_bayar.in' => 'Metode bayar harus tunai, transfer, atau qris.',
            'uang_diterima.required_if' => 'Masukkan jumlah uang dari pembeli.',
            'uang_diterima.gt' => 'Masukkan jumlah uang dari pembeli.',
            'dana_dikonfirmasi.accepted_if' => 'Centang setelah dana QRIS benar-benar masuk.',
        ];
    }
}
