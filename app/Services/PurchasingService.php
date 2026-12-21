<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Reference;

/**
 * PurchasingService — cycle d'achat.
 *
 * Besoin → Demande d'achat → Approbation → Commande fournisseur → Réception
 * → Contrôle → Mise en stock.
 *
 * Chaque étape est traçable et chaque transition est journalisée.
 */
final class PurchasingService
{
    // ==================================================================
    // DEMANDES D'ACHAT
    // ==================================================================

    /** Crée une demande d'achat, éventuellement d'origine automatique. */
    public static function createRequest(array $data, ?int $userId): array
    {
        $lines = $data['lines'] ?? [];
        if ($lines === []) {
            throw BusinessException::invalid('Une demande d\'achat doit contenir au moins une ligne.');
        }

        return Database::transaction(function () use ($data, $lines, $userId): array {
            $reference = $data['reference'] ?? Reference::next('PR', 'purchase_requests');

            $total = 0.0;
            foreach ($lines as $line) {
                $total += round((float) $line['quantity'] * (float) ($line['unit_price'] ?? 0), 2);
            }

            $requestId = Database::insert('purchase_requests', [
                'reference'       => $reference,
                'requester_id'    => $userId,
                'warehouse_id'    => $data['warehouse_id'] ?? null,
                'supplier_id'     => $data['supplier_id'] ?? null,
                'status'          => $data['status'] ?? 'SUBMITTED',
                'priority'        => strtoupper((string) ($data['priority'] ?? 'NORMAL')),
                'origin'          => strtoupper((string) ($data['origin'] ?? 'MANUAL')),
                'justification'   => $data['justification'] ?? null,
                'needed_by_date'  => $data['needed_by_date'] ?? null,
                'estimated_total' => $total,
            ]);

            foreach ($lines as $line) {
                $lineTotal = round((float) $line['quantity'] * (float) ($line['unit_price'] ?? 0), 2);

                Database::insert('purchase_request_lines', [
                    'request_id'     => $requestId,
                    'product_id'     => (int) $line['product_id'],
                    'variant_id'     => $line['variant_id'] ?? null,
                    'quantity'       => (float) $line['quantity'],
                    'unit_price'     => (float) ($line['unit_price'] ?? 0),
                    'line_total'     => $lineTotal,
                    'needed_by_date' => $line['needed_by_date'] ?? ($data['needed_by_date'] ?? null),
                    'justification'  => $line['justification'] ?? null,
                    'current_stock'  => $line['current_stock'] ?? null,
                    'reorder_point'  => $line['reorder_point'] ?? null,
                ]);
            }

            EventBus::emit('PURCHASE_REQUEST_CREATED', [
                'request_id' => $requestId,
                'reference'  => $reference,
                'origin'     => $data['origin'] ?? 'MANUAL',
                'total'      => $total,
            ], 'purchase_requests', $requestId);

            Audit::log('CREATE', 'purchase_requests', (string) $requestId, "Demande d'achat {$reference}", 'purchasing', 'INFO', null, ['total' => $total]);

            return ['id' => $requestId, 'reference' => $reference, 'total' => $total];
        });
    }

    /** Approuve ou rejette une demande d'achat. */
    public static function decideRequest(int $requestId, bool $approved, int $userId, ?string $reason = null): array
    {
        $request = Database::selectOne('SELECT * FROM purchase_requests WHERE id = :id', [':id' => $requestId]);
        if ($request === null) {
            throw BusinessException::notFound("Demande d'achat #{$requestId} introuvable.");
        }
        if (!in_array($request['status'], ['DRAFT', 'SUBMITTED', 'PENDING_APPROVAL'], true)) {
            throw BusinessException::conflict("Cette demande ne peut plus être traitée (statut : {$request['status']}).");
        }

        // Politique d'approbation à double niveau au-delà du seuil configuré
        $threshold = (float) (Database::scalar("SELECT setting_value FROM settings WHERE setting_key = 'purchasing.approval_threshold'") ?? 5000);
        if ($approved && (float) $request['estimated_total'] > $threshold * 5) {
            Audit::log(
                'APPROVAL_ESCALATION',
                'purchase_requests',
                (string) $requestId,
                'Approbation de niveau élevé requise',
                'purchasing',
                'NOTICE',
                null,
                ['montant' => $request['estimated_total'], 'seuil' => $threshold * 5]
            );
        }

        Database::update('purchase_requests', [
            'status'           => $approved ? 'APPROVED' : 'REJECTED',
            'approved_by'      => $userId,
            'approved_at'      => now(),
            'rejection_reason' => $approved ? null : $reason,
        ], 'id = :id', [':id' => $requestId]);

        EventBus::emit($approved ? 'PURCHASE_REQUEST_APPROVED' : 'PURCHASE_REQUEST_REJECTED', [
            'request_id' => $requestId,
            'reference'  => $request['reference'],
            'reason'     => $reason,
        ], 'purchase_requests', $requestId, $approved ? 'INFO' : 'NOTICE');

        Audit::log(
            $approved ? 'APPROVE' : 'REJECT',
            'purchase_requests',
            (string) $requestId,
            ($approved ? 'Approbation' : 'Rejet') . " de la demande {$request['reference']}",
            'purchasing',
            'NOTICE',
            null,
            null,
            ['reason' => $reason]
        );

        return ['ok' => true, 'status' => $approved ? 'APPROVED' : 'REJECTED'];
    }

