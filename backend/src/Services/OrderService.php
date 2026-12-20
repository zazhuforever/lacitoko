<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Pesanan online. Stok DIRESERVASI saat pesanan dibuat; penjualan (sales) baru diakui saat sah:
 * QRIS -> admin menyetujui bukti; COD -> pesanan selesai. Ongkir tidak masuk omzet (hanya barang).
 */
final class OrderService
{
    use Transactional;

    private const NEXT = ['awaiting_processing' => ['preparing'], 'preparing' => ['delivering'], 'delivering' => ['completed']];
    private const CANCELLABLE = ['awaiting_payment', 'awaiting_verification', 'awaiting_processing', 'preparing', 'delivering'];
    private const PROOF_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private PDO $db, private InventoryService $inv, private PricingService $pricing,
                                private SaleService $sales, private NotificationService $notif, private string $secret)
    {
        if (strlen($secret) < 16) {
            throw new InvalidArgumentException('APP_KEY minimal 16 karakter');
        }
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    public function create(array $in): array
    {
        $key = (string)($in['idempotency_key'] ?? '');
        if (!preg_match('/^[0-9a-f-]{36}$/i', $key)) {
            throw new InvalidArgumentException('Kunci idempotensi tidak valid');
        }
        if ($ex = $this->findByKey($key)) {
            return $ex;
        }
        $method = (string)($in['payment_method'] ?? '');
        $name = trim((string)($in['recipient_name'] ?? ''));
        $phone = preg_replace('/[\s-]/', '', (string)($in['recipient_phone'] ?? ''));
        $address = trim((string)($in['address'] ?? ''));
        $lat = $in['latitude'] ?? null;
        $lng = $in['longitude'] ?? null;
        if (!in_array($method, ['qris', 'cod'], true) || $name === '' || strlen($address) < 5 || !preg_match('/^\+?\d{8,15}$/', (string)$phone)) {
            throw new InvalidArgumentException('Data penerima atau metode pembayaran tidak valid');
        }
        if (($lat === null) !== ($lng === null) || ($lat !== null && (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180))) {
            throw new InvalidArgumentException('Koordinat lokasi tidak valid');
        }
        if (empty($in['items']) || !is_array($in['items'])) {
            throw new InvalidArgumentException('Keranjang kosong');
        }
        try {
            return $this->tx(fn() => $this->insertOrder($in, $key, $method, $name, (string)$phone, $address, $lat, $lng));
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && ($ex = $this->findByKey($key))) {
                return $ex;
            }
            throw $e;
        }
    }

    /**
     * Seluruh penghitungan harga pesanan dilakukan di server (harga satuan/bertingkat, minimum, ongkir, kupon).
     * @param array<string,mixed> $in @return array<string,mixed>
     */
    private function priceOrder(array $in, ?int $customerId, bool $requireZone): array
    {
        $lines = array_map(fn($i) => $this->pricing->quote((int)$i['product_id'], (int)$i['unit_id'], (string)$i['qty']), $in['items']);
        $subtotal = array_sum(array_column($lines, 'line_total'));
        $min = (int)$this->db->query("SELECT value FROM store_settings WHERE `key`='min_order'")->fetchColumn();
        if ($subtotal < $min) {
            throw new DomainException('Belanja belum mencapai minimum pesanan');
        }
        $zone = null;
        $fee = 0;
        if ($requireZone || !empty($in['shipping_zone_id'])) {
            $z = $this->db->prepare('SELECT * FROM shipping_zones WHERE id=? AND is_active=1');
            $z->execute([(int)($in['shipping_zone_id'] ?? 0)]);
            $zone = $z->fetch() ?: throw new DomainException('Wilayah pengiriman tidak tersedia');
            if ($subtotal < (int)$zone['min_order']) {
                throw new DomainException('Belanja belum mencapai minimum untuk wilayah ini');
            }
            $fee = (int)$zone['free_shipping'] ? 0 : (int)$zone['fee'];
        }
        [$couponId, $discount] = $this->coupon((string)($in['coupon_code'] ?? ''), $subtotal, $customerId);
        $total = $subtotal - $discount + $fee;
        return ['lines' => $lines, 'subtotal' => $subtotal, 'zone' => $zone, 'fee' => $fee, 'couponId' => $couponId, 'discount' => $discount, 'total' => $total];
    }

    /**
     * Simulasi harga keranjang tanpa membuat pesanan (tidak mengubah stok).
     * @param array<string,mixed> $in @return array<string,mixed>
     */
    public function quote(array $in): array
    {
        if (empty($in['items']) || !is_array($in['items'])) {
            throw new InvalidArgumentException('Keranjang kosong');
        }
        $p = $this->priceOrder($in, isset($in['customer_id']) ? (int)$in['customer_id'] : null, false);
        $need = [];
        foreach ($p['lines'] as $l) { $need[$l['product_id']] = bcadd($need[$l['product_id']] ?? '0', $l['base_qty'], 3); }
        $stock = $this->db->prepare('SELECT stock_base FROM products WHERE id=?');
        $ok = [];
        foreach ($need as $pid => $qty) {
            $stock->execute([$pid]);
            $ok[$pid] = bccomp((string)$stock->fetchColumn(), $qty, 3) >= 0;
        }
        return [
            'lines' => array_map(fn($l) => ['product_id' => $l['product_id'], 'unit_id' => $l['unit_id'], 'product_name' => $l['product_name'], 'unit_name' => $l['unit_name'],
                'qty' => $l['qty'], 'unit_price' => $l['unit_price'], 'line_total' => $l['line_total'], 'available' => $ok[$l['product_id']]], $p['lines']),
            'subtotal' => $p['subtotal'], 'discount' => $p['discount'], 'shipping_fee' => $p['fee'], 'total' => $p['total'],
            'coupon_applied' => $p['couponId'] !== null, 'all_available' => !in_array(false, $ok, true),
        ];
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    private function insertOrder(array $in, string $key, string $method, string $name, string $phone, string $address, mixed $lat, mixed $lng): array
    {
        $customerId = isset($in['customer_id']) ? (int)$in['customer_id'] : null;
        ['lines' => $lines, 'subtotal' => $subtotal, 'zone' => $zone, 'fee' => $fee, 'couponId' => $couponId, 'discount' => $discount, 'total' => $total] = $this->priceOrder($in, $customerId, true);
        $code = 'ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $token = $this->token($code);
        $status = $method === 'qris' ? 'awaiting_payment' : 'awaiting_processing';
        $this->db->prepare('INSERT INTO orders (order_code,tracking_token_hash,customer_id,recipient_name,recipient_phone,address,latitude,longitude,note,
                shipping_zone_id,shipping_fee,subtotal,discount_total,coupon_id,total,payment_method,payment_status,order_status,idempotency_key)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code, hash('sha256', $token), $customerId, $name, $phone, $address, $lat, $lng, $in['note'] ?? null,
                $zone['id'], $fee, $subtotal, $discount, $couponId, $total, $method, 'unpaid', $status, $key]);
        $orderId = (int)$this->db->lastInsertId();
        foreach ($lines as $l) {
            $this->inv->deduct($l['product_id'], $l['base_qty'], 'order_reserve', 'order', $orderId, null);
            $this->db->prepare('INSERT INTO order_items (order_id,product_id,product_unit_id,product_name,unit_name,qty,base_qty,unit_price,line_total) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$orderId, $l['product_id'], $l['unit_id'], $l['product_name'], $l['unit_name'], $l['qty'], $l['base_qty'], $l['unit_price'], $l['line_total']]);
            $this->stockAlert($l['product_id']);
        }
        $this->db->prepare('INSERT INTO payments (order_id,method,amount,status) VALUES (?,?,?,?)')->execute([$orderId, $method, $total, 'unpaid']);
        if ($couponId) {
            $this->db->prepare('INSERT INTO coupon_usages (coupon_id,customer_id,order_id,discount) VALUES (?,?,?,?)')->execute([$couponId, $customerId, $orderId, $discount]);
        }
        $this->notif->create('new_order', "Pesanan baru $code", $name . ' — Rp' . number_format($total, 0, ',', '.'), 'order', $orderId);
        return $this->findByKey($key);
    }

    public function uploadProof(string $orderCode, string $token, string $filePath, string $mime): void
    {
        if (!in_array($mime, self::PROOF_MIME, true)) {
            throw new InvalidArgumentException('Format bukti harus JPG, PNG, atau WebP');
        }
        $this->tx(function () use ($orderCode, $token, $filePath, $mime): void {
            $o = $this->authorize($orderCode, $token);
            if ($o['payment_method'] !== 'qris' || $o['order_status'] === 'cancelled' || !in_array($o['payment_status'], ['unpaid', 'rejected'], true)) {
                throw new DomainException('Bukti pembayaran tidak dapat diunggah untuk pesanan ini');
            }
            $pid = (int)$this->db->query('SELECT id FROM payments WHERE order_id=' . (int)$o['id'])->fetchColumn();
            $this->db->prepare('INSERT INTO payment_proofs (payment_id,file_path,mime) VALUES (?,?,?)')->execute([$pid, $filePath, $mime]);
            $this->db->prepare("UPDATE payments SET status='pending_verification', reject_reason=NULL WHERE id=?")->execute([$pid]);
            $this->db->prepare("UPDATE orders SET payment_status='pending_verification', order_status='awaiting_verification' WHERE id=?")->execute([$o['id']]);
            $this->notif->create('proof_uploaded', "Bukti pembayaran {$o['order_code']} menunggu verifikasi", null, 'order', (int)$o['id']);
        });
    }

    public function verifyPayment(int $orderId, int $adminId, bool $approve, ?string $reason = null): void
    {
        $this->tx(function () use ($orderId, $adminId, $approve, $reason): void {
            $o = $this->lockOrder($orderId);
            if ($o['payment_method'] !== 'qris' || $o['payment_status'] !== 'pending_verification' || $o['order_status'] === 'cancelled') {
                throw new DomainException('Pesanan tidak menunggu verifikasi');
            }
            if ($approve) {
                $this->db->prepare("UPDATE payments SET status='paid', verified_by=?, verified_at=NOW() WHERE order_id=?")->execute([$adminId, $orderId]);
                $this->db->prepare("UPDATE orders SET payment_status='paid', order_status='awaiting_processing' WHERE id=?")->execute([$orderId]);
                $this->recognize($o, $adminId);
                return;
            }
            if (trim((string)$reason) === '') {
                throw new InvalidArgumentException('Alasan penolakan wajib');
            }
            $this->db->prepare("UPDATE payments SET status='rejected', verified_by=?, verified_at=NOW(), reject_reason=? WHERE order_id=?")->execute([$adminId, $reason, $orderId]);
            $this->db->prepare("UPDATE orders SET payment_status='rejected', order_status='awaiting_payment' WHERE id=?")->execute([$orderId]);
        });
    }

    public function advance(int $orderId, int $userId, string $to): void
    {
        $this->tx(function () use ($orderId, $userId, $to): void {
            $o = $this->lockOrder($orderId);
            if (!in_array($to, self::NEXT[$o['order_status']] ?? [], true)) {
                throw new DomainException("Status {$o['order_status']} tidak dapat diubah ke $to");
            }
            $this->db->prepare('UPDATE orders SET order_status=? WHERE id=?')->execute([$to, $orderId]);
            if ($to === 'completed' && $o['payment_method'] === 'cod') { // uang tunai diterima saat selesai
                $this->db->prepare("UPDATE payments SET status='paid', verified_by=?, verified_at=NOW() WHERE order_id=?")->execute([$userId, $orderId]);
                $this->db->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$orderId]);
                $this->recognize($o, $userId);
            }
        });
    }

    public function cancel(int $orderId, ?int $userId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib');
        }
        $this->tx(function () use ($orderId, $userId, $reason): void {
            $o = $this->lockOrder($orderId);
            if (!in_array($o['order_status'], self::CANCELLABLE, true)) {
                throw new DomainException('Pesanan tidak dapat dibatalkan');
            }
            $sale = $this->db->query('SELECT id FROM sales WHERE order_id=' . $orderId)->fetchColumn();
            if ($sale) {
                $this->sales->void((int)$sale, (int)$userId, $reason); // mengembalikan stok
                $this->db->prepare("UPDATE payments SET status='refunded' WHERE order_id=?")->execute([$orderId]);
                $this->db->prepare("UPDATE orders SET payment_status='refunded' WHERE id=?")->execute([$orderId]);
            } else {
                $items = $this->db->query('SELECT product_id, base_qty FROM order_items WHERE order_id=' . $orderId)->fetchAll();
                foreach ($items as $i) {
                    $this->inv->restore((int)$i['product_id'], $i['base_qty'], 'order_release', 'order', $orderId, $userId, $reason);
                }
            }
            $this->db->prepare("UPDATE orders SET order_status='cancelled' WHERE id=?")->execute([$orderId]);
            $this->db->prepare('DELETE FROM coupon_usages WHERE order_id=?')->execute([$orderId]);
            $this->notif->create('order_cancelled', "Pesanan {$o['order_code']} dibatalkan", $reason, 'order', $orderId);
        });
    }

    /** @param array<string,mixed> $f @return array<string,mixed> */
    public function list(array $f = []): array
    {
        $w = [];
        $a = [];
        foreach (['order_status', 'payment_status', 'payment_method'] as $k) {
            if (!empty($f[$k])) { $w[] = "$k=?"; $a[] = $f[$k]; }
        }
        $per = max(1, min((int)($f['per_page'] ?? 20), 100));
        $page = max(1, (int)($f['page'] ?? 1));
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $t = $this->db->prepare("SELECT COUNT(*) FROM orders $where");
        $t->execute($a);
        $st = $this->db->prepare("SELECT id,order_code,recipient_name,recipient_phone,total,payment_method,payment_status,order_status,created_at
            FROM orders $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($a);
        return ['items' => $st->fetchAll(), 'total' => (int)$t->fetchColumn(), 'page' => $page, 'per_page' => $per];
    }

    /** @return array<string,mixed> */
    public function get(int $id): array
    {
        $o = $this->db->query('SELECT * FROM orders WHERE id=' . $id)->fetch() ?: throw new DomainException('Pesanan tidak ditemukan');
        unset($o['tracking_token_hash']);
        $o['items'] = $this->db->query('SELECT * FROM order_items WHERE order_id=' . $id)->fetchAll();
        $o['proofs'] = $this->db->query('SELECT pp.id,pp.mime,pp.uploaded_at FROM payment_proofs pp JOIN payments p ON p.id=pp.payment_id
            WHERE p.order_id=' . $id . ' ORDER BY pp.id')->fetchAll();
        return $o;
    }

    /** @return array{file_path:string,mime:string}|null */
    public function proofFile(int $proofId): ?array
    {
        $st = $this->db->prepare('SELECT file_path,mime FROM payment_proofs WHERE id=?');
        $st->execute([$proofId]);
        return $st->fetch() ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public function forCustomer(int $customerId): array
    {
        $st = $this->db->prepare('SELECT id,order_code,total,payment_method,payment_status,order_status,created_at FROM orders WHERE customer_id=? ORDER BY id DESC LIMIT 100');
        $st->execute([$customerId]);
        return array_map(fn($o) => $o + ['tracking_token' => $this->token($o['order_code'])], $st->fetchAll());
    }

    /** Customer hanya boleh membatalkan sebelum dibayar/diverifikasi. */
    public function cancelByCustomer(string $code, string $token): void
    {
        $this->tx(function () use ($code, $token): void {
            $o = $this->authorize($code, $token);
            if (!in_array($o['order_status'], ['awaiting_payment', 'awaiting_processing'], true) || $o['payment_status'] === 'paid') {
                throw new DomainException('Pesanan sudah diproses dan tidak dapat dibatalkan sendiri. Hubungi toko.');
            }
            $this->cancel((int)$o['id'], null, 'Dibatalkan pelanggan');
        });
    }

    /** Batalkan pesanan QRIS yang belum dibayar lebih dari $hours jam (stok dilepas). @return int jumlah dibatalkan */
    public function expireUnpaid(int $hours): int
    {
        $st = $this->db->prepare("SELECT id FROM orders WHERE payment_method='qris' AND order_status='awaiting_payment'
            AND payment_status IN ('unpaid','rejected') AND created_at < NOW() - INTERVAL ? HOUR");
        $st->execute([max(1, $hours)]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try { $this->cancel((int)$id, null, 'Kedaluwarsa: belum dibayar'); $n++; } catch (DomainException) {}
        }
        return $n;
    }

    /** @return array<string,mixed> Pelacakan publik untuk guest (butuh kode + token). */
    public function track(string $orderCode, string $token): array
    {
        $st = $this->db->prepare('SELECT * FROM orders WHERE order_code=?');
        $st->execute([$orderCode]);
        $o = $st->fetch();
        if (!$o || !hash_equals($this->token($orderCode), $token)) {
            throw new DomainException('Pesanan tidak ditemukan');
        }
        $items = $this->db->query('SELECT product_name,unit_name,qty,unit_price,line_total FROM order_items WHERE order_id=' . (int)$o['id'])->fetchAll();
        return array_intersect_key($o, array_flip(['order_code', 'recipient_name', 'address', 'subtotal', 'discount_total', 'shipping_fee', 'total',
            'payment_method', 'payment_status', 'order_status', 'created_at'])) + ['items' => $items];
    }

    /** @return array{0:?int,1:int} */
    private function coupon(string $code, int $subtotal, ?int $customerId): array
    {
        if (trim($code) === '') {
            return [null, 0];
        }
        $st = $this->db->prepare('SELECT * FROM coupons WHERE code=? AND is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW())');
        $st->execute([strtoupper(trim($code))]);
        $c = $st->fetch() ?: throw new DomainException('Kupon tidak valid atau kedaluwarsa');
        if ($subtotal < (int)$c['min_order']) {
            throw new DomainException('Belanja belum mencapai minimum kupon');
        }
        if ((int)$c['members_only'] && !$customerId) {
            throw new DomainException('Kupon khusus member — silakan login');
        }
        $n = $this->db->prepare('SELECT COUNT(*) total, COALESCE(SUM(customer_id <=> ?),0) mine FROM coupon_usages WHERE coupon_id=?');
        $n->execute([$customerId, $c['id']]);
        $u = $n->fetch();
        if ($c['usage_limit'] !== null && (int)$u['total'] >= (int)$c['usage_limit']) {
            throw new DomainException('Kuota kupon habis');
        }
        if ($c['per_customer_limit'] !== null && $customerId && (int)$u['mine'] >= (int)$c['per_customer_limit']) {
            throw new DomainException('Batas pemakaian kupon tercapai');
        }
        $d = $c['type'] === 'fixed' ? (int)$c['value'] : intdiv($subtotal * (int)$c['value'], 100);
        if ($c['max_discount'] !== null) {
            $d = min($d, (int)$c['max_discount']);
        }
        return [(int)$c['id'], min($d, $subtotal)];
    }

    /** @param array<string,mixed> $o Buat penjualan yang diakui dari pesanan. */
    private function recognize(array $o, ?int $userId): void
    {
        $items = $this->db->query('SELECT * FROM order_items WHERE order_id=' . (int)$o['id'])->fetchAll();
        $subtotal = (int)$o['subtotal'];
        $disc = (int)$o['discount_total'];
        $h = str_split(md5('sale-' . $o['order_code']), 4);
        $this->db->prepare('INSERT INTO sales (invoice_no,cashier_id,customer_id,order_id,channel,subtotal,discount_total,total,cogs_total,payment_method,paid_amount,idempotency_key)
                VALUES (?,?,?,?,?,?,?,?,0,?,?,?)')
            ->execute(['INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))), $userId, $o['customer_id'], $o['id'], 'online', $subtotal, $disc,
                $subtotal - $disc, $o['payment_method'], $subtotal - $disc, vsprintf('%s%s-%s-%s-%s-%s%s%s', $h)]);
        $saleId = (int)$this->db->lastInsertId();
        $cost = $this->db->prepare("SELECT unit_cost_base FROM inventory_movements WHERE ref_type='order' AND ref_id=? AND product_id=? AND type='order_reserve' LIMIT 1");
        $allocated = 0;
        $cogsTotal = 0;
        foreach ($items as $n => $i) {
            $share = $n === count($items) - 1 ? $disc - $allocated : intdiv($disc * (int)$i['line_total'], max($subtotal, 1));
            $allocated += $share;
            $cost->execute([$o['id'], $i['product_id']]);
            $cogs = (int)bcadd(bcmul($i['base_qty'], (string)$cost->fetchColumn(), 4), '0.5', 0);
            $cogsTotal += $cogs;
            $this->db->prepare('INSERT INTO sale_items (sale_id,product_id,product_unit_id,product_name,unit_name,qty,base_qty,unit_price,discount,line_total,cogs_total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$saleId, $i['product_id'], $i['product_unit_id'], $i['product_name'], $i['unit_name'], $i['qty'], $i['base_qty'],
                    $i['unit_price'], $share, (int)$i['line_total'] - $share, $cogs]);
        }
        $this->db->prepare('UPDATE sales SET cogs_total=? WHERE id=?')->execute([$cogsTotal, $saleId]);
    }

    private function stockAlert(int $productId): void
    {
        $p = $this->db->query('SELECT name,stock_base,min_stock_base FROM products WHERE id=' . $productId)->fetch();
        if (bccomp($p['stock_base'], '0', 3) <= 0) {
            $this->notif->create('out_of_stock', "Stok {$p['name']} habis", null, 'product', $productId);
        } elseif (bccomp($p['stock_base'], $p['min_stock_base'], 3) <= 0) {
            $this->notif->create('low_stock', "Stok {$p['name']} menipis", null, 'product', $productId);
        }
    }

    private function token(string $orderCode): string
    {
        return substr(hash_hmac('sha256', $orderCode, $this->secret), 0, 24);
    }

    /** @return array<string,mixed> */
    private function authorize(string $code, string $token): array
    {
        $st = $this->db->prepare('SELECT * FROM orders WHERE order_code=? FOR UPDATE');
        $st->execute([$code]);
        $o = $st->fetch();
        if (!$o || !hash_equals($this->token($code), $token)) {
            throw new DomainException('Pesanan tidak ditemukan');
        }
        return $o;
    }

    /** @return array<string,mixed> */
    private function lockOrder(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        return $st->fetch() ?: throw new DomainException('Pesanan tidak ditemukan');
    }

    /** @return array<string,mixed>|null */
    private function findByKey(string $key): ?array
    {
        $st = $this->db->prepare('SELECT id,order_code,total,order_status,payment_status FROM orders WHERE idempotency_key=?');
        $st->execute([$key]);
        $o = $st->fetch();
        return $o ? $o + ['tracking_token' => $this->token($o['order_code'])] : null;
    }
}
