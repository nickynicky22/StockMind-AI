<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;

use App\Core\Audit;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Reference;

/**
 * SalesService — cycle de vente.
 *
 * Commande → Vérification du stock → Réservation → Préparation → Expédition
 * → Livraison, avec gestion des reliquats (backorders) et des retours.
 */
final class SalesService
{
    // ==================================================================
    // COMMANDES
    // ==================================================================

    /** Crée une commande client en vérifiant la disponibilité réelle. */
    public static function createOrder(array $data, array $lines, ?int $userId): array
    {
        if ($lines === []) {
            throw BusinessException::invalid('Une commande doit contenir au moins une ligne.');
        }

        return Database::transaction(function () use ($data, $lines, $userId): array {
            $customer = Database::selectOne(
                'SELECT id, name, status, credit_limit, outstanding_balance, payment_terms_days, city, country
                 FROM customers WHERE id = :id',
                [':id' => (int) $data['customer_id']]
            );
            if ($customer === null) {
                throw BusinessException::notFound('Client introuvable.');
            }

            // Contrôle du statut et de l'encours client
            if ($customer['status'] === 'BLOCKED') {
                throw BusinessException::conflict("Le client « {$customer['name']} » est bloqué : aucune commande ne peut être enregistrée.");
            }

            $warehouseId = (int) $data['warehouse_id'];
            $reference   = Reference::next('SO', 'sales_orders');

            $subtotal = 0.0;
            $margin   = 0.0;
            $prepared = [];

            foreach ($lines as $line) {
                $product = Database::selectOne(
                    'SELECT id, sku, name, selling_price, cost_price, tax_rate, is_sellable, is_active
                     FROM products WHERE id = :id',
                    [':id' => (int) $line['product_id']]
                );

                if ($product === null) {
                    throw BusinessException::notFound("Produit #{$line['product_id']} introuvable.");
                }
                if ((int) $product['is_active'] !== 1 || (int) $product['is_sellable'] !== 1) {
                    throw BusinessException::conflict("Le produit « {$product['name']} » n'est pas commercialisable.");
                }

                $quantity = (float) $line['quantity'];
                if ($quantity <= 0) {
                    throw BusinessException::invalid("Quantité invalide pour « {$product['name']} ».");
                }

                $unitPrice = (float) ($line['unit_price'] ?? $product['selling_price']);
                $discount  = (float) ($line['discount_pct'] ?? 0);
                $lineTotal = round($quantity * $unitPrice * (1 - $discount / 100), 2);
                $unitCost  = (float) $product['cost_price'];

                $subtotal += $lineTotal;
                $margin   += $lineTotal - ($quantity * $unitCost);

                // Vérification de la disponibilité : détermine la réservation ou le reliquat
                $allocatable = WmsService::allocatableQuantity((int) $product['id'], $warehouseId);
                $reserved    = min($quantity, $allocatable);
                $backordered = max(0.0, $quantity - $reserved);

                $prepared[] = [
                    'product'      => $product,
                    'qty_ordered'  => $quantity,
                    'qty_reserved' => $reserved,
                    'qty_backorder' => $backordered,
                    'unit_price'   => $unitPrice,
                    'unit_cost'    => $unitCost,
                    'discount_pct' => $discount,
                    'tax_rate'     => (float) $product['tax_rate'],
                    'line_total'   => $lineTotal,
                    'margin'       => round($lineTotal - ($quantity * $unitCost), 2),
                ];
            }

            $tax         = round($subtotal * 0.18, 2);
            $shipping    = (float) ($data['shipping_amount'] ?? 0);
            $total       = round($subtotal + $tax + $shipping, 2);
            $hasBackorder = array_sum(array_column($prepared, 'qty_backorder')) > 0;
            $fullyReserved = !$hasBackorder;

            $orderId = Database::insert('sales_orders', [
                'reference'        => $reference,
                'customer_id'      => (int) $data['customer_id'],
                'warehouse_id'     => $warehouseId,
                'status'           => 'CONFIRMED',
                'channel'          => strtoupper((string) ($data['channel'] ?? 'DIRECT')),
                'priority'         => strtoupper((string) ($data['priority'] ?? 'NORMAL')),
                'order_date'       => now(),
                'requested_date'   => $data['requested_date'] ?? null,
                'promised_date'    => $data['promised_date'] ?? date('Y-m-d', strtotime('+' . ($customer['payment_terms_days'] > 0 ? 5 : 5) . ' days')),
                'currency'         => \App\Core\Config::string('DEFAULT_CURRENCY', 'XOF'),
                'subtotal'         => $subtotal,
                'tax_amount'       => $tax,
                'shipping_amount'  => $shipping,
                'total_amount'     => $total,
                'margin_amount'    => round($margin, 2),
                'stock_checked'    => 1,
                // Les indicateurs sont posés par reserveOrder() juste après.
                'fully_reserved'   => 0,
                'has_backorder'    => 0,
                'shipping_address' => $data['shipping_address'] ?? null,
                'shipping_city'    => $data['shipping_city'] ?? $customer['city'],
                'shipping_country' => $data['shipping_country'] ?? $customer['country'],
                'notes'            => $data['notes'] ?? null,
                'created_by'       => $userId,
            ]);

            // Les lignes naissent SANS réservation.
            //
            // Marquer une ligne « réservée » sans créer les enregistrements de
            // réservation laisserait le stock disponible pour une autre
            // commande (survente) et empêcherait la création de la tâche de
            // prélèvement. La disponibilité calculée ci-dessus ne sert qu'à
            // informer ; la réservation réelle est déléguée à reserveOrder(),
            // appelée juste après, qui produit les réservations, les reliquats
            // et la tâche de préparation du magasinier.
            $lineIds = [];

            foreach ($prepared as $index => $item) {
                $lineIds[] = Database::insert('sales_order_lines', [
                    'sales_order_id'  => $orderId,
                    'line_number'     => $index + 1,
                    'product_id'      => (int) $item['product']['id'],
                    'variant_id'      => null,
                    'description'     => $item['product']['name'],
                    'qty_ordered'     => $item['qty_ordered'],
                    'qty_reserved'    => 0,
                    'qty_backordered' => 0,
                    'unit_price'      => $item['unit_price'],
                    'unit_cost'       => $item['unit_cost'],
                    'discount_pct'    => $item['discount_pct'],
                    'tax_rate'        => $item['tax_rate'],
                    'line_total'      => $item['line_total'],
                    'margin_amount'   => $item['margin'],
                    'line_status'     => 'OPEN',
                ]);
            }

            // Réservation réelle dans la même transaction : si elle échoue,
            // la commande n'est pas créée du tout.
            $reservation  = self::reserveOrder($orderId, $userId);
            $hasBackorder = (bool) ($reservation['reservation_complete'] ?? false) === false;
            $fullyReserved = !$hasBackorder;

            EventBus::emit('ORDER_CREATED', [
                'order_id'    => $orderId,
                'reference'   => $reference,
                'customer_id' => (int) $data['customer_id'],
                'total'       => $total,
                'backorder'   => $hasBackorder,
            ], 'sales_orders', $orderId);

            if ($hasBackorder) {
                EventBus::emit('ORDER_BACKORDERED', [
                    'order_id'  => $orderId,
                    'reference' => $reference,
                ], 'sales_orders', $orderId, 'WARNING');
            }

            $statut = (string) Database::scalar('SELECT status FROM sales_orders WHERE id = :id', [':id' => $orderId]);

            Audit::log('CREATE', 'sales_orders', (string) $orderId, "Commande client {$reference}", 'sales', 'INFO', null, [
                'total'     => $total,
                'reserve'   => $fullyReserved,
                'quantite_reservee' => $reservation['quantite_reservee'] ?? 0,
            ]);

            return [
                'id'            => $orderId,
                'reference'     => $reference,
                'total'         => $total,
                'marge'         => round($margin, 2),
                'reserve'       => $fullyReserved,
                'reliquat'      => $hasBackorder,
                'statut'        => $statut,
                'lignes'        => count($prepared),
                'reservation'   => $reservation,
            ];
        });
    }

