<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{FinanceService, InventoryService, NotificationService, OrderService, PricingService, SaleService};

final class OrderServiceTest extends DbTestCase
{
    private OrderService $orders;
    private FinanceService $fin;
    private NotificationService $notif;
    private int $rice; private int $kg;

    protected function setUp(): void
    {
        parent::setUp();
        $inv = new InventoryService($this->db);
        $pricing = new PricingService($this->db);
        $this->notif = new NotificationService($this->db);
        $this->orders = new OrderService($this->db, $inv, $pricing, new SaleService($this->db, $inv, $pricing), $this->notif, 'rahasia-test-1234567890');
        $this->fin = new FinanceService($this->db);
        $this->rice = $this->product('gram');
        $inv->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $this->rice, 'qty_base' => '50000', 'line_total' => 600000]]);
        $this->db->exec("INSERT INTO product_units (product_id,name,base_qty,price) VALUES ({$this->rice},'1 kg',1000,15000)");
        $this->kg = (int)$this->db->lastInsertId();
    }

    private function uuid(string $s): string { return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(md5($s), 4)); }

    private function order(string $key, string $method = 'qris', string $qty = '2', array $over = []): array
    {
        return $this->orders->create($over + ['idempotency_key' => $this->uuid($key), 'payment_method' => $method, 'recipient_name' => 'Budi',
            'recipient_phone' => '0812-3456-7890', 'address' => 'Jl. Sambisari No. 1', 'shipping_zone_id' => 1,
            'items' => [['product_id' => $this->rice, 'unit_id' => $this->kg, 'qty' => $qty, 'price' => 1]]]); // price dari klien diabaikan
    }

    private function revenue(): int { $t = date('Y-m-d'); return $this->fin->summary($t, $t)['revenue']; }

    public function testGuestQrisFlowRecognizesRevenueOnlyAfterApproval(): void
    {
        $o = $this->order('a');
        $this->assertSame(30000, (int)$o['total']);
        $this->assertSame('48000.000', $this->field($this->rice, 'stock_base')); // reservasi
        $this->assertSame(0, $this->revenue());
        $this->orders->uploadProof($o['order_code'], $o['tracking_token'], 'proofs/x.jpg', 'image/jpeg');
        $this->assertSame('pending_verification', $this->orders->track($o['order_code'], $o['tracking_token'])['payment_status']);
        $this->assertSame(0, $this->revenue());
        $this->orders->verifyPayment((int)$o['id'], 1, true);
        $this->assertSame(30000, $this->revenue());
        $t = $this->orders->track($o['order_code'], $o['tracking_token']);
        $this->assertSame(['paid', 'awaiting_processing'], [$t['payment_status'], $t['order_status']]);
        $this->assertSame(24000, (int)$this->db->query('SELECT cogs_total FROM sales')->fetchColumn());
        $this->assertSame(2, $this->notif->unreadCount());
    }

    public function testRejectedProofNeverCountsAndCanBeReuploaded(): void
    {
        $o = $this->order('b');
        $this->orders->uploadProof($o['order_code'], $o['tracking_token'], 'p1.png', 'image/png');
        $this->orders->verifyPayment((int)$o['id'], 1, false, 'Nominal tidak sesuai');
        $this->assertSame(0, $this->revenue());
        $this->orders->uploadProof($o['order_code'], $o['tracking_token'], 'p2.png', 'image/png');
        $this->assertSame(2, (int)$this->db->query('SELECT COUNT(*) FROM payment_proofs')->fetchColumn());
    }

    public function testCodFlowAndInvalidTransition(): void
    {
        $o = $this->order('c', 'cod');
        $this->assertSame('awaiting_processing', $o['order_status']);
        try { $this->orders->advance((int)$o['id'], 1, 'completed'); $this->fail(); } catch (DomainException) {}
        foreach (['preparing', 'delivering'] as $s) { $this->orders->advance((int)$o['id'], 1, $s); }
        $this->assertSame(0, $this->revenue());           // belum selesai = belum diakui
        $this->orders->advance((int)$o['id'], 1, 'completed');
        $this->assertSame(30000, $this->revenue());
        $this->assertSame('paid', $this->orders->track($o['order_code'], $o['tracking_token'])['payment_status']);
    }

    public function testIdempotentCreateAndTrackingSecurity(): void
    {
        $a = $this->order('d');
        $b = $this->order('d');
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame($a['tracking_token'], $b['tracking_token']);
        $this->assertSame('48000.000', $this->field($this->rice, 'stock_base'));
        $this->expectException(DomainException::class);
        $this->orders->track($a['order_code'], 'tokensalah');
    }

    public function testCancelReleasesStockAndCouponAndRefundsPaid(): void
    {
        $this->db->exec("INSERT INTO coupons (code,type,value,usage_limit) VALUES ('HEMAT','fixed',1000,1)");
        $o = $this->order('e', 'qris', '2', ['coupon_code' => 'hemat']);
        $this->assertSame(29000, (int)$o['total']);
        $this->orders->cancel((int)$o['id'], 1, 'Customer batal');
        $this->assertSame('50000.000', $this->field($this->rice, 'stock_base'));
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM coupon_usages')->fetchColumn());
        $p = $this->order('f');
        $this->orders->uploadProof($p['order_code'], $p['tracking_token'], 'x.jpg', 'image/jpeg');
        $this->orders->verifyPayment((int)$p['id'], 1, true);
        $this->orders->cancel((int)$p['id'], 1, 'Stok rusak');
        $this->assertSame('50000.000', $this->field($this->rice, 'stock_base'));
        $this->assertSame(0, $this->revenue());
        $this->assertSame('refunded', $this->orders->track($p['order_code'], $p['tracking_token'])['payment_status']);
    }

    public function testCouponRulesShippingAndValidation(): void
    {
        $this->db->exec("INSERT INTO coupons (code,type,value,max_discount,members_only) VALUES ('MEMBER10','percent',10,2000,1)");
        $this->db->exec("INSERT INTO shipping_zones (name,fee,free_shipping) VALUES ('Luar',5000,0)");
        try { $this->order('g', 'cod', '2', ['coupon_code' => 'MEMBER10']); $this->fail(); } catch (DomainException) {}
        $o = $this->order('h', 'cod', '2', ['coupon_code' => 'MEMBER10', 'customer_id' => $this->customer(), 'shipping_zone_id' => 2]);
        $this->assertSame(33000, (int)$o['total']); // 30000 - min(3000,2000) + 5000
        $this->expectException(InvalidArgumentException::class);
        $this->order('i', 'cod', '2', ['recipient_phone' => 'abc']);
    }

    private function customer(): int
    {
        $this->db->exec("INSERT INTO customers (name) VALUES ('Siti')");
        return (int)$this->db->lastInsertId();
    }

    public function testInsufficientStockCreatesNothingAndLowStockNotifies(): void
    {
        try { $this->order('j', 'cod', '60'); $this->fail(); } catch (DomainException) {}
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        $this->db->exec("UPDATE products SET min_stock_base=49000 WHERE id={$this->rice}");
        $this->order('k', 'cod', '2');
        $this->assertSame(1, (int)$this->db->query("SELECT COUNT(*) FROM notifications WHERE type='low_stock'")->fetchColumn());
    }
}
