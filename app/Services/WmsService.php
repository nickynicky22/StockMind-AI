<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;

use App\Core\Audit;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Logger;

/**
 * WmsService — opérations d'entrepôt.
 *
 * Les tâches physiques (PUTAWAY, PICK, PACK, SHIP, REPLENISH, CROSSDOCK, COUNT)
 * sont créées par les autres modules puis exécutées par les magasiniers.
 * Chaque validation de tâche produit les mouvements de stock correspondants :
 * la tâche est la couche d'exécution, StockService reste la source de vérité.
 */
final class WmsService
{
    // ==================================================================
    // TÂCHES
    // ==================================================================

    /** Crée une tâche d'entrepôt générique avec ses lignes. */
    public static function createTask(array $data, array $lines, ?int $userId): int
    {
        return Database::transaction(function () use ($data, $lines, $userId): int {
            // Cross-docking : à défaut d'emplacement fourni, la marchandise est
            // réorientée vers la zone de cross-docking, d'expédition ou de
            // colisage de l'entrepôt.
            if (strtoupper((string) $data['task_type']) === 'CROSSDOCK' && empty($data['to_location_id'])) {
                $defaut = Database::scalar(
                    "SELECT l.id FROM locations l JOIN zones z ON z.id = l.zone_id
                     WHERE l.warehouse_id = :wid AND l.is_active = 1 AND z.zone_type IN ('CROSSDOCK','SHIPPING','PACKING')
                     ORDER BY FIELD(z.zone_type, 'CROSSDOCK', 'SHIPPING', 'PACKING'), l.id LIMIT 1",
                    [':wid' => (int) $data['warehouse_id']]
                );
                if ($defaut !== null) {
                    $data['to_location_id'] = (int) $defaut;
                }
            }

            $reference = sprintf(
                '%s-%s-%05d',
                match (strtoupper((string) $data['task_type'])) {
                    'PUTAWAY'   => 'PUT',
                    'PICK'      => 'PCK',
                    'PACK'      => 'PAK',
                    'SHIP'      => 'SHP',
                    'REPLENISH' => 'REP',
                    'CROSSDOCK' => 'XDK',
                    'COUNT'     => 'CNT',
                    'TRANSFER'  => 'TRF',
                    default     => 'TSK',
                },
                date('ymd'),
                random_int(10000, 99999)
            );

            $taskId = Database::insert('warehouse_tasks', [
                'reference'        => $reference,
                'task_type'        => strtoupper((string) $data['task_type']),
                'warehouse_id'     => (int) $data['warehouse_id'],
                'status'           => 'PENDING',
                'priority'         => strtoupper((string) ($data['priority'] ?? 'NORMAL')),
                'assigned_to'      => $data['assigned_to'] ?? null,
                'assigned_at'      => isset($data['assigned_to']) ? now() : null,
                'due_at'           => $data['due_at'] ?? null,
                'source_type'      => strtoupper((string) ($data['source_type'] ?? 'MANUAL')),
                'source_id'        => $data['source_id'] ?? null,
                'source_reference' => $data['source_reference'] ?? null,
                'from_location_id' => $data['from_location_id'] ?? null,
                'to_location_id'   => $data['to_location_id'] ?? null,
                'total_lines'      => count($lines),
                'estimated_minutes' => $data['estimated_minutes'] ?? max(5, count($lines) * 2),
                'notes'            => $data['notes'] ?? null,
                'created_by'       => $userId,
            ]);

            foreach ($lines as $index => $line) {
                Database::insert('warehouse_task_lines', [
                    'task_id'          => $taskId,
                    'line_number'      => $index + 1,
                    'product_id'       => (int) $line['product_id'],
                    'variant_id'       => $line['variant_id'] ?? null,
                    'lot_id'           => $line['lot_id'] ?? null,
                    'from_location_id' => $line['from_location_id'] ?? ($data['from_location_id'] ?? null),
                    'to_location_id'   => $line['to_location_id'] ?? ($data['to_location_id'] ?? null),
                    'qty_expected'     => (float) ($line['qty_expected'] ?? 0),
                    'sequence_no'      => $line['sequence_no'] ?? ($index + 1),
                    'status'           => 'PENDING',
                    'notes'            => $line['notes'] ?? null,
                ]);
            }

            EventBus::emit('TASK_CREATED', [
                'task_id'   => $taskId,
                'reference' => $reference,
                'type'      => strtoupper((string) $data['task_type']),
                'lines'     => count($lines),
            ], 'warehouse_tasks', $taskId);

            return $taskId;
        });
    }