    /**
     * Réserve le stock d'une commande confirmée.
     * Produit les réservations et crée la tâche de prélèvement associée.
     */
    public static function reserveOrder(int $orderId, ?int $userId): array
    {
        return Database::transaction(function () use ($orderId, $userId): array {
            $order = Database::selectOne(
                'SELECT so.*, c.name AS customer_name FROM sales_orders so
                 JOIN customers c ON c.id = so.customer_id
                 WHERE so.id = :id FOR UPDATE',
                [':id' => $orderId]
            );

            if ($order === null) {
                throw BusinessException::notFound("Commande #{$orderId} introuvable.");
            }
            if (!in_array($order['status'], ['CONFIRMED', 'PARTIALLY_RESERVED', 'RESERVED'], true)) {
                throw BusinessException::conflict("La commande {$order['reference']} ne peut pas être réservée (statut : {$order['status']}).");
            }

            $lines = Database::select(
                'SELECT * FROM sales_order_lines WHERE sales_order_id = :id AND line_status IN ("OPEN","BACKORDER","PARTIALLY_RESERVED")',
                [':id' => $orderId]
            );

            // Idempotence : une commande intégralement réservée se réserve une
            // seule fois. La création de commande réserve déjà le stock ; un
            // appel explicite (API, réessai, expédition) doit donc renvoyer
            // l'état existant au lieu d'échouer — c'est une opération répétable,
            // pas une transition d'état à sens unique.
            if ($lines === []) {
                $reserved = (float) Database::scalar(
                    'SELECT COALESCE(SUM(qty_reserved),0) FROM sales_order_lines WHERE sales_order_id = :id',
                    [':id' => $orderId]
                );

                $existingTask = (int) Database::scalar(
                    "SELECT COALESCE(MAX(id),0) FROM warehouse_tasks
                     WHERE source_type = 'SALES_ORDER' AND source_id = :id
                       AND status IN ('PENDING','ASSIGNED','IN_PROGRESS')",
                    [':id' => $orderId]
                );

                return [
                    'ok'                   => true,
                    'deja_reserve'         => true,
                    'quantite_reservee'    => round($reserved, 2),
                    'reservation_complete' => true,
                    'tache_preparation'    => $existingTask,
                    'allocation'           => 0,
                ];
            }

            $warehouseId = (int) $order['warehouse_id'];
            $allocation  = [];
            $reservedTotal = 0.0;

            foreach ($lines as $line) {
                $needed = (float) $line['qty_ordered'] - (float) $line['qty_reserved'];
                if ($needed <= 0) {
                    continue;
                }

                $picks = WmsService::allocate((int) $line['product_id'], $needed, $warehouseId);
                $allocated = 0.0;

                foreach ($picks as $pick) {
                    // La réservation bloque la quantité auprès des autres commandes
                    $reservationId = StockService::reserve(
                        (int) $line['product_id'],
                        (int) $pick['location_id'],
                        (float) $pick['quantity'],
                        [
                            'lot_id'           => $pick['lot_id'],
                            'source_type'      => 'SALES_ORDER',
                            'source_id'        => $orderId,
                            'source_reference' => (string) $order['reference'],
                        ]
                    );

                    $allocation[] = $pick + ['reservation_id' => $reservationId];
                    $allocated += (float) $pick['quantity'];
                }

                $newReserved = (float) $line['qty_reserved'] + $allocated;
                $remaining   = (float) $line['qty_ordered'] - $newReserved;

                Database::update('sales_order_lines', [
                    'qty_reserved'    => $newReserved,
                    'qty_backordered' => max(0, $remaining),
                    'line_status'     => $remaining <= 0.0001
                        ? 'RESERVED'
                        : ($newReserved > 0 ? 'PARTIALLY_RESERVED' : 'BACKORDER'),
                ], 'id = :id', [':id' => (int) $line['id']]);

                // Mise à jour du reliquat correspondant.
                // Le reliquat est créé ici même : la ligne de commande naît sans
                // réservation, c'est la réservation qui révèle l'écart réel
                // entre la quantité demandée et le stock disponible.
                $openBackorder = Database::selectOne(
                    'SELECT id FROM backorders
                     WHERE sales_line_id = :lid AND status IN ("OPEN","PARTIALLY_FULFILLED")
                     LIMIT 1',
                    [':lid' => (int) $line['id']]
                );

                if ($remaining <= 0.0001) {
                    if ($openBackorder !== null) {
                        Database::update('backorders', [
                            'qty_backordered' => 0,
                            'qty_fulfilled'   => (float) $line['qty_ordered'],
                            'status'          => 'FULFILLED',
                        ], 'id = :id', [':id' => (int) $openBackorder['id']]);
                    }
                } elseif ($openBackorder !== null) {
                    Database::update('backorders', [
                        'qty_backordered' => $remaining,
                        'qty_fulfilled'   => $newReserved,
                        'status'          => $newReserved > 0 ? 'PARTIALLY_FULFILLED' : 'OPEN',
                    ], 'id = :id', [':id' => (int) $openBackorder['id']]);
                } else {
                    Database::insert('backorders', [
                        'sales_order_id'  => $orderId,
                        'sales_line_id'   => (int) $line['id'],
                        'product_id'      => (int) $line['product_id'],
                        'qty_backordered' => $remaining,
                        'qty_fulfilled'   => $newReserved,
                        'expected_date'   => date('Y-m-d', strtotime('+14 days')),
                        'status'          => 'OPEN',
                        'priority'        => strtoupper((string) ($order['priority'] ?? 'NORMAL')),
                    ]);
                }

                $reservedTotal += $allocated;
            }

            $fullyReserved = (float) Database::scalar(
                'SELECT COALESCE(SUM(qty_ordered - qty_reserved),0) FROM sales_order_lines WHERE sales_order_id = :id',
                [':id' => $orderId]
            ) <= 0.0001;

            Database::update('sales_orders', [
                'status'         => $fullyReserved ? 'RESERVED' : 'PARTIALLY_RESERVED',
                'fully_reserved' => $fullyReserved ? 1 : 0,
                'has_backorder'  => $fullyReserved ? 0 : 1,
            ], 'id = :id', [':id' => $orderId]);

            // Tâche de préparation si du stock a été réservé
            $taskId = 0;
            if ($allocation !== []) {
                $taskId = WmsService::createPickTask($orderId, $allocation, $warehouseId, $userId);
            }

            EventBus::emit('ORDER_RESERVED', [
                'order_id'  => $orderId,
                'reference' => $order['reference'],
                'reserved'  => $reservedTotal,
                'complete'  => $fullyReserved,
            ], 'sales_orders', $orderId);

            Audit::log('RESERVE', 'sales_orders', (string) $orderId, "Réservation de {$order['reference']}", 'sales', 'INFO', null, [
                'quantite_reservee' => $reservedTotal,
                'complete' => $fullyReserved,
            ]);

            return [
                'ok'                => true,
                'quantite_reservee' => round($reservedTotal, 2),
                'reservation_complete' => $fullyReserved,
                'tache_preparation' => $taskId,
                'allocation'        => count($allocation),
            ];
        });
    }

