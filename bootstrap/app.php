<?php

use App\Http\Middleware\CekPeran;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'peran' => CekPeran::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // "No query results for model [App\Models\Produk] 1" → "Produk tidak ditemukan."
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $model = $e->getPrevious();
            if ($request->is('api/*') && $model instanceof ModelNotFoundException) {
                $nama = [
                    'Produk' => 'Produk',
                    'Transaksi' => 'Transaksi',
                    'Notifikasi' => 'Notifikasi',
                    'Kategori' => 'Kategori',
                ][class_basename($model->getModel())] ?? 'Data';

                return response()->json(['message' => "{$nama} tidak ditemukan."], 404);
            }
        });
    })->create();
