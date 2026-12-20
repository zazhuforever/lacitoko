<?php
declare(strict_types=1);
namespace LaciToko\Services;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Definisi (lihat docs/ARCHITECTURE.md §5):
 *  Omzet = penjualan non-void − refund retur;  HPP = HPP penjualan − HPP retur yang dikembalikan;
 *  Laba kotor = Omzet − HPP;  Laba bersih = Laba kotor − pengeluaran operasional.
 * Penjualan diakui pada sold_at; retur mengurangi pada tanggal retur. Pembelian stok TIDAK mengurangi laba.
 */
final class FinanceService
{
    public function __construct(private PDO $db) {}

    /** @return array{0:string,1:string} [dari, sampai] inklusif, format Y-m-d */
    public static function period(string $name, DateTimeImmutable $today): array
    {
        $d = static fn(DateTimeImmutable $x): string => $x->format('Y-m-d');
        return match ($name) {
            'today' => [$d($today), $d($today)],
            'yesterday' => [$d($today->modify('-1 day')), $d($today->modify('-1 day'))],
            'this_week' => [$d($today->modify('monday this week')), $d($today)],
            'this_month' => [$d($today->modify('first day of this month')), $d($today)],
            'last_month' => [$d($today->modify('first day of last month')), $d($today->modify('last day of last month'))],
            'last_7' => [$d($today->modify('-6 days')), $d($today)],
            'last_30' => [$d($today->modify('-29 days')), $d($today)],
            default => throw new InvalidArgumentException('Periode tidak dikenal'),
        };
    }

