<?php

namespace App\Services;

use App\Models\AkunQris;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Support\Format;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah isi keranjang kasir menjadi transaksi yang sudah dibayar.
 * Mengikuti mockup: transaksi hanya disimpan setelah uang dipastikan masuk,
 * jadi tidak ada status "menunggu", dan transaksi tersimpan tidak bisa dibatalkan.
 */
class CheckoutService
{
    public function __construct(
        private TokoService $toko,
        private KeranjangService $keranjang,
        private NotifikasiService $notifikasi,
    ) {
    }

    /**
     * @return array{transaksi: Transaksi, peringatan_stok: array, jumlah_produk_berkurang: int, baru: bool}
     */
    public function proses(Pengguna $kasir, array $data): array
    {
        try {
            // Satu checkout dalam satu waktu: menjaga stok dan urutan nomor transaksi tetap benar.
            return Cache::lock('checkout', 15)->block(10, fn () => $this->prosesTerkunci($kasir, $data));
        } catch (LockTimeoutException) {
            throw new HttpResponseException(response()->json([
                'message' => 'Kasir lain sedang menyimpan transaksi. Coba simpan lagi sebentar.',
            ], 409));
        }
    }

    private function prosesTerkunci(Pengguna $kasir, array $data): array
    {
        // Permintaan yang sama dikirim ulang (tombol ditekan dua kali / sinyal putus) → kembalikan transaksi yang sudah ada.
        $kunciPermintaan = "checkout:{$kasir->id_pengguna}:{$data['id_permintaan']}";
        if ($idLama = Cache::get($kunciPermintaan)) {
            $lama = Transaksi::find($idLama);
            if ($lama) {
                return ['transaksi' => $lama, 'peringatan_stok' => [], 'jumlah_produk_berkurang' => $lama->detail()->count(), 'baru' => false];
            }
        }

        $this->toko->pastikanBuka();
        $metode = $data['metode_bayar'];
        $this->toko->pastikanMetodeAktif($metode);

        $isi = $this->keranjang->isi($kasir);
        if ($isi === []) {
            throw ValidationException::withMessages(['keranjang' => 'Keranjang masih kosong. Tidak ada yang perlu dibayar.']);
        }

        [$transaksi, $kejadianStok] = DB::transaction(function () use ($kasir, $data, $metode, $isi) {
            $produk = Produk::with('satuan')->whereKey(array_keys($isi))->lockForUpdate()->get()->keyBy('id_produk');

            $hilang = array_diff(array_keys($isi), $produk->keys()->all());
            if ($hilang) {
                $this->keranjang->buangProdukHilang($kasir, $hilang);
                throw ValidationException::withMessages(['keranjang' => 'Salah satu produk sudah dihapus pemilik dan dikeluarkan dari keranjang. Periksa keranjang lagi.']);
            }

            $total = 0;
            foreach ($isi as $id => $qty) {
                $p = $produk[$id];
                if ($qty > (float) $p->stok) {
                    throw ValidationException::withMessages(['keranjang' => sprintf('Transaksi ditolak: stok %s tinggal %s %s.',
                        $p->nama_produk, Format::angka($p->stok), $p->satuan->singkatan)]);
                }
                $total += round($qty * (float) $p->harga_jual, 2);
            }

            $uang = $total;
            if ($metode === 'tunai') {
                $uang = (float) $data['uang_diterima'];
                if ($uang < $total) {
                    throw ValidationException::withMessages(['uang_diterima' => 'Uang kurang Rp'.Format::rupiah($total - $uang).'.']);
                }
            }

            $transaksi = Transaksi::create([
                'no_transaksi' => $this->nomorBaru(),
                'id_kasir' => $kasir->id_pengguna,
                'id_qris' => $metode === 'qris' ? AkunQris::where('dipakai_di_kasir', true)->value('id_qris') : null,
                'waktu' => now(),
                'metode_bayar' => $metode,
                'total' => $total,
                'uang_diterima' => $uang,
                'kembalian' => $uang - $total,
                'dana_dikonfirmasi' => true,
                'catatan' => $data['catatan'] ?? null,
                'status' => 'selesai',
            ]);

            $kejadian = [];
            foreach ($isi as $id => $qty) {
                $p = $produk[$id];
                $sebelum = (float) $p->stok;

                $transaksi->detail()->create([
                    'id_produk' => $p->id_produk,
                    'nama_produk' => $p->nama_produk,
                    'satuan' => $p->satuan->singkatan,
                    'qty' => $qty,
                    'harga_jual' => $p->harga_jual,
                    'harga_beli' => $p->harga_beli,
                    'subtotal' => round($qty * (float) $p->harga_jual, 2),
                ]);

                $p->update(['stok' => $sebelum - $qty]);
                $kejadian[] = [$p, $sebelum];
            }

            return [$transaksi, $kejadian];
        });

        $this->keranjang->kosongkan($kasir);
        Cache::put($kunciPermintaan, $transaksi->id_transaksi, now()->addDay());
        $this->kirimNotifikasi($transaksi, $kasir, $kejadianStok);

        return [
            'transaksi' => $transaksi,
            'peringatan_stok' => $this->peringatanStok($kejadianStok),
            'jumlah_produk_berkurang' => count($kejadianStok),
            'baru' => true,
        ];
    }

