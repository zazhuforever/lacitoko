<?php
declare(strict_types=1);
namespace LaciToko\Services;

use PDO;

final class NotificationService
{
    public function __construct(private PDO $db) {}

    public function create(string $type, string $title, ?string $body = null, ?string $refType = null, ?int $refId = null): int
    {
        $this->db->prepare('INSERT INTO notifications (type,title,body,ref_type,ref_id) VALUES (?,?,?,?,?)')
            ->execute([$type, $title, $body, $refType, $refId]);
        return (int)$this->db->lastInsertId();
    }

    public function unreadCount(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM notifications WHERE read_at IS NULL')->fetchColumn();
    }

    /** @return array<int,array<string,mixed>> */
    public function list(bool $unreadOnly = false, int $limit = 50, int $offset = 0): array
    {
        $st = $this->db->prepare('SELECT * FROM notifications ' . ($unreadOnly ? 'WHERE read_at IS NULL ' : '') . 'ORDER BY id DESC LIMIT ? OFFSET ?');
        $st->bindValue(1, max(1, min($limit, 200)), PDO::PARAM_INT);
        $st->bindValue(2, max(0, $offset), PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public function markRead(int $id): void
    {
        $this->db->prepare('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=?')->execute([$id]);
    }

    public function markAllRead(): void
    {
        $this->db->exec('UPDATE notifications SET read_at=NOW() WHERE read_at IS NULL');
    }
}
