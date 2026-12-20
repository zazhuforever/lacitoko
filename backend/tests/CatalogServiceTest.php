<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{ActivityLog, CatalogService, InventoryService, PricingService, SaleService};

final class CatalogServiceTest extends DbTestCase
{
    private CatalogService $cat;

    protected function setUp(): void { parent::setUp(); $this->cat = new CatalogService($this->db, new ActivityLog($this->db)); }

    private function shampoo(string $sku = 'SMP-1'): int
    {
        return $this->cat->createProduct(['sku' => $sku, 'name' => 'Sampo Sachet ' . $sku, 'base_unit' => 'pcs', 'min_stock_base' => '10',
            'units' => [['name' => '1 pcs', 'base_qty' => '1', 'price' => 1000], ['name' => '1 renteng', 'base_qty' => '12', 'price' => 10000]]], 1);
    }

    public function testRentengConversionIsAdminConfigurableAndSellable(): void
    {
        $id = $this->shampoo();
        $inv = new InventoryService($this->db);
        $inv->recordPurchase(null, 1, '2026-11-01', [['product_id' => $id, 'qty_base' => '120', 'line_total' => 60000]]); // Rp500/pcs
        $sales = new SaleService($this->db, $inv, new PricingService($this->db));
        $renteng = (int)$this->db->query("SELECT id FROM product_units WHERE name='1 renteng'")->fetchColumn();
        $s = $sales->checkout(1, [['product_id' => $id, 'unit_id' => $renteng, 'qty' => '1']], 'cash', 10000, 0, 'cat-1');
        $this->assertSame([10000, 6000], [(int)$s['total'], (int)$s['cogs_total']]); // harga paket manual, bukan 12 x 1000
        $this->assertSame('108.000', $this->field($id, 'stock_base'));
        $this->cat->upsertUnit($id, ['name' => '1 renteng', 'base_qty' => '10', 'price' => 9000]); // admin ubah isi renteng
        $sales->checkout(1, [['product_id' => $id, 'unit_id' => $renteng, 'qty' => '1']], 'cash', 9000, 0, 'cat-2');
        $this->assertSame('98.000', $this->field($id, 'stock_base'));
    }

    public function testValidationAndUniqueness(): void
    {
        $this->shampoo();
        try { $this->shampoo(); $this->fail(); } catch (DomainException) {}
        try { $this->cat->createProduct(['sku' => 'X', 'name' => 'X', 'base_unit' => 'pcs', 'units' => []]); $this->fail(); } catch (InvalidArgumentException) {}
        try { $this->cat->upsertUnit(1, ['name' => 'u', 'base_qty' => '1', 'price' => 10.5]); $this->fail(); } catch (InvalidArgumentException) {}
        $this->assertSame(1, (int)$this->db->query('SELECT COUNT(*) FROM products')->fetchColumn()); // produk gagal di-rollback
        $this->expectException(InvalidArgumentException::class);
        $this->cat->setAverageCost(1, '500', ' ', 1);
    }

    public function testBulkActionsArchiveKeepsHistoryAndDeleteWithoutHistory(): void
    {
        [$a, $b, $c] = [$this->shampoo('A'), $this->shampoo('B'), $this->shampoo('C')];
        (new InventoryService($this->db))->adjust($a, '5', 'Stok awal', 1);          // A punya riwayat
        $cat = $this->cat->createCategory('Kategori Uji');
        $this->assertSame(3, $this->cat->bulkSetCategory([$a, $b, $c], $cat));
        $this->assertSame(2, $this->cat->bulkSetActive([$b, $c], false));
        $this->assertSame(['deleted' => 2, 'archived' => 1], $this->cat->deleteProducts([$a, $b, $c], 1));
        $this->assertSame(1, (int)$this->db->query('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL')->fetchColumn());
        $this->cat->deleteCategory($cat);
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM products WHERE category_id IS NOT NULL')->fetchColumn());
    }

    public function testListSortingSearchPaginationAndProfit(): void
    {
        $a = $this->shampoo('A'); $b = $this->shampoo('B');
        $this->db->exec("UPDATE products SET avg_cost_base=400 WHERE id=$a");
        $this->db->exec("UPDATE products SET avg_cost_base=900 WHERE id=$b");
        $r = $this->cat->listProducts(['sort' => 'profit', 'dir' => 'desc']);
        $this->assertSame([600, 100], array_map(fn($x) => (int)$x['profit'], $r['items']));
        $this->assertSame(0, $this->cat->listProducts(['q' => '100%_'])['total']); // wildcard LIKE di-escape
        $this->assertSame(1, count($this->cat->listProducts(['per_page' => 1, 'page' => 2])['items']));
        $this->assertSame(2, $this->cat->listProducts(['q' => 'sampo'])['total']);
    }

