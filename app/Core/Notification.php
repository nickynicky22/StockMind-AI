<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Notification — diffusion des alertes vers les utilisateurs.
 *
 * Le canal IN_APP est toujours disponible. Les canaux EMAIL, SMS et WEBHOOK
 * sont préparés : ils sont journalisés et pourront être branchés sur un
 * fournisseur externe sans modifier les appelants.
 */
final class Notification
{
    public static function push(
        int $userId,
        string $title,
        string $message,
        string $priority = 'NORMAL',
        ?int $alertId = null,
        ?string $actionUrl = null,
        string $channel = 'IN_APP'
    ): int {
        $id = Database::insert('notifications', [
            'user_id'    => $userId,
            'alert_id'   => $alertId,
            'title'      => mb_substr($title, 0, 190),
            'message'    => $message,
            'channel'    => $channel,
            'priority'   => in_array($priority, ['LOW', 'NORMAL', 'HIGH', 'CRITICAL'], true) ? $priority : 'NORMAL',
            'is_read'    => 0,
            'action_url' => $actionUrl,
            'sent_at'    => gmdate('Y-m-d H:i:s'),
        ]);

        if ($channel !== 'IN_APP') {
            self::dispatchExternal($channel, $userId, $title, $message);
        }

        return $id;
    }

    /** Diffuse une notification à tous les porteurs d'un rôle. */
    public static function pushToRole(string $roleCode, string $title, string $message, string $priority = 'NORMAL'): int
    {
        $users = Database::select(
            'SELECT DISTINCT u.id FROM users u
             JOIN user_roles ur ON ur.user_id = u.id
             JOIN roles r ON r.id = ur.role_id
             WHERE r.code = :code AND u.is_active = 1 AND u.deleted_at IS NULL',
            [':code' => $roleCode]
        );

        $count = 0;
        foreach ($users as $user) {
            self::push((int) $user['id'], $title, $message, $priority);
            $count++;
        }
        return $count;
    }

    /** Notifications d'un utilisateur. */
    public static function forUser(int $userId, bool $unreadOnly = false, int $limit = 50): array
    {
        $sql = 'SELECT id, title, message, channel, priority, is_read, action_url, created_at
                FROM notifications WHERE user_id = :uid';
        $params = [':uid' => $userId];

        if ($unreadOnly) {
            $sql .= ' AND is_read = 0';
        }

        $sql .= ' ORDER BY created_at DESC LIMIT ' . max(1, min($limit, 200));

        return Database::select($sql, $params);
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0',
            [':uid' => $userId]
        );
    }

    public static function markRead(int $notificationId, int $userId): bool
    {
        return Database::update(
            'notifications',
            ['is_read' => 1, 'read_at' => gmdate('Y-m-d H:i:s')],
            'id = :id AND user_id = :uid',
            [':id' => $notificationId, ':uid' => $userId]
        ) > 0;
    }

    public static function markAllRead(int $userId): int
    {
        return Database::update(
            'notifications',
            ['is_read' => 1, 'read_at' => gmdate('Y-m-d H:i:s')],
            'user_id = :uid AND is_read = 0',
            [':uid' => $userId]
        );
    }

    /**
     * Point d'extension pour les canaux externes.
     * Aucun envoi réel n'est effectué tant qu'un fournisseur n'est pas configuré :
     * l'intention est journalisée pour rester auditable.
     */
    private static function dispatchExternal(string $channel, int $userId, string $title, string $message): void
    {
        $user = Database::selectOne('SELECT email, phone FROM users WHERE id = :id', [':id' => $userId]);

        if ($channel === 'EMAIL' && !empty($user['email'])) {
            \App\Services\MailService::send(
                (string) $user['email'],
                $title,
                $message
            );
            return;
        }

        Logger::info('Notification externe en attente de fournisseur', [
            'channel' => $channel,
            'user_id' => $userId,
            'has_email' => !empty($user['email']),
            'has_phone' => !empty($user['phone']),
            'title'   => $title,
        ]);
    }
}
