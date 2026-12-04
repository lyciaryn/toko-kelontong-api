<?php

/*
| Pesan validasi Laravel dalam bahasa Indonesia.
| Dipakai otomatis karena APP_LOCALE=id. Aturan yang tidak ada di sini
| memakai bahasa Inggris (fallback), jadi tambahkan di sini kalau perlu.
| :attribute diganti dengan nama kolom di bagian 'attributes' paling bawah.
*/

return [
    'accepted' => ':Attribute harus disetujui.',
    'after' => ':Attribute harus tanggal setelah :date.',
    'after_or_equal' => ':Attribute harus tanggal setelah atau sama dengan :date.',
    'array' => ':Attribute harus berupa daftar.',
    'before' => ':Attribute harus tanggal sebelum :date.',
    'before_or_equal' => ':Attribute harus tanggal sebelum atau sama dengan :date.',
    'between' => [
        'numeric' => ':Attribute harus di antara :min dan :max.',
        'string' => ':Attribute harus :min sampai :max karakter.',
        'array' => ':Attribute harus berisi :min sampai :max item.',
        'file' => 'Ukuran :attribute harus :min sampai :max KB.',
    ],
    'boolean' => ':Attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'current_password' => ':Attribute salah.',
    'date' => ':Attribute bukan tanggal yang valid.',
    'date_format' => ':Attribute harus berformat :format.',
    'decimal' => ':Attribute harus memiliki :decimal angka desimal.',
    'different' => ':Attribute dan :other harus berbeda.',
    'digits' => ':Attribute harus :digits digit.',
    'digits_between' => ':Attribute harus :min sampai :max digit.',
    'email' => 'Format :attribute tidak valid.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'file' => ':Attribute harus berupa file.',
    'gt' => [
        'numeric' => ':Attribute harus lebih dari :value.',
        'string' => ':Attribute harus lebih dari :value karakter.',
        'array' => ':Attribute harus berisi lebih dari :value item.',
        'file' => 'Ukuran :attribute harus lebih dari :value KB.',
    ],
    'gte' => [
        'numeric' => ':Attribute minimal :value.',
        'string' => ':Attribute minimal :value karakter.',
        'array' => ':Attribute minimal berisi :value item.',
        'file' => 'Ukuran :attribute minimal :value KB.',
    ],
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'integer' => ':Attribute harus bilangan bulat.',
    'lt' => [
        'numeric' => ':Attribute harus kurang dari :value.',
        'string' => ':Attribute harus kurang dari :value karakter.',
        'array' => ':Attribute harus berisi kurang dari :value item.',
        'file' => 'Ukuran :attribute harus kurang dari :value KB.',
    ],
    'lte' => [
        'numeric' => ':Attribute maksimal :value.',
        'string' => ':Attribute maksimal :value karakter.',
        'array' => ':Attribute maksimal berisi :value item.',
        'file' => 'Ukuran :attribute maksimal :value KB.',
    ],
    'max' => [
        'numeric' => ':Attribute maksimal :max.',
        'string' => ':Attribute maksimal :max karakter.',
        'array' => ':Attribute maksimal berisi :max item.',
        'file' => 'Ukuran :attribute maksimal :max KB.',
    ],
    'mimes' => ':Attribute harus berupa file bertipe: :values.',
    'mimetypes' => ':Attribute harus berupa file bertipe: :values.',
    'min' => [
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
        'array' => ':Attribute minimal berisi :min item.',
        'file' => 'Ukuran :attribute minimal :min KB.',
    ],
    'numeric' => ':Attribute harus berupa angka.',
    'present' => ':Attribute wajib ada.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi jika :other adalah :value.',
    'required_with' => ':Attribute wajib diisi jika :values diisi.',
    'required_without' => ':Attribute wajib diisi jika :values kosong.',
    'same' => ':Attribute dan :other harus sama.',
    'size' => [
        'numeric' => ':Attribute harus :size.',
        'string' => ':Attribute harus :size karakter.',
        'array' => ':Attribute harus berisi :size item.',
        'file' => 'Ukuran :attribute harus :size KB.',
    ],
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah dipakai.',
    'uploaded' => ':Attribute gagal diunggah.',
    'url' => 'Format :attribute tidak valid.',

    /*
    | Nama kolom yang ramah dibaca, menggantikan nama teknis di :attribute.
    | Contoh: "no_hp wajib diisi" menjadi "No HP wajib diisi".
    */
    'attributes' => [
        'nama' => 'nama',
        'email' => 'email',
        'no_hp' => 'no HP',
        'password' => 'password',
        'password_lama' => 'password lama',
        'password_baru' => 'password baru',
        'status' => 'status',
        'nama_perangkat' => 'nama perangkat',
        'id_produk' => 'produk',
        'id_kategori' => 'kategori',
        'qty' => 'jumlah',
        'barcode' => 'barcode',
        'nama_produk' => 'nama produk',
        'nama_kategori' => 'nama kategori',
        'warna_penanda' => 'warna penanda',
        'id_satuan' => 'satuan',
        'nama_satuan' => 'nama satuan',
        'singkatan' => 'singkatan',
        'boleh_desimal' => 'boleh desimal',
        'harga_beli' => 'harga beli',
        'harga_jual' => 'harga jual',
        'stok' => 'stok',
        'stok_minimum' => 'stok minimum',
        'tgl_kedaluwarsa' => 'tanggal kedaluwarsa',
        'foto' => 'foto',
    ],
];
