<?php
declare(strict_types=1);
namespace LaciToko\Middleware;

use LaciToko\Services\{RateLimitException, StorageException};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface as Next};
use Slim\Exception\HttpException;
use Slim\Psr7\Response;

/** Semua error menjadi JSON konsisten: {"error":{"message":"..."}}. Error tak terduga tidak membocorkan detail. */
final class JsonErrors implements MiddlewareInterface
{
    public function process(Req $req, Next $next): Res
    {
        try {
            return $next->handle($req);
        } catch (\Throwable $e) {
            [$status, $msg] = match (true) {
                $e instanceof RateLimitException => [429, $e->getMessage()],
                $e instanceof HttpException => [$e->getCode() ?: 500, $e->getCode() === 404 ? 'Endpoint tidak ditemukan' : $e->getMessage()],
                $e instanceof \InvalidArgumentException => [422, $e->getMessage()],
                $e instanceof \DomainException => [str_contains($e->getMessage(), 'tidak ditemukan') ? 404 : 409, $e->getMessage()],
                $e instanceof StorageException => [500, 'Server belum bisa menyimpan gambar (izin folder unggahan). Hubungi pengelola server — lihat docs/UI-JAYA-MULYA.md'],
                default => [500, 'Terjadi kesalahan pada server'],
            };
            if ($status === 500) {
                error_log('[LaciToko] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            }
            $res = new Response($status);
            $res->getBody()->write(json_encode(['error' => ['message' => $msg]], JSON_UNESCAPED_UNICODE));
            return $res->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}
