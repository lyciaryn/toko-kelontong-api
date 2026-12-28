<?php

namespace App\Services;

use App\Models\Kategori;
use App\Models\PengaturanToko;
use App\Models\Produk;
use App\Models\Satuan;
use DateTimeImmutable;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class ImporProdukService
{
    public const KOLOM = [
        'nama', 'kategori', 'harga_beli', 'harga_jual', 'stok', 'satuan', 'barcode', 'stok_minimum',
        'harga_beli_kemasan', 'isi_kemasan', 'tgl_kedaluwarsa',
    ];

    private const KOLOM_WAJIB = ['nama_produk', 'kategori', 'harga_beli', 'harga_jual', 'stok', 'satuan'];

    /** Nama kolom lain yang diterima, mis. dari warung.xlsx ("Product", "Harga Satuan"). */
    private const ALIAS = [
        'product' => 'nama_produk', 'nama' => 'nama_produk', 'produk' => 'nama_produk',
        'harga_satuan' => 'harga_beli', 'harga_jual_satuan' => 'harga_jual',
    ];

    private array $kategori = [];

    private array $satuan = [];

    private array $namaTerpakai = [];

    private array $barcodeTerpakai = [];

    public function impor(string $path): array
    {
        $baris = $this->bacaBaris($path);
        $this->muatReferensi();
        $minimumBawaan = (float) (PengaturanToko::query()->value('stok_minimum_default') ?? 0);

        $berhasil = [];
        $gagal = [];

        foreach ($baris as $nomor => $data) {
            // Beli per dus/renteng: harga_beli dikosongkan, dihitung dari harga kemasan ÷ isi.
            $dariKemasan = $data['harga_beli'] === '' && $data['harga_beli_kemasan'] !== ''
                && $this->angka($data['harga_beli_kemasan']) && $this->angka($data['isi_kemasan']) && (float) $data['isi_kemasan'] > 0;
            if ($dariKemasan) {
                $data['harga_beli'] = (string) round((float) $data['harga_beli_kemasan'] / (float) $data['isi_kemasan']);
            }

            $alasan = $this->alasanGagal($data);
            if ($alasan !== null) {
                $gagal[] = ['baris' => $nomor, 'nama' => $data['nama_produk'], 'alasan' => $alasan];

                continue;
            }

            $produk = Produk::create([
                'nama_produk' => $data['nama_produk'],
                'id_kategori' => $this->kategori[mb_strtolower($data['kategori'])],
                'id_satuan' => $this->satuan[mb_strtolower($data['satuan'])],
                'barcode' => $data['barcode'] ?: null,
                'harga_beli' => $data['harga_beli'],
                'harga_jual' => $data['harga_jual'],
                'stok' => $data['stok'],
                'stok_minimum' => is_numeric($data['stok_minimum']) ? $data['stok_minimum'] : $minimumBawaan,
                'tgl_kedaluwarsa' => $this->tanggal($data['tgl_kedaluwarsa']),
            ]);

            $this->namaTerpakai[mb_strtolower($data['nama_produk'])] = true;
            if ($data['barcode'] !== '') {
                $this->barcodeTerpakai[$data['barcode']] = true;
            }
            $berhasil[] = [
                'nama_produk' => $produk->nama_produk,
                'harga_jual' => (float) $produk->harga_jual,
                'harga_beli' => (float) $produk->harga_beli,
                'dari_kemasan' => $dariKemasan,
            ];
        }

        return [
            'berhasil' => count($berhasil),
            'gagal' => count($gagal),
            'baris_gagal' => $gagal,
            'produk_baru' => $berhasil,
        ];
    }

    private function bacaBaris(string $path): array
    {
        try {
            $isi = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'file' => 'Berkas tidak dapat dibaca. Pastikan format Excel atau CSV tidak rusak.',
            ]);
        }
        $header = array_map(function ($h) {
            $kunci = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $h)), '_');

            return self::ALIAS[$kunci] ?? $kunci;
        }, array_shift($isi) ?? []);

        $kosong = array_fill_keys([...self::KOLOM_WAJIB, 'barcode', 'stok_minimum', 'harga_beli_kemasan', 'isi_kemasan', 'tgl_kedaluwarsa'], '');
        $baris = [];

        foreach ($isi as $i => $sel) {
            $nilai = array_map(
                fn ($v) => trim((string) (is_float($v) && floor($v) === $v ? number_format($v, 0, '', '') : $v)),
                array_pad(array_slice($sel, 0, count($header)), count($header), null),
            );
            if (! array_filter($nilai, fn ($v) => $v !== '')) {
                continue;
            }
            $baris[$i + 2] = array_merge($kosong, array_combine($header, $nilai));
        }

        if (! $baris) {
            throw ValidationException::withMessages([
                'file' => 'File kosong. Isi minimal satu baris data di bawah nama kolom.',
            ]);
        }

        $hilang = array_diff(self::KOLOM_WAJIB, $header);
        // Kolom harga_beli boleh tidak ada kalau harga beli diisi per kemasan.
        if (in_array('harga_beli_kemasan', $header) && in_array('isi_kemasan', $header)) {
            $hilang = array_diff($hilang, ['harga_beli']);
        }
        if ($hilang) {
            $nama = implode(', ', array_map(fn ($k) => $k === 'nama_produk' ? 'nama' : $k, $hilang));

            throw ValidationException::withMessages([
                'file' => "Kolom wajib tidak ditemukan: {$nama}. Gunakan format kolom di atas.",
            ]);
        }

        return $baris;
    }

    private function muatReferensi(): void
    {
        $this->kategori = Kategori::all()
            ->mapWithKeys(fn ($k) => [mb_strtolower($k->nama_kategori) => $k->id_kategori])
            ->all();
        $this->satuan = Satuan::all()->flatMap(fn ($s) => [
            mb_strtolower($s->singkatan) => $s->id_satuan,
            mb_strtolower($s->nama_satuan) => $s->id_satuan,
        ])->all();
        $this->namaTerpakai = Produk::pluck('nama_produk')
            ->mapWithKeys(fn ($nama) => [mb_strtolower($nama) => true])
            ->all();
        $this->barcodeTerpakai = Produk::withTrashed()->whereNotNull('barcode')->pluck('barcode')
            ->mapWithKeys(fn ($kode) => [$kode => true])
            ->all();
    }

    private function alasanGagal(array $data): ?string
    {
        ['nama_produk' => $nama, 'kategori' => $kategori, 'harga_beli' => $beli, 'harga_jual' => $jual,
            'stok' => $stok, 'satuan' => $satuan, 'barcode' => $barcode, 'tgl_kedaluwarsa' => $kedaluwarsa,
            'harga_beli_kemasan' => $kemasan, 'isi_kemasan' => $isi] = $data;

        return match (true) {
            $nama === '' => 'Nama produk kosong',
            mb_strlen($nama) > 100 => 'Nama produk lebih dari 100 karakter',
            isset($this->namaTerpakai[mb_strtolower($nama)]) => 'Produk dengan nama ini sudah terdaftar',
            $kategori === '' => 'Kategori kosong',
            ! isset($this->kategori[mb_strtolower($kategori)]) => "Kategori “{$kategori}” tidak ditemukan",
            $beli === '' && $kemasan !== '' && $isi === '' => 'harga_beli_kemasan terisi tapi isi_kemasan kosong',
            $beli === '' && $kemasan !== '' && ! ($this->angka($isi) && (float) $isi > 0) => "isi_kemasan harus angka lebih dari 0 ({$isi})",
            $beli === '' => 'Harga beli kosong. Isi harga_beli, atau harga_beli_kemasan + isi_kemasan',
            $jual === '' => 'Harga jual kosong',
            ! $this->angka($beli) || ! $this->angka($jual) => 'Harga harus berupa angka',
            (float) $beli < 0 || (float) $jual < 0 => 'Harga tidak boleh negatif',
            (float) $jual < (float) $beli => "Harga jual ({$this->rupiah($jual)}) lebih kecil dari harga beli ({$this->rupiah($beli)})",
            ! $this->angka($stok) => 'Stok kosong atau bukan angka',
            (float) $stok < 0 => "Stok tidak boleh negatif ({$stok})",
            ! isset($this->satuan[mb_strtolower($satuan)]) => "Satuan “{$satuan}” belum terdaftar. Tambahkan di Pengaturan › Satuan.",
            $barcode !== '' && ! preg_match('/^\d{8,13}$/', $barcode) => 'Barcode harus 8 sampai 13 digit angka',
            isset($this->barcodeTerpakai[$barcode]) => 'Barcode sudah dipakai produk lain',
            $kedaluwarsa !== '' && $this->tanggal($kedaluwarsa) === null => "Tanggal kedaluwarsa “{$kedaluwarsa}” tidak valid. Pakai format TTTT-BB-HH.",
            $kedaluwarsa !== '' && $this->tanggal($kedaluwarsa) < today()->toDateString() => 'Tanggal kedaluwarsa sudah lewat',
            default => null,
        };
    }

    private function angka(string $nilai): bool
    {
        return is_numeric($nilai) && ! preg_match('/^\d{1,3}(\.\d{3})+$/', $nilai);
    }

    private function rupiah(string $nilai): string
    {
        return 'Rp'.number_format((float) $nilai, 0, ',', '.');
    }

    private function tanggal(string $nilai): ?string
    {
        if ($nilai === '') {
            return null;
        }
        if (is_numeric($nilai)) {
            return Date::excelToDateTimeObject((float) $nilai)->format('Y-m-d');
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $tanggal = DateTimeImmutable::createFromFormat("!{$format}", $nilai);
            if ($tanggal && DateTimeImmutable::getLastErrors() === false) {
                return $tanggal->format('Y-m-d');
            }
        }

        return null;
    }
}
