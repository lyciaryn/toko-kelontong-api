<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Skema dan respons Swagger yang dipakai bersama oleh beberapa endpoint.
 * Kelas ini hanya wadah anotasi, tidak dipakai di kode aplikasi.
 */
#[OA\Schema(
    schema: 'StatusToko',
    properties: [
        new OA\Property(property: 'buka', type: 'boolean', example: false),
        new OA\Property(property: 'dipaksa', type: 'boolean', example: false, description: 'true jika diatur lewat TOKO_PAKSA_STATUS (khusus pengembangan)'),
        new OA\Property(property: 'tutup_pada', type: 'string', format: 'date-time', nullable: true, example: null),
        new OA\Property(property: 'buka_lagi_pada', type: 'string', format: 'date-time', nullable: true, example: '2026-11-30T06:00:00+07:00'),
        new OA\Property(property: 'keterangan', type: 'string', example: 'Tutup · buka lagi pukul 06.00'),
        new OA\Property(property: 'pesan_tutup', type: 'string', nullable: true, example: 'Toko sedang tutup. Transaksi baru bisa dicatat lagi pukul 06.00.'),
    ],
)]
#[OA\Schema(
    schema: 'InfoMetode',
    properties: [
        new OA\Property(property: 'nama', type: 'string', example: 'Transfer'),
        new OA\Property(property: 'aktif', type: 'boolean', example: true),
        new OA\Property(property: 'pesan', type: 'string', nullable: true, example: null, description: 'Ditampilkan jika metode mati diketuk'),
    ],
)]
#[OA\Schema(
    schema: 'MetodeBayar',
    properties: [
        new OA\Property(property: 'tunai', ref: '#/components/schemas/InfoMetode'),
        new OA\Property(property: 'transfer', ref: '#/components/schemas/InfoMetode'),
        new OA\Property(property: 'qris', allOf: [
            new OA\Schema(ref: '#/components/schemas/InfoMetode'),
            new OA\Schema(properties: [
                new OA\Property(property: 'akun', type: 'object', nullable: true, properties: [
                    new OA\Property(property: 'id_qris', type: 'integer', example: 1),
                    new OA\Property(property: 'nama_qris', type: 'string', example: 'QRIS Utama'),
                    new OA\Property(property: 'nama_merchant', type: 'string', example: 'Toko Wahyudi'),
                    new OA\Property(property: 'kota_merchant', type: 'string', example: 'Bandung'),
                    new OA\Property(property: 'nmid', type: 'string', example: 'ID1024300158823'),
                    new OA\Property(property: 'payload_qr', type: 'string', description: 'Isi QR (EMV) untuk digambar di aplikasi'),
                    new OA\Property(property: 'gambar_url', type: 'string', example: 'https://placehold.co/400x400/png?text=QRIS'),
                ]),
            ]),
        ]),
        new OA\Property(property: 'keterangan_nonaktif', type: 'string', nullable: true, example: 'Transfer sedang tidak aktif. Pemilik mengaturnya di Pengaturan.'),
    ],
)]
#[OA\Schema(
    schema: 'Produk',
    properties: [
        new OA\Property(property: 'id_produk', type: 'integer', example: 2),
        new OA\Property(property: 'nama_produk', type: 'string', example: 'Gula Pasir'),
        new OA\Property(property: 'barcode', type: 'string', nullable: true, example: '8992761100036'),
        new OA\Property(property: 'foto_url', type: 'string', nullable: true),
        new OA\Property(property: 'harga_jual', type: 'number', example: 17500),
        new OA\Property(property: 'harga_beli', type: 'number', example: 15500, description: 'Hanya untuk pemilik'),
        new OA\Property(property: 'stok', type: 'number', example: 4),
        new OA\Property(property: 'stok_minimum', type: 'number', example: 5),
        new OA\Property(property: 'stok_habis', type: 'boolean', example: false),
        new OA\Property(property: 'stok_menipis', type: 'boolean', example: true),
        new OA\Property(property: 'qty_di_keranjang', type: 'number', example: 1, description: 'Badge angka di kartu produk'),
        new OA\Property(property: 'tersedia', type: 'number', example: 3, description: 'stok − qty_di_keranjang, untuk label "Tersedia N"'),
        new OA\Property(property: 'tgl_kedaluwarsa', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'satuan', type: 'object', properties: [
            new OA\Property(property: 'id_satuan', type: 'integer', example: 2),
            new OA\Property(property: 'nama_satuan', type: 'string', example: 'Kilogram'),
            new OA\Property(property: 'singkatan', type: 'string', example: 'kg'),
            new OA\Property(property: 'boleh_desimal', type: 'boolean', example: true),
        ]),
        new OA\Property(property: 'kategori', type: 'object', properties: [
            new OA\Property(property: 'id_kategori', type: 'integer', example: 1),
            new OA\Property(property: 'nama_kategori', type: 'string', example: 'Sembako'),
            new OA\Property(property: 'warna_penanda', type: 'string', nullable: true, example: '#F59E0B'),
        ]),
    ],
)]
#[OA\Schema(
    schema: 'ProdukInput',
    required: ['nama_produk', 'id_kategori', 'id_satuan', 'harga_beli', 'harga_jual', 'stok', 'stok_minimum'],
    properties: [
        new OA\Property(property: 'nama_produk', type: 'string', example: 'Gula Pasir 1 kg'),
        new OA\Property(property: 'id_kategori', type: 'integer', example: 1),
        new OA\Property(property: 'id_satuan', type: 'integer', example: 2),
        new OA\Property(property: 'harga_beli', type: 'number', example: 15500),
        new OA\Property(property: 'harga_jual', type: 'number', example: 17500),
        new OA\Property(property: 'stok', type: 'number', example: 24),
        new OA\Property(property: 'stok_minimum', type: 'number', example: 5),
        new OA\Property(property: 'barcode', type: 'string', nullable: true, example: '8992761100036', description: '8 sampai 13 digit angka'),
        new OA\Property(property: 'tgl_kedaluwarsa', type: 'string', format: 'date', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'Kategori',
    properties: [
        new OA\Property(property: 'id_kategori', type: 'integer', example: 1),
        new OA\Property(property: 'nama_kategori', type: 'string', example: 'Sembako'),
        new OA\Property(property: 'ikon', type: 'string', nullable: true, example: 'rice_bowl'),
        new OA\Property(property: 'warna_penanda', type: 'string', nullable: true, example: '#F59E0B'),
        new OA\Property(property: 'jumlah_produk', type: 'integer', example: 7),
    ],
)]
#[OA\Schema(
    schema: 'KategoriInput',
    required: ['nama_kategori'],
    properties: [
        new OA\Property(property: 'nama_kategori', type: 'string', example: 'Frozen Food'),
        new OA\Property(property: 'ikon', type: 'string', nullable: true, example: 'ac_unit'),
        new OA\Property(property: 'warna_penanda', type: 'string', nullable: true, example: '#3B82F6', description: 'Format #RRGGBB'),
    ],
)]
#[OA\Schema(
    schema: 'Satuan',
    properties: [
        new OA\Property(property: 'id_satuan', type: 'integer', example: 2),
        new OA\Property(property: 'nama_satuan', type: 'string', example: 'Kilogram'),
        new OA\Property(property: 'singkatan', type: 'string', example: 'kg'),
        new OA\Property(property: 'boleh_desimal', type: 'boolean', example: true),
        new OA\Property(property: 'jumlah_produk', type: 'integer', example: 5),
    ],
)]
#[OA\Schema(
    schema: 'SatuanInput',
    required: ['nama_satuan', 'singkatan', 'boleh_desimal'],
    properties: [
        new OA\Property(property: 'nama_satuan', type: 'string', example: 'Karung'),
        new OA\Property(property: 'singkatan', type: 'string', example: 'krg'),
        new OA\Property(property: 'boleh_desimal', type: 'boolean', example: false),
    ],
)]
#[OA\Schema(
    schema: 'Keranjang',
    properties: [
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'id_produk', type: 'integer', example: 2),
            new OA\Property(property: 'nama_produk', type: 'string', example: 'Gula Pasir'),
            new OA\Property(property: 'barcode', type: 'string', nullable: true),
            new OA\Property(property: 'foto_url', type: 'string', nullable: true),
            new OA\Property(property: 'satuan', type: 'string', example: 'kg'),
            new OA\Property(property: 'boleh_desimal', type: 'boolean', example: true),
            new OA\Property(property: 'harga_jual', type: 'number', example: 17500),
            new OA\Property(property: 'qty', type: 'number', example: 4),
            new OA\Property(property: 'subtotal', type: 'number', example: 70000),
            new OA\Property(property: 'stok_tersedia', type: 'number', example: 4),
            new OA\Property(property: 'batas_stok', type: 'boolean', example: true, description: 'Tampilkan "Batas stok tercapai" dan matikan tombol +'),
        ])),
        new OA\Property(property: 'jumlah_produk', type: 'integer', example: 2, description: '"2 produk di keranjang"'),
        new OA\Property(property: 'jumlah_item', type: 'number', example: 5, description: 'Total qty, "5 item"'),
        new OA\Property(property: 'total', type: 'number', example: 73500),
    ],
)]
#[OA\Schema(
    schema: 'Struk',
    properties: [
        new OA\Property(property: 'id_transaksi', type: 'integer', example: 294),
        new OA\Property(property: 'no_transaksi', type: 'string', example: 'TRX-261130-001'),
        new OA\Property(property: 'waktu', type: 'string', format: 'date-time'),
        new OA\Property(property: 'status', type: 'string', example: 'selesai'),
        new OA\Property(property: 'toko', type: 'object', properties: [
            new OA\Property(property: 'nama_toko', type: 'string', example: 'Toko Kelontong Wahyudi'),
            new OA\Property(property: 'alamat', type: 'string'),
            new OA\Property(property: 'no_whatsapp', type: 'string', example: '081234567890'),
            new OA\Property(property: 'logo_url', type: 'string', nullable: true),
        ]),
        new OA\Property(property: 'kasir', type: 'object', properties: [
            new OA\Property(property: 'id_pengguna', type: 'integer', example: 2),
            new OA\Property(property: 'nama', type: 'string', example: 'Kasir Utama'),
        ]),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'id_produk', type: 'integer', example: 2),
            new OA\Property(property: 'nama_produk', type: 'string', example: 'Gula Pasir'),
            new OA\Property(property: 'satuan', type: 'string', example: 'kg'),
            new OA\Property(property: 'qty', type: 'number', example: 4),
            new OA\Property(property: 'harga_jual', type: 'number', example: 17500),
            new OA\Property(property: 'subtotal', type: 'number', example: 70000),
        ])),
        new OA\Property(property: 'jumlah_item', type: 'number', example: 5),
        new OA\Property(property: 'total', type: 'number', example: 73500),
        new OA\Property(property: 'metode_bayar', type: 'string', enum: ['tunai', 'transfer', 'qris']),
        new OA\Property(property: 'nama_qris', type: 'string', nullable: true, example: null),
        new OA\Property(property: 'uang_diterima', type: 'number', example: 80000),
        new OA\Property(property: 'kembalian', type: 'number', example: 6500),
        new OA\Property(property: 'catatan', type: 'string', nullable: true),
        new OA\Property(property: 'laba_kotor', type: 'number', example: 8000, description: 'Hanya untuk pemilik'),
    ],
)]
#[OA\Schema(
    schema: 'Notifikasi',
    properties: [
        new OA\Property(property: 'id_notifikasi', type: 'integer', example: 93),
        new OA\Property(property: 'tipe', type: 'string', enum: ['stok_habis', 'stok_menipis', 'kedaluwarsa', 'transaksi_besar', 'tutup_kas'], example: 'stok_habis'),
        new OA\Property(property: 'judul', type: 'string', example: 'Gula Pasir habis'),
        new OA\Property(property: 'pesan', type: 'string', example: 'Stok terakhir terjual. Produk tidak bisa dijual sampai stok diisi.'),
        new OA\Property(property: 'id_produk', type: 'integer', nullable: true, example: 2),
        new OA\Property(property: 'id_transaksi', type: 'integer', nullable: true, example: null),
        new OA\Property(property: 'dibaca', type: 'boolean', example: false),
        new OA\Property(property: 'dibaca_pada', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Response(
    response: 'TidakLogin',
    description: 'Belum login atau token tidak valid',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')]),
)]
#[OA\Response(
    response: 'TidakDitemukan',
    description: 'Data tidak ditemukan',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Produk tidak ditemukan.')]),
)]
#[OA\Response(
    response: 'Validasi',
    description: 'Input tidak valid atau ditolak aturan bisnis',
    content: new OA\JsonContent(properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Stok Gula Pasir tidak cukup. Tersisa 4 kg dan semuanya sudah di keranjang.'),
        new OA\Property(property: 'errors', type: 'object', example: ['qty' => ['Stok Gula Pasir tidak cukup. Tersisa 4 kg dan semuanya sudah di keranjang.']]),
    ]),
)]
#[OA\Response(
    response: 'TokoTutup',
    description: 'Toko sedang tutup, transaksi baru dikunci',
    content: new OA\JsonContent(properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Toko sedang tutup. Transaksi baru bisa dicatat lagi pukul 06.00.'),
        new OA\Property(property: 'data', ref: '#/components/schemas/StatusToko'),
    ]),
)]
class Komponen {}
