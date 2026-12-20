<?php
declare(strict_types=1);
// Pemakaian: OWNER_PASSWORD='...' php bin/create-owner.php email@toko.id "Nama Owner"
require __DIR__ . '/../src/autoload.php';
[$_, $email, $name] = $argv + [null, null, 'Owner'];
if (!$email) { fwrite(STDERR, "Pemakaian: php bin/create-owner.php email [nama]\n"); exit(1); }
$pass = getenv('OWNER_PASSWORD') ?: (function () { echo 'Password owner (min 8 karakter): '; return trim((string)fgets(STDIN)); })();
try {
    $id = (new LaciToko\Services\AuthService(LaciToko\Db::connect()))->createUser('owner', $name, $email, $pass);
    echo "Owner dibuat (id $id).\n";
} catch (Throwable $e) { fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n"); exit(1); }
