<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;

final class SaleService
{
    use Transactional;

    public function __construct(private PDO $db, private InventoryService $inv, private PricingService $pricing) {}

    /**
     * Transaksi kasir. Harga & HPP dihitung server dan disnapshot.
     * @param array<int,array{product_id:int,unit_id:int,qty:string}> $items
     * @return array<string,mixed>
     */
    public function checkout(int $cashierId, array $items, string $method, int $paid, int $discount, string $key, ?int $customerId = null): array
    {
        if ($items === []) {
            throw new InvalidArgumentException('Keranjang kosong');
        }
        if (!in_array($method, ['cash', 'qris', 'transfer'], true) || $discount < 0) {
            throw new InvalidArgumentException('Metode pembayaran atau diskon tidak valid');
        }
        if ($existing = $this->findByKey($key)) {
            return $existing; // retry request: jangan proses ulang
        }
        try {
            return $this->tx(function () use ($cashierId, $items, $method, $paid, $discount, $key, $customerId): array {
                $lines = array_map(fn($i) => $this->pricing->quote((int)$i['product_id'], (int)$i['unit_id'], (string)$i['qty']), $items);
                $subtotal = array_sum(array_column($lines, 'line_total'));
                if ($discount > $subtotal) {
                    throw new DomainException('Diskon melebihi subtotal');
                }
                $total = $subtotal - $discount;
                if ($method === 'cash' && $paid < $total) {
                    throw new DomainException('Uang pembayaran kurang');
                }
                $paid = $method === 'cash' ? $paid : $total;
                $invoice = 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $this->db->prepare('INSERT INTO sales (invoice_no,cashier_id,customer_id,channel,subtotal,discount_total,total,cogs_total,
                        payment_method,paid_amount,change_amount,idempotency_key) VALUES (?,?,?,?,?,?,?,0,?,?,?,?)')
                    ->execute([$invoice, $cashierId, $customerId, 'pos', $subtotal, $discount, $total, $method, $paid, $paid - $total, $key]);
                $saleId = (int)$this->db->lastInsertId();

                $cogsTotal = 0;
                $allocated = 0;
                $last = count($lines) - 1;
                foreach ($lines as $n => $l) {
                    $share = $n === $last ? $discount - $allocated : intdiv($discount * $l['line_total'], max($subtotal, 1));
                    $allocated += $share;
                    $cogs = $this->inv->deduct($l['product_id'], $l['base_qty'], 'sale', 'sale', $saleId, $cashierId);
                    $cogsTotal += $cogs;
                    $this->db->prepare('INSERT INTO sale_items (sale_id,product_id,product_unit_id,product_name,unit_name,qty,base_qty,
                            unit_price,discount,line_total,cogs_total) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$saleId, $l['product_id'], $l['unit_id'], $l['product_name'], $l['unit_name'], $l['qty'],
                            $l['base_qty'], $l['unit_price'], $share, $l['line_total'] - $share, $cogs]);
                }
                $this->db->prepare('UPDATE sales SET cogs_total=? WHERE id=?')->execute([$cogsTotal, $saleId]);
                return $this->findByKey($key);
            });
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && ($ex = $this->findByKey($key))) {
                return $ex; // dua request bersamaan dengan kunci sama
            }
            throw $e;
        }
    }

    public function void(int $saleId, int $userId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib');
        }
        $this->tx(function () use ($saleId, $userId, $reason): void {
            $s = $this->lockSale($saleId);
            if ($s['status'] !== 'completed') {
                throw new DomainException('Transaksi tidak dapat dibatalkan (sudah dibatalkan/diretur)');
            }
            $items = $this->db->prepare('SELECT product_id, base_qty FROM sale_items WHERE sale_id=?');
            $items->execute([$saleId]);
            foreach ($items->fetchAll() as $i) {
                $this->inv->restore((int)$i['product_id'], $i['base_qty'], 'sale_void', 'sale', $saleId, $userId, $reason);
            }
            $this->db->prepare("UPDATE sales SET status='voided', voided_at=NOW(), void_reason=? WHERE id=?")->execute([$reason, $saleId]);
        });
    }

    /** @param array<int,array{sale_item_id:int,base_qty:string}> $returns */
    public function returnItems(int $saleId, int $userId, string $reason, array $returns): int
    {
        if (trim($reason) === '' || $returns === []) {
            throw new InvalidArgumentException('Alasan dan item retur wajib');
        }
        return $this->tx(function () use ($saleId, $userId, $reason, $returns): int {
            $s = $this->lockSale($saleId);
            if (!in_array($s['status'], ['completed', 'partially_returned'], true)) {
                throw new DomainException('Transaksi tidak dapat diretur');
            }
            $this->db->prepare('INSERT INTO sale_returns (sale_id,created_by,refund_total,cogs_reversed,reason) VALUES (?,?,0,0,?)')
                ->execute([$saleId, $userId, $reason]);
            $retId = (int)$this->db->lastInsertId();
            $refund = 0;
            $cogsRev = 0;
            foreach ($returns as $r) {
                $st = $this->db->prepare('SELECT * FROM sale_items WHERE id=? AND sale_id=? FOR UPDATE');
                $st->execute([$r['sale_item_id'], $saleId]);
                $it = $st->fetch();
                $qty = (string)$r['base_qty'];
                $remaining = $it ? bcsub($it['base_qty'], $it['returned_base_qty'], 3) : '0';
                if (!$it || bccomp($qty, '0', 3) <= 0 || bccomp($qty, $remaining, 3) > 0) {
                    throw new DomainException('Jumlah retur melebihi sisa yang bisa diretur');
                }
                if (bccomp($qty, $remaining, 3) === 0) { // retur terakhir: pakai sisa agar total tepat
                    $sum = $this->db->prepare('SELECT COALESCE(SUM(refund_amount),0) a, COALESCE(SUM(cogs_reversed),0) c FROM sale_return_items WHERE sale_item_id=?');
                    $sum->execute([$it['id']]);
                    $p = $sum->fetch();
                    $ra = (int)$it['line_total'] - (int)$p['a'];
                    $ca = (int)$it['cogs_total'] - (int)$p['c'];
                } else {
                    $ratio = bcdiv($qty, $it['base_qty'], 8);
                    $ra = (int)bcadd(bcmul((string)$it['line_total'], $ratio, 6), '0.5', 0);
                    $ca = (int)bcadd(bcmul((string)$it['cogs_total'], $ratio, 6), '0.5', 0);
                }
                $this->db->prepare('INSERT INTO sale_return_items (sale_return_id,sale_item_id,base_qty,refund_amount,cogs_reversed) VALUES (?,?,?,?,?)')
                    ->execute([$retId, $it['id'], $qty, $ra, $ca]);
                $this->db->prepare('UPDATE sale_items SET returned_base_qty = returned_base_qty + ? WHERE id=?')->execute([$qty, $it['id']]);
                $this->inv->restore((int)$it['product_id'], $qty, 'return', 'sale_return', $retId, $userId, $reason);
                $refund += $ra;
                $cogsRev += $ca;
            }
            $this->db->prepare('UPDATE sale_returns SET refund_total=?, cogs_reversed=? WHERE id=?')->execute([$refund, $cogsRev, $retId]);
            $open = $this->db->prepare('SELECT COUNT(*) FROM sale_items WHERE sale_id=? AND returned_base_qty < base_qty');
            $open->execute([$saleId]);
            $this->db->prepare('UPDATE sales SET status=? WHERE id=?')
                ->execute([(int)$open->fetchColumn() === 0 ? 'returned' : 'partially_returned', $saleId]);
            return $retId;
        });
    }

    /** @return array<string,mixed> */
    public function list(string $from, string $to, int $page = 1, int $perPage = 20): array
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$f || !$t || $f > $t) { throw new InvalidArgumentException('Rentang tanggal tidak valid'); }
        $a = [$f->format('Y-m-d 00:00:00'), $t->modify('+1 day')->format('Y-m-d 00:00:00')];
        $per = max(1, min($perPage, 100));
        $c = $this->db->prepare('SELECT COUNT(*) FROM sales WHERE sold_at>=? AND sold_at<?');
        $c->execute($a);
        $st = $this->db->prepare('SELECT s.id,s.invoice_no,s.sold_at,s.channel,s.status,s.payment_method,s.total,s.cogs_total,u.name cashier
            FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.sold_at>=? AND s.sold_at<? ORDER BY s.id DESC LIMIT ' . $per . ' OFFSET ' . (max(1, $page) - 1) * $per);
        $st->execute($a);
        return ['items' => $st->fetchAll(), 'total' => (int)$c->fetchColumn(), 'page' => max(1, $page), 'per_page' => $per];
    }

    /** Data struk untuk kasir: tanpa HPP. @return array<string,mixed> */
    public function receipt(int $id): array
    {
        $s = $this->db->prepare('SELECT s.id,s.invoice_no,s.sold_at,s.status,s.payment_method,s.subtotal,s.discount_total,s.total,s.paid_amount,s.change_amount,u.name cashier
            FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.id=?');
        $s->execute([$id]);
        $sale = $s->fetch() ?: throw new DomainException('Transaksi tidak ditemukan');
        $sale['items'] = $this->db->query('SELECT product_name,unit_name,qty,unit_price,discount,line_total FROM sale_items WHERE sale_id=' . $id)->fetchAll();
        return $sale;
    }

    /** @return array<string,mixed> */
    public function get(int $id): array
    {
        $s = $this->db->prepare('SELECT s.*,u.name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.id=?');
        $s->execute([$id]);
        $sale = $s->fetch() ?: throw new DomainException('Transaksi tidak ditemukan');
        $sale['items'] = $this->db->query('SELECT * FROM sale_items WHERE sale_id=' . $id)->fetchAll();
        $sale['returns'] = $this->db->query('SELECT * FROM sale_returns WHERE sale_id=' . $id . ' ORDER BY id')->fetchAll();
        return $sale;
    }

    /** @return array<string,mixed> */
    private function lockSale(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM sales WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        return $st->fetch() ?: throw new DomainException('Transaksi tidak ditemukan');
    }

    /** @return array<string,mixed>|null */
    private function findByKey(string $key): ?array
    {
        $st = $this->db->prepare('SELECT id,invoice_no,status,subtotal,discount_total,total,cogs_total,change_amount FROM sales WHERE idempotency_key=?');
        $st->execute([$key]);
        return $st->fetch() ?: null;
    }
}
