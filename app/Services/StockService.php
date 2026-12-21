<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\QueryBuilder;

/**
 * StockService — cœur du système de gestion de stock.
 *
 * Toute modification de quantité passe par applyMovement() qui garantit, dans
 * une transaction et sous verrou de ligne :
 *   1. la cohérence de stock_items,
 *   2. l'écriture du mouvement correspondant dans stock_movements,
 *   3. la traçabilité complète (qui, quoi, quand, d'où, vers où, pourquoi),
 *   4. l'émission de l'événement métier associé.
 *
 * Aucune quantité ne doit être modifiée directement en base par un module.
 */
final class StockService
{
    /** Types de mouvement qui augmentent le stock physique. */
    private const INBOUND = [
        'RECEIPT', 'TRANSFER_IN', 'ADJUSTMENT_IN', 'RETURN_IN', 'PRODUCTION', 'PUTAWAY',
        'INVENTORY_GAIN', 'CROSSDOCK', 'REPLENISH_IN',
    ];

    /** Types de mouvement qui diminuent le stock physique. */
    private const OUTBOUND = [
        'SHIPMENT', 'TRANSFER_OUT', 'ADJUSTMENT_OUT', 'SCRAP', 'PICK',
        'INVENTORY_LOSS', 'REPLENISH_OUT',
    ];

    // ==================================================================
    // PRIMITIVE CENTRALE
    // ==================================================================

    /**
     * Applique un mouvement de stock de façon atomique.
     *
     * @param array $data {
     *   movement_type: string,
     *   product_id: int,
     *   quantity: float,
     *   variant_id?, lot_id?, serial_id?,
     *   from_location_id?, to_location_id?,
     *   unit_cost?, source_type?, source_id?, source_reference?,
     *   reason_code?, reason_label?, notes?, performed_at?, quantity_before?, quantity_after?
     * }
     * @return array{id:int,reference:string,before:float,after:float}
     */
    public static function applyMovement(array $data): array
    {
        $type     = strtoupper((string) $data['movement_type']);
        $quantity = round((float) $data['quantity'], 4);

        if ($quantity <= 0) {
            throw BusinessException::invalid('La quantité du mouvement doit être strictement positive.');
        }

        $isInbound  = in_array($type, self::INBOUND, true);
        $isOutbound = in_array($type, self::OUTBOUND, true);

        if (!$isInbound && !$isOutbound) {
            // Mouvements non physiques (réservation, blocage) : traités séparément
            return self::applyStateMovement($data);
        }

        $locationId = $isInbound
            ? ($data['to_location_id'] ?? null)
            : ($data['from_location_id'] ?? null);

        if ($locationId === null) {
            throw BusinessException::invalid("Localisation requise pour le mouvement {$type}.");
        }

        $productId = (int) $data['product_id'];
        $variantId = isset($data['variant_id']) ? (int) $data['variant_id'] : null;
        $lotId     = isset($data['lot_id']) ? (int) $data['lot_id'] : null;

        // Vérification du stock disponible avant toute sortie
        if ($isOutbound && empty($data['allow_negative'])) {
            $available = self::availableAt($productId, (int) $locationId, $variantId, $lotId);
            if ($available < $quantity - 0.0001) {
                $product = Database::selectOne('SELECT sku, name FROM products WHERE id = :id', [':id' => $productId]);
                throw BusinessException::conflict(sprintf(
                    'Stock insuffisant pour « %s » (%s). Disponible : %s, demandé : %s.',
                    $product['name'] ?? "produit #{$productId}",
                    $product['sku'] ?? '—',
                    number_format($available, 3, ',', ' '),
                    number_format($quantity, 3, ',', ' ')
                ));
            }
        }

        return Database::transaction(function () use ($data, $type, $quantity, $productId, $variantId, $lotId, $locationId, $isInbound): array {
            $location = self::lockLocation((int) $locationId);

            if ($location === null) {
                throw BusinessException::notFound("Emplacement #{$locationId} introuvable.");
            }

            if ((int) $location['is_blocked'] === 1) {
                throw BusinessException::conflict(
                    "L'emplacement {$location['code']} est bloqué : " . ($location['block_reason'] ?? 'raison non précisée')
                );
            }

            $item = self::lockStockItem($productId, $variantId, $lotId, (int) $locationId);

            if ($item === null) {
                $itemId = Database::insert('stock_items', [
                    'product_id'    => $productId,
                    'variant_id'    => $variantId,
                    'lot_id'        => $lotId,
                    'location_id'   => (int) $locationId,
                    'warehouse_id'  => (int) $location['warehouse_id'],
                    'qty_on_hand'   => 0,
                    'qty_reserved'  => 0,
                    'qty_blocked'   => 0,
                    'unit_cost'     => (float) ($data['unit_cost'] ?? 0),
                ]);
                $item = self::lockStockItem($productId, $variantId, $lotId, (int) $locationId);
                if ($item === null) {
                    throw BusinessException::conflict('Création de la ligne de stock impossible.');
                }
                $item['id'] = $itemId;
            }

            $before = (float) $item['qty_on_hand'];
            $after  = $isInbound ? $before + $quantity : $before - $quantity;

            if ($after < -0.0001 && empty($data['allow_negative'])) {
                throw BusinessException::conflict('Le mouvement rendrait le stock négatif.');
            }

            $update = [
                'qty_on_hand'      => round($after, 4),
                'last_movement_at' => $data['performed_at'] ?? now(),
            ];

            // Le coût unitaire suit la méthode de valorisation
            if ($isInbound && isset($data['unit_cost']) && (float) $data['unit_cost'] > 0) {
                $update['unit_cost'] = self::blendedCost($item, (float) $data['unit_cost'], $quantity, $type);
            }

            Database::update('stock_items', $update, 'id = :id', [':id' => $item['id']]);

            $unitCost = (float) ($update['unit_cost'] ?? $item['unit_cost'] ?? 0);

            $movementId = self::insertMovement([
                'movement_type'     => $type,
                'direction'         => $isInbound ? 'IN' : 'OUT',
                'product_id'        => $productId,
                'variant_id'        => $variantId,
                'lot_id'            => $lotId,
                'serial_id'         => $data['serial_id'] ?? null,
                'from_location_id'  => $data['from_location_id'] ?? null,
                'to_location_id'    => $data['to_location_id'] ?? null,
                'from_warehouse_id' => $isInbound ? null : (int) $location['warehouse_id'],
                'to_warehouse_id'   => $isInbound ? (int) $location['warehouse_id'] : null,
                'quantity'          => $quantity,
                'quantity_before'   => $before,
                'quantity_after'    => $after,
                'unit_cost'         => $unitCost,
                'source_type'       => $data['source_type'] ?? 'MANUAL',
                'source_id'         => $data['source_id'] ?? null,
                'source_reference'  => $data['source_reference'] ?? null,
                'reason_code'       => $data['reason_code'] ?? null,
                'reason_label'      => $data['reason_label'] ?? null,
                'notes'             => $data['notes'] ?? null,
                'performed_at'      => $data['performed_at'] ?? now(),
            ]);

            EventBus::emit(
                self::eventForType($type),
                [
                    'movement_id' => $movementId,
                    'product_id'  => $productId,
                    'location_id' => (int) $locationId,
                    'warehouse_id' => (int) $location['warehouse_id'],
                    'quantity'    => $quantity,
                    'before'      => $before,
                    'after'       => $after,
                    'source'      => $data['source_reference'] ?? null,
                ],
                'stock_movements',
                $movementId,
                'INFO'
            );

            return [
                'id'        => $movementId,
                'reference' => (string) Database::scalar('SELECT reference FROM stock_movements WHERE id = :id', [':id' => $movementId]),
                'before'    => $before,
                'after'     => $after,
            ];
        });
    }

