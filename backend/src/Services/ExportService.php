<?php
declare(strict_types=1);
namespace LaciToko\Services;

use InvalidArgumentException;
use PDO;

final class ExportService
{
    public function __construct(private PDO $db, private FinanceService $fin) {}

    /** @return array{0:string[],1:array<int,array<string,mixed>>} */
    public function build(string $type, string $from, string $to): array
    {
        [$a, $b] = $this->fin->bounds($from, $to);
        $q = function (string $sql, array $p) { $st = $this->db->prepare($sql); $st->execute($p); return $st->fetchAll(); };
        return match ($type) {
            'sales' => [['Invoice', 'Waktu', 'Kanal', 'Status', 'Metode', 'Subtotal', 'Diskon', 'Total', 'HPP', 'Laba kotor'],
                $q('SELECT invoice_no,sold_at,channel,status,payment_method,subtotal,discount_total,total,cogs_total,total-cogs_total FROM sales WHERE sold_at>=? AND sold_at<? ORDER BY sold_at', [$a, $b])],
            'products' => [['Produk', 'Qty terjual (satuan dasar)', 'Omzet', 'HPP', 'Laba'],
                array_map(fn($r) => [$r['name'], $r['base_qty_sold'], $r['revenue'], $r['cogs'], $r['profit']], $this->fin->profitByProduct($from, $to))],
            'expenses' => [['Tanggal', 'Kategori', 'Nominal', 'Catatan'],
                $q('SELECT e.spent_at,c.name,e.amount,e.note FROM expenses e LEFT JOIN expense_categories c ON c.id=e.expense_category_id WHERE e.deleted_at IS NULL AND e.spent_at BETWEEN ? AND ? ORDER BY e.spent_at', [$from, $to])],
            'purchases' => [['Tanggal', 'Supplier', 'Total', 'Catatan'],
                $q('SELECT p.purchased_at,s.name,p.total,p.note FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE p.purchased_at BETWEEN ? AND ? ORDER BY p.purchased_at', [$from, $to])],
            default => throw new InvalidArgumentException('Jenis laporan tidak dikenal'),
        };
    }
}