    /**
     * Crée la tâche de rangement (put-away) consécutive à une réception.
     *
     * @param array<int,float> $crossdockedByProduct quantités déjà réorientées en
     *        cross-docking, à retirer du rangement pour ne pas les manutentionner deux fois
     */
    public static function createPutawayTask(int $receiptId, string $receiptReference, int $warehouseId, int $fromLocationId, ?int $userId, array $crossdockedByProduct = []): int
    {
        $lines = Database::select(
            'SELECT grl.product_id, grl.lot_id, grl.qty_accepted, grl.suggested_location_id, grl.id
             FROM goods_receipt_lines grl
             WHERE grl.receipt_id = :rid AND grl.qty_accepted > 0',
            [':rid' => $receiptId]
        );

        if ($lines === []) {
            return 0;
        }

        $payload = [];
        foreach ($lines as $line) {
            $target = $line['suggested_location_id'] ?? PurchasingService::suggestPutawayLocation((int) $line['product_id'], $warehouseId);

            if ($target === null) {
                continue;
            }

            $qty = (float) $line['qty_accepted'];
            $productId = (int) $line['product_id'];
            if (!empty($crossdockedByProduct[$productId])) {
                $taken = min($qty, (float) $crossdockedByProduct[$productId]);
                $qty -= $taken;
                $crossdockedByProduct[$productId] -= $taken;
            }
            if ($qty <= 0.0001) {
                continue;
            }

            $payload[] = [
                'product_id'      => $productId,
                'lot_id'          => $line['lot_id'],
                'from_location_id' => $fromLocationId,
                'to_location_id'  => (int) $target,
                'qty_expected'    => $qty,
            ];
        }

        if ($payload === []) {
            return 0;
        }

        return self::createTask([
            'task_type'        => 'PUTAWAY',
            'warehouse_id'     => $warehouseId,
            'priority'         => 'HIGH',
            'source_type'      => 'GOODS_RECEIPT',
            'source_id'        => $receiptId,
            'source_reference' => $receiptReference,
            'from_location_id' => $fromLocationId,
            'notes'            => 'Rangement après réception ' . $receiptReference,
        ], $payload, $userId);
    }

    /**
     * Crée une tâche de prélèvement pour une commande client.
     *
     * Stratégie d'allocation (paramétrable dans les réglages) :
     *   FEFO — le lot dont l'expiration est la plus proche sort en premier (défaut) ;
     *   FIFO — le lot reçu le plus ancien sort en premier ;
     *   LIFO — le lot le plus récent sort en premier.
     */
    public static function createPickTask(int $orderId, array $allocation, int $warehouseId, ?int $userId, ?int $deliveryId = null): int
    {
        $lines = [];

        foreach ($allocation as $item) {
            $lines[] = [
                'product_id'      => (int) $item['product_id'],
                'variant_id'      => $item['variant_id'] ?? null,
                'lot_id'          => $item['lot_id'] ?? null,
                'from_location_id' => (int) $item['location_id'],
                'to_location_id'  => null,
                'qty_expected'    => (float) $item['quantity'],
            ];
        }

        if ($lines === []) {
            return 0;
        }

        // Ordonnancement par séquence de prélèvement pour limiter les déplacements
        usort($lines, static fn (array $a, array $b): int => $a['from_location_id'] <=> $b['from_location_id']);

        $order = Database::selectOne('SELECT reference, priority FROM sales_orders WHERE id = :id', [':id' => $orderId]);

        return self::createTask([
            'task_type'        => 'PICK',
            'warehouse_id'     => $warehouseId,
            'priority'         => strtoupper((string) ($order['priority'] ?? 'NORMAL')),
            'source_type'      => 'SALES_ORDER',
            'source_id'        => $orderId,
            'source_reference' => $order['reference'] ?? null,
            'estimated_minutes' => max(5, count($lines) * 3),
            'notes'            => 'Préparation commande ' . ($order['reference'] ?? $orderId)
                                 . ($deliveryId !== null ? ' — livraison #' . $deliveryId : ''),
        ], $lines, $userId);
    }

    /** Assigne une tâche à un opérateur. */
    public static function assign(int $taskId, int $userId): bool
    {
        $updated = Database::update('warehouse_tasks', [
            'assigned_to' => $userId,
            'assigned_at' => now(),
            'status'      => 'ASSIGNED',
        ], "id = :id AND status IN ('PENDING','ASSIGNED')", [':id' => $taskId]);

        if ($updated > 0) {
            EventBus::emit('TASK_ASSIGNED', ['task_id' => $taskId, 'user_id' => $userId], 'warehouse_tasks', $taskId);
        }

        return $updated > 0;
    }

    /** Démarre une tâche. */
    public static function start(int $taskId): bool
    {
        return Database::update('warehouse_tasks', [
            'status'     => 'IN_PROGRESS',
            'started_at' => now(),
        ], "id = :id AND status IN ('PENDING','ASSIGNED')", [':id' => $taskId]) > 0;
    }

