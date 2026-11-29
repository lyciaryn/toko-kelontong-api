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
abstract class Controller
{
    //
}
