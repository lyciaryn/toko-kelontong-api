<?php

namespace App\Services;

use App\Models\PengaturanToko;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Simpan dan hapus berkas logo toko di disk public (folder storage/app/public/toko). */
class LogoTokoService
{
    private const DISK = 'public';

    private const FOLDER = 'toko';

    public function simpan(PengaturanToko $toko, UploadedFile $logo): void
    {
        $lama = $toko->getRawOriginal('logo_url');

        $toko->update(['logo_url' => $logo->store(self::FOLDER, self::DISK)]);

        $this->hapusBerkas($lama);
    }

    public function hapus(PengaturanToko $toko): void
    {
        $lama = $toko->getRawOriginal('logo_url');

        $toko->update(['logo_url' => null]);

        $this->hapusBerkas($lama);
    }

    /** Logo dari seeder bisa berupa URL luar; yang seperti itu tidak ada berkasnya di disk. */
    private function hapusBerkas(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