    /**
     * Valide l'exécution d'une ligne de tâche et produit le mouvement de stock.
     *
     * @param array $data qty_done, location_id réel, scanner_code, condition
     */
    public static function completeLine(int $lineId, array $data): array
    {
        return Database::transaction(function () use ($lineId, $data): array {
            $line = Database::selectOne(
                'SELECT wl.*, wt.task_type, wt.warehouse_id, wt.reference AS task_reference,
                        wt.source_type, wt.source_id, wt.source_reference
                 FROM warehouse_task_lines wl
                 JOIN warehouse_tasks wt ON wt.id = wl.task_id
                 WHERE wl.id = :id FOR UPDATE',
                [':id' => $lineId]
            );

            if ($line === null) {
                throw BusinessException::notFound("Ligne de tâche #{$lineId} introuvable.");
            }
            if ($line['status'] === 'PICKED' || $line['status'] === 'PLACED') {
                throw BusinessException::conflict('Cette ligne a déjà été traitée.');
            }

            $qtyDone = round((float) ($data['qty_done'] ?? $line['qty_expected']), 4);

            if ($qtyDone <= 0) {
                throw BusinessException::invalid('La quantité traitée doit être supérieure à zéro.');
            }

            // Le magasinier peut corriger l'emplacement réel constaté
            $targetLocation = isset($data['to_location_id']) ? (int) $data['to_location_id'] : (int) ($line['to_location_id'] ?? 0);
            $sourceLocation = isset($data['from_location_id']) ? (int) $data['from_location_id'] : (int) ($line['from_location_id'] ?? 0);

            $short = max(0.0, (float) $line['qty_expected'] - $qtyDone);
            $lineStatus = $short > 0 ? 'SHORT' : (in_array($line['task_type'], ['PICK', 'SHIP'], true) ? 'PICKED' : 'PLACED');

            $context = [
                'source_type'      => $line['source_type'],
                'source_id'        => $line['source_id'],
                'source_reference' => $line['source_reference'],
                'lot_id'           => $line['lot_id'],
            ];

            switch ($line['task_type']) {
                case 'PUTAWAY':
                    if ($sourceLocation === 0 || $targetLocation === 0) {
                        throw BusinessException::conflict('Emplacements source et destination requis pour le rangement.');
                    }
                    StockService::putaway((int) $line['product_id'], $sourceLocation, $targetLocation, $qtyDone, $context);
                    break;

                case 'PICK':
                    // Le prélèvement déplace physiquement la marchandise de son
                    // emplacement vers la zone de colisage. Si l'entrepôt n'en
                    // dispose pas (site configuré sur mesure), on se rabat sur
                    // la zone d'expédition puis, à défaut, on laisse la
                    // marchandise sur son emplacement : une lacune
                    // d'implantation ne doit jamais bloquer une préparation en
                    // cours. La quantité reste réservée, donc non prélevable
                    // une seconde fois.
                    $destination = $targetLocation > 0
                        ? $targetLocation
                        : (self::locationByZoneType((int) $line['warehouse_id'], 'PACKING')
                            ?? self::locationByZoneType((int) $line['warehouse_id'], 'SHIPPING')
                            ?? 0);

                    if ($destination > 0 && $destination !== $sourceLocation) {
                        StockService::applyMovement([
                            'movement_type'    => 'PICK',
                            'product_id'       => (int) $line['product_id'],
                            'from_location_id' => $sourceLocation,
                            'to_location_id'   => $destination,
                            'quantity'         => $qtyDone,
                            'lot_id'           => $line['lot_id'],
                            'source_type'      => $line['source_type'],
                            'source_id'        => $line['source_id'],
                            'source_reference' => $line['source_reference'],
                            'reason_label'     => 'Prélèvement commande ' . $line['source_reference'],
                        ]);
                    } else {
                        Logger::warning('Prélèvement sans déplacement : aucune zone de colisage ou d\'expédition', [
                            'ligne'      => (int) $line['id'],
                            'entrepot'   => (int) $line['warehouse_id'],
                            'emplacement' => $sourceLocation,
                        ]);
                    }
                    break;

                case 'PACK':
                    // Le colisage ne change pas le stock : il change son état
                    StockService::applyMovement([
                        'movement_type'    => 'RESERVATION',
                        'product_id'       => (int) $line['product_id'],
                        'from_location_id' => $sourceLocation ?: $targetLocation,
                        'quantity'         => $qtyDone,
                        'lot_id'           => $line['lot_id'],
                        'source_type'      => $line['source_type'],
                        'source_id'        => $line['source_id'],
                        'source_reference' => $line['source_reference'],
                        'reason_label'     => 'Colisage commande ' . $line['source_reference'],
                    ]);
                    break;

                case 'SHIP':
                    StockService::applyMovement([
                        'movement_type'    => 'SHIPMENT',
                        'product_id'       => (int) $line['product_id'],
                        'from_location_id' => $sourceLocation,
                        'quantity'         => $qtyDone,
                        'lot_id'           => $line['lot_id'],
                        'source_type'      => 'SALES_ORDER',
                        'source_id'        => $line['source_id'],
                        'source_reference' => $line['source_reference'],
                        'reason_label'     => 'Expédition commande ' . $line['source_reference'],
                    ]);
                    break;

                case 'REPLENISH':
                    if ($sourceLocation === 0 || $targetLocation === 0) {
                        throw BusinessException::conflict('Emplacements source et destination requis pour le réapprovisionnement.');
                    }
                    StockService::applyMovement([
                        'movement_type'    => 'REPLENISH_OUT',
                        'product_id'       => (int) $line['product_id'],
                        'from_location_id' => $sourceLocation,
                        'quantity'         => $qtyDone,
                        'lot_id'           => $line['lot_id'],
                        'reason_label'     => 'Réapprovisionnement zone de prélèvement',
                    ]);
                    StockService::applyMovement([
                        'movement_type'    => 'REPLENISH_IN',
                        'product_id'       => (int) $line['product_id'],
                        'to_location_id'   => $targetLocation,
                        'quantity'         => $qtyDone,
                        'lot_id'           => $line['lot_id'],
                        'reason_label'     => 'Réapprovisionnement zone de prélèvement',
                    ]);
                    break;

                case 'CROSSDOCK':
                    // Transfert réel : sortie de l'emplacement d'origine (zone de
                    // réception ou stock), puis entrée dans la zone d'expédition.
                    // Sans la sortie, la marchandise serait comptée deux fois.
                    $destination = $targetLocation > 0
                        ? $targetLocation
                        : (self::locationByZoneType((int) $line['warehouse_id'], 'CROSSDOCK')
                            ?? self::locationByZoneType((int) $line['warehouse_id'], 'SHIPPING')
                            ?? self::locationByZoneType((int) $line['warehouse_id'], 'PACKING'));
                    if ($destination === null || $destination <= 0) {
                        throw BusinessException::conflict('Aucune zone d’expédition pour le cross-docking dans cet entrepôt.');
                    }
                    $movementLotId = $line['lot_id'] !== null ? (int) $line['lot_id'] : null;
                    if ($sourceLocation <= 0) {
                        // Tâche créée sans origine : on prend la ligne de stock
                        // disponible (emplacement et lot réels) de l'entrepôt.
                        $source = self::crossdockSource(
                            (int) $line['product_id'],
                            (int) $line['warehouse_id'],
                            $movementLotId,
                            $qtyDone
                        );
                        if ($source === null) {
                            throw BusinessException::conflict('Aucun stock disponible pour le cross-docking de ce produit.');
                        }
                        $sourceLocation = $source['location_id'];
                        $movementLotId = $source['lot_id'];
                    }
                    if ($sourceLocation !== $destination) {
                        StockService::applyMovement([
                            'movement_type'    => 'TRANSFER_OUT',
                            'product_id'       => (int) $line['product_id'],
                            'from_location_id' => $sourceLocation,
                            'quantity'         => $qtyDone,
                            'lot_id'           => $movementLotId,
                            'source_type'      => 'TRANSFER',
                            'source_id'        => $line['source_id'],
                            'source_reference' => $line['source_reference'],
                            'reason_label'     => 'Cross-docking : sortie vers expédition',
                        ]);
                    }
                    StockService::applyMovement([
                        'movement_type'    => 'CROSSDOCK',
                        'product_id'       => (int) $line['product_id'],
                        'to_location_id'   => $destination,
                        'quantity'         => $qtyDone,
                        'lot_id'           => $movementLotId,
                        'source_type'      => 'TRANSFER',
                        'source_id'        => $line['source_id'],
                        'source_reference' => $line['source_reference'],
                        'reason_label'     => 'Cross-docking : réorientation directe vers expédition',
                    ]);
                    $targetLocation = $destination;
                    break;

                case 'COUNT':
                    $expected = (float) $line['qty_expected'];
                    $variance = round($qtyDone - $expected, 4);

                    if (abs($variance) > 0.0001) {
                        StockService::adjust(
                            (int) $line['product_id'],
                            $sourceLocation ?: $targetLocation,
                            abs($variance),
                            $variance > 0 ? 'IN' : 'OUT',
                            'Écart constaté lors du comptage de la tâche ' . $line['task_reference'],
                            ['reason_code' => 'TASK_COUNT', 'allow_negative' => true]
                        );
                    }
                    break;

                default:
                    throw BusinessException::invalid("Type de tâche non supporté : {$line['task_type']}");
            }

            Database::update('warehouse_task_lines', [
                'qty_done'     => $qtyDone,
                'qty_short'    => $short,
                'status'       => $lineStatus,
                'scanner_code' => $data['scanner_code'] ?? null,
                'to_location_id' => $targetLocation > 0 ? $targetLocation : $line['to_location_id'],
                'completed_at' => now(),
                'notes'        => $data['notes'] ?? $line['notes'],
            ], 'id = :id', [':id' => $lineId]);

            self::refreshTaskStatus((int) $line['task_id']);

            return [
                'ok'       => true,
                'status'   => $lineStatus,
                'qty_done' => $qtyDone,
                'qty_short' => $short,
                'task_id'  => (int) $line['task_id'],
            ];
        });
    }

