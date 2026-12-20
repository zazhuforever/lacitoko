<?php
declare(strict_types=1);
require __DIR__ . '/../src/autoload.php';
$ran = (new LaciToko\Migrator(LaciToko\Db::connect(), __DIR__ . '/../migrations'))->run();
echo $ran ? "Dijalankan: " . implode(', ', $ran) . "\n" : "Tidak ada migrasi baru.\n";
