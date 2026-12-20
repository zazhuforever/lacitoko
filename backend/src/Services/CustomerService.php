<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;

final class CustomerService
{
    public function __construct(private PDO $db) {}

    public function register(string $name, string $email, ?string $phone, string $password): int
    {
        $email = strtolower(trim($email));
        if (trim($name) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            throw new InvalidArgumentException('Nama, email, atau password (min 8 karakter) tidak valid');
        }
        $dup = $this->db->prepare('SELECT 1 FROM customers WHERE email=?');
        $dup->execute([$email]);
        if ($dup->fetchColumn()) { throw new DomainException('Email sudah terdaftar'); }
        $this->db->prepare('INSERT INTO customers (name,email,phone,password_hash) VALUES (?,?,?,?)')
            ->execute([trim($name), $email, $phone, password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)]);
        return (int)$this->db->lastInsertId();
    }

    /** @return array<string,mixed> */
    public function login(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $key = 'c:' . $email;
        $f = $this->db->prepare('SELECT COALESCE(SUM(email=?),0) e, COALESCE(SUM(ip=?),0) i FROM login_attempts
            WHERE success=0 AND created_at > NOW() - INTERVAL 15 MINUTE AND (email=? OR ip=?)');
        $f->execute([$key, $ip, $key, $ip]);
        $x = $f->fetch();
        if ((int)$x['e'] >= 5 || (int)$x['i'] >= 20) { throw new RateLimitException('Terlalu banyak percobaan login. Coba lagi nanti.'); }
        $st = $this->db->prepare('SELECT * FROM customers WHERE email=? AND deleted_at IS NULL');
        $st->execute([$email]);
        $c = $st->fetch();
        $ok = password_verify($password, $c['password_hash'] ?? '$2y$10$usesomesillystringforsalt.abcdefghijklmnopqrstuvwxyz012');
        $this->db->prepare('INSERT INTO login_attempts (email,ip,success) VALUES (?,?,?)')->execute([$key, $ip, (int)($c && $ok)]);
        if (!$c || !$ok) { throw new DomainException('Email atau password salah'); }
        unset($c['password_hash']);
        return $c;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT id,name,email,phone FROM customers WHERE id=? AND deleted_at IS NULL');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @param array<string,mixed> $a */
    public function addAddress(int $cid, array $a): int
    {
        $name = trim((string)($a['recipient_name'] ?? ''));
        $phone = preg_replace('/[\s-]/', '', (string)($a['phone'] ?? ''));
        $addr = trim((string)($a['address'] ?? ''));
        $lat = $a['latitude'] ?? null;
        $lng = $a['longitude'] ?? null;
        if ($name === '' || strlen($addr) < 5 || !preg_match('/^\+?\d{8,15}$/', (string)$phone)
            || (($lat === null) !== ($lng === null)) || ($lat !== null && (abs((float)$lat) > 90 || abs((float)$lng) > 180))) {
            throw new InvalidArgumentException('Data alamat tidak valid');
        }
        if (!empty($a['is_default'])) { $this->db->prepare('UPDATE customer_addresses SET is_default=0 WHERE customer_id=?')->execute([$cid]); }
        $this->db->prepare('INSERT INTO customer_addresses (customer_id,label,recipient_name,phone,address,latitude,longitude,is_default) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$cid, $a['label'] ?? null, $name, $phone, $addr, $lat, $lng, (int)!empty($a['is_default'])]);
        return (int)$this->db->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function addresses(int $cid): array
    {
        $st = $this->db->prepare('SELECT * FROM customer_addresses WHERE customer_id=? ORDER BY is_default DESC,id DESC');
        $st->execute([$cid]);
        return $st->fetchAll();
    }

    public function deleteAddress(int $cid, int $id): void
    {
        $this->db->prepare('DELETE FROM customer_addresses WHERE id=? AND customer_id=?')->execute([$id, $cid]);
    }
}