    /** Clôture une tâche complète. */
    public static function completeTask(int $taskId, ?int $minutes = null): array
    {
        $task = Database::selectOne(
            'SELECT wt.*, TIMESTAMPDIFF(MINUTE, wt.started_at, NOW()) AS duree
             FROM warehouse_tasks wt WHERE wt.id = :id',
            [':id' => $taskId]
        );
        if ($task === null) {
            throw BusinessException::notFound("Tâche #{$taskId} introuvable.");
        }

        $remaining = (int) Database::scalar(
            "SELECT COUNT(*) FROM warehouse_task_lines WHERE task_id = :id AND status = 'PENDING'",
            [':id' => $taskId]
        );

        $status = $remaining > 0 ? 'PARTIAL' : 'COMPLETED';

        Database::update('warehouse_tasks', [
            'status'       => $status,
            'completed_at' => now(),
            'actual_minutes' => $minutes ?? (int) ($task['duree'] ?? 0),
        ], 'id = :id', [':id' => $taskId]);

        if ($status === 'COMPLETED') {
            EventBus::emit('TASK_COMPLETED', [
                'task_id'   => $taskId,
                'reference' => $task['reference'],
                'type'      => $task['task_type'],
                'minutes'   => $minutes ?? (int) ($task['duree'] ?? 0),
            ], 'warehouse_tasks', $taskId);

            Audit::log('TASK_COMPLETE', 'warehouse_tasks', (string) $taskId, "Tâche {$task['reference']} terminée", 'wms', 'INFO');
        }

        return ['ok' => true, 'status' => $status, 'lignes_restantes' => $remaining];
    }