    public function testDeactivateDefaultUnitPromotesAnotherAndNeverLeavesNone(): void
    {
        $id = $this->shampoo();
        $pcs = (int)$this->db->query("SELECT id FROM product_units WHERE name='1 pcs'")->fetchColumn();
        $this->cat->deactivateUnit($pcs);
        $this->assertSame('1 renteng', $this->db->query("SELECT name FROM product_units WHERE product_id=$id AND is_default=1")->fetchColumn());
        $this->expectException(DomainException::class);
        $this->cat->deactivateUnit((int)$this->db->query("SELECT id FROM product_units WHERE name='1 renteng'")->fetchColumn());
    }

    private function withInv(): CatalogService { return new CatalogService($this->db, new ActivityLog($this->db), new InventoryService($this->db)); }

    public function testSkuIsOptionalAndAutoGeneratedUnique(): void
    {
        $unit = [['name' => 'pcs', 'base_qty' => '1', 'price' => 1000]];
        $a = $this->cat->createProduct(['name' => 'A', 'base_unit' => 'pcs', 'units' => $unit]);
        $b = $this->cat->createProduct(['sku' => '  ', 'name' => 'B', 'base_unit' => 'pcs', 'units' => $unit]);
        $skus = $this->db->query('SELECT sku FROM products ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(2, array_unique($skus));
        $this->assertMatchesRegularExpression('/^LT-[0-9A-F]{6}$/', $skus[0]);
        $this->assertNotSame($a, $b);
    }

    public function testOpeningStockWithCostIsRecordedAsPurchaseSoProfitIsCorrect(): void
    {
        $cat = $this->withInv();
        $id = $cat->createProduct(['name' => 'Mie', 'base_unit' => 'pcs', 'opening_stock_base' => '20', 'cost_per_base' => '2500',
            'units' => [['name' => '1 pcs', 'base_qty' => '1', 'price' => 3000]]], 1);
        $this->assertSame(['20.000', '2500.0000'], [$this->field($id, 'stock_base'), $this->field($id, 'avg_cost_base')]);
        $this->assertSame([50000, 'Stok awal produk baru'], [(int)$this->db->query('SELECT total FROM purchases')->fetchColumn(), $this->db->query('SELECT note FROM purchases')->fetchColumn()]);
        $this->assertSame(1, (int)$this->db->query("SELECT COUNT(*) FROM inventory_movements WHERE type='purchase'")->fetchColumn());
        $inv = new InventoryService($this->db);
        $sale = (new SaleService($this->db, $inv, new PricingService($this->db)))->checkout(1, [['product_id' => $id, 'unit_id' => (int)$this->db->query('SELECT id FROM product_units')->fetchColumn(), 'qty' => '10']], 'cash', 30000, 0, 'op-1');
        $this->assertSame([30000, 25000], [(int)$sale['total'], (int)$sale['cogs_total']]);                 // untung kotor Rp5.000
    }

    public function testOpeningStockWithoutCostIsRejectedAndRolledBack(): void
    {
        try {
            $this->withInv()->createProduct(['name' => 'X', 'base_unit' => 'pcs', 'opening_stock_base' => '5', 'units' => [['name' => 'p', 'base_qty' => '1', 'price' => 1]]], 1);
            $this->fail('harus gagal');
        } catch (InvalidArgumentException) {}
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM products')->fetchColumn());
        $id = $this->withInv()->createProduct(['name' => 'Y', 'base_unit' => 'pcs', 'cost_per_base' => '1200.5', 'units' => [['name' => 'p', 'base_qty' => '1', 'price' => 2000]]], 1);
        $this->assertSame(['0.000', '1200.5000'], [$this->field($id, 'stock_base'), $this->field($id, 'avg_cost_base')]); // hanya modal, tanpa stok
    }

    public function testLookupByBarcodeOrSkuExactActiveOnly(): void
    {
        $id = $this->cat->createProduct(['sku' => 'SKU-1', 'barcode' => '8999999012345', 'name' => 'Teh Botol', 'base_unit' => 'pcs', 'units' => [['name' => 'pcs', 'base_qty' => '1', 'price' => 5000]]]);
        $this->assertSame($id, $this->cat->lookupByCode(' 8999999012345 ')['id']);
        $this->assertSame($id, $this->cat->lookupByCode('SKU-1')['id']);
        $this->assertSame(5000, $this->cat->lookupByCode('SKU-1')['units'][0]['price']);
        foreach (['89999990123', '', 'sku'] as $bad) {
            try { $this->cat->lookupByCode($bad); $this->fail("harus gagal: $bad"); } catch (DomainException $e) { $this->assertStringContainsString('tidak ditemukan', $e->getMessage()); }
        }
        $this->cat->updateProduct($id, ['is_active' => 0]);
        $this->expectException(DomainException::class);
        $this->cat->lookupByCode('8999999012345');
    }
}