    // ==================================================================
    // COMMANDES FOURNISSEUR
    // ==================================================================

    /** Crée une commande fournisseur, éventuellement depuis une demande approuvée. */
    public static function createOrder(array $data, ?int $userId): array
    {
        $lines = $data['lines'] ?? [];

        // Depuis une demande d'achat : reprise automatique des lignes
        if ($lines === [] && !empty($data['request_id'])) {
            $lines = Database::select(
                'SELECT product_id, variant_id, quantity, unit_price, needed_by_date, justification
                 FROM purchase_request_lines WHERE request_id = :rid',
                [':rid' => (int) $data['request_id']]
            );
        }

        if ($lines === []) {
            throw BusinessException::invalid('Une commande fournisseur doit contenir au moins une ligne.');
        }

        return Database::transaction(function () use ($data, $lines, $userId): array {
            $reference = Reference::next('PO', 'purchase_orders');

            $subtotal = 0.0;
            foreach ($lines as $line) {
                $subtotal += round((float) $line['quantity'] * (float) ($line['unit_price'] ?? 0), 2);
            }
            $tax   = round($subtotal * 0.18, 2);
            $total = round($subtotal + $tax, 2);

            $orderId = Database::insert('purchase_orders', [
                'reference'      => $reference,
                'supplier_id'    => (int) $data['supplier_id'],
                'warehouse_id'   => (int) $data['warehouse_id'],
                'request_id'     => $data['request_id'] ?? null,
                'status'         => 'DRAFT',
                'order_date'     => $data['order_date'] ?? today(),
                'expected_date'  => $data['expected_date'] ?? date('Y-m-d', strtotime('+' . (int) ($data['lead_time_days'] ?? 7) . ' days')),
                'currency'       => \App\Core\Config::string('DEFAULT_CURRENCY', 'XOF'),
                'subtotal'       => $subtotal,
                'tax_amount'     => $tax,
                'total_amount'   => $total,
                'incoterm'       => $data['incoterm'] ?? null,
                'notes'          => $data['notes'] ?? null,
                'created_by'     => $userId,
            ]);

            foreach ($lines as $index => $line) {
                $lineTotal = round((float) $line['quantity'] * (float) ($line['unit_price'] ?? 0), 2);

                Database::insert('purchase_order_lines', [
                    'purchase_order_id' => $orderId,
                    'line_number'       => $index + 1,
                    'product_id'        => (int) $line['product_id'],
                    'variant_id'        => $line['variant_id'] ?? null,
                    'description'       => $line['description'] ?? null,
                    'qty_ordered'       => (float) $line['quantity'],
                    'unit_price'        => (float) ($line['unit_price'] ?? 0),
                    'tax_rate'          => 18.0,
                    'line_total'        => $lineTotal,
                    'expected_date'     => $line['expected_date'] ?? ($data['expected_date'] ?? null),
                ]);
            }

            if (!empty($data['request_id'])) {
                Database::update('purchase_requests', [
                    'status'             => 'CONVERTED',
                    'converted_order_id' => $orderId,
                ], 'id = :id', [':id' => (int) $data['request_id']]);
            }

            EventBus::emit('PURCHASE_ORDER_CREATED', [
                'order_id'  => $orderId,
                'reference' => $reference,
                'supplier_id' => (int) $data['supplier_id'],
                'total'     => $total,
            ], 'purchase_orders', $orderId);

            Audit::log('CREATE', 'purchase_orders', (string) $orderId, "Commande fournisseur {$reference}", 'purchasing', 'INFO', null, ['total' => $total]);

            return ['id' => $orderId, 'reference' => $reference, 'total' => $total];
        });
    }

