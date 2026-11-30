<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Pengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class KasirController extends Controller
{
    private const KOLOM = ['id_pengguna', 'nama', 'email', 'no_hp', 'status', 'terkunci_sampai'];

    public function index(Request $request): JsonResponse
    {
        $cari = $request->query('cari');

        $daftar = Pengguna::where('peran', 'kasir')
            ->when($cari, function ($query, $cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('nama', 'like', "%{$cari}%")
                        ->orWhere('email', 'like', "%{$cari}%");
                });
            })
            ->orderBy('nama')
            ->get(self::KOLOM);

        return response()->json([
            'message' => 'Daftar kasir berhasil diambil.',
            'data' => $daftar,
        ]);
    }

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

        return response()->json([
            'message' => 'Akun kasir sukses dibuat.',
            'data' => $kasir->only(self::KOLOM),
        ], 201);
    }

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

        return response()->json([
            'message' => $data['status'] === 'aktif' ? 'Kasir diaktifkan.' : 'Kasir dinonaktifkan.',
            'data' => $kasir->only(self::KOLOM),
        ]);
    }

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
}
