<?php
declare(strict_types=1);
// Jadwalkan via cron tiap 30 menit: php bin/expire-orders.php  (batas: ORDER_EXPIRY_HOURS, default 24)
require __DIR__ . '/../src/autoload.php';
use LaciToko\Services\{InventoryService, NotificationService, OrderService, PricingService, SaleService};
$db = LaciToko\Db::connect();
$inv = new InventoryService($db); $pr = new PricingService($db);
$n = (new OrderService($db, $inv, $pr, new SaleService($db, $inv, $pr), new NotificationService($db), (string)getenv('APP_KEY')))
    ->expireUnpaid((int)(getenv('ORDER_EXPIRY_HOURS') ?: 24));
echo "Pesanan kedaluwarsa dibatalkan: $n\n";
