<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\CatalogService;
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class CatalogController extends BaseController
{
    public function __construct(private CatalogService $cat) {}

    public function products(Req $req, Res $res): Res
    {
        $q = $req->getQueryParams();
        $f = array_intersect_key($q, array_flip(['q', 'category_id', 'sort', 'dir', 'page', 'per_page']));
        if (isset($q['active']) && $q['active'] !== '') { $f['active'] = $q['active'] === '1'; }
        $r = $this->cat->listProducts($f);
        if (!$this->can($req, 'report.view')) { // modal & laba hanya untuk yang berhak melihat laporan
            $r['items'] = array_map(fn($i) => array_diff_key($i, ['avg_cost_base' => 1, 'profit' => 1]), $r['items']);
        }
        return $this->json($res, $r);
    }

    /** @param array{id:string} $a */
    public function product(Req $req, Res $res, array $a): Res
    {
        $p = $this->cat->getProduct((int)$a['id']);
        if (!$this->can($req, 'report.view')) { unset($p['avg_cost_base']); }
        return $this->json($res, $p);
    }

    public function createProduct(Req $req, Res $res): Res
    {
        return $this->json($res, ['id' => $this->cat->createProduct($this->body($req), $this->uid($req))], 201);
    }

    /** @param array{id:string} $a */
    public function updateProduct(Req $req, Res $res, array $a): Res
    {
        $this->cat->updateProduct((int)$a['id'], $this->body($req), $this->uid($req));
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function setCost(Req $req, Res $res, array $a): Res
    {
        $b = $this->body($req);
        $this->cat->setAverageCost((int)$a['id'], (string)($b['cost_per_base'] ?? ''), (string)($b['reason'] ?? ''), $this->uid($req));
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function upsertUnit(Req $req, Res $res, array $a): Res
    {
        return $this->json($res, ['id' => $this->cat->upsertUnit((int)$a['id'], $this->body($req))]);
    }

    /** @param array{id:string} $a */
    public function deactivateUnit(Req $req, Res $res, array $a): Res
    {
        $this->cat->deactivateUnit((int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function priceRule(Req $req, Res $res, array $a): Res
    {
        $b = $this->body($req);
        $this->cat->setPriceRule((int)$a['id'], (string)($b['min_qty'] ?? ''), (int)($b['price'] ?? -1));
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function deletePriceRule(Req $req, Res $res, array $a): Res
    {
        $this->cat->deletePriceRule((int)$a['id'], (string)($req->getQueryParams()['min_qty'] ?? ''));
        return $this->json($res, ['ok' => true]);
    }

    public function bulkDelete(Req $req, Res $res): Res
    {
        return $this->json($res, $this->cat->deleteProducts((array)($this->body($req)['ids'] ?? []), $this->uid($req)));
    }

    public function bulkActive(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        return $this->json($res, ['updated' => $this->cat->bulkSetActive((array)($b['ids'] ?? []), (bool)($b['active'] ?? false))]);
    }

    public function bulkCategory(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        return $this->json($res, ['updated' => $this->cat->bulkSetCategory((array)($b['ids'] ?? []), isset($b['category_id']) ? (int)$b['category_id'] : null)]);
    }

    public function lookup(Req $req, Res $res): Res
    {
        return $this->json($res, $this->cat->lookupByCode((string)($req->getQueryParams()['code'] ?? '')));
    }

    public function categories(Req $req, Res $res): Res
    {
        return $this->json($res, $this->cat->listCategories());
    }

    public function createCategory(Req $req, Res $res): Res
    {
        return $this->json($res, ['id' => $this->cat->createCategory((string)($this->body($req)['name'] ?? ''))], 201);
    }

    /** @param array{id:string} $a */
    public function renameCategory(Req $req, Res $res, array $a): Res
    {
        $this->cat->renameCategory((int)$a['id'], (string)($this->body($req)['name'] ?? ''));
        return $this->json($res, ['ok' => true]);
    }

    /** @param array{id:string} $a */
    public function deleteCategory(Req $req, Res $res, array $a): Res
    {
        $this->cat->deleteCategory((int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }

    public function suppliers(Req $req, Res $res): Res
    {
        return $this->json($res, $this->cat->listSuppliers());
    }

    public function createSupplier(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        return $this->json($res, ['id' => $this->cat->createSupplier((string)($b['name'] ?? ''), $b['phone'] ?? null, $b['address'] ?? null)], 201);
    }

    /** @param array{id:string} $a */
    public function archiveSupplier(Req $req, Res $res, array $a): Res
    {
        $this->cat->archiveSupplier((int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }
}
