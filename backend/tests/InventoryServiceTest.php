<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\InventoryService;

final class InventoryServiceTest extends DbTestCase
{
    public function testWeightedAverageCostAndDeduct(): void
    {
        $svc = new InventoryService($this->db);
        $id = $this->product();
        $svc->recordPurchase(null, 1, '2026-11-01', [['product_id' => $id, 'qty_base' => '100', 'line_total' => 250000]]);
        $svc->recordPurchase(null, 1, '2026-11-02', [['product_id' => $id, 'qty_base' => '100', 'line_total' => 300000]]);
        $this->assertSame('2750.0000', $this->field($id, 'avg_cost_base'));
        $this->assertSame('200.000', $this->field($id, 'stock_base'));
        $cogs = $svc->deduct($id, '40', 'sale', 'sale', 1, 1);
        $this->assertSame(110000, $cogs);
        $this->assertSame('160.000', $this->field($id, 'stock_base'));
        $this->assertSame(3, (int)$this->db->query('SELECT COUNT(*) FROM inventory_movements')->fetchColumn());
    }

    public function testFractionalWeightUnits(): void
    {
        $svc = new InventoryService($this->db);
        $id = $this->product('gram');
        // 50 kg beras = 50000 gram, Rp 600.000 -> Rp12/gram
        $svc->recordPurchase(null, 1, '2026-11-01', [['product_id' => $id, 'qty_base' => '50000', 'line_total' => 600000]]);
        $this->assertSame(6000, $svc->deduct($id, '500', 'sale', 'sale', 1, 1)); // 1/2 kg
        $this->assertSame('49500.000', $this->field($id, 'stock_base'));
    }

    public function testNegativeStockRejectedAndRolledBack(): void
    {
        $svc = new InventoryService($this->db);
        $id = $this->product('pcs', '5');
        $this->expectException(DomainException::class);
        try {
            $svc->deduct($id, '6', 'sale', 'sale', 1, 1);
        } finally {
            $this->assertSame('5.000', $this->field($id, 'stock_base'));
            $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM inventory_movements')->fetchColumn());
        }
    }

    public function testAdjustRequiresReasonAndLogsMovement(): void
    {
        $svc = new InventoryService($this->db);
        $id = $this->product('pcs', '10');
        $svc->adjust($id, '-3', 'Barang rusak', 1);
        $this->assertSame('7.000', $this->field($id, 'stock_base'));
        $this->expectException(InvalidArgumentException::class);
        $svc->adjust($id, '-1', ' ', 1);
    }
}
