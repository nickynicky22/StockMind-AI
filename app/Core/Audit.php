<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Audit — journalisation des actions sensibles.
 *
 * Répond à l'exigence de traçabilité : « Qui a fait quoi, quand, sur quelle
 * donnée et dans quel contexte ? ». Le journal est en écriture seule côté
 * application : aucune route ne permet de le modifier ou de le supprimer.
 */
final class Audit
{
    /**
     * Enregistre une entrée d'audit.
     *
     * @param string      $action      CREATE, UPDATE, DELETE, LOGIN, APPROVE, EXPORT, AI_QUERY...
     * @param string      $entityType  Table ou entité concernée
     * @param string|null $entityId    Identifiant de l'entité
     * @param string|null $label       Libellé lisible pour l'humain
     * @param string      $module      Module fonctionnel
     * @param string      $severity    INFO | NOTICE | WARNING | CRITICAL
     */
    public static function log(
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?string $label = null,
        string $module = 'general',
        string $severity = 'INFO',
        ?array $before = null,
        ?array $after = null,
        ?array $context = null
    ): void {
        try {
            $user = Auth::check() ? Auth::user() : null;

            Database::insert('audit_log', [
                'user_id'      => $user['id'] ?? null,
                'username'     => $user['username'] ?? 'anonyme',
                'action'       => strtoupper(substr($action, 0, 60)),
                'entity_type'  => substr($entityType, 0, 80),
                'entity_id'    => $entityId !== null ? substr($entityId, 0, 60) : null,
                'entity_label' => $label !== null ? mb_substr($label, 0, 255) : null,
                'module'       => substr($module, 0, 40),
                'severity'     => $severity,
                'before_state' => $before !== null ? self::encode($before) : null,
                'after_state'  => $after !== null ? self::encode($after) : null,
                'context'      => $context !== null ? self::encode($context) : null,
                'ip_address'   => self::ip(),
                'user_agent'   => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'reference'    => self::reference(),
            ]);
        } catch (\Throwable $e) {
            // Le journal ne doit jamais faire échouer une opération métier
            Logger::error("Écriture d'audit impossible", ['error' => $e->getMessage(), 'action' => $action]);
        }
    }

    /** Trace un refus d'accès (tentative d'élévation de privilèges). */
    public static function denied(string $permission, string $route): void
    {
        self::log(
            'ACCESS_DENIED',
            'permissions',
            null,
            "Accès refusé à « {$permission} »",
            'security',
            'WARNING',
            null,
            null,
            ['permission' => $permission, 'route' => $route]
        );
    }

    /** Trace une connexion échouée au niveau applicatif. */
    public static function loginFailed(string $username, string $reason): void
    {
        self::log(
            'LOGIN_FAILED',
            'users',
            null,
            "Échec de connexion pour « {$username} »",
            'auth',
            'WARNING',
            null,
            null,
            ['reason' => $reason]
        );
    }

    /**
     * Compare deux états et ne conserve que les champs modifiés.
     * Évite de stocker des snapshots complets inutiles.
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            if ((string) $old !== (string) $value) {
                $changes[$key] = ['avant' => $old, 'apres' => $value];
            }
        }
        return $changes;
    }

    /** Enregistre une modification avec le détail des champs changés. */
    public static function updated(
        string $entityType,
        string $entityId,
        string $label,
        string $module,
        array $before,
        array $after
    ): void {
        $changes = self::diff($before, $after);
        if ($changes === []) {
            return;
        }
        $beforeDiff = [];
        $afterDiff  = [];
        foreach ($changes as $k => $c) {
            $beforeDiff[$k] = $c['avant'];
            $afterDiff[$k]  = $c['apres'];
        }
        self::log('UPDATE', $entityType, $entityId, $label, $module, 'INFO', $beforeDiff, $afterDiff, $changes);
    }

    /**
     * Historique d'une entité donnée (écran de traçabilité).
     */
    public static function history(string $entityType, string $entityId, int $limit = 50): array
    {
        return Database::select(
            'SELECT id, username, action, entity_label, module, severity, before_state, after_state,
                    context, ip_address, reference, created_at
             FROM audit_log
             WHERE entity_type = :type AND entity_id = :id
             ORDER BY created_at DESC, id DESC
             LIMIT ' . max(1, min($limit, 500)),
            [':type' => $entityType, ':id' => $entityId]
        );
    }

    /** Recherche transversale dans le journal. */
    public static function search(array $filters, int $page = 1, int $perPage = 50): array
    {
        $query = QueryBuilder::table('audit_log', 'a')
            ->select([
                'a.id', 'a.username', 'a.action', 'a.entity_type', 'a.entity_id', 'a.entity_label',
                'a.module', 'a.severity', 'a.before_state', 'a.after_state', 'a.context',
                'a.ip_address', 'a.reference', 'a.created_at',
            ])
            ->searchable(['a.username', 'a.entity_label', 'a.entity_type', 'a.reference'])
            ->search($filters['search'] ?? null)
            ->filterEqual('a.action', $filters['action'] ?? null)
            ->filterEqual('a.module', $filters['module'] ?? null)
            ->filterEqual('a.severity', $filters['severity'] ?? null)
            ->filterEqual('a.entity_type', $filters['entity_type'] ?? null)
            ->filterDateRange('a.created_at', $filters['date_from'] ?? null, $filters['date_to'] ?? null)
            ->orderBy('a.created_at', 'DESC');

        if (!empty($filters['user_id'])) {
            $query->filterEqual('a.user_id', (int) $filters['user_id']);
        }

        return $query->paginate($page, $perPage);
    }

    /** Statistiques du journal pour le tableau de bord sécurité. */
    public static function statistics(int $days = 30): array
    {
        $since = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        return [
            'by_action'   => Database::select(
                'SELECT action, COUNT(*) AS total FROM audit_log WHERE created_at >= :since GROUP BY action ORDER BY total DESC LIMIT 12',
                [':since' => $since]
            ),
            'by_severity' => Database::select(
                'SELECT severity, COUNT(*) AS total FROM audit_log WHERE created_at >= :since GROUP BY severity',
                [':since' => $since]
            ),
            'by_user'     => Database::select(
                'SELECT username, COUNT(*) AS total FROM audit_log WHERE created_at >= :since GROUP BY username ORDER BY total DESC LIMIT 10',
                [':since' => $since]
            ),
            'by_day'      => Database::select(
                'SELECT DATE(created_at) AS jour, COUNT(*) AS total FROM audit_log WHERE created_at >= :since GROUP BY DATE(created_at) ORDER BY jour',
                [':since' => $since]
            ),
            'denied'      => (int) Database::scalar(
                "SELECT COUNT(*) FROM audit_log WHERE action = 'ACCESS_DENIED' AND created_at >= :since",
                [':since' => $since]
            ),
        ];
    }

    private static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }

    private static function ip(): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $header) {
            $value = $_SERVER[$header] ?? null;
            if (is_string($value) && $value !== '') {
                return substr(trim(explode(',', $value)[0]), 0, 45);
            }
        }
        return '0.0.0.0';
    }

    /** Référence courte et unique pour retrouver une entrée dans les journaux. */
    private static function reference(): string
    {
        return 'AUD-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
