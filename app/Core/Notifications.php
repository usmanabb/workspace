<?php

declare(strict_types=1);

final class Notifications
{
    public static function create(PDO $pdo, int $userId, string $type, string $title, string $message = '', string $link = ''): void
    {
        if ($userId < 1) return;
        if (!preg_match('/^[a-z0-9_.-]{1,50}$/', $type)) throw new InvalidArgumentException('Invalid notification type.');
        $q = $pdo->prepare('INSERT INTO notifications(user_id,notification_type,title,message,link,created_at) VALUES(?,?,?,?,?,?)');
        $q->execute([$userId, $type, mb_substr($title, 0, 200), mb_substr($message, 0, 1000), mb_substr($link, 0, 255), date('Y-m-d H:i:s')]);
    }

    public static function unreadCount(PDO $pdo, int $userId): int
    {
        $q = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL');
        $q->execute([$userId]);
        return (int) $q->fetchColumn();
    }

    public static function recent(PDO $pdo, int $userId, int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));
        $q = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT ' . $limit);
        $q->execute([$userId]);
        return $q->fetchAll();
    }
}
