<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{ActivityLog, AuthService, CouponService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class AdminController extends BaseController
{
    public function __construct(private AuthService $auth, private CouponService $coupons, private ActivityLog $log, private \PDO $db) {}

    public function users(Req $req, Res $res): Res
    {
        return $this->json($res, $this->auth->listUsers());
    }

    public function createUser(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $id = $this->auth->createUser((string)($b['role'] ?? ''), (string)($b['name'] ?? ''), (string)($b['email'] ?? ''), (string)($b['password'] ?? ''));
        $this->log->log($this->uid($req), 'user.create', 'user', $id, ['role' => $b['role'] ?? '']);
        return $this->json($res, ['id' => $id], 201);
    }

    /** @param array{id:string} $a */
    public function updateUser(Req $req, Res $res, array $a): Res
    {
        $id = (int)$a['id'];
        $b = $this->body($req);
        if (isset($b['role'])) { $this->auth->setRole($id, (string)$b['role']); }
        if (isset($b['is_active'])) { $this->auth->setActive($id, (bool)$b['is_active']); }
        if (isset($b['new_password'])) { $this->auth->resetPassword($id, (string)$b['new_password']); }
        $this->log->log($this->uid($req), 'user.update', 'user', $id, array_diff_key($b, ['new_password' => 1]));
        return $this->json($res, ['ok' => true]);
    }

    public function activity(Req $req, Res $res): Res
    {
        return $this->json($res, $this->db->query('SELECT l.id,l.action,l.entity_type,l.entity_id,l.detail,l.created_at,u.name user_name
            FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 200')->fetchAll());
    }

    public function coupons(Req $req, Res $res): Res
    {
        return $this->json($res, $this->coupons->list());
    }

    public function createCoupon(Req $req, Res $res): Res
    {
        return $this->json($res, ['id' => $this->coupons->create($this->body($req))], 201);
    }

    /** @param array{id:string} $a */
    public function toggleCoupon(Req $req, Res $res, array $a): Res
    {
        $this->coupons->setActive((int)$a['id'], (bool)($this->body($req)['is_active'] ?? false));
        return $this->json($res, ['ok' => true]);
    }
}
