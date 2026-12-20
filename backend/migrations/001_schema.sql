-- LaciToko — skema inti (MySQL 8, InnoDB, utf8mb4)
-- Uang: BIGINT Rupiah. Stok/kuantitas: DECIMAL(18,3) dalam SATUAN DASAR.
-- Biaya per satuan dasar: DECIMAL(18,4) (agar rata-rata tertimbang tidak bergeser
-- karena pembulatan); total HPP per baris transaksi dibulatkan ke BIGINT dan disnapshot.
SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE TABLE roles (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,            -- owner, admin, cashier
  name VARCHAR(60) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,            -- mis. product.write, sale.void
  description VARCHAR(190) NULL
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id TINYINT UNSIGNED NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id TINYINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,         -- Argon2id / bcrypt via password_hash()
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL UNIQUE,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_customers_phone (phone)
) ENGINE=InnoDB;

CREATE TABLE customer_addresses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(60) NULL,
  recipient_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  address TEXT NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  sort_order INT NOT NULL DEFAULT 0,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  sku VARCHAR(60) NOT NULL UNIQUE,
  barcode VARCHAR(60) NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  description TEXT NULL,
  image_path VARCHAR(255) NULL,
  base_unit VARCHAR(20) NOT NULL,                       -- gram, pcs, ml, ...
  stock_base DECIMAL(18,3) NOT NULL DEFAULT 0,          -- stok dalam satuan dasar
  avg_cost_base DECIMAL(18,4) NOT NULL DEFAULT 0,       -- HPP rata-rata per satuan dasar
  min_stock_base DECIMAL(18,3) NOT NULL DEFAULT 0,
  allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,                             -- soft delete / arsip
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  INDEX idx_products_active (is_active, deleted_at),
  INDEX idx_products_name (name),
  CONSTRAINT chk_stock CHECK (allow_negative_stock = 1 OR stock_base >= 0)
) ENGINE=InnoDB;

-- Satuan jual per produk. base_qty = jumlah satuan dasar per 1 satuan jual.
-- Harga diisi manual per satuan (bukan hasil perkalian otomatis).
CREATE TABLE product_units (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,                            -- "1/2 kg", "renteng", "slop"
  base_qty DECIMAL(18,3) NOT NULL,
  price BIGINT UNSIGNED NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_product_unit (product_id, name),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT chk_unit_qty CHECK (base_qty > 0)
) ENGINE=InnoDB;

-- Harga bertingkat: min_qty (dalam satuan jual) -> harga per satuan jual
CREATE TABLE product_price_rules (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_unit_id BIGINT UNSIGNED NOT NULL,
  min_qty DECIMAL(18,3) NOT NULL,
  price BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  UNIQUE KEY uq_rule (product_unit_id, min_qty),
  FOREIGN KEY (product_unit_id) REFERENCES product_units(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NULL,
  address TEXT NULL,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE purchases (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  purchased_at DATE NOT NULL,
  total BIGINT UNSIGNED NOT NULL,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_purchases_date (purchased_at)
) ENGINE=InnoDB;

CREATE TABLE purchase_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  qty_base DECIMAL(18,3) NOT NULL,
  line_total BIGINT UNSIGNED NOT NULL,                  -- total harga beli baris
  FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT chk_pi_qty CHECK (qty_base > 0)
) ENGINE=InnoDB;

-- Buku besar stok: setiap perubahan stok WAJIB lewat tabel ini.
CREATE TABLE inventory_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  type ENUM('purchase','sale','sale_void','return','order_reserve','order_release',
            'adjustment','stock_in','stock_out') NOT NULL,
  qty_base DECIMAL(18,3) NOT NULL,                      -- + masuk, - keluar
  unit_cost_base DECIMAL(18,4) NOT NULL DEFAULT 0,
  balance_after DECIMAL(18,3) NOT NULL,
  ref_type VARCHAR(30) NULL,
  ref_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id),
  INDEX idx_mov_product (product_id, created_at),
  INDEX idx_mov_ref (ref_type, ref_id)
) ENGINE=InnoDB;

