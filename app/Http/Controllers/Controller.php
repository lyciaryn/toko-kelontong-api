<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Toko Kelontong API',
    description: <<<'TXT'
        Backend untuk aplikasi kasir toko kelontong.

        Cara mencoba: login dulu lewat POST /api/auth/login (akun dummy pemilik@toko.test atau kasir@toko.test, password: password), salin token-nya, lalu klik tombol Authorize.

        Semua respons berbentuk JSON yang seragam: {"message": "...", "data": ...}. Error validasi (422) menambahkan "errors" per field. Endpoint bertanda (pemilik) menolak akun kasir dengan 403.
        TXT,
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    description: 'Token dari POST /api/auth/login (tanpa awalan "Bearer").',
    bearerFormat: 'Token',
    scheme: 'bearer',
)]
#[OA\Server(url: 'http://localhost:8000', description: 'Laptop (php artisan serve)')]
#[OA\Server(url: 'http://10.0.2.2:8000', description: 'Dari emulator Android')]
#[OA\Tag(name: 'Auth', description: 'Registrasi pemilik, login, logout, dan data akun yang sedang login')]
#[OA\Tag(name: 'Profil', description: 'Ubah profil, password, dan pengaturan notifikasi akun sendiri')]
#[OA\Tag(name: 'Toko', description: 'Masuk layar kasir: status buka/tutup dan metode bayar')]
#[OA\Tag(name: 'Produk', description: 'Langkah 1: pilih produk (kategori, cari, scan)')]
#[OA\Tag(name: 'Keranjang', description: 'Langkah 2: periksa jumlah sebelum bayar')]
#[OA\Tag(name: 'Transaksi', description: 'Langkah 3: bayar, simpan, dan struk')]
#[OA\Tag(name: 'Notifikasi', description: 'Pop-up stok habis/menipis dan transaksi besar')]
#[OA\Tag(name: 'Kelola Kasir', description: 'Khusus pemilik: tambah, ubah, nonaktifkan, reset password, dan hapus akun kasir')]
#[OA\Tag(name: 'Stok Masuk', description: 'Khusus pemilik: isi stok per satuan atau per kemasan (dus, renteng) dan riwayatnya')]
#[OA\Tag(name: 'Tutup Kas', description: 'Pemilik & kasir: cocokkan uang di laci dengan penjualan tunai di akhir hari, beserta riwayatnya')]
#[OA\Tag(name: 'Laporan', description: 'Khusus pemilik: beranda (dashboard), ringkasan penjualan, dan ekspor laporan')]
#[OA\Tag(name: 'Pengaturan Toko', description: 'Profil toko (nama, alamat, WhatsApp, logo). Semua akun boleh melihat, hanya pemilik yang boleh mengubah')]
#[OA\Tag(name: 'Metode Pembayaran', description: 'Khusus pemilik: nyalakan/matikan tunai, transfer, QRIS, dan kelola gambar QRIS. Kasir membaca hasilnya lewat GET /api/pembayaran/metode')]
#[OA\Tag(name: 'Impor Produk', description: 'Khusus pemilik: impor banyak produk sekaligus dari file Excel/CSV')]
abstract class Controller
{
    //
}
