# Tampilan Jaya Mulya (perubahan UI)

Hanya frontend yang diubah; backend, API, dan fungsi tidak berubah.

- Warna: hijau `brand` (#17692B), merah kanopi `awning` (#D92B2B), kuning `sun`, daun `leaf`, latar `cream` — lihat `frontend/tailwind.config.js`.
- Font: Baloo 2 (judul) + Nunito (isi), dibundel lewat `@fontsource` (jalankan `npm install` di folder frontend).
- Ikon kategori & warna ditentukan dari NAMA kategori: `frontend/src/categoryStyle.ts` (tambahkan aturan baru di sana bila perlu).
- Logo/ikon: `frontend/public/brand/` dan `frontend/public/icons/` (dibuat ulang dengan `scripts/make-icons.py`).
- Nama toko bawaan lama "LaciToko" otomatis tampil sebagai "Jaya Mulya"; ubah di Admin > Pengaturan untuk nama lain.
- Saran nama kategori: Sembako, Sayur Segar, Ikan & Seafood, Daging & Ayam, Bumbu Dapur, Gas & Galon, Bayi, Rokok, Minuman, Lainnya.

## Jika upload banner/QRIS/foto masih gagal
Penyebab umum: (1) file foto HP terlalu besar, (2) folder unggahan di server tidak bisa ditulis PHP.
- Versi ini memperkecil foto otomatis di browser sebelum diunggah, dan batas server dinaikkan (Nginx 16 MB, PHP 12 MB; batas aplikasi tetap 5 MB setelah dikecilkan).
- Pesan error kini menyertakan kode (mis. "kode 500") dan, untuk masalah izin folder, menjelaskan penyebabnya.
- Setelah deploy ulang (`docker compose up -d --build`), jalankan sekali agar folder lama bisa ditulis & dibaca:
  `docker compose exec -u root api sh -c "chown -R www-data:www-data /var/www/storage/uploads && chmod -R u+rwX,go+rX /var/www/storage/uploads/public"`
- Jika masih gagal, kirim hasil `docker compose logs api --tail 40` (baris berawalan `[LaciToko]` menunjukkan penyebab pastinya).
