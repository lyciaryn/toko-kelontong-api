<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Pengguna;
use App\Services\NotifikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

class KasirController extends Controller
{
    private const KOLOM = ['id_pengguna', 'nama', 'email', 'no_hp', 'status', 'terkunci_sampai'];

    #[OA\Get(
        path: '/api/kasir',
        operationId: 'daftarKasir',
        summary: 'Daftar kasir beserta aktivitas hari ini (pemilik)',
        description: 'Diurutkan berdasarkan nama. omzet_hari_ini dan transaksi_hari_ini tidak menghitung transaksi yang dibatalkan.',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        parameters: [new OA\Parameter(name: 'cari', in: 'query', required: false, description: 'Cari berdasarkan nama atau email', schema: new OA\Schema(type: 'string'), example: 'kasir')],
        responses: [
            new OA\Response(response: 200, description: 'Daftar kasir', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Daftar kasir berhasil diambil.'),
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/KasirDiDaftar')),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $cari = $request->query('cari');

        // select() harus sebelum withCount(), kalau tidak withCount memilih semua kolom (pengguna.*).
        $daftar = Pengguna::select([...self::KOLOM, 'gagal_login'])
            ->where('peran', 'kasir')
            ->when($cari, function ($query, $cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('nama', 'like', "%{$cari}%")
                        ->orWhere('email', 'like', "%{$cari}%");
                });
            })
            ->withCount([
                'transaksi as total_transaksi',
                'transaksi as transaksi_hari_ini' => fn ($q) => $this->hariIni($q),
            ])
            ->withSum(['transaksi as omzet_hari_ini' => fn ($q) => $this->hariIni($q)], 'total')
            ->orderBy('nama')
            ->get()
            // withSum mengirim desimal sebagai teks ("47000.00") atau null; jadikan angka.
            ->each(fn (Pengguna $kasir) => $kasir->omzet_hari_ini = (float) $kasir->omzet_hari_ini);

