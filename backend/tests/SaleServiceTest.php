<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{InventoryService, PricingService, SaleService};

final class SaleServiceTest extends DbTestCase
{
    private SaleService $sales;
    private int $rice; private int $kg; private int $half; private int $ons;

    protected function setUp(): void
    {
        parent::setUp();
        $inv = new InventoryService($this->db);
        $this->sales = new SaleService($this->db, $inv, new PricingService($this->db));
        $this->rice = $this->product('gram');
        $inv->recordPurchase(null, 1, '2026-11-01', [['product_id' => $this->rice, 'qty_base' => '50000', 'line_total' => 600000]]); // Rp12/g
        $u = $this->db->prepare('INSERT INTO product_units (product_id,name,base_qty,price) VALUES (?,?,?,?)');
        foreach ([['1 kg', 1000, 15000], ['1/2 kg', 500, 7500], ['1 ons', 100, 1500]] as $r) {
            $u->execute([$this->rice, ...$r]);
            $ids[] = (int)$this->db->lastInsertId();
        }
        [$this->kg, $this->half, $this->ons] = $ids;
        $this->db->exec("INSERT INTO product_price_rules (product_unit_id,min_qty,price) VALUES ({$this->kg},5,14000)");
    }

    private function item(int $unit, string $qty): array { return ['product_id' => $this->rice, 'unit_id' => $unit, 'qty' => $qty]; }

    public function testUnitConversionAndCostSnapshot(): void
    {
        $s = $this->sales->checkout(1, [$this->item($this->kg, '2'), $this->item($this->half, '1')], 'cash', 40000, 0, 'k-1');
        $this->assertSame(37500, (int)$s['total']);
        $this->assertSame(30000, (int)$s['cogs_total']); // 2500 g x Rp12
        $this->assertSame(2500, (int)$s['change_amount']);
        $this->assertSame('47500.000', $this->field($this->rice, 'stock_base'));
    }

    public function testTierPriceAndFractionalQty(): void
    {
        $this->assertSame(70000, (int)$this->sales->checkout(1, [$this->item($this->kg, '5')], 'qris', 0, 0, 'k-2')['total']);
        $this->assertSame(2250, (int)$this->sales->checkout(1, [$this->item($this->ons, '1.5')], 'cash', 5000, 0, 'k-3')['total']);
    }

    public function testIdempotentCheckoutDeductsOnce(): void
    {
        $a = $this->sales->checkout(1, [$this->item($this->kg, '1')], 'cash', 15000, 0, 'k-4');
        $b = $this->sales->checkout(1, [$this->item($this->kg, '1')], 'cash', 15000, 0, 'k-4');
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame('49000.000', $this->field($this->rice, 'stock_base'));
    }

    public function testInsufficientStockRollsBackEverything(): void
    {
        try {
            $this->sales->checkout(1, [$this->item($this->kg, '60')], 'cash', 999999, 0, 'k-5');
            $this->fail('harus gagal');
        } catch (DomainException) {
        }
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM sales')->fetchColumn());
        $this->assertSame('50000.000', $this->field($this->rice, 'stock_base'));
    }

    public function testDiscountAllocationSumsExactly(): void
    {
        $s = $this->sales->checkout(1, [$this->item($this->kg, '1'), $this->item($this->ons, '1')], 'cash', 20000, 1000, 'k-6');
        $this->assertSame(15500, (int)$s['total']);
        $this->assertSame(1000, (int)$this->db->query('SELECT SUM(discount) FROM sale_items')->fetchColumn());
        $this->assertSame(15500, (int)$this->db->query('SELECT SUM(line_total) FROM sale_items')->fetchColumn());
    }

    public function testPriceChangeDoesNotAlterHistory(): void
    {
        $this->sales->checkout(1, [$this->item($this->kg, '1')], 'cash', 15000, 0, 'k-7');
        $this->db->exec("UPDATE product_units SET price=99999 WHERE id={$this->kg}");
        $this->db->exec('UPDATE products SET avg_cost_base=99 WHERE id=' . $this->rice);
        $row = $this->db->query('SELECT unit_price,cogs_total FROM sale_items')->fetch();
        $this->assertSame([15000, 12000], [(int)$row['unit_price'], (int)$row['cogs_total']]);
    }

    public function testVoidRestoresStockOnlyOnce(): void
    {
        $s = $this->sales->checkout(1, [$this->item($this->kg, '3')], 'cash', 45000, 0, 'k-8');
        $this->sales->void((int)$s['id'], 1, 'Salah input');
        $this->assertSame('50000.000', $this->field($this->rice, 'stock_base'));
        $this->expectException(DomainException::class);
        $this->sales->void((int)$s['id'], 1, 'Dobel');
    }

    public function testPartialThenFullReturn(): void
    {
        $s = $this->sales->checkout(1, [$this->item($this->kg, '2')], 'cash', 30000, 0, 'k-9');
        $itemId = (int)$this->db->query('SELECT id FROM sale_items')->fetchColumn();
        $this->sales->returnItems((int)$s['id'], 1, 'Rusak', [['sale_item_id' => $itemId, 'base_qty' => '1000']]);
        $this->assertSame('partially_returned', $this->db->query('SELECT status FROM sales')->fetchColumn());
        $this->sales->returnItems((int)$s['id'], 1, 'Rusak', [['sale_item_id' => $itemId, 'base_qty' => '1000']]);
        $this->assertSame('returned', $this->db->query('SELECT status FROM sales')->fetchColumn());
        $this->assertSame([30000, 24000], array_map('intval', $this->db->query('SELECT SUM(refund_total),SUM(cogs_reversed) FROM sale_returns')->fetch(PDO::FETCH_NUM)));
        $this->assertSame('50000.000', $this->field($this->rice, 'stock_base'));
        $this->expectException(DomainException::class);
        $this->sales->returnItems((int)$s['id'], 1, 'Lagi', [['sale_item_id' => $itemId, 'base_qty' => '1']]);
    }
}
