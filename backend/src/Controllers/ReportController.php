<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use DateTimeImmutable;
use LaciToko\Services\{Csv, ExportService, FinanceService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class ReportController extends BaseController
{
    public function __construct(private FinanceService $fin, private ExportService $export) {}

    /** @return array{0:string,1:string} */
    private function range(Req $r): array
    {
        $q = $r->getQueryParams();
        return !empty($q['period']) ? FinanceService::period((string)$q['period'], new DateTimeImmutable('now')) : [(string)($q['from'] ?? ''), (string)($q['to'] ?? '')];
    }

    public function dashboard(Req $req, Res $res): Res
    {
        [$f, $t] = $this->range($req);
        $products = $this->fin->profitByProduct($f, $t);
        return $this->json($res, $this->fin->compareWithPrevious($f, $t) + [
            'range' => [$f, $t], 'daily' => $this->fin->daily($f, $t), 'top_profit' => array_slice($products, 0, 5),
            'top_selling' => $this->fin->topSelling($f, $t),
            'payment_methods' => $this->fin->paymentMethods($f, $t), 'stock_alerts' => $this->fin->stockAlerts(),
        ]);
    }

    /** @param array{type:string} $a */
    public function export(Req $req, Res $res, array $a): Res
    {
        [$f, $t] = $this->range($req);
        [$h, $rows] = $this->export->build($a['type'], $f, $t);
        $res->getBody()->write(Csv::encode($h, $rows));
        return $res->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', "attachment; filename=\"laporan-{$a['type']}-$f-sd-$t.csv\"");
    }

    public function summary(Req $req, Res $res): Res
    {
        return $this->json($res, $this->fin->summary(...$this->range($req)));
    }

    public function products(Req $req, Res $res): Res
    {
        return $this->json($res, $this->fin->profitByProduct(...$this->range($req)));
    }

    public function addExpense(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $id = $this->fin->addExpense($this->uid($req), isset($b['category_id']) ? (int)$b['category_id'] : null,
            is_int($b['amount'] ?? null) ? $b['amount'] : 0, (string)($b['date'] ?? ''), $b['note'] ?? null);
        return $this->json($res, ['id' => $id], 201);
    }

    public function expenses(Req $req, Res $res): Res
    {
        [$f, $t] = $this->range($req);
        $rows = $this->fin->listExpenses($f, $t);
        return $this->json($res, ['items' => $rows, 'total' => array_sum(array_map(fn($r) => (int)$r['amount'], $rows))]);
    }

    public function expenseCategories(Req $req, Res $res): Res
    {
        return $this->json($res, $this->fin->expenseCategories());
    }

    public function addExpenseCategory(Req $req, Res $res): Res
    {
        return $this->json($res, ['id' => $this->fin->createExpenseCategory((string)($this->body($req)['name'] ?? ''))], 201);
    }

    /** @param array{id:string} $a */
    public function deleteExpense(Req $req, Res $res, array $a): Res
    {
        $this->fin->deleteExpense((int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }
}
