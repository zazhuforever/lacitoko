<?php
declare(strict_types=1);
use LaciToko\Db;
use LaciToko\Migrator;
use PHPUnit\Framework\TestCase;

/** Butuh database kosong khusus test (env DB_*). Migrasi dijalankan ulang tiap kelas test. */
abstract class DbTestCase extends TestCase
{
    protected PDO $db;

    protected function setUp(): void
    {
        $this->db = Db::connect();
        $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $this->db->exec("DROP TABLE `$t`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS=1');
        (new Migrator($this->db, __DIR__ . '/../migrations'))->run();
        $this->db->exec("INSERT INTO users (role_id,name,email,password_hash) VALUES (1,'T','t@t','x')");
    }

    protected function product(string $unit = 'pcs', string $stock = '0'): int
    {
        $this->db->prepare('INSERT INTO products (sku,name,base_unit,stock_base) VALUES (?,?,?,?)')
            ->execute(['SKU' . uniqid(), 'Mie Instan', $unit, $stock]);
        return (int)$this->db->lastInsertId();
    }

    protected function field(int $id, string $col): string
    {
        return (string)$this->db->query("SELECT $col FROM products WHERE id=$id")->fetchColumn();
    }
}
