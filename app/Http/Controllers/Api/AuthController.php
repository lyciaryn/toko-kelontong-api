<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Pengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    /** Akun dikunci sementara setelah gagal login sebanyak ini. */
    private const BATAS_GAGAL_LOGIN = 5;

    private const LAMA_KUNCI_MENIT = 15;

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = Pengguna::create([
            'nama' => $data['nama'],
            'email' => $data['email'],
            'no_hp' => $data['no_hp'] ?? null,
            'password_hash' => Hash::make($data['password']),
            'peran' => 'pemilik',
            'status' => 'aktif',
            'preferensi_notifikasi' => [
                'stok_menipis' => true,
                'kedaluwarsa' => true,
                'transaksi_besar' => true,
                'tutup_kas' => true,
            ],
        ]);

        $token = $user->createToken('aplikasi-mobile')->plainTextToken;

        return response()->json([
            'message' => 'Registrasi Sukses.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'pengguna' => $user->only(['id_pengguna', 'nama', 'email', 'peran']),
            ],
        ], 201);
    }

    #[OA\Post(
        path: '/api/auth/login',
        operationId: 'login',
        summary: 'Login dan dapatkan token API',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'kasir@toko.test'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password'),
                    new OA\Property(property: 'nama_perangkat', type: 'string', example: 'Android Kasir', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Login berhasil.'),
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'token', type: 'string', example: '1|AbCdEf...'),
                            new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                            new OA\Property(property: 'pengguna', type: 'object', properties: [
                                new OA\Property(property: 'id_pengguna', type: 'integer', example: 2),
                                new OA\Property(property: 'nama', type: 'string', example: 'Kasir Utama'),
                                new OA\Property(property: 'email', type: 'string', example: 'kasir@toko.test'),
                                new OA\Property(property: 'peran', type: 'string', enum: ['pemilik', 'kasir']),
                            ]),
                        ]),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Email atau password salah'),
            new OA\Response(response: 403, description: 'Akun nonaktif'),
            new OA\Response(response: 422, description: 'Input tidak valid'),
            new OA\Response(response: 423, description: 'Akun terkunci sementara karena terlalu sering gagal login'),
        ],
    )]
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'nama_perangkat' => ['nullable', 'string', 'max:100'],
        ]);

        $pengguna = Pengguna::where('email', $data['email'])->first();

        if ($pengguna?->terkunci_sampai?->isFuture()) {
            return response()->json([
                'message' => 'Akun terkunci sampai '.$pengguna->terkunci_sampai->format('H:i').' karena terlalu sering gagal login.',
            ], 423);
        }

        if (! $pengguna || ! Hash::check($data['password'], $pengguna->password_hash)) {
            if ($pengguna) {
                $gagal = $pengguna->gagal_login + 1;
                $pengguna->update([
                    'gagal_login' => $gagal >= self::BATAS_GAGAL_LOGIN ? 0 : $gagal,
                    'terkunci_sampai' => $gagal >= self::BATAS_GAGAL_LOGIN ? now()->addMinutes(self::LAMA_KUNCI_MENIT) : null,
                ]);
            }

            return response()->json(['message' => 'Email atau password salah.'], 401);
        }

        if ($pengguna->status !== 'aktif') {
            return response()->json(['message' => 'Akun ini sudah dinonaktifkan.'], 403);
        }

        $pengguna->update(['gagal_login' => 0, 'terkunci_sampai' => null]);
        $token = $pengguna->createToken($data['nama_perangkat'] ?? 'aplikasi-mobile')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'pengguna' => $pengguna->only(['id_pengguna', 'nama', 'email', 'peran']),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'message' => 'Data akun dimuat.',
            'data' => $user->only(['id_pengguna', 'nama', 'email', 'no_hp', 'peran', 'status']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Berhasil Log Out.',
        ]);
    }
}