    /** Mouvements d'état : réservation, libération, blocage (sans impact sur le physique). */
    private static function applyStateMovement(array $data): array
    {
        $type     = strtoupper((string) $data['movement_type']);
        $quantity = round((float) $data['quantity'], 4);
        $productId = (int) $data['product_id'];

        $locationId = (int) ($data['from_location_id'] ?? $data['to_location_id'] ?? 0);
        if ($locationId === 0) {
            throw BusinessException::invalid("Localisation requise pour le mouvement {$type}.");
        }

        return Database::transaction(function () use ($data, $type, $quantity, $productId, $locationId): array {
            $location = self::lockLocation($locationId);
            if ($location === null) {
                throw BusinessException::notFound("Emplacement #{$locationId} introuvable.");
            }

            $item = self::lockStockItem($productId, $data['variant_id'] ?? null, $data['lot_id'] ?? null, $locationId);
            if ($item === null) {
                throw BusinessException::conflict('Aucune ligne de stock correspondante.');
            }

            $before = (float) $item['qty_reserved'];
            $blocked = (float) $item['qty_blocked'];
            $onHand  = (float) $item['qty_on_hand'];

            $update = [];
            $after  = $before;

            switch ($type) {
                case 'RESERVATION':
                    if ($before + $quantity > $onHand - $blocked + 0.0001) {
                        throw BusinessException::conflict(sprintf(
                            'Réservation impossible : %s disponible(s) seulement.',
                            number_format(max(0, $onHand - $before - $blocked), 3, ',', ' ')
                        ));
                    }
                    $after = $before + $quantity;
                    $update['qty_reserved'] = round($after, 4);
                    break;

                case 'RELEASE':
                    $after = max(0, $before - $quantity);
                    $update['qty_reserved'] = round($after, 4);
                    break;

                case 'BLOCK':
                    if ($quantity > $onHand - $blocked + 0.0001) {
                        throw BusinessException::conflict('Blocage impossible : quantité supérieure au stock physique.');
                    }
                    $update['qty_blocked'] = round($blocked + $quantity, 4);
                    break;

                case 'UNBLOCK':
                    $update['qty_blocked'] = round(max(0, $blocked - $quantity), 4);
                    break;

                default:
                    throw BusinessException::invalid("Type de mouvement non supporté : {$type}");
            }

            Database::update('stock_items', $update, 'id = :id', [':id' => $item['id']]);

            $movementId = self::insertMovement([
                'movement_type'     => $type,
                'direction'         => 'NEUTRAL',
                'product_id'        => $productId,
                'variant_id'        => $data['variant_id'] ?? null,
                'lot_id'            => $data['lot_id'] ?? null,
                'from_location_id'  => $type === 'RELEASE' ? null : $locationId,
                'to_location_id'    => $type === 'RELEASE' ? $locationId : null,
                'from_warehouse_id' => (int) $location['warehouse_id'],
                'quantity'          => $quantity,
                'quantity_before'   => $before,
                'quantity_after'    => $after,
                'unit_cost'         => (float) $item['unit_cost'],
                'source_type'       => $data['source_type'] ?? 'MANUAL',
                'source_id'         => $data['source_id'] ?? null,
                'source_reference'  => $data['source_reference'] ?? null,
                'reason_label'      => $data['reason_label'] ?? null,
                'performed_at'      => $data['performed_at'] ?? now(),
            ]);

            EventBus::emit(
                match ($type) {
                    'RESERVATION' => 'STOCK_RESERVED',
                    'RELEASE'     => 'STOCK_RELEASED',
                    'BLOCK'       => 'STOCK_BLOCKED',
                    'UNBLOCK'     => 'STOCK_UNBLOCKED',
                    default       => 'STOCK_ADJUSTED',
                },
                [
                    'movement_id' => $movementId,
                    'product_id'  => $productId,
                    'quantity'    => $quantity,
                    'location_id' => $locationId,
                ],
                'stock_movements',
                $movementId
            );

            return ['id' => $movementId, 'reference' => 'MV-' . $movementId, 'before' => $before, 'after' => $after];
        });
    }

