<?php

namespace App\Http\Requests;

use App\Support\Qris;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Pasang QRIS baru. Aplikasi mengirim gambar QR (sudah dipotong) beserta isi kodenya
 * yang dibaca di HP. Isi kode tetap diperiksa ulang di sini, data merchant diambil dari situ.
 */
class QrisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gambar' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'payload_qr' => [
                'required', 'string', 'max:512',
                function (string $kolom, mixed $nilai, Closure $gagal) {
                    try {
                        Qris::baca((string) $nilai);
                    } catch (InvalidArgumentException $e) {
                        $gagal($e->getMessage());
                    }
                },
            ],
            'nama_qris' => [
                'required', 'string', 'min:3', 'max:100',
                // QRIS yang sudah dicopot tidak dihitung, namanya boleh dipakai lagi.
                Rule::unique('akun_qris', 'nama_qris')->whereNull('deleted_at'),
            ],
            'dipakai_di_kasir' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'gambar.required' => 'Unggah gambar QRIS dulu.',
            'gambar.mimes' => 'Gambar QRIS harus berformat JPG atau PNG.',
            'gambar.max' => 'Ukuran gambar QRIS maksimal 2 MB.',
            'payload_qr.required' => 'Kode QR belum terbaca dari gambar.',
            'nama_qris.required' => 'Nama QRIS wajib diisi.',
            'nama_qris.min' => 'Beri nama minimal 3 huruf, misalnya nama bank.',
            'nama_qris.unique' => 'Nama ini sudah dipakai QRIS lain.',
        ];
    }
}
