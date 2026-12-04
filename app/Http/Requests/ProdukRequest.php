<?php

namespace App\Http\Requests;

use App\Models\Produk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $produk = $this->route('produk');
        $idProduk = $produk?->id_produk;

        return [
            'nama_produk' => [
                'required', 'string', 'min:3', 'max:100',
                Rule::unique('produk', 'nama_produk')->whereNull('deleted_at')->ignore($idProduk, 'id_produk'),
            ],
            'id_kategori' => ['required', 'integer', Rule::exists('kategori', 'id_kategori')],
            'id_satuan' => ['required', 'integer', Rule::exists('satuan', 'id_satuan')],
            'harga_beli' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'harga_jual' => ['required', 'numeric', 'gte:harga_beli', 'max:9999999999'],
            'stok' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'stok_minimum' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'barcode' => [
                'nullable', 'digits_between:8,13',
                Rule::unique('produk', 'barcode')->ignore($idProduk, 'id_produk'),
            ],
            'tgl_kedaluwarsa' => ['nullable', 'date', $this->aturanKedaluwarsa($produk)],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_produk.min' => 'Nama produk minimal 3 karakter.',
            'nama_produk.unique' => 'Nama ini sudah dipakai produk lain.',
            'harga_beli.gt' => 'Harga beli harus lebih dari 0.',
            'harga_jual.gte' => 'Harga jual tidak boleh lebih kecil dari harga beli.',
            'barcode.digits_between' => 'Barcode harus 8 sampai 13 digit angka.',
            'barcode.unique' => 'Barcode sudah dipakai produk lain.',
            'id_kategori.required' => 'Pilih salah satu kategori.',
            'id_satuan.required' => 'Pilih salah satu satuan.',
        ];
    }

    private function aturanKedaluwarsa(?Produk $produk): string
    {
        $tidakBerubah = $produk && $produk->tgl_kedaluwarsa?->toDateString() === $this->input('tgl_kedaluwarsa');

        return $tidakBerubah ? 'date' : 'after_or_equal:today';
    }
}