    // ==================================================================
    // OPÉRATIONS MÉTIER
    // ==================================================================

    /** Entrée de stock (réception, retour, production). */
    public static function receive(array $data): array
    {
        return self::applyMovement(array_merge($data, [
            'movement_type'    => $data['movement_type'] ?? 'RECEIPT',
            'to_location_id'   => $data['location_id'] ?? $data['to_location_id'] ?? null,
            'unit_cost'        => $data['unit_cost'] ?? null,
        ]));
    }

    /**
     * Rangement (put-away) : déplacement d'une zone de réception vers un
     * emplacement de stockage. Génère deux mouvements liés.
     */
    public static function putaway(int $productId, int $fromLocationId, int $toLocationId, float $quantity, array $context = []): array
    {
        return Database::transaction(function () use ($productId, $fromLocationId, $toLocationId, $quantity, $context): array {
            $out = self::applyMovement([
                'movement_type'     => 'TRANSFER_OUT',
                'product_id'        => $productId,
                'from_location_id'  => $fromLocationId,
                'quantity'          => $quantity,
                'source_type'       => $context['source_type'] ?? 'GOODS_RECEIPT',
                'source_id'         => $context['source_id'] ?? null,
                'source_reference'  => $context['source_reference'] ?? null,
                'reason_label'      => 'Sortie zone de réception',
                'lot_id'            => $context['lot_id'] ?? null,
            ]);

            $in = self::applyMovement([
                'movement_type'     => 'PUTAWAY',
                'product_id'        => $productId,
                'to_location_id'    => $toLocationId,
                'quantity'          => $quantity,
                'unit_cost'         => $context['unit_cost'] ?? 0,
                'source_type'       => $context['source_type'] ?? 'GOODS_RECEIPT',
                'source_id'         => $context['source_id'] ?? null,
                'source_reference'  => $context['source_reference'] ?? null,
                'reason_label'      => 'Rangement en emplacement de stockage',
                'lot_id'            => $context['lot_id'] ?? null,
            ]);

            EventBus::emit('STOCK_PUTAWAY', [
                'product_id' => $productId,
                'from'       => $fromLocationId,
                'to'         => $toLocationId,
                'quantity'   => $quantity,
            ], 'stock_movements', (int) $in['id']);

            return ['out' => $out, 'in' => $in];
        });
    }

