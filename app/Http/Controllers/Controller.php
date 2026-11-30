<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Toko Kelontong API',
    description: 'Backend untuk aplikasi kasir toko kelontong. Login dulu lewat POST /api/auth/login, salin token-nya, lalu klik tombol Authorize.',
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    description: 'Token dari POST /api/auth/login (tanpa awalan "Bearer").',
    bearerFormat: 'Token',
    scheme: 'bearer',
)]
#[OA\Tag(name: 'Auth', description: 'Login untuk mendapatkan token')]
#[OA\Tag(name: 'Toko', description: 'Masuk layar kasir: status buka/tutup dan metode bayar')]
#[OA\Tag(name: 'Produk', description: 'Langkah 1: pilih produk (kategori, cari, scan)')]
#[OA\Tag(name: 'Keranjang', description: 'Langkah 2: periksa jumlah sebelum bayar')]
#[OA\Tag(name: 'Transaksi', description: 'Langkah 3: bayar, simpan, dan struk')]
#[OA\Tag(name: 'Notifikasi', description: 'Pop-up stok habis/menipis dan transaksi besar')]
abstract class Controller
{
    //
}
