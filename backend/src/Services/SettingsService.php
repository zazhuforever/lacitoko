<?php
declare(strict_types=1);
namespace LaciToko\Services;

use InvalidArgumentException;
use PDO;

final class SettingsService
{
    public const PUBLIC_KEYS = ['store_name', 'qris_image', 'cod_note', 'min_order', 'opening_hours', 'store_logo', 'store_banner'];

    public function __construct(private PDO $db) {}

    /** @return array<string,mixed> */
    public function publicSettings(): array
    {
        $in = implode(',', array_fill(0, count(self::PUBLIC_KEYS), '?'));
        $st = $this->db->prepare("SELECT `key`,value FROM store_settings WHERE `key` IN ($in)");
        $st->execute(self::PUBLIC_KEYS);
        $zones = $this->db->query('SELECT id,name,fee,free_shipping,min_order FROM shipping_zones WHERE is_active=1 ORDER BY name')->fetchAll();
        return ['settings' => $st->fetchAll(PDO::FETCH_KEY_PAIR), 'zones' => $zones];
    }

    /** @param array<string,mixed> $values */
    public function set(array $values): void
    {
        foreach ($values as $k => $v) {
            if (!in_array($k, self::PUBLIC_KEYS, true)) {
                throw new InvalidArgumentException("Pengaturan '$k' tidak dikenal");
            }
        }
        foreach ($values as $k => $v) {
            $this->db->prepare('INSERT INTO store_settings (`key`,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)')->execute([$k, (string)$v]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function allZones(): array
    {
        return $this->db->query('SELECT id,name,fee,free_shipping,min_order,is_active FROM shipping_zones ORDER BY name')->fetchAll();
    }

    /** @param array<string,mixed> $z name, fee, free_shipping, min_order, is_active */
    public function saveZone(?int $id, array $z): int
    {
        $name = trim((string)($z['name'] ?? ''));
        $fee = $z['fee'] ?? 0;
        $min = $z['min_order'] ?? 0;
        if ($name === '' || !is_int($fee) || !is_int($min) || $fee < 0 || $min < 0) {
            throw new InvalidArgumentException('Data wilayah tidak valid');
        }
        $args = [$name, $fee, (int)!empty($z['free_shipping']), $min, (int)($z['is_active'] ?? 1)];
        if ($id === null) {
            $this->db->prepare('INSERT INTO shipping_zones (name,fee,free_shipping,min_order,is_active) VALUES (?,?,?,?,?)')->execute($args);
            return (int)$this->db->lastInsertId();
        }
        $this->db->prepare('UPDATE shipping_zones SET name=?,fee=?,free_shipping=?,min_order=?,is_active=? WHERE id=?')->execute([...$args, $id]);
        return $id;
    }
}
