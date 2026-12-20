<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

abstract class BaseController
{
    protected function json(Res $res, mixed $data, int $status = 200): Res
    {
        $res->getBody()->write(json_encode(['data' => $data], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
        return $res->withStatus($status)->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /** @return array<string,mixed> */
    protected function body(Req $req): array
    {
        $b = $req->getParsedBody();
        return is_array($b) ? $b : [];
    }

    /** @return array<string,mixed> */
    protected function user(Req $req): array
    {
        return $req->getAttribute('user');
    }

    protected function uid(Req $req): int
    {
        return (int)$this->user($req)['id'];
    }

    protected function can(Req $req, string $perm): bool
    {
        return in_array($perm, $this->user($req)['permissions'], true);
    }
}