        return response()->json([
            'message' => 'Daftar kasir berhasil diambil.',
            'data' => $daftar,
        ]);
    }

    #[OA\Post(
        path: '/api/kasir',
        operationId: 'tambahKasir',
        summary: 'Buat akun kasir baru (pemilik)',
        description: 'Kasir langsung aktif dan bisa login dengan email dan password ini.',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['nama', 'email', 'password', 'password_confirmation'],
            properties: [
                new OA\Property(property: 'nama', type: 'string', maxLength: 100, example: 'Siti Aminah'),
                new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 150, example: 'siti@toko.test'),
                new OA\Property(property: 'no_hp', type: 'string', maxLength: 20, nullable: true, example: '081298765432'),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, example: 'kasir12345'),
                new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'kasir12345'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Kasir dibuat', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Akun kasir sukses dibuat.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Kasir'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function tambah(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $kasir = Pengguna::create([
            'nama' => $data['nama'],
            'email' => $data['email'],
            'no_hp' => $data['no_hp'] ?? null,
            'password_hash' => Hash::make($data['password']),
            'peran' => 'kasir',
            'status' => 'aktif',
            'dibuat_oleh' => $request->user()->id_pengguna,
            'preferensi_notifikasi' => Pengguna::PREF_NOTIF_DEFAULT,
        ]);

        app(NotifikasiService::class)->kirim('akun_kasir', "Akun kasir {$kasir->nama} dibuat",
            "{$kasir->email} bisa langsung masuk dan mencatat transaksi.", 'pemilik');

        return response()->json([
            'message' => 'Akun kasir sukses dibuat.',
            'data' => $kasir->only(self::KOLOM),
        ], 201);
    }

    #[OA\Patch(
        path: '/api/kasir/{id}',
        operationId: 'ubahKasir',
        summary: 'Ubah nama dan nomor HP kasir (pemilik)',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, description: 'id_pengguna milik kasir', schema: new OA\Schema(type: 'integer'), example: 2)],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['nama'],
            properties: [
                new OA\Property(property: 'nama', type: 'string', maxLength: 100, example: 'Kasir Utama'),
                new OA\Property(property: 'no_hp', type: 'string', maxLength: 20, nullable: true, example: '082562159321'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Kasir diperbarui', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Data kasir berhasil diperbarui.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Kasir'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Kasir tidak ditemukan (atau id itu milik pemilik)', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Data tidak ditemukan.')])),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ubah(Request $request, int $id): JsonResponse
    {
        $kasir = $this->cariKasir($id);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'max:20'],
        ]);

        $kasir->update($data);

        return response()->json([
            'message' => 'Data kasir berhasil diperbarui.',
            'data' => $kasir->only(self::KOLOM),
        ]);
    }

    #[OA\Patch(
        path: '/api/kasir/{id}/status',
        operationId: 'ubahStatusKasir',
        summary: 'Aktifkan atau nonaktifkan kasir (pemilik)',
        description: 'Saat dinonaktifkan, semua token kasir itu dihapus sehingga ia langsung keluar dari aplikasi dan tidak bisa login lagi.',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, description: 'id_pengguna milik kasir', schema: new OA\Schema(type: 'integer'), example: 2)],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', enum: ['aktif', 'nonaktif'], example: 'nonaktif')],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Status diubah (pesan: "Kasir diaktifkan." atau "Kasir dinonaktifkan.")', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kasir dinonaktifkan.'),
                new OA\Property(property: 'data', ref: '#/components/schemas/Kasir'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Kasir tidak ditemukan (atau id itu milik pemilik)', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Data tidak ditemukan.')])),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function ubahStatus(Request $request, int $id): JsonResponse
    {
        $kasir = $this->cariKasir($id);

        $data = $request->validate([
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        $kasir->update($data);

        if ($data['status'] === 'nonaktif') {
            $kasir->tokens()->delete();
        }

        if ($kasir->wasChanged('status')) {
            $nama = explode(' ', $kasir->nama)[0];
            app(NotifikasiService::class)->kirim('akun_kasir',
                "Akun {$kasir->nama} ".($data['status'] === 'aktif' ? 'diaktifkan' : 'dinonaktifkan'),
                $data['status'] === 'aktif' ? "{$nama} bisa masuk lagi." : "{$nama} tidak bisa masuk sampai akunnya diaktifkan lagi.",
                'pemilik');
        }

        return response()->json([
            'message' => $data['status'] === 'aktif' ? 'Kasir diaktifkan.' : 'Kasir dinonaktifkan.',
            'data' => $kasir->only(self::KOLOM),
        ]);
    }

    #[OA\Post(
        path: '/api/kasir/{id}/reset-password',
        operationId: 'resetPasswordKasir',
        summary: 'Atur ulang password kasir (pemilik)',
        description: 'Dipakai saat kasir lupa password atau akunnya terkunci. Kunci login dibuka dan semua sesi kasir itu dihapus.',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, description: 'id_pengguna milik kasir', schema: new OA\Schema(type: 'integer'), example: 2)],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['password_baru', 'password_baru_confirmation'],
            properties: [
                new OA\Property(property: 'password_baru', type: 'string', format: 'password', minLength: 8, example: 'kasirBaru1'),
                new OA\Property(property: 'password_baru_confirmation', type: 'string', format: 'password', example: 'kasirBaru1'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Password direset', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Password kasir berhasil direset.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Kasir tidak ditemukan (atau id itu milik pemilik)', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Data tidak ditemukan.')])),
            new OA\Response(ref: '#/components/responses/Validasi', response: 422),
        ],
    )]
    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $kasir = $this->cariKasir($id);

        $data = $request->validate([
            'password_baru' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $kasir->update([
            'password_hash' => Hash::make($data['password_baru']),
            'gagal_login' => 0,
            'terkunci_sampai' => null,
        ]);

        $kasir->tokens()->delete();

        return response()->json([
            'message' => 'Password kasir berhasil direset.',
        ]);
    }

    #[OA\Delete(
        path: '/api/kasir/{id}',
        operationId: 'hapusKasir',
        summary: 'Hapus akun kasir (pemilik)',
        description: 'Hanya kasir yang belum pernah mencatat transaksi yang bisa dihapus. Kasir yang sudah punya transaksi cukup dinonaktifkan agar riwayat tetap utuh.',
        security: [['sanctum' => []]],
        tags: ['Kelola Kasir'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, description: 'id_pengguna milik kasir', schema: new OA\Schema(type: 'integer'), example: 2)],
        responses: [
            new OA\Response(response: 200, description: 'Kasir dihapus', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Akun kasir berhasil dihapus.'),
            ])),
            new OA\Response(ref: '#/components/responses/TidakLogin', response: 401),
            new OA\Response(ref: '#/components/responses/BukanPemilik', response: 403),
            new OA\Response(response: 404, description: 'Kasir tidak ditemukan (atau id itu milik pemilik)', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Data tidak ditemukan.')])),
            new OA\Response(response: 409, description: 'Kasir sudah punya transaksi', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Kasir ini sudah punya transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.'),
            ])),
        ],
    )]
    public function hapus(int $id): JsonResponse
    {
        $kasir = $this->cariKasir($id);

        if ($kasir->transaksi()->exists()) {
            return response()->json([
                'message' => 'Kasir ini sudah punya transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ], 409);
        }

        $kasir->tokens()->delete();
        $kasir->delete();

        return response()->json([
            'message' => 'Akun kasir berhasil dihapus.',
        ]);
    }

    private function cariKasir(int $id): Pengguna
    {
        return Pengguna::where('peran', 'kasir')->findOrFail($id);
    }

    /** Transaksi hari ini yang tidak dibatalkan, untuk ringkasan di daftar kasir. */
    private function hariIni($query)
    {
        return $query->whereDate('waktu', today())->where('status', '!=', 'dibatalkan');
    }
}
