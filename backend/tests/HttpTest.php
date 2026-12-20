<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{AuthService, InventoryService};

/** Menguji lapisan HTTP lewat server PHP sungguhan + curl (cookie session, CSRF, RBAC). */
final class HttpTest extends DbTestCase
{
    private static $proc;
    private const BASE = 'http://127.0.0.1:8765';
    /** @var array<string,string> */
    private array $csrf = [];

    public static function setUpBeforeClass(): void
    {
        if (!getenv('LACI_DEV_AUTOLOAD') && !is_file(__DIR__ . '/../vendor/autoload.php')) { self::markTestSkipped('Slim belum terpasang'); }
        $spec = [0 => ['pipe', 'r'], 1 => ['file', '/tmp/http-test.log', 'a'], 2 => ['file', '/tmp/http-test.log', 'a']];
        self::$proc = proc_open(['php', '-S', '127.0.0.1:8765', '-t', 'public', 'public/index.php'], $spec, $p, dirname(__DIR__), getenv());
        for ($i = 0; $i < 50; $i++) {
            if (@file_get_contents(self::BASE . '/api/health')) { return; }
            usleep(100000);
        }
        self::fail('server uji tidak start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$proc) { proc_terminate(self::$proc); }
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function call(string $m, string $path, ?array $body = null, string $who = 'a', bool $withCsrf = true): array
    {
        $jar = "/tmp/jar-$who.txt";
        if ($withCsrf && !isset($this->csrf[$who])) {
            [, $j] = $this->call('GET', '/api/csrf', null, $who, false);
            $this->csrf[$who] = $j['data']['csrf'];
        }
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
            CURLOPT_HTTPHEADER => array_filter(['Content-Type: application/json', $withCsrf ? 'X-CSRF-Token: ' . $this->csrf[$who] : null])]);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, json_decode((string)$raw, true) ?? []];
    }

    private function login(string $who, string $email, string $pw = 'rahasia123'): void
    {
        [$c, $j] = $this->call('POST', '/api/auth/login', ['email' => $email, 'password' => $pw], $who);
        $this->assertSame(200, $c, json_encode($j));
        $this->csrf[$who] = $j['data']['csrf'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob('/tmp/jar-*.txt') ?: [] as $f) { unlink($f); }
        $a = new AuthService($this->db);
        $a->createUser('owner', 'Owner', 'owner@toko.id', 'rahasia123');
        $a->createUser('cashier', 'Kasir', 'kasir@toko.id', 'rahasia123');
    }

    public function testGuardsCsrfAuthAndPermissions(): void
    {
        $this->assertSame(200, $this->call('GET', '/api/health', null, 'x', false)[0]);
        $this->assertSame(401, $this->call('GET', '/api/products', null, 'x', false)[0]);
        $this->assertSame(403, $this->call('POST', '/api/auth/login', ['email' => 'a', 'password' => 'b'], 'x', false)[0]); // tanpa CSRF
        $this->assertSame(404, $this->call('GET', '/api/tidak-ada', null, 'x', false)[0]);
        $this->login('k', 'kasir@toko.id');
        $this->assertSame(200, $this->call('GET', '/api/products', null, 'k')[0]);
        $this->assertSame(403, $this->call('POST', '/api/products', ['sku' => 'X'], 'k')[0]);
        $this->assertSame(403, $this->call('GET', '/api/dashboard?period=today', null, 'k')[0]);
        $this->assertSame(403, $this->call('POST', '/api/sales/1/void', ['reason' => 'x'], 'k')[0]);
        $this->assertSame(200, $this->call('POST', '/api/auth/logout', [], 'k')[0]);
        $this->assertSame(401, $this->call('GET', '/api/me', null, 'k')[0]);
    }

    public function testLoginLockoutReturns429(): void
    {
        for ($i = 0; $i < 5; $i++) { $this->assertSame(409, $this->call('POST', '/api/auth/login', ['email' => 'kasir@toko.id', 'password' => 'salah'], 'z')[0]); }
        $this->assertSame(429, $this->call('POST', '/api/auth/login', ['email' => 'kasir@toko.id', 'password' => 'rahasia123'], 'z')[0]);
    }

    public function testFullCashierFlowOverHttp(): void
    {
        $this->login('o', 'owner@toko.id');
        $this->login('k', 'kasir@toko.id');
        [$c, $j] = $this->call('POST', '/api/products', ['sku' => 'BRS', 'name' => 'Beras', 'base_unit' => 'gram', 'min_stock_base' => '1000',
            'units' => [['name' => '1 kg', 'base_qty' => '1000', 'price' => 15000], ['name' => '1 ons', 'base_qty' => '100', 'price' => 1500]]], 'o');
        $this->assertSame(201, $c);
        $pid = $j['data']['id'];
        $this->db->exec("UPDATE products SET avg_cost_base=12 WHERE id=$pid");
        $this->assertArrayNotHasKey('avg_cost_base', $this->call('GET', '/api/products', null, 'k')[1]['data']['items'][0]);   // kasir tak melihat modal
        $this->assertArrayNotHasKey('profit', $this->call('GET', '/api/products', null, 'k')[1]['data']['items'][0]);
        $this->assertArrayHasKey('avg_cost_base', $this->call('GET', '/api/products', null, 'o')[1]['data']['items'][0]);
        $d = $this->call('GET', "/api/products/$pid", null, 'o')[1]['data'];
        $this->assertSame([2, 1], [count($d['units']), (int)$d['units'][0]['is_default']]);
        $this->assertArrayNotHasKey('avg_cost_base', $this->call('GET', "/api/products/$pid", null, 'k')[1]['data']);
        $this->assertSame(422, $this->call('POST', '/api/products', ['sku' => 'Z'], 'o')[0]);
        $this->assertSame(409, $this->call('POST', '/api/products', ['sku' => 'BRS', 'name' => 'Dup', 'base_unit' => 'g', 'units' => [['name' => 'a', 'base_qty' => '1', 'price' => 1]]], 'o')[0]);
        (new InventoryService($this->db))->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $pid, 'qty_base' => '50000', 'line_total' => 600000]]);
        $unit = (int)$this->db->query("SELECT id FROM product_units WHERE name='1 kg'")->fetchColumn();
        $sale = ['idempotency_key' => '11111111-2222-3333-4444-555555555555', 'payment_method' => 'cash', 'paid_amount' => 40000,
            'items' => [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '2', 'price' => 1]]];
        [$c, $s1] = $this->call('POST', '/api/sales', $sale, 'k');
        $this->assertSame([201, 30000, 24000], [$c, $s1['data']['total'], $s1['data']['cogs_total']]);   // price klien diabaikan
        $this->assertSame($s1['data']['id'], $this->call('POST', '/api/sales', $sale, 'k')[1]['data']['id']); // idempotent
        $this->assertSame('48000.000', $this->field($pid, 'stock_base'));
        [$c, $rc] = $this->call('GET', "/api/sales/{$s1['data']['id']}/receipt", null, 'k');
        $this->assertSame([200, 30000], [$c, $rc['data']['total']]);
        $this->assertSame([], array_intersect(['cogs_total'], array_keys($rc['data']['items'][0] + $rc['data'])));   // struk tanpa HPP
        $this->assertSame(403, $this->call('POST', '/api/sales', ['discount' => 500, 'idempotency_key' => '11111111-2222-3333-4444-555555555556'] + $sale, 'k')[0]);
        $this->assertSame(422, $this->call('POST', '/api/sales', ['idempotency_key' => 'bad'] + $sale, 'k')[0]);
        [$c, $d] = $this->call('GET', '/api/dashboard?period=today', null, 'o');
        $this->assertSame([200, 30000, 6000, 1], [$c, $d['data']['current']['revenue'], $d['data']['current']['gross_profit'], $d['data']['top_selling'][0]['transactions']]);
        $this->assertSame(201, $this->call('POST', '/api/expenses', ['amount' => 1000, 'date' => date('Y-m-d'), 'note' => 'Plastik'], 'o')[0]);
        $this->assertSame(5000, $this->call('GET', '/api/reports/summary?period=today', null, 'o')[1]['data']['net_profit']);
        $this->assertSame(200, $this->call('POST', "/api/sales/{$s1['data']['id']}/void", ['reason' => 'Salah'], 'o')[0]);
        $this->assertSame('50000.000', $this->field($pid, 'stock_base'));
        $this->assertSame(422, $this->call('GET', '/api/reports/summary?from=2026-12-01&to=2026-11-01', null, 'o')[0]);
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function upload(string $path, string $bytes, string $who, string $name = 'bukti.png', array $headers = []): array
    {
        $tmp = tempnam('/tmp', 'up'); file_put_contents($tmp, $bytes);
        $jar = "/tmp/jar-$who.txt";
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
            CURLOPT_POSTFIELDS => ['file' => new CURLFile($tmp, 'image/png', $name)], CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $this->csrf[$who], ...$headers]]);
        $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); unlink($tmp);
        return [$code, json_decode((string)$raw, true) ?? []];
    }

    public function testOnlineShopQrisFlowStockAndUploads(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->login('o', 'owner@toko.id');
        $this->login('k', 'kasir@toko.id');
        [, $j] = $this->call('POST', '/api/products', ['sku' => 'BRS', 'name' => 'Beras', 'base_unit' => 'gram',
            'units' => [['name' => '1 kg', 'base_qty' => '1000', 'price' => 15000]]], 'o');
        $pid = $j['data']['id'];
        // stok & pembelian lewat API (kasir tidak berhak)
        $buy = ['supplier_id' => null, 'date' => date('Y-m-d'), 'items' => [['product_id' => $pid, 'qty_base' => '50000', 'line_total' => 600000]]];
        $this->assertSame(403, $this->call('POST', '/api/purchases', $buy, 'k')[0]);
        $this->assertSame(201, $this->call('POST', '/api/purchases', $buy, 'o')[0]);
        $this->assertSame(403, $this->call('POST', '/api/stock/adjust', ['product_id' => $pid, 'delta' => '-1', 'reason' => 'x'], 'k')[0]);
        $this->assertSame(200, $this->call('POST', '/api/stock/adjust', ['product_id' => $pid, 'delta' => '-1000', 'reason' => 'Rusak'], 'o')[0]);
        $this->assertSame(2, count($this->call('GET', "/api/stock/movements?product_id=$pid", null, 'o')[1]['data']));
        // katalog publik tidak membocorkan modal/laba
        [$c, $shop] = $this->call('GET', '/api/shop/products', null, 'g');
        $item = $shop['data']['items'][0];
        $this->assertTrue($item['in_stock']);
        $this->assertSame([], array_intersect(['avg_cost_base', 'profit', 'stock_base'], array_keys($item)));
        $unit = $item['units'][0]['id'];
        $order = ['idempotency_key' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'payment_method' => 'qris', 'recipient_name' => 'Budi',
            'recipient_phone' => '081234567890', 'address' => 'Jl. Sambisari 1', 'shipping_zone_id' => 1,
            'items' => [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '2', 'price' => 1]], 'total' => 1];
        $this->assertSame(422, $this->call('POST', '/api/shop/orders', ['recipient_name' => ''] + $order, 'g')[0]);
        [$c, $o] = $this->call('POST', '/api/shop/orders', $order, 'g');
        $this->assertSame([201, 30000], [$c, $o['data']['total']]);                       // total dari server
        $tok = ['X-Tracking-Token: ' . $o['data']['tracking_token']];
        $code = $o['data']['order_code'];
        $this->assertSame(422, $this->upload("/api/shop/orders/$code/proof", 'ini bukan gambar', 'g', 'x.png', $tok)[0]);
        $this->assertSame(404, $this->upload("/api/shop/orders/$code/proof", $png, 'g', 'x.png', ['X-Tracking-Token: salah'])[0]);
        $this->assertSame(200, $this->upload("/api/shop/orders/$code/proof", $png, 'g', 'x.png', $tok)[0]);
        $ch = curl_init(self::BASE . "/api/shop/orders/$code"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $tok]);
        $t = json_decode((string)curl_exec($ch), true); curl_close($ch);
        $this->assertSame('pending_verification', $t['data']['payment_status']);
        // admin
        $this->assertSame(401, $this->call('GET', '/api/proofs/1', null, 'g')[0]);
        [, $list] = $this->call('GET', '/api/orders?payment_status=pending_verification', null, 'k');
        $id = $list['data']['items'][0]['id'];
        $this->assertSame(403, $this->call('POST', "/api/orders/$id/verify", ['approve' => true], 'k')[0]);   // kasir tak boleh verifikasi
        $this->assertGreaterThanOrEqual(2, $this->call('GET', '/api/notifications/unread-count', null, 'o')[1]['data']['unread']);
        $ch = curl_init(self::BASE . '/api/proofs/1'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '/tmp/jar-o.txt']);
        $body = curl_exec($ch); $ct = curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
        $this->assertSame(['image/png', $png], [$ct, $body]);
        $this->assertSame(200, $this->call('POST', "/api/orders/$id/verify", ['approve' => true], 'o')[0]);
        $this->assertSame(30000, $this->call('GET', '/api/reports/summary?period=today', null, 'o')[1]['data']['revenue']);
        $this->assertSame(200, $this->call('POST', "/api/orders/$id/cancel", ['reason' => 'Test'], 'o')[0]);
        $this->assertSame('49000.000', $this->field($pid, 'stock_base'));
        $this->assertSame(0, $this->call('GET', '/api/reports/summary?period=today', null, 'o')[1]['data']['revenue']);
        $this->assertSame(200, $this->call('PUT', '/api/settings', ['store_name' => 'Toko Uji'], 'o')[0]);
        $this->assertSame(422, $this->call('PUT', '/api/settings', ['evil' => 'x'], 'o')[0]);
        $this->assertSame('Toko Uji', $this->call('GET', '/api/shop/settings', null, 'g')[1]['data']['settings']['store_name']);
    }

    private function raw(string $path, string $who): array
    {
        $ch = curl_init(self::BASE . $path); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "/tmp/jar-$who.txt"]);
        $b = curl_exec($ch); $r = [curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_getinfo($ch, CURLINFO_CONTENT_TYPE), (string)$b]; curl_close($ch);
        return $r;
    }

    public function testCustomerAccountMemberCouponCancelUsersAndExport(): void
    {
        $this->login('o', 'owner@toko.id');
        $this->login('k', 'kasir@toko.id');
        [, $j] = $this->call('POST', '/api/products', ['sku' => '=CMD', 'name' => '=Beras', 'base_unit' => 'gram', 'units' => [['name' => '1 kg', 'base_qty' => '1000', 'price' => 15000]]], 'o');
        $pid = $j['data']['id'];
        (new InventoryService($this->db))->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $pid, 'qty_base' => '50000', 'line_total' => 600000]]);
        $unit = (int)$this->db->query('SELECT id FROM product_units')->fetchColumn();
        $this->assertSame(201, $this->call('POST', '/api/coupons', ['code' => 'member10', 'type' => 'percent', 'value' => 10, 'max_discount' => 2000, 'members_only' => true], 'o')[0]);
        $this->assertSame(409, $this->call('POST', '/api/coupons', ['code' => 'MEMBER10', 'type' => 'fixed', 'value' => 1], 'o')[0]);
        $this->assertSame(403, $this->call('POST', '/api/coupons', ['code' => 'ABC', 'type' => 'fixed', 'value' => 1], 'k')[0]);
        // customer
        $reg = ['name' => 'Siti', 'email' => 'siti@mail.id', 'phone' => '081234567890', 'password' => 'rahasia123'];
        $this->assertSame(201, $this->call('POST', '/api/shop/auth/register', $reg, 'c')[0]);
        $this->assertSame(409, $this->call('POST', '/api/shop/auth/register', $reg, 'c')[0]);
        $this->assertSame(401, $this->call('GET', '/api/shop/me', null, 'c')[0]);
        $this->assertSame(409, $this->call('POST', '/api/shop/auth/login', ['email' => 'siti@mail.id', 'password' => 'salah'], 'c')[0]);
        [$c, $l] = $this->call('POST', '/api/shop/auth/login', ['email' => 'siti@mail.id', 'password' => 'rahasia123'], 'c');
        $this->assertSame(200, $c); $this->csrf['c'] = $l['data']['csrf'];
        $this->assertSame('Siti', $this->call('GET', '/api/shop/me', null, 'c')[1]['data']['name']);
        $this->assertSame(401, $this->call('GET', '/api/users', null, 'c')[0]);                          // customer bukan staf
        $this->assertSame(201, $this->call('POST', '/api/shop/addresses', ['recipient_name' => 'Siti', 'phone' => '081234567890', 'address' => 'Jl. Sambisari 9', 'latitude' => -7.75, 'longitude' => 110.4, 'is_default' => true], 'c')[0]);
        $this->assertSame(1, count($this->call('GET', '/api/shop/addresses', null, 'c')[1]['data']));
        $this->assertSame(0, count($this->call('GET', '/api/shop/coupons', null, 'g')[1]['data']));      // member-only tak tampil untuk guest
        $this->assertSame(1, count($this->call('GET', '/api/shop/coupons', null, 'c')[1]['data']));
        $order = ['payment_method' => 'qris', 'recipient_name' => 'Siti', 'recipient_phone' => '081234567890', 'address' => 'Jl. Sambisari 9', 'shipping_zone_id' => 1,
            'coupon_code' => 'member10', 'items' => [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '2']]];
        $this->assertSame(409, $this->call('POST', '/api/shop/orders', ['idempotency_key' => '00000000-0000-0000-0000-000000000001'] + $order, 'g')[0]); // guest ditolak
        [$c, $o] = $this->call('POST', '/api/shop/orders', ['idempotency_key' => '00000000-0000-0000-0000-000000000002'] + $order, 'c');
        $this->assertSame([201, 28000], [$c, $o['data']['total']]);
        $mine = $this->call('GET', '/api/shop/my-orders', null, 'c')[1]['data'];
        $this->assertSame($o['data']['order_code'], $mine[0]['order_code']);
        $this->assertSame('48000.000', $this->field($pid, 'stock_base'));
        $ch = curl_init(self::BASE . '/api/shop/orders/' . $o['data']['order_code'] . '/cancel'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_COOKIEFILE => '/tmp/jar-c.txt', CURLOPT_POSTFIELDS => '{}', CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $this->csrf['c'], 'X-Tracking-Token: ' . $o['data']['tracking_token']]]);
        curl_exec($ch); $this->assertSame(200, curl_getinfo($ch, CURLINFO_HTTP_CODE)); curl_close($ch);
        $this->assertSame('50000.000', $this->field($pid, 'stock_base'));
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM coupon_usages')->fetchColumn());
        // user management & riwayat & ekspor
        $this->assertSame(403, $this->call('GET', '/api/users', null, 'k')[0]);
        $this->assertSame(3, count($this->call('GET', '/api/users', null, 'o')[1]['data']));
        [$c, $nu] = $this->call('POST', '/api/users', ['role' => 'admin', 'name' => 'Adi', 'email' => 'adi@toko.id', 'password' => 'rahasia123'], 'o');
        $this->assertSame(201, $c);
        $this->assertSame(200, $this->call('PATCH', '/api/users/' . $nu['data']['id'], ['is_active' => false], 'o')[0]);
        $this->db->exec('UPDATE users SET is_active=0 WHERE id=1');
        $ownerId = (int)$this->db->query("SELECT id FROM users WHERE email='owner@toko.id'")->fetchColumn();
        $this->assertSame(409, $this->call('PATCH', "/api/users/$ownerId", ['role' => 'cashier'], 'o')[0]);      // owner aktif terakhir
        $this->call('POST', '/api/sales', ['idempotency_key' => '00000000-0000-0000-0000-000000000009', 'payment_method' => 'cash', 'paid_amount' => 15000, 'items' => [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '1']]], 'k');
        $sales = $this->call('GET', '/api/sales', null, 'o')[1]['data'];
        $this->assertSame(1, $sales['total']);
        $this->assertSame(1, count($this->call('GET', '/api/sales/' . $sales['items'][0]['id'], null, 'o')[1]['data']['items']));
        $this->assertGreaterThan(0, count($this->call('GET', '/api/activity', null, 'o')[1]['data']));
        [$c, $ct, $csv] = $this->raw('/api/reports/export/products?period=today', 'o');
        $this->assertSame(200, $c);
        $this->assertStringStartsWith('text/csv', $ct);
        $this->assertStringContainsString("'=Beras", $csv);
        $this->assertSame(403, $this->raw('/api/reports/export/sales?period=today', 'k')[0]);
        $this->assertSame(422, $this->raw('/api/reports/export/hacker?period=today', 'o')[0]);
    }

    public function testExpensesZonesAndPermissions(): void
    {
        $this->login('o', 'owner@toko.id');
        $this->login('k', 'kasir@toko.id');
        $today = date('Y-m-d');
        $cats = $this->call('GET', '/api/expense-categories', null, 'o')[1]['data'];
        $this->assertGreaterThanOrEqual(5, count($cats));                                    // hasil seeder
        $this->assertSame(201, $this->call('POST', '/api/expenses', ['category_id' => $cats[0]['id'], 'amount' => 25000, 'date' => $today, 'note' => 'Listrik'], 'o')[0]);
        $this->assertSame(422, $this->call('POST', '/api/expenses', ['amount' => 0, 'date' => $today], 'o')[0]);
        $list = $this->call('GET', "/api/expenses?from=$today&to=$today", null, 'o')[1]['data'];
        $this->assertSame([1, 25000], [count($list['items']), $list['total']]);
        $this->assertSame(403, $this->call('GET', "/api/expenses?from=$today&to=$today", null, 'k')[0]);
        $this->assertSame(201, $this->call('POST', '/api/expense-categories', ['name' => 'Kemasan'], 'o')[0]);
        $this->assertSame(409, $this->call('POST', '/api/expense-categories', ['name' => 'Kemasan'], 'o')[0]);
        $this->assertSame(-25000, $this->call('GET', '/api/reports/summary?period=today', null, 'o')[1]['data']['net_profit']);
        $z = $this->call('GET', '/api/shipping-zones', null, 'o')[1]['data'];
        $this->assertSame('Sambisari', $z[0]['name']);
        $this->assertSame(403, $this->call('GET', '/api/shipping-zones', null, 'k')[0]);
        $this->assertSame(200, $this->call('PUT', '/api/shipping-zones/' . $z[0]['id'], ['name' => 'Sambisari', 'fee' => 0, 'free_shipping' => true, 'min_order' => 10000, 'is_active' => 1], 'o')[0]);
        $this->assertSame(422, $this->call('PUT', '/api/shipping-zones/' . $z[0]['id'], ['name' => '', 'fee' => -1], 'o')[0]);
    }

    public function testShopQuoteIsServerAuthoritativeAndDoesNotTouchStock(): void
    {
        $this->login('o', 'owner@toko.id');
        [, $j] = $this->call('POST', '/api/products', ['sku' => 'BRS', 'name' => 'Beras', 'description' => 'Beras pulen', 'base_unit' => 'gram',
            'units' => [['name' => '1 kg', 'base_qty' => '1000', 'price' => 15000]]], 'o');
        $pid = $j['data']['id'];
        $unit = (int)$this->db->query('SELECT id FROM product_units')->fetchColumn();
        $this->call('PUT', "/api/units/$unit/price-rules", ['min_qty' => '5', 'price' => 14000], 'o');
        (new InventoryService($this->db))->recordPurchase(null, 1, date('Y-m-d'), [['product_id' => $pid, 'qty_base' => '6000', 'line_total' => 72000]]);
        $this->db->exec("INSERT INTO coupons (code,type,value,max_discount) VALUES ('HEMAT','percent',10,5000)");
        $this->db->exec("INSERT INTO shipping_zones (name,fee,free_shipping) VALUES ('Luar',5000,0)");
        $items = [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '5', 'unit_price' => 1]];
        [$c, $q] = $this->call('POST', '/api/shop/quote', ['items' => $items], 'g');                       // tanpa wilayah: ongkir belum dihitung
        $this->assertSame([200, 70000, 70000, true], [$c, $q['data']['subtotal'], $q['data']['total'], $q['data']['all_available']]);
        [, $q] = $this->call('POST', '/api/shop/quote', ['items' => $items, 'shipping_zone_id' => 2, 'coupon_code' => 'hemat'], 'g');
        $this->assertSame([5000, 5000, 70000, true], [$q['data']['discount'], $q['data']['shipping_fee'], $q['data']['total'], $q['data']['coupon_applied']]);   // 10% = 7000, dipotong batas maks 5000
        [, $q] = $this->call('POST', '/api/shop/quote', ['items' => [['product_id' => $pid, 'unit_id' => $unit, 'qty' => '7']]], 'g');
        $this->assertFalse($q['data']['all_available']);                                                    // stok 6 kg < 7 kg
        $this->assertSame(409, $this->call('POST', '/api/shop/quote', ['items' => $items, 'coupon_code' => 'TIDAKADA'], 'g')[0]);
        $this->assertSame(422, $this->call('POST', '/api/shop/quote', ['items' => []], 'g')[0]);
        $this->assertSame('6000.000', $this->field($pid, 'stock_base'));                                    // quote tidak memotong stok
        $this->assertSame('Beras pulen', $this->call('GET', '/api/shop/products', null, 'g')[1]['data']['items'][0]['description']);
    }

    public function testProductSetupWithOpeningStockAndBarcodeLookup(): void
    {
        $this->login('o', 'owner@toko.id');
        $this->login('k', 'kasir@toko.id');
        [$c, $j] = $this->call('POST', '/api/products', ['name' => 'Teh Botol', 'barcode' => '8999999012345', 'base_unit' => 'pcs', 'opening_stock_base' => '24', 'cost_per_base' => '3500',
            'units' => [['name' => '1 pcs', 'base_qty' => '1', 'price' => 5000], ['name' => '1 dus', 'base_qty' => '24', 'price' => 110000]]], 'o');
        $this->assertSame(201, $c);
        $pid = $j['data']['id'];
        $this->assertSame(['24.000', '3500.0000'], [$this->field($pid, 'stock_base'), $this->field($pid, 'avg_cost_base')]);
        $this->assertSame(422, $this->call('POST', '/api/products', ['name' => 'Z', 'base_unit' => 'pcs', 'opening_stock_base' => '3', 'units' => [['name' => 'p', 'base_qty' => '1', 'price' => 1]]], 'o')[0]);
        [$c, $l] = $this->call('GET', '/api/pos/lookup?code=8999999012345', null, 'k');
        $this->assertSame([200, 'Teh Botol', 2, true], [$c, $l['data']['name'], count($l['data']['units']), $l['data']['in_stock']]);
        $this->assertArrayNotHasKey('avg_cost_base', $l['data']);
        $this->assertSame(404, $this->call('GET', '/api/pos/lookup?code=0000', null, 'k')[0]);
        $this->assertSame(401, $this->call('GET', '/api/pos/lookup?code=8999999012345', null, 'g')[0]);
        $this->assertSame(1, count($this->call('GET', '/api/shop/products?q=89999990', null, 'g')[1]['data']['items']));   // pencarian juga lewat barcode
    }
}
