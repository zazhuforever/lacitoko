<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{Csv, InventoryService, NotificationService, OrderService, PricingService, SaleService};

final class ExpiryAndCsvTest extends DbTestCase
{
    public function testExpireUnpaidReleasesStockOnlyForStaleUnpaidQris(): void
    {
        $inv = new InventoryService($this->db);
        $pr = new PricingService($this->db);
        $orders = new OrderService($this->db, $inv, $pr, new SaleService($this->db, $inv, $pr), new NotificationService($this->db), 'rahasia-test-1234567890');
        $p = $this->product('gram');
        $inv->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $p, 'qty_base' => '50000', 'line_total' => 600000]]);
        $this->db->exec("INSERT INTO product_units (product_id,name,base_qty,price) VALUES ($p,'1 kg',1000,15000)");
        $u = (int)$this->db->lastInsertId();
        $mk = fn(string $k, string $m) => $orders->create(['idempotency_key' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(md5($k), 4)), 'payment_method' => $m,
            'recipient_name' => 'A', 'recipient_phone' => '081234567890', 'address' => 'Jl. Sambisari 1', 'shipping_zone_id' => 1,
            'items' => [['product_id' => $p, 'unit_id' => $u, 'qty' => '1']]]);
        $stale = $mk('1', 'qris'); $fresh = $mk('2', 'qris'); $cod = $mk('3', 'cod'); $pending = $mk('4', 'qris');
        $orders->uploadProof($pending['order_code'], $pending['tracking_token'], 'x.png', 'image/png');
        $this->db->exec('UPDATE orders SET created_at = NOW() - INTERVAL 30 HOUR WHERE id IN (' . implode(',', [$stale['id'], $cod['id'], $pending['id']]) . ')');
        $this->assertSame(1, $orders->expireUnpaid(24));
        $st = fn($id) => $this->db->query("SELECT order_status FROM orders WHERE id=$id")->fetchColumn();
        $this->assertSame(['cancelled', 'awaiting_payment', 'awaiting_processing', 'awaiting_verification'], [$st($stale['id']), $st($fresh['id']), $st($cod['id']), $st($pending['id'])]);
        $this->assertSame('47000.000', $this->field($p, 'stock_base')); // 4 dipesan, 1 dilepas
    }

    public function testCsvEscapesFormulaInjectionAndHasBom(): void
    {
        $csv = Csv::encode(['Nama', 'Total'], [['=HYPERLINK("http://x")', 1000], ['Beras, "super"', 5]]);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('"Beras, ""super"""', $csv);
    }
}
