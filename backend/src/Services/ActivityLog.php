<?php
declare(strict_types=1);
namespace LaciToko\Services;

use PDO;

final class ActivityLog
{
    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $detail */
    public function log(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, array $detail = [], ?string $ip = null): void
    {
        $this->db->prepare('INSERT INTO activity_logs (user_id,action,entity_type,entity_id,detail,ip) VALUES (?,?,?,?,?,?)')
            ->execute([$userId, $action, $entityType, $entityId, $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null, $ip]);
    }
}
