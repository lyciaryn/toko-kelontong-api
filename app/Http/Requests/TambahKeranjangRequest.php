<?php

namespace App\Http\Requests;

use App\Models\Produk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TambahKeranjangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_produk' => [
                'required_without:barcode', 'nullable', 'integer',
                Rule::exists('produk', 'id_produk')->whereNull('deleted_at'),
            ],
            'barcode' => [
                'required_without:id_produk', 'nullable', 'string', 'max:20',
                Rule::exists('produk', 'barcode')->whereNull('deleted_at'),
            ],
            'qty' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_produk.required_without' => 'Isi id_produk atau barcode.',
            'barcode.required_without' => 'Isi id_produk atau barcode.',
            'id_produk.exists' => 'Produk tidak ditemukan.',
            'barcode.exists' => 'Produk dengan barcode ini tidak ditemukan.',
            'qty.gt' => 'Qty harus lebih dari 0.',
        ];
    }

    public function produk(): Produk
    {
        return $this->filled('id_produk')
            ? Produk::findOrFail($this->integer('id_produk'))
            : Produk::where('barcode', $this->string('barcode'))->firstOrFail();
    }
}
