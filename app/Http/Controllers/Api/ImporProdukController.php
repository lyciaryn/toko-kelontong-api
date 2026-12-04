<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImporProdukService;
use App\Services\TemplateImporService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImporProdukController extends Controller
{
    public function impor(Request $request, ImporProdukService $layanan): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);

        $hasil = $layanan->impor($request->file('file')->getRealPath());

        return response()->json([
            'message' => "Impor selesai: {$hasil['berhasil']} baris berhasil, {$hasil['gagal']} gagal.",
            'data' => $hasil,
        ]);
    }

    public function template(Request $request, TemplateImporService $layanan): StreamedResponse
    {
        $format = $request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'xlsx';

        return response()->streamDownload(fn () => $layanan->tulis($format), "template_impor_produk.{$format}");
    }
}
