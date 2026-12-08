<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Services\NotifikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    /** Akun dikunci sementara setelah gagal login sebanyak ini. */
    private const BATAS_GAGAL_LOGIN = 5;

    private const LAMA_KUNCI_MENIT = 15;

    /** Setelah sekian kali salah password, pemilik sudah diberi tahu walau akun belum terkunci. */
    private const PERINGATAN_GAGAL_LOGIN = 3;

    #[OA\Post(
        path: '/api/auth/register',
        operationId: 'register',
        summary: 'Registrasi akun pemilik toko',
        description: 'Akun yang dibuat lewat endpoint ini selalu berperan pemilik. Akun kasir dibuat pemilik lewat POST /api/kasir. Dibatasi 10 permintaan per menit. Token langsung dikirim sehingga aplikasi tidak perlu login lagi.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nama', 'email', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'nama', type: 'string', maxLength: 100, example: 'Budi Santoso'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 150, example: 'budi@toko.test'),
                    new OA\Property(property: 'no_hp', type: 'string', maxLength: 20, nullable: true, example: '081234567890'),
                    new OA\Property(property: 'nama_toko', type: 'string', maxLength: 100, nullable: true, example: 'Toko Berkah Sari', description: 'Nama toko baru. Dipakai hanya kalau toko belum ada.'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, example: 'rahasia123'),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'rahasia123'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Akun pemilik dibuat dan langsung login', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Registrasi Sukses.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/TokenLogin'),
            ])),
            new OA\Response(response: 422, description: 'Input tidak valid, mis. email sudah terdaftar atau konfirmasi password tidak sama', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Email sudah dipakai. (dan 1 kesalahan lainnya)'),
                new OA\Property(property: 'errors', type: 'object', example: ['email' => ['Email sudah dipakai.'], 'password' => ['Konfirmasi password tidak sama.']]),
            ])),
            new OA\Response(response: 429, description: 'Terlalu banyak percobaan, tunggu satu menit'),
        ],
    )]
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
            'preferensi_notifikasi' => Pengguna::PREF_NOTIF_DEFAULT,
        ]);

        // Satu aplikasi = satu toko. Toko baru dibuat dari registrasi pertama; alamat dan
        // WhatsApp dilengkapi pemilik nanti di Pengaturan > Profil toko.
        if (filled($data['nama_toko'] ?? null) && ! PengaturanToko::exists()) {
            PengaturanToko::create(['nama_toko' => $data['nama_toko'], 'alamat' => '', 'no_whatsapp' => '']);
        }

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
        description: 'Berlaku untuk pemilik dan kasir. Simpan data.token, lalu kirim di setiap request berikutnya sebagai header Authorization: Bearer <token>. Lihat data.pengguna.peran untuk menentukan menu yang ditampilkan.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'pemilik@toko.test'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password'),
                    new OA\Property(property: 'nama_perangkat', type: 'string', example: 'Android Kasir', nullable: true, description: 'Nama perangkat untuk token ini (opsional)'),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'message', type: 'string', example: 'Login berhasil.'),
                    new OA\Property(property: 'data', ref: '#/components/schemas/TokenLogin'),
                ]),
            ),
            new OA\Response(response: 401, description: 'Email atau password salah', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Email atau password salah.'),
            ])),
            new OA\Response(response: 403, description: 'Akun nonaktif', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Akun ini sudah dinonaktifkan.'),
            ])),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
            new OA\Response(response: 423, description: 'Akun terkunci 15 menit setelah 5 kali salah password', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Akun terkunci sampai 14:20 karena terlalu sering gagal login.'),
            ])),
            new OA\Response(response: 429, description: 'Terlalu banyak percobaan (maks. 10 per menit)'),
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
                $terkunci = $gagal >= self::BATAS_GAGAL_LOGIN;
                $pengguna->update([
                    'gagal_login' => $terkunci ? 0 : $gagal,
                    'terkunci_sampai' => $terkunci ? now()->addMinutes(self::LAMA_KUNCI_MENIT) : null,
                ]);
                $this->kabariPemilik($pengguna, $gagal, $terkunci);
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

    #[OA\Get(
        path: '/api/auth/me',
        operationId: 'akunSaya',
        summary: 'Data akun yang sedang login',
        description: 'Dipakai saat aplikasi dibuka untuk memastikan token masih berlaku dan memuat profil serta pengaturan notifikasi.',
        security: [['sanctum' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Data akun', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Data akun dimuat.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Akun'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    #[OA\Get(
        path: '/api/user',
        operationId: 'akunSayaLama',
        summary: 'Sama dengan GET /api/auth/me (alamat lama)',
        description: 'Dipertahankan agar klien lama tidak rusak. Gunakan GET /api/auth/me untuk kode baru.',
        deprecated: true,
        security: [['sanctum' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Data akun', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Data akun dimuat.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Akun'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'message' => 'Data akun dimuat.',
            'data' => $user->only(['id_pengguna', 'nama', 'email', 'no_hp', 'peran', 'status', 'preferensi_notifikasi']),
        ]);
    }

    #[OA\Post(
        path: '/api/auth/logout',
        operationId: 'logout',
        summary: 'Logout dari perangkat ini',
        description: 'Hanya token yang dipakai request ini yang dihapus. Perangkat lain yang login dengan akun yang sama tetap masuk.',
        security: [['sanctum' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Token dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Berhasil Log Out.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
        ],
    )]
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Berhasil Log Out.',
        ]);
    }

    /** Notifikasi "Keamanan akun" ke pemilik: saat 3 kali salah password dan saat akun terkunci. */
    private function kabariPemilik(Pengguna $akun, int $gagal, bool $terkunci): void
    {
        $nama = explode(' ', $akun->nama)[0];
        if ($terkunci) {
            app(NotifikasiService::class)->kirim('keamanan', "Akun {$nama} terkunci ".self::LAMA_KUNCI_MENIT.' menit',
                self::BATAS_GAGAL_LOGIN." kali salah password ke {$akun->email}. Terbuka lagi pukul {$akun->terkunci_sampai->format('H.i')}, atau reset password-nya sekarang.",
                'pemilik');
        } elseif ($gagal === self::PERINGATAN_GAGAL_LOGIN) {
            app(NotifikasiService::class)->kirim('keamanan', self::PERINGATAN_GAGAL_LOGIN.' kali gagal masuk',
                "Ada {$gagal} percobaan masuk gagal ke akun {$akun->email}. Jika bukan pemilik akun, reset password-nya.",
                'pemilik');
        }
    }
}
