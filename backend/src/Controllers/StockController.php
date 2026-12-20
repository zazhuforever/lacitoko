<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{ActivityLog, InventoryService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class StockController extends BaseController
{
    public function __construct(private InventoryService $inv, private ActivityLog $log) {}

    public function adjust(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $delta = (string)($b['delta'] ?? '');
        if (!preg_match('/^-?\d+(\.\d{1,3})?$/', $delta)) { throw new \InvalidArgumentException('Selisih stok tidak valid'); }
        $this->inv->adjust((int)($b['product_id'] ?? 0), $delta, (string)($b['reason'] ?? ''), $this->uid($req));
        $this->log->log($this->uid($req), 'stock.adjust', 'product', (int)($b['product_id'] ?? 0), ['delta' => $delta, 'reason' => $b['reason'] ?? '']);
        return $this->json($res, ['ok' => true]);
    }

    public function purchase(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $items = array_map(fn($i) => ['product_id' => (int)($i['product_id'] ?? 0), 'qty_base' => (string)($i['qty_base'] ?? ''),
            'line_total' => is_int($i['line_total'] ?? null) ? $i['line_total'] : -1], (array)($b['items'] ?? []));
        $id = $this->inv->recordPurchase(isset($b['supplier_id']) ? (int)$b['supplier_id'] : null, $this->uid($req),
            (string)($b['date'] ?? date('Y-m-d')), $items, $b['note'] ?? null);
        return $this->json($res, ['id' => $id], 201);
    }

    public function purchases(Req $req, Res $res): Res
    {
        return $this->json($res, $this->inv->purchases((int)($req->getQueryParams()['page'] ?? 1)));
    }

    public function movements(Req $req, Res $res): Res
    {
        $q = $req->getQueryParams();
        return $this->json($res, $this->inv->movements((int)($q['product_id'] ?? 0), (int)($q['page'] ?? 1)));
    }
}