    /** TRX-YYMMDD-NNN, urut per hari. Aman karena dipanggil di dalam lock checkout. */
    private function nomorBaru(): string
    {
        $awalan = 'TRX-'.now()->format('ymd').'-';
        $terakhir = Transaksi::where('no_transaksi', 'like', $awalan.'%')->pluck('no_transaksi')
            ->map(fn ($no) => (int) substr($no, strlen($awalan)))
            ->max() ?? 0;

        return $awalan.str_pad((string) ($terakhir + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Produk di transaksi ini yang stoknya sekarang habis atau di bawah minimum (untuk layar sukses). */
    private function peringatanStok(array $kejadian): array
    {
        $hasil = [];
        foreach ($kejadian as [$p]) {
            $stok = (float) $p->stok;
            if ($stok <= (float) $p->stok_minimum) {
                $hasil[] = [
                    'id_produk' => $p->id_produk,
                    'nama_produk' => $p->nama_produk,
                    'stok' => $stok,
                    'satuan' => $p->satuan->singkatan,
                    'habis' => $stok <= 0,
                    'pesan' => $stok <= 0 ? "{$p->nama_produk}: habis" : "{$p->nama_produk}: sisa ".Format::angka($stok).' '.$p->satuan->singkatan,
                ];
            }
        }

        return $hasil;
    }

    /** Notifikasi stok habis/menipis (ke semua) dan transaksi besar (ke pemilik). */
    private function kirimNotifikasi(Transaksi $transaksi, Pengguna $kasir, array $kejadian): void
    {
        foreach ($kejadian as [$p, $sebelum]) {
            $stok = (float) $p->stok;
            $minimum = (float) $p->stok_minimum;
            $unit = $p->satuan->singkatan;

            if ($stok <= 0 && $sebelum > 0) {
                $this->notifikasi->kirim('stok_habis', "{$p->nama_produk} habis",
                    'Stok terakhir terjual. Produk tidak bisa dijual sampai stok diisi.', 'semua', ['id_produk' => $p->id_produk]);
            } elseif ($stok <= $minimum && $sebelum > $minimum) {
                $this->notifikasi->kirim('stok_menipis', "{$p->nama_produk} hampir habis",
                    sprintf('Sisa %s %s, di bawah stok minimum %s %s.', Format::angka($stok), $unit, Format::angka($minimum), $unit),
                    'semua', ['id_produk' => $p->id_produk]);
            }
        }

        $batas = (float) PengaturanToko::value('batas_transaksi_besar');
        if ($batas > 0 && (float) $transaksi->total >= $batas) {
            $namaDepan = explode(' ', $kasir->nama)[0];
            $jumlahItem = Format::angka($transaksi->detail()->sum('qty'));
            $this->notifikasi->kirim('transaksi_besar', 'Transaksi besar Rp'.Format::rupiah($transaksi->total),
                "{$namaDepan} mencatat {$transaksi->no_transaksi} berisi {$jumlahItem} item.", 'pemilik',
                ['id_transaksi' => $transaksi->id_transaksi]);
        }

    }
}
