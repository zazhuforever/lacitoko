<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;

/** Satu-satunya jalur perubahan stok. Semua dalam satuan dasar; HPP = rata-rata tertimbang berjalan. */
final class InventoryService
{
    use Transactional;

    public function __construct(private PDO $db) {}

    /** @param array<int,array{product_id:int,qty_base:string,line_total:int}> $items */
    public function recordPurchase(?int $supplierId, int $userId, string $date, array $items, ?string $note = null): int
    {
        if ($items === []) {
            throw new InvalidArgumentException('Item pembelian kosong');
        }
        $total = 0;
        foreach ($items as $i) {
            if (bccomp((string)$i['qty_base'], '0', 3) <= 0 || (int)$i['line_total'] < 0) {
                throw new InvalidArgumentException('Jumlah/harga pembelian tidak valid');
            }
            $total += (int)$i['line_total'];
        }
        return $this->tx(function () use ($supplierId, $userId, $date, $items, $note, $total): int {
            $this->db->prepare('INSERT INTO purchases (supplier_id, created_by, purchased_at, total, note) VALUES (?,?,?,?,?)')
                ->execute([$supplierId, $userId, $date, $total, $note]);
            $purchaseId = (int)$this->db->lastInsertId();
            foreach ($items as $i) {
                $qty = bcadd((string)$i['qty_base'], '0', 3);
                $p = $this->lock((int)$i['product_id']);
                $positive = bccomp($p['stock_base'], '0', 3) > 0 ? $p['stock_base'] : '0.000';
                $value = bcadd(bcmul($positive, $p['avg_cost_base'], 4), (string)(int)$i['line_total'], 4);
                $avg = bcdiv($value, bcadd($positive, $qty, 3), 4);
                $newStock = bcadd($p['stock_base'], $qty, 3);
                $this->db->prepare('UPDATE products SET stock_base=?, avg_cost_base=? WHERE id=?')
                    ->execute([$newStock, $avg, $p['id']]);
                $this->db->prepare('INSERT INTO purchase_items (purchase_id, product_id, qty_base, line_total) VALUES (?,?,?,?)')
                    ->execute([$purchaseId, $p['id'], $qty, (int)$i['line_total']]);
                $this->move((int)$p['id'], 'purchase', $qty, bcdiv((string)(int)$i['line_total'], $qty, 4),
                    $newStock, 'purchase', $purchaseId, null, $userId);
            }
            return $purchaseId;
        });
    }

    /** Penyesuaian manual (+/-) dengan alasan wajib. */
    public function adjust(int $productId, string $deltaBase, string $reason, int $userId, string $type = 'adjustment'): void
    {
        if (trim($reason) === '' || bccomp($deltaBase, '0', 3) === 0) {
            throw new InvalidArgumentException('Alasan wajib dan selisih tidak boleh nol');
        }
        $this->tx(function () use ($productId, $deltaBase, $reason, $userId, $type): void {
            $p = $this->lock($productId);
            $new = bcadd($p['stock_base'], $deltaBase, 3);
            if (bccomp($new, '0', 3) < 0 && !(int)$p['allow_negative_stock']) {
                throw new DomainException('Stok tidak boleh minus');
            }
            $this->db->prepare('UPDATE products SET stock_base=? WHERE id=?')->execute([$new, $productId]);
            $this->move($productId, $type, $deltaBase, $p['avg_cost_base'], $new, null, null, $reason, $userId);
        });
    }

    /** Kurangi stok untuk penjualan/reservasi. Mengembalikan HPP total (Rupiah, dibulatkan) sebagai snapshot. */
    public function deduct(int $productId, string $baseQty, string $type, string $refType, int $refId, ?int $userId): int
    {
        if (bccomp($baseQty, '0', 3) <= 0) {
            throw new InvalidArgumentException('Kuantitas harus positif');
        }
        return $this->tx(function () use ($productId, $baseQty, $type, $refType, $refId, $userId): int {
            $p = $this->lock($productId);
            if (!(int)$p['is_active'] || $p['deleted_at'] !== null) {
                throw new DomainException('Produk tidak tersedia');
            }
            $new = bcsub($p['stock_base'], $baseQty, 3);
            if (bccomp($new, '0', 3) < 0 && !(int)$p['allow_negative_stock']) {
                throw new DomainException('Stok tidak cukup untuk ' . $p['name']);
            }
            $this->db->prepare('UPDATE products SET stock_base=? WHERE id=?')->execute([$new, $productId]);
            $this->move($productId, $type, '-' . $baseQty, $p['avg_cost_base'], $new, $refType, $refId, null, $userId);
            // HPP dibulatkan half-up ke Rupiah penuh
            return (int)bcadd(bcmul($baseQty, $p['avg_cost_base'], 4), '0.5', 0);
        });
    }

    /** Kembalikan stok (batal/retur) pada biaya snapshot aslinya; rata-rata produk tidak diubah. */
    public function restore(int $productId, string $baseQty, string $type, string $refType, int $refId, ?int $userId, ?string $reason = null): void
    {
        $this->tx(function () use ($productId, $baseQty, $type, $refType, $refId, $userId, $reason): void {
            $p = $this->lock($productId);
            $new = bcadd($p['stock_base'], $baseQty, 3);
            $this->db->prepare('UPDATE products SET stock_base=? WHERE id=?')->execute([$new, $productId]);
            $this->move($productId, $type, $baseQty, $p['avg_cost_base'], $new, $refType, $refId, $reason, $userId);
        });
    }

    /** @return array<int,array<string,mixed>> */
    public function purchases(int $page = 1, int $perPage = 20): array
    {
        $per = max(1, min($perPage, 100));
        return $this->db->query('SELECT p.id,p.purchased_at,p.total,p.note,s.name supplier,(SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id=p.id) item_count
            FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id ORDER BY p.id DESC LIMIT ' . $per . ' OFFSET ' . (max(1, $page) - 1) * $per)->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function movements(int $productId, int $page = 1, int $perPage = 50): array
    {
        $per = max(1, min($perPage, 200));
        $st = $this->db->prepare('SELECT m.*, u.name user_name FROM inventory_movements m LEFT JOIN users u ON u.id=m.created_by
            WHERE m.product_id=? ORDER BY m.id DESC LIMIT ' . $per . ' OFFSET ' . (max(1, $page) - 1) * $per);
        $st->execute([$productId]);
        return $st->fetchAll();
    }

    /** @return array<string,mixed> */
    private function lock(int $productId): array
    {
        $st = $this->db->prepare('SELECT id,name,stock_base,avg_cost_base,allow_negative_stock,is_active,deleted_at
                                  FROM products WHERE id=? FOR UPDATE');
        $st->execute([$productId]);
        $p = $st->fetch();
        if (!$p) {
            throw new DomainException('Produk tidak ditemukan');
        }
        return $p;
    }

    private function move(int $pid, string $type, string $qty, string $cost, string $balance,
                          ?string $refType, ?int $refId, ?string $reason, ?int $userId): void
    {
        $this->db->prepare('INSERT INTO inventory_movements
            (product_id,type,qty_base,unit_cost_base,balance_after,ref_type,ref_id,reason,created_by)
            VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $type, $qty, $cost, $balance, $refType, $refId, $reason, $userId]);
    }
}