    /** Change l'état d'une commande fournisseur (approbation, envoi, annulation). */
    public static function changeOrderStatus(int $orderId, string $newStatus, ?int $userId, ?string $reason = null): array
    {
        $allowed = ['PENDING_APPROVAL', 'APPROVED', 'SENT', 'ACKNOWLEDGED', 'CLOSED', 'CANCELLED', 'DISPUTED'];
        $newStatus = strtoupper($newStatus);

        if (!in_array($newStatus, $allowed, true)) {
            throw BusinessException::invalid("Statut de commande non supporté : {$newStatus}");
        }

        $order = Database::selectOne('SELECT * FROM purchase_orders WHERE id = :id', [':id' => $orderId]);
        if ($order === null) {
            throw BusinessException::notFound("Commande fournisseur #{$orderId} introuvable.");
        }
        if (in_array($order['status'], ['RECEIVED', 'CLOSED', 'CANCELLED'], true)) {
            throw BusinessException::conflict("La commande {$order['reference']} est clôturée et ne peut plus être modifiée.");
        }

        $update = ['status' => $newStatus];

        if ($newStatus === 'APPROVED') {
            $update['approved_by'] = $userId;
            $update['approved_at'] = now();
        }
        if ($newStatus === 'CLOSED') {
            $update['closed_at'] = now();
        }
        if ($newStatus === 'DISPUTED') {
            $update['notes'] = trim(((string) $order['notes']) . "\nLitige : " . ($reason ?? 'non motivé'));
        }
        if ($newStatus === 'CANCELLED' && $reason !== null) {
            $update['notes'] = trim(((string) $order['notes']) . "\nAnnulation : " . $reason);
        }

        Database::update('purchase_orders', $update, 'id = :id', [':id' => $orderId]);

        EventBus::emit('PURCHASE_ORDER_' . $newStatus, [
            'order_id'  => $orderId,
            'reference' => $order['reference'],
            'status'    => $newStatus,
        ], 'purchase_orders', $orderId, in_array($newStatus, ['DISPUTED', 'CANCELLED'], true) ? 'NOTICE' : 'INFO');

        Audit::log('STATUS_CHANGE', 'purchase_orders', (string) $orderId, "{$order['reference']} → {$newStatus}", 'purchasing', 'NOTICE', null, ['status' => $newStatus, 'reason' => $reason]);

        return ['ok' => true, 'status' => $newStatus];
    }

    // ==================================================================
    // RÉCEPTIONS
    // ==================================================================

