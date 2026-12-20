INSERT INTO roles (code, name) VALUES ('owner','Owner'),('admin','Admin'),('cashier','Kasir');
INSERT INTO permissions (code, description) VALUES
 ('dashboard.view','Lihat dashboard'),('product.read','Lihat produk'),('product.write','Ubah produk'),
 ('product.delete','Hapus/arsip produk'),('category.manage','Kelola kategori'),('stock.manage','Kelola stok'),
 ('purchase.manage','Kelola pembelian & supplier'),('sale.create','Transaksi kasir'),('sale.discount','Beri diskon'),
 ('sale.void','Batalkan transaksi'),('sale.return','Retur barang'),('order.manage','Kelola pesanan online'),
 ('payment.verify','Verifikasi pembayaran'),('expense.manage','Kelola pengeluaran'),('report.view','Lihat laporan'),
 ('report.export','Ekspor laporan'),('coupon.manage','Kelola kupon'),('settings.manage','Pengaturan toko'),
 ('user.manage','Kelola pengguna'),('log.view','Lihat log aktivitas');
INSERT INTO role_permissions SELECT r.id, p.id FROM roles r, permissions p WHERE r.code='owner';
INSERT INTO role_permissions SELECT r.id, p.id FROM roles r, permissions p
 WHERE r.code='admin' AND p.code <> 'user.manage';
INSERT INTO role_permissions SELECT r.id, p.id FROM roles r, permissions p
 WHERE r.code='cashier' AND p.code IN ('product.read','sale.create','order.manage');
INSERT INTO categories (name, sort_order) VALUES ('Sembako',1),('Makanan',2),('Minuman',3),('Rokok',4),
 ('Perlengkapan mandi',5),('Peralatan rumah tangga',6),('Bumbu dapur',7),('Kebutuhan sehari-hari',8),('Produk lainnya',9);
INSERT INTO expense_categories (name) VALUES ('Listrik'),('Transportasi'),('Belanja kebutuhan toko'),('Internet'),('Lainnya');
INSERT INTO store_settings (`key`, value) VALUES ('store_name','LaciToko'),('timezone','Asia/Jakarta'),
 ('min_order','0'),('opening_hours','{}'),('qris_image',''),('cod_note','Bayar saat barang diterima, uang pas.');
INSERT INTO shipping_zones (name, fee, free_shipping, min_order) VALUES ('Sambisari',0,1,0);