    /** @return array<string,int> */
    public function summary(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $s = $this->one('SELECT COUNT(*) n, COALESCE(SUM(total),0) rev, COALESCE(SUM(cogs_total),0) cogs, COALESCE(SUM(discount_total),0) disc
                         FROM sales WHERE status<>\'voided\' AND sold_at>=? AND sold_at<?', [$a, $b]);
        $r = $this->one('SELECT COALESCE(SUM(refund_total),0) refund, COALESCE(SUM(cogs_reversed),0) cogs
                         FROM sale_returns WHERE created_at>=? AND created_at<?', [$a, $b]);
        $e = (int)$this->one('SELECT COALESCE(SUM(amount),0) x FROM expenses WHERE deleted_at IS NULL AND spent_at BETWEEN ? AND ?', [$from, $to])['x'];
        $revenue = (int)$s['rev'] - (int)$r['refund'];
        $cogs = (int)$s['cogs'] - (int)$r['cogs'];
        $n = (int)$s['n'];
        return [
            'transactions' => $n, 'gross_sales' => (int)$s['rev'], 'refunds' => (int)$r['refund'],
            'discounts' => (int)$s['disc'], 'revenue' => $revenue, 'cogs' => $cogs,
            'gross_profit' => $revenue - $cogs, 'expenses' => $e, 'net_profit' => $revenue - $cogs - $e,
            'avg_transaction' => $n > 0 ? intdiv((int)$s['rev'], $n) : 0,
        ];
    }

    /** @return array{current:array<string,int>,previous:array<string,int>,previous_range:array{0:string,1:string}} */
    public function compareWithPrevious(string $from, string $to): array
    {
        $f = new DateTimeImmutable($from);
        $days = (int)$f->diff(new DateTimeImmutable($to))->days + 1;
        $pf = $f->modify("-$days days")->format('Y-m-d');
        $pt = $f->modify('-1 day')->format('Y-m-d');
        return ['current' => $this->summary($from, $to), 'previous' => $this->summary($pf, $pt), 'previous_range' => [$pf, $pt]];
    }

    /** Laba per produk (sudah dikurangi retur). Urut laba terbesar. @return array<int,array<string,mixed>> */
    public function profitByProduct(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $st = $this->db->prepare('SELECT si.product_id, si.product_name, SUM(si.line_total) rev, SUM(si.cogs_total) cogs, SUM(si.base_qty) qty
            FROM sale_items si JOIN sales s ON s.id=si.sale_id
            WHERE s.status<>\'voided\' AND s.sold_at>=? AND s.sold_at<? GROUP BY si.product_id, si.product_name');
        $st->execute([$a, $b]);
        $rows = [];
        foreach ($st->fetchAll() as $r) {
            $rows[(int)$r['product_id']] = ['product_id' => (int)$r['product_id'], 'name' => $r['product_name'],
                'base_qty_sold' => $r['qty'], 'revenue' => (int)$r['rev'], 'cogs' => (int)$r['cogs']];
        }
        $st = $this->db->prepare('SELECT si.product_id, SUM(ri.refund_amount) rev, SUM(ri.cogs_reversed) cogs, SUM(ri.base_qty) qty
            FROM sale_return_items ri JOIN sale_returns r ON r.id=ri.sale_return_id JOIN sale_items si ON si.id=ri.sale_item_id
            WHERE r.created_at>=? AND r.created_at<? GROUP BY si.product_id');
        $st->execute([$a, $b]);
        foreach ($st->fetchAll() as $r) {
            $id = (int)$r['product_id'];
            if (isset($rows[$id])) {
                $rows[$id]['revenue'] -= (int)$r['rev'];
                $rows[$id]['cogs'] -= (int)$r['cogs'];
                $rows[$id]['base_qty_sold'] = bcsub($rows[$id]['base_qty_sold'], $r['qty'], 3);
            }
        }
        foreach ($rows as &$r) {
            $r['profit'] = $r['revenue'] - $r['cogs'];
        }
        unset($r);
        usort($rows, static fn($x, $y) => $y['profit'] <=> $x['profit']);
        return $rows;
    }

    /** Produk terlaris = paling sering muncul di transaksi (satuan berbeda tidak bisa dijumlahkan). @return array<int,array<string,mixed>> */
    public function topSelling(string $from, string $to, int $limit = 5): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $st = $this->db->prepare('SELECT si.product_id, si.product_name name, COUNT(DISTINCT si.sale_id) transactions
            FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status<>\'voided\' AND s.sold_at>=? AND s.sold_at<?
            GROUP BY si.product_id, si.product_name ORDER BY transactions DESC, name LIMIT ' . max(1, min($limit, 50)));
        $st->execute([$a, $b]);
        return $st->fetchAll();
    }

    /** Deret harian untuk grafik. @return array<int,array{date:string,revenue:int,cogs:int,profit:int}> */
    public function daily(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $days = [];
        for ($d = new DateTimeImmutable($from); $d <= new DateTimeImmutable($to); $d = $d->modify('+1 day')) {
            $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'revenue' => 0, 'cogs' => 0, 'profit' => 0];
        }
        $q = fn(string $sql) => (function () use ($sql, $a, $b) { $st = $this->db->prepare($sql); $st->execute([$a, $b]); return $st->fetchAll(); })();
        foreach ($q('SELECT DATE(sold_at) d, SUM(total) rev, SUM(cogs_total) cogs FROM sales WHERE status<>\'voided\' AND sold_at>=? AND sold_at<? GROUP BY d') as $r) {
            $days[$r['d']]['revenue'] += (int)$r['rev'];
            $days[$r['d']]['cogs'] += (int)$r['cogs'];
        }
        foreach ($q('SELECT DATE(created_at) d, SUM(refund_total) rev, SUM(cogs_reversed) cogs FROM sale_returns WHERE created_at>=? AND created_at<? GROUP BY d') as $r) {
            $days[$r['d']]['revenue'] -= (int)$r['rev'];
            $days[$r['d']]['cogs'] -= (int)$r['cogs'];
        }
        foreach ($days as &$x) {
            $x['profit'] = $x['revenue'] - $x['cogs'];
        }
        return array_values($days);
    }

    /** @return array<int,array{method:string,count:int,total:int}> */
    public function paymentMethods(string $from, string $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $st = $this->db->prepare('SELECT payment_method method, COUNT(*) c, SUM(total) t FROM sales
            WHERE status<>\'voided\' AND sold_at>=? AND sold_at<? GROUP BY payment_method');
        $st->execute([$a, $b]);
        return array_map(static fn($r) => ['method' => $r['method'], 'count' => (int)$r['c'], 'total' => (int)$r['t']], $st->fetchAll());
    }

    /** @return array{low:array<int,array<string,mixed>>,out:array<int,array<string,mixed>>} */
    public function stockAlerts(): array
    {
        $base = 'SELECT id,name,stock_base,min_stock_base,base_unit FROM products WHERE is_active=1 AND deleted_at IS NULL AND ';
        return [
            'low' => $this->db->query($base . 'stock_base>0 AND stock_base<=min_stock_base ORDER BY stock_base')->fetchAll(),
            'out' => $this->db->query($base . 'stock_base<=0 ORDER BY name')->fetchAll(),
        ];
    }

    public function addExpense(int $userId, ?int $categoryId, int $amount, string $date, ?string $note): int
    {
        $this->bounds($date, $date);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal pengeluaran harus positif');
        }
        $this->db->prepare('INSERT INTO expenses (expense_category_id,amount,spent_at,note,created_by) VALUES (?,?,?,?,?)')
            ->execute([$categoryId, $amount, $date, $note, $userId]);
        return (int)$this->db->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function listExpenses(string $from, string $to): array
    {
        $this->bounds($from, $to);
        $st = $this->db->prepare('SELECT e.id,e.spent_at,e.amount,e.note,e.expense_category_id,c.name category FROM expenses e
            LEFT JOIN expense_categories c ON c.id=e.expense_category_id WHERE e.deleted_at IS NULL AND e.spent_at BETWEEN ? AND ? ORDER BY e.spent_at DESC,e.id DESC');
        $st->execute([$from, $to]);
        return $st->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function expenseCategories(): array
    {
        return $this->db->query('SELECT id,name FROM expense_categories ORDER BY name')->fetchAll();
    }

    public function createExpenseCategory(string $name): int
    {
        if (trim($name) === '') { throw new InvalidArgumentException('Nama kategori wajib diisi'); }
        try {
            $this->db->prepare('INSERT INTO expense_categories (name) VALUES (?)')->execute([trim($name)]);
        } catch (\PDOException $e) {
            throw $e->getCode() === '23000' ? new \DomainException('Kategori sudah ada') : $e;
        }
        return (int)$this->db->lastInsertId();
    }

    public function deleteExpense(int $id): void
    {
        $this->db->prepare('UPDATE expenses SET deleted_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([$id]);
    }

    /** @return array{0:string,1:string} batas [awal, akhir-eksklusif] untuk query datetime */
    public function bounds(string $from, string $to): array
    {
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $t = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$f || !$t || $f->format('Y-m-d') !== $from || $t->format('Y-m-d') !== $to || $f > $t) {
            throw new InvalidArgumentException('Rentang tanggal tidak valid');
        }
        return [$f->format('Y-m-d 00:00:00'), $t->modify('+1 day')->format('Y-m-d 00:00:00')];
    }

    /** @param array<int,mixed> $p @return array<string,mixed> */
    private function one(string $sql, array $p): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetch();
    }
}