CREATE TABLE shipping_zones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,                           -- mis. "Sambisari"
  fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
  free_shipping TINYINT(1) NOT NULL DEFAULT 0,
  min_order BIGINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE coupons (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  type ENUM('fixed','percent') NOT NULL,
  value BIGINT UNSIGNED NOT NULL,
  max_discount BIGINT UNSIGNED NULL,
  min_order BIGINT UNSIGNED NOT NULL DEFAULT 0,
  usage_limit INT UNSIGNED NULL,
  per_customer_limit INT UNSIGNED NULL,
  members_only TINYINT(1) NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_code VARCHAR(20) NOT NULL UNIQUE,
  tracking_token_hash CHAR(64) NOT NULL,                -- token pelacakan guest (di-hash)
  customer_id BIGINT UNSIGNED NULL,
  recipient_name VARCHAR(120) NOT NULL,
  recipient_phone VARCHAR(30) NOT NULL,
  address TEXT NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  note TEXT NULL,
  shipping_zone_id INT UNSIGNED NULL,
  shipping_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
  subtotal BIGINT UNSIGNED NOT NULL,
  discount_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  coupon_id BIGINT UNSIGNED NULL,
  total BIGINT UNSIGNED NOT NULL,
  payment_method ENUM('qris','cod') NOT NULL,
  payment_status ENUM('unpaid','pending_verification','paid','rejected','refunded')
    NOT NULL DEFAULT 'unpaid',
  order_status ENUM('awaiting_payment','awaiting_verification','awaiting_processing',
    'preparing','delivering','completed','cancelled') NOT NULL,
  idempotency_key CHAR(36) NOT NULL UNIQUE,             -- cegah checkout ganda
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (shipping_zone_id) REFERENCES shipping_zones(id) ON DELETE SET NULL,
  FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL,
  INDEX idx_orders_status (order_status, payment_status),
  INDEX idx_orders_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  product_unit_id BIGINT UNSIGNED NOT NULL,
  product_name VARCHAR(190) NOT NULL,                   -- snapshot
  unit_name VARCHAR(60) NOT NULL,                       -- snapshot
  qty DECIMAL(18,3) NOT NULL,
  base_qty DECIMAL(18,3) NOT NULL,
  unit_price BIGINT UNSIGNED NOT NULL,                  -- snapshot harga dihitung server
  line_total BIGINT UNSIGNED NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (product_unit_id) REFERENCES product_units(id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  method ENUM('qris','cod') NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  status ENUM('unpaid','pending_verification','paid','rejected','refunded') NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'manual_static_qris', -- adapter gateway kelak
  provider_ref VARCHAR(120) NULL,
  verified_by BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  reject_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE payment_proofs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id BIGINT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE coupon_usages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coupon_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NULL,
  order_id BIGINT UNSIGNED NULL,
  sale_id BIGINT UNSIGNED NULL,
  discount BIGINT UNSIGNED NOT NULL,
  used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (coupon_id) REFERENCES coupons(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Penjualan yang diakui (POS atau pesanan online yang sudah sah).
CREATE TABLE sales (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(30) NOT NULL UNIQUE,
  cashier_id BIGINT UNSIGNED NULL,
  customer_id BIGINT UNSIGNED NULL,
  order_id BIGINT UNSIGNED NULL UNIQUE,                 -- 1 pesanan = maks 1 penjualan
  channel ENUM('pos','online') NOT NULL,
  status ENUM('completed','voided','partially_returned','returned') NOT NULL DEFAULT 'completed',
  subtotal BIGINT UNSIGNED NOT NULL,
  discount_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  total BIGINT UNSIGNED NOT NULL,                       -- = omzet transaksi
  cogs_total BIGINT UNSIGNED NOT NULL,                  -- snapshot HPP
  payment_method ENUM('cash','qris','transfer','cod') NOT NULL,
  paid_amount BIGINT UNSIGNED NOT NULL,
  change_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  idempotency_key CHAR(36) NOT NULL UNIQUE,
  sold_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  voided_at DATETIME NULL,
  void_reason VARCHAR(255) NULL,
  FOREIGN KEY (cashier_id) REFERENCES users(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
  INDEX idx_sales_date (sold_at, status)
) ENGINE=InnoDB;

CREATE TABLE sale_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  product_unit_id BIGINT UNSIGNED NULL,
  product_name VARCHAR(190) NOT NULL,
  unit_name VARCHAR(60) NOT NULL,
  qty DECIMAL(18,3) NOT NULL,
  base_qty DECIMAL(18,3) NOT NULL,
  unit_price BIGINT UNSIGNED NOT NULL,                  -- snapshot harga jual
  discount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  line_total BIGINT UNSIGNED NOT NULL,
  cogs_total BIGINT UNSIGNED NOT NULL,                  -- snapshot HPP baris
  returned_base_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  INDEX idx_si_product (product_id)
) ENGINE=InnoDB;

CREATE TABLE sale_returns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  refund_total BIGINT UNSIGNED NOT NULL,
  cogs_reversed BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (sale_id) REFERENCES sales(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sale_return_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_return_id BIGINT UNSIGNED NOT NULL,
  sale_item_id BIGINT UNSIGNED NOT NULL,
  base_qty DECIMAL(18,3) NOT NULL,
  refund_amount BIGINT UNSIGNED NOT NULL,
  cogs_reversed BIGINT UNSIGNED NOT NULL,
  FOREIGN KEY (sale_return_id) REFERENCES sale_returns(id) ON DELETE CASCADE,
  FOREIGN KEY (sale_item_id) REFERENCES sale_items(id)
) ENGINE=InnoDB;

CREATE TABLE expense_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- Hanya biaya operasional. Pembelian stok TIDAK dicatat di sini.
CREATE TABLE expenses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_category_id INT UNSIGNED NULL,
  amount BIGINT UNSIGNED NOT NULL,
  spent_at DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (expense_category_id) REFERENCES expense_categories(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_exp_date (spent_at)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(40) NOT NULL,                            -- new_order, proof_uploaded, low_stock, ...
  title VARCHAR(190) NOT NULL,
  body TEXT NULL,
  ref_type VARCHAR(30) NULL,
  ref_id BIGINT UNSIGNED NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_unread (read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE store_settings (
  `key` VARCHAR(60) PRIMARY KEY,
  value TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id BIGINT UNSIGNED NULL,
  detail JSON NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_log_entity (entity_type, entity_id),
  INDEX idx_log_date (created_at)
) ENGINE=InnoDB;
