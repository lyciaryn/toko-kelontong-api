<?php

namespace App\Http\Requests;

use App\Models\Produk;
use App\Models\Satuan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Isi stok satu produk. Ada dua cara:
 * - satuan:  langsung jumlah satuan yang datang, mis. 10 pcs.
 * - kemasan: jumlah kemasan × isi per kemasan, mis. 2 dus × 24 pcs, boleh dengan harga per dus.
 */
class StokMasukRequest extends FormRequest
{
    /** Batas kolom stok DECIMAL(10,2). */
    public const STOK_MAKS = 99999999.99;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cara' => ['required', Rule::in(['satuan', 'kemasan'])],

            'qty_masuk' => ['exclude_unless:cara,satuan', 'required', 'numeric', 'gt:0', 'max:99999999'],

            'id_satuan_kemasan' => ['exclude_unless:cara,kemasan', 'required', 'integer', Rule::exists('satuan', 'id_satuan')],
            'jumlah_kemasan' => ['exclude_unless:cara,kemasan', 'required', 'integer', 'min:1', 'max:9999'],
            'isi_per_kemasan' => ['exclude_unless:cara,kemasan', 'required', 'numeric', 'gt:0', 'max:99999'],
            'harga_per_kemasan' => ['exclude_unless:cara,kemasan', 'nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'perbarui_harga_beli' => ['exclude_unless:cara,kemasan', 'boolean'],

            'nama_supplier' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'cara.in' => 'Pilih isi per satuan atau per kemasan.',
            'qty_masuk.required' => 'Isi jumlah barang yang datang.',
            'qty_masuk.gt' => 'Jumlah harus lebih dari 0.',
            'id_satuan_kemasan.required' => 'Pilih jenis kemasan.',
            'jumlah_kemasan.required' => 'Isi jumlah kemasan yang datang.',
            'jumlah_kemasan.integer' => 'Jumlah kemasan harus bilangan bulat.',
            'jumlah_kemasan.min' => 'Jumlah kemasan minimal 1.',
            'isi_per_kemasan.required' => 'Isi berapa satuan dalam satu kemasan.',
            'isi_per_kemasan.gt' => 'Isi per kemasan harus lebih dari 0.',
            'harga_per_kemasan.gt' => 'Harga per kemasan harus lebih dari 0.',
        ];
    }

    /** Aturan yang butuh data produk: desimal, jenis kemasan, dan batas stok. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Produk $produk */
            $produk = $this->route('produk')->loadMissing('satuan');
            $satuan = $produk->satuan;

            if ($this->input('cara') === 'kemasan') {
                $kemasan = Satuan::find($this->integer('id_satuan_kemasan'));
                if ($kemasan->id_satuan === $satuan->id_satuan || $kemasan->boleh_desimal) {
                    $validator->errors()->add('id_satuan_kemasan', "Pilih kemasan seperti dus atau renteng, bukan {$kemasan->nama_satuan}.");
                }
                $kolomJumlah = 'isi_per_kemasan';
                $jumlah = $this->jumlahMasuk();
            } else {
                $kolomJumlah = 'qty_masuk';
                $jumlah = (float) $this->input('qty_masuk');
            }

            if (! $satuan->boleh_desimal && floor((float) $this->input($kolomJumlah)) != (float) $this->input($kolomJumlah)) {
                $validator->errors()->add($kolomJumlah, "Satuan {$satuan->nama_satuan} tidak boleh desimal.");
            } elseif ((float) $produk->stok + $jumlah > self::STOK_MAKS) {
                $validator->errors()->add($kolomJumlah, 'Stok jadi terlalu besar.');
            }
        }];
    }

    /** Jumlah satuan yang masuk, sudah dibulatkan 2 angka di belakang koma seperti di database. */
    public function jumlahMasuk(): float
    {
        if ($this->input('cara') === 'kemasan') {
            return round($this->integer('jumlah_kemasan') * (float) $this->input('isi_per_kemasan'), 2);
        }

        return round((float) $this->input('qty_masuk'), 2);
    }
}
