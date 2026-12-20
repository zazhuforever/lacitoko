<div align="center">

# 🧺 LaciToko

**Kasir, stok, laporan untung-rugi, dan toko online — dalam satu aplikasi untuk toko kelontong Anda.**

Satu server · satu database · bisa dibuka dari laptop, tablet, dan HP · bisa dipasang seperti aplikasi (PWA)

</div>

---

## 📑 Daftar isi

1. [Apa itu LaciToko?](#-apa-itu-lacitoko)
2. [Fitur](#-fitur)
3. [Cara kerja (arsitektur)](#-cara-kerja-arsitektur)
4. [Mulai cepat — 10 menit](#-mulai-cepat--10-menit)
5. [Persiapan per sistem operasi](#-persiapan-per-sistem-operasi)
6. [Konfigurasi `.env`](#-konfigurasi-env)
7. [Setup toko pertama kali (checklist)](#-setup-toko-pertama-kali-checklist)
8. [Peran & hak akses](#-peran--hak-akses)
9. [Panduan pemakaian](#-panduan-pemakaian)
10. [Pasang di HP & akses dari HP (PWA)](#-pasang-di-hp--akses-dari-hp-pwa)
11. [Go-live dengan domain & HTTPS](#-go-live-dengan-domain--https)
12. [Perintah sehari-hari](#-perintah-sehari-hari)
13. [Backup & restore](#-backup--restore)
14. [Update aplikasi](#-update-aplikasi)
15. [Troubleshooting](#-troubleshooting)
16. [Checklist keamanan](#-checklist-keamanan)
17. [Struktur proyek](#-struktur-proyek)
18. [Ringkasan API](#-ringkasan-api)
19. [Pengembangan & pengujian](#-pengembangan--pengujian)
20. [FAQ](#-faq)
21. [Status & batasan (apa adanya)](#-status--batasan-apa-adanya)

---

## 🧺 Apa itu LaciToko?

LaciToko mengganti buku catatan, kalkulator, dan stok "di kepala" dengan satu sistem:

- **Kasir cepat** — pilih barang, pilih satuan (1 kg, ½ kg, renteng, slop…), bayar, cetak struk.
- **Tahu untung sebenarnya** — modal (HPP) dihitung otomatis, jadi omzet tidak lagi dikira keuntungan.
- **Stok selalu tercatat** — tiap perubahan punya jejak: siapa, kapan, kenapa.
- **Toko online sendiri** — pelanggan belanja dari HP, bayar QRIS atau COD, pesanan masuk ke Anda lengkap dengan notifikasi.

Semua data tersimpan di **satu database pusat**: ubah harga dari HP, laptop di toko langsung ikut berubah.

## ✨ Fitur

| Area | Yang bisa dilakukan |
|---|---|
| 🛒 **Kasir (POS)** | Cari/filter produk, **scan barcode** (kamera HP, foto, atau scanner USB/Bluetooth), banyak satuan per produk, jumlah pecahan (mis. 1,5 ons), diskon (bagi yang berhak), tunai/QRIS/transfer, kembalian otomatis, struk 58 mm (cetak/PDF), aman dari klik ganda |
| 📦 **Produk & satuan** | Kategori dinamis, barcode (bisa di-scan kamera), SKU opsional (otomatis), foto sejak awal, stok awal, **modal & untung per satuan** (dihitung otomatis), peringatan stok menipis, **konversi satuan** (isi renteng diatur sendiri), **harga manual per satuan**, harga bertingkat (beli ≥ N lebih murah), aksi massal (aktif/nonaktif/pindah kategori/hapus) |
| 📈 **HPP & laba** | Modal rata-rata tertimbang berjalan; harga jual & HPP disimpan sebagai *snapshot* tiap transaksi sehingga laporan lama tidak berubah saat modal/harga berubah |
| 🏷️ **Stok & pembelian** | Pembelian dari supplier, penyesuaian stok (alasan wajib), riwayat pergerakan stok, peringatan stok menipis/habis, stok tidak bisa minus |
| 📊 **Dashboard & laporan** | Omzet, HPP, laba kotor, pengeluaran, laba bersih; periode hari ini s.d. rentang bebas; banding periode sebelumnya; grafik; produk paling untung/laris; metode bayar; ekspor CSV (Excel) |
| ↩️ **Void & retur** | Batalkan transaksi atau retur sebagian; stok kembali; laporan menyesuaikan; semua tercatat di log |
| 🌐 **Toko online** | Katalog + pencarian, detail produk, keranjang (harga dihitung server), checkout **tamu atau akun**, alamat manual atau **"Gunakan Lokasi Saya"** (hanya setelah izin), kupon, pelacakan pesanan |
| 💳 **Pembayaran** | **QRIS** (scan → unggah bukti → admin verifikasi) dan **COD** (uang pas). Unggah bukti ≠ lunas sebelum admin menyetujui |
| 🔔 **Notifikasi** | Pesanan baru, bukti bayar masuk, stok menipis/habis, pesanan dibatalkan — tersimpan di database, ikon lonceng dengan jumlah belum dibaca |
| 🎟️ **Kupon** | Persen/nominal, kuota, batas per pelanggan, khusus member, masa berlaku |
| 👥 **Pengguna** | Owner / Admin / Kasir, nonaktifkan akun, reset password, riwayat aktivitas |
| 📱 **PWA** | Bisa dipasang di HP/laptop, tampil seperti aplikasi, cepat dibuka |
| 🐳 **Deploy** | Docker Compose: database & foto tidak hilang saat restart, migrasi otomatis, backup/restore siap pakai |

## 🧩 Cara kerja (arsitektur)

```
 Browser / HP (PWA)
        │  http(s)
        ▼
 ┌──────────────┐   /api/*   ┌──────────────┐      ┌──────────────┐
 │ web  (Nginx) │──────────▶ │ api (PHP-FPM │ ───▶ │ db  (MySQL 8)│
 │ Vue 3 + PWA  │            │  Slim 4)     │      │  volume:     │
 │ /uploads/    │            │  volume:     │      │  dbdata      │
 └──────────────┘            │  uploads     │      └──────────────┘
        ▲                    └──────────────┘
   (produksi) Caddy = HTTPS otomatis      scheduler = batalkan pesanan QRIS kedaluwarsa
```

| Container | Tugas |
|---|---|
| `db` | MySQL 8.4, data di volume `dbdata` (tidak dibuka ke luar) |
| `migrate` | Menjalankan migrasi database **otomatis** sebelum `api` hidup, lalu berhenti |
| `api` | Backend PHP 8.3 + Slim 4 (REST JSON), foto/bukti di volume `uploads` |
| `scheduler` | Tiap 30 menit membatalkan pesanan QRIS yang belum dibayar lewat batas waktu & melepas stoknya |
| `web` | Nginx: menyajikan aplikasi, meneruskan `/api`, menyajikan foto produk/QRIS publik |
| `caddy` | *(hanya produksi)* HTTPS otomatis dari Let's Encrypt |

> 🔒 Bukti pembayaran disimpan di folder **privat** dan hanya bisa dibuka lewat API oleh staf berizin — Nginx tidak menyajikannya.

---

## 🚀 Mulai cepat — 10 menit

> Prasyarat: **Docker** dan **Docker Compose v2** (sudah ada di Docker Desktop). Cek: `docker compose version`.

**1. Siapkan konfigurasi**

```bash
cd lacitoko
cp .env.example .env
```

Buka `.env`, lalu isi tiga hal wajib. Buat nilai acak dengan:

```bash
openssl rand -hex 32          # untuk APP_KEY
openssl rand -hex 16          # untuk DB_PASSWORD  (jalankan lagi untuk DB_ROOT_PASSWORD)
```

```ini
APP_KEY=hasil_openssl_pertama
DB_PASSWORD=hasil_openssl_kedua
DB_ROOT_PASSWORD=hasil_openssl_ketiga
```

> ⚠️ Gunakan **huruf & angka saja** (hasil `openssl rand -hex` sudah aman). Karakter seperti `$ " ' \ #` atau spasi bisa merusak pembacaan `.env`.
> Tidak punya `openssl` (Windows)? Gunakan teks acak panjang berisi huruf+angka (min. 32 karakter untuk `APP_KEY`).

**2. Bangun & jalankan**

```bash
docker compose build        # pertama kali: mengunduh & membangun (beberapa menit)
docker compose up -d        # menjalankan semuanya; migrasi database otomatis
docker compose ps           # semua harus "running"/"healthy"; 'migrate' berstatus "exited (0)" = normal
```

**3. Buat akun Owner (sekali saja)**

```bash
docker compose run --rm api php bin/create-owner.php owner@tokoanda.id "Nama Anda"
```
Anda akan diminta mengetik password (min. 8 karakter).
*Atau tanpa prompt (Linux/macOS/Git Bash):*
```bash
OWNER_PASSWORD='PasswordKuat123' docker compose run --rm -e OWNER_PASSWORD api php bin/create-owner.php owner@tokoanda.id "Nama Anda"
```
*PowerShell:*
```powershell
$env:OWNER_PASSWORD='PasswordKuat123'; docker compose run --rm -e OWNER_PASSWORD api php bin/create-owner.php owner@tokoanda.id "Nama Anda"
```

**4. Buka aplikasi**

| Alamat | Untuk |
|---|---|
| http://localhost:8080 | 🛍️ Toko online (pelanggan) |
| http://localhost:8080/login | 🔑 Login staf (Owner/Admin/Kasir) |

Selesai. Lanjut ke [Setup toko pertama kali](#-setup-toko-pertama-kali-checklist).

---

## 💻 Persiapan per sistem operasi

<details>
<summary><b>🪟 Windows</b></summary>

1. Pasang **Docker Desktop** (aktifkan WSL 2 saat diminta).
2. Ekstrak `lacitoko.zip`, buka **PowerShell** atau terminal Docker Desktop di folder `lacitoko`.
3. Salin `.env`: `copy .env.example .env`, edit dengan Notepad/VS Code.
4. Perintah `docker compose ...` sama persis seperti di panduan.
5. Skrip backup/restore (`scripts/*.sh`) dijalankan dari **WSL** atau **Git Bash**, bukan PowerShell.
   (PowerShell menyimpan hasil `>` dalam UTF-16 sehingga file backup bisa rusak.)
</details>

<details>
<summary><b>🍎 macOS</b></summary>

Pasang Docker Desktop (Intel maupun Apple Silicon — semua image mendukung keduanya). Pakai Terminal; perintah sama seperti panduan.
</details>

<details>
<summary><b>🐧 Linux / VPS</b></summary>

```bash
curl -fsSL https://get.docker.com | sh        # pasang Docker + Compose v2
sudo usermod -aG docker $USER                 # logout-login ulang agar tanpa sudo
```
Saran: RAM kosong ≥ 1 GB dan disk ≥ 5 GB.
</details>

---

## ⚙️ Konfigurasi `.env`

| Variabel | Wajib | Isi / Fungsi |
|---|:---:|---|
| `APP_ENV` | — | `development` (lokal/jaringan **tanpa** HTTPS, default) atau `production`. Saat memakai `docker-compose.prod.yml`, otomatis `production` (cookie sesi `Secure`, wajib HTTPS) |
| `APP_KEY` | ✅ | Rahasia ≥ 16 karakter (disarankan 64 hex). Dipakai untuk token pelacakan pesanan tamu. **Mengganti nilainya membuat tautan pelacakan lama tidak berlaku** |
| `DB_NAME` | — | Nama database (default `lacitoko`) |
| `DB_USER` | — | User database aplikasi (default `lacitoko`) |
| `DB_PASSWORD` | ✅ | Password user database |
| `DB_ROOT_PASSWORD` | ✅ | Password root MySQL (dipakai backup/restore) |
| `ORDER_EXPIRY_HOURS` | — | Pesanan **QRIS belum dibayar** dibatalkan otomatis setelah N jam (default 24) |
| `TZ` | — | Zona waktu (default `Asia/Jakarta`) |
| `DOMAIN`, `ACME_EMAIL` | prod | Domain & email untuk sertifikat HTTPS otomatis |

> ℹ️ **Penting:** `DB_NAME/DB_USER/DB_PASSWORD/DB_ROOT_PASSWORD` hanya dipakai MySQL **saat volume database pertama kali dibuat**. Mengubahnya belakangan tidak mengubah password di dalam database — lihat [Troubleshooting](#-troubleshooting).

**Mengganti port 8080:** edit `docker-compose.override.yml` (`"8080:80"` → mis. `"80:80"`), lalu `docker compose up -d`.

---

## ✅ Setup toko pertama kali (checklist)

Login di `/login` sebagai Owner, lalu kerjakan **berurutan**:

1. **Pengaturan → Identitas & aturan** — nama toko, minimum belanja online, jam operasional, keterangan COD.
2. **Pengaturan → Gambar toko** — unggah **gambar QRIS toko**, logo, banner. *(Tanpa QRIS, pelanggan tidak bisa membayar via QRIS.)*
3. **Pengaturan → Wilayah pengiriman** — sudah ada contoh **Sambisari (gratis ongkir)**. Ubah/tambah wilayah, ongkir, minimum belanja. Cakupan gratis ongkir **diatur di sini**, bukan di kode.
4. **Produk → Kelola kategori** — sudah ada kategori awal (Sembako, Makanan, Minuman, Rokok, dst.); tambah/ubah/hapus sesuai kebutuhan.
5. **Produk → + Produk baru** — isi nama, **scan/ketik barcode**, foto, satuan dasar, **satuan jual + harga jual**, **harga modal**, dan **stok awal** (lihat [contoh satuan](#satuan-konversi--harga)). SKU boleh dikosongkan.
6. **Stok awal** — paling mudah diisi langsung di form produk baru (bagian *3 · Stok*). Untuk penambahan stok berikutnya gunakan **Stok & Pembelian → Pembelian barang**, supaya modal/HPP ikut tercatat. 👇

   > ⚠️ **Penting:** stok yang dimasukkan lewat *Penyesuaian stok* **tidak mengisi modal** (kecuali modal sudah diisi di form produk). Jika modal produk masih 0, laporan akan menampilkan laba = harga jual penuh. Untuk stok awal gunakan *Pembelian barang*; atau isi modal lewat **Ubah produk → Koreksi modal** (alasan wajib, tercatat di log).

7. **Pengguna** — tambahkan akun Admin dan Kasir (Owner saja yang bisa).
8. *(Opsional)* **Kupon** — buat promo, mis. `MEMBER10` khusus pelanggan terdaftar.
9. **Coba satu transaksi** di menu **Kasir** dan satu pesanan lewat toko online (`/`) sebelum dipakai sungguhan.

---

## 👥 Peran & hak akses

| Kemampuan | Owner | Admin | Kasir |
|---|:---:|:---:|:---:|
| Kasir (transaksi, struk) | ✅ | ✅ | ✅ |
| Lihat produk | ✅ | ✅ | ✅ *(tanpa modal/laba)* |
| Tambah/ubah produk, kategori, harga | ✅ | ✅ | ❌ |
| Hapus/arsipkan produk | ✅ | ✅ | ❌ |
| Beri diskon di kasir | ✅ | ✅ | ❌ |
| Void transaksi / retur | ✅ | ✅ | ❌ |
| Stok, pembelian, supplier | ✅ | ✅ | ❌ |
| Pesanan online: lihat, siapkan, antar, batalkan | ✅ | ✅ | ✅ |
| **Verifikasi pembayaran QRIS** | ✅ | ✅ | ❌ |
| Dashboard, laporan, riwayat penjualan, ekspor | ✅ | ✅ | ❌ |
| Pengeluaran, kupon, pengaturan toko | ✅ | ✅ | ❌ |
| **Kelola pengguna & lihat log aktivitas** | ✅ | ❌ | ❌ |

Hak akses dicek **di server** pada setiap permintaan — menyembunyikan tombol bukan satu-satunya penjagaan. Selalu harus ada minimal satu Owner aktif.

---

## 📖 Panduan pemakaian

### 🛒 Kasir

1. Menu **Kasir** → cari produk atau pilih kategori.
2. Klik tombol **satuan** pada kartu produk (mis. `1 kg · Rp15.000`) → masuk keranjang. Klik lagi untuk menambah jumlah.
   **Atau scan barcode** (lebih cepat — lihat di bawah).
3. Ubah jumlah di keranjang (boleh desimal, mis. `1.5`).
4. Pilih metode bayar. Untuk tunai, isi uang diterima (atau tombol **Uang pas**/nominal cepat) → kembalian dihitung otomatis.
5. **Selesaikan transaksi** → struk muncul → **Cetak / Simpan PDF** (lebar 58 mm).

Harga final **dihitung ulang server** (termasuk harga bertingkat). Jika koneksi putus saat menyimpan, tekan tombol lagi — transaksi yang sama tidak akan tercatat dua kali.

#### 📷 Scan barcode di kasir
- **Kamera:** tombol **📷 Scan** di sebelah kolom cari → arahkan ke barcode kemasan. Barang langsung masuk keranjang (satuan utama). Kamera tetap terbuka untuk barang berikutnya; satu barcode dihitung **sekali** selama masih terlihat kamera — jauhkan lalu dekatkan lagi bila ingin menambah jumlah (atau ubah jumlah di keranjang).
- **Foto:** di jendela scan ada **Ambil / pilih foto barcode** (berguna bila kamera langsung tidak bisa), atau **ketik kodenya**.
- **Scanner USB/Bluetooth:** klik kolom cari, pindai → kode diketik otomatis + Enter → barang masuk keranjang dan kolom dikosongkan.
- Pencarian cocok dengan **barcode atau SKU yang persis sama**; barang yang nonaktif atau habis ditolak dengan pesan jelas.
- Kamera butuh **HTTPS** (atau `localhost`) — lihat [bagian PWA](#-pasang-di-hp--akses-dari-hp-pwa).

### 📦 Produk, satuan, dan harga <a id="satuan-konversi--harga"></a>

Form produk dibagi tiga bagian:

| Bagian | Isi |
|---|---|
| **1 · Identitas** | Nama, **barcode** (ketik, scan alat, atau tombol **📷 Scan**), SKU *(opsional — kosong = dibuat otomatis, mis. `LT-A1B2C3`)*, kategori, satuan dasar, deskripsi, **foto** (bisa dipilih sejak produk baru; terunggah saat Simpan) |
| **2 · Harga jual & modal** | **Harga jual** tiap satuan, **harga modal** per satuan utama; sistem menampilkan **modal, untung (Rp), dan margin (%)** untuk setiap satuan, dan memberi tanda **RUGI** bila harga jual < modal |
| **3 · Stok** | Produk baru: **stok awal** (dalam satuan jual apa pun, mis. "2 dus"; dicatat sebagai pembelian "Stok awal"). Produk lama: stok saat ini + tombol **Ubah stok…** |

**Harga jual, modal, untung — apa bedanya?**

| Istilah | Arti | Contoh (teh botol) |
|---|---|---|
| **Harga jual** | Yang dibayar pembeli | Rp5.000 / pcs |
| **Modal (HPP)** | Harga beli barang itu | Rp3.500 / pcs |
| **Untung per satuan** | Harga jual − modal (otomatis) | Rp1.500 (30%) |
| **Laba bersih** (di Laporan) | Untung semua penjualan − biaya operasional | tergantung bulan itu |

Modal tiap satuan diturunkan dari modal satuan utama sesuai "isi"-nya (1 dus = 24 pcs → modal Rp84.000). Setelah ada pembelian baru, modal dihitung ulang sebagai **rata-rata tertimbang**; untuk koreksi manual ubah angkanya di form **Ubah produk** (alasan wajib, tercatat).

> ❓ **"Di mana mengubah stok?"** Bukan di *"Peringatkan bila stok ≤"* — kolom itu hanya **batas peringatan** "stok menipis". Stok diubah lewat: form produk baru (stok awal), **Stok & Pembelian → Pembelian barang** (barang baru dibeli) atau **Penyesuaian stok** (koreksi). Di daftar Produk ada tautan **Ubah stok** pada setiap baris.

Stok disimpan dalam **satuan dasar**; setiap **satuan jual** punya "isi" (berapa satuan dasar) dan **harga manual**.

| Produk | Satuan dasar | Satuan jual (isi → harga) |
|---|---|---|
| Beras | gram | 1 ons (100) → Rp1.500 · ½ kg (500) → Rp7.500 · 1 kg (1.000) → Rp15.000 |
| Sampo sachet | pcs | 1 pcs (1) → Rp1.000 · 1 renteng (**12**, atur sendiri) → Rp10.000 |
| Rokok | batang | 1 batang → … · 1 bungkus (16) → … · 1 slop (160) → … |

- Harga paket **tidak harus** = isi × harga satuan (renteng Rp10.000 padahal 12 × Rp1.000 = Rp12.000 — boleh).
- **Harga bertingkat:** di tiap satuan, tambah "Beli ≥ N → harga" (mis. beli ≥ 5 kg, harga per kg Rp14.000).
- Menjual 1 renteng otomatis mengurangi stok sesuai isi renteng saat itu.
- Produk yang sudah punya riwayat transaksi **tidak dihapus permanen** — diarsipkan, agar laporan lama utuh.

### 🏷️ Stok, pembelian, dan HPP

- **Pembelian barang:** pilih supplier (atau tambah baru), tanggal, lalu tiap barang isi **jumlah (satuan dasar)** dan **total harga beli**. Stok naik dan modal rata-rata dihitung ulang.
- **Contoh HPP (rata-rata tertimbang berjalan):** beli 100 pcs @ Rp2.500, lalu 100 pcs @ Rp3.000 → modal rata-rata **Rp2.750**/pcs. Jual 40 pcs → HPP Rp110.000. Setelah itu modal berubah pun, laporan transaksi 40 pcs tadi **tidak ikut berubah**.
- **Penyesuaian stok:** untuk barang rusak/hilang/hasil hitung fisik. Selisih (+/−) dan **alasan wajib**.
- **Riwayat pergerakan:** per produk, lengkap dengan jenis (pembelian, penjualan, retur, pesanan online, penyesuaian), saldo, dan pelaku.
- Dashboard memberi tanda produk **stok menipis** (≤ batas minimum) dan **habis**; juga masuk notifikasi.
- Penjualan yang membuat stok minus **ditolak** secara bawaan.

### 🌐 Pesanan online

Menu **Pesanan** (lonceng 🔔 memberi tahu pesanan baru & bukti bayar masuk; diperbarui tiap ±20 detik).

**Alur QRIS**
1. Pelanggan checkout → stok **dipesan** (direservasi) → status *Menunggu pembayaran*.
2. Pelanggan scan QRIS toko, bayar tepat nominal, unggah bukti → *Menunggu verifikasi* + notifikasi ke Anda.
3. Buka pesanan → lihat **bukti** → **Setujui pembayaran** (atau **Tolak** + alasan; pelanggan bisa unggah ulang).
   *Cek dulu di aplikasi bank/QRIS Anda — gambar bukti bukan jaminan uang masuk.*
4. Setelah disetujui: penjualan tercatat di laporan → **Mulai siapkan → Kirim/antar → Tandai selesai**.
5. Tidak dibayar dalam `ORDER_EXPIRY_HOURS` jam → **dibatalkan otomatis**, stok kembali.

**Alur COD**
1. Pelanggan memilih COD (bayar tunai saat terima, uang pas) → langsung *Menunggu diproses*.
2. **Mulai siapkan → Kirim/antar → Tandai selesai** (saat selesai, kas tunai dianggap diterima dan penjualan masuk laporan).

**Pembatalan:** staf bisa membatalkan (alasan wajib) → stok kembali; bila sudah dibayar, status pembayaran jadi *Dikembalikan* (**refund uangnya dilakukan manual** oleh Anda). Pelanggan hanya bisa membatalkan sendiri **sebelum** dibayar/diproses.

**Kapan pesanan dihitung sebagai penjualan?**

| Kondisi | Masuk omzet? |
|---|:---:|
| QRIS belum dibayar / menunggu verifikasi / ditolak | ❌ |
| QRIS disetujui | ✅ |
| COD belum selesai | ❌ |
| COD selesai | ✅ |
| Dibatalkan | ❌ |

Ongkir **tidak** dihitung sebagai omzet (hanya nilai barang).

### 📊 Laporan & keuangan

```
Omzet       = penjualan setelah diskon − retur
HPP         = modal barang yang benar-benar terjual
Laba kotor  = Omzet − HPP
Laba bersih = Laba kotor − pengeluaran operasional
```
- **Pembelian stok bukan pengeluaran** (agar laba tidak dikurangi dua kali): ia menjadi HPP saat barang terjual.
- **Pengeluaran operasional** (listrik, transport, internet, dll.) dicatat di menu **Pengeluaran**.
- **Retur** mengurangi omzet & HPP pada **tanggal retur**.
- Menu **Laporan → Ekspor CSV**: penjualan, laba per produk, pengeluaran, pembelian (terbuka langsung di Excel).
- Menu **Penjualan**: daftar transaksi → klik untuk detail, **batalkan** atau **retur** sebagian.

### 🛍️ Untuk pelanggan

- Belanja **tanpa akun** tetap bisa: isi nama, telepon, alamat (atau 📍 **Gunakan Lokasi Saya** — browser akan meminta izin; ditolak pun tidak apa-apa).
- Setelah pesan, simpan halaman/tautan pelacakan. Pesanan tamu juga tercatat di perangkat itu (menu **Pesanan**).
- **Daftar akun** untuk: kupon khusus member, riwayat pesanan, alamat tersimpan.

---

## 📱 Pasang di HP & akses dari HP (PWA)

LaciToko bisa dipasang seperti aplikasi (ikon di layar utama, tampil layar penuh, pintasan **Kasir/Pesanan/Dashboard**).

> 🔐 **Syarat browser:** pemasangan PWA dan **GPS ("Gunakan Lokasi Saya")** hanya berfungsi lewat **HTTPS** (atau `localhost`).
> Mengakses lewat `http://192.168.x.x:8080` dari HP **bisa dipakai belanja/kasir**, tetapi **tidak bisa dipasang**, **GPS tidak aktif**, dan **kamera scan barcode tidak bisa dipakai** (gunakan foto/ketik kode atau scanner USB).

Cara agar HP bisa memakainya penuh:

| Skenario | Cara |
|---|---|
| **Toko sungguhan (disarankan)** | Pakai domain + HTTPS → [Go-live](#-go-live-dengan-domain--https) |
| Coba cepat dari HP di Wi-Fi yang sama | Set `APP_ENV=development`, buka `http://IP-KOMPUTER:8080` (izinkan port 8080 di firewall). Hanya untuk uji — tanpa PWA/GPS |
| Tanpa server publik | Layanan tunnel HTTPS seperti Cloudflare Tunnel / Tailscale Funnel / ngrok yang mengarah ke `localhost:8080` *(belum saya uji)* |

**Cara memasang (setelah memakai HTTPS):**
- **Android/Chrome:** tombol **Pasang aplikasi** di footer/header, atau menu ⋮ → *Instal aplikasi*.
- **iPhone/iPad (Safari):** **Bagikan** → **Tambah ke Layar Utama**.
- **Laptop (Chrome/Edge):** ikon pasang di address bar.

Mode offline sengaja **terbatas**: hanya tampilan aplikasi yang tersimpan. **Harga, stok, checkout, dan pembayaran selalu butuh internet** — tidak ada transaksi "pura-pura berhasil" saat offline.

---

## 🌐 Go-live dengan domain & HTTPS

1. Siapkan VPS (Docker terpasang) dan arahkan **DNS A record** domain ke IP server. Buka port **80 dan 443**.
2. Di `.env` isi `DOMAIN=toko.anda.com` dan `ACME_EMAIL=anda@email.com`.
3. Jalankan:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

4. Buat akun Owner (langkah 3 di mulai cepat), lalu buka `https://toko.anda.com`.

Yang terjadi: Caddy mengurus sertifikat Let's Encrypt otomatis; hanya port 80/443 terbuka; database tidak terekspos; cookie sesi otomatis `Secure`.
Dengan `-f` eksplisit seperti di atas, file `docker-compose.override.yml` (yang membuka port 8080) **tidak ikut dimuat**.

---

## 🧰 Perintah sehari-hari

| Tugas | Perintah |
|---|---|
| Jalankan | `docker compose up -d` |
| Hentikan *(data aman)* | `docker compose down` |
| Restart satu layanan | `docker compose restart api` |
| Status | `docker compose ps` |
| Log (live) | `docker compose logs -f api web db` |
| Log pembatal pesanan otomatis | `docker compose logs -f scheduler` |
| Migrasi manual | `docker compose run --rm migrate` |
| Buat Owner/Admin darurat | `docker compose run --rm api php bin/create-owner.php email "Nama"` |
| Masuk MySQL | `docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'` |
| Batalkan pesanan kedaluwarsa sekarang | `docker compose run --rm api php bin/expire-orders.php` |
| Bangun ulang tanpa cache | `docker compose build --no-cache` |

> 🧨 **Hati-hati:** `docker compose down -v` **menghapus volume** = **menghapus database dan semua foto/bukti**. Jangan dipakai kecuali memang ingin mulai dari nol.

---

## 💾 Backup & restore

Data penting ada di dua volume: `dbdata` (database) dan `uploads` (foto produk, QRIS, bukti bayar).

**Backup** (Linux/macOS/WSL/Git Bash):
```bash
./scripts/backup.sh
# → backups/db-YYYYMMDD-HHMMSS.sql.gz  dan  backups/uploads-YYYYMMDD-HHMMSS.tar.gz
```

**Backup otomatis harian** (cron di server, jam 02.00):
```cron
0 2 * * * cd /path/ke/lacitoko && ./scripts/backup.sh >> backups/backup.log 2>&1
```
Salin folder `backups/` ke **tempat lain** secara berkala (cloud/harddisk eksternal). Backup di server yang sama tidak menolong bila server rusak.

**Restore** (⚠️ menimpa data saat ini; Anda harus mengetik `RESTORE`):
```bash
./scripts/restore.sh backups/db-20261201-020000.sql.gz backups/uploads-20261201-020000.tar.gz
```
Argumen kedua (uploads) opsional. Lakukan latihan restore sesekali di komputer lain agar yakin backup Anda benar-benar bisa dipakai.

---

## 🔄 Update aplikasi

```bash
./scripts/backup.sh                    # selalu backup dulu
# ganti isi folder dengan versi baru (atau: git pull)
docker compose up -d --build           # migrasi database baru berjalan otomatis
```
(Produksi: tambahkan `-f docker-compose.yml -f docker-compose.prod.yml`.)

---

## 🧯 Troubleshooting

<details><summary><b>Error "Isi APP_KEY / DB_PASSWORD di .env"</b></summary>

Ada nilai wajib yang kosong di `.env`. Isi `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, simpan, jalankan ulang perintahnya.
</details>

<details><summary><b>Port 8080 sudah dipakai</b></summary>

Ubah `"8080:80"` di `docker-compose.override.yml` (mis. `"8081:80"`), lalu `docker compose up -d`.
</details>

<details><summary><b>Halaman 502 Bad Gateway / tidak bisa dibuka</b></summary>

```bash
docker compose ps
docker compose logs --tail=80 api migrate db
```
Biasanya `db` belum sehat atau `migrate` gagal (lihat pesan error-nya). Tunggu ±30 detik pada start pertama, lalu `docker compose up -d` lagi.
</details>

<details><summary><b>Tidak bisa login padahal password benar</b></summary>

- **Terkunci sementara:** 5× salah untuk satu email (atau 20× dari satu IP) dalam 15 menit → login diblokir. Tunggu 15 menit, atau buka kunci:
  ```bash
  docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "DELETE FROM login_attempts"'
  ```
- **Mengakses lewat IP jaringan/HTTP dengan `APP_ENV=production`:** cookie `Secure` ditolak browser. Pakai `APP_ENV=development` untuk uji tanpa HTTPS, atau pakai HTTPS (lihat [Go-live](#-go-live-dengan-domain--https)). Setelah mengubah `.env`: `docker compose up -d`.
- **Safari:** menolak cookie `Secure` di `http://localhost` — gunakan `APP_ENV=development`.
</details>

<details><summary><b>Lupa password Owner</b></summary>

Buat Owner lain lewat CLI (email berbeda), login dengannya, lalu di menu **Pengguna** reset password akun lama / nonaktifkan:
```bash
docker compose run --rm api php bin/create-owner.php owner2@tokoanda.id "Owner Cadangan"
```
</details>

<details><summary><b>"Access denied for user" setelah mengganti DB_PASSWORD</b></summary>

Password MySQL hanya diset saat volume dibuat. Dua pilihan:
- Kembalikan `DB_PASSWORD` ke nilai semula, **atau**
- Ubah password di dalam MySQL agar sama dengan `.env`:
  ```bash
  docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "ALTER USER \"$MYSQL_USER\"@\"%\" IDENTIFIED BY \"PASSWORD_BARU\";"'
  ```
(Opsi terakhir, **hanya bila data boleh hilang**: `docker compose down -v`.)
</details>

<details><summary><b>Unggah foto/bukti gagal</b></summary>

Format harus **JPG/PNG/WebP** asli, maksimal **5 MB**. File yang hanya "diganti ekstensinya" ditolak.
</details>

<details><summary><b>Tombol Scan: kamera tidak menyala</b></summary>

- Buka lewat **HTTPS** atau `http://localhost` (alamat IP biasa diblokir browser untuk kamera).
- Izinkan kamera saat browser bertanya; bila sudah terlanjur menolak, ubah di ikon gembok di address bar.
- Pastikan tidak ada aplikasi lain yang memakai kamera.
- Cadangan: **Ambil / pilih foto barcode**, **ketik kode**, atau scanner USB/Bluetooth.
- Barcode sulit terbaca? Dekatkan, beri cahaya cukup, hindari plastik mengilap yang memantul.
</details>

<details><summary><b>Foto produk/QRIS tidak tampil</b></summary>

Pastikan unggahan berhasil (ada notifikasi hijau) dan layanan `web` sehat (`docker compose ps`). Gambar publik dilayani dari `/uploads/…`. Bukti pembayaran memang **tidak** tampil publik — hanya lewat halaman Pesanan staf.
</details>

<details><summary><b>Skrip .sh error "bad interpreter" / "\r"</b></summary>

File terkonversi ke format Windows (CRLF). Perbaiki: `sed -i 's/\r$//' scripts/*.sh`
</details>

<details><summary><b>Waktu/tanggal laporan bergeser</b></summary>

Pastikan `TZ=Asia/Jakarta` di `.env` lalu `docker compose up -d`. Aplikasi dan database memakai WIB (+07:00).
</details>

<details><summary><b>Notifikasi tidak langsung muncul</b></summary>

Notifikasi memakai *polling* tiap ±20 detik (sengaja dibuat sederhana & stabil). Tab yang sedang tersembunyi menunda pembaruan sampai dibuka lagi.
</details>

<details><summary><b>Laba di laporan terlihat sama dengan harga jual</b></summary>

Modal produk masih 0 — biasanya karena stok awal dimasukkan lewat *Penyesuaian stok*. Catat lewat **Pembelian barang**, atau isi modal di **Ubah produk → Koreksi modal**. Transaksi lama yang sudah terlanjur tercatat tidak ikut berubah (snapshot HPP).
</details>

---

## 🔐 Checklist keamanan

Sebelum dipakai sungguhan di internet:

- [ ] `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` **acak & panjang**; `.env` **tidak** masuk Git/dibagikan.
- [ ] Memakai **HTTPS** (`docker-compose.prod.yml`) — jangan mengoperasikan toko publik lewat HTTP.
- [ ] Port database **tidak** dibuka (bawaan: tidak dipublikasikan).
- [ ] Password staf kuat; akun mantan karyawan **dinonaktifkan** (menu Pengguna).
- [ ] Backup otomatis berjalan **dan** disalin ke luar server; restore pernah dicoba.
- [ ] Server & Docker diperbarui berkala; firewall hanya membuka 80/443 (dan SSH).
- [ ] Verifikasi pembayaran QRIS dilakukan **dengan mengecek mutasi rekening/aplikasi QRIS**, bukan hanya melihat gambar bukti.

Yang sudah diterapkan di aplikasi: password Argon2id · cookie sesi HttpOnly + SameSite + Secure (produksi) · token CSRF · hak akses dicek di server per endpoint · pembatasan percobaan login · query berparameter (anti SQL injection) · validasi unggahan (ukuran, tipe asli, nama acak) · bukti bayar privat · header keamanan & CSP di Nginx · harga/stok/status bayar tidak bisa diubah dari sisi klien · ekspor CSV anti formula-injection.

---

## 🗂️ Struktur proyek

```
lacitoko/
├─ docker-compose.yml            # layanan inti (db, migrate, api, scheduler, web)
├─ docker-compose.override.yml   # lokal: buka http://localhost:8080 (otomatis dimuat)
├─ docker-compose.prod.yml       # produksi: tambah Caddy (HTTPS) & APP_ENV=production
├─ .env.example                  # salin menjadi .env
├─ docker/                       # Dockerfile api & web, nginx.conf, php.ini, php-fpm.conf, mysql.cnf, Caddyfile
├─ scripts/                      # backup.sh, restore.sh
├─ backend/
│  ├─ public/index.php           # pintu masuk Slim
│  ├─ src/
│  │  ├─ App.php                 # rute & perakitan
│  │  ├─ Controllers/            # tipis: baca request → panggil service → JSON
│  │  ├─ Middleware/             # sesi+CSRF, autentikasi+izin, error JSON, konteks pelanggan
│  │  └─ Services/               # logika bisnis (stok/HPP, penjualan, pesanan, keuangan, auth, katalog, kupon…)
│  ├─ migrations/                # 001 skema · 002 seed (role, izin, kategori) · 003 login_attempts
│  ├─ bin/                       # migrate.php, create-owner.php, expire-orders.php
│  └─ tests/                     # PHPUnit
├─ frontend/
│  ├─ src/views/admin/           # Dashboard, Kasir, Produk, Stok, Pesanan, Laporan, dst.
│  ├─ src/views/shop/            # Toko online pelanggan
│  ├─ src/components/ stores/ router/ api.ts format.ts pwa.ts
│  └─ public/                    # manifest, sw.js, ikon, offline.html
└─ docs/ARCHITECTURE.md          # keputusan teknis, ERD, aturan keuangan, status pengujian
```

---

## 🔌 Ringkasan API

Semua respons JSON: sukses `{"data": …}`, gagal `{"error": {"message": "…"}}`. Metode selain GET wajib header `X-CSRF-Token` (ambil dari `GET /api/csrf` atau respons login). Kode status: `401` belum login · `403` tanpa izin/CSRF salah · `404` tidak ada · `409` melanggar aturan bisnis · `422` data tidak valid · `429` terlalu banyak percobaan login.

| Kelompok | Contoh endpoint | Akses |
|---|---|---|
| Umum | `GET /api/health`, `GET /api/csrf`, `POST /api/auth/login` | publik |
| Toko online | `GET /api/shop/products`, `/categories`, `/settings`, `/coupons` · `POST /api/shop/quote`, `/orders` · `GET /api/shop/orders/{kode}` *(header `X-Tracking-Token`)* · `POST /api/shop/orders/{kode}/proof`, `/cancel` | publik |
| Akun pelanggan | `/api/shop/auth/register|login|logout`, `/api/shop/me`, `/addresses`, `/my-orders` | pelanggan |
| Katalog & stok | `/api/products`, `/categories`, `/units/{id}/price-rules`, `/stock/adjust`, `/stock/movements`, `/purchases`, `/suppliers` | staf berizin |
| Penjualan | `POST /api/sales`, `GET /api/sales`, `/sales/{id}`, `/sales/{id}/receipt`, `/sales/{id}/void`, `/sales/{id}/returns` | staf berizin |
| Pesanan | `/api/orders`, `/orders/{id}/verify|status|cancel`, `/proofs/{id}`, `/notifications…` | staf berizin |
| Laporan | `/api/dashboard`, `/reports/summary|products`, `/reports/export/{sales|products|expenses|purchases}`, `/expenses` | staf berizin |
| Admin | `/api/users`, `/coupons`, `/settings`, `/shipping-zones`, `/uploads/…`, `/activity` | owner/admin |

---

## 🧪 Pengembangan & pengujian

**Tanpa Docker (pengembangan):**
```bash
# Backend — PHP 8.3 (pdo_mysql, bcmath, fileinfo) + MySQL 8
cd backend && composer install
export DB_HOST=127.0.0.1 DB_NAME=lacitoko DB_USER=... DB_PASS=... APP_KEY=$(openssl rand -hex 32)
php bin/migrate.php && php bin/create-owner.php owner@toko.id "Owner"
php -S 127.0.0.1:8000 -t public public/index.php

# Frontend — Node 22 (proxy /api → :8000)
cd frontend && npm ci && npm run dev
```

**Tes:**
```bash
cd backend  && vendor/bin/phpunit                    # ⚠️ MENGHAPUS semua tabel di DB yang dipakai — pakai DB khusus uji!
cd frontend && npm run build && npm test             # tipe + build + tes unit + tes service worker
# tes kontrak klien↔server (opsional, butuh aplikasi berjalan):
LACI_API=http://localhost:8080 LACI_EMAIL=owner@tokoanda.id LACI_PASSWORD=... npm test
```
Cakupan: stok & HPP, konversi satuan, harga bertingkat, penjualan/void/retur, laporan keuangan, pesanan QRIS/COD, kupon, auth & hak akses, upload, ekspor CSV, API HTTP, service worker, dan kontrak frontend↔backend.

---

## ❓ FAQ

**Bisa dipakai tanpa toko online?** Bisa — pakai kasir & laporan saja; toko online tidak wajib dipromosikan.
**Apakah QRIS-nya otomatis lunas?** Tidak. Ini QRIS **statis** toko dengan verifikasi manual oleh admin. (Struktur siap untuk payment gateway QRIS dinamis di kemudian hari.)
**Bisa banyak kasir bersamaan?** Ya; stok dikunci per produk saat transaksi sehingga tidak saling menimpa.
**Bagaimana dengan internet toko mati?** Kasir butuh server dapat dijangkau. Bila server ada di toko (LAN), kasir tetap jalan tanpa internet publik; toko online tentu butuh internet.
**Bisa jadi aplikasi Android/iOS (APK/IPA)?** Belum dibuat; struktur PWA siap dibungkus Capacitor di tahap berikutnya.
**Data pelanggan dipakai untuk apa?** Hanya nama/telepon/alamat untuk pengantaran. Lokasi GPS hanya diambil saat pelanggan menekan tombolnya dan mengizinkan.

---

## ⚠️ Status & batasan (apa adanya)

**Sudah diuji** (di lingkungan pengembangan): logika bisnis & API (46 tes backend, 268 assertion), build & tipe frontend, 18 tes unit (termasuk pembacaan barcode EAN-13/EAN-8/UPC-A/Code 128/QR), service worker, kontrak frontend↔backend, tumpukan **Nginx + PHP-FPM** dengan file konfigurasi `docker/` (header keamanan, isolasi folder privat, batas unggahan), dan **63 pemeriksaan di browser Chromium sungguhan** (desktop dan layar HP 390 px) dengan kamera palsu yang memutar gambar barcode: tambah produk, scan barcode, foto, stok awal, kasir (kamera & scanner USB), checkout COD & QRIS, unggah bukti, verifikasi admin, notifikasi, hak akses, PWA, dan penelusuran semua halaman admin tanpa error konsol. Pengujian browser ini menemukan dan memperbaiki 5 bug (kamera diblokir header Nginx, pilihan satuan kosong, "Rp" hilang di kartu dashboard, format jumlah di struk, dan balapan waktu pemuatan).

**Belum terbukti — mohon dicek saat pertama menjalankan:**
- `docker compose build/up` belum pernah dijalankan oleh pembuatnya (Docker tidak tersedia saat pengembangan). Jika ada galat build, kirimkan pesannya untuk diperbaiki.
- Tampilan sudah dicek di **Chromium** (desktop & viewport HP), tetapi **belum di HP/tablet sungguhan, Safari/iOS, atau Firefox**. Pembacaan barcode diuji dengan gambar barcode bersih, **bukan** kemasan asli dengan kamera HP (pencahayaan/pantulan plastik bisa memengaruhi).
- Pengujian memakai MariaDB 10.11, bukan MySQL 8 (kompatibel, tidak identik).
- Beban/konkurensi tinggi belum diuji.

**Memang belum ada:** gateway QRIS dinamis & refund otomatis · notifikasi push/WhatsApp · splash screen khusus iOS · bungkus APK/IPA.

---

<div align="center">

Dibuat untuk toko kelontong. Selamat berjualan! 🧺

</div>
