# Panduan Penggunaan API Kasir — Toko Kelontong

Dokumen ini menjelaskan cara memakai API backend. Bagian utamanya mengikuti alur **kasir**: dari login, memilih produk, keranjang, pembayaran, sampai struk dan notifikasi (3 langkah di mockup: Pilih produk → Keranjang → Bayar). Fitur khusus **pemilik** (kelola kasir, beranda, laporan, impor produk) dirangkum di bagian 4 juga.

Ada tiga bentuk dokumentasi, isinya sama:

| Bentuk | Lokasi | Kegunaan |
|---|---|---|
| Swagger (interaktif) | **http://localhost:8000/api/documentation** | Lihat semua endpoint, skema, contoh, dan coba langsung dari browser |
| Berkas OpenAPI | `storage/api-docs/api-docs.json` | Dibuat dari anotasi di controller; bisa diimpor ke tool lain |
| Koleksi Postman | `docs/postman/` | Impor ke Postman untuk mencoba semua endpoint (lihat [bagian 7](#7-memakai-koleksi-postman)) |

---

## Daftar isi

1. [Menjalankan server](#1-menjalankan-server)
2. [Aturan umum](#2-aturan-umum)
3. [Alur kasir dari awal sampai akhir](#3-alur-kasir-dari-awal-sampai-akhir)
4. [Referensi endpoint](#4-referensi-endpoint)
   - [Auth](#auth)
   - [Toko](#toko)
   - [Produk](#produk)
   - [Keranjang](#keranjang)
   - [Transaksi](#transaksi)
   - [Notifikasi](#notifikasi)
   - [Profil akun](#profil-akun)
   - [Kelola kasir (pemilik)](#kelola-kasir-pemilik)
   - [Beranda & laporan (pemilik)](#beranda--laporan-pemilik)
   - [Impor produk (pemilik)](#impor-produk-pemilik)
5. [Kode status & pesan error](#5-kode-status--pesan-error)
6. [Catatan untuk aplikasi Android](#6-catatan-untuk-aplikasi-android)
7. [Memakai koleksi Postman](#7-memakai-koleksi-postman)
8. [Memperbarui dokumentasi](#8-memperbarui-dokumentasi)

---

## 1. Menjalankan server

Prasyarat: PHP 8.3+, Composer, MySQL (Laragon), database `pab` sudah ada.

```bash
composer install
php artisan migrate:fresh --seed   # buat tabel + isi data dummy (menghapus semua data lama)
php artisan serve                  # http://localhost:8000
```

Pengaturan penting di `.env`:

| Variabel | Nilai | Keterangan |
|---|---|---|
| `DB_CONNECTION` / `DB_DATABASE` | `mysql` / `pab` | Database MySQL |
| `APP_TIMEZONE` | `Asia/Jakarta` | Jam buka/tutup toko dihitung dengan zona ini |
| `APP_FAKER_LOCALE` | `id_ID` | Data dummy berbahasa Indonesia |
| `TOKO_PAKSA_STATUS` | kosong / `buka` / `tutup` | **Khusus pengembangan.** Paksa status toko tanpa melihat jam operasional (sama seperti tombol "Paksa buka" di mockup). Kosongkan untuk produksi. |
| `L5_SWAGGER_GENERATE_ALWAYS` | `true` | Swagger dibuat ulang setiap halaman dokumentasi dibuka |

> `php artisan serve` otomatis restart saat `.env` berubah. Tunggu beberapa detik sebelum memanggil API lagi.

### Akun dummy

Lihat `database/seeders/PenggunaSeeder.php`. Ada satu akun **pemilik** dan satu akun **kasir** dengan email tetap, ditambah 2 kasir acak (1 nonaktif). Semua memakai password yang sama yang tertulis di file tersebut.

---

## 2. Aturan umum

- **Base URL:** `http://localhost:8000/api`
  - Dari emulator Android: `http://10.0.2.2:8000/api`
  - Dari HP fisik: `http://<IP-laptop>:8000/api` dan jalankan `php artisan serve --host=0.0.0.0`
- **Header wajib** di setiap request:
  ```
  Accept: application/json
  Content-Type: application/json
  ```
- **Autentikasi:** semua endpoint kecuali login dan register butuh token Sanctum:
  ```
  Authorization: Bearer <token>
  ```
- **Angka** (harga, qty, stok, total) dikirim sebagai number JSON, bukan string. Qty bisa desimal hanya untuk satuan yang `boleh_desimal` (mis. kg, liter).
- **Waktu** dalam format ISO 8601 dengan zona `+07:00`, mis. `2026-11-30T09:15:00+07:00`.
- **Bentuk respons sukses:**
  ```json
  { "message": "…", "data": { … } }
  ```
  (`message` hanya ada pada aksi yang mengubah data.)
- **Bentuk respons error validasi (422):**
  ```json
  {
    "message": "Uang kurang Rp500.",
    "errors": { "uang_diterima": ["Uang kurang Rp500."] }
  }
  ```
  Tampilkan `message` sebagai toast, atau ambil `errors.<field>[0]` untuk ditaruh di bawah input yang bersangkutan.

---

## 3. Alur kasir dari awal sampai akhir

```
Login ─► Status toko + Metode bayar ─► Kategori + Produk ─► Tambah ke keranjang ─►
Lihat/ubah keranjang ─► Simpan transaksi ─► Layar sukses ─► Lihat struk
                                   │
                                   └─► gagal (uang kurang / QRIS belum masuk / dibatalkan):
                                       tidak ada data tersimpan, kasir kembali atau kosongkan keranjang
```

| # | Layar / aksi di mockup | Endpoint |
|---|---|---|
| 1 | Login | `POST /auth/login` |
| 2 | Pill "Tutup · buka lagi pukul 06.00", kunci grid & tombol bayar | `GET /toko/status` |
| 3 | Pilihan Tunai / Transfer / QRIS + kartu QRIS | `GET /pembayaran/metode` |
| 4 | Chip kategori "Semua 42", "Sembako 7" | `GET /kategori` |
| 5 | Grid produk, cari nama/barcode, filter kategori | `GET /produk` |
| 6 | Lembar detail produk (dari tab Produk) | `GET /produk/{id}` |
| 7 | Ketuk produk / tombol + / scan barcode | `POST /keranjang` |
| 8 | Bar keranjang & layar Keranjang | `GET /keranjang` |
| 9 | Tombol + / − di keranjang | `PATCH /keranjang/{id_produk}` |
| 10 | − saat qty 1 (ikon tong sampah) | `DELETE /keranjang/{id_produk}` |
| 11 | "Urungkan" setelah hapus | `POST /keranjang` lagi |
| 12 | Kosongkan keranjang / kasir membatalkan penjualan | `DELETE /keranjang` |
| 13 | Tombol **Simpan transaksi** | `POST /transaksi` |
| 14 | Layar "Transaksi tersimpan" | dari respons `POST /transaksi` |
| 15 | Tombol "Lihat struk" | `GET /transaksi/{id}` |
| 16 | Tombol "Bagikan struk" | disusun di aplikasi dari data struk |
| 17 | Pop-up "Gula Pasir habis", lonceng | `GET /notifikasi` |
| 18 | Notifikasi diketuk | `PATCH /notifikasi/{id}/baca` |
| 19 | "Transaksi baru" | muat ulang `GET /produk` (stok sudah berubah) |

### Aturan bisnis yang harus diketahui

- **Toko tutup** → produk tetap bisa dilihat, tapi menambah ke keranjang dan menyimpan transaksi ditolak (`423`).
- **Keranjang disimpan di server** per kasir (berlaku 12 jam). Kalau aplikasi ditutup lalu dibuka lagi, isi keranjang masih ada — ambil dengan `GET /keranjang`.
- **Transaksi hanya disimpan setelah uang dipastikan masuk.** Tidak ada status "menunggu":
  - Tunai: `uang_diterima` wajib dan tidak boleh kurang dari total.
  - QRIS: `dana_dikonfirmasi` wajib `true` (kasir mencentang "Dana sudah masuk").
  - Transfer: kasir memastikan dana masuk sebelum menekan Simpan.
- **Uang tidak masuk / kasir batal** → jangan panggil `POST /transaksi`. Kasir cukup kembali ke keranjang atau memanggil `DELETE /keranjang`. Tidak ada data transaksi yang tercatat dan stok tidak berubah.
- **Transaksi yang sudah tersimpan tidak bisa dibatalkan.**
- **Harga selalu harga jual terkini.** Harga di keranjang dan transaksi diambil dari tabel produk saat itu; detail transaksi menyimpan salinan nama, satuan, harga jual, dan harga beli.

---

## 4. Referensi endpoint

### Auth

#### `POST /auth/login`

Login dan dapatkan token. Dibatasi 10 percobaan per menit. Setelah 5 kali salah password, akun dikunci 15 menit.

Request:
```json
{
  "email": "kasir@toko.test",
  "password": "********",
  "nama_perangkat": "Android Kasir"
}
```
`nama_perangkat` opsional.

Respons `200`:
```json
{
  "message": "Login berhasil.",
  "data": {
    "token": "1|AbCdEf…",
    "token_type": "Bearer",
    "pengguna": { "id_pengguna": 2, "nama": "Kasir Utama", "email": "kasir@toko.test", "peran": "kasir" }
  }
}
```

| Kode | Arti |
|---|---|
| 401 | Email atau password salah |
| 403 | Akun nonaktif |
| 422 | Email/password kosong atau format salah |
| 423 | Akun terkunci sementara |
| 429 | Terlalu banyak percobaan |

#### `POST /auth/register`

Daftar akun **pemilik** baru (akun kasir dibuat pemilik lewat `POST /kasir`). Field: `nama`, `email`, `no_hp` (opsional), `password`, `password_confirmation` (min. 8 karakter). Respons `201` sama bentuknya dengan login, jadi aplikasi langsung masuk tanpa login ulang. `422` jika email sudah dipakai atau konfirmasi password tidak sama.

#### `GET /auth/me`

Data akun yang sedang login: `id_pengguna`, `nama`, `email`, `no_hp`, `peran`, `status`, `preferensi_notifikasi`. Panggil saat aplikasi dibuka untuk memastikan token masih berlaku.

`GET /user` adalah alamat lama untuk hal yang sama dan sekarang mengembalikan respons yang persis sama dengan `GET /auth/me`. Untuk kode baru pakai `/auth/me`.

#### `POST /auth/logout`

Menghapus token yang sedang dipakai saja. Perangkat lain dengan akun yang sama tetap masuk.

---

### Toko

#### `GET /toko/status`

Status buka/tutup toko dari tabel `jam_operasional` (mendukung toko yang tutup lewat tengah malam).

Respons `200` (toko tutup):
```json
{
  "data": {
    "buka": false,
    "dipaksa": false,
    "tutup_pada": null,
    "buka_lagi_pada": "2026-11-30T06:00:00+07:00",
    "keterangan": "Tutup · buka lagi pukul 06.00",
    "pesan_tutup": "Toko sedang tutup. Transaksi baru bisa dicatat lagi pukul 06.00."
  }
}
```

Respons `200` (toko buka):
```json
{
  "data": {
    "buka": true,
    "dipaksa": false,
    "tutup_pada": "2026-11-30T21:30:00+07:00",
    "buka_lagi_pada": null,
    "keterangan": "Buka · tutup pukul 21.30",
    "pesan_tutup": null
  }
}
```

- `keterangan` → teks pill status di layar.
- `pesan_tutup` → teks catatan "Toko sedang tutup" di atas grid produk.
- `dipaksa: true` berarti status diatur lewat `TOKO_PAKSA_STATUS`.

#### `GET /pembayaran/metode`

Metode bayar yang aktif dan akun QRIS yang dipakai di kasir.

Respons `200`:
```json
{
  "data": {
    "tunai":    { "nama": "Tunai",    "aktif": true,  "pesan": null },
    "transfer": { "nama": "Transfer", "aktif": false, "pesan": "Pembayaran Transfer sedang dimatikan pemilik." },
    "qris": {
      "nama": "QRIS",
      "aktif": true,
      "pesan": null,
      "akun": {
        "id_qris": 1,
        "nama_qris": "QRIS Utama",
        "nama_merchant": "Toko Wahyudi",
        "kota_merchant": "Bandung",
        "nmid": "ID4227620370086",
        "payload_qr": "00020101021151…6304A1B2",
        "gambar_url": "https://placehold.co/400x400/png?text=QRIS"
      }
    },
    "keterangan_nonaktif": "Transfer sedang tidak aktif. Pemilik mengaturnya di Pengaturan."
  }
}
```

- Metode dengan `aktif: false` tampilkan abu-abu. Saat diketuk, tampilkan `pesan`.
- `keterangan_nonaktif` → teks kecil di bawah pilihan metode (teksnya berbeda untuk pemilik dan kasir).
- `payload_qr` bisa digambar sendiri jadi QR di aplikasi, atau pakai `gambar_url`.

---

### Produk

#### `GET /kategori`

Respons `200`:
```json
{
  "data": [
    { "id_kategori": 1, "nama_kategori": "Sembako", "ikon": "rice_bowl", "warna_penanda": "#F59E0B", "jumlah_produk": 7 },
    { "id_kategori": 3, "nama_kategori": "Minuman", "ikon": "local_drink", "warna_penanda": "#3B82F6", "jumlah_produk": 7 }
  ],
  "total_produk": 42
}
```
`total_produk` dipakai untuk chip "Semua".

#### `GET /produk`

Query (semua opsional):

| Parameter | Contoh | Keterangan |
|---|---|---|
| `q` | `gula` atau `8992761100036` | Cari di nama produk atau awalan barcode |
| `id_kategori` | `1` | Filter kategori |
| `per_page` | `20` | Jumlah per halaman (maks. 100) |
| `page` | `1` | Halaman |
| `urut` | `harga_naik` | `nama` (bawaan, A–Z), `terbaru`, `harga_naik`, `harga_turun`, `stok` (paling sedikit), `terlaris` (qty terjual 30 hari) |
| `status` | `menipis` | Filter status stok: `menipis`, `habis`, atau `kedaluwarsa` (tanggal kedaluwarsa dalam 30 hari, termasuk yang sudah lewat) |
| `ketersediaan` | `bisa_dijual` | Layar kasir: `bisa_dijual` (stok masih ada setelah dikurangi keranjang) atau `di_keranjang` |

Respons `200`:
```json
{
  "data": [
    {
      "id_produk": 2,
      "nama_produk": "Gula Pasir",
      "barcode": "8992761100036",
      "foto_url": "https://…",
      "harga_jual": 17500,
      "stok": 4,
      "stok_minimum": 5,
      "stok_habis": false,
      "stok_menipis": true,
      "qty_di_keranjang": 1,
      "tersedia": 3,
      "terjual_30_hari": 12,
      "peringkat_terlaris": 1,
      "tgl_kedaluwarsa": "2027-03-30",
      "satuan": { "id_satuan": 2, "nama_satuan": "Kilogram", "singkatan": "kg", "boleh_desimal": true },
      "kategori": { "id_kategori": 1, "nama_kategori": "Sembako", "warna_penanda": "#F59E0B" }
    }
  ],
  "links": { "first": "…", "last": "…", "prev": null, "next": "…" },
  "meta": {
    "current_page": 1, "last_page": 3, "per_page": 20, "total": 42,
    "jumlah_status": { "semua": 42, "menipis": 3, "habis": 1, "kedaluwarsa": 2 }
  }
}
```

- `qty_di_keranjang` → badge angka di pojok kartu produk.
- `tersedia` = `stok − qty_di_keranjang` → label "Tersedia 3 kg". Kalau `stok_habis` tampilkan "Stok habis"; kalau `tersedia` 0 tapi stok ada, "Semua sudah di keranjang".
- Hasil pencarian kosong → `data: []` → tampilkan "Tidak ada “…”".
- `harga_beli` hanya muncul jika yang login **pemilik**.
- `terjual_30_hari` dan `peringkat_terlaris` → lencana "#1", "#2", "#3" di kartu kasir dan urutan "Terlaris".
- `meta.jumlah_status` dihitung dari pencarian + kategori yang sama, sebelum filter `status`, untuk angka di chip "Status stok" pada sheet filter.

#### `GET /produk/{id_produk}`

Satu produk dengan bentuk yang sama seperti di atas (dalam `data`). `404` jika tidak ada atau sudah dihapus:
```json
{ "message": "Produk tidak ditemukan." }
```

---

### Keranjang

Semua endpoint keranjang mengembalikan isi keranjang terbaru dalam bentuk yang sama:

```json
{
  "items": [
    {
      "id_produk": 2,
      "nama_produk": "Gula Pasir",
      "barcode": "8992761100036",
      "foto_url": "https://…",
      "satuan": "kg",
      "boleh_desimal": true,
      "harga_jual": 17500,
      "qty": 4,
      "subtotal": 70000,
      "stok_tersedia": 4,
      "batas_stok": true
    }
  ],
  "jumlah_produk": 2,
  "jumlah_item": 5,
  "total": 73500
}
```

- `jumlah_produk` → "2 produk di keranjang".
- `jumlah_item` → total qty, "5 item".
- `batas_stok: true` → tampilkan "Batas stok tercapai" dan matikan tombol +.

#### `GET /keranjang`

Respons `200`: `{ "data": <keranjang> }`

#### `POST /keranjang` — tambah produk

Cari produk lewat **salah satu** dari `id_produk` atau `barcode`. Kalau produk sudah ada di keranjang, qty dijumlahkan.

```json
{ "id_produk": 2, "qty": 1 }
```
atau hasil scan / ketik manual:
```json
{ "barcode": "8992761100036", "qty": 1 }
```

Respons `200`:
```json
{ "message": "Gula Pasir ditambahkan ke keranjang.", "data": <keranjang> }
```

| Kode | Contoh `message` |
|---|---|
| 422 | `Isi id_produk atau barcode.` |
| 422 | `Barcode minimal 8 digit angka.` |
| 422 | `Barcode ini belum terdaftar di produk mana pun.` |
| 422 | `Gula Pasir sedang habis. Transaksi tidak bisa menambah produk ini.` |
| 422 | `Stok Gula Pasir tidak cukup. Tersisa 4 kg dan semuanya sudah di keranjang.` |
| 422 | `Qty untuk satuan Botol harus bilangan bulat.` |
| 423 | `Toko sedang tutup. Transaksi baru bisa dicatat lagi pukul 06.00.` |

#### `PATCH /keranjang/{id_produk}` — ubah qty

Kirim **qty akhir**, bukan selisih (mis. dari 2 ditekan + → kirim `3`).

```json
{ "qty": 3 }
```

| Kode | Contoh `message` |
|---|---|
| 200 | `Jumlah Gula Pasir diubah.` |
| 404 | `Produk ini tidak ada di keranjang.` |
| 422 | `Stok Gula Pasir hanya 4 kg. Jumlah tidak bisa ditambah.` |
| 422 | `Qty harus lebih dari 0. Untuk menghapus produk dari keranjang, pakai DELETE.` |

#### `DELETE /keranjang/{id_produk}` — hapus satu produk

Respons `200`: `{ "message": "Gula Pasir dihapus dari keranjang.", "data": <keranjang> }`
`404` jika produk tidak ada di keranjang.

Untuk tombol **Urungkan**, panggil `POST /keranjang` dengan `id_produk` dan qty sebelumnya.

#### `DELETE /keranjang` — kosongkan

Respons `200`: `{ "message": "Keranjang dikosongkan.", "data": <keranjang kosong> }`

Dipakai juga saat **kasir membatalkan penjualan** (mis. uang QRIS/transfer tidak masuk). Stok tidak berubah karena transaksi belum disimpan.

---

### Transaksi

#### `POST /transaksi` — simpan transaksi (checkout)

Mengubah isi keranjang kasir menjadi transaksi berstatus `selesai`, mengurangi stok, mengosongkan keranjang, dan membuat notifikasi.

| Field | Wajib | Keterangan |
|---|---|---|
| `id_permintaan` | ya | UUID baru setiap kali kasir menekan Simpan (lihat [catatan](#6-catatan-untuk-aplikasi-android)) |
| `metode_bayar` | ya | `tunai`, `transfer`, atau `qris` |
| `uang_diterima` | untuk `tunai` | Uang dari pembeli |
| `dana_dikonfirmasi` | untuk `qris` | Harus `true` |
| `catatan` | tidak | Maks. 100 karakter |

Contoh **tunai**:
```json
{
  "id_permintaan": "6f1c2b8e-3a4d-4e5f-9a7b-1c2d3e4f5a6b",
  "metode_bayar": "tunai",
  "uang_diterima": 80000
}
```

Contoh **QRIS**:
```json
{
  "id_permintaan": "0b7e6a1c-9d2f-4c3b-8a5e-2f1d0c9b8a7e",
  "metode_bayar": "qris",
  "dana_dikonfirmasi": true
}
```

Contoh **transfer**:
```json
{
  "id_permintaan": "c3d4e5f6-a7b8-4c9d-8e0f-1a2b3c4d5e6f",
  "metode_bayar": "transfer"
}
```

Respons `201` (data untuk layar sukses):
```json
{
  "message": "Transaksi tersimpan.",
  "data": {
    "id_transaksi": 271,
    "no_transaksi": "TRX-261130-001",
    "waktu": "2026-11-30T09:15:02+07:00",
    "status": "selesai",
    "toko": { "nama_toko": "Toko Kelontong …", "alamat": "…", "no_whatsapp": "08…", "logo_url": null },
    "kasir": { "id_pengguna": 2, "nama": "Kasir Utama" },
    "items": [
      { "id_produk": 2, "nama_produk": "Gula Pasir", "satuan": "kg", "qty": 4, "harga_jual": 17500, "subtotal": 70000 },
      { "id_produk": 13, "nama_produk": "Air Mineral 600 ml", "satuan": "btl", "qty": 1, "harga_jual": 3500, "subtotal": 3500 }
    ],
    "jumlah_item": 5,
    "total": 73500,
    "metode_bayar": "tunai",
    "nama_qris": null,
    "uang_diterima": 80000,
    "kembalian": 6500,
    "catatan": null,
    "jumlah_produk_berkurang": 2,
    "peringatan_stok": [
      { "id_produk": 2, "nama_produk": "Gula Pasir", "stok": 0, "satuan": "kg", "habis": true, "pesan": "Gula Pasir: habis" }
    ]
  }
}
```

- `jumlah_produk_berkurang` → "Stok diperbarui: 2 produk berkurang".
- `peringatan_stok` → kotak "Peringatan stok menipis". Tampilkan `pesan` per baris; kosong berarti tidak ada peringatan.

Respons lain:

| Kode | Kapan | Contoh `message` |
|---|---|---|
| 200 | `id_permintaan` yang sama dikirim ulang | `Transaksi ini sudah tersimpan sebelumnya.` (data transaksi lama) |
| 409 | Kasir lain sedang menyimpan transaksi | `Kasir lain sedang menyimpan transaksi. Coba simpan lagi sebentar.` |
| 422 | `id_permintaan` tidak dikirim | `id_permintaan (UUID) wajib dikirim agar transaksi tidak tersimpan dua kali.` |
| 422 | Keranjang kosong | `Keranjang masih kosong. Tidak ada yang perlu dibayar.` |
| 422 | Tunai tanpa uang | `Masukkan jumlah uang dari pembeli.` |
| 422 | Uang kurang | `Uang kurang Rp23.500.` |
| 422 | QRIS belum dicentang | `Centang setelah dana QRIS benar-benar masuk.` |
| 422 | Metode baru dimatikan pemilik | `Metode Transfer baru saja dimatikan pemilik. Pilih metode lain.` |
| 422 | Stok berubah sejak masuk keranjang | `Transaksi ditolak: stok Gula Pasir tinggal 1 kg.` |
| 422 | Produk dihapus pemilik | `Salah satu produk sudah dihapus pemilik dan dikeluarkan dari keranjang. Periksa keranjang lagi.` |
| 423 | Toko tutup | `Toko sedang tutup. Transaksi baru bisa dicatat lagi pukul 06.00.` |

Pada semua penolakan di atas **tidak ada data yang tersimpan** dan stok tidak berubah.

Field error untuk ditaruh di bawah input: `uang_diterima`, `dana_dikonfirmasi`, `metode_bayar`, `keranjang`.

#### `GET /transaksi/{id_transaksi}` — struk

Bentuk `data` sama dengan respons `POST /transaksi` di atas, tanpa `jumlah_produk_berkurang` dan `peringatan_stok`.

- **Pemilik** juga mendapat `laba_kotor`.
- **Kasir** hanya bisa membuka transaksi yang ia catat sendiri:
  - `403` → `Anda hanya bisa melihat transaksi yang Anda catat.`
  - `404` → `Transaksi tidak ditemukan.`

Teks untuk tombol **Bagikan struk** (WhatsApp) disusun di aplikasi dari data ini, misalnya:
```
Toko Kelontong …
TRX-261130-001 · 30 Nov 2026 09.15
4x Gula Pasir  Rp70.000
1x Air Mineral 600 ml  Rp3.500
Total Rp73.500
Tunai Rp80.000 · Kembali Rp6.500
```

---

### Notifikasi

Notifikasi dibuat otomatis oleh server saat transaksi tersimpan (sesuai `preferensi_notifikasi` tiap pengguna):

| `tipe` | Kapan | Dikirim ke |
|---|---|---|
| `stok_habis` | Stok produk jadi 0 karena transaksi | Semua pengguna aktif |
| `stok_menipis` | Stok turun melewati stok minimum | Semua pengguna aktif |
| `transaksi_besar` | Total ≥ `batas_transaksi_besar` di pengaturan toko | Pemilik |

Tipe `kedaluwarsa` dibuat saat `GET /notifikasi` diminta: untuk produk berstok yang kedaluwarsa dalam 7 hari atau sudah lewat, satu kali per produk per tanggal. Tipe lain dari data dummy: `tutup_kas`.

#### `GET /notifikasi`

| Parameter | Contoh | Keterangan |
|---|---|---|
| `belum_dibaca` | `1` | Hanya yang belum dibaca |
| `per_page` | `20` | Maks. 100 |
| `page` | `1` | |

Respons `200`:
```json
{
  "data": [
    {
      "id_notifikasi": 93,
      "tipe": "stok_habis",
      "judul": "Gula Pasir habis",
      "pesan": "Stok terakhir terjual. Produk tidak bisa dijual sampai stok diisi.",
      "id_produk": 2,
      "id_transaksi": null,
      "dibaca": false,
      "dibaca_pada": null,
      "created_at": "2026-11-30T09:15:03+07:00"
    }
  ],
  "jumlah_belum_dibaca": 4,
  "current_page": 1,
  "last_page": 1,
  "total": 4
}
```
`jumlah_belum_dibaca` → angka di lonceng.

#### `PATCH /notifikasi/{id_notifikasi}/baca`

Tandai sudah dibaca. Respons `200` berisi notifikasi tersebut dengan `dibaca: true`. `404` jika notifikasi bukan milik pengguna yang login.

---

### Profil akun

Berlaku untuk pemilik dan kasir, mengubah akun yang sedang login.

| Endpoint | Body | Keterangan |
|---|---|---|
| `PATCH /auth/profil` | `nama`, `no_hp` | Email dan peran tidak bisa diubah |
| `PUT /auth/password` | `password_lama`, `password_baru`, `password_baru_confirmation` | Perangkat lain otomatis logout; token yang dipakai tetap berlaku. `422` jika password lama salah |
| `PATCH /auth/notifikasi` | `{ "preferensi_notifikasi": { "tutup_kas": false } }` | Kirim kunci yang mau diubah saja. Kunci: `stok_menipis`, `kedaluwarsa`, `transaksi_besar`, `tutup_kas` |

---

### Kelola kasir (pemilik)

Semua endpoint di bawah ini menolak akun kasir dengan `403`. `{id}` adalah `id_pengguna` kasir; id milik pemilik dianggap tidak ada (`404`).

| Endpoint | Body | Keterangan |
|---|---|---|
| `GET /kasir?cari=` | — | Daftar kasir urut nama, plus `total_transaksi`, `transaksi_hari_ini`, `omzet_hari_ini` |
| `POST /kasir` | `nama`, `email`, `no_hp`, `password`, `password_confirmation` | `201`, kasir langsung aktif |
| `PATCH /kasir/{id}` | `nama`, `no_hp` | |
| `PATCH /kasir/{id}/status` | `status`: `aktif` / `nonaktif` | Nonaktif = semua sesi kasir itu langsung berakhir |
| `POST /kasir/{id}/reset-password` | `password_baru`, `password_baru_confirmation` | Juga membuka kunci login dan mengakhiri sesi kasir |
| `DELETE /kasir/{id}` | — | `409` jika kasir sudah punya transaksi (nonaktifkan saja) |

---

### Beranda & laporan (pemilik)

| Endpoint | Keterangan |
|---|---|
| `GET /dashboard` | Beranda pemilik: `omzet`, `laba`, `jumlah_transaksi`, `item_terjual` hari ini, `omzet_kemarin` (sampai jam yang sama, untuk "vs kemarin"), `grafik` omzet 30 hari, `terlaris_7_hari` (3 produk), `stok_menipis`, `nama_toko` |
| `GET /laporan/ringkasan?dari=&sampai=` | Ringkasan periode (default 30 hari terakhir): omzet, laba, jumlah transaksi, `per_metode`, `produk_terlaris` (5), dan 4 transaksi terbaru |
| `GET /laporan/ekspor?dari=&sampai=&format=xlsx` | Unduh berkas `laporan_<dari>_<sampai>.xlsx` atau `.csv` |
| `GET /produk/stok-menipis` | Produk dengan stok ≤ stok minimum. **Boleh juga untuk kasir** (badge beranda kasir) |

Tanggal memakai format `YYYY-MM-DD`. Transaksi yang dibatalkan tidak dihitung. Catatan: `per_metode[].total` dan `produk_terlaris[].qty` saat ini dikirim sebagai teks desimal (mis. `"8236000.00"`), jadi ubah ke angka di aplikasi.

---

### Impor produk (pemilik)

| Endpoint | Keterangan |
|---|---|
| `GET /produk/impor/template?format=xlsx` | Unduh contoh berkas dengan judul kolom yang benar |
| `POST /produk/impor` | Kirim sebagai `multipart/form-data` dengan field `file` (xlsx/xls/csv, maks. 5 MB) |

Kolom wajib: `nama`, `kategori`, `harga_beli`, `harga_jual`, `stok`, `satuan`. Opsional: `barcode`, `stok_minimum`, `tgl_kedaluwarsa`. Kategori dan satuan harus sudah ada. Baris yang gagal dilewati dan dijelaskan di `data.baris_gagal`, baris lain tetap tersimpan:

```json
{
  "message": "Impor selesai: 1 baris berhasil, 1 gagal.",
  "data": {
    "berhasil": 1,
    "gagal": 1,
    "baris_gagal": [{ "baris": 3, "nama": "Kopi X", "alasan": "Kategori “Tidak Ada” tidak ditemukan" }],
    "produk_baru": [{ "nama_produk": "Beras Pandan 5 kg", "harga_jual": 78000 }]
  }
}
```

Untuk endpoint **kategori, satuan, tambah/ubah/hapus produk, dan foto produk** (juga khusus pemilik), lihat Swagger: semuanya lengkap dengan contoh request dan respons.

---

## 5. Kode status & pesan error

| Kode | Arti | Yang dilakukan aplikasi |
|---|---|---|
| 200 / 201 | Berhasil | — |
| 401 | Token tidak ada/kedaluwarsa (`Sesi berakhir. Silakan login kembali.`) | Hapus token, kembali ke layar login |
| 403 | Akun nonaktif saat login, atau kasir membuka fitur khusus pemilik (`Anda tidak punya akses ke fitur ini.`) | Tampilkan `message` |
| 404 | Data tidak ditemukan | Tampilkan `message` |
| 409 | Bentrok: transaksi diproses kasir lain (coba lagi dengan **`id_permintaan` yang sama**), atau data masih dipakai (hapus kategori/satuan yang masih punya produk, hapus kasir yang sudah punya transaksi) | Tampilkan `message` |
| 422 | Input ditolak | Tampilkan `message` atau `errors.<field>[0]` |
| 423 | Toko tutup / akun terkunci | Tampilkan `message`, kunci tombol transaksi |
| 429 | Terlalu banyak request | Tunggu sebentar |
| 500 | Error server | Tampilkan pesan umum, laporkan ke pengembang |

Tidak bisa terhubung (server mati/tanpa internet) → tampilkan "Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi."

---

## 6. Catatan untuk aplikasi Android

1. **`id_permintaan` mencegah transaksi ganda.** Buat UUID baru (`UUID.randomUUID().toString()`) saat layar Pembayaran mulai menyimpan. Jika request gagal karena sinyal putus atau `409`, **kirim ulang dengan UUID yang sama**. Server akan mengembalikan transaksi yang sudah tersimpan (status `200`) alih-alih membuat transaksi kedua. Buat UUID baru hanya untuk transaksi berikutnya.
2. **Hitung kembalian di aplikasi** untuk tampilan langsung ("Kembalian Rp6.500" / "Uang masih kurang Rp23.500") dan tombol nominal cepat (Uang pas, Rp75.000, …). Server tetap mengecek ulang saat Simpan.
3. **Timer "Menunggu pembeli scan dan bayar"** di layar QRIS dihitung di aplikasi. Server tidak terhubung ke bank/e-wallet, jadi konfirmasi dana masuk sepenuhnya dari kasir.
4. **Muat ulang status toko** (`GET /toko/status`) saat membuka layar kasir dan sebelum ke layar Pembayaran, supaya tombol bisa dikunci sebelum kasir menekan Simpan. Server tetap menolak dengan `423` kalau toko ternyata tutup.
5. **Setelah transaksi berhasil**, keranjang di server sudah kosong. Muat ulang `GET /produk` karena stok berubah, dan `GET /notifikasi?belum_dibaca=1` untuk pop-up stok.
6. **Kasir tidak pernah menerima `harga_beli` dan `laba_kotor`**, jadi jangan menampilkan field itu tanpa mengecek keberadaannya.
7. Notifikasi belum dikirim lewat push (FCM). Ambil dengan polling `GET /notifikasi?belum_dibaca=1`, mis. setelah transaksi dan saat membuka beranda.

---

## 7. Memakai koleksi Postman

1. Buka Postman → **Import** → pilih kedua berkas di folder `docs/postman/`:
   - `toko-kelontong-api.postman_collection.json` (47 request, dikelompokkan per fitur)
   - `toko-kelontong-lokal.postman_environment.json` (variabel `base_url`, `token`, `peran`)
2. Pilih environment **Toko Kelontong - Lokal** di pojok kanan atas. Ubah `base_url` jika server tidak di `http://localhost:8000`.
3. Jalankan **Auth › Login dan dapatkan token API**. Contoh body memakai akun pemilik dummy supaya semua endpoint bisa dicoba. Token otomatis disimpan ke variabel `{{token}}` dan dipakai semua request lain (otorisasi Bearer diatur di level koleksi).
4. Untuk mencoba sebagai kasir, ganti email di body login menjadi `kasir@toko.test` lalu kirim ulang.

Setiap request sudah berisi contoh body, parameter path, dan parameter query (yang opsional dalam keadaan tidak dicentang). Tab **Examples** di tiap request berisi contoh respons sukses dan error, sama dengan di Swagger.

---

## 8. Memperbarui dokumentasi

Sumber dokumentasi adalah anotasi `#[OA\...]` di atas setiap method controller (`app/Http/Controllers/Api/`) dan skema bersama di `app/OpenApi/Komponen.php`. Setelah menambah atau mengubah endpoint:

```bash
php artisan l5-swagger:generate   # perbarui storage/api-docs/api-docs.json (Swagger)
php artisan dokumentasi:postman   # perbarui koleksi Postman dari berkas di atas
```

Commit ketiga berkas hasilnya bersama perubahan kode supaya Swagger dan Postman tidak ketinggalan.
