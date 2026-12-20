<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DomainException;
use InvalidArgumentException;
use PDO;

final class AuthService
{
    private const MAX_FAILS_PER_EMAIL = 5;
    private const MAX_FAILS_PER_IP = 20;
    private const WINDOW = '15 MINUTE';

    public function __construct(private PDO $db) {}

    public function createUser(string $roleCode, string $name, string $email, string $password): int
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim($name) === '') {
            throw new InvalidArgumentException('Nama atau email tidak valid');
        }
        $this->assertStrong($password);
        $r = $this->db->prepare('SELECT id FROM roles WHERE code=?');
        $r->execute([$roleCode]);
        $roleId = $r->fetchColumn() ?: throw new InvalidArgumentException('Role tidak dikenal');
        $dup = $this->db->prepare('SELECT 1 FROM users WHERE email=?');
        $dup->execute([$email]);
        if ($dup->fetchColumn()) {
            throw new DomainException('Email sudah terdaftar');
        }
        $this->db->prepare('INSERT INTO users (role_id,name,email,password_hash) VALUES (?,?,?,?)')
            ->execute([$roleId, trim($name), $email, $this->hash($password)]);
        return (int)$this->db->lastInsertId();
    }

    /** @return array<string,mixed> user + permissions @throws RateLimitException|DomainException */
    public function login(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $f = $this->db->prepare('SELECT COALESCE(SUM(email=?),0) e, COALESCE(SUM(ip=?),0) i FROM login_attempts
            WHERE success=0 AND created_at > NOW() - INTERVAL ' . self::WINDOW . ' AND (email=? OR ip=?)');
        $f->execute([$email, $ip, $email, $ip]);
        $fails = $f->fetch();
        if ((int)$fails['e'] >= self::MAX_FAILS_PER_EMAIL || (int)$fails['i'] >= self::MAX_FAILS_PER_IP) {
            throw new RateLimitException('Terlalu banyak percobaan login. Coba lagi beberapa menit lagi.');
        }
        $st = $this->db->prepare('SELECT u.*, r.code role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=? AND u.deleted_at IS NULL');
        $st->execute([$email]);
        $u = $st->fetch();
        // verifikasi selalu dijalankan agar waktu respons tidak membocorkan keberadaan akun
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$usesomesillystringforsalt.abcdefghijklmnopqrstuvwxyz012');
        $good = $u && $ok && (int)$u['is_active'] === 1;
        $this->db->prepare('INSERT INTO login_attempts (email,ip,success) VALUES (?,?,?)')->execute([$email, $ip, (int)$good]);
        if (!$good) {
            throw new DomainException('Email atau password salah');
        }
        $this->db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]);
        if (password_needs_rehash($u['password_hash'], $this->algo())) {
            $this->db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$this->hash($password), $u['id']]);
        }
        unset($u['password_hash']);
        return $u + ['permissions' => $this->permissions((int)$u['id'])];
    }

    /** @return array<string,mixed>|null user aktif + permissions (tanpa hash) */
    public function user(int $id): ?array
    {
        $st = $this->db->prepare('SELECT u.id,u.name,u.email,r.code role FROM users u JOIN roles r ON r.id=u.role_id
            WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL');
        $st->execute([$id]);
        $u = $st->fetch();
        return $u ? $u + ['permissions' => $this->permissions($id)] : null;
    }

    /** @return string[] */
    public function permissions(int $userId): array
    {
        $st = $this->db->prepare('SELECT p.code FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id
            JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL');
        $st->execute([$userId]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    public function can(int $userId, string $permission): bool
    {
        return in_array($permission, $this->permissions($userId), true);
    }

    /** @return array<int,array<string,mixed>> */
    public function listUsers(): array
    {
        return $this->db->query('SELECT u.id,u.name,u.email,r.code role,u.is_active,u.last_login_at FROM users u JOIN roles r ON r.id=u.role_id
            WHERE u.deleted_at IS NULL ORDER BY u.id')->fetchAll();
    }

    public function setRole(int $userId, string $roleCode): void
    {
        $r = $this->db->prepare('SELECT id FROM roles WHERE code=?');
        $r->execute([$roleCode]);
        $rid = $r->fetchColumn() ?: throw new InvalidArgumentException('Role tidak dikenal');
        if ($roleCode !== 'owner') {
            $left = $this->db->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='owner' AND u.is_active=1 AND u.deleted_at IS NULL AND u.id<>?");
            $left->execute([$userId]);
            if ((int)$left->fetchColumn() === 0) { throw new DomainException('Harus ada minimal satu owner aktif'); }
        }
        $this->db->prepare('UPDATE users SET role_id=? WHERE id=?')->execute([$rid, $userId]);
    }

    public function setActive(int $userId, bool $active): void
    {
        if (!$active) {
            $last = $this->db->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id
                WHERE r.code='owner' AND u.is_active=1 AND u.deleted_at IS NULL AND u.id<>?");
            $last->execute([$userId]);
            $isOwner = $this->db->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.code='owner'");
            $isOwner->execute([$userId]);
            if ($isOwner->fetchColumn() && (int)$last->fetchColumn() === 0) {
                throw new DomainException('Tidak dapat menonaktifkan owner terakhir');
            }
        }
        $this->db->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([(int)$active, $userId]);
    }

    public function changePassword(int $userId, string $old, string $new): void
    {
        $st = $this->db->prepare('SELECT password_hash FROM users WHERE id=?');
        $st->execute([$userId]);
        if (!password_verify($old, (string)$st->fetchColumn())) {
            throw new DomainException('Password lama salah');
        }
        $this->resetPassword($userId, $new);
    }

    public function resetPassword(int $userId, string $new): void
    {
        $this->assertStrong($new);
        $this->db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$this->hash($new), $userId]);
    }

    private function assertStrong(string $p): void
    {
        if (strlen($p) < 8) {
            throw new InvalidArgumentException('Password minimal 8 karakter');
        }
    }

    private function algo(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    private function hash(string $p): string
    {
        return password_hash($p, $this->algo());
    }
}
