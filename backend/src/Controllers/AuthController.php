<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{ActivityLog, AuthService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class AuthController extends BaseController
{
    public function __construct(private AuthService $auth, private ActivityLog $log) {}

    public function health(Res $res): Res
    {
        return $this->json($res, ['status' => 'ok']);
    }

    public function csrf(Req $req, Res $res): Res
    {
        return $this->json($res, ['csrf' => $_SESSION['csrf']]);
    }

    public function login(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $ip = (string)($req->getServerParams()['REMOTE_ADDR'] ?? '0.0.0.0');
        $user = $this->auth->login((string)($b['email'] ?? ''), (string)($b['password'] ?? ''), $ip);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $this->log->log((int)$user['id'], 'auth.login', 'user', (int)$user['id'], [], $ip);
        return $this->json($res, ['user' => $user, 'csrf' => $_SESSION['csrf']]);
    }

    public function me(Req $req, Res $res): Res
    {
        return $this->json($res, $this->user($req));
    }

    public function logout(Req $req, Res $res): Res
    {
        $this->log->log($this->uid($req), 'auth.logout', 'user', $this->uid($req));
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        return $this->json($res, ['ok' => true]);
    }

    public function changePassword(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $this->auth->changePassword($this->uid($req), (string)($b['old_password'] ?? ''), (string)($b['new_password'] ?? ''));
        return $this->json($res, ['ok' => true]);
    }
}