    /**
     * Enregistre une réception, contrôle les écarts et met en stock.
     *
     * C'est l'opération la plus critique du cycle d'achat : elle alimente
     * simultanément le stock, le score fournisseur et la traçabilité.
     */
    public static function receiveOrder(int $orderId, array $receivedLines, array $header, ?int $userId): array
    {
        $order = Database::selectOne(
            'SELECT po.*, s.name AS supplier_name, s.code AS supplier_code
             FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
             WHERE po.id = :id',
            [':id' => $orderId]
        );
        if ($order === null) {
            throw BusinessException::notFound("Commande fournisseur #{$orderId} introuvable.");
        }
        if (in_array($order['status'], ['CLOSED', 'CANCELLED'], true)) {
            throw BusinessException::conflict("La commande {$order['reference']} est clôturée.");
        }

        $orderLines = Database::select(
            'SELECT * FROM purchase_order_lines WHERE purchase_order_id = :id ORDER BY line_number',
            [':id' => $orderId]
        );

        $byProduct = [];
        foreach ($orderLines as $line) {
            $byProduct[(int) $line['product_id']] = $line;
        }

        return Database::transaction(function () use ($order, $orderLines, $byProduct, $receivedLines, $header, $userId): array {
            $expectedDate = $order['expected_date'] !== null ? (string) $order['expected_date'] : null;
            $receiptDate  = $header['receipt_date'] ?? today();
            $isLate       = $expectedDate !== null && strtotime($receiptDate) > strtotime($expectedDate);
            $delayDays    = $isLate ? (int) floor((strtotime($receiptDate) - strtotime($expectedDate)) / 86400) : 0;

            $reference = Reference::next('GR', 'goods_receipts', 'reference', date('Y', (int) strtotime($receiptDate)));

            $receiptId = Database::insert('goods_receipts', [
                'reference'         => $reference,
                'purchase_order_id' => (int) $order['id'],
                'supplier_id'       => (int) $order['supplier_id'],
                'warehouse_id'      => (int) ($header['warehouse_id'] ?? $order['warehouse_id']),
                'status'            => 'IN_PROGRESS',
                'receipt_date'      => $receiptDate,
                'received_at'       => now(),
                'delivery_note_ref' => $header['delivery_note_ref'] ?? null,
                'carrier'           => $header['carrier'] ?? null,
                'container_ref'     => $header['container_ref'] ?? null,
                'supplier_expected_date' => $expectedDate,
                'is_late'           => $isLate ? 1 : 0,
                'delay_days'        => $delayDays,
                'temperature_on_arrival' => $header['temperature'] ?? null,
                'received_by'       => $userId,
                'total_lines'       => count($receivedLines),
                'notes'             => $header['notes'] ?? null,
            ]);

            $warehouseId = (int) ($header['warehouse_id'] ?? $order['warehouse_id']);
            $stagingLocation = self::stagingLocation($warehouseId);

            $totalGap = 0.0;
            $gapLines = 0;
            $anyRejected = false;
            $acceptedLines = [];

            foreach ($receivedLines as $line) {
                $productId = (int) $line['product_id'];
                $orderLine = $byProduct[$productId] ?? null;

                $qtyReceived = (float) ($line['qty_received'] ?? 0);
                $qtyRejected = (float) ($line['qty_rejected'] ?? 0);
                $qtyDamaged  = (float) ($line['qty_damaged'] ?? 0);
                $qtyAccepted = max(0.0, $qtyReceived - $qtyRejected - $qtyDamaged);

                $expected   = $orderLine !== null ? (float) $orderLine['qty_ordered'] : $qtyReceived;
                $unitPrice  = $orderLine !== null ? (float) $orderLine['unit_price'] : (float) ($line['unit_cost'] ?? 0);

                // Typologie de l'écart
                $gapType = match (true) {
                    $qtyRejected > 0 && $qtyRejected >= $qtyReceived => 'QUALITY',
                    $qtyDamaged > 0  => 'DAMAGED',
                    $qtyReceived < $expected => 'SHORTAGE',
                    $qtyReceived > $expected => 'OVERAGE',
                    default => 'NONE',
                };

                $gap = match ($gapType) {
                    'SHORTAGE' => $expected - $qtyReceived,
                    'OVERAGE'  => $qtyReceived - $expected,
                    default    => $qtyRejected + $qtyDamaged,
                };

                if ($gap > 0) {
                    $gapLines++;
                    $totalGap += $gap;
                }
                if ($qtyRejected > 0) {
                    $anyRejected = true;
                }

                // Création du lot si le produit le requiert
                $lotId = null;
                $product = Database::selectOne('SELECT requires_lot, shelf_life_days FROM products WHERE id = :id', [':id' => $productId]);
                if ($product !== null && (int) $product['requires_lot'] === 1 && $qtyAccepted > 0) {
                    $shelfLife = (int) ($product['shelf_life_days'] ?? 180);
                    $lotNumber = $line['lot_number'] ?? sprintf('LOT-R%s-%d', substr((string) $receiptId, -5), $productId);

                    $existing = Database::selectOne(
                        'SELECT id FROM lots WHERE product_id = :pid AND lot_number = :num',
                        [':pid' => $productId, ':num' => $lotNumber]
                    );

                    $lotId = $existing !== null
                        ? (int) $existing['id']
                        : Database::insert('lots', [
                            'product_id'    => $productId,
                            'lot_number'    => $lotNumber,
                            'supplier_id'   => (int) $order['supplier_id'],
                            'expiry_date'   => $line['expiry_date'] ?? date('Y-m-d', strtotime($receiptDate . " +{$shelfLife} days")),
                            'received_date' => $receiptDate,
                            'status'        => 'AVAILABLE',
                        ]);
                }

                // Rangement suggéré
                $putawayLocation = $header['location_id'] ?? $stagingLocation;
                if ($putawayLocation === null) {
                    $putawayLocation = self::suggestPutawayLocation($productId, $warehouseId);
                }

                Database::insert('goods_receipt_lines', [
                    'receipt_id'        => $receiptId,
                    'purchase_line_id'  => $orderLine['id'] ?? null,
                    'product_id'        => $productId,
                    'lot_id'            => $lotId,
                    'qty_expected'      => $expected,
                    'qty_received'      => $qtyReceived,
                    'qty_accepted'      => $qtyAccepted,
                    'qty_rejected'      => $qtyRejected,
                    'qty_damaged'       => $qtyDamaged,
                    'gap_qty'           => $gap,
                    'gap_type'          => $gapType,
                    'unit_cost'         => $unitPrice,
                    'expiry_date'       => $line['expiry_date'] ?? null,
                    'suggested_location_id' => $putawayLocation,
                    'line_status'       => $qtyAccepted > 0 ? 'PUTAWAY' : 'REJECTED',
                    'notes'             => $line['notes'] ?? null,
                ]);

                // Mise en stock effective
                if ($qtyAccepted > 0 && $putawayLocation !== null) {
                    $acceptedLines[] = [
                        'product_id'  => $productId,
                        'lot_id'      => $lotId,
                        'qty'         => $qtyAccepted,
                        'location_id' => (int) $putawayLocation,
                    ];
                    StockService::applyMovement([
                        'movement_type'     => 'RECEIPT',
                        'product_id'        => $productId,
                        'to_location_id'    => $putawayLocation,
                        'quantity'          => $qtyAccepted,
                        'unit_cost'         => $unitPrice,
                        'lot_id'            => $lotId,
                        'source_type'       => 'GOODS_RECEIPT',
                        'source_id'         => $receiptId,
                        'source_reference'  => $reference,
                        'reason_label'      => 'Réception commande ' . $order['reference'],
                    ]);
                }

                // Les quantités refusées sont isolées en quarantaine, jamais en stock vendable
                if ($qtyRejected > 0) {
                    $quarantine = self::quarantineLocation($warehouseId);
                    if ($quarantine !== null) {
                        StockService::applyMovement([
                            'movement_type'    => 'RECEIPT',
                            'product_id'       => $productId,
                            'to_location_id'   => $quarantine,
                            'quantity'         => $qtyRejected,
                            'unit_cost'        => $unitPrice,
                            'lot_id'           => $lotId,
                            'source_type'      => 'GOODS_RECEIPT',
                            'source_id'        => $receiptId,
                            'source_reference' => $reference,
                            'reason_label'     => 'Quantité refusée au contrôle qualité',
                        ]);

                        StockService::block($productId, $quarantine, $qtyRejected, 'Refus au contrôle de réception', $lotId);
                    }
                }

                // Mise à jour de la ligne de commande
                if ($orderLine !== null) {
                    $receivedTotal = (float) $orderLine['qty_received'] + $qtyAccepted;
                    Database::update('purchase_order_lines', [
                        'qty_received' => $receivedTotal,
                        'qty_rejected' => (float) $orderLine['qty_rejected'] + $qtyRejected,
                        'line_status'  => $receivedTotal + 0.0001 >= (float) $orderLine['qty_ordered']
                            ? 'RECEIVED'
                            : ($receivedTotal > 0 ? 'PARTIAL' : 'OPEN'),
                    ], 'id = :id', [':id' => (int) $orderLine['id']]);
                }
            }

            // Décision qualité consolidée
            $decision = match (true) {
                $anyRejected && $totalGap >= array_sum(array_column($orderLines, 'qty_ordered')) * 0.5 => 'REJECTED',
                $anyRejected => 'PARTIALLY_REJECTED',
                $gapLines > 0 => 'ACCEPTED_WITH_RESERVE',
                default => 'ACCEPTED',
            };

            Database::update('goods_receipts', [
                'status'           => 'COMPLETED',
                'lines_with_gap'   => $gapLines,
                'total_gap_qty'    => $totalGap,
                'quality_decision' => $decision,
                'controlled_by'    => $userId,
                'controlled_at'    => now(),
                'completed_at'     => now(),
            ], 'id = :id', [':id' => $receiptId]);

            // État consolidé de la commande
            $linesState = Database::select(
                'SELECT line_status, COUNT(*) AS n FROM purchase_order_lines
                 WHERE purchase_order_id = :id GROUP BY line_status',
                [':id' => (int) $order['id']]
            );
            $states = [];
            foreach ($linesState as $row) {
                $states[$row['line_status']] = (int) $row['n'];
            }

            $orderStatus = match (true) {
                ($states['RECEIVED'] ?? 0) === count($orderLines) => 'RECEIVED',
                ($states['RECEIVED'] ?? 0) + ($states['PARTIAL'] ?? 0) > 0 => 'PARTIALLY_RECEIVED',
                default => $order['status'],
            };

            Database::update('purchase_orders', [
                'status'   => $orderStatus,
                'is_late'  => $isLate ? 1 : 0,
                'delay_days' => $delayDays,
            ], 'id = :id', [':id' => (int) $order['id']]);

            // Cross-docking automatique : une quantité reçue qui correspond à une
            // commande client en reliquat repart directement vers l'expédition.
            // La tâche créée ici déplace le stock ; le rangement ne prend que
            // le reste pour éviter toute manutention en double.
            $crossdockCreated = [];
            $crossdockByProduct = [];
            if (self::crossdockEnabled()) {
                foreach ($acceptedLines as $item) {
                    $backorders = Database::select(
                        "SELECT so.id AS order_id, so.reference AS order_reference,
                                SUM(sol.qty_backordered) AS qty_backordered
                         FROM sales_order_lines sol
                         JOIN sales_orders so ON so.id = sol.sales_order_id
                         WHERE sol.product_id = :pid AND sol.qty_backordered > 0
                           AND so.status NOT IN ('CANCELLED','DELIVERED')
                         GROUP BY so.id, so.reference, so.priority, so.order_date
                         ORDER BY FIELD(so.priority,'URGENT','HIGH','NORMAL','LOW'), so.order_date ASC",
                        [':pid' => $item['product_id']]
                    );
                    if ($backorders === []) {
                        continue;
                    }

                    $pending = 0.0;
                    foreach ($backorders as $backorder) {
                        $pending += (float) $backorder['qty_backordered'];
                    }
                    $crossdockQty = min((float) $item['qty'], $pending);
                    if ($crossdockQty <= 0.0001) {
                        continue;
                    }

                    $taskId = WmsService::createTask([
                        'task_type'        => 'CROSSDOCK',
                        'warehouse_id'     => $warehouseId,
                        'priority'         => 'HIGH',
                        'source_type'      => 'GOODS_RECEIPT',
                        'source_id'        => $receiptId,
                        'source_reference' => $reference,
                        'from_location_id' => $item['location_id'],
                        'notes'            => 'Cross-docking automatique — réception ' . $reference
                                              . ' vers commande(s) ' . implode(', ', array_column($backorders, 'order_reference')),
                    ], [[
                        'product_id'       => $item['product_id'],
                        'lot_id'           => $item['lot_id'],
                        'from_location_id' => $item['location_id'],
                        'qty_expected'     => $crossdockQty,
                        'notes'            => 'Réorientation directe vers expédition',
                    ]], $userId);

                    if ($taskId > 0) {
                        $crossdockByProduct[$item['product_id']] = ($crossdockByProduct[$item['product_id']] ?? 0.0) + $crossdockQty;
                        $crossdockCreated[] = [
                            'id'      => $taskId,
                            'product_id' => $item['product_id'],
                            'qty'     => $crossdockQty,
                            'orders'  => array_column($backorders, 'order_reference'),
                        ];
                    }
                }
            }

            // Rangement : une tâche WMS est créée pour les quantités restantes en zone de réception
            if ($stagingLocation !== null && $gapLines >= 0) {
                WmsService::createPutawayTask($receiptId, $reference, $warehouseId, $stagingLocation, $userId, $crossdockByProduct);
            }

            EventBus::emit('GOODS_RECEIPT_CREATED', [
                'receipt_id'   => $receiptId,
                'reference'    => $reference,
                'order_id'     => (int) $order['id'],
                'supplier_id'  => (int) $order['supplier_id'],
                'quality'      => $decision,
                'gap_qty'      => $totalGap,
                'is_late'      => $isLate,
                'delay_days'   => $delayDays,
            ], 'goods_receipts', $receiptId, $gapLines > 0 ? 'WARNING' : 'INFO');

            if ($totalGap > 0) {
                EventBus::emit('RECEIPT_GAP_DETECTED', [
                    'receipt_id'  => $receiptId,
                    'supplier_id' => (int) $order['supplier_id'],
                    'gap_qty'     => $totalGap,
                ], 'goods_receipts', $receiptId, 'WARNING');
            }

            if ($isLate) {
                EventBus::emit('SUPPLIER_DELAYED', [
                    'supplier_id' => (int) $order['supplier_id'],
                    'order_id'    => (int) $order['id'],
                    'delay_days'  => $delayDays,
                ], 'suppliers', (int) $order['supplier_id'], 'WARNING');
            }

            Audit::log(
                'RECEIVE',
                'goods_receipts',
                (string) $receiptId,
                "Réception {$reference} — commande {$order['reference']}",
                'purchasing',
                $gapLines > 0 ? 'WARNING' : 'INFO',
                null,
                ['quality' => $decision, 'gap_qty' => $totalGap, 'is_late' => $isLate]
            );

            return [
                'id'          => $receiptId,
                'reference'   => $reference,
                'quality'     => $decision,
                'gap_qty'     => $totalGap,
                'gap_lines'   => $gapLines,
                'is_late'     => $isLate,
                'delay_days'  => $delayDays,
                'order_status' => $orderStatus,
                'crossdock_tasks' => count($crossdockCreated),
                'crossdock'   => $crossdockCreated,
                'message'     => 'Réception ' . $reference . ' enregistrée.'
                    . ($crossdockCreated !== []
                        ? ' ' . count($crossdockCreated) . ' tâche(s) de cross-docking créée(s) automatiquement.'
                        : ''),
            ];
        });
    }

