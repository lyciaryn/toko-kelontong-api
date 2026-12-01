<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfilController extends Controller
{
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
