<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;

/** Kategori, produk, satuan, harga bertingkat, supplier. Stok TIDAK diubah di sini (lihat InventoryService). */
final class CatalogService
{
    use Transactional;

    public function __construct(private PDO $db, private ActivityLog $log, private ?InventoryService $inv = null) {}

    public function createCategory(string $name): int
    {
        return $this->unique(function () use ($name): int {
            $this->db->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$this->req($name, 'Nama kategori')]);
            return (int)$this->db->lastInsertId();
        }, 'Nama kategori sudah dipakai');
    }

    public function renameCategory(int $id, string $name): void
    {
        $this->unique(fn() => $this->db->prepare('UPDATE categories SET name=? WHERE id=?')->execute([$this->req($name, 'Nama kategori'), $id]), 'Nama kategori sudah dipakai');
    }

    /** Produk di kategori ini menjadi tanpa kategori (FK SET NULL). */
    public function deleteCategory(int $id): void
    {
        $this->db->prepare('DELETE FROM categories WHERE id=?')->execute([$id]);
    }

    /** @param array<string,mixed> $d @return int product id */
    public function createProduct(array $d, ?int $userId = null): int
    {
        $units = $d['units'] ?? [];
        if (!is_array($units) || $units === []) {
            throw new InvalidArgumentException('Produk membutuhkan minimal satu satuan jual');
        }
        return $this->unique(fn() => $this->tx(function () use ($d, $units, $userId): int {
            $this->db->prepare('INSERT INTO products (category_id,sku,barcode,name,description,image_path,base_unit,min_stock_base) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$d['category_id'] ?? null, $this->skuOrAuto((string)($d['sku'] ?? '')), ($d['barcode'] ?? '') ?: null,
                    $this->req((string)($d['name'] ?? ''), 'Nama produk'), $d['description'] ?? null, $d['image_path'] ?? null,
                    $this->req((string)($d['base_unit'] ?? ''), 'Satuan dasar'), $this->qty($d['min_stock_base'] ?? '0', true)]);
            $id = (int)$this->db->lastInsertId();
            foreach (array_values($units) as $n => $u) {
                $this->upsertUnit($id, $u + ['is_default' => $n === 0]);
            }
            $this->openingStock($id, $d, $userId);
            $this->log->log($userId, 'product.create', 'product', $id);
            return $id;
        }), 'SKU, barcode, atau nama satuan sudah dipakai');
    }

    /**
     * Stok awal dicatat sebagai PEMBELIAN ("Stok awal") agar modal/HPP terisi dan ada jejak di riwayat stok.
     * Bila hanya modal yang diisi (tanpa stok), modal rata-rata diset langsung.
     * @param array<string,mixed> $d
     */
    private function openingStock(int $productId, array $d, ?int $userId): void
    {
        $stock = (string)($d['opening_stock_base'] ?? '0');
        $cost = (string)($d['cost_per_base'] ?? '');
        if ($cost !== '' && !preg_match('/^\d+(\.\d{1,4})?$/', $cost)) {
            throw new InvalidArgumentException('Harga modal tidak valid');
        }
        if (bccomp($this->qty($stock === '' ? '0' : $stock, true), '0', 3) > 0) {
            if ($cost === '') { throw new InvalidArgumentException('Isi harga modal untuk stok awal'); }
            if ($userId === null || $this->inv === null) { throw new InvalidArgumentException('Stok awal membutuhkan pengguna yang login'); }
            $qty = $this->qty($stock, false);
            $this->inv->recordPurchase(null, $userId, date('Y-m-d'), [['product_id' => $productId, 'qty_base' => $qty,
                'line_total' => (int)bcadd(bcmul($qty, $cost, 4), '0.5', 0)]], 'Stok awal produk baru');
        } elseif ($cost !== '') {
            $this->db->prepare('UPDATE products SET avg_cost_base=? WHERE id=?')->execute([$cost, $productId]);
        }
    }

    /** SKU boleh dikosongkan: dibuatkan otomatis dan dijamin unik. */
    private function skuOrAuto(string $sku): string
    {
        $sku = trim($sku);
        if ($sku !== '') { return $sku; }
        $chk = $this->db->prepare('SELECT 1 FROM products WHERE sku=?');
        do {
            $sku = 'LT-' . strtoupper(bin2hex(random_bytes(3)));
            $chk->execute([$sku]);
        } while ($chk->fetchColumn());
        return $sku;
    }

    /** Cari produk aktif berdasarkan kode barcode ATAU SKU (cocok persis) untuk kasir/pemindai. @return array<string,mixed> */
    public function lookupByCode(string $code): array
    {
        $code = trim($code);
        $r = $code === '' ? ['items' => []] : $this->shopProducts(['code' => $code, 'per_page' => 1]);
        if (!$r['items']) { throw new DomainException('Produk dengan kode "' . $code . '" tidak ditemukan'); }
        return $r['items'][0];
    }

    /** @param array<string,mixed> $d hanya kolom non-stok. */
    public function updateProduct(int $id, array $d, ?int $userId = null): void
    {
        $allowed = ['category_id', 'barcode', 'name', 'description', 'image_path', 'min_stock_base', 'is_active', 'allow_negative_stock'];
        $set = array_intersect_key($d, array_flip($allowed));
        if (isset($set['min_stock_base'])) { $set['min_stock_base'] = $this->qty($set['min_stock_base'], true); }
        if (!$set) { return; }
        $this->unique(fn() => $this->db->prepare('UPDATE products SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($set))) . ' WHERE id=? AND deleted_at IS NULL')
            ->execute([...array_values($set), $id]), 'Barcode sudah dipakai');
        $this->log->log($userId, 'product.update', 'product', $id, $set);
    }

    /** Koreksi manual HPP rata-rata per satuan dasar; alasan wajib dan tercatat. */
    public function setAverageCost(int $productId, string $costPerBase, string $reason, int $userId): void
    {
        if (trim($reason) === '' || !preg_match('/^\d+(\.\d{1,4})?$/', $costPerBase)) {
            throw new InvalidArgumentException('Alasan wajib dan biaya harus angka positif');
        }
        $this->db->prepare('UPDATE products SET avg_cost_base=? WHERE id=?')->execute([$costPerBase, $productId]);
        $this->log->log($userId, 'product.set_cost', 'product', $productId, ['cost' => $costPerBase, 'reason' => $reason]);
    }

    /** @param array<string,mixed> $u name, base_qty, price, is_default? */
    public function upsertUnit(int $productId, array $u): int
    {
        $name = $this->req((string)($u['name'] ?? ''), 'Nama satuan');
        $price = $u['price'] ?? null;
        if (!is_int($price) || $price < 0) {
            throw new InvalidArgumentException('Harga satuan harus bilangan bulat Rupiah >= 0');
        }
        $baseQty = $this->qty($u['base_qty'] ?? '', false);
        return $this->tx(function () use ($productId, $name, $baseQty, $price, $u): int {
            $this->db->prepare('INSERT INTO product_units (product_id,name,base_qty,price,is_default,is_active) VALUES (?,?,?,?,0,1)
                ON DUPLICATE KEY UPDATE base_qty=VALUES(base_qty), price=VALUES(price), is_active=1')
                ->execute([$productId, $name, $baseQty, $price]);
            $st = $this->db->prepare('SELECT id FROM product_units WHERE product_id=? AND name=?');
            $st->execute([$productId, $name]);
            $id = (int)$st->fetchColumn();
            if (!empty($u['is_default'])) {
                $this->db->prepare('UPDATE product_units SET is_default=(id=?) WHERE product_id=?')->execute([$id, $productId]);
            }
            return $id;
        });
    }

    /** Satuan yang pernah dipakai transaksi tidak dihapus, hanya dinonaktifkan. */
    public function deactivateUnit(int $unitId): void
    {
        $this->tx(function () use ($unitId): void {
            $pid = (int)$this->db->query('SELECT product_id FROM product_units WHERE id=' . $unitId)->fetchColumn();
            $this->db->prepare('UPDATE product_units SET is_active=0, is_default=0 WHERE id=?')->execute([$unitId]);
            $left = (int)$this->db->query("SELECT COUNT(*) FROM product_units WHERE product_id=$pid AND is_active=1")->fetchColumn();
            if ($left === 0) {
                throw new DomainException('Produk harus memiliki minimal satu satuan aktif');
            }
            $this->db->exec("UPDATE product_units SET is_default=1 WHERE product_id=$pid AND is_active=1 AND NOT EXISTS
                (SELECT 1 FROM (SELECT id FROM product_units WHERE product_id=$pid AND is_default=1) d) ORDER BY id LIMIT 1");
        });
    }

    public function setPriceRule(int $unitId, string $minQty, int $price): void
    {
        $this->qty($minQty, false);
        if ($price < 0) { throw new InvalidArgumentException('Harga tidak valid'); }
        $this->db->prepare('INSERT INTO product_price_rules (product_unit_id,min_qty,price) VALUES (?,?,?) ON DUPLICATE KEY UPDATE price=VALUES(price)')
            ->execute([$unitId, $minQty, $price]);
    }

    public function deletePriceRule(int $unitId, string $minQty): void
    {
        $this->qty($minQty, false);
        $this->db->prepare('DELETE FROM product_price_rules WHERE product_unit_id=? AND min_qty=?')->execute([$unitId, $minQty]);
    }

    /** @param int[] $ids @return array{deleted:int,archived:int} Hapus permanen hanya bila tanpa riwayat. */
    public function deleteProducts(array $ids, int $userId): array
    {
        $out = ['deleted' => 0, 'archived' => 0];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $used = $this->db->prepare('SELECT (SELECT COUNT(*) FROM sale_items WHERE product_id=:a) + (SELECT COUNT(*) FROM order_items WHERE product_id=:b)
                + (SELECT COUNT(*) FROM purchase_items WHERE product_id=:c) + (SELECT COUNT(*) FROM inventory_movements WHERE product_id=:d)');
            $used->execute(['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id]);
            if ((int)$used->fetchColumn() === 0) {
                $out['deleted'] += $this->db->prepare('DELETE FROM products WHERE id=?')->execute([$id]) ? 1 : 0;
            } else {
                $out['archived'] += $this->db->prepare('UPDATE products SET deleted_at=NOW(), is_active=0 WHERE id=? AND deleted_at IS NULL')->execute([$id]) ? 1 : 0;
            }
        }
        $this->log->log($userId, 'product.bulk_delete', 'product', null, ['ids' => $ids] + $out);
        return $out;
    }

    /** @param int[] $ids */
    public function bulkSetActive(array $ids, bool $active): int
    {
        return $this->bulk($ids, 'is_active=?', [(int)$active]);
    }

    /** @param int[] $ids */
    public function bulkSetCategory(array $ids, ?int $categoryId): int
    {
        return $this->bulk($ids, 'category_id=?', [$categoryId]);
    }

    /**
     * @param array{q?:string,category_id?:int,active?:bool,sort?:string,dir?:string,page?:int,per_page?:int} $f
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int}
     */
    public function listProducts(array $f = []): array
    {
        $where = ['p.deleted_at IS NULL'];
        $args = [];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
            array_push($args, $like, $like, $like);
        }
        if (!empty($f['category_id'])) { $where[] = 'p.category_id=?'; $args[] = (int)$f['category_id']; }
        if (isset($f['active'])) { $where[] = 'p.is_active=?'; $args[] = (int)$f['active']; }
        $sort = ['name' => 'p.name', 'price' => 'price', 'stock' => 'p.stock_base', 'profit' => 'profit'][$f['sort'] ?? 'name'] ?? 'p.name';
        $dir = strtolower($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $per = max(1, min((int)($f['per_page'] ?? 20), 100));
        $page = max(1, (int)($f['page'] ?? 1));
        $from = 'FROM products p LEFT JOIN categories c ON c.id=p.category_id
                 LEFT JOIN product_units u ON u.product_id=p.id AND u.is_default=1 AND u.is_active=1 WHERE ' . implode(' AND ', $where);
        $t = $this->db->prepare("SELECT COUNT(*) $from");
        $t->execute($args);
        $st = $this->db->prepare("SELECT p.id,p.sku,p.barcode,p.name,p.image_path,p.base_unit,p.stock_base,p.min_stock_base,p.avg_cost_base,p.is_active,
            c.name category_name,u.id unit_id,u.name unit_name,u.price, u.price-ROUND(u.base_qty*p.avg_cost_base) profit
            $from ORDER BY $sort $dir, p.id LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($args);
        return ['items' => $st->fetchAll(), 'total' => (int)$t->fetchColumn(), 'page' => $page, 'per_page' => $per];
    }

    /** Katalog publik: tidak mengandung modal, laba, atau jumlah stok persis. @param array<string,mixed> $f @return array<string,mixed> */
    public function shopProducts(array $f = []): array
    {
        $where = ['p.is_active=1', 'p.deleted_at IS NULL'];
        $args = [];
        if (($f['q'] ?? '') !== '') { $like = '%' . addcslashes((string)$f['q'], '%_\\') . '%'; $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)'; array_push($args, $like, $like, $like); }
        if (($f['code'] ?? '') !== '') { $where[] = '(p.barcode = ? OR p.sku = ?)'; array_push($args, (string)$f['code'], (string)$f['code']); }
        if (!empty($f['category_id'])) { $where[] = 'p.category_id=?'; $args[] = (int)$f['category_id']; }
        $per = max(1, min((int)($f['per_page'] ?? 20), 60));
        $page = max(1, (int)($f['page'] ?? 1));
        $w = implode(' AND ', $where);
        $t = $this->db->prepare("SELECT COUNT(*) FROM products p WHERE $w");
        $t->execute($args);
        $st = $this->db->prepare("SELECT p.id,p.name,p.description,p.image_path,p.stock_base,c.name category_name FROM products p
            LEFT JOIN categories c ON c.id=p.category_id WHERE $w ORDER BY p.name LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($args);
        $rows = $st->fetchAll();
        $units = [];
        if ($rows) {
            $ids = array_column($rows, 'id');
            $u = $this->db->prepare('SELECT id,product_id,name,base_qty,price,is_default FROM product_units WHERE is_active=1 AND product_id IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY is_default DESC,id');
            $u->execute($ids);
            foreach ($u->fetchAll() as $x) { $units[$x['product_id']][] = $x; }
        }
        $items = [];
        foreach ($rows as $r) {
            $us = array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'price' => (int)$x['price'],
                'available' => bccomp($r['stock_base'], $x['base_qty'], 3) >= 0], $units[$r['id']] ?? []);
            $items[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'description' => $r['description'], 'image_path' => $r['image_path'], 'category_name' => $r['category_name'],
                'in_stock' => (bool)array_filter($us, fn($x) => $x['available']), 'units' => $us];
        }
        return ['items' => $items, 'total' => (int)$t->fetchColumn(), 'page' => $page, 'per_page' => $per];
    }

    /** Detail produk untuk form admin: semua satuan (termasuk nonaktif) beserta aturan harga bertingkat. @return array<string,mixed> */
    public function getProduct(int $id): array
    {
        $st = $this->db->prepare('SELECT p.*, c.name category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.deleted_at IS NULL');
        $st->execute([$id]);
        $p = $st->fetch() ?: throw new DomainException('Produk tidak ditemukan');
        $u = $this->db->prepare('SELECT * FROM product_units WHERE product_id=? ORDER BY is_default DESC,id');
        $u->execute([$id]);
        $units = $u->fetchAll();
        $rules = [];
        if ($units) {
            $ids = array_column($units, 'id');
            $r = $this->db->prepare('SELECT product_unit_id,min_qty,price FROM product_price_rules WHERE product_unit_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY min_qty');
            $r->execute($ids);
            foreach ($r->fetchAll() as $x) { $rules[$x['product_unit_id']][] = ['min_qty' => $x['min_qty'], 'price' => (int)$x['price']]; }
        }
        $p['units'] = array_map(fn($x) => $x + ['rules' => $rules[$x['id']] ?? []], $units);
        return $p;
    }

    /** @return array<int,array<string,mixed>> */
    public function listCategories(): array
    {
        return $this->db->query('SELECT c.id,c.name,c.sort_order,(SELECT COUNT(*) FROM products p WHERE p.category_id=c.id AND p.deleted_at IS NULL) product_count
            FROM categories c ORDER BY c.sort_order,c.name')->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function listSuppliers(): array
    {
        return $this->db->query('SELECT id,name,phone,address FROM suppliers WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
    }

    public function createSupplier(string $name, ?string $phone = null, ?string $address = null): int
    {
        $this->db->prepare('INSERT INTO suppliers (name,phone,address) VALUES (?,?,?)')->execute([$this->req($name, 'Nama supplier'), $phone, $address]);
        return (int)$this->db->lastInsertId();
    }

    public function archiveSupplier(int $id): void
    {
        $this->db->prepare('UPDATE suppliers SET deleted_at=NOW() WHERE id=?')->execute([$id]);
    }

    /** @param int[] $ids @param array<int,mixed> $args */
    private function bulk(array $ids, string $set, array $args): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) { return 0; }
        $st = $this->db->prepare("UPDATE products SET $set WHERE deleted_at IS NULL AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute([...$args, ...$ids]);
        return $st->rowCount();
    }

    private function req(string $v, string $label): string
    {
        $v = trim($v);
        if ($v === '') { throw new InvalidArgumentException("$label wajib diisi"); }
        return $v;
    }

    private function qty(mixed $v, bool $allowZero): string
    {
        $v = (string)$v;
        if (!preg_match('/^\d+(\.\d{1,3})?$/', $v) || (!$allowZero && bccomp($v, '0', 3) <= 0)) {
            throw new InvalidArgumentException('Kuantitas tidak valid');
        }
        return bcadd($v, '0', 3);
    }

    private function unique(callable $fn, string $msg): mixed
    {
        try {
            return $fn();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { throw new DomainException($msg); }
            throw $e;
        }
    }
}