    /** Transfert entre entrepôts ou emplacements. */
    public static function transfer(array $data): array
    {
        $productId = (int) ($data['product_id'] ?? 0);
        $fromId    = (int) ($data['from_location_id'] ?? 0);
        $toId      = (int) ($data['to_location_id'] ?? 0);
        $quantity  = round((float) ($data['quantity'] ?? 0), 4);
        $reason    = trim((string) ($data['reason'] ?? $data['reason_label'] ?? 'Transfert manuel'));

        if ($productId <= 0) {
            throw BusinessException::invalid('Produit requis pour le transfert.');
        }
        if ($fromId <= 0 || $toId <= 0) {
            throw BusinessException::invalid('Emplacements de départ et d’arrivée requis pour le transfert.');
        }
        if ($fromId === $toId) {
            throw BusinessException::invalid('Les emplacements de départ et d’arrivée doivent être différents.');
        }
        if ($quantity <= 0) {
            throw BusinessException::invalid('La quantité du transfert doit être strictement positive.');
        }
        if ($reason === '') {
            $reason = 'Transfert manuel';
        }

        return Database::transaction(function () use ($productId, $fromId, $toId, $quantity, $reason, $data): array {
            $base = [
                'product_id'       => $productId,
                'variant_id'       => $data['variant_id'] ?? null,
                'lot_id'           => $data['lot_id'] ?? null,
                'from_location_id' => $fromId,
                'to_location_id'   => $toId,
                'quantity'         => $quantity,
                'reason_code'      => 'TRANSFER',
                'reason_label'     => $reason,
                'notes'            => $data['notes'] ?? null,
                'source_type'      => 'TRANSFER',
            ];

            // Sortie de l'emplacement d'origine (contrôle de disponibilité inclus).
            $sortie = self::applyMovement(array_merge($base, ['movement_type' => 'TRANSFER_OUT']));
            // Entrée dans l'emplacement de destination.
            $entree = self::applyMovement(array_merge($base, ['movement_type' => 'TRANSFER_IN']));

            Audit::log(
                'STOCK_TRANSFER',
                'stock_items',
                (string) $productId,
                'Transfert de ' . qty($quantity) . " vers emplacement #{$toId} — {$reason}",
                'stock',
                'INFO',
                null,
                ['product_id' => $productId, 'from_location_id' => $fromId, 'to_location_id' => $toId, 'quantity' => $quantity]
            );

            return [
                'transfer_id'   => (string) ($data['reference'] ?? ''),
                'movement_out'  => $sortie['id'] ?? null,
                'movement_in'   => $entree['id'] ?? null,
                'from_location_id' => $fromId,
                'to_location_id'   => $toId,
                'quantity'      => $quantity,
            ];
        });
    }

    /** Ajustement manuel avec motif obligatoire. */
    public static function adjust(int $productId, int $locationId, float $quantity, string $direction, string $reason, array $options = []): array
    {
        if (trim($reason) === '') {
            throw BusinessException::invalid('Un motif est obligatoire pour tout ajustement de stock.');
        }

        $movement = self::applyMovement([
            'movement_type'    => $direction === 'IN' ? 'ADJUSTMENT_IN' : 'ADJUSTMENT_OUT',
            'product_id'       => $productId,
            'location_id'      => $locationId,
            'from_location_id' => $direction === 'OUT' ? $locationId : null,
            'to_location_id'   => $direction === 'IN' ? $locationId : null,
            'quantity'         => abs($quantity),
            'reason_label'     => $reason,
            'reason_code'      => $options['reason_code'] ?? 'MANUAL_ADJUSTMENT',
            'notes'            => $options['notes'] ?? null,
            'source_type'      => 'ADJUSTMENT',
            'allow_negative'   => $options['allow_negative'] ?? false,
            'unit_cost'        => $options['unit_cost'] ?? null,
        ]);

        Audit::log(
            'STOCK_ADJUST',
            'stock_items',
            (string) $productId,
            "Ajustement {$direction} de " . qty($quantity) . " — {$reason}",
            'stock',
            'WARNING',
            null,
            ['direction' => $direction, 'quantity' => $quantity, 'reason' => $reason],
            ['movement_id' => $movement['id'], 'location_id' => $locationId]
        );

        return $movement;
    }

    /** Réservation de stock pour une commande client. */
    public static function reserve(int $productId, int $locationId, float $quantity, array $context = []): int
    {
        $reference = $context['reference'] ?? self::reference('RES');

        $reservationId = Database::insert('stock_reservations', [
            'reference'        => $reference,
            'product_id'       => $productId,
            'variant_id'       => $context['variant_id'] ?? null,
            'lot_id'           => $context['lot_id'] ?? null,
            'location_id'      => $locationId,
            'warehouse_id'     => (int) (Database::scalar('SELECT warehouse_id FROM locations WHERE id = :id', [':id' => $locationId]) ?? 0),
            'quantity'         => $quantity,
            'source_type'      => $context['source_type'] ?? 'SALES_ORDER',
            'source_id'        => $context['source_id'] ?? null,
            'source_reference' => $context['source_reference'] ?? null,
            'status'           => 'ACTIVE',
            'expires_at'       => $context['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+' . Config::int('SALES_RESERVATION_TTL', 72) . ' hours')),
            'created_by'       => Auth::id(),
        ]);

        self::applyMovement([
            'movement_type'  => 'RESERVATION',
            'product_id'     => $productId,
            'from_location_id' => $locationId,
            'quantity'       => $quantity,
            'source_type'    => $context['source_type'] ?? 'SALES_ORDER',
            'source_id'      => $reservationId,
            'source_reference' => $reference,
            'reason_label'   => 'Réservation de stock',
            'variant_id'     => $context['variant_id'] ?? null,
            'lot_id'         => $context['lot_id'] ?? null,
        ]);