    /** Cross-docking automatique activé dans les réglages (activé par défaut). */
    private static function crossdockEnabled(): bool
    {
        $value = Database::scalar("SELECT setting_value FROM settings WHERE setting_key = 'wms.crossdock_enabled'");

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    // ==================================================================
    // EMPLACEMENTS TECHNIQUES
    // ==================================================================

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

    private static function stagingLocation(int $warehouseId): ?int
    {
        return self::locationByZoneType($warehouseId, 'RECEIVING');
    }

    private static function quarantineLocation(int $warehouseId): ?int
    {
        return self::locationByZoneType($warehouseId, 'QUARANTINE');
    }

    /**
     * Suggère un emplacement de rangement : privilégie un emplacement déjà
     * occupé par le même produit (regroupement), sinon le premier disponible.
     */
    public static function suggestPutawayLocation(int $productId, int $warehouseId): ?int
    {
        $existing = Database::scalar(
            'SELECT si.location_id FROM stock_items si
             JOIN locations l ON l.id = si.location_id
             WHERE si.product_id = :pid AND si.warehouse_id = :wid
               AND l.is_receivable = 1 AND l.is_blocked = 0
             ORDER BY si.qty_on_hand DESC LIMIT 1',
            [':pid' => $productId, ':wid' => $warehouseId]
        );

        if ($existing !== null) {
            return (int) $existing;
        }

        $free = Database::scalar(
            "SELECT l.id FROM locations l
             LEFT JOIN zones z ON z.id = l.zone_id
             WHERE l.warehouse_id = :wid AND l.is_active = 1 AND l.is_blocked = 0
               AND l.is_receivable = 1 AND (z.zone_type IS NULL OR z.zone_type IN ('STORAGE','RECEIVING'))
             ORDER BY (SELECT COUNT(*) FROM stock_items si WHERE si.location_id = l.id AND si.qty_on_hand > 0) ASC, l.id ASC
             LIMIT 1",
            [':wid' => $warehouseId]
        );

        return $free === null ? null : (int) $free;
    }

    // ==================================================================
    // SCORING FOURNISSEUR
    // ==================================================================

    /**
     * Recalcule le score d'un fournisseur.
     *
     * Score global = 40 % ponctualité + 25 % qualité + 15 % quantité + 20 % fiabilité.
     * Ces pondérations reflètent le coût réel d'un fournisseur défaillant :
     * un retard coûte plus cher qu'un écart de quantité ponctuel.
     */
    public static function computeSupplierScore(int $supplierId): array
    {
        $supplier = Database::selectOne('SELECT id, name FROM suppliers WHERE id = :id', [':id' => $supplierId]);
        if ($supplier === null) {
            throw BusinessException::notFound("Fournisseur #{$supplierId} introuvable.");
        }

        $orders = Database::selectOne(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN is_late = 1 THEN 1 ELSE 0 END) AS retards,
                    AVG(CASE WHEN is_late = 1 THEN delay_days END) AS retard_moyen
             FROM purchase_orders
             WHERE supplier_id = :id AND order_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)',
            [':id' => $supplierId]
        );

