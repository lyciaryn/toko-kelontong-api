<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

class ProfilController extends Controller
{
    #[OA\Patch(
        path: '/api/auth/profil',
        operationId: 'ubahProfil',
        summary: 'Ubah nama dan nomor HP akun sendiri',
        description: 'Email dan peran tidak bisa diubah lewat endpoint ini.',
        security: [['sanctum' => []]],
        tags: ['Profil'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['nama'],
            properties: [
                new OA\Property(property: 'nama', type: 'string', maxLength: 100, example: 'Pemilik Toko'),
                new OA\Property(property: 'no_hp', type: 'string', maxLength: 20, nullable: true, example: '081234567890'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Profil diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Profil berhasil diperbarui.'),
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'id_pengguna', type: 'integer', example: 1),
                    new OA\Property(property: 'nama', type: 'string', example: 'Pemilik Toko'),
                    new OA\Property(property: 'email', type: 'string', example: 'pemilik@toko.test'),
                    new OA\Property(property: 'no_hp', type: 'string', nullable: true, example: '081234567890'),
                    new OA\Property(property: 'peran', type: 'string', enum: ['pemilik', 'kasir']),
                    new OA\Property(property: 'status', type: 'string', example: 'aktif'),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'max:20'],
        ]);
        $user = $request->user();
        $user->update($data);

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => $user->only(['id_pengguna', 'nama', 'email', 'no_hp', 'peran', 'status']),
        ]);
    }

    #[OA\Put(
        path: '/api/auth/password',
        operationId: 'gantiPassword',
        summary: 'Ganti password akun sendiri',
        description: 'Setelah berhasil, semua perangkat lain otomatis logout. Token yang dipakai request ini tetap berlaku.',
        security: [['sanctum' => []]],
        tags: ['Profil'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['password_lama', 'password_baru', 'password_baru_confirmation'],
            properties: [
                new OA\Property(property: 'password_lama', type: 'string', format: 'password', example: 'password'),
                new OA\Property(property: 'password_baru', type: 'string', format: 'password', minLength: 8, example: 'rahasiaBaru1'),
                new OA\Property(property: 'password_baru_confirmation', type: 'string', format: 'password', example: 'rahasiaBaru1'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Password diganti', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Password sudah di-set ulang'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(response: 422, description: 'Password lama salah atau password baru tidak valid', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Password lama salah.'),
                new OA\Property(property: 'errors', type: 'object', example: ['password_lama' => ['Password lama salah.']]),
            ])),
        ],
    )]
    public function setNewPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password_lama' => ['required', 'current_password'],
            'password_baru' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->update(['password_hash' => Hash::make($data['password_baru'])]);

        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json([
            'message' => 'Password sudah di-set ulang',
        ]);
    }

    /**
     * Nyalakan/matikan jenis notifikasi untuk akun yang sedang login.
     * Hanya kunci yang dikenal (lihat Pengguna::PREF_NOTIF_DEFAULT) yang diterima;
     * kunci yang tidak dikirim tetap memakai nilai lamanya.
     */
    #[OA\Patch(
        path: '/api/auth/notifikasi',
        operationId: 'ubahPreferensiNotifikasi',
        summary: 'Nyalakan/matikan jenis notifikasi',
        description: 'Kirim hanya kunci yang ingin diubah; kunci lain tetap memakai nilai lamanya. Kunci yang dikenal: stok_menipis, kedaluwarsa, transaksi_besar, tutup_kas.',
        security: [['sanctum' => []]],
        tags: ['Profil'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['preferensi_notifikasi'],
            properties: [
                new OA\Property(property: 'preferensi_notifikasi', type: 'object', example: ['tutup_kas' => false], properties: [
                    new OA\Property(property: 'stok_menipis', type: 'boolean'),
                    new OA\Property(property: 'kedaluwarsa', type: 'boolean'),
                    new OA\Property(property: 'transaksi_besar', type: 'boolean'),
                    new OA\Property(property: 'tutup_kas', type: 'boolean'),
                ]),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan disimpan', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Pengaturan notifikasi disimpan.'),
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'preferensi_notifikasi', ref: '#/components/schemas/PreferensiNotifikasi'),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ubahPreferensiNotifikasi(Request $request): JsonResponse
    {
        $kunci = array_keys(Pengguna::PREF_NOTIF_DEFAULT);
        $aturan = ['preferensi_notifikasi' => ['required', 'array:'.implode(',', $kunci)]];
        foreach ($kunci as $k) {
            $aturan["preferensi_notifikasi.$k"] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($aturan);

        $user = $request->user();
        $user->update([
            'preferensi_notifikasi' => array_merge(
                Pengguna::PREF_NOTIF_DEFAULT,
                $user->preferensi_notifikasi ?? [],
                array_map('boolval', $data['preferensi_notifikasi']),
            ),
        ]);

        return response()->json([
            'message' => 'Pengaturan notifikasi disimpan.',
            'data' => ['preferensi_notifikasi' => $user->preferensi_notifikasi],
        ]);
    }
}
