<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{FinanceService, InventoryService, PricingService, SaleService};

final class FinanceServiceTest extends DbTestCase
{
    private FinanceService $fin;
    private SaleService $sales;
    private int $rice; private int $kg; private int $half;

    protected function setUp(): void
    {
        parent::setUp();
        $inv = new InventoryService($this->db);
        $this->fin = new FinanceService($this->db);
        $this->sales = new SaleService($this->db, $inv, new PricingService($this->db));
        $this->rice = $this->product('gram');
        $inv->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $this->rice, 'qty_base' => '50000', 'line_total' => 600000]]);
        $u = $this->db->prepare('INSERT INTO product_units (product_id,name,base_qty,price) VALUES (?,?,?,?)');
        $u->execute([$this->rice, '1 kg', 1000, 15000]); $this->kg = (int)$this->db->lastInsertId();
        $u->execute([$this->rice, '1/2 kg', 500, 7500]); $this->half = (int)$this->db->lastInsertId();
    }

    public function testRevenueCogsProfitWithVoidReturnAndExpense(): void
    {
        $it = fn(int $u, string $q) => [['product_id' => $this->rice, 'unit_id' => $u, 'qty' => $q]];
        $this->sales->checkout(1, $it($this->kg, '2'), 'cash', 30000, 0, 'a');            // 30000 / 24000
        $b = $this->sales->checkout(1, $it($this->kg, '1'), 'qris', 0, 0, 'b');           // di-void
        $this->sales->void((int)$b['id'], 1, 'Batal');
        $c = $this->sales->checkout(1, $it($this->half, '1'), 'cash', 7500, 0, 'c');      // 7500 / 6000
        $itemC = (int)$this->db->query('SELECT id FROM sale_items WHERE sale_id=' . (int)$c['id'])->fetchColumn();
        $this->sales->returnItems((int)$c['id'], 1, 'Retur', [['sale_item_id' => $itemC, 'base_qty' => '250']]); // 3750 / 3000
        $this->fin->addExpense(1, 1, 2000, date('Y-m-d'), 'Listrik');

        $today = date('Y-m-d');
        $s = $this->fin->summary($today, $today);
        $this->assertSame(2, $s['transactions']);          // void tidak dihitung
        $this->assertSame(37500, $s['gross_sales']);
        $this->assertSame(33750, $s['revenue']);           // 37500 - 3750
        $this->assertSame(27000, $s['cogs']);              // 30000 - 3000
        $this->assertSame(6750, $s['gross_profit']);
        $this->assertSame(4750, $s['net_profit']);         // pembelian stok Rp600.000 tidak mengurangi laba
        $p = $this->fin->profitByProduct($today, $today)[0];
        $this->assertSame([33750, 27000, 6750], [$p['revenue'], $p['cogs'], $p['profit']]);
        $d = $this->fin->daily($today, $today)[0];
        $this->assertSame(6750, $d['profit']);
        $m = $this->fin->paymentMethods($today, $today);
        $this->assertSame(37500, array_sum(array_column($m, 'total')));
    }

    public function testCostChangeDoesNotRewriteOldProfit(): void
    {
        $this->sales->checkout(1, [['product_id' => $this->rice, 'unit_id' => $this->kg, 'qty' => '1']], 'cash', 15000, 0, 'x');
        (new InventoryService($this->db))->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $this->rice, 'qty_base' => '1000', 'line_total' => 100000]]);
        $today = date('Y-m-d');
        $this->assertSame(3000, $this->fin->summary($today, $today)['gross_profit']); // tetap 15000 - 12000
    }

    public function testPeriodsAndComparisonAndValidation(): void
    {
        $t = new DateTimeImmutable('2026-11-22');
        $this->assertSame(['2026-11-16', '2026-11-22'], FinanceService::period('this_week', $t));
        $this->assertSame(['2026-10-01', '2026-10-31'], FinanceService::period('last_month', $t));
        $this->assertSame(['2026-10-24', '2026-11-22'], FinanceService::period('last_30', $t));
        $this->assertSame(['2026-11-10', '2026-11-16'], $this->fin->compareWithPrevious('2026-11-17', '2026-11-23')['previous_range']);
        $this->expectException(InvalidArgumentException::class);
        $this->fin->summary('2026-11-30', '2026-11-01');
    }

    public function testStockAlerts(): void
    {
        $this->db->exec("UPDATE products SET min_stock_base=60000 WHERE id={$this->rice}");
        $this->assertCount(1, $this->fin->stockAlerts()['low']);
        $this->db->exec("UPDATE products SET stock_base=0 WHERE id={$this->rice}");
        $a = $this->fin->stockAlerts();
        $this->assertCount(0, $a['low']);
        $this->assertCount(1, $a['out']);
    }
}
