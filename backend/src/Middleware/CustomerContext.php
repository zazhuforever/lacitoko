<?php
declare(strict_types=1);
namespace LaciToko\Middleware;

use LaciToko\Services\CustomerService;
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface as Next};

/** Menempelkan customer_id bila session customer valid (tidak menolak guest). */
final class CustomerContext implements MiddlewareInterface
{
    public function __construct(private CustomerService $customers) {}

    public function process(Req $req, Next $next): Res
    {
        $id = (int)($_SESSION['cid'] ?? 0);
        return $next->handle($id && $this->customers->find($id) ? $req->withAttribute('customer_id', $id) : $req);
    }
}
