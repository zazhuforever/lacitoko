# LaciToko — Arsitektur & Keputusan (Tahap 0)

## 1. Audit
Workspace kosong (tidak ada kode sebelumnya). Dibangun dari nol.

## 2. Stack final
Mengikuti rekomendasi prompt tanpa perubahan: PHP 8.3 + Slim 4 + PDO, MySQL 8, Vue 3 + Vite + TypeScript + Pinia + Vue Router + Tailwind, Docker Compose (Nginx + PHP-FPM + MySQL), PWA.

Keputusan tambahan:
- **Auth**: session cookie (HttpOnly, SameSite=Lax, Secure di produksi) + token CSRF. Satu domain, Nginx mem-proxy `/api` ke PHP-FPM.
- **Migration**: file SQL berurut (`migrations/NNN_*.sql`) + runner PHP kecil dengan tabel `schema_migrations`.
- **Notifikasi**: polling tiap 20 detik (lebih sederhana/stabil daripada SSE untuk satu toko).
- **Stok**: dipotong saat pesanan online dibuat (reservasi), dikembalikan jika dibatalkan/ditolak.
- **Zona waktu**: container `TZ=Asia/Jakarta`, koneksi MySQL `+07:00`.
- **Unit cost**: `DECIMAL(18,4)` per satuan dasar; total uang tetap `BIGINT`. Total HPP per baris dibulatkan lalu disnapshot.
- **Role**: satu role per user (tabel `user_roles` digabung ke `users.role_id`); permission lewat `role_permissions`.

## 3. Struktur folder
```
lacitoko/
├─ docs/                  ARCHITECTURE.md, ERD
├─ docker/                nginx.conf, php.ini, php-fpm.conf, mysql.cnf
├─ backend/
│  ├─ public/index.php    entry Slim
│  ├─ src/{Controllers,Services,Repositories,Middleware,Validation}
│  ├─ migrations/         001_schema.sql, 002_seed.sql, ...
│  └─ tests/
├─ frontend/src/{views/{admin,pos,shop},components,stores,router}
├─ docker-compose.yml, docker-compose.prod.yml
└─ .env.example, README.md
```

## 4. ERD (ringkas)
```
roles ─< role_permissions >─ permissions
roles ─< users ─< activity_logs
customers ─< customer_addresses
categories ─< products ─< product_units ─< product_price_rules
products ─< inventory_movements          (satu-satunya jalur ubah stok)
suppliers ─< purchases ─< purchase_items >─ products
customers ─< orders ─< order_items >─ products/product_units
orders ─< payments ─< payment_proofs
orders ─0..1─ sales ─< sale_items ;  sales ─< sale_returns ─< sale_return_items
coupons ─< coupon_usages ;  shipping_zones ─< orders
expense_categories ─< expenses ;  notifications ;  store_settings
```
Skema lengkap: `backend/migrations/001_schema.sql`.

## 5. Aturan keuangan (didokumentasikan sesuai prompt)
- **Omzet** = Σ `sales.total` berstatus completed/partially_returned, dikurangi nilai retur, pada `sold_at` dalam rentang.
- **HPP** = Σ `sale_items.cogs_total` (snapshot) dikurangi HPP retur.
- **Laba kotor** = Omzet − HPP. **Laba bersih** = Laba kotor − Σ `expenses`.
- **Pembelian stok** bukan beban: masuk persediaan, baru menjadi HPP saat barang terjual (tidak terhitung dua kali).
- **POS**: penjualan diakui saat transaksi selesai.
- **Online QRIS**: diakui (`sales` dibuat) hanya saat pembayaran diverifikasi `paid`. Pending/rejected tidak masuk laporan.
- **Online COD**: diakui saat pesanan `completed` dan kas diterima. COD yang belum selesai tidak masuk omzet.
- **Batal/void**: status `voided`, stok kembali, tidak dihitung. **Retur**: stok kembali di HPP snapshot aslinya; omzet dan HPP dikurangi.
- **Moving weighted average**: saat pembelian, `avg = (stok×avg + nilai_beli) / (stok + qty_beli)`. Saat penjualan, HPP = qty × avg saat itu.

## 6. Alur utama
- **Kasir**: cari/scan → pilih satuan & qty → server hitung harga → bayar → transaksi DB (kunci baris produk `FOR UPDATE`, cek stok, buat sale + items + movement) → struk. `idempotency_key` mencegah ganda.
- **Customer**: katalog → keranjang → checkout (guest/login) → server hitung ulang harga & validasi stok → buat order + reservasi stok → QRIS: unggah bukti → `pending_verification` → admin approve/reject; COD: `awaiting_processing`.
- **Admin**: terima notifikasi → verifikasi bukti → ubah status pesanan → saat sah, buat `sales` → laporan.

## 7. Deployment
Topologi: `web` (Nginx: SPA/PWA + proxy `/api` → PHP-FPM + `/uploads/` publik) → `api` (PHP-FPM) → `db` (MySQL 8).
`migrate` (satu kali, otomatis sebelum `api`), `scheduler` (pembatalan pesanan kedaluwarsa), `caddy` (HTTPS, hanya produksi).
Volume persisten: `dbdata`, `uploads`. Folder `uploads/private` (bukti bayar) tidak dilayani Nginx — hanya lewat API berizin.
Tabel tambahan di luar rancangan awal: `login_attempts`, `sale_returns`, `sale_return_items`, `schema_migrations`.

## 8. Status & pengujian (jujur)
| Area | Status | Bukti |
|---|---|---|
| Skema DB, seeder, migrator | Selesai | Diterapkan ke MariaDB 10.11; owner dibuat lewat CLI |
| Stok, HPP (rata-rata tertimbang), harga/satuan, POS, void, retur, keuangan, pesanan, QRIS/COD, kupon, auth/RBAC, CSV | Selesai | 8 file tes PHPUnit (46 tes, 268 assertion) terhadap database sungguhan |
| API HTTP (CSRF, session, RBAC, upload, idempotensi) | Selesai | Tes HTTP lewat server PHP + curl |
| Frontend (admin, kasir, toko online, PWA) | Selesai | `vue-tsc` bersih, build Vite, tes unit, tes service worker, tes kontrak klien↔backend |
| Tumpukan Nginx + PHP-FPM dengan konfigurasi `docker/` | Teruji (di luar Docker) | Tes kontrak lewat Nginx; header keamanan, isolasi `private/`, traversal, batas 413 |
| Build image Docker & `docker compose up` | **Belum dijalankan** | Docker tidak tersedia di lingkungan pengembangan; YAML tervalidasi sintaksnya saja |
| Tampilan & alur di browser | Teruji di Chromium (desktop + viewport HP 390 px) | 63 pemeriksaan E2E dengan kamera palsu; 5 bug ditemukan & diperbaiki |
| HP/tablet sungguhan, Safari/iOS, Firefox, kamera asli | **Belum diuji** | Hanya Chromium di lingkungan pengembangan |
| MySQL 8 | **Belum diuji langsung** | Pengujian memakai MariaDB 10.11 (kompatibel, bukan identik) |
| `composer install` dari Packagist | **Belum dijalankan** | Packagist tidak terjangkau; Slim dipasang manual untuk uji |
| Pengujian beban/konkurensi nyata | Belum | Idempotensi diuji berurutan, bukan paralel |
