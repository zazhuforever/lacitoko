<?php
declare(strict_types=1);
namespace LaciToko\Services;

final class Csv
{
    /** CSV UTF-8 ber-BOM (terbaca benar di Excel). Sel berawalan = + - @ diberi tanda ' untuk mencegah formula injection. */
    public static function encode(array $headers, array $rows): string
    {
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\xEF\xBB\xBF");
        $safe = static fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
        fputcsv($f, $headers, ',', '"', '');
        foreach ($rows as $r) { fputcsv($f, array_map($safe, array_values($r)), ',', '"', ''); }
        rewind($f);
        return (string)stream_get_contents($f);
    }
}