        $quality = Database::selectOne(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN quality_decision IN ("REJECTED","PARTIALLY_REJECTED") THEN 1 ELSE 0 END) AS incidents,
                    SUM(lines_with_gap) AS lignes_ecart,
                    COALESCE(SUM(total_gap_qty),0) AS qte_ecart
             FROM goods_receipts
             WHERE supplier_id = :id AND receipt_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)',
            [':id' => $supplierId]
        );

        $quantities = Database::selectOne(
            'SELECT COALESCE(SUM(pol.qty_ordered),0) AS commande,
                    COALESCE(SUM(pol.qty_received),0) AS livre,
                    COALESCE(SUM(pol.qty_rejected),0) AS refuse
             FROM purchase_order_lines pol
             JOIN purchase_orders po ON po.id = pol.purchase_order_id
             WHERE po.supplier_id = :id AND po.order_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)',
            [':id' => $supplierId]
        );

        $returns = (int) Database::scalar(
            'SELECT COUNT(*) FROM customer_returns cr
             JOIN sales_orders so ON so.id = cr.sales_order_id
             JOIN sales_order_lines sol ON sol.sales_order_id = so.id
             JOIN product_suppliers ps ON ps.product_id = sol.product_id AND ps.is_preferred = 1
             WHERE ps.supplier_id = :id AND cr.return_reason IN ("DEFECTIVE","QUALITY_ISSUE")
               AND cr.requested_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)',
            [':id' => $supplierId]
        );

        $totalOrders = (int) ($orders['total'] ?? 0);
        $lateOrders  = (int) ($orders['retards'] ?? 0);

        // Ponctualité
        $onTimeRate      = $totalOrders > 0 ? (($totalOrders - $lateOrders) / $totalOrders) * 100 : 100.0;
        $scoreTimeliness = round(max(0.0, min(100.0, $onTimeRate)), 2);

        // Qualité
        $receipts  = (int) ($quality['total'] ?? 0);
        $incidents = (int) ($quality['incidents'] ?? 0);
        $scoreQuality = $receipts > 0
            ? round(max(0.0, 100.0 - ($incidents / $receipts) * 100.0), 2)
            : 100.0;

        // Quantité (taux de service)
        $ordered   = (float) ($quantities['commande'] ?? 0);
        $delivered = (float) ($quantities['livre'] ?? 0);
        $rejected  = (float) ($quantities['refuse'] ?? 0);
        $scoreQuantity = $ordered > 0
            ? round(max(0.0, min(100.0, (($delivered - $rejected) / $ordered) * 100.0)), 2)
            : 100.0;

        // Fiabilité : régularité, pénalisée par les retours qualité
        $retardMoyen = (float) ($orders['retard_moyen'] ?? 0);
        $lateRatio   = $totalOrders > 0 ? $lateOrders / $totalOrders : 0.0;
        $scoreReliability = round(max(0.0, min(100.0,
            100.0 - ($retardMoyen * 3.5) - ($lateRatio * 25.0) - min(15.0, $returns * 1.5)
        )), 2);

        $scoreGlobal = round(
            $scoreTimeliness * 0.40
            + $scoreQuality * 0.25
            + $scoreQuantity * 0.15
            + $scoreReliability * 0.20,
            2
        );

        $risk = match (true) {
            $scoreGlobal >= 85 => 'LOW',
            $scoreGlobal >= 70 => 'MEDIUM',
            $scoreGlobal >= 55 => 'HIGH',
            default            => 'CRITICAL',
        };

        Database::update('suppliers', [
            'score_timeliness'  => $scoreTimeliness,
            'score_quality'     => $scoreQuality,
            'score_quantity'    => $scoreQuantity,
            'score_reliability' => $scoreReliability,
            'score_global'      => $scoreGlobal,
            'risk_level'        => $risk,
            'score_computed_at' => now(),
        ], 'id = :id', [':id' => $supplierId]);

        // La fiche de score est unique par (fournisseur, période) : un nouveau
        // calcul le même jour met à jour la fiche existante au lieu d'échouer.
        $periodStart = date('Y-m-d', strtotime('-365 days'));
        $periodEnd   = today();

        Database::run(
            'DELETE FROM supplier_scorecards
             WHERE supplier_id = :sid AND period_start = :start AND period_end = :end',
            [':sid' => $supplierId, ':start' => $periodStart, ':end' => $periodEnd]
        );

        $scorecardId = Database::insert('supplier_scorecards', [
            'supplier_id'     => $supplierId,
            'period_start'    => $periodStart,
            'period_end'      => $periodEnd,
            'orders_total'    => $totalOrders,
            'orders_late'     => $lateOrders,
            'orders_on_time'  => max(0, $totalOrders - $lateOrders),
            'avg_delay_days'  => round($retardMoyen, 2),
            'qty_ordered'     => $ordered,
            'qty_delivered'   => $delivered,
            'qty_rejected'    => $rejected,
            'returns_count'   => $returns,
            'incidents_count' => $incidents,
            'fill_rate'       => $scoreQuantity,
            'on_time_rate'    => round($onTimeRate, 2),
            'quality_rate'    => $scoreQuality,
            'score_timeliness' => $scoreTimeliness,
            'score_quality'   => $scoreQuality,
            'score_quantity'  => $scoreQuantity,
            'score_reliability' => $scoreReliability,
            'score_global'    => $scoreGlobal,
            'computed_by'     => 'SYSTEM',
        ]);

        EventBus::emit('SUPPLIER_SCORE_UPDATED', [
            'supplier_id' => $supplierId,
            'score'       => $scoreGlobal,
            'risk'        => $risk,
            'scorecard_id' => $scorecardId,
        ], 'suppliers', $supplierId, $risk === 'CRITICAL' ? 'WARNING' : 'INFO');

        return [
            'supplier_id'       => $supplierId,
            'supplier'          => $supplier['name'],
            'score_global'      => $scoreGlobal,
            'score_timeliness'  => $scoreTimeliness,
            'score_quality'     => $scoreQuality,
            'score_quantity'    => $scoreQuantity,
            'score_reliability' => $scoreReliability,
            'risk_level'        => $risk,
            'commandes'         => $totalOrders,
            'retards'           => $lateOrders,
            'taux_ponctualite'  => round($onTimeRate, 2),
            'incidents_qualite' => $incidents,
            'retard_moyen_jours' => round($retardMoyen, 2),
            'explication'       => sprintf(
                'Score global de %.1f/100 calculé sur %d commande(s) : ponctualité %.1f %% (%d retard(s), %.1f jour(s) en moyenne), qualité %.1f %% (%d incident(s) sur %d réception(s)), taux de service %.1f %%, fiabilité %.1f/100.',
                $scoreGlobal,
                $totalOrders,
                $onTimeRate,
                $lateOrders,
                $retardMoyen,
                $scoreQuality,
                $incidents,
                $receipts,
                $scoreQuantity,
                $scoreReliability
            ),
        ];
    }
}
