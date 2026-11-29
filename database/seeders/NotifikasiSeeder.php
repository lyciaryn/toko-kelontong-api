<?php

namespace Database\Seeders;

use App\Models\Notifikasi;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Models\TutupKas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Notifikasi yang diturunkan dari data yang sudah ada (stok, kedaluwarsa, transaksi, tutup kas). */
class NotifikasiSeeder extends Seeder
{
    public function run(): void
    {
        $pemilik = Pengguna::where('peran', 'pemilik')->value('id_pengguna');
        $kasirUtama = Pengguna::where('email', 'kasir@toko.test')->value('id_pengguna');
        $batas = (float) PengaturanToko::value('batas_transaksi_besar');

        $produkTipis = Produk::with('satuan')->whereColumn('stok', '<=', 'stok_minimum')->get();
        foreach ($produkTipis as $p) {
            foreach ([$pemilik, $kasirUtama] as $idPengguna) {
                $this->buat($idPengguna, now()->subHours(fake()->numberBetween(1, 48)), [
                    'id_produk' => $p->id_produk,
                    'tipe' => 'stok_menipis',
                    'judul' => 'Stok menipis',
                    'pesan' => sprintf('Stok %s tinggal %s %s, sudah di bawah batas minimum %s.',
                        $p->nama_produk, $this->angka($p->stok), $p->satuan->singkatan, $this->angka($p->stok_minimum)),
                ]);
            }
        }

        $produkKedaluwarsa = Produk::whereNotNull('tgl_kedaluwarsa')
            ->whereDate('tgl_kedaluwarsa', '<=', now()->addDays(30))
            ->get();
        foreach ($produkKedaluwarsa as $p) {
            $this->buat($pemilik, now()->subHours(fake()->numberBetween(1, 72)), [
                'id_produk' => $p->id_produk,
                'tipe' => 'kedaluwarsa',
                'judul' => 'Produk segera kedaluwarsa',
                'pesan' => sprintf('%s akan kedaluwarsa pada %s.', $p->nama_produk, $p->tgl_kedaluwarsa->translatedFormat('d F Y')),
            ]);
        }

        $transaksiBesar = Transaksi::with('kasir')->where('status', 'selesai')->where('total', '>=', $batas)->get();
        foreach ($transaksiBesar as $t) {
            $this->buat($pemilik, $t->waktu, [
                'id_transaksi' => $t->id_transaksi,
                'tipe' => 'transaksi_besar',
                'judul' => 'Transaksi besar',
                'pesan' => sprintf('Transaksi %s sebesar Rp%s oleh %s.', $t->no_transaksi, $this->rupiah($t->total), $t->kasir->nama),
            ]);
        }

        $transaksiBatal = Transaksi::with('kasir')->where('status', 'dibatalkan')->get();
        foreach ($transaksiBatal as $t) {
            $this->buat($pemilik, $t->dibatalkan_pada, [
                'id_transaksi' => $t->id_transaksi,
                'tipe' => 'transaksi_dibatalkan',
                'judul' => 'Transaksi dibatalkan',
                'pesan' => sprintf('%s membatalkan transaksi %s (Rp%s). Alasan: %s.',
                    $t->kasir->nama, $t->no_transaksi, $this->rupiah($t->total), $t->alasan_batal),
            ]);
        }

        $kasSelisih = TutupKas::with('pengguna')->where('selisih', '!=', 0)->get();
        foreach ($kasSelisih as $k) {
            $this->buat($pemilik, $k->created_at, [
                'tipe' => 'tutup_kas',
                'judul' => 'Selisih tutup kas',
                'pesan' => sprintf('Tutup kas %s oleh %s %s Rp%s.',
                    $k->tanggal->translatedFormat('d F Y'), $k->pengguna->nama,
                    $k->selisih < 0 ? 'kurang' : 'lebih', $this->rupiah(abs($k->selisih))),
            ]);
        }
    }

    /** Notifikasi yang lebih dari 2 hari biasanya sudah dibaca. */
    private function buat(int $idPengguna, Carbon $waktu, array $data): void
    {
        $sudahDibaca = $waktu->lt(now()->subDays(2)) ? fake()->boolean(85) : fake()->boolean(20);

        Notifikasi::forceCreate($data + [
            'id_pengguna' => $idPengguna,
            'dibaca_pada' => $sudahDibaca ? $waktu->copy()->addMinutes(fake()->numberBetween(5, 600))->min(now()) : null,
            'created_at' => $waktu,
        ]);
    }

    private function rupiah($nilai): string
    {
        return number_format((float) $nilai, 0, ',', '.');
    }

    private function angka($nilai): string
    {
        return rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',');
    }
}
