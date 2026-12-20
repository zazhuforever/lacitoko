<?php
declare(strict_types=1);
require __DIR__ . '/../src/autoload.php';

LaciToko\App::build(LaciToko\Db::connect(), ['secure_cookie' => getenv('APP_ENV') === 'production', 'app_key' => (string)getenv('APP_KEY'),
    'upload_dir' => getenv('UPLOAD_DIR') ?: dirname(__DIR__) . '/storage/uploads'])->run();
