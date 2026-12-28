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
        new OA\Property(property: 'terjual_30_hari', type: 'number', example: 12, description: 'Qty terjual 30 hari terakhir (transaksi selesai). Hanya di GET /produk'),
        new OA\Property(property: 'peringkat_terlaris', type: 'integer', nullable: true, example: 1, description: '1, 2, atau 3 untuk tiga produk terlaris 30 hari terakhir; null untuk yang lain. Hanya di GET /produk'),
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
        new OA\Property(property: 'tipe', type: 'string', enum: ['stok_habis', 'stok_menipis', 'kedaluwarsa', 'transaksi_besar', 'tutup_kas', 'jam_operasional', 'pembayaran', 'keamanan', 'akun_kasir', 'impor', 'perubahan_harga'], example: 'stok_habis'),
        new OA\Property(property: 'judul', type: 'string', example: 'Gula Pasir habis'),
        new OA\Property(property: 'pesan', type: 'string', example: 'Stok terakhir terjual. Produk tidak bisa dijual sampai stok diisi.'),
        new OA\Property(property: 'id_produk', type: 'integer', nullable: true, example: 2),
        new OA\Property(property: 'id_transaksi', type: 'integer', nullable: true, example: null),
        new OA\Property(property: 'dibaca', type: 'boolean', example: false),
        new OA\Property(property: 'dibaca_pada', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'Akun',
    description: 'Data akun yang sedang login',
    properties: [
        new OA\Property(property: 'id_pengguna', type: 'integer', example: 1),
        new OA\Property(property: 'nama', type: 'string', example: 'Pemilik Toko'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'pemilik@toko.test'),
        new OA\Property(property: 'no_hp', type: 'string', nullable: true, example: '081332297095'),
        new OA\Property(property: 'peran', type: 'string', enum: ['pemilik', 'kasir'], example: 'pemilik'),
        new OA\Property(property: 'status', type: 'string', enum: ['aktif', 'nonaktif'], example: 'aktif'),
        new OA\Property(property: 'preferensi_notifikasi', ref: '#/components/schemas/PreferensiNotifikasi'),
    ],
)]
#[OA\Schema(
    schema: 'PreferensiNotifikasi',
    description: 'Jenis notifikasi yang dinyalakan untuk akun ini',
    properties: [
        new OA\Property(property: 'stok_menipis', type: 'boolean', example: true),
        new OA\Property(property: 'kedaluwarsa', type: 'boolean', example: true),
        new OA\Property(property: 'transaksi_besar', type: 'boolean', example: true),
        new OA\Property(property: 'tutup_kas', type: 'boolean', example: false),
        new OA\Property(property: 'keamanan', type: 'boolean', example: true, description: 'Pemilik: 3 kali gagal masuk atau akun terkunci'),
        new OA\Property(property: 'akun_kasir', type: 'boolean', example: true, description: 'Pemilik: akun kasir dibuat, diaktifkan, atau dinonaktifkan'),
        new OA\Property(property: 'impor', type: 'boolean', example: true, description: 'Pemilik: impor produk dengan baris gagal'),
        new OA\Property(property: 'perubahan_harga', type: 'boolean', example: true, description: 'Kasir: harga jual produk diubah'),
        new OA\Property(property: 'pembayaran', type: 'boolean', example: true, description: 'Kasir: metode bayar atau QRIS diubah'),
    ],
)]
#[OA\Schema(
    schema: 'TokenLogin',
    properties: [
        new OA\Property(property: 'token', type: 'string', example: '1|AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd'),
        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
        new OA\Property(property: 'pengguna', type: 'object', properties: [
            new OA\Property(property: 'id_pengguna', type: 'integer', example: 1),
            new OA\Property(property: 'nama', type: 'string', example: 'Pemilik Toko'),
            new OA\Property(property: 'email', type: 'string', example: 'pemilik@toko.test'),
            new OA\Property(property: 'peran', type: 'string', enum: ['pemilik', 'kasir'], example: 'pemilik'),
        ]),
    ],
)]
#[OA\Schema(
    schema: 'Kasir',
    properties: [
        new OA\Property(property: 'id_pengguna', type: 'integer', example: 2),
        new OA\Property(property: 'nama', type: 'string', example: 'Kasir Utama'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'kasir@toko.test'),
        new OA\Property(property: 'no_hp', type: 'string', nullable: true, example: '082562159321'),
        new OA\Property(property: 'status', type: 'string', enum: ['aktif', 'nonaktif'], example: 'aktif'),
        new OA\Property(property: 'terkunci_sampai', type: 'string', format: 'date-time', nullable: true, example: null, description: 'Terisi jika akun dikunci karena 5x salah password'),
    ],
)]
#[OA\Schema(
    schema: 'KasirDiDaftar',
    description: 'Satu baris di layar Kelola Kasir, dengan ringkasan aktivitasnya',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/Kasir'),
        new OA\Schema(properties: [
            new OA\Property(property: 'gagal_login', type: 'integer', example: 0),
            new OA\Property(property: 'total_transaksi', type: 'integer', example: 140),
            new OA\Property(property: 'transaksi_hari_ini', type: 'integer', example: 6),
            new OA\Property(property: 'omzet_hari_ini', type: 'number', example: 372000),
        ]),
    ],
)]
#[OA\Schema(
    schema: 'RingkasanPenjualan',
    description: 'Angka penjualan untuk satu periode. Transaksi yang dibatalkan tidak dihitung.',
    properties: [
        new OA\Property(property: 'omzet', type: 'number', example: 16812500),
        new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 270),
        new OA\Property(property: 'laba', type: 'number', example: 3242200, description: 'Laba kotor: (harga jual − harga beli) × qty'),
        new OA\Property(property: 'per_metode', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'metode_bayar', type: 'string', enum: ['tunai', 'transfer', 'qris'], example: 'tunai'),
            new OA\Property(property: 'jumlah', type: 'integer', example: 135),
            new OA\Property(property: 'total', type: 'string', example: '8236000.00', description: 'Dikirim sebagai teks desimal; ubah ke angka di aplikasi'),
        ])),
        new OA\Property(property: 'produk_terlaris', type: 'array', description: '5 produk dengan qty terjual terbanyak', items: new OA\Items(properties: [
            new OA\Property(property: 'nama_produk', type: 'string', example: 'Permen Mint'),
            new OA\Property(property: 'qty', type: 'string', example: '75.00', description: 'Dikirim sebagai teks desimal'),
            new OA\Property(property: 'total', type: 'number', example: 375000),
        ])),
    ],
)]
#[OA\Schema(
    schema: 'ProfilToko',
    description: 'Identitas toko yang tampil di aplikasi dan struk.',
    properties: [
        new OA\Property(property: 'nama_toko', type: 'string', example: 'Toko Berkah Sari'),
        new OA\Property(property: 'alamat', type: 'string', example: 'Jl. Kenanga No. 12, Bandung'),
        new OA\Property(property: 'no_whatsapp', type: 'string', example: '0812-3456-7890'),
        new OA\Property(property: 'logo_url', type: 'string', nullable: true, example: 'http://10.0.2.2:8000/storage/toko/logo.jpg'),
        new OA\Property(property: 'diperbarui_pada', type: 'string', format: 'date-time', nullable: true, example: '2026-12-06T07:30:00+07:00'),
    ],
)]
#[OA\Schema(
    schema: 'ProfilTokoInput',
    required: ['nama_toko', 'alamat', 'no_whatsapp'],
    properties: [
        new OA\Property(property: 'nama_toko', type: 'string', minLength: 3, maxLength: 100, example: 'Toko Berkah Sari'),
        new OA\Property(property: 'alamat', type: 'string', minLength: 8, maxLength: 255, example: 'Jl. Kenanga No. 12, Bandung'),
        new OA\Property(property: 'no_whatsapp', type: 'string', maxLength: 20, example: '0812-3456-7890', description: 'Minimal 10 angka; boleh memakai spasi, tanda hubung, atau awalan +62'),
    ],
)]
#[OA\Schema(
    schema: 'JadwalHari',
    description: 'Jadwal satu hari. Jam memakai format 24 jam JJ:MM.',
    properties: [
        new OA\Property(property: 'hari', type: 'integer', minimum: 1, maximum: 7, example: 1, description: '1 = Senin sampai 7 = Minggu'),
        new OA\Property(property: 'nama_hari', type: 'string', example: 'Senin'),
        new OA\Property(property: 'buka', type: 'boolean', example: true),
        new OA\Property(property: 'jam_buka', type: 'string', nullable: true, example: '06:00'),
        new OA\Property(property: 'jam_tutup', type: 'string', nullable: true, example: '21:30', description: 'Lebih awal dari jam_buka berarti tutup keesokan harinya'),
    ],
)]
#[OA\Schema(
    schema: 'JamOperasional',
    properties: [
        new OA\Property(property: 'jadwal', type: 'array', minItems: 7, maxItems: 7, items: new OA\Items(ref: '#/components/schemas/JadwalHari')),
        new OA\Property(property: 'status', ref: '#/components/schemas/StatusToko'),
    ],
)]
#[OA\Schema(
    schema: 'JamOperasionalInput',
    required: ['jadwal'],
    properties: [
        new OA\Property(property: 'jadwal', type: 'array', minItems: 7, maxItems: 7, description: 'Tepat 7 baris, satu untuk setiap hari', example: [
            ['hari' => 1, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'],
            ['hari' => 2, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'],
            ['hari' => 3, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'],
            ['hari' => 4, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'],
            ['hari' => 5, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '21:30'],
            ['hari' => 6, 'buka' => true, 'jam_buka' => '06:00', 'jam_tutup' => '22:00'],
            ['hari' => 7, 'buka' => false, 'jam_buka' => '07:00', 'jam_tutup' => '20:00'],
        ], items: new OA\Items(
            required: ['hari', 'buka'],
            properties: [
                new OA\Property(property: 'hari', type: 'integer', minimum: 1, maximum: 7, example: 1),
                new OA\Property(property: 'buka', type: 'boolean', example: true),
                new OA\Property(property: 'jam_buka', type: 'string', nullable: true, example: '06:00', description: 'Wajib kalau buka = true'),
                new OA\Property(property: 'jam_tutup', type: 'string', nullable: true, example: '21:30', description: 'Wajib kalau buka = true, tidak boleh sama dengan jam_buka'),
            ],
        )),
    ],
)]
#[OA\Schema(
    schema: 'StokMasuk',
    properties: [
        new OA\Property(property: 'id_stok_masuk', type: 'integer', example: 12),
        new OA\Property(property: 'waktu', type: 'string', format: 'date-time', example: '2026-12-07T09:15:00+07:00'),
        new OA\Property(property: 'cara', type: 'string', enum: ['satuan', 'kemasan'], example: 'kemasan'),
        new OA\Property(property: 'qty_masuk', type: 'number', example: 48, description: 'Dalam satuan produk'),
        new OA\Property(property: 'harga_beli_satuan', type: 'number', example: 2625),
        new OA\Property(property: 'total_belanja', type: 'number', example: 126000, description: 'Harga kemasan × jumlah kemasan, atau qty × harga beli satuan'),
        new OA\Property(property: 'kemasan', type: 'object', nullable: true, description: 'null kalau diisi per satuan', properties: [
            new OA\Property(property: 'id_satuan', type: 'integer', example: 7),
            new OA\Property(property: 'nama_satuan', type: 'string', example: 'Dus'),
            new OA\Property(property: 'singkatan', type: 'string', example: 'dus'),
            new OA\Property(property: 'jumlah', type: 'integer', example: 2),
            new OA\Property(property: 'isi', type: 'number', example: 24),
            new OA\Property(property: 'harga', type: 'number', nullable: true, example: 63000),
        ]),
        new OA\Property(property: 'nama_supplier', type: 'string', nullable: true, example: 'Toko Tri Wijaya'),
        new OA\Property(property: 'dicatat_oleh', type: 'object', properties: [
            new OA\Property(property: 'id_pengguna', type: 'integer', example: 1),
            new OA\Property(property: 'nama', type: 'string', example: 'Wahyudi'),
        ]),
    ],
)]
#[OA\Schema(
    schema: 'StokMasukInput',
    required: ['cara'],
    description: 'Per satuan cukup {"cara": "satuan", "qty_masuk": 10}. Contoh di bawah untuk per kemasan.',
    example: [
        'cara' => 'kemasan',
        'id_satuan_kemasan' => 7,
        'jumlah_kemasan' => 2,
        'isi_per_kemasan' => 24,
        'harga_per_kemasan' => 63000,
        'perbarui_harga_beli' => true,
        'nama_supplier' => 'Toko Tri Wijaya',
    ],
    properties: [
        new OA\Property(property: 'cara', type: 'string', enum: ['satuan', 'kemasan'], example: 'kemasan'),
        new OA\Property(property: 'qty_masuk', type: 'number', example: 10, description: 'Wajib kalau cara=satuan. Desimal hanya untuk satuan boleh_desimal'),
        new OA\Property(property: 'id_satuan_kemasan', type: 'integer', example: 7, description: 'Wajib kalau cara=kemasan. Satuan bukan desimal dan bukan satuan produk itu sendiri'),
        new OA\Property(property: 'jumlah_kemasan', type: 'integer', example: 2, description: 'Wajib kalau cara=kemasan'),
        new OA\Property(property: 'isi_per_kemasan', type: 'number', example: 24, description: 'Wajib kalau cara=kemasan'),
        new OA\Property(property: 'harga_per_kemasan', type: 'number', nullable: true, example: 63000, description: 'Opsional, untuk menghitung harga beli per satuan'),
        new OA\Property(property: 'perbarui_harga_beli', type: 'boolean', example: true, description: 'Ganti harga beli produk dengan harga kemasan ÷ isi'),
        new OA\Property(property: 'nama_supplier', type: 'string', nullable: true, example: 'Toko Tri Wijaya', description: 'Tempat beli, teks bebas'),
    ],
)]
#[OA\Schema(
    schema: 'PenjualanHarian',
    description: 'Penjualan selesai per metode bayar',
    properties: [
        new OA\Property(property: 'tunai', type: 'number', example: 0),
        new OA\Property(property: 'qris', type: 'number', example: 42000),
        new OA\Property(property: 'transfer', type: 'number', example: 15000),
        new OA\Property(property: 'total', type: 'number', example: 57000),
    ],
)]
#[OA\Schema(
    schema: 'TutupKas',
    properties: [
        new OA\Property(property: 'id_tutup_kas', type: 'integer', example: 31),
        new OA\Property(property: 'tanggal', type: 'string', format: 'date', example: '2026-12-07'),
        new OA\Property(property: 'modal_awal', type: 'number', example: 250000),
        new OA\Property(property: 'rincian_pecahan', type: 'array', description: 'Hanya pecahan yang ada isinya, besar ke kecil', items: new OA\Items(properties: [
            new OA\Property(property: 'pecahan', type: 'integer', example: 100000),
            new OA\Property(property: 'jumlah', type: 'integer', example: 2),
            new OA\Property(property: 'subtotal', type: 'integer', example: 200000),
        ])),
        new OA\Property(property: 'kas_dihitung', type: 'number', example: 256000, description: 'Uang fisik di laci'),
        new OA\Property(property: 'penjualan', allOf: [new OA\Schema(ref: '#/components/schemas/PenjualanHarian')], description: 'Penjualan saat kas ditutup'),
        new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 3),
        new OA\Property(property: 'kas_seharusnya', type: 'number', example: 250000, description: 'modal_awal + penjualan tunai'),
        new OA\Property(property: 'selisih', type: 'number', example: 6000, description: 'kas_dihitung − kas_seharusnya; minus berarti kurang'),
        new OA\Property(property: 'kas_bersih', type: 'number', example: 6000, description: 'kas_dihitung − modal_awal'),
        new OA\Property(property: 'omzet', type: 'number', example: 63000, description: 'kas_bersih + QRIS + transfer'),
        new OA\Property(property: 'catatan', type: 'string', nullable: true, example: 'Pembeli tidak mau kembalian'),
        new OA\Property(property: 'ditutup_pada', type: 'string', format: 'date-time'),
        new OA\Property(property: 'ditutup_oleh', type: 'object', properties: [
            new OA\Property(property: 'id_pengguna', type: 'integer', example: 2),
            new OA\Property(property: 'nama', type: 'string', example: 'Dimas Prasetyo'),
        ]),
    ],
)]
#[OA\Schema(
    schema: 'TutupKasHariIni',
    properties: [
        new OA\Property(property: 'tanggal', type: 'string', format: 'date', example: '2026-12-07'),
        new OA\Property(property: 'penjualan', type: 'object', properties: [
            new OA\Property(property: 'tunai', type: 'number', example: 0),
            new OA\Property(property: 'qris', type: 'number', example: 42000),
            new OA\Property(property: 'transfer', type: 'number', example: 15000),
            new OA\Property(property: 'total', type: 'number', example: 57000),
            new OA\Property(property: 'jumlah_transaksi', type: 'integer', example: 3),
        ]),
        new OA\Property(property: 'modal_awal_saran', type: 'number', example: 250000, description: 'Modal awal tutup kas terakhir, atau modal awal bawaan toko'),
        new OA\Property(property: 'pecahan', type: 'array', items: new OA\Items(type: 'integer'), example: [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500]),
        new OA\Property(property: 'tutup_kas', ref: '#/components/schemas/TutupKas', nullable: true, description: 'null kalau hari ini belum ditutup'),
    ],
)]
#[OA\Schema(
    schema: 'TutupKasInput',
    required: ['modal_awal', 'rincian_pecahan'],
    example: [
        'modal_awal' => 250000,
        'rincian_pecahan' => [
            ['pecahan' => 100000, 'jumlah' => 2],
            ['pecahan' => 50000, 'jumlah' => 1],
            ['pecahan' => 2000, 'jumlah' => 3],
        ],
        'catatan' => 'Pembeli tidak mau kembalian',
    ],
    properties: [
        new OA\Property(property: 'modal_awal', type: 'integer', example: 250000, description: 'Uang kembalian di laci saat toko buka, boleh 0'),
        new OA\Property(property: 'rincian_pecahan', type: 'array', description: 'Pecahan 100000, 50000, 20000, 10000, 5000, 2000, 1000, 500; masing-masing paling banyak sekali', items: new OA\Items(
            required: ['pecahan', 'jumlah'],
            properties: [
                new OA\Property(property: 'pecahan', type: 'integer', example: 100000),
                new OA\Property(property: 'jumlah', type: 'integer', example: 2, description: 'Lembar atau keping'),
            ],
        )),
        new OA\Property(property: 'catatan', type: 'string', nullable: true, maxLength: 120, example: 'Pembeli tidak mau kembalian', description: 'Wajib kalau ada selisih'),
    ],
)]
#[OA\Schema(
    schema: 'AkunQris',
    properties: [
        new OA\Property(property: 'id_qris', type: 'integer', example: 1),
        new OA\Property(property: 'nama_qris', type: 'string', example: 'QRIS BRI Toko Berkah'),
        new OA\Property(property: 'nama_merchant', type: 'string', example: 'TOKO BERKAH SARI', description: 'Dibaca dari isi kode QR'),
        new OA\Property(property: 'kota_merchant', type: 'string', example: 'BANDUNG'),
        new OA\Property(property: 'nmid', type: 'string', example: 'ID1024300158823'),
        new OA\Property(property: 'payload_qr', type: 'string', description: 'Isi kode QR (EMVCo)'),
        new OA\Property(property: 'gambar_url', type: 'string', example: 'http://localhost:8000/storage/qris/abc.png'),
        new OA\Property(property: 'terverifikasi', type: 'boolean', example: true),
        new OA\Property(property: 'dipakai_di_kasir', type: 'boolean', example: true),
        new OA\Property(property: 'dibuat_pada', type: 'string', format: 'date-time', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'PengaturanPembayaran',
    properties: [
        new OA\Property(property: 'tunai_aktif', type: 'boolean', example: true),
        new OA\Property(property: 'transfer_aktif', type: 'boolean', example: false),
        new OA\Property(property: 'qris_aktif', type: 'boolean', example: true),
        new OA\Property(property: 'qris_siap', type: 'boolean', example: true, description: 'true kalau ada QRIS yang dipakai di kasir'),
        new OA\Property(property: 'akun_qris', type: 'array', description: 'QRIS yang dipakai di kasir selalu paling atas', items: new OA\Items(ref: '#/components/schemas/AkunQris')),
    ],
)]
#[OA\Schema(
    schema: 'MetodePembayaranInput',
    required: ['tunai_aktif', 'transfer_aktif', 'qris_aktif'],
    properties: [
        new OA\Property(property: 'tunai_aktif', type: 'boolean', example: true),
        new OA\Property(property: 'transfer_aktif', type: 'boolean', example: false),
        new OA\Property(property: 'qris_aktif', type: 'boolean', example: true),
    ],
)]
#[OA\Response(
    response: 'TidakLogin',
    description: 'Belum login atau token tidak valid',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Sesi berakhir. Silakan login kembali.')]),
)]
#[OA\Response(
    response: 'BukanPemilik',
    description: 'Login sebagai kasir, padahal fitur ini khusus pemilik',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Anda tidak punya akses ke fitur ini.')]),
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
#[OA\Response(
    response: 'TokoBelumDiatur',
    description: 'Profil toko belum diisi, simpan profil dulu',
    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Profil toko belum diatur. Simpan profil toko dulu.')]),
)]
class Komponen {}