    /** Recalcule l'état d'une tâche d'après ses lignes. */
    private static function refreshTaskStatus(int $taskId): void
    {
        $stats = Database::selectOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status IN ('PICKED','PLACED') THEN 1 ELSE 0 END) AS traitees,
                    SUM(CASE WHEN status = 'SHORT' THEN 1 ELSE 0 END) AS courtes
             FROM warehouse_task_lines WHERE task_id = :id",
            [':id' => $taskId]
        );

        $total = (int) ($stats['total'] ?? 0);
        $done  = (int) ($stats['traitees'] ?? 0) + (int) ($stats['courtes'] ?? 0);

        Database::update('warehouse_tasks', [
            'status'          => $done === 0 ? 'IN_PROGRESS' : ($done >= $total ? 'COMPLETED' : 'PARTIAL'),
            'completed_lines' => $done,
            'completed_at'    => $done >= $total ? now() : null,
        ], 'id = :id', [':id' => $taskId]);
    }

    // ==================================================================
    // ALLOCATION DE STOCK (stratégie FIFO / FEFO / LIFO)
    // ==================================================================

    /**
     * Détermine les emplacements et lots à prélever pour servir une quantité.
     *
     * @return array<int,array{product_id:int,lot_id:?int,location_id:int,quantity:float,expiry_date:?string}>
     */
    public static function allocate(int $productId, float $quantity, int $warehouseId, ?string $strategy = null): array
    {
        $strategy = strtoupper($strategy ?? (string) (Database::scalar(
            "SELECT setting_value FROM settings WHERE setting_key = 'wms.pick_strategy'"
        ) ?? 'FEFO'));

        $orderBy = match ($strategy) {
            'FIFO' => 'lo.received_date IS NULL, lo.received_date ASC, lo.expiry_date IS NULL, lo.expiry_date ASC',
            'LIFO' => 'lo.received_date DESC, l.id DESC',
            // FEFO par défaut : le lot dont l'expiration est la plus proche d'abord,
            // puis les produits sans lot (non périssables)
            default => 'lo.expiry_date IS NULL, lo.expiry_date ASC, (si.qty_on_hand - si.qty_reserved - si.qty_blocked) DESC',
        };

        $candidates = Database::select(
            "SELECT si.location_id, si.lot_id, si.qty_on_hand, si.qty_reserved, si.qty_blocked,
                    (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS disponible,
                    lo.expiry_date, lo.received_date, lo.status AS lot_status, l.is_pickable, l.is_blocked
             FROM stock_items si
             JOIN locations l ON l.id = si.location_id
             LEFT JOIN lots lo ON lo.id = si.lot_id
             WHERE si.product_id = :pid AND si.warehouse_id = :wid
               AND (si.qty_on_hand - si.qty_reserved - si.qty_blocked) > 0
               AND l.is_pickable = 1 AND l.is_blocked = 0
               AND (lo.id IS NULL OR (lo.status IN ('AVAILABLE','QUARANTINE') AND (lo.expiry_date IS NULL OR lo.expiry_date >= CURDATE())))
             ORDER BY {$orderBy}",
            [':pid' => $productId, ':wid' => $warehouseId]
        );

        $allocation = [];
        $remaining  = $quantity;

        foreach ($candidates as $candidate) {
            if ($remaining <= 0.0001) {
                break;
            }

            $take = min($remaining, (float) $candidate['disponible']);
            if ($take <= 0) {
                continue;
            }

            $allocation[] = [
                'product_id'  => $productId,
                'lot_id'      => $candidate['lot_id'] !== null ? (int) $candidate['lot_id'] : null,
                'location_id' => (int) $candidate['location_id'],
                'quantity'    => round($take, 4),
                'expiry_date' => $candidate['expiry_date'],
                'strategie'   => $strategy,
            ];

            $remaining -= $take;
        }

        return $allocation;
    }

    /** Quantité réellement allouable dans un entrepôt. */
    public static function allocatableQuantity(int $productId, int $warehouseId): float
    {
        return (float) Database::scalar(
            'SELECT COALESCE(SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked), 0)
             FROM stock_items si
             JOIN locations l ON l.id = si.location_id
             LEFT JOIN lots lo ON lo.id = si.lot_id
             WHERE si.product_id = :pid AND si.warehouse_id = :wid
               AND l.is_pickable = 1 AND l.is_blocked = 0
               AND (lo.id IS NULL OR (lo.status IN ("AVAILABLE","QUARANTINE") AND (lo.expiry_date IS NULL OR lo.expiry_date >= CURDATE())))',
            [':pid' => $productId, ':wid' => $warehouseId]
        );
    }

    // ==================================================================
    // RÉAPPROVISIONNEMENT & CROSS-DOCKING
    // ==================================================================

    /**
     * Réapprovisionne la zone de prélèvement depuis le stock de réserve.
     * Déclenché lorsque la zone de picking passe sous son seuil.
     */
    public static function replenishmentNeeds(int $warehouseId, float $threshold = 20): array
    {
        // MySQL en préparation native n'autorise pas la réutilisation d'un même
        // paramètre nommé : chaque occurrence porte donc son propre marqueur.
        return Database::select(
            "SELECT p.id AS product_id, p.sku, p.name,
                    COALESCE(pick.qty, 0) AS qty_picking,
                    COALESCE(reserve.qty, 0) AS qty_reserve,
                    p.reorder_point
             FROM products p
             LEFT JOIN (
                SELECT si.product_id, SUM(si.qty_on_hand) AS qty
                FROM stock_items si
                JOIN locations l ON l.id = si.location_id
                JOIN zones z ON z.id = l.zone_id
                WHERE si.warehouse_id = :wid_pick AND z.zone_type = 'PICKING'
                GROUP BY si.product_id
             ) pick ON pick.product_id = p.id
             LEFT JOIN (
                SELECT si.product_id, SUM(si.qty_on_hand) AS qty
                FROM stock_items si
                JOIN locations l ON l.id = si.location_id
                JOIN zones z ON z.id = l.zone_id
                WHERE si.warehouse_id = :wid_reserve AND z.zone_type = 'STORAGE'
                GROUP BY si.product_id
             ) reserve ON reserve.product_id = p.id
             WHERE p.is_active = 1
               AND COALESCE(pick.qty, 0) < (p.reorder_point * :ratio)
               AND COALESCE(reserve.qty, 0) > 0
             ORDER BY COALESCE(pick.qty, 0) ASC
             LIMIT 50",
            [
                ':wid_pick'    => $warehouseId,
                ':wid_reserve' => $warehouseId,
                ':ratio'       => $threshold / 100,
            ]
        );
    }

    /** Crée les tâches de réapprovisionnement pour un entrepôt. */
    public static function createReplenishmentTasks(int $warehouseId, ?int $userId): int
    {
        $needs = self::replenishmentNeeds($warehouseId);
        $created = 0;

        $pickingZone = Database::scalar(
            "SELECT l.id FROM locations l JOIN zones z ON z.id = l.zone_id
             WHERE l.warehouse_id = :wid AND z.zone_type = 'PICKING' AND l.is_active = 1 LIMIT 1",
            [':wid' => $warehouseId]
        );

        if ($pickingZone === null) {
            return 0;
        }

        foreach ($needs as $need) {
            $quantity = max(1.0, (float) $need['reorder_point'] * 0.5);
            $reserve  = Database::selectOne(
                "SELECT si.location_id, (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS dispo
                 FROM stock_items si
                 JOIN locations l ON l.id = si.location_id
                 JOIN zones z ON z.id = l.zone_id
                 WHERE si.product_id = :pid AND si.warehouse_id = :wid AND z.zone_type = 'STORAGE'
                   AND (si.qty_on_hand - si.qty_reserved - si.qty_blocked) > 0
                 ORDER BY si.qty_on_hand DESC LIMIT 1",
                [':pid' => (int) $need['product_id'], ':wid' => $warehouseId]
            );

            if ($reserve === null) {
                continue;
            }

            $taskId = self::createTask([
                'task_type'    => 'REPLENISH',
                'warehouse_id' => $warehouseId,
                'priority'     => 'NORMAL',
                'source_type'  => 'REPLENISHMENT',
                'notes'        => sprintf(
                    'Réapprovisionnement zone de prélèvement : stock picking %s, seuil %s',
                    qty((float) $need['qty_picking']),
                    qty((float) $need['reorder_point'] * 0.2)
                ),
            ], [[
                'product_id'       => (int) $need['product_id'],
                'from_location_id' => (int) $reserve['location_id'],
                'to_location_id'   => (int) $pickingZone,
                'qty_expected'     => min($quantity, (float) $reserve['dispo']),
            ]], $userId);

            if ($taskId > 0) {
                EventBus::emit('REPLENISHMENT_TRIGGERED', [
                    'task_id'    => $taskId,
                    'product_id' => (int) $need['product_id'],
                    'warehouse_id' => $warehouseId,
                ], 'warehouse_tasks', $taskId);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Identifie les opportunités de cross-docking encore ouvertes : une
     * réception récente (30 jours) contient une quantité acceptée d'un produit
     * attendu par une commande client, et aucune tâche de cross-docking n'a
     * encore été créée pour ce couple réception/produit. Le cross-docking
     * automatique crée la tâche dès la réception lorsque le réglage
     * wms.crossdock_enabled est actif.
     */
    public static function crossdockOpportunities(int $warehouseId): array
    {
        return Database::select(
            "SELECT DISTINCT grl.product_id, p.sku, p.name, gr.id AS receipt_id, gr.reference AS receipt_reference,
                    grl.qty_accepted, so.id AS order_id, so.reference AS order_reference,
                    sol.qty_backordered, c.name AS customer_name
             FROM goods_receipt_lines grl
             JOIN goods_receipts gr ON gr.id = grl.receipt_id
             JOIN products p ON p.id = grl.product_id
             JOIN sales_order_lines sol ON sol.product_id = grl.product_id AND sol.qty_backordered > 0
             JOIN sales_orders so ON so.id = sol.sales_order_id
             LEFT JOIN customers c ON c.id = so.customer_id
             WHERE gr.warehouse_id = :wid
               AND gr.status IN ('IN_PROGRESS','PENDING_CONTROL','COMPLETED')
               AND grl.qty_accepted > 0
               AND gr.receipt_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND so.status NOT IN ('CANCELLED','DELIVERED')
               AND NOT EXISTS (
                   SELECT 1 FROM warehouse_tasks wt
                   JOIN warehouse_task_lines wl ON wl.task_id = wt.id
                   WHERE wt.task_type = 'CROSSDOCK'
                     AND wt.source_type = 'GOODS_RECEIPT'
                     AND wt.source_id = gr.id
                     AND wl.product_id = grl.product_id
               )
             ORDER BY so.priority DESC, so.order_date ASC
             LIMIT 30",
            [':wid' => $warehouseId]
        );
    }

    // ==================================================================
    // CONSULTATION
    // ==================================================================

    /** File de tâches d'un entrepôt, avec libellés enrichis. */
    public static function tasks(array $filters, int $page = 1, int $perPage = 30): array
    {
        $query = \App\Core\QueryBuilder::table('warehouse_tasks', 't')
            ->select([
                't.id', 't.reference', 't.task_type', 't.status', 't.priority', 't.warehouse_id',
                // source_id accompagne source_type/source_reference : sans lui, la
                // liste ne permet pas de rejoindre le document d'origine (commande,
                // réception…) alors que le détail, lui, l'expose.
                't.assigned_to', 't.source_type', 't.source_id', 't.source_reference', 't.total_lines',
                't.completed_lines', 't.due_at', 't.created_at', 't.started_at', 't.completed_at',
                't.notes',
            ])
            ->filterEqual('t.status', $filters['status'] ?? null)
            ->filterEqual('t.task_type', $filters['task_type'] ?? null)
            ->filterEqual('t.warehouse_id', $filters['warehouse_id'] ?? null)
            ->filterEqual('t.assigned_to', $filters['assigned_to'] ?? null)
            ->searchable(['t.reference', 't.source_reference'])
            ->search($filters['search'] ?? null)
            ->orderBy("FIELD(t.priority,'URGENT','HIGH','NORMAL','LOW')", 'ASC')
            ->orderBy('t.created_at', 'ASC');

        $result = $query->paginate($page, $perPage);

        if ($result['data'] === []) {
            return $result;
        }

        $warehouseIds = array_values(array_unique(array_filter(array_column($result['data'], 'warehouse_id'))));
        $userIds      = array_values(array_unique(array_filter(array_column($result['data'], 'assigned_to'))));

        $warehouses = [];
        if ($warehouseIds !== []) {
            foreach (Database::select(
                'SELECT id, code, name FROM warehouses WHERE id IN (' . implode(',', array_map('intval', $warehouseIds)) . ')'
            ) as $row) {
                $warehouses[(int) $row['id']] = $row;
            }
        }

        $users = [];
        if ($userIds !== []) {
            foreach (Database::select(
                'SELECT id, username, first_name, last_name FROM users WHERE id IN (' . implode(',', array_map('intval', $userIds)) . ')'
            ) as $row) {
                $users[(int) $row['id']] = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: $row['username'];
            }
        }

        foreach ($result['data'] as &$row) {
            $row['warehouse_code'] = $warehouses[(int) ($row['warehouse_id'] ?? 0)]['code'] ?? null;
            $row['warehouse_name'] = $warehouses[(int) ($row['warehouse_id'] ?? 0)]['name'] ?? null;
            $row['assigned_name']  = $users[(int) ($row['assigned_to'] ?? 0)] ?? null;
            $row['progression']    = (int) $row['total_lines'] > 0
                ? round((int) $row['completed_lines'] / (int) $row['total_lines'] * 100, 0)
                : 0;
        }
        unset($row);

        return $result;
    }

    /** Charge utile complète d'une tâche (pour l'écran d'exécution). */
    public static function taskDetail(int $taskId): ?array
    {
        $task = Database::selectOne(
            'SELECT t.*, w.code AS warehouse_code, w.name AS warehouse_name
             FROM warehouse_tasks t
             JOIN warehouses w ON w.id = t.warehouse_id
             WHERE t.id = :id',
            [':id' => $taskId]
        );

        if ($task === null) {
            return null;
        }

        $task['lignes'] = Database::select(
            'SELECT wl.*, p.sku, p.name AS product_name, p.barcode,
                    lf.code AS from_location_code, lt.code AS to_location_code,
                    lo.lot_number, lo.expiry_date
             FROM warehouse_task_lines wl
             JOIN products p ON p.id = wl.product_id
             LEFT JOIN locations lf ON lf.id = wl.from_location_id
             LEFT JOIN locations lt ON lt.id = wl.to_location_id
             LEFT JOIN lots lo ON lo.id = wl.lot_id
             WHERE wl.task_id = :id
             ORDER BY wl.sequence_no, wl.id',
            [':id' => $taskId]
        );

        return $task;
    }

    /** Indicateurs d'activité de l'entrepôt (30 derniers jours). */
    public static function dashboard(?int $warehouseId = null): array
    {
        // Filtre appliqué de façon homogène avec l'alias « t » sur toutes les requêtes
        $filterSql = $warehouseId !== null ? ' AND t.warehouse_id = :wid' : '';
        $params    = $warehouseId !== null ? [':wid' => $warehouseId] : [];

        return [
            'par_type' => Database::select(
                "SELECT t.task_type,
                        COUNT(*) AS total,
                        SUM(CASE WHEN t.status IN ('PENDING','ASSIGNED','IN_PROGRESS','PARTIAL') THEN 1 ELSE 0 END) AS en_cours,
                        SUM(CASE WHEN t.status = 'COMPLETED' THEN 1 ELSE 0 END) AS terminees,
                        ROUND(AVG(CASE WHEN t.status = 'COMPLETED' THEN t.actual_minutes END), 1) AS duree_moyenne
                 FROM warehouse_tasks t
                 WHERE t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) {$filterSql}
                 GROUP BY t.task_type ORDER BY total DESC",
                $params
            ),
            'en_attente' => (int) Database::scalar(
                "SELECT COUNT(*) FROM warehouse_tasks t WHERE t.status IN ('PENDING','ASSIGNED') {$filterSql}",
                $params
            ),
            'en_cours' => (int) Database::scalar(
                "SELECT COUNT(*) FROM warehouse_tasks t WHERE t.status IN ('IN_PROGRESS','PARTIAL') {$filterSql}",
                $params
            ),
            'urgentes' => (int) Database::scalar(
                "SELECT COUNT(*) FROM warehouse_tasks t
                 WHERE t.priority = 'URGENT' AND t.status NOT IN ('COMPLETED','CANCELLED') {$filterSql}",
                $params
            ),
            'par_operateur' => Database::select(
                "SELECT u.username, u.first_name, u.last_name,
                        COUNT(t.id) AS taches,
                        SUM(CASE WHEN t.status = 'COMPLETED' THEN 1 ELSE 0 END) AS terminees,
                        ROUND(AVG(t.actual_minutes), 1) AS duree_moyenne
                 FROM warehouse_tasks t
                 JOIN users u ON u.id = t.assigned_to
                 WHERE t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) {$filterSql}
                 GROUP BY u.id, u.username, u.first_name, u.last_name
                 ORDER BY taches DESC",
                $params
            ),
            'tendance' => Database::select(
                "SELECT DATE(t.created_at) AS jour, COUNT(*) AS creees,
                        SUM(CASE WHEN t.status = 'COMPLETED' THEN 1 ELSE 0 END) AS terminees
                 FROM warehouse_tasks t
                 WHERE t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) {$filterSql}
                 GROUP BY DATE(t.created_at) ORDER BY jour",
                $params
            ),
        ];
    }

    /**
     * Ligne de stock source d'un cross-docking sans origine explicite :
     * emplacement et lot réels à déplacer, avec disponible suffisant.
     *
     * @return array{location_id:int,lot_id:?int}|null
     */
    private static function crossdockSource(int $productId, int $warehouseId, ?int $lotId, float $qtyDone): ?array
    {
        $sql = "SELECT si.location_id, si.lot_id,
                       (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS dispo
                FROM stock_items si
                JOIN locations l ON l.id = si.location_id
                WHERE si.product_id = :pid AND si.warehouse_id = :wid
                  AND si.variant_id IS NULL AND l.is_blocked = 0
                  AND (si.qty_on_hand - si.qty_reserved - si.qty_blocked) > 0";
        $params = [':pid' => $productId, ':wid' => $warehouseId];
        if ($lotId !== null) {
            $sql .= ' AND si.lot_id = :lid';
            $params[':lid'] = $lotId;
        }
        $sql .= ' ORDER BY ((si.qty_on_hand - si.qty_reserved - si.qty_blocked) >= :q1) DESC,
                           (si.qty_on_hand - si.qty_reserved - si.qty_blocked) DESC, si.location_id ASC
                  LIMIT 1';
        $params[':q1'] = $qtyDone;

        $row = Database::selectOne($sql, $params);

        return $row === null ? null : [
            'location_id' => (int) $row['location_id'],
            'lot_id'      => $row['lot_id'] !== null ? (int) $row['lot_id'] : null,
        ];
    }

    private static function locationByZoneType(int $warehouseId, string $zoneType): ?int
    {
        $id = Database::scalar(
            "SELECT l.id FROM locations l
             JOIN zones z ON z.id = l.zone_id
             WHERE l.warehouse_id = :wid AND z.zone_type = :type AND l.is_active = 1
             ORDER BY l.id LIMIT 1",
            [':wid' => $warehouseId, ':type' => $zoneType]
        );

        return $id === null ? null : (int) $id;
    }
}
