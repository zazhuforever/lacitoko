<?php
declare(strict_types=1);
namespace LaciToko\Middleware;

use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface as Next};
use Slim\Exception\HttpException;

/** Session cookie aman (HttpOnly, SameSite=Lax, Secure di produksi) + CSRF token via header X-CSRF-Token. */
final class SessionCsrf implements MiddlewareInterface
{
    public function __construct(private bool $secureCookie) {}

    public function process(Req $req, Next $next): Res
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('laci_sid');
            session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $this->secureCookie, 'httponly' => true, 'samesite' => 'Lax']);
            session_start();
        }
        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
        if (!in_array($req->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            && !hash_equals((string)$_SESSION['csrf'], $req->getHeaderLine('X-CSRF-Token'))) {
            throw new HttpException($req, 'Token CSRF tidak valid', 403);
        }
        try {
            return $next->handle($req);
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        }
    }
}
