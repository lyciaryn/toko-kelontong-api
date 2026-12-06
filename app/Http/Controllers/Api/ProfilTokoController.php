<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfilTokoRequest;
use App\Http\Resources\ProfilTokoResource;
use App\Models\PengaturanToko;
use App\Services\LogoTokoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Profil toko: nama, alamat, nomor WhatsApp, dan logo.
 * Aplikasi ini hanya untuk satu toko, jadi tabel pengaturan_toko cukup berisi satu baris.
 */
class ProfilTokoController extends Controller
{
    public function __construct(private LogoTokoService $logo) {}

    #[OA\Get(
        path: '/api/toko',
        operationId: 'lihatProfilToko',
        summary: 'Lihat profil toko',
        description: 'Boleh untuk pemilik dan kasir, karena nama toko juga tampil di Beranda dan struk.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Profil toko', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/ProfilToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(response: 404, description: 'Profil toko belum pernah diisi', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil toko belum diatur.'),
            ])),
        ],
    )]
    public function show(): JsonResponse
    {
        $toko = PengaturanToko::first();

        if (! $toko) {
            return $this->belumDiatur();
        }

        return (new ProfilTokoResource($toko))->response();
    }

    #[OA\Put(
        path: '/api/toko',
        operationId: 'ubahProfilToko',
        summary: 'Ubah profil toko (pemilik)',
        description: 'Kalau profil toko belum ada (database baru), baris pengaturan dibuat otomatis.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ProfilTokoInput')),
        responses: [
            new OA\Response(response: 200, description: 'Profil toko disimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil toko disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/ProfilToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 422, description: 'Input tidak valid', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Nama toko minimal 3 huruf.'),
                new OA\Property(property: 'errors', type: 'object', example: ['nama_toko' => ['Nama toko minimal 3 huruf.']]),
            ])),
        ],
    )]
    public function update(ProfilTokoRequest $request): JsonResponse
    {
        $toko = PengaturanToko::firstOrNew();
        $toko->fill($request->validated())->save();

        return $this->respons($toko, 'Profil toko disimpan.');
    }

    #[OA\Post(
        path: '/api/toko/logo',
        operationId: 'unggahLogoToko',
        summary: 'Unggah atau ganti logo toko (pemilik)',
        description: 'multipart/form-data dengan kolom logo (JPG atau PNG, maksimal 2 MB). Logo lama otomatis dihapus.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(required: ['logo'], properties: [
                new OA\Property(property: 'logo', type: 'string', format: 'binary'),
            ]),
        )),
        responses: [
            new OA\Response(response: 200, description: 'Logo tersimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Logo toko disimpan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/ProfilToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Profil toko belum diisi, simpan profil dulu', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil toko belum diatur.'),
            ])),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function unggahLogo(Request $request): JsonResponse
    {
        $request->validate(
            ['logo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:2048']],
            ['logo.mimes' => 'Logo harus berformat JPG atau PNG.', 'logo.max' => 'Ukuran logo maksimal 2 MB.'],
        );

        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        $this->logo->simpan($toko, $request->file('logo'));

        return $this->respons($toko, 'Logo toko disimpan.');
    }

    #[OA\Delete(
        path: '/api/toko/logo',
        operationId: 'hapusLogoToko',
        summary: 'Hapus logo toko (pemilik)',
        description: 'Setelah dihapus, aplikasi kembali menampilkan ikon toko bawaan.',
        security: [['sanctum' => []]],
        tags: ['Pengaturan Toko'],
        responses: [
            new OA\Response(response: 200, description: 'Logo dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Logo toko dihapus.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/ProfilToko'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Profil toko belum diisi', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil toko belum diatur.'),
            ])),
        ],
    )]
    public function hapusLogo(): JsonResponse
    {
        $toko = PengaturanToko::first();
        if (! $toko) {
            return $this->belumDiatur();
        }

        $this->logo->hapus($toko);

        return $this->respons($toko, 'Logo toko dihapus.');
    }

    private function respons(PengaturanToko $toko, string $pesan): JsonResponse
    {
        // Selalu 200, termasuk saat baris baru dibuat lewat PUT (resource bawaan akan memberi 201).
        return (new ProfilTokoResource($toko))->additional(['message' => $pesan])->response()->setStatusCode(200);
    }

    private function belumDiatur(): JsonResponse
    {
        return response()->json(['message' => 'Profil toko belum diatur.'], 404);
    }
}
