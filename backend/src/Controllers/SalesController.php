<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{ActivityLog, SaleService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class SalesController extends BaseController
{
    public function __construct(private SaleService $sales, private ActivityLog $log) {}

    public function checkout(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $key = (string)($b['idempotency_key'] ?? '');
        if (!preg_match('/^[0-9a-f-]{36}$/i', $key)) {
            throw new \InvalidArgumentException('idempotency_key (UUID) wajib');
        }
        $discount = (int)($b['discount'] ?? 0);
        if ($discount > 0 && !$this->can($req, 'sale.discount')) {
            throw new \Slim\Exception\HttpException($req, 'Anda tidak berhak memberi diskon', 403);
        }
        // hanya product_id, unit_id, qty yang dipakai; harga dari klien diabaikan
        $items = array_map(fn($i) => ['product_id' => (int)($i['product_id'] ?? 0), 'unit_id' => (int)($i['unit_id'] ?? 0), 'qty' => (string)($i['qty'] ?? '')],
            (array)($b['items'] ?? []));
        $sale = $this->sales->checkout($this->uid($req), $items, (string)($b['payment_method'] ?? ''), (int)($b['paid_amount'] ?? 0), $discount, $key);
        return $this->json($res, $sale, 201);
    }

    public function list(Req $req, Res $res): Res
    {
        $q = $req->getQueryParams();
        $today = date('Y-m-d');
        return $this->json($res, $this->sales->list((string)($q['from'] ?? $today), (string)($q['to'] ?? $today), (int)($q['page'] ?? 1), (int)($q['per_page'] ?? 20)));
    }

    /** @param array{id:string} $a */
    public function receipt(Req $req, Res $res, array $a): Res
    {
        return $this->json($res, $this->sales->receipt((int)$a['id']));
    }

    /** @param array{id:string} $a */
    public function get(Req $req, Res $res, array $a): Res
    {
        return $this->json($res, $this->sales->get((int)$a['id']));
    }

    /** @param array{id:string} $a */
    public function void(Req $req, Res $res, array $a): Res
    {
        $reason = (string)($this->body($req)['reason'] ?? '');
        $this->sales->void((int)$a['id'], $this->uid($req), $reason);
        $this->log->log($this->uid($req), 'sale.void', 'sale', (int)$a['id'], ['reason' => $reason]);
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function returnItems(Req $req, Res $res, array $a): Res
    {
        $b = $this->body($req);
        $id = $this->sales->returnItems((int)$a['id'], $this->uid($req), (string)($b['reason'] ?? ''), (array)($b['items'] ?? []));
        $this->log->log($this->uid($req), 'sale.return', 'sale', (int)$a['id'], ['return_id' => $id]);
        return $this->json($res, ['return_id' => $id], 201);
    }
}
