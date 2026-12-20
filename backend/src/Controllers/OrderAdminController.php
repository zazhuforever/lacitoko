<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{ActivityLog, NotificationService, OrderService, UploadService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class OrderAdminController extends BaseController
{
    public function __construct(private OrderService $orders, private NotificationService $notif, private UploadService $uploads, private ActivityLog $log) {}

    public function list(Req $req, Res $res): Res
    {
        return $this->json($res, $this->orders->list($req->getQueryParams()));
    }

    /** @param array{id:string} $a */
    public function get(Req $req, Res $res, array $a): Res
    {
        return $this->json($res, $this->orders->get((int)$a['id']));
    }

    /** @param array{id:string} $a */
    public function verify(Req $req, Res $res, array $a): Res
    {
        $b = $this->body($req);
        $this->orders->verifyPayment((int)$a['id'], $this->uid($req), (bool)($b['approve'] ?? false), $b['reason'] ?? null);
        $this->log->log($this->uid($req), 'payment.verify', 'order', (int)$a['id'], ['approve' => (bool)($b['approve'] ?? false)]);
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function status(Req $req, Res $res, array $a): Res
    {
        $this->orders->advance((int)$a['id'], $this->uid($req), (string)($this->body($req)['to'] ?? ''));
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function cancel(Req $req, Res $res, array $a): Res
    {
        $this->orders->cancel((int)$a['id'], $this->uid($req), (string)($this->body($req)['reason'] ?? ''));
        $this->log->log($this->uid($req), 'order.cancel', 'order', (int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }

    /** Bukti bayar bersifat privat: hanya dilayani lewat endpoint ini untuk staf berizin. @param array{id:string} $a */
    public function proof(Req $req, Res $res, array $a): Res
    {
        $p = $this->orders->proofFile((int)$a['id']) ?? throw new \DomainException('Bukti tidak ditemukan');
        $res->getBody()->write((string)file_get_contents($this->uploads->absolute($p['file_path'])));
        return $res->withHeader('Content-Type', $p['mime'])->withHeader('X-Content-Type-Options', 'nosniff')->withHeader('Cache-Control', 'private, no-store');
    }

    public function notifications(Req $req, Res $res): Res
    {
        $q = $req->getQueryParams();
        return $this->json($res, ['items' => $this->notif->list(($q['unread'] ?? '') === '1', 50, (int)($q['offset'] ?? 0)), 'unread' => $this->notif->unreadCount()]);
    }

    public function unreadCount(Req $req, Res $res): Res
    {
        return $this->json($res, ['unread' => $this->notif->unreadCount()]);
    }

    /** @param array{id:string} $a */
    public function markRead(Req $req, Res $res, array $a): Res
    {
        $this->notif->markRead((int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }

    public function markAllRead(Req $req, Res $res): Res
    {
        $this->notif->markAllRead();
        return $this->json($res, ['ok' => true]);
    }
}
