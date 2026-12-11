<?php
declare(strict_types=1);

namespace App\Core;

/**
 * EventBus — architecture événementielle.
 *
 * Chaque opération métier importante produit un événement persisté :
 *   PRODUCT_CREATED, STOCK_RECEIVED, STOCK_MOVED, STOCK_RESERVED,
 *   STOCK_RELEASED, STOCK_ADJUSTED, ORDER_CREATED, ORDER_SHIPPED,
 *   PRODUCT_EXPIRED, ANOMALY_DETECTED, FORECAST_UPDATED, SUPPLIER_DELAYED...
 *
 * Les écouteurs permettent de brancher notifications, automatisations,
 * analytics et IA sans coupler les modules entre eux.
 */
final class EventBus
{
    /** Catalogue officiel des événements (documentation + validation). */
    public const CATALOG = [
        // Référentiel
        'PRODUCT_CREATED', 'PRODUCT_UPDATED', 'PRODUCT_DELETED', 'PRODUCT_PRICE_CHANGED',
        'SUPPLIER_CREATED', 'SUPPLIER_UPDATED', 'SUPPLIER_SCORE_UPDATED', 'SUPPLIER_DELAYED',
        'CUSTOMER_CREATED', 'CUSTOMER_UPDATED',

        // Stock
        'STOCK_RECEIVED', 'STOCK_PUTAWAY', 'STOCK_MOVED', 'STOCK_TRANSFERRED',
        'STOCK_RESERVED', 'STOCK_RELEASED', 'STOCK_ADJUSTED', 'STOCK_SCRAPPED',
        'STOCK_BLOCKED', 'STOCK_UNBLOCKED', 'STOCK_LOW', 'STOCK_OUT', 'STOCK_OVERSTOCK',
        'INVENTORY_STARTED', 'INVENTORY_COUNTED', 'INVENTORY_VALIDATED', 'INVENTORY_VARIANCE',

        // Achats
        'PURCHASE_REQUEST_CREATED', 'PURCHASE_REQUEST_APPROVED', 'PURCHASE_REQUEST_REJECTED',
        'PURCHASE_ORDER_CREATED', 'PURCHASE_ORDER_PENDING_APPROVAL', 'PURCHASE_ORDER_APPROVED',
        'PURCHASE_ORDER_SENT', 'PURCHASE_ORDER_ACKNOWLEDGED', 'PURCHASE_ORDER_RECEIVED',
        'PURCHASE_ORDER_CLOSED', 'PURCHASE_ORDER_CANCELLED', 'PURCHASE_ORDER_DISPUTED',
        'GOODS_RECEIPT_CREATED', 'GOODS_RECEIPT_CONTROLLED',
        'RECEIPT_GAP_DETECTED',

        // Ventes
        'ORDER_CREATED', 'ORDER_CONFIRMED', 'ORDER_RESERVED', 'ORDER_PICKED', 'ORDER_PACKED',
        'ORDER_SHIPPED', 'ORDER_DELIVERED', 'ORDER_CANCELLED', 'ORDER_BACKORDERED',
        'RETURN_REQUESTED', 'RETURN_RECEIVED', 'RETURN_PROCESSED',

        // Produit (cycle de vie)
        'PRODUCT_EXPIRED',

        // WMS
        'TASK_CREATED', 'TASK_ASSIGNED', 'TASK_COMPLETED', 'REPLENISHMENT_TRIGGERED',

        // Intelligence
        'ALERT_CREATED', 'ANOMALY_DETECTED', 'ANOMALY_STATUS_CHANGED', 'FORECAST_UPDATED', 'RECOMMENDATION_CREATED',
        'DECISION_PENDING', 'DECISION_APPROVED', 'DECISION_REJECTED', 'DECISION_EXECUTED',
        'SIMULATION_COMPLETED', 'KPI_SNAPSHOT_CREATED',

        // Système
        'USER_LOGIN', 'USER_CREATED', 'SETTINGS_UPDATED',
    ];

    /** @var array<string,array<int,callable>> */
    private static array $listeners = [];

    private static int $dispatched = 0;

