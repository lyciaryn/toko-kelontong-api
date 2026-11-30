<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\KategoriController;
use App\Http\Controllers\Api\KeranjangController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\TokoController;
use App\Http\Controllers\Api\TransaksiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Layar kasir: status toko & metode bayar
    Route::get('/toko/status', [TokoController::class, 'status']);
    Route::get('/pembayaran/metode', [TokoController::class, 'metodeBayar']);

    // Langkah 1: pilih produk
    Route::get('/kategori', [KategoriController::class, 'index']);
    Route::get('/produk', [ProdukController::class, 'index']);
    Route::get('/produk/{produk}', [ProdukController::class, 'show'])->whereNumber('produk');

    // Langkah 2: keranjang
    Route::get('/keranjang', [KeranjangController::class, 'index']);
    Route::post('/keranjang', [KeranjangController::class, 'tambah']);
    Route::patch('/keranjang/{produk}', [KeranjangController::class, 'ubah'])->whereNumber('produk');
    Route::delete('/keranjang/{idProduk}', [KeranjangController::class, 'hapus'])->whereNumber('idProduk');
    Route::delete('/keranjang', [KeranjangController::class, 'kosongkan']);

    // Langkah 3: bayar & struk
    Route::post('/transaksi', [TransaksiController::class, 'store']);
    Route::get('/transaksi/{transaksi}', [TransaksiController::class, 'show'])->whereNumber('transaksi');

    // Notifikasi (pop-up setelah transaksi)
    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::patch('/notifikasi/{idNotifikasi}/baca', [NotifikasiController::class, 'baca'])->whereNumber('idNotifikasi');
});
