<?php
declare(strict_types=1);
date_default_timezone_set("Asia/Jakarta");
// Autoloader PSR-4 minimal; dipakai bila vendor/ (Composer) belum ada.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
    return;
}
if (($dev = getenv('LACI_DEV_AUTOLOAD')) && is_file($dev)) { require_once $dev; } // fallback uji tanpa Composer
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'LaciToko\\')) {
        $f = __DIR__ . '/' . str_replace('\\', '/', substr($c, 9)) . '.php';
        if (is_file($f)) { require $f; }
    }
});
