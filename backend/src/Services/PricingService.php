<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;

/** Semua harga dihitung di server dari database; harga dari klien tidak pernah dipercaya. */
final class PricingService
{
    public function __construct(private PDO $db) {}

    /** @return array{product_id:int,unit_id:int,product_name:string,unit_name:string,qty:string,base_qty:string,unit_price:int,line_total:int} */
    public function quote(int $productId, int $unitId, string $qty): array
    {
        if (!preg_match('/^\d+(\.\d{1,3})?$/', $qty) || bccomp($qty, '0', 3) <= 0) {
            throw new InvalidArgumentException('Kuantitas tidak valid');
        }
        $st = $this->db->prepare('SELECT u.id, u.name unit_name, u.base_qty, u.price, p.name product_name
            FROM product_units u JOIN products p ON p.id = u.product_id
            WHERE u.id=? AND u.product_id=? AND u.is_active=1 AND p.is_active=1 AND p.deleted_at IS NULL');
        $st->execute([$unitId, $productId]);
        $u = $st->fetch();
        if (!$u) {
            throw new DomainException('Produk atau satuan tidak tersedia');
        }
        $r = $this->db->prepare('SELECT price FROM product_price_rules
            WHERE product_unit_id=? AND min_qty<=? AND (starts_at IS NULL OR starts_at<=NOW())
              AND (ends_at IS NULL OR ends_at>=NOW()) ORDER BY min_qty DESC LIMIT 1');
        $r->execute([$unitId, $qty]);
        $price = (int)($r->fetchColumn() ?: $u['price']);
        return [
            'product_id' => $productId, 'unit_id' => $unitId,
            'product_name' => $u['product_name'], 'unit_name' => $u['unit_name'],
            'qty' => bcadd($qty, '0', 3), 'base_qty' => bcmul($qty, $u['base_qty'], 3),
            'unit_price' => $price,
            'line_total' => (int)bcadd(bcmul((string)$price, $qty, 4), '0.5', 0),
        ];
    }
}
