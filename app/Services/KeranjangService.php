<?php

namespace App\Services;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Keranjang belanja milik tiap kasir, disimpan di cache (bukan tabel)
 * sampai di-checkout menjadi transaksi.
 * Isi cache: [id_produk => qty], urut sesuai waktu produk ditambahkan.
 */
class KeranjangService
{
    private const BERLAKU_JAM = 12;

    public function isi(Pengguna $pengguna): array
    {
        return Cache::get($this->kunci($pengguna), []);
    }

    /**
     * Tambah produk (dari tombol +, kartu produk, atau scan). Qty dijumlahkan jika sudah ada.
     *
     * @throws ValidationException jika stok habis, tidak cukup, atau qty tidak sesuai satuan
     */
    public function tambah(Pengguna $pengguna, Produk $produk, float $qty): array
    {
        $produk->loadMissing('satuan');
        $this->cekDesimal($produk, $qty);

        $isi = $this->isi($pengguna);
        $sudahAda = (float) ($isi[$produk->id_produk] ?? 0);
        $stok = (float) $produk->stok;
        $unit = $produk->satuan->singkatan;

        if ($stok <= 0) {
            $this->tolak("{$produk->nama_produk} sedang habis. Transaksi tidak bisa menambah produk ini.");
        }

        if ($sudahAda + $qty > $stok) {
            $this->tolak($sudahAda >= $stok
                ? sprintf('Stok %s tidak cukup. Tersisa %s %s dan semuanya sudah di keranjang.', $produk->nama_produk, Format::angka($stok), $unit)
                : sprintf('Stok %s tidak cukup. Tersisa %s %s, di keranjang sudah %s.', $produk->nama_produk, Format::angka($stok), $unit, Format::angka($sudahAda)));
        }

        $isi[$produk->id_produk] = $sudahAda + $qty;
        $this->simpan($pengguna, $isi);

        return $this->ringkasan($isi);
    }

    /**
     * Ubah qty satu baris keranjang (tombol + / − di layar keranjang).
     *
     * @throws NotFoundHttpException jika produk tidak ada di keranjang
     * @throws ValidationException jika qty melebihi stok atau tidak sesuai satuan
     */
    public function ubah(Pengguna $pengguna, Produk $produk, float $qty): array
    {
        $isi = $this->isi($pengguna);
        $this->pastikanAda($isi, $produk->id_produk);

        $produk->loadMissing('satuan');
        $this->cekDesimal($produk, $qty);

        if ($qty > (float) $produk->stok) {
            $this->tolak(sprintf('Stok %s hanya %s %s. Jumlah tidak bisa ditambah.',
                $produk->nama_produk, Format::angka($produk->stok), $produk->satuan->singkatan));
        }

        $isi[$produk->id_produk] = $qty;
        $this->simpan($pengguna, $isi);

        return $this->ringkasan($isi);
    }

    /** @throws NotFoundHttpException jika produk tidak ada di keranjang */
    public function hapus(Pengguna $pengguna, int $idProduk): array
    {
        $isi = $this->isi($pengguna);
        $this->pastikanAda($isi, $idProduk);

        unset($isi[$idProduk]);
        $this->simpan($pengguna, $isi);

        return $this->ringkasan($isi);
    }

    public function kosongkan(Pengguna $pengguna): array
    {
        Cache::forget($this->kunci($pengguna));

        return $this->ringkasan([]);
    }

    /** Buang produk yang sudah dihapus pemilik dari keranjang. */
    public function buangProdukHilang(Pengguna $pengguna, array $idHilang): void
    {
        $isi = array_diff_key($this->isi($pengguna), array_flip($idHilang));
        $this->simpan($pengguna, $isi);
    }

    /** Ubah isi keranjang menjadi daftar item dengan harga terkini dan total. */
    public function ringkasan(array $isi): array
    {
        $produk = Produk::with('satuan')->whereKey(array_keys($isi))->get()->keyBy('id_produk');

        $items = [];
        foreach ($isi as $idProduk => $qty) {
            $p = $produk->get($idProduk);
            if (! $p) {
                continue; // produk sudah dihapus pemilik; checkout akan menolak dan membersihkannya
            }

            $stok = (float) $p->stok;
            $items[] = [
                'id_produk' => $p->id_produk,
                'nama_produk' => $p->nama_produk,
                'barcode' => $p->barcode,
                'foto_url' => $p->foto_url,
                'satuan' => $p->satuan->singkatan,
                'boleh_desimal' => $p->satuan->boleh_desimal,
                'harga_jual' => (float) $p->harga_jual,
                'qty' => (float) $qty,
                'subtotal' => round($qty * (float) $p->harga_jual, 2),
                'stok_tersedia' => $stok,
                'batas_stok' => $qty >= $stok,
            ];
        }

        return [
            'items' => $items,
            'jumlah_produk' => count($items),
            'jumlah_item' => (float) array_sum(array_column($items, 'qty')),
            'total' => round(array_sum(array_column($items, 'subtotal')), 2),
        ];
    }

    private function simpan(Pengguna $pengguna, array $isi): void
    {
        $isi === []
            ? Cache::forget($this->kunci($pengguna))
            : Cache::put($this->kunci($pengguna), $isi, now()->addHours(self::BERLAKU_JAM));
    }

    private function pastikanAda(array $isi, int $idProduk): void
    {
        if (! array_key_exists($idProduk, $isi)) {
            throw new NotFoundHttpException('Produk ini tidak ada di keranjang.');
        }
    }

    private function cekDesimal(Produk $produk, float $qty): void
    {
        if (! $produk->satuan->boleh_desimal && floor($qty) != $qty) {
            $this->tolak("Qty untuk satuan {$produk->satuan->nama_satuan} harus bilangan bulat.");
        }
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['qty' => $pesan]);
    }

    private function kunci(Pengguna $pengguna): string
    {
        return 'keranjang:'.$pengguna->id_pengguna;
    }
}