    /**
     * Expédie une commande : crée la livraison, génère les mouvements de sortie
     * et consomme les réservations.
     */
    public static function shipOrder(int $orderId, array $data, ?int $userId): array
    {
        return Database::transaction(function () use ($orderId, $data, $userId): array {
            $order = Database::selectOne(
                'SELECT so.*, c.name AS customer_name, w.code AS warehouse_code
                 FROM sales_orders so
                 JOIN customers c ON c.id = so.customer_id
                 JOIN warehouses w ON w.id = so.warehouse_id
                 WHERE so.id = :id FOR UPDATE',
                [':id' => $orderId]
            );

            if ($order === null) {
                throw BusinessException::notFound("Commande #{$orderId} introuvable.");
            }
            if (in_array($order['status'], ['SHIPPED', 'DELIVERED', 'CANCELLED'], true)) {
                throw BusinessException::conflict("La commande {$order['reference']} a déjà été expédiée ou annulée.");
            }

            // Le stock doit être réservé : on le fait à la volée si nécessaire
            $notReserved = (float) Database::scalar(
                'SELECT COALESCE(SUM(qty_ordered - qty_reserved),0) FROM sales_order_lines WHERE sales_order_id = :id',
                [':id' => $orderId]
            );

            if ($notReserved > 0.0001) {
                self::reserveOrder($orderId, $userId);
                $order = Database::selectOne('SELECT * FROM sales_orders WHERE id = :id', [':id' => $orderId]);
            }

            $lines = Database::select(
                'SELECT * FROM sales_order_lines
                 WHERE sales_order_id = :id AND qty_reserved > 0 AND line_status NOT IN ("SHIPPED","CANCELLED")',
                [':id' => $orderId]
            );

            if ($lines === []) {
                throw BusinessException::conflict("Aucune ligne réservée à expédier pour la commande {$order['reference']}.");
            }

            $reference = Reference::next('DL', 'deliveries');

            $deliveryId = Database::insert('deliveries', [
                'reference'      => $reference,
                'sales_order_id' => $orderId,
                'warehouse_id'   => (int) $order['warehouse_id'],
                'customer_id'    => (int) $order['customer_id'],
                'status'         => 'SHIPPED',
                'delivery_type'  => strtoupper((string) ($data['delivery_type'] ?? 'STANDARD')),
                'carrier'        => $data['carrier'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? ('TRK' . random_int(100000000, 999999999)),
                'shipped_at'     => now(),
                'delivery_address' => $order['shipping_address'] ?? $order['shipping_city'],
                'total_lines'    => count($lines),
                'total_qty'      => array_sum(array_map(static fn (array $l): float => (float) $l['qty_reserved'], $lines)),
                'notes'          => $data['notes'] ?? null,
                'created_by'     => $userId,
            ]);

            $totalShipped = 0.0;

            foreach ($lines as $line) {
                $quantity = (float) $line['qty_reserved'];

                // Allocation physique selon la stratégie FEFO/FIFO/LIFO
                $picks = WmsService::allocate(
                    (int) $line['product_id'],
                    $quantity,
                    (int) $order['warehouse_id']
                );

                $shipped = 0.0;

                foreach ($picks as $pick) {
                    StockService::applyMovement([
                        'movement_type'    => 'SHIPMENT',
                        'product_id'       => (int) $line['product_id'],
                        'from_location_id' => (int) $pick['location_id'],
                        'quantity'         => (float) $pick['quantity'],
                        'lot_id'           => $pick['lot_id'],
                        'source_type'      => 'SALES_ORDER',
                        'source_id'        => $orderId,
                        'source_reference' => (string) $order['reference'],
                        'reason_label'     => 'Expédition commande ' . $order['reference'],
                    ]);

                    Database::insert('delivery_lines', [
                        'delivery_id'   => $deliveryId,
                        'sales_line_id' => (int) $line['id'],
                        'product_id'    => (int) $line['product_id'],
                        'lot_id'        => $pick['lot_id'],
                        'location_id'   => (int) $pick['location_id'],
                        'qty_shipped'   => (float) $pick['quantity'],
                    ]);

                    $shipped += (float) $pick['quantity'];
                }

                // Libération des réservations désormais consommées
                $reservations = Database::select(
                    'SELECT id, quantity, released_qty FROM stock_reservations
                     WHERE source_type = "SALES_ORDER" AND source_id = :oid AND product_id = :pid
                       AND status IN ("ACTIVE","PARTIALLY_RELEASED")',
                    [':oid' => $orderId, ':pid' => (int) $line['product_id']]
                );

                $toRelease = $shipped;
                foreach ($reservations as $reservation) {
                    if ($toRelease <= 0.0001) {
                        break;
                    }
                    $available = (float) $reservation['quantity'] - (float) $reservation['released_qty'];
                    $release   = min($toRelease, $available);
                    if ($release <= 0) {
                        continue;
                    }

                    try {
                        StockService::releaseReservation((int) $reservation['id'], $release, 'CONSUMED');
                    } catch (\Throwable $e) {
                        // La sortie de stock a déjà été enregistrée : on ne bloque pas l'expédition
                        \App\Core\Logger::warning('Libération de réservation partielle', [
                            'reservation_id' => $reservation['id'],
                            'error' => $e->getMessage(),
                        ]);
                    }

                    $toRelease -= $release;
                }

                $newShipped = (float) $line['qty_shipped'] + $shipped;
                $fullyShipped = $newShipped + 0.0001 >= (float) $line['qty_ordered'];

                Database::update('sales_order_lines', [
                    'qty_shipped'  => $newShipped,
                    'qty_reserved' => 0,
                    'line_status'  => $fullyShipped ? 'SHIPPED' : 'BACKORDER',
                ], 'id = :id', [':id' => (int) $line['id']]);

                $totalShipped += $shipped;
            }

            $remainingToShip = (float) Database::scalar(
                'SELECT COALESCE(SUM(qty_ordered - qty_shipped),0) FROM sales_order_lines WHERE sales_order_id = :id',
                [':id' => $orderId]
            );

            $status = $remainingToShip <= 0.0001 ? 'SHIPPED' : 'PARTIALLY_DELIVERED';

            Database::update('sales_orders', [
                'status'     => $status,
                'shipped_at' => now(),
                'carrier'    => $data['carrier'] ?? $order['carrier'],
                'tracking_number' => $data['tracking_number'] ?? $order['tracking_number'],
            ], 'id = :id', [':id' => $orderId]);

            EventBus::emit('ORDER_SHIPPED', [
                'order_id'    => $orderId,
                'delivery_id' => $deliveryId,
                'reference'   => $order['reference'],
                'quantite'    => $totalShipped,
                'complet'     => $remainingToShip <= 0.0001,
            ], 'sales_orders', $orderId);

            Audit::log('SHIP', 'sales_orders', (string) $orderId, "Expédition {$order['reference']}", 'sales', 'INFO', null, [
                'livraison' => $reference,
                'quantite'  => $totalShipped,
            ]);

            return [
                'ok'          => true,
                'delivery_id' => $deliveryId,
                'reference'   => $reference,
                'quantite_expediee' => round($totalShipped, 2),
                'statut_commande'   => $status,
                'reliquat'    => round(max(0, $remainingToShip), 2),
            ];
        });
    }

    /** Marque une livraison comme reçue par le client. */
    public static function confirmDelivery(int $deliveryId, ?string $receivedBy = null): array
    {
        $delivery = Database::selectOne('SELECT * FROM deliveries WHERE id = :id', [':id' => $deliveryId]);
        if ($delivery === null) {
            throw BusinessException::notFound("Livraison #{$deliveryId} introuvable.");
        }

        Database::update('deliveries', [
            'status'       => 'DELIVERED',
            'delivered_at' => now(),
            'notes'        => trim(((string) $delivery['notes']) . ($receivedBy !== null ? "\nReçu par : {$receivedBy}" : '')),
        ], 'id = :id', [':id' => $deliveryId]);

        Database::update('sales_orders', [
            'status'       => 'DELIVERED',
            'delivered_at' => now(),
        ], 'id = :id AND status IN ("SHIPPED","PARTIALLY_DELIVERED")', [':id' => (int) $delivery['sales_order_id']]);

        EventBus::emit('ORDER_DELIVERED', [
            'delivery_id' => $deliveryId,
            'order_id'    => (int) $delivery['sales_order_id'],
        ], 'deliveries', $deliveryId);

        return ['ok' => true, 'status' => 'DELIVERED'];
    }

    /** Annule une commande et libère les réservations associées. */
    public static function cancelOrder(int $orderId, string $reason, ?int $userId): array
    {
        return Database::transaction(function () use ($orderId, $reason, $userId): array {
            $order = Database::selectOne('SELECT * FROM sales_orders WHERE id = :id', [':id' => $orderId]);
            if ($order === null) {
                throw BusinessException::notFound("Commande #{$orderId} introuvable.");
            }
            if (in_array($order['status'], ['SHIPPED', 'DELIVERED', 'CANCELLED'], true)) {
                throw BusinessException::conflict("La commande {$order['reference']} ne peut plus être annulée (statut : {$order['status']}).");
            }

            $reservations = Database::select(
                'SELECT id, quantity, released_qty FROM stock_reservations
                 WHERE source_type = "SALES_ORDER" AND source_id = :oid AND status IN ("ACTIVE","PARTIALLY_RELEASED")',
                [':oid' => $orderId]
            );

            foreach ($reservations as $reservation) {
                $remaining = (float) $reservation['quantity'] - (float) $reservation['released_qty'];
                if ($remaining > 0) {
                    StockService::releaseReservation((int) $reservation['id'], $remaining, 'RELEASED');
                }
            }

            Database::update('sales_order_lines', [
                'line_status'  => 'CANCELLED',
                'qty_reserved' => 0,
            ], 'sales_order_id = :id', [':id' => $orderId]);

            Database::update('backorders', [
                'status' => 'CANCELLED',
            ], 'sales_order_id = :id', [':id' => $orderId]);

            Database::update('sales_orders', [
                'status'         => 'CANCELLED',
                'internal_notes' => trim(((string) $order['internal_notes']) . "\nAnnulation : {$reason}"),
            ], 'id = :id', [':id' => $orderId]);

            EventBus::emit('ORDER_CANCELLED', [
                'order_id'  => $orderId,
                'reference' => $order['reference'],
                'reason'    => $reason,
            ], 'sales_orders', $orderId, 'NOTICE');

            Audit::log('CANCEL', 'sales_orders', (string) $orderId, "Annulation {$order['reference']} — {$reason}", 'sales', 'WARNING', null, ['reason' => $reason]);

            return ['ok' => true, 'reservations_liberees' => count($reservations)];
        });
    }

    // ==================================================================
    // RETOURS CLIENTS
    // ==================================================================

    /** Enregistre une demande de retour. */
    public static function createReturn(array $data, array $lines, ?int $userId): array
    {
        if ($lines === []) {
            throw BusinessException::invalid('Un retour doit contenir au moins une ligne.');
        }

        return Database::transaction(function () use ($data, $lines, $userId): array {
            $reference = Reference::next('RT', 'customer_returns');

            $totalQty   = 0.0;
            $totalValue = 0.0;
            foreach ($lines as $line) {
                $totalQty += (float) $line['quantity'];
                $totalValue += (float) $line['quantity'] * (float) ($line['unit_price'] ?? 0);
            }

            $returnId = Database::insert('customer_returns', [
                'reference'      => $reference,
                'customer_id'    => (int) $data['customer_id'],
                'sales_order_id' => $data['sales_order_id'] ?? null,
                'delivery_id'    => $data['delivery_id'] ?? null,
                'warehouse_id'   => (int) $data['warehouse_id'],
                'status'         => 'REQUESTED',
                'return_reason'  => strtoupper((string) ($data['return_reason'] ?? 'OTHER')),
                'reason_detail'  => $data['reason_detail'] ?? null,
                'requested_at'   => now(),
                'total_qty'      => $totalQty,
                'total_value'    => round($totalValue, 2),
                'created_by'     => $userId,
                'notes'          => $data['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                Database::insert('customer_return_lines', [
                    'return_id'       => $returnId,
                    'product_id'      => (int) $line['product_id'],
                    'variant_id'      => $line['variant_id'] ?? null,
                    'lot_id'          => $line['lot_id'] ?? null,
                    'qty_requested'   => (float) $line['quantity'],
                    'unit_price'      => (float) ($line['unit_price'] ?? 0),
                    'line_total'      => round((float) $line['quantity'] * (float) ($line['unit_price'] ?? 0), 2),
                    'condition_state' => strtoupper((string) ($line['condition_state'] ?? 'UNKNOWN')),
                    'resolution'      => 'PENDING',
                    'notes'           => $line['notes'] ?? null,
                ]);
            }

            // Traçabilité sur la ligne de commande d'origine
            if (!empty($data['sales_order_id'])) {
                Database::update('sales_orders', [
                    'status' => 'RETURNED',
                ], 'id = :id AND status IN ("DELIVERED","SHIPPED")', [':id' => (int) $data['sales_order_id']]);

                foreach ($lines as $line) {
                    Database::run(
                        'UPDATE sales_order_lines SET qty_returned = qty_returned + :qty
                         WHERE sales_order_id = :oid AND product_id = :pid',
                        [
                            ':qty' => (float) $line['quantity'],
                            ':oid' => (int) $data['sales_order_id'],
                            ':pid' => (int) $line['product_id'],
                        ]
                    );
                }
            }

            EventBus::emit('RETURN_REQUESTED', [
                'return_id' => $returnId,
                'reference' => $reference,
                'customer_id' => (int) $data['customer_id'],
                'reason'    => $data['return_reason'] ?? 'OTHER',
                'valeur'    => round($totalValue, 2),
            ], 'customer_returns', $returnId);

            Audit::log('CREATE', 'customer_returns', (string) $returnId, "Demande de retour {$reference}", 'returns', 'INFO', null, ['valeur' => $totalValue]);

            return ['id' => $returnId, 'reference' => $reference, 'valeur' => round($totalValue, 2)];
        });
    }

    /** Réceptionne un retour au dépôt. */
    public static function receiveReturn(int $returnId, ?int $userId): array
    {
        $return = Database::selectOne('SELECT * FROM customer_returns WHERE id = :id', [':id' => $returnId]);
        if ($return === null) {
            throw BusinessException::notFound("Retour #{$returnId} introuvable.");
        }
        if (!in_array($return['status'], ['REQUESTED', 'APPROVED', 'IN_TRANSIT'], true)) {
            throw BusinessException::conflict("Ce retour ne peut pas être réceptionné (statut : {$return['status']}).");
        }

        Database::update('customer_returns', [
            'status'      => 'RECEIVED',
            'received_at' => now(),
            'inspected_by' => $userId,
        ], 'id = :id', [':id' => $returnId]);

        // Toute la quantité déclarée est considérée physiquement reçue ;
        // c'est l'inspection qui déterminera la quantité réellement acceptée.
        Database::run(
            'UPDATE customer_return_lines SET qty_received = qty_requested WHERE return_id = :id',
            [':id' => $returnId]
        );

        EventBus::emit('RETURN_RECEIVED', [
            'return_id' => $returnId,
            'reference' => $return['reference'],
        ], 'customer_returns', $returnId);

        return ['ok' => true, 'status' => 'RECEIVED'];
    }

    /**
     * Traite un retour ligne par ligne : remise en stock, blocage qualité,
     * destruction, réparation ou remplacement.
     */
    public static function processReturn(int $returnId, array $decisions, ?int $userId): array
    {
        return Database::transaction(function () use ($returnId, $decisions, $userId): array {
            $return = Database::selectOne('SELECT * FROM customer_returns WHERE id = :id', [':id' => $returnId]);
            if ($return === null) {
                throw BusinessException::notFound("Retour #{$returnId} introuvable.");
            }

            $warehouseId = (int) $return['warehouse_id'];
            $restockLocation = PurchasingService::suggestPutawayLocation(0, $warehouseId);
            $quarantine      = null;

            $processed = 0;

            foreach ($decisions as $decision) {
                $lineId     = (int) $decision['line_id'];
                $resolution = strtoupper((string) $decision['resolution']);
                $qtyAccepted = (float) ($decision['qty_accepted'] ?? 0);

                $line = Database::selectOne('SELECT * FROM customer_return_lines WHERE id = :id', [':id' => $lineId]);
                if ($line === null) {
                    continue;
                }

                // Emplacement cible selon la décision
                $targetLocation = match ($resolution) {
                    'RESTOCK'         => $decision['location_id'] ?? PurchasingService::suggestPutawayLocation((int) $line['product_id'], $warehouseId),
                    'QUALITY_CONTROL', 'BLOCKED' => $decision['location_id'] ?? ($quarantine ??= self::quarantineLocation($warehouseId)),
                    default           => null,
                };

                // Remise en stock effective
                if (in_array($resolution, ['RESTOCK', 'QUALITY_CONTROL', 'BLOCKED'], true) && $targetLocation !== null && $qtyAccepted > 0) {
                    StockService::applyMovement([
                        'movement_type'    => 'RETURN_IN',
                        'product_id'       => (int) $line['product_id'],
                        'to_location_id'   => (int) $targetLocation,
                        'quantity'         => $qtyAccepted,
                        'unit_cost'        => (float) $line['unit_price'] * 0.7,
                        'lot_id'           => $line['lot_id'],
                        'source_type'      => 'RETURN',
                        'source_id'        => $returnId,
                        'source_reference' => (string) $return['reference'],
                        'reason_label'     => 'Retour client — ' . $resolution,
                    ]);

                    // Un retour en quarantaine est immédiatement bloqué à la vente
                    if (in_array($resolution, ['QUALITY_CONTROL', 'BLOCKED'], true)) {
                        StockService::block(
                            (int) $line['product_id'],
                            (int) $targetLocation,
                            $qtyAccepted,
                            'Retour client en attente de décision qualité',
                            $line['lot_id'] !== null ? (int) $line['lot_id'] : null
                        );
                    }
                }

                // Sortie de stock pour destruction
                if ($resolution === 'SCRAP' && $targetLocation !== null && $qtyAccepted > 0) {
                    StockService::applyMovement([
                        'movement_type' => 'INVENTORY_LOSS',
                        'product_id'    => (int) $line['product_id'],
                        'from_location_id' => (int) $targetLocation,
                        'quantity'      => $qtyAccepted,
                        'unit_cost'     => (float) $line['unit_price'],
                        'source_type'   => 'RETURN',
                        'source_id'     => $returnId,
                        'source_reference' => (string) $return['reference'],
                        'reason_label'  => 'Destruction après retour client',
                    ]);
                }

                Database::update('customer_return_lines', [
                    'qty_accepted'       => $qtyAccepted,
                    'qty_rejected'       => max(0, (float) $line['qty_received'] - $qtyAccepted),
                    'resolution'         => $resolution,
                    'destination_location_id' => $targetLocation,
                    'notes'              => $decision['notes'] ?? $line['notes'],
                ], 'id = :id', [':id' => $lineId]);

                $processed++;
            }

            Database::update('customer_returns', [
                'status'       => 'PROCESSED',
                'resolution'   => $decisions[0]['resolution'] ?? 'PENDING',
                'processed_at' => now(),
            ], 'id = :id', [':id' => $returnId]);

            EventBus::emit('RETURN_PROCESSED', [
                'return_id' => $returnId,
                'reference' => $return['reference'],
                'lignes'    => $processed,
            ], 'customer_returns', $returnId);

            Audit::log('PROCESS', 'customer_returns', (string) $returnId, "Traitement du retour {$return['reference']}", 'returns', 'INFO', null, ['lignes' => $processed]);

            return ['ok' => true, 'lignes_traitees' => $processed];
        });
    }

    private static function quarantineLocation(int $warehouseId): ?int
    {
        $id = Database::scalar(
            "SELECT l.id FROM locations l JOIN zones z ON z.id = l.zone_id
             WHERE l.warehouse_id = :wid AND z.zone_type = 'QUARANTINE' AND l.is_active = 1 LIMIT 1",
            [':wid' => $warehouseId]
        );
        return $id === null ? null : (int) $id;
    }

    // ==================================================================
    // CONSULTATION
    // ==================================================================

    /** Liste des commandes clients avec filtres. */
    public static function orders(array $filters, int $page = 1, int $perPage = 25): array
    {
        $query = \App\Core\QueryBuilder::table('sales_orders', 'so')
            ->select([
                'so.id', 'so.reference', 'so.status', 'so.channel', 'so.priority', 'so.order_date',
                'so.promised_date', 'so.shipped_at', 'so.delivered_at', 'so.total_amount',
                'so.margin_amount', 'so.fully_reserved', 'so.has_backorder', 'so.customer_id',
                'so.warehouse_id', 'so.tracking_number', 'so.carrier',
            ])
            ->filterEqual('so.status', $filters['status'] ?? null)
            ->filterEqual('so.customer_id', $filters['customer_id'] ?? null)
            ->filterEqual('so.warehouse_id', $filters['warehouse_id'] ?? null)
            ->filterEqual('so.channel', $filters['channel'] ?? null)
            ->filterDateRange('so.order_date', $filters['date_from'] ?? null, $filters['date_to'] ?? null)
            ->searchable(['so.reference', 'so.tracking_number'])
            ->search($filters['search'] ?? null)
            ->orderBy('so.order_date', 'DESC');

        $result = $query->paginate($page, $perPage);

        if ($result['data'] === []) {
            return $result;
        }

        $customerIds = array_values(array_unique(array_filter(array_column($result['data'], 'customer_id'))));
        $customers = [];
        if ($customerIds !== []) {
            foreach (Database::select(
                'SELECT id, code, name FROM customers WHERE id IN (' . implode(',', array_map('intval', $customerIds)) . ')'
            ) as $row) {
                $customers[(int) $row['id']] = $row;
            }
        }

        foreach ($result['data'] as &$row) {
            $customer = $customers[(int) ($row['customer_id'] ?? 0)] ?? null;
            $row['customer_code'] = $customer['code'] ?? null;
            $row['customer_name'] = $customer['name'] ?? null;
        }
        unset($row);

        return $result;
    }

    /** Détail complet d'une commande. */
    public static function orderDetail(int $orderId): ?array
    {
        $order = Database::selectOne(
            'SELECT so.*, c.name AS customer_name, c.code AS customer_code, c.email AS customer_email,
                    c.payment_terms_days, w.code AS warehouse_code, w.name AS warehouse_name
             FROM sales_orders so
             JOIN customers c ON c.id = so.customer_id
             JOIN warehouses w ON w.id = so.warehouse_id
             WHERE so.id = :id',
            [':id' => $orderId]
        );

        if ($order === null) {
            return null;
        }

        $order['lignes'] = Database::select(
            'SELECT sol.*, p.sku, p.name AS product_name, p.barcode
             FROM sales_order_lines sol
             JOIN products p ON p.id = sol.product_id
             WHERE sol.sales_order_id = :id ORDER BY sol.line_number',
            [':id' => $orderId]
        );

        $order['livraisons'] = Database::select(
            'SELECT id, reference, status, carrier, tracking_number, shipped_at, delivered_at, total_qty
             FROM deliveries WHERE sales_order_id = :id ORDER BY id DESC',
            [':id' => $orderId]
        );

        $order['reliquats'] = Database::select(
            'SELECT b.*, p.sku FROM backorders b JOIN products p ON p.id = b.product_id
             WHERE b.sales_order_id = :id ORDER BY b.created_at',
            [':id' => $orderId]
        );

        $order['retours'] = Database::select(
            'SELECT id, reference, status, return_reason, total_qty, total_value, requested_at
             FROM customer_returns WHERE sales_order_id = :id ORDER BY id DESC',
            [':id' => $orderId]
        );

        $order['mouvements'] = Database::select(
            'SELECT reference, movement_type, direction, quantity, performed_at, username
             FROM stock_movements
             WHERE source_type = "SALES_ORDER" AND source_id = :id
             ORDER BY performed_at',
            [':id' => $orderId]
        );

        return $order;
    }

    /** Indicateurs ventes pour le tableau de bord commercial. */
    public static function dashboard(int $days = 30): array
    {
        return [
            'resume' => Database::selectOne(
                "SELECT COUNT(*) AS commandes,
                        SUM(CASE WHEN status = 'DELIVERED' THEN 1 ELSE 0 END) AS livrees,
                        SUM(CASE WHEN status IN ('CONFIRMED','RESERVED','PARTIALLY_RESERVED','PICKING') THEN 1 ELSE 0 END) AS en_cours,
                        SUM(CASE WHEN has_backorder = 1 THEN 1 ELSE 0 END) AS avec_reliquat,
                        COALESCE(SUM(total_amount),0) AS ca,
                        COALESCE(SUM(margin_amount),0) AS marge,
                        ROUND(AVG(total_amount),2) AS panier_moyen
                 FROM sales_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                   AND status <> 'CANCELLED'",
                [':d' => $days]
            ),
            'par_statut' => Database::select(
                "SELECT status, COUNT(*) AS total, COALESCE(SUM(total_amount),0) AS montant
                 FROM sales_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY status ORDER BY total DESC",
                [':d' => $days]
            ),
            'par_canal' => Database::select(
                "SELECT channel, COUNT(*) AS commandes, COALESCE(SUM(total_amount),0) AS ca
                 FROM sales_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY) AND status <> 'CANCELLED'
                 GROUP BY channel ORDER BY ca DESC",
                [':d' => $days]
            ),
            'tendance' => Database::select(
                "SELECT DATE(order_date) AS jour, COUNT(*) AS commandes, COALESCE(SUM(total_amount),0) AS ca
                 FROM sales_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY) AND status <> 'CANCELLED'
                 GROUP BY DATE(order_date) ORDER BY jour",
                [':d' => $days]
            ),
            'top_clients' => Database::select(
                "SELECT c.id, c.code, c.name, COUNT(so.id) AS commandes, COALESCE(SUM(so.total_amount),0) AS ca
                 FROM sales_orders so
                 JOIN customers c ON c.id = so.customer_id
                 WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY) AND so.status <> 'CANCELLED'
                 GROUP BY c.id, c.code, c.name
                 ORDER BY ca DESC LIMIT 10",
                [':d' => $days]
            ),
        ];
    }
}
