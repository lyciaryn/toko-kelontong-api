<?php

use App\Http\Controllers\Api\AturanTokoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\FotoProdukController;
use App\Http\Controllers\Api\ImporProdukController;
use App\Http\Controllers\Api\JamOperasionalController;
use App\Http\Controllers\Api\KasirController;
use App\Http\Controllers\Api\KategoriController;
use App\Http\Controllers\Api\KeranjangController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\MetodePembayaranController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\ProfilController;
use App\Http\Controllers\Api\ProfilTokoController;
use App\Http\Controllers\Api\SatuanController;
use App\Http\Controllers\Api\StokMasukController;
use App\Http\Controllers\Api\TokoController;
use App\Http\Controllers\Api\TransaksiController;
use App\Http\Controllers\Api\TutupKasController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    // Alamat lama, disamakan dengan /auth/me supaya bentuk responsnya seragam.
    Route::get('/user', [AuthController::class, 'me']);

    // Akun sendiri (pemilik & kasir)
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::patch('/auth/profil', [ProfilController::class, 'update']);
    Route::put('/auth/password', [ProfilController::class, 'setNewPassword']);
    Route::patch('/auth/notifikasi', [ProfilController::class, 'ubahPreferensiNotifikasi']);

    // Layar kasir: status toko & metode bayar
    Route::get('/toko/status', [TokoController::class, 'status']);
    Route::get('/pembayaran/metode', [TokoController::class, 'metodeBayar']);
    // Nama & logo toko juga tampil di Beranda kasir dan struk, jadi kasir boleh membaca.
    Route::get('/toko', [ProfilTokoController::class, 'show']);
    // Kasir perlu tahu jadwal buka, misalnya untuk keterangan "buka lagi besok 06.00".
    Route::get('/toko/jam-operasional', [JamOperasionalController::class, 'index']);

    // Langkah 1: pilih produk
    Route::get('/kategori', [KategoriController::class, 'index']);
    Route::get('/produk', [ProdukController::class, 'index']);
    Route::get('/produk/{produk}', [ProdukController::class, 'show'])->whereNumber('produk');
    // Beranda kasir juga menampilkan jumlah stok menipis.
    Route::get('/produk/stok-menipis', [LaporanController::class, 'stokMenipis']);
    Route::get('/satuan', [SatuanController::class, 'index']);

    // Langkah 2: keranjang
    Route::get('/keranjang', [KeranjangController::class, 'index']);
    Route::post('/keranjang', [KeranjangController::class, 'tambah']);
    Route::patch('/keranjang/{produk}', [KeranjangController::class, 'ubah'])->whereNumber('produk');
    Route::delete('/keranjang/{idProduk}', [KeranjangController::class, 'hapus'])->whereNumber('idProduk');
    Route::delete('/keranjang', [KeranjangController::class, 'kosongkan']);

    // Langkah 3: bayar & struk
    Route::get('/transaksi', [TransaksiController::class, 'index']);
    Route::post('/transaksi', [TransaksiController::class, 'store']);
    Route::get('/transaksi/{transaksi}', [TransaksiController::class, 'show'])->whereNumber('transaksi');

    // Beranda (pemilik & kasir); kasir hanya menghitung transaksinya sendiri
    Route::get('/beranda', [BerandaController::class, 'index']);

    // Tutup kas harian (pemilik & kasir)
    Route::get('/tutup-kas/hari-ini', [TutupKasController::class, 'hariIni']);
    Route::get('/tutup-kas', [TutupKasController::class, 'index']);
    Route::post('/tutup-kas', [TutupKasController::class, 'store']);

    // Notifikasi (pop-up setelah transaksi)
    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::patch('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua']);
    Route::patch('/notifikasi/{idNotifikasi}/baca', [NotifikasiController::class, 'baca'])->whereNumber('idNotifikasi');
});

// Khusus pemilik
Route::middleware(['auth:sanctum', 'peran:pemilik'])->group(function () {
    Route::get('/kasir', [KasirController::class, 'index']);
    Route::post('/kasir', [KasirController::class, 'tambah']);
    Route::patch('/kasir/{id}', [KasirController::class, 'ubah']);
    Route::patch('/kasir/{id}/status', [KasirController::class, 'ubahStatus']);
    Route::post('/kasir/{id}/reset-password', [KasirController::class, 'resetPassword']);
    Route::delete('/kasir/{id}', [KasirController::class, 'hapus']);

    Route::post('/produk', [ProdukController::class, 'store']);
    Route::put('/produk/{produk}', [ProdukController::class, 'update'])->whereNumber('produk');
    Route::delete('/produk/{produk}', [ProdukController::class, 'destroy'])->whereNumber('produk');
    Route::post('/produk/{produk}/foto', [FotoProdukController::class, 'store'])->whereNumber('produk');
    Route::delete('/produk/{produk}/foto', [FotoProdukController::class, 'destroy'])->whereNumber('produk');

    // Isi stok per satuan atau per kemasan, beserta riwayatnya
    Route::get('/produk/{produk}/stok-masuk', [StokMasukController::class, 'index'])->whereNumber('produk');
    Route::post('/produk/{produk}/stok-masuk', [StokMasukController::class, 'store'])->whereNumber('produk');

    Route::post('/kategori', [KategoriController::class, 'store']);
    Route::put('/kategori/{kategori}', [KategoriController::class, 'update'])->whereNumber('kategori');
    Route::delete('/kategori/{kategori}', [KategoriController::class, 'destroy'])->whereNumber('kategori');

    Route::post('/satuan', [SatuanController::class, 'store']);
    Route::put('/satuan/{satuan}', [SatuanController::class, 'update'])->whereNumber('satuan');
    Route::delete('/satuan/{satuan}', [SatuanController::class, 'destroy'])->whereNumber('satuan');

    // Impor/ekspor, dashboard, laporan
    Route::post('/produk/impor', [ImporProdukController::class, 'impor']);
    Route::get('/produk/impor/template', [ImporProdukController::class, 'template']);
    Route::get('/dashboard', [LaporanController::class, 'dashboard']);
    Route::get('/laporan/ringkasan', [LaporanController::class, 'ringkasan']);
    Route::get('/laporan/ekspor', [LaporanController::class, 'ekspor']);

    // Pengaturan toko
    Route::put('/toko', [ProfilTokoController::class, 'update']);
    Route::post('/toko/logo', [ProfilTokoController::class, 'unggahLogo']);
    Route::delete('/toko/logo', [ProfilTokoController::class, 'hapusLogo']);
    Route::put('/toko/jam-operasional', [JamOperasionalController::class, 'update']);
    Route::get('/toko/aturan', [AturanTokoController::class, 'show']);
    Route::put('/toko/aturan', [AturanTokoController::class, 'update']);
    Route::get('/toko/pembayaran', [MetodePembayaranController::class, 'index']);
    Route::put('/toko/pembayaran', [MetodePembayaranController::class, 'update']);
    Route::post('/toko/qris', [MetodePembayaranController::class, 'pasangQris']);
    Route::patch('/toko/qris/{qris}/pakai', [MetodePembayaranController::class, 'pakaiQris'])->whereNumber('qris');
    Route::delete('/toko/qris/{qris}', [MetodePembayaranController::class, 'copotQris'])->whereNumber('qris');
});
