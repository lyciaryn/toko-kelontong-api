<?php

namespace Database\Seeders;

use App\Models\AkunQris;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Models\TutupKas;
use Illuminate\Database\Seeder;

/**
 * Transaksi 30 hari terakhir beserta detailnya, lalu tutup kas tiap hari.
 * Stok produk dikurangi sesuai barang yang terjual.
 */
class TransaksiSeeder extends Seeder
{
    private const PECAHAN = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];

    public function run(): void
    {
        $kasir = Pengguna::where('peran', 'kasir')->where('status', 'aktif')->pluck('id_pengguna');
        $idQris = AkunQris::where('dipakai_di_kasir', true)->value('id_qris');
        $toko = PengaturanToko::firstOrFail();
        $produk = Produk::with('satuan')->get();
        $stok = $produk->mapWithKeys(fn (Produk $p) => [$p->id_produk => (float) $p->stok])->all();

        foreach (range(29, 0) as $hariLalu) {
            $tanggal = now()->subDays($hariLalu)->startOfDay();
            $daftarWaktu = collect(range(1, fake()->numberBetween(6, 14)))
                ->map(fn () => $tanggal->copy()->addMinutes(fake()->numberBetween(6 * 60 + 5, 21 * 60)))
                ->sort()
                ->values();

            $urut = 0;
            foreach ($daftarWaktu as $waktu) {
                if ($waktu->isFuture()) {
                    continue;
                }

                $items = [];
                $total = 0;
                foreach ($produk->random(fake()->numberBetween(1, 5)) as $p) {
                    $qty = $p->satuan->boleh_desimal
                        ? fake()->randomElement([0.5, 1, 1.5, 2])
                        : fake()->numberBetween(1, 4);

                    if ($stok[$p->id_produk] < $qty) {
                        continue;
                    }

                    $subtotal = $qty * (float) $p->harga_jual;
                    $items[] = [
                        'id_produk' => $p->id_produk,
                        'nama_produk' => $p->nama_produk,
                        'satuan' => $p->satuan->singkatan,
                        'qty' => $qty,
                        'harga_jual' => $p->harga_jual,
                        'harga_beli' => $p->harga_beli,
                        'subtotal' => $subtotal,
                    ];
                    $total += $subtotal;
                }

                if ($items === []) {
                    continue;
                }

                $metode = fake()->randomElement(['tunai', 'tunai', 'tunai', 'qris', 'qris', 'transfer']);
                $status = 'selesai';
                $dikonfirmasi = true;
                if ($metode !== 'tunai' && $hariLalu === 0 && fake()->boolean(30)) {
                    $status = 'menunggu';
                    $dikonfirmasi = false;
                } elseif (fake()->boolean(4)) {
                    $status = 'dibatalkan';
                }

                $uang = $total;
                if ($metode === 'tunai') {
                    $pembulatan = fake()->randomElement([1000, 5000, 10000, 50000, 100000]);
                    $uang = ceil($total / $pembulatan) * $pembulatan;
                }

                $urut++;
                $transaksi = Transaksi::create([
                    'no_transaksi' => 'TRX-'.$waktu->format('ymd').'-'.str_pad((string) $urut, 4, '0', STR_PAD_LEFT),
                    'id_kasir' => $kasir->random(),
                    'id_qris' => $metode === 'qris' ? $idQris : null,
                    'waktu' => $waktu,
                    'metode_bayar' => $metode,
                    'total' => $total,
                    'uang_diterima' => $uang,
                    'kembalian' => $uang - $total,
                    'dana_dikonfirmasi' => $dikonfirmasi,
                    'catatan' => fake()->optional(0.1)->randomElement(['Pelanggan langganan', 'Minta struk via WhatsApp', 'Belanja titipan tetangga']),
                    'status' => $status,
                    'dibatalkan_pada' => $status === 'dibatalkan'
                        ? $waktu->copy()->addMinutes(fake()->numberBetween(2, 30))->min(now())
                        : null,
                    'alasan_batal' => $status === 'dibatalkan'
                        ? fake()->randomElement(['Salah input jumlah', 'Pelanggan batal membeli', 'Barang rusak'])
                        : null,
                ]);
                $transaksi->detail()->createMany($items);

                if ($status !== 'dibatalkan') {
                    foreach ($items as $item) {
                        $stok[$item['id_produk']] -= $item['qty'];
                    }
                }
            }

            if ($hariLalu > 0) {
                $this->tutupKas($tanggal, (float) $toko->modal_awal_default, $kasir->random());
            }
        }

        foreach ($stok as $idProduk => $sisa) {
            Produk::whereKey($idProduk)->update(['stok' => $sisa]);
        }
    }

    private function tutupKas($tanggal, float $modal, int $idKasir): void
    {
        $penjualan = Transaksi::where('status', 'selesai')
            ->whereDate('waktu', $tanggal)
            ->selectRaw('metode_bayar, SUM(total) AS jumlah')
            ->groupBy('metode_bayar')
            ->pluck('jumlah', 'metode_bayar');

        $tunai = (float) ($penjualan['tunai'] ?? 0);
        $seharusnya = $modal + $tunai;

        // Kas yang dihitung kadang meleset sedikit dari seharusnya.
        $rincian = $this->rincianPecahan($seharusnya + fake()->randomElement([0, 0, 0, 0, 0, -500, -1000, -2000, 500, 1000]));
        $dihitung = array_sum(array_map(fn ($nominal, $lembar) => $nominal * $lembar, array_keys($rincian), $rincian));
        $selisih = $dihitung - $seharusnya;

        TutupKas::forceCreate([
            'tanggal' => $tanggal->toDateString(),
            'id_pengguna' => $idKasir,
            'modal_awal' => $modal,
            'rincian_pecahan' => $rincian,
            'kas_dihitung' => $dihitung,
            'penjualan_tunai' => $tunai,
            'penjualan_qris' => (float) ($penjualan['qris'] ?? 0),
            'penjualan_transfer' => (float) ($penjualan['transfer'] ?? 0),
            'kas_seharusnya' => $seharusnya,
            'selisih' => $selisih,
            'catatan' => abs($selisih) >= 500 ? fake()->randomElement(['Selisih sudah dicek ulang', 'Kemungkinan salah beri kembalian']) : null,
            'created_at' => $tanggal->copy()->setTime(21, fake()->numberBetween(35, 59)),
        ]);
    }

    /** Pecah nominal ke lembar/koin rupiah, mis. [100000 => 3, 2000 => 1]. */
    private function rincianPecahan(float $nominal): array
    {
        $rincian = [];
        $sisa = (int) $nominal;
        foreach (self::PECAHAN as $pecahan) {
            if ($sisa >= $pecahan) {
                $rincian[$pecahan] = intdiv($sisa, $pecahan);
                $sisa %= $pecahan;
            }
        }

        return $rincian;
    }
}
