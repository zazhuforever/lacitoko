<?php
declare(strict_types=1);
require_once __DIR__ . '/DbTestCase.php';
use LaciToko\Services\{AuthService, RateLimitException};

final class AuthServiceTest extends DbTestCase
{
    private AuthService $auth;

    protected function setUp(): void { parent::setUp(); $this->auth = new AuthService($this->db); }

    public function testLoginSuccessHashesPasswordAndReturnsPermissions(): void
    {
        $this->auth->createUser('cashier', 'Rina', 'Rina@Toko.id', 'rahasia123');
        $this->assertNotSame('rahasia123', $this->db->query("SELECT password_hash FROM users WHERE email='rina@toko.id'")->fetchColumn());
        $u = $this->auth->login('RINA@toko.id', 'rahasia123', '1.1.1.1');
        $this->assertSame('cashier', $u['role']);
        $this->assertArrayNotHasKey('password_hash', $u);
        $this->assertTrue($this->auth->can((int)$u['id'], 'sale.create'));
        $this->assertFalse($this->auth->can((int)$u['id'], 'sale.void'));
        $this->assertFalse($this->auth->can((int)$u['id'], 'user.manage'));
    }

    public function testRoleMatrix(): void
    {
        $admin = $this->auth->createUser('admin', 'A', 'a@toko.id', 'rahasia123');
        $owner = $this->auth->createUser('owner', 'O', 'o@toko.id', 'rahasia123');
        $this->assertTrue($this->auth->can($admin, 'sale.void'));
        $this->assertFalse($this->auth->can($admin, 'user.manage'));
        $this->assertTrue($this->auth->can($owner, 'user.manage'));
    }

    public function testWrongPasswordLockoutAndInactive(): void
    {
        $id = $this->auth->createUser('cashier', 'R', 'r@toko.id', 'rahasia123');
        for ($i = 0; $i < 5; $i++) {
            try { $this->auth->login('r@toko.id', 'salah', '2.2.2.2'); $this->fail(); } catch (DomainException) {}
        }
        $this->expectException(RateLimitException::class);
        try {
            $this->auth->login('r@toko.id', 'rahasia123', '2.2.2.2'); // password benar pun ditolak saat terkunci
        } finally {
            $this->db->exec('DELETE FROM login_attempts');
            $this->auth->setActive($id, false);
            try { $this->auth->login('r@toko.id', 'rahasia123', '3.3.3.3'); $this->fail(); } catch (DomainException) { $this->addToAssertionCount(1); }
        }
    }

    public function testValidationAndLastOwnerProtection(): void
    {
        try { $this->auth->createUser('owner', 'X', 'x@toko.id', 'pendek'); $this->fail(); } catch (InvalidArgumentException) {}
        $o = $this->auth->createUser('owner', 'O', 'o@toko.id', 'rahasia123');
        $this->db->exec('UPDATE users SET is_active=0 WHERE id=1');
        try { $this->auth->setActive($o, false); $this->fail(); } catch (DomainException) {}
        $this->auth->changePassword($o, 'rahasia123', 'barubaru123');
        $this->assertSame('owner', $this->auth->login('o@toko.id', 'barubaru123', '4.4.4.4')['role']);
        $this->expectException(DomainException::class);
        $this->auth->createUser('admin', 'Dup', 'O@toko.id', 'rahasia123');
    }
}
