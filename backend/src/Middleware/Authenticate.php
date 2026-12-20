<?php
declare(strict_types=1);
namespace LaciToko\Middleware;

use LaciToko\Services\AuthService;
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface as Next};
use Slim\Exception\HttpException;

/** Wajib login. Bila $permission diisi, user juga harus punya izin tersebut (dicek ulang ke DB tiap request). */
final class Authenticate implements MiddlewareInterface
{
    public function __construct(private AuthService $auth, private ?string $permission = null) {}

    public function process(Req $req, Next $next): Res
    {
        $user = null;
        if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(['read_and_close' => true]); }
        if (!empty($_SESSION['uid'])) {
            $user = $this->auth->user((int)$_SESSION['uid']);
        }
        if (!$user) {
            throw new HttpException($req, 'Silakan login terlebih dahulu', 401);
        }
        if ($this->permission !== null && !in_array($this->permission, $user['permissions'], true)) {
            throw new HttpException($req, 'Anda tidak memiliki izin untuk tindakan ini', 403);
        }
        return $next->handle($req->withAttribute('user', $user));
    }
}
