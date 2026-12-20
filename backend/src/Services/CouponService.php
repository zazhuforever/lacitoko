<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;

final class CouponService
{
    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $d */
    public function create(array $d): int
    {
        $code = strtoupper(trim((string)($d['code'] ?? '')));
        $type = $d['type'] ?? '';
        $val = $d['value'] ?? null;
        $int = fn($k, $def = 0) => is_int($d[$k] ?? $def) && ($d[$k] ?? $def) >= 0 ? ($d[$k] ?? $def) : throw new InvalidArgumentException("Nilai $k tidak valid");
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code) || !in_array($type, ['fixed', 'percent'], true) || !is_int($val) || $val <= 0 || ($type === 'percent' && $val > 100)) {
            throw new InvalidArgumentException('Kode, jenis, atau nilai kupon tidak valid');
        }
        try {
            $this->db->prepare('INSERT INTO coupons (code,type,value,max_discount,min_order,usage_limit,per_customer_limit,members_only,starts_at,ends_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$code, $type, $val, isset($d['max_discount']) ? $int('max_discount') : null, $int('min_order'),
                    isset($d['usage_limit']) ? $int('usage_limit') : null, isset($d['per_customer_limit']) ? $int('per_customer_limit') : null,
                    (int)!empty($d['members_only']), $d['starts_at'] ?? null, $d['ends_at'] ?? null]);
        } catch (PDOException $e) {
            throw $e->getCode() === '23000' ? new DomainException('Kode kupon sudah dipakai') : $e;
        }
        return (int)$this->db->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function list(): array
    {
        return $this->db->query('SELECT c.*, (SELECT COUNT(*) FROM coupon_usages u WHERE u.coupon_id=c.id) used FROM coupons c ORDER BY c.id DESC')->fetchAll();
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE coupons SET is_active=? WHERE id=?')->execute([(int)$active, $id]);
    }

    /** Kupon yang boleh ditampilkan ke customer (member-only hanya bila login). @return array<int,array<string,mixed>> */
    public function availableFor(?int $customerId): array
    {
        return $this->db->query('SELECT code,type,value,max_discount,min_order,members_only,ends_at FROM coupons
            WHERE is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW())'
            . ($customerId ? '' : ' AND members_only=0') . ' AND (usage_limit IS NULL OR usage_limit > (SELECT COUNT(*) FROM coupon_usages u WHERE u.coupon_id=coupons.id))')->fetchAll();
    }
}