        return $reservationId;
    }

    /** Libération d'une réservation. */
    public static function releaseReservation(int $reservationId, float $quantity, string $mode = 'RELEASED'): void
    {
        Database::transaction(function () use ($reservationId, $quantity, $mode): void {
            $reservation = Database::selectOne(
                'SELECT * FROM stock_reservations WHERE id = :id FOR UPDATE',
                [':id' => $reservationId]
            );
            if ($reservation === null) {
                throw BusinessException::notFound("Réservation #{$reservationId} introuvable.");
            }

            $remaining = (float) $reservation['quantity'] - (float) $reservation['released_qty'];
            $release   = min($quantity, $remaining);

            self::applyMovement([
                'movement_type'    => 'RELEASE',
                'product_id'       => (int) $reservation['product_id'],
                'from_location_id' => (int) $reservation['location_id'],
                'quantity'         => $release,
                'source_type'      => (string) $reservation['source_type'],
                'source_id'        => $reservationId,
                'source_reference' => (string) $reservation['reference'],
                'reason_label'     => 'Libération de réservation',
                'variant_id'       => $reservation['variant_id'],
                'lot_id'           => $reservation['lot_id'],
            ]);

            $releasedTotal = (float) $reservation['released_qty'] + $release;

            Database::update('stock_reservations', [
                'released_qty' => round($releasedTotal, 4),
                'status'       => $mode === 'CONSUMED'
                    ? 'CONSUMED'
                    : ($releasedTotal + 0.0001 >= (float) $reservation['quantity'] ? 'RELEASED' : 'PARTIALLY_RELEASED'),
            ], 'id = :id', [':id' => $reservationId]);
        });
    }

    /** Blocage qualité. */
    public static function block(int $productId, int $locationId, float $quantity, string $reason, ?int $lotId = null): array
    {
        return self::applyMovement([
            'movement_type' => 'BLOCK',
            'product_id'    => $productId,
            'from_location_id' => $locationId,
            'quantity'      => $quantity,
            'lot_id'        => $lotId,
            'reason_label'  => $reason,
            'source_type'   => 'ADJUSTMENT',
        ]);
    }

    /** Déblocage. */
    public static function unblock(int $productId, int $locationId, float $quantity, string $reason, ?int $lotId = null): array
    {
        return self::applyMovement([
            'movement_type' => 'UNBLOCK',
            'product_id'    => $productId,
            'to_location_id' => $locationId,
            'quantity'      => $quantity,
            'lot_id'        => $lotId,
            'reason_label'  => $reason,
            'source_type'   => 'ADJUSTMENT',
        ]);
    }

    // ==================================================================
    // LECTURE
    // ==================================================================

    /** Stock disponible à un emplacement précis. */
    public static function availableAt(int $productId, int $locationId, ?int $variantId = null, ?int $lotId = null): float
    {
        $sql = 'SELECT COALESCE(SUM(qty_on_hand - qty_reserved - qty_blocked), 0)
                FROM stock_items
                WHERE product_id = :pid AND location_id = :loc';
        $params = [':pid' => $productId, ':loc' => $locationId];

        $sql .= $variantId === null ? ' AND variant_id IS NULL' : ' AND variant_id = :vid';
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }

        $sql .= $lotId === null ? ' AND lot_id IS NULL' : ' AND lot_id = :lid';
        if ($lotId !== null) {
            $params[':lid'] = $lotId;
        }

        return (float) Database::scalar($sql, $params);
    }

    /** Disponibilité consolidée d'un produit, par entrepôt. */
    public static function availability(int $productId): array
    {
        $warehouses = Database::select(
            'SELECT a.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name,
                    SUM(a.qty_on_hand) AS qty_on_hand,
                    SUM(a.qty_reserved) AS qty_reserved,
                    SUM(a.qty_blocked) AS qty_blocked,
                    SUM(a.qty_available) AS qty_available,
                    SUM(a.qty_in_transit) AS qty_in_transit,
                    SUM(a.stock_value) AS stock_value
             FROM v_stock_availability a
             JOIN warehouses w ON w.id = a.warehouse_id
             WHERE a.product_id = :id
             GROUP BY a.warehouse_id, w.code, w.name
             ORDER BY qty_available DESC',
            [':id' => $productId]
        );

        $locations = Database::select(
            'SELECT si.id, si.location_id, si.warehouse_id, l.code AS location_code, l.full_code,
                    l.is_pickable, w.code AS warehouse_code, z.code AS zone_code,
                    si.lot_id, lo.lot_number, lo.expiry_date,
                    si.qty_on_hand, si.qty_reserved, si.qty_blocked,
                    (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS qty_available,
                    si.unit_cost
             FROM stock_items si
             JOIN locations l ON l.id = si.location_id
             JOIN warehouses w ON w.id = si.warehouse_id
             LEFT JOIN zones z ON z.id = l.zone_id
             LEFT JOIN lots lo ON lo.id = si.lot_id
             WHERE si.product_id = :id AND si.qty_on_hand > 0
             ORDER BY lo.expiry_date IS NULL, lo.expiry_date, l.full_code',
            [':id' => $productId]
        );

        // Disponibilité « commercialisable » : seul le stock rangé dans un
        // emplacement prélevable peut être réservé. Un entrepôt de transit, une
        // zone de quarantaine ou un quai de réception contiennent du stock bien
        // réel mais non prélevable — l'afficher comme vendable revient à
        // promettre au client des quantités qu'aucun préparateur ne pourra
        // sortir, et la commande repart aussitôt en reliquat.
        $allocatableByWarehouse = [];
        foreach ($locations as $row) {
            if ((int) ($row['is_pickable'] ?? 0) !== 1) {
                continue;
            }
            $wid = (int) $row['warehouse_id'];
            $allocatableByWarehouse[$wid] = ($allocatableByWarehouse[$wid] ?? 0.0) + (float) $row['qty_available'];
        }

        foreach ($warehouses as $index => $warehouse) {
            $warehouses[$index]['qty_allocatable'] = round(
                max(0.0, $allocatableByWarehouse[(int) $warehouse['warehouse_id']] ?? 0.0),
                4
            );
        }

        $totals = ['qty_on_hand' => 0.0, 'qty_reserved' => 0.0, 'qty_blocked' => 0.0, 'qty_available' => 0.0, 'qty_allocatable' => 0.0];
        foreach ($warehouses as $warehouse) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] += (float) ($warehouse[$key] ?? 0);
            }
        }
        foreach ($totals as $key => $value) {
            $totals[$key] = round($value, 4);
        }

        return [
            'product' => Database::selectOne(
                'SELECT id, sku, name, min_stock, max_stock, safety_stock, reorder_point, reorder_quantity,
                        cost_price, selling_price, abc_class, xyz_class, lead_time_days, unit_id
                 FROM products WHERE id = :id',
                [':id' => $productId]
            ),
            'par_entrepot' => $warehouses,
            'totaux' => $totals,
            'par_emplacement' => $locations,
            'lots' => Database::select(
                'SELECT lo.id, lo.lot_number, lo.expiry_date, lo.status,
                        DATEDIFF(lo.expiry_date, CURDATE()) AS jours_restants,
                        COALESCE(SUM(si.qty_on_hand), 0) AS qty_on_hand
                 FROM lots lo
                 LEFT JOIN stock_items si ON si.lot_id = lo.id
                 WHERE lo.product_id = :id
                 GROUP BY lo.id, lo.lot_number, lo.expiry_date, lo.status
                 ORDER BY lo.expiry_date IS NULL, lo.expiry_date',
                [':id' => $productId]
            ),
            'reservations' => Database::select(
                'SELECT reference, quantity, released_qty, status, source_reference, created_at, expires_at
                 FROM stock_reservations
                 WHERE product_id = :id AND status IN ("ACTIVE","PARTIALLY_RELEASED")
                 ORDER BY created_at DESC LIMIT 50',
                [':id' => $productId]
            ),
        ];
    }

    /** Journal des mouvements avec filtres. */
    public static function movements(array $filters, int $page = 1, int $perPage = 50): array
    {
        // Les libellés (produit, emplacement, entrepôt, lot) sont résolus après
        // coup par lots d'identifiants : cela évite les jointures coûteuses sur
        // une table de mouvements qui peut contenir des millions de lignes.
        $query = QueryBuilder::table('stock_movements', 'm')
            ->select([
                'm.id', 'm.reference', 'm.movement_type', 'm.direction', 'm.product_id',
                'm.variant_id', 'm.lot_id',
                'm.from_location_id', 'm.to_location_id', 'm.from_warehouse_id', 'm.to_warehouse_id',
                'm.quantity', 'm.quantity_before', 'm.quantity_after', 'm.unit_cost', 'm.total_cost',
                'm.source_type', 'm.source_id', 'm.source_reference', 'm.reason_label',
                'm.notes', 'm.username', 'm.performed_at',
            ])
            ->filterEqual('m.product_id', $filters['product_id'] ?? null)
            ->filterEqual('m.movement_type', $filters['movement_type'] ?? null)
            ->filterEqual('m.direction', $filters['direction'] ?? null)
            ->filterEqual('m.source_type', $filters['source_type'] ?? null)
            ->filterEqual('m.source_id', $filters['source_id'] ?? null)
            ->filterDateRange('m.performed_at', $filters['date_from'] ?? null, $filters['date_to'] ?? null)
            ->searchable(['m.reference', 'm.source_reference', 'm.reason_label'])
            ->search($filters['search'] ?? null)
            ->orderBy('m.performed_at', 'DESC')
            ->orderBy('m.id', 'DESC');

        if (!empty($filters['warehouse_id'])) {
            $wid = (int) $filters['warehouse_id'];
            $query->where('(m.from_warehouse_id = :wf OR m.to_warehouse_id = :wt)', [':wf' => $wid, ':wt' => $wid]);
        }

        $result = $query->paginate($page, $perPage);

        if ($result['data'] === []) {
            return $result;
        }

        $productIds   = array_values(array_unique(array_filter(array_column($result['data'], 'product_id'))));
        $locationIds  = array_values(array_unique(array_filter(array_merge(
            array_column($result['data'], 'from_location_id'),
            array_column($result['data'], 'to_location_id')
        ))));
        $warehouseIds = array_values(array_unique(array_filter(array_merge(
            array_column($result['data'], 'from_warehouse_id'),
            array_column($result['data'], 'to_warehouse_id')
        ))));
        $lotIds = array_values(array_unique(array_filter(array_column($result['data'], 'lot_id'))));

        $products   = self::pluck('products', 'id, sku, name', $productIds);
        $locations  = self::pluck('locations', 'id, code', $locationIds);
        $warehouses = self::pluck('warehouses', 'id, code, name', $warehouseIds);
        $lots       = self::pluck('lots', 'id, lot_number, expiry_date', $lotIds);

        foreach ($result['data'] as &$row) {
            $row['sku']                 = $products[(int) ($row['product_id'] ?? 0)]['sku'] ?? null;
            $row['product_name']        = $products[(int) ($row['product_id'] ?? 0)]['name'] ?? null;
            $row['from_location_code']  = $locations[(int) ($row['from_location_id'] ?? 0)]['code'] ?? null;
            $row['to_location_code']    = $locations[(int) ($row['to_location_id'] ?? 0)]['code'] ?? null;
            $row['from_warehouse_code'] = $warehouses[(int) ($row['from_warehouse_id'] ?? 0)]['code'] ?? null;
            $row['to_warehouse_code']   = $warehouses[(int) ($row['to_warehouse_id'] ?? 0)]['code'] ?? null;
            $row['lot_number']          = $lots[(int) ($row['lot_id'] ?? 0)]['lot_number'] ?? null;
        }
        unset($row);

        return $result;
    }

    private static function pluck(string $table, string $columns, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $table = Database::assertIdentifier($table);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::select("SELECT {$columns} FROM {$table} WHERE id IN ({$placeholders})", $ids);

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = $row;
        }
        return $map;
    }

    /** Indicateurs de stock consolidés. */
    public static function summary(?int $warehouseId = null, ?int $categoryId = null): array
    {
        $params = [];
        $where  = '1=1';

        if ($warehouseId !== null) {
            $where .= ' AND a.warehouse_id = :wid';
            $params[':wid'] = $warehouseId;
        }
        if ($categoryId !== null) {
            $where .= ' AND p.category_id = :cid';
            $params[':cid'] = $categoryId;
        }

        return [
            'valeur_totale' => (float) Database::scalar(
                "SELECT COALESCE(SUM(a.stock_value),0) FROM v_stock_availability a
                 JOIN products p ON p.id = a.product_id WHERE {$where}",
                $params
            ),
            'references_actives' => (int) Database::scalar(
                "SELECT COUNT(DISTINCT a.product_id) FROM v_stock_availability a
                 JOIN products p ON p.id = a.product_id WHERE {$where} AND a.qty_on_hand > 0",
                $params
            ),
            'en_rupture' => (int) Database::scalar(
                "SELECT COUNT(*) FROM (
                    SELECT a.product_id, SUM(a.qty_available) AS d
                    FROM v_stock_availability a JOIN products p ON p.id = a.product_id
                    WHERE {$where} GROUP BY a.product_id HAVING d <= 0
                 ) t",
                $params
            ),
            'sous_seuil' => (int) Database::scalar(
                "SELECT COUNT(*) FROM (
                    SELECT a.product_id, SUM(a.qty_available) AS d, MAX(a.reorder_point) AS rp
                    FROM v_stock_availability a JOIN products p ON p.id = a.product_id
                    WHERE {$where} GROUP BY a.product_id HAVING d > 0 AND d <= rp
                 ) t",
                $params
            ),
            'en_surstock' => (int) Database::scalar(
                "SELECT COUNT(*) FROM (
                    SELECT a.product_id, SUM(a.qty_available) AS d, MAX(a.max_stock) AS mx
                    FROM v_stock_availability a JOIN products p ON p.id = a.product_id
                    WHERE {$where} GROUP BY a.product_id HAVING mx > 0 AND d > mx
                 ) t",
                $params
            ),
            'en_transit' => (float) Database::scalar(
                "SELECT COALESCE(SUM(a.qty_in_transit),0) FROM v_stock_availability a
                 JOIN products p ON p.id = a.product_id WHERE {$where}",
                $params
            ),
            'reserve' => (float) Database::scalar(
                "SELECT COALESCE(SUM(a.qty_reserved),0) FROM v_stock_availability a
                 JOIN products p ON p.id = a.product_id WHERE {$where}",
                $params
            ),
            'bloque' => (float) Database::scalar(
                "SELECT COALESCE(SUM(a.qty_blocked),0) FROM v_stock_availability a
                 JOIN products p ON p.id = a.product_id WHERE {$where}",
                $params
            ),
        ];
    }

    // ==================================================================
    // OUTILS INTERNES
    // ==================================================================

    /** Verrouille un emplacement pour la durée de la transaction. */
    private static function lockLocation(int $locationId): ?array
    {
        return Database::selectOne(
            'SELECT id, code, warehouse_id, is_blocked, block_reason, max_qty, is_active
             FROM locations WHERE id = :id FOR UPDATE',
            [':id' => $locationId]
        );
    }

    /** Verrouille (ou prépare) la ligne de stock correspondante. */
    private static function lockStockItem(int $productId, ?int $variantId, ?int $lotId, int $locationId): ?array
    {
        $sql = 'SELECT id, qty_on_hand, qty_reserved, qty_blocked, unit_cost
                FROM stock_items
                WHERE product_id = :pid AND location_id = :loc';
        $params = [':pid' => $productId, ':loc' => $locationId];

        $sql .= $variantId === null ? ' AND variant_id IS NULL' : ' AND variant_id = :vid';
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }

        $sql .= $lotId === null ? ' AND lot_id IS NULL' : ' AND lot_id = :lid';
        if ($lotId !== null) {
            $params[':lid'] = $lotId;
        }

        return Database::selectOne($sql . ' FOR UPDATE', $params);
    }

    /**
     * Coût moyen pondéré : le coût unitaire est recalculé à chaque entrée
     * de sorte que la valorisation du stock reste exacte.
     */
    private static function blendedCost(array $item, float $incomingCost, float $incomingQty, string $type): float
    {
        // Les réceptions valorisent au coût réel ; les autres entrées au coût moyen
        if (in_array($type, ['RECEIPT', 'PRODUCTION'], true)) {
            $currentQty  = (float) $item['qty_on_hand'];
            $currentCost = (float) $item['unit_cost'];
            $totalValue  = ($currentQty * $currentCost) + ($incomingQty * $incomingCost);
            $totalQty    = $currentQty + $incomingQty;

            return $totalQty > 0 ? round($totalValue / $totalQty, 4) : $incomingCost;
        }

        return (float) $item['unit_cost'] > 0 ? (float) $item['unit_cost'] : $incomingCost;
    }

    /** Insère le mouvement et retourne son identifiant. */
    private static function insertMovement(array $data): int
    {
        $user = Auth::check() ? Auth::user() : null;

        return Database::insert('stock_movements', [
            'reference'         => self::reference('MV'),
            'movement_type'     => $data['movement_type'],
            'direction'         => $data['direction'],
            'product_id'        => (int) $data['product_id'],
            'variant_id'        => $data['variant_id'] ?? null,
            'lot_id'            => $data['lot_id'] ?? null,
            'serial_id'         => $data['serial_id'] ?? null,
            'from_location_id'  => $data['from_location_id'] ?? null,
            'to_location_id'    => $data['to_location_id'] ?? null,
            'from_warehouse_id' => $data['from_warehouse_id'] ?? null,
            'to_warehouse_id'   => $data['to_warehouse_id'] ?? null,
            'quantity'          => round((float) $data['quantity'], 4),
            'quantity_before'   => isset($data['quantity_before']) ? round((float) $data['quantity_before'], 4) : null,
            'quantity_after'    => isset($data['quantity_after']) ? round((float) $data['quantity_after'], 4) : null,
            'unit_cost'         => round((float) ($data['unit_cost'] ?? 0), 4),
            'total_cost'        => round((float) $data['quantity'] * (float) ($data['unit_cost'] ?? 0), 4),
            'source_type'       => $data['source_type'] ?? 'MANUAL',
            'source_id'         => $data['source_id'] ?? null,
            'source_reference'  => $data['source_reference'] ?? null,
            'reason_code'       => $data['reason_code'] ?? null,
            'reason_label'      => $data['reason_label'] ?? null,
            'notes'             => $data['notes'] ?? null,
            'user_id'           => $user['id'] ?? null,
            'username'          => $user['username'] ?? null,
            'performed_at'      => $data['performed_at'] ?? now(),
        ]);
    }

    /** Référence unique de mouvement. */
    private static function reference(string $prefix): string
    {
        return sprintf('%s-%s-%s', $prefix, date('ymd'), strtoupper(bin2hex(random_bytes(4))));
    }

    private static function eventForType(string $type): string
    {
        return match ($type) {
            'RECEIPT'        => 'STOCK_RECEIVED',
            'PUTAWAY'        => 'STOCK_PUTAWAY',
            'SHIPMENT'       => 'ORDER_SHIPPED',
            'TRANSFER_IN', 'TRANSFER_OUT' => 'STOCK_TRANSFERRED',
            'ADJUSTMENT_IN', 'ADJUSTMENT_OUT' => 'STOCK_ADJUSTED',
            'INVENTORY_GAIN', 'INVENTORY_LOSS' => 'STOCK_ADJUSTED',
            'RETURN_IN'      => 'RETURN_RECEIVED',
            'SCRAP'          => 'STOCK_SCRAPPED',
            'REPLENISH_OUT', 'REPLENISH_IN' => 'STOCK_MOVED',
            'CROSSDOCK'      => 'STOCK_PUTAWAY',
            default          => 'STOCK_MOVED',
        };
    }
}