    /**
     * Enregistre un écouteur pour UN type d'événement précis.
     *
     * Un écouteur ciblé ne doit jamais être branché sur le joker « * » :
     * il serait alors déclenché par tous les événements et appliquerait son
     * message à des cas qui ne le concernent pas (c'était la cause du message
     * « Rupture de stock détectée » recopié sur chaque avertissement).
     */
    public static function listen(string $eventType, callable $listener): void
    {
        self::$listeners[strtoupper($eventType)][] = $listener;
    }

    /**
     * Enregistre un écouteur pour TOUS les événements (observabilité globale).
     * À réserver aux traitements réellement transverses (journalisation,
     * métriques) : l'écouteur reçoit alors le type réel en premier argument.
     */
    public static function listenAll(callable $listener): void
    {
        self::$listeners['*'][] = $listener;
    }

    /**
     * Émet un événement : persistance puis notification des écouteurs.
     *
     * @param string $type          Type d'événement (voir CATALOG)
     * @param array  $payload       Données de l'événement
     * @param string $aggregateType Type d'agrégat concerné
     * @param int|null $aggregateId Identifiant de l'agrégat
     * @param string $severity      DEBUG | INFO | NOTICE | WARNING | ERROR | CRITICAL
     */
    public static function emit(
        string $type,
        array $payload = [],
        string $aggregateType = '',
        ?int $aggregateId = null,
        string $severity = 'INFO'
    ): void {
        $type = strtoupper($type);

        if (!in_array($type, self::CATALOG, true)) {
            Logger::warning("Événement hors catalogue émis : {$type}", ['payload' => array_keys($payload)]);
        }

        self::$dispatched++;

        try {
            Database::insert('events', [
                'event_type'     => substr($type, 0, 60),
                'aggregate_type' => $aggregateType !== '' ? substr($aggregateType, 0, 60) : null,
                'aggregate_id'   => $aggregateId,
                'payload'        => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}',
                'severity'       => $severity,
                'processed'      => 0,
                'user_id'        => Auth::id(),
                'occurred_at'    => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Logger::error("Persistance d'événement impossible", ['type' => $type, 'error' => $e->getMessage()]);
        }

        foreach (self::$listeners[$type] ?? [] as $listener) {
            self::safely($listener, $type, $payload);
        }
        foreach (self::$listeners['*'] ?? [] as $listener) {
            self::safely($listener, $type, $payload);
        }
    }

    private static function safely(callable $listener, string $type, array $payload): void
    {
        try {
            $listener($type, $payload);
        } catch (\Throwable $e) {
            // Un écouteur défaillant ne doit jamais interrompre l'opération métier
            Logger::error("Écouteur d'événement en échec", [
                'type'  => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Journal des événements (écran de supervision temps réel). */
    public static function recent(int $limit = 100, ?string $type = null): array
    {
        $sql = 'SELECT e.id, e.event_type, e.aggregate_type, e.aggregate_id, e.payload, e.severity,
                       e.processed, e.occurred_at, u.username
                FROM events e
                LEFT JOIN users u ON u.id = e.user_id';

        $params = [];
        if ($type !== null && $type !== '') {
            $sql .= ' WHERE e.event_type = :type';
            $params[':type'] = $type;
        }

        $sql .= ' ORDER BY e.id DESC LIMIT ' . max(1, min($limit, 500));

        return Database::select($sql, $params);
    }

    /** Comptage des événements par type sur une période. */
    public static function statistics(int $days = 7): array
    {
        $since = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        return [
            'by_type' => Database::select(
                'SELECT event_type, COUNT(*) AS total FROM events WHERE occurred_at >= :since GROUP BY event_type ORDER BY total DESC LIMIT 20',
                [':since' => $since]
            ),
            'by_day' => Database::select(
                'SELECT DATE(occurred_at) AS jour, COUNT(*) AS total FROM events WHERE occurred_at >= :since GROUP BY DATE(occurred_at) ORDER BY jour',
                [':since' => $since]
            ),
            'total'  => (int) Database::scalar('SELECT COUNT(*) FROM events WHERE occurred_at >= :since', [':since' => $since]),
            'errors' => (int) Database::scalar(
                "SELECT COUNT(*) FROM events WHERE occurred_at >= :since AND severity IN ('ERROR','CRITICAL')",
                [':since' => $since]
            ),
        ];
    }

    public static function dispatchedCount(): int
    {
        return self::$dispatched;
    }
}
