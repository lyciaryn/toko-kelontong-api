<?php

namespace App\Services;

use App\Models\Produk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class FotoProdukService
{
    private const DISK = 'public';

    private const FOLDER = 'produk';

    public function simpan(Produk $produk, UploadedFile $foto): void
    {
        $lama = $produk->getRawOriginal('foto_url');

        $produk->update(['foto_url' => $foto->store(self::FOLDER, self::DISK)]);

        $this->hapusBerkas($lama);
    }

    public function hapus(Produk $produk): void
    {
        $lama = $produk->getRawOriginal('foto_url');

        $produk->update(['foto_url' => null]);

        $this->hapusBerkas($lama);
    }

    private function hapusBerkas(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
