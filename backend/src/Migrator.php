<?php
declare(strict_types=1);
namespace LaciToko;

use PDO;

final class Migrator
{
    public function __construct(private PDO $db, private string $dir) {}

    /** @return string[] nama migrasi yang baru dijalankan */
    public function run(): array
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            name VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $done = $this->db->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(rtrim($this->dir, '/') . '/*.sql') ?: [];
        sort($files);
        $ran = [];
        foreach ($files as $f) {
            $name = basename($f);
            if (in_array($name, $done, true)) {
                continue;
            }
            $this->db->exec((string)file_get_contents($f));
            $this->db->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
            $ran[] = $name;
        }
        return $ran;
    }
}
