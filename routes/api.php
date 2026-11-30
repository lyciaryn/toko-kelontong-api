<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\KasirController;
use App\Http\Controllers\Api\KeranjangController;
use App\Http\Controllers\Api\ProfilController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::patch('/auth/profil', [ProfilController::class, 'update']);
    Route::put('/auth/password', [ProfilController::class, 'setNewPassword']);

    Route::post('/keranjang', [KeranjangController::class, 'tambah']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
});

Route::middleware(['auth:sanctum', 'peran:pemilik'])->group(function () {
    Route::get('/kasir', [KasirController::class, 'index']);
    Route::post('/kasir', [KasirController::class, 'tambah']);
    Route::patch('/kasir/{id}', [KasirController::class, 'ubah']);
    Route::patch('/kasir/{id}/status', [KasirController::class, 'ubahStatus']);
    Route::post('/kasir/{id}/reset-password', [KasirController::class, 'resetPassword']);
    Route::delete('/kasir/{id}', [KasirController::class, 'hapus']);
});
