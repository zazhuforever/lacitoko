<?php
declare(strict_types=1);
namespace LaciToko\Services;

/** Transaksi DB yang mendukung nested: bila sudah di dalam transaksi, ikut transaksi itu. */
trait Transactional
{
    private function tx(callable $fn): mixed
    {
        if ($this->db->inTransaction()) {
            return $fn();
        }
        $this->db->beginTransaction();
        try {
            $r = $fn();
            $this->db->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
