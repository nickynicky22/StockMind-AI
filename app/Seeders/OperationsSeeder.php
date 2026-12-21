<?php
declare(strict_types=1);

namespace App\Seeders;

use App\Core\AlertEngine;
use App\Core\Database;
use App\Core\EventBus;

/**
 * OperationsSeeder — historique opérationnel sur 12 mois.
 *
 * Produit un jeu de données réaliste (tendance, saisonnalité, aléa, retards
 * fournisseur, retours, écarts d'inventaire) afin que l'analytique, les
 * prévisions et la détection d'anomalies disposent d'une matière crédible.
 */
final class OperationsSeeder
{
    private const HISTORY_DAYS = 365;

    /** @var array<int,array<string,mixed>> */
    private array $products = [];

    /** @var array<int,array<string,mixed>> */
    private array $warehouses = [];

    /** @var array<int,array<string,mixed>> */
    private array $locationsByZone = [];

    /** @var string[] */
    private array $movementBuffer = [];

    private int $movementCount = 0;

    public static function run(): array
    {
        $seeder = new self();
        return [
            'lots'        => $seeder->createLots(),
            'stock'       => $seeder->createStock(),
            'series'      => $seeder->createSerialNumbers(),
            'achats'      => $seeder->generatePurchases(),
            'ventes'      => $seeder->generateSales(),
            'retours'     => $seeder->generateReturns(),
            'inventaires' => $seeder->generateInventoryAdjustments(),
            'mouvements'  => $seeder->flushMovements(),
            'alertes'     => $seeder->raiseAlerts(),
            'previsions'  => $seeder->generateForecasts(),
            'anomalies'   => $seeder->generateAnomalies(),
            'scores'      => $seeder->computeSupplierScores(),
        ];
    }

    private function __construct()
    {
        $this->products   = Database::select('SELECT * FROM products WHERE is_active = 1 ORDER BY id');
        $this->warehouses = Database::select('SELECT id, code, name, warehouse_type FROM warehouses WHERE is_active = 1 ORDER BY id');
    }

    // ==================================================================
    // LOTS
    // ==================================================================

    private function createLots(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM lots') > 0) {
            return 0;
        }

        $rows = [];
        foreach ($this->products as $product) {
            if ((int) $product['requires_lot'] !== 1) {
                continue;
            }

            $shelfLife = (int) ($product['shelf_life_days'] ?? 180);
            $lotCount  = $shelfLife < 30 ? 6 : 3;

            for ($i = 0; $i < $lotCount; $i++) {
                // Réception plus ou moins ancienne
                $receivedOffset = random_int(5, min(240, max(10, $shelfLife - 5)));
                $receivedDate   = date('Y-m-d', strtotime("-{$receivedOffset} days"));
                $expiryDate     = date('Y-m-d', strtotime($receivedDate . " +{$shelfLife} days"));

                // Quelques lots volontairement proches de l'expiration
                if ($i === 0 && random_int(0, 100) < 35) {
                    $expiryDate = date('Y-m-d', strtotime('+' . random_int(-3, 20) . ' days'));
                }

                $status = 'AVAILABLE';
                if (strtotime($expiryDate) < time()) {
                    $status = 'EXPIRED';
                } elseif (strtotime($expiryDate) < strtotime('+10 days')) {
                    $status = 'QUARANTINE';
                }

                $rows[] = [
                    'product_id'       => (int) $product['id'],
                    'lot_number'       => sprintf('LOT-%s-%03d', substr((string) $product['sku'], -6), $i + 1),
                    'manufacture_date' => date('Y-m-d', strtotime($receivedDate . ' -10 days')),
                    'expiry_date'      => $expiryDate,
                    'received_date'    => $receivedDate,
                    'status'           => $status,
                    'notes'            => $status === 'EXPIRED' ? 'Lot dépassé — à détruire après contrôle.' : null,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            $this->batchInsert('lots', $chunk);
        }

        return count($rows);
    }

    // ==================================================================
    // STOCK INITIAL & EMPLACEMENTS
    // ==================================================================

    private function createStock(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM stock_items') > 0) {
            return 0;
        }

        // Emplacements éligibles par entrepôt.
        //
        // Le stock est placé en priorité sur des emplacements prélevables :
        // un stock qui n'est ni pickable ni réapprovisionné ne pourrait jamais
        // alimenter une commande, ce qui rendrait le parcours de vente
        // impossible dès l'installation. Les emplacements non prélevables
        // (niveaux hauts, quais, quarantaine) ne servent que de repli.
        $storageLocations = Database::select(
            "SELECT l.id, l.warehouse_id, l.max_qty, l.is_pickable, z.zone_type
             FROM locations l
             LEFT JOIN zones z ON z.id = l.zone_id
             WHERE l.is_receivable = 1 AND l.is_active = 1
             ORDER BY l.is_pickable DESC, l.id ASC"
        );

        $byWarehouse   = [];
        $byWarehousePickable = [];
        foreach ($storageLocations as $location) {
            $warehouseId = (int) $location['warehouse_id'];
            $byWarehouse[$warehouseId][] = $location;

            if ((int) ($location['is_pickable'] ?? 0) === 1) {
                $byWarehousePickable[$warehouseId][] = $location;
            }
        }

        if ($byWarehouse === []) {
            return 0;
        }

        // Les produits suivis par lot doivent être rattachés à un lot réel :
        // sans ce lien, le suivi d'expiration (règle FEFO) n'aurait aucune donnée.
        $lotsByProduct = [];
        foreach (Database::select('SELECT id, product_id FROM lots ORDER BY id') as $lot) {
            $lotsByProduct[(int) $lot['product_id']][] = (int) $lot['id'];
        }

        $rows = [];
        $warehouseIds = array_keys($byWarehouse);

        foreach ($this->products as $product) {
            // Chaque produit est présent dans 1 à 3 entrepôts
            $warehouseSample = $warehouseIds;
            shuffle($warehouseSample);
            $assigned = array_slice($warehouseSample, 0, random_int(1, min(3, count($warehouseSample))));

            foreach ($assigned as $warehouseId) {
                $locations = $byWarehousePickable[$warehouseId] ?? $byWarehouse[$warehouseId];
                $location  = $locations[array_rand($locations)];

                // Niveau de stock tiré autour du point de commande,
                // avec des cas volontaires de rupture et de surstock
                $reorder = (float) $product['reorder_point'];
                $roll    = random_int(1, 100);

                if ($roll <= 8) {
                    $qty = 0.0;                                    // rupture
                } elseif ($roll <= 25) {
                    $qty = round($reorder * (random_int(10, 60) / 100), 2);  // sous le seuil
                } elseif ($roll <= 90) {
                    $qty = round($reorder * (random_int(110, 260) / 100), 2); // normal
                } else {
                    $qty = round($reorder * (random_int(320, 520) / 100), 2); // surstock
                }

                // Une rupture reste matérialisée par une ligne de stock à zéro :
                // c'est ainsi qu'un entrepôt réel représente un produit dont
                // l'emplacement existe mais qui est vide. Les ruptures sont donc
                // visibles dans les vues analytiques et les alertes.
                $reserved = ($qty > 0 && $roll > 25 && $roll <= 90) ? round($qty * (random_int(0, 18) / 100), 2) : 0.0;
                $blocked  = ($qty > 0 && random_int(0, 100) < 7) ? round($qty * 0.05, 2) : 0.0;

                // Un produit suivi par lot est stocké sous un lot précis
                $lotId = null;
                if ((int) $product['requires_lot'] === 1 && $qty > 0 && isset($lotsByProduct[(int) $product['id']])) {
                    $candidates = $lotsByProduct[(int) $product['id']];
                    $lotId = $candidates[array_rand($candidates)];
                }

                $rows[] = [
                    'product_id'         => (int) $product['id'],
                    'variant_id'         => null,
                    'lot_id'             => $lotId,
                    'location_id'        => (int) $location['id'],
                    'warehouse_id'       => $warehouseId,
                    'qty_on_hand'        => $qty,
                    'qty_reserved'       => $reserved,
                    'qty_blocked'        => $blocked,
                    'qty_in_transit'     => ($qty > 0 && random_int(0, 100) < 15) ? round($reorder * 0.8, 2) : 0,
                    'qty_in_receiving'   => 0,
                    'qty_in_preparation' => ($qty > 0 && random_int(0, 100) < 10) ? round($qty * 0.08, 2) : 0,
                    'unit_cost'          => (float) $product['cost_price'],
                    'last_movement_at'   => date('Y-m-d H:i:s', strtotime('-' . random_int(0, 120) . ' days')),
                ];
            }
        }

        foreach (array_chunk($rows, 300) as $chunk) {
            $this->batchInsert('stock_items', $chunk);
        }

        return count($rows);
    }

    // ==================================================================
    // NUMÉROS DE SÉRIE
    // ==================================================================

    /**
     * Traçabilité unitaire des produits suivis en numéro de série.
     *
     * Chaque unité porte son emplacement réel (celui d'une ligne de stock du
     * produit) tant qu'elle est en stock, et son client lorsqu'elle a été
     * expédiée : l'écran de traçabilité montre ainsi tout le cycle de vie, de
     * la réception à l'expédition, retours et rebuts compris.
     */
    private function createSerialNumbers(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM serial_numbers') > 0) {
            return 0;
        }

        $customers = Database::select('SELECT id FROM customers ORDER BY id');
        if ($customers === []) {
            return 0;
        }

        // Emplacements réellement occupés par le produit, puis repli sur les
        // emplacements prélevables du premier entrepôt (produit en rupture).
        $fallback = Database::select(
            'SELECT id FROM locations WHERE is_pickable = 1 AND is_active = 1 ORDER BY id'
        );

        $rows = [];

        foreach ($this->products as $product) {
            if ((int) $product['requires_serial'] !== 1) {
                continue;
            }

            $locations = array_column(
                Database::select(
                    'SELECT DISTINCT location_id FROM stock_items WHERE product_id = :p AND qty_on_hand > 0 ORDER BY location_id',
                    [':p' => (int) $product['id']]
                ),
                'location_id'
            );

            if ($locations === []) {
                $locations = array_column($fallback, 'id');
            }

            $units = random_int(6, 14);

            for ($index = 0; $index < $units; $index++) {
                // Une unité est reçue puis, éventuellement, expédiée plus tard.
                $receivedAt = strtotime('-' . random_int(25, 300) . ' days');
                $roll       = random_int(1, 100);

                $status     = 'IN_STOCK';
                $locationId = $locations === [] ? null : (int) $locations[array_rand($locations)];
                $shippedAt  = null;
                $customerId = null;

                if ($roll > 70 && $roll <= 78) {
                    $status = 'RESERVED';
                } elseif ($roll > 78 && $roll <= 92) {
                    $status     = 'SHIPPED';
                    $locationId = null;
                    $shippedAt  = strtotime('+' . random_int(1, max(1, (int) ((time() - $receivedAt) / 86400) - 1)) . ' days', $receivedAt);
                    $customerId = (int) $customers[array_rand($customers)]['id'];
                } elseif ($roll > 92 && $roll <= 97) {
                    $status     = 'RETURNED';
                    $shippedAt  = strtotime('+' . random_int(1, max(1, (int) ((time() - $receivedAt) / 86400) - 1)) . ' days', $receivedAt);
                    $customerId = (int) $customers[array_rand($customers)]['id'];
                } elseif ($roll > 97) {
                    $status     = random_int(0, 1) === 1 ? 'SCRAPPED' : 'LOST';
                    $locationId = null;
                }

                $rows[] = [
                    'product_id'  => (int) $product['id'],
                    'lot_id'      => null,
                    'serial'      => sprintf('%s-SN-%05d', (string) $product['sku'], $index + 1),
                    'status'      => $status,
                    'location_id' => $locationId,
                    'received_at' => date('Y-m-d H:i:s', $receivedAt),
                    'shipped_at'  => $shippedAt === null ? null : date('Y-m-d H:i:s', $shippedAt),
                    'customer_id' => $customerId,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            $this->batchInsert('serial_numbers', $chunk);
        }

        return count($rows);
    }

    // ==================================================================
    // ACHATS
    // ==================================================================

    private function generatePurchases(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM purchase_orders') > 0) {
            return 0;
        }

        $suppliers = Database::select(
            'SELECT s.id, s.code, s.name, s.default_lead_time, s.risk_level, s.score_global
             FROM suppliers s WHERE s.status = :s',
            [':s' => 'ACTIVE']
        );
        if ($suppliers === []) {
            return 0;
        }

        $productsBySupplier = [];
        $links = Database::select(
            'SELECT ps.supplier_id, ps.product_id, ps.unit_price, ps.lead_time_days, ps.is_preferred, ps.min_order_qty
             FROM product_suppliers ps
             WHERE ps.is_preferred = 1'
        );
        foreach ($links as $link) {
            $productsBySupplier[(int) $link['supplier_id']][] = $link;
        }

        $created = 0;
        $mainWarehouse = (int) ($this->warehouses[0]['id'] ?? 0);
        if ($mainWarehouse === 0) {
            return 0;
        }

        // Une commande fournisseur par quinzaine pour les 12 derniers mois
        for ($weeksAgo = 52; $weeksAgo >= 0; $weeksAgo -= 2) {
            foreach ($suppliers as $supplier) {
                if (random_int(1, 100) > 62) {
                    continue;
                }

                $candidates = $productsBySupplier[(int) $supplier['id']] ?? [];
                if ($candidates === []) {
                    continue;
                }

                shuffle($candidates);
                $lineCount = min(count($candidates), random_int(2, 5));
                $selected  = array_slice($candidates, 0, $lineCount);

                $orderDate   = date('Y-m-d', strtotime("-{$weeksAgo} weeks"));
                $leadTime    = (int) $supplier['default_lead_time'];
                $expected    = date('Y-m-d', strtotime($orderDate . " +{$leadTime} days"));

                // Retard fournisseur corrélé à son niveau de risque
                $lateProbability = match ($supplier['risk_level']) {
                    'CRITICAL' => 65, 'HIGH' => 45, 'MEDIUM' => 25, default => 10,
                };
                $isLate    = random_int(1, 100) <= $lateProbability;
                $delayDays = $isLate ? random_int(2, 21) : 0;
                $actual    = date('Y-m-d', strtotime($expected . " +{$delayDays} days"));

                $subtotal = 0.0;
                $lines    = [];
                foreach ($selected as $candidate) {
                    $qty   = max((float) $candidate['min_order_qty'], round(random_int(20, 260) / 10, 1));
                    $price = (float) $candidate['unit_price'];
                    $total = round($qty * $price, 2);
                    $subtotal += $total;

                    $lines[] = [
                        'product_id'  => (int) $candidate['product_id'],
                        'qty_ordered' => $qty,
                        'unit_price'  => $price,
                        'line_total'  => $total,
                    ];
                }

                $tax   = round($subtotal * 0.18, 2);
                $total = round($subtotal + $tax, 2);

                // Les commandes récentes restent en cours
                $status = match (true) {
                    $weeksAgo <= 1  => random_int(0, 1) === 0 ? 'SENT' : 'ACKNOWLEDGED',
                    $weeksAgo <= 3  => random_int(0, 1) === 0 ? 'PARTIALLY_RECEIVED' : 'RECEIVED',
                    default         => random_int(1, 100) <= 95 ? 'RECEIVED' : 'CLOSED',
                };

                $poId = Database::insert('purchase_orders', [
                    'reference'        => sprintf('PO-%s-%06d', date('Y', strtotime($orderDate)), $created + 1),
                    'supplier_id'      => (int) $supplier['id'],
                    'warehouse_id'     => $mainWarehouse,
                    'status'           => $status,
                    'order_date'       => $orderDate,
                    'expected_date'    => $expected,
                    'confirmed_date'   => $isLate ? date('Y-m-d', strtotime($orderDate . ' +' . random_int(1, 5) . ' days')) : $orderDate,
                    'currency'         => 'XOF',
                    'subtotal'         => $subtotal,
                    'tax_amount'       => $tax,
                    'shipping_amount'  => 0,
                    'discount_amount'  => 0,
                    'total_amount'     => $total,
                    'is_late'          => $isLate && in_array($status, ['RECEIVED', 'CLOSED'], true) ? 1 : 0,
                    'delay_days'       => in_array($status, ['RECEIVED', 'CLOSED'], true) ? $delayDays : 0,
                    'created_at'       => $orderDate . ' 09:00:00',
                    'notes'            => $isLate ? 'Retard signalé par le fournisseur.' : null,
                ]);
                $created++;

                $lineIds = [];
                foreach ($lines as $index => $line) {
                    $lineIds[] = Database::insert('purchase_order_lines', [
                        'purchase_order_id' => $poId,
                        'line_number'       => $index + 1,
                        'product_id'        => $line['product_id'],
                        'qty_ordered'       => $line['qty_ordered'],
                        'qty_received'      => in_array($status, ['RECEIVED', 'CLOSED', 'PARTIALLY_RECEIVED'], true) ? $line['qty_ordered'] : 0,
                        'unit_price'        => $line['unit_price'],
                        'tax_rate'          => 18.0,
                        'line_total'        => $line['line_total'],
                        'line_status'       => in_array($status, ['RECEIVED', 'CLOSED'], true) ? 'RECEIVED' : 'OPEN',
                    ]);
                }

                // Réception effective pour les commandes soldées
                if (in_array($status, ['RECEIVED', 'CLOSED', 'PARTIALLY_RECEIVED'], true)) {
                    $this->createReceipt($supplier, $mainWarehouse, $poId, $lines, $lineIds, $orderDate, $actual, $expected, $delayDays, $isLate);
                }
            }
        }

        // Quelques demandes d'achat en attente de validation
        $pending = [
            ['origin' => 'LOW_STOCK_ALERT', 'priority' => 'HIGH', 'status' => 'PENDING_APPROVAL'],
            ['origin' => 'AI_RECOMMENDATION', 'priority' => 'URGENT', 'status' => 'PENDING_APPROVAL'],
            ['origin' => 'FORECAST', 'priority' => 'NORMAL', 'status' => 'SUBMITTED'],
            ['origin' => 'MANUAL', 'priority' => 'NORMAL', 'status' => 'APPROVED'],
        ];

        $requester = (int) Database::scalar("SELECT id FROM users WHERE username = 'achats'");
        $approver  = (int) Database::scalar("SELECT id FROM users WHERE username = 'direction'");

        foreach ($pending as $index => $item) {
            $product = $this->products[random_int(0, count($this->products) - 1)];
            $supplier = $suppliers[random_int(0, count($suppliers) - 1)];
            $qty     = (float) $product['reorder_quantity'];
            $total   = round($qty * (float) $product['cost_price'], 2);

            $prId = Database::insert('purchase_requests', [
                'reference'       => sprintf('PR-%s-%06d', date('Y'), $index + 1),
                'requester_id'    => $requester ?: null,
                'warehouse_id'    => $mainWarehouse,
                'supplier_id'     => (int) $supplier['id'],
                'status'          => $item['status'],
                'priority'        => $item['priority'],
                'origin'          => $item['origin'],
                'justification'   => $item['origin'] === 'AI_RECOMMENDATION'
                    ? 'Recommandation du moteur intelligent : risque de rupture détecté sur les 30 prochains jours.'
                    : 'Besoin identifié par le suivi des niveaux de stock.',
                'needed_by_date'  => date('Y-m-d', strtotime('+' . random_int(7, 30) . ' days')),
                'estimated_total' => $total,
                'approved_by'     => $item['status'] === 'APPROVED' ? ($approver ?: null) : null,
                'approved_at'     => $item['status'] === 'APPROVED' ? now() : null,
                'created_at'      => date('Y-m-d H:i:s', strtotime('-' . random_int(1, 9) . ' days')),
            ]);

            Database::insert('purchase_request_lines', [
                'request_id'    => $prId,
                'product_id'    => (int) $product['id'],
                'quantity'      => $qty,
                'unit_price'    => (float) $product['cost_price'],
                'line_total'    => $total,
                'needed_by_date' => date('Y-m-d', strtotime('+' . random_int(7, 30) . ' days')),
                'justification' => 'Stock disponible inférieur au point de commande.',
                'current_stock' => (float) $product['reorder_point'] * 0.4,
                'reorder_point' => (float) $product['reorder_point'],
            ]);

            EventBus::emit('PURCHASE_REQUEST_CREATED', [
                'request_id' => $prId,
                'origin'     => $item['origin'],
            ], 'purchase_requests', $prId);
        }

        return $created;
    }

    private function createReceipt(
        array $supplier,
        int $warehouseId,
        int $poId,
        array $lines,
        array $lineIds,
        string $orderDate,
        string $actualDate,
        string $expectedDate,
        int $delayDays,
        bool $isLate
    ): void {
        $receiver = (int) Database::scalar("SELECT id FROM users WHERE username = 'magasinier'");

        // Qualité corrélée au risque fournisseur
        $qualityRoll = random_int(1, 100);
        $qualityThreshold = match ($supplier['risk_level']) {
            'CRITICAL' => 40, 'HIGH' => 25, 'MEDIUM' => 15, default => 6,
        };

        $decision = match (true) {
            $qualityRoll <= (int) ($qualityThreshold / 3) => 'REJECTED',
            $qualityRoll <= $qualityThreshold             => 'PARTIALLY_REJECTED',
            $qualityRoll <= $qualityThreshold + 12        => 'ACCEPTED_WITH_RESERVE',
            default                                        => 'ACCEPTED',
        };

        $receiptId = Database::insert('goods_receipts', [
            'reference'       => sprintf('GR-%s-%06d', date('Y', strtotime($actualDate)), $poId),
            'purchase_order_id' => $poId,
            'supplier_id'     => (int) $supplier['id'],
            'warehouse_id'    => $warehouseId,
            'status'          => 'COMPLETED',
            'receipt_date'    => $actualDate,
            'received_at'     => $actualDate . ' 10:30:00',
            'delivery_note_ref' => 'BL-' . random_int(100000, 999999),
            'carrier'         => ['Ivoire Cargo', 'Transports Kouassi', 'Abidjan Express', 'SOTRA Logistique', 'Bolloré Logistics CI'][random_int(0, 4)],
            'supplier_expected_date' => $expectedDate,
            'is_late'         => $isLate ? 1 : 0,
            'delay_days'      => $delayDays,
            'total_lines'     => count($lines),
            'quality_decision' => $decision,
            'quality_notes'   => $decision === 'ACCEPTED' ? null : 'Écarts constatés au contrôle réception.',
            'received_by'     => $receiver ?: null,
            'controlled_by'   => $receiver ?: null,
            'controlled_at'   => $actualDate . ' 11:15:00',
            'completed_at'    => $actualDate . ' 14:00:00',
            'created_at'      => $actualDate . ' 10:00:00',
        ]);

        $gapCount = 0;
        $gapQty   = 0.0;

        foreach ($lines as $index => $line) {
            $rejected = 0.0;
            $damaged  = 0.0;

            if ($decision === 'PARTIALLY_REJECTED' && $index === 0) {
                $rejected = round($line['qty_ordered'] * (random_int(5, 20) / 100), 2);
            } elseif ($decision === 'REJECTED' && $index === 0) {
                $rejected = $line['qty_ordered'];
            }
            if (random_int(1, 100) <= 8) {
                $damaged = round($line['qty_ordered'] * (random_int(2, 9) / 100), 2);
            }

            $received = $line['qty_ordered'];
            $accepted = max(0, $received - $rejected - $damaged);
            $gap      = $rejected + $damaged;

            if ($gap > 0) {
                $gapCount += 1;
                $gapQty += $gap;
            }

            $lotId = null;
            $product = Database::selectOne('SELECT requires_lot, shelf_life_days FROM products WHERE id = :id', [':id' => $line['product_id']]);
            if ($product !== null && (int) $product['requires_lot'] === 1) {
                $shelfLife = (int) ($product['shelf_life_days'] ?? 180);
                $lotId = Database::insert('lots', [
                    'product_id'       => (int) $line['product_id'],
                    'lot_number'       => sprintf('LOT-%s-R%05d', substr((string) $line['product_id'], 0, 4), $receiptId * 10 + $index),
                    'supplier_id'      => (int) $supplier['id'],
                    'manufacture_date' => date('Y-m-d', strtotime($actualDate . ' -7 days')),
                    'expiry_date'      => date('Y-m-d', strtotime($actualDate . " +{$shelfLife} days")),
                    'received_date'    => $actualDate,
                    'status'           => 'AVAILABLE',
                ]);
            }

            Database::insert('goods_receipt_lines', [
                'receipt_id'       => $receiptId,
                'purchase_line_id' => $lineIds[$index] ?? null,
                'product_id'       => $line['product_id'],
                'lot_id'           => $lotId,
                'qty_expected'     => $line['qty_ordered'],
                'qty_received'     => $received,
                'qty_accepted'     => $accepted,
                'qty_rejected'     => $rejected,
                'qty_damaged'      => $damaged,
                'gap_qty'          => $gap,
                'gap_type'         => $rejected > 0 ? 'QUALITY' : ($damaged > 0 ? 'DAMAGED' : 'NONE'),
                'unit_cost'        => $line['unit_price'],
                'lot_number'       => $lotId !== null ? 'voir lot' : null,
                'expiry_date'      => null,
                'line_status'      => 'COMPLETED',
            ]);

            if ($accepted > 0) {
                $this->bufferMovement([
                    'movement_type'   => 'RECEIPT',
                    'direction'       => 'IN',
                    'product_id'      => $line['product_id'],
                    'lot_id'          => $lotId,
                    'to_warehouse_id' => $warehouseId,
                    'quantity'        => $accepted,
                    'unit_cost'       => $line['unit_price'],
                    'source_type'     => 'GOODS_RECEIPT',
                    'source_id'       => $receiptId,
                    'source_reference' => sprintf('GR-%s-%06d', date('Y', strtotime($actualDate)), $poId),
                    'performed_at'    => $actualDate . ' 14:00:00',
                    'reason_label'    => 'Réception fournisseur',
                ]);
            }
        }

        Database::update('goods_receipts', [
            'lines_with_gap' => $gapCount,
            'total_gap_qty'  => $gapQty,
        ], 'id = :id', [':id' => $receiptId]);

        if ($gapQty > 0) {
            EventBus::emit('RECEIPT_GAP_DETECTED', [
                'receipt_id' => $receiptId,
                'supplier_id' => (int) $supplier['id'],
                'gap_qty'    => $gapQty,
            ], 'goods_receipts', $receiptId, 'WARNING');
        }
    }

    // ==================================================================
    // VENTES
    // ==================================================================

    private function generateSales(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM sales_orders') > 0) {
            return 0;
        }

        $customers = Database::select('SELECT id, name, city, segment FROM customers WHERE status = :s', [':s' => 'ACTIVE']);
        if ($customers === [] || $this->warehouses === []) {
            return 0;
        }

        $seller = (int) Database::scalar("SELECT id FROM users WHERE username = 'commercial'");
        $created = 0;

        // Tendance annuelle + saisonnalité mensuelle + effet semaine
        for ($dayOffset = self::HISTORY_DAYS; $dayOffset >= 0; $dayOffset--) {
            $date = date('Y-m-d', strtotime("-{$dayOffset} days"));
            $ts   = strtotime($date);

            $trend       = 1 + ((self::HISTORY_DAYS - $dayOffset) / self::HISTORY_DAYS) * 0.35; // croissance +35 %
            $monthFactor = [1.0, 0.95, 1.05, 1.10, 1.15, 0.90, 0.70, 0.60, 1.15, 1.25, 1.40, 1.20][(int) date('n', $ts) - 1];
            $weekday     = (int) date('N', $ts);
            $weekFactor  = $weekday >= 6 ? 0.25 : ($weekday === 1 ? 1.15 : 1.0);

            $orderCount = (int) round(random_int(1, 4) * $trend * $monthFactor * $weekFactor);
            $orderCount = max(0, min($orderCount, 7));

            for ($o = 0; $o < $orderCount; $o++) {
                $customer = $customers[random_int(0, count($customers) - 1)];
                $warehouse = $this->warehouses[random_int(0, count($this->warehouses) - 1)];

                $lineCount = random_int(1, 4);
                $subtotal  = 0.0;
                $margin    = 0.0;
                $lines     = [];
                $backorder = false;

                for ($l = 0; $l < $lineCount; $l++) {
                    $product = $this->products[random_int(0, count($this->products) - 1)];

                    // Volume tiré du point de commande afin de rester cohérent
                    // avec la politique de stock définie sur la fiche produit
                    $baseQty = (float) $product['reorder_point'];
                    $qty     = max(1, (int) round($baseQty * (random_int(5, 45) / 100)));

                    $unitPrice = (float) $product['selling_price'];
                    $discount  = random_int(0, 100) < 30 ? random_int(2, 12) : 0;
                    $lineTotal = round($qty * $unitPrice * (1 - $discount / 100), 2);
                    $unitCost  = (float) $product['cost_price'];

                    $subtotal += $lineTotal;
                    $margin   += $lineTotal - ($qty * $unitCost);

                    $qtyBackorder = 0;
                    if (random_int(1, 100) <= 12) {
                        $qtyBackorder = max(1, (int) round($qty * 0.3));
                        $backorder = true;
                    }

                    $lines[] = [
                        'product_id'    => (int) $product['id'],
                        'qty_ordered'   => $qty,
                        'qty_backordered' => $qtyBackorder,
                        'qty_shipped'   => $qty - $qtyBackorder,
                        'unit_price'    => $unitPrice,
                        'unit_cost'     => $unitCost,
                        'discount_pct'  => $discount,
                        'tax_rate'      => (float) $product['tax_rate'],
                        'line_total'    => $lineTotal,
                        'margin_amount' => round($lineTotal - ($qty * $unitCost), 2),
                    ];
                }

                $tax      = round($subtotal * 0.18, 2);
                $shipping = random_int(0, 100) < 45 ? random_int(1500, 15000) : 0;
                $total    = round($subtotal + $tax + $shipping, 2);

                // État cohérent avec l'ancienneté de la commande
                $status = match (true) {
                    $dayOffset === 0 => 'CONFIRMED',
                    $dayOffset <= 2  => random_int(0, 1) === 0 ? 'PICKING' : 'RESERVED',
                    $dayOffset <= 5  => 'SHIPPED',
                    default          => random_int(1, 100) <= 94 ? 'DELIVERED' : 'CANCELLED',
                };

                $soId = Database::insert('sales_orders', [
                    'reference'      => sprintf('SO-%s-%06d', date('Y', $ts), $created + 1),
                    'customer_id'    => (int) $customer['id'],
                    'warehouse_id'   => (int) $warehouse['id'],
                    'status'         => $status,
                    'channel'        => ['DIRECT', 'WEB', 'PHONE', 'B2B', 'EDI'][random_int(0, 4)],
                    'priority'       => random_int(1, 100) <= 10 ? 'HIGH' : 'NORMAL',
                    'order_date'     => $date . ' ' . sprintf('%02d:%02d:00', random_int(8, 18), random_int(0, 59)),
                    'requested_date' => date('Y-m-d', $ts + 86400 * random_int(2, 12)),
                    'promised_date'  => date('Y-m-d', $ts + 86400 * random_int(2, 10)),
                    'shipped_at'     => in_array($status, ['SHIPPED', 'DELIVERED'], true) ? date('Y-m-d H:i:s', $ts + 86400 * random_int(1, 3)) : null,
                    'delivered_at'   => $status === 'DELIVERED' ? date('Y-m-d H:i:s', $ts + 86400 * random_int(2, 6)) : null,
                    'currency'       => 'XOF',
                    'subtotal'       => $subtotal,
                    'tax_amount'     => $tax,
                    'shipping_amount' => $shipping,
                    'discount_amount' => 0,
                    'total_amount'   => $total,
                    'margin_amount'  => round($margin, 2),
                    'stock_checked'  => 1,
                    'fully_reserved' => !$backorder ? 1 : 0,
                    'has_backorder'  => $backorder ? 1 : 0,
                    'shipping_city'  => $customer['city'] ?? null,
                    'carrier'        => ['Ivoire Cargo', 'Transports Kouassi', 'Abidjan Express', 'SOTRA Logistique', 'Bolloré Logistics CI'][random_int(0, 4)],
                    'tracking_number' => in_array($status, ['SHIPPED', 'DELIVERED'], true) ? 'TRK' . random_int(100000000, 999999999) : null,
                    'created_by'     => $seller ?: null,
                    'created_at'     => $date . ' 09:00:00',
                ]);
                $created++;

                foreach ($lines as $index => $line) {
                    $lineStatus = match (true) {
                        $line['qty_backordered'] > 0 => 'BACKORDER',
                        in_array($status, ['SHIPPED', 'DELIVERED'], true) => 'SHIPPED',
                        $status === 'PICKING' => 'PICKED',
                        $status === 'RESERVED' => 'RESERVED',
                        default => 'OPEN',
                    };

                    $soLineId = Database::insert('sales_order_lines', [
                        'sales_order_id'  => $soId,
                        'line_number'     => $index + 1,
                        'product_id'      => $line['product_id'],
                        'qty_ordered'     => $line['qty_ordered'],
                        'qty_reserved'    => $line['qty_ordered'] - $line['qty_backordered'],
                        'qty_backordered' => $line['qty_backordered'],
                        'qty_picked'      => in_array($status, ['PICKING', 'SHIPPED', 'DELIVERED'], true) ? $line['qty_shipped'] : 0,
                        'qty_shipped'     => in_array($status, ['SHIPPED', 'DELIVERED'], true) ? $line['qty_shipped'] : 0,
                        'unit_price'      => $line['unit_price'],
                        'unit_cost'       => $line['unit_cost'],
                        'discount_pct'    => $line['discount_pct'],
                        'tax_rate'        => $line['tax_rate'],
                        'line_total'      => $line['line_total'],
                        'margin_amount'   => $line['margin_amount'],
                        'line_status'     => $lineStatus,
                    ]);

                    if ($line['qty_backordered'] > 0) {
                        Database::insert('backorders', [
                            'sales_order_id'  => $soId,
                            'sales_line_id'   => $soLineId,
                            'product_id'      => $line['product_id'],
                            'qty_backordered' => $line['qty_backordered'],
                            'qty_fulfilled'   => 0,
                            'expected_date'   => date('Y-m-d', strtotime($date . ' +' . random_int(7, 45) . ' days')),
                            'status'          => 'OPEN',
                            'priority'        => $status === 'DELIVERED' ? 'NORMAL' : 'HIGH',
                        ]);
                    }

                    // Sortie de stock effective
                    if (in_array($status, ['SHIPPED', 'DELIVERED'], true) && $line['qty_shipped'] > 0) {
                        $this->bufferMovement([
                            'movement_type'    => 'SHIPMENT',
                            'direction'        => 'OUT',
                            'product_id'       => $line['product_id'],
                            'from_warehouse_id' => (int) $warehouse['id'],
                            'quantity'         => $line['qty_shipped'],
                            'unit_cost'        => $line['unit_cost'],
                            'source_type'      => 'SALES_ORDER',
                            'source_id'        => $soId,
                            'source_reference' => sprintf('SO-%s-%06d', date('Y', $ts), $created),
                            'performed_at'     => date('Y-m-d H:i:s', $ts + 86400 * random_int(1, 3)),
                            'reason_label'     => 'Expédition client',
                        ]);
                    }
                }

                // Livraison associée
                if (in_array($status, ['SHIPPED', 'DELIVERED'], true)) {
                    $deliveryId = Database::insert('deliveries', [
                        'reference'      => sprintf('DL-%s-%06d', date('Y', $ts), $created),
                        'sales_order_id' => $soId,
                        'warehouse_id'   => (int) $warehouse['id'],
                        'customer_id'    => (int) $customer['id'],
                        'status'         => $status === 'DELIVERED' ? 'DELIVERED' : 'SHIPPED',
                        'delivery_type'  => ['STANDARD', 'EXPRESS', 'PALLET'][random_int(0, 2)],
                        'carrier'        => ['Ivoire Cargo', 'Transports Kouassi', 'Abidjan Express', 'SOTRA Logistique'][random_int(0, 3)],
                        'tracking_number' => 'TRK' . random_int(100000000, 999999999),
                        'shipped_at'     => date('Y-m-d H:i:s', $ts + 86400 * random_int(1, 3)),
                        'delivered_at'   => $status === 'DELIVERED' ? date('Y-m-d H:i:s', $ts + 86400 * random_int(2, 6)) : null,
                        'total_lines'    => count($lines),
                        'total_qty'      => array_sum(array_column($lines, 'qty_shipped')),
                        'created_at'     => $date . ' 12:00:00',
                    ]);

                    foreach ($lines as $line) {
                        if ($line['qty_shipped'] <= 0) {
                            continue;
                        }
                        Database::insert('delivery_lines', [
                            'delivery_id' => $deliveryId,
                            'product_id'  => $line['product_id'],
                            'qty_shipped' => $line['qty_shipped'],
                        ]);
                    }
                }
            }
        }

        return $created;
    }

    // ==================================================================
    // RETOURS
    // ==================================================================

    private function generateReturns(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM customer_returns') > 0) {
            return 0;
        }

        $orders = Database::select(
            "SELECT so.id, so.reference, so.customer_id, so.warehouse_id, so.created_at
             FROM sales_orders so
             WHERE so.status = 'DELIVERED'
             ORDER BY so.created_at DESC LIMIT 400"
        );
        if ($orders === []) {
            return 0;
        }

        $reasons = ['DEFECTIVE', 'WRONG_ITEM', 'DAMAGED_IN_TRANSIT', 'NOT_AS_DESCRIBED', 'LATE_DELIVERY', 'QUALITY_ISSUE', 'OVERSTOCK', 'CUSTOMER_ERROR'];
        $inspector = (int) Database::scalar("SELECT id FROM users WHERE username = 'stock'");

        $created = 0;
        foreach ($orders as $order) {
            if (random_int(1, 100) > 14) {
                continue; // ~14 % des commandes donnent lieu à un retour
            }

            $lines = Database::select(
                'SELECT sol.id, sol.product_id, sol.qty_shipped, sol.unit_price
                 FROM sales_order_lines sol
                 WHERE sol.sales_order_id = :id AND sol.qty_shipped > 0 LIMIT 3',
                [':id' => $order['id']]
            );
            if ($lines === []) {
                continue;
            }

            $reason      = $reasons[random_int(0, count($reasons) - 1)];
            $requestedAt = date('Y-m-d H:i:s', strtotime((string) $order['created_at'] . ' +' . random_int(3, 30) . ' days'));
            $receivedAt  = date('Y-m-d H:i:s', strtotime($requestedAt . ' +' . random_int(2, 12) . ' days'));

            $status = match (true) {
                random_int(1, 100) <= 70 => 'PROCESSED',
                random_int(1, 100) <= 60 => 'RECEIVED',
                default                  => 'APPROVED',
            };

            $resolution = match ($reason) {
                'DEFECTIVE', 'QUALITY_ISSUE' => random_int(0, 1) === 0 ? 'QUALITY_CONTROL' : 'SCRAP',
                'WRONG_ITEM', 'NOT_AS_DESCRIBED' => 'RESTOCK',
                'DAMAGED_IN_TRANSIT' => random_int(0, 1) === 0 ? 'SCRAP' : 'REPLACEMENT',
                'LATE_DELIVERY', 'OVERSTOCK' => 'RESTOCK',
                default => 'BLOCKED',
            };

            $totalQty   = 0.0;
            $totalValue = 0.0;
            $lineData   = [];

            foreach ($lines as $line) {
                $qty = max(1, (int) round((float) $line['qty_shipped'] * (random_int(20, 100) / 100)));
                $totalQty += $qty;
                $totalValue += $qty * (float) $line['unit_price'];

                $conditionState = match ($reason) {
                    'DEFECTIVE', 'QUALITY_ISSUE' => random_int(0, 1) === 0 ? 'DEFECTIVE' : 'DAMAGED',
                    'DAMAGED_IN_TRANSIT' => 'DAMAGED',
                    'WRONG_ITEM' => 'NEW',
                    'OVERSTOCK' => random_int(0, 1) === 0 ? 'NEW' : 'OPENED',
                    default => 'OPENED',
                };

                $lineData[] = [
                    'product_id' => (int) $line['product_id'],
                    'qty'        => $qty,
                    'unit_price' => (float) $line['unit_price'],
                    'condition'  => $conditionState,
                    'resolution' => $resolution,
                    'line_total' => round($qty * (float) $line['unit_price'], 2),
                ];
            }

            $returnId = Database::insert('customer_returns', [
                'reference'      => sprintf('RT-%s-%06d', date('Y', strtotime($requestedAt)), $created + 1),
                'customer_id'    => (int) $order['customer_id'],
                'sales_order_id' => (int) $order['id'],
                'warehouse_id'   => (int) $order['warehouse_id'],
                'status'         => $status,
                'return_reason'  => $reason,
                'reason_detail'  => 'Retour déclaré par le client — motif : ' . strtolower(str_replace('_', ' ', $reason)) . '.',
                'requested_at'   => $requestedAt,
                'received_at'    => in_array($status, ['RECEIVED', 'PROCESSED'], true) ? $receivedAt : null,
                'inspected_by'   => in_array($status, ['INSPECTED', 'PROCESSED'], true) ? ($inspector ?: null) : null,
                'inspected_at'   => in_array($status, ['INSPECTED', 'PROCESSED'], true) ? $receivedAt : null,
                'processed_at'   => $status === 'PROCESSED' ? date('Y-m-d H:i:s', strtotime($receivedAt . ' +2 days')) : null,
                'resolution'     => $status === 'PROCESSED' ? $resolution : 'PENDING',
                'total_qty'      => $totalQty,
                'total_value'    => round($totalValue, 2),
                'restock_fee'    => $resolution === 'RESTOCK' ? round($totalValue * 0.05, 2) : 0,
                'created_at'     => $requestedAt,
            ]);
            $created++;

            foreach ($lineData as $data) {
                Database::insert('customer_return_lines', [
                    'return_id'       => $returnId,
                    'product_id'      => $data['product_id'],
                    'qty_requested'   => $data['qty'],
                    'qty_received'    => in_array($status, ['RECEIVED', 'INSPECTED', 'PROCESSED'], true) ? $data['qty'] : 0,
                    'qty_accepted'    => $status === 'PROCESSED' ? $data['qty'] : 0,
                    'qty_rejected'    => 0,
                    'unit_price'      => $data['unit_price'],
                    'line_total'      => $data['line_total'],
                    'condition_state' => $data['condition'],
                    'resolution'      => $data['resolution'],
                ]);

                // Remise en stock effective
                if ($status === 'PROCESSED' && $data['resolution'] === 'RESTOCK') {
                    $this->bufferMovement([
                        'movement_type'  => 'RETURN_IN',
                        'direction'      => 'IN',
                        'product_id'     => $data['product_id'],
                        'to_warehouse_id' => (int) $order['warehouse_id'],
                        'quantity'       => $data['qty'],
                        'unit_cost'      => $data['unit_price'] * 0.7,
                        'source_type'    => 'RETURN',
                        'source_id'      => $returnId,
                        'source_reference' => sprintf('RT-%s-%06d', date('Y', strtotime($requestedAt)), $created),
                        'performed_at'   => date('Y-m-d H:i:s', strtotime($receivedAt . ' +2 days')),
                        'reason_label'   => 'Retour client — remise en stock',
                    ]);
                }
            }
        }

        return $created;
    }

    // ==================================================================
    // INVENTAIRES & AJUSTEMENTS
    // ==================================================================

    private function generateInventoryAdjustments(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM inventories') > 0) {
            return 0;
        }

        $count = 0;
        $stockManager = (int) Database::scalar("SELECT id FROM users WHERE username = 'stock'");

        foreach ($this->warehouses as $warehouse) {
            for ($i = 0; $i < 2; $i++) {
                $planned = date('Y-m-d', strtotime('-' . random_int(15, 300) . ' days'));
                $lines   = Database::select(
                    'SELECT si.id, si.product_id, si.location_id, si.qty_on_hand, si.unit_cost
                     FROM stock_items si
                     WHERE si.warehouse_id = :w
                     ORDER BY RAND() LIMIT 40',
                    [':w' => $warehouse['id']]
                );
                if ($lines === []) {
                    continue;
                }

                $inventoryId = Database::insert('inventories', [
                    'reference'    => sprintf('INV-%s-%06d', date('Y', strtotime($planned)), $count + 1),
                    'warehouse_id' => (int) $warehouse['id'],
                    'inventory_type' => $i === 0 ? 'CYCLE' : 'SPOT',
                    'status'       => 'VALIDATED',
                    'planned_date' => $planned,
                    'started_at'   => $planned . ' 08:00:00',
                    'completed_at' => $planned . ' 16:00:00',
                    'validated_by' => $stockManager ?: null,
                    'validated_at' => $planned . ' 17:00:00',
                    'total_lines'  => count($lines),
                    'counted_lines' => count($lines),
                    'created_by'   => $stockManager ?: null,
                    'notes'        => 'Inventaire ' . ($i === 0 ? 'tournant' : 'ponctuel') . ' — échantillon aléatoire.',
                ]);
                $count++;

                $withGap = 0;
                $gapValue = 0.0;

                foreach ($lines as $line) {
                    $expected = (float) $line['qty_on_hand'];
                    $hasGap   = random_int(1, 100) <= 12;
                    $variance = $hasGap
                        ? round($expected * (random_int(-9, 9) / 100), 2)
                        : 0.0;
                    $counted  = round($expected + $variance, 2);
                    $varValue = round($variance * (float) $line['unit_cost'], 2);

                    if ($hasGap) {
                        $withGap++;
                        $gapValue += abs($varValue);
                    }

                    Database::insert('inventory_lines', [
                        'inventory_id'  => $inventoryId,
                        'product_id'    => (int) $line['product_id'],
                        'location_id'   => (int) $line['location_id'],
                        'qty_expected'  => $expected,
                        'qty_counted'   => $counted,
                        'variance'      => $variance,
                        'variance_value' => $varValue,
                        'variance_pct'  => $expected > 0 ? round(abs($variance) / $expected * 100, 2) : 0,
                        'status'        => 'VALIDATED',
                        'counted_by'    => $stockManager ?: null,
                        'counted_at'    => $planned . ' 11:00:00',
                        'notes'         => $hasGap ? 'Écart constaté au comptage.' : null,
                    ]);

                    if ($hasGap && abs($variance) > 0) {
                        $this->bufferMovement([
                            'movement_type' => $variance > 0 ? 'INVENTORY_GAIN' : 'INVENTORY_LOSS',
                            'direction'     => $variance > 0 ? 'IN' : 'OUT',
                            'product_id'    => (int) $line['product_id'],
                            'from_warehouse_id' => $variance < 0 ? (int) $warehouse['id'] : null,
                            'to_warehouse_id'   => $variance > 0 ? (int) $warehouse['id'] : null,
                            'quantity'      => abs($variance),
                            'unit_cost'     => (float) $line['unit_cost'],
                            'source_type'   => 'INVENTORY',
                            'source_id'     => $inventoryId,
                            'source_reference' => sprintf('INV-%s-%06d', date('Y', strtotime($planned)), $count),
                            'performed_at'  => $planned . ' 17:00:00',
                            'reason_label'  => $variance > 0 ? 'Écart d\'inventaire (gain)' : 'Écart d\'inventaire (perte)',
                        ]);
                    }
                }

                Database::update('inventories', [
                    'lines_with_gap' => $withGap,
                    'total_gap_value' => round($gapValue, 2),
                    'accuracy_rate'  => count($lines) > 0 ? round((1 - $withGap / count($lines)) * 100, 2) : 100,
                ], 'id = :id', [':id' => $inventoryId]);
            }
        }

        return $count;
    }

    // ==================================================================
    // MOUVEMENTS (écriture différée par lots)
    // ==================================================================

    private function bufferMovement(array $data): void
    {
        $reference = sprintf(
            'MV-%05d-%s',
            ++$this->movementCount,
            strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))
        );

        $quantity = round((float) $data['quantity'], 4);
        $unitCost = (float) ($data['unit_cost'] ?? 0);

        $row = [
            'reference'        => $reference,
            'movement_type'    => $data['movement_type'],
            'direction'        => $data['direction'],
            'product_id'       => (int) $data['product_id'],
            'variant_id'       => $data['variant_id'] ?? null,
            'lot_id'           => $data['lot_id'] ?? null,
            'serial_id'        => null,
            'from_location_id' => $data['from_location_id'] ?? null,
            'to_location_id'   => $data['to_location_id'] ?? null,
            'from_warehouse_id' => $data['from_warehouse_id'] ?? null,
            'to_warehouse_id'  => $data['to_warehouse_id'] ?? null,
            'quantity'         => $quantity,
            'quantity_before'  => null,
            'quantity_after'   => null,
            'unit_cost'        => round($unitCost, 4),
            'total_cost'       => round($quantity * $unitCost, 4),
            'source_type'      => $data['source_type'] ?? 'SYSTEM',
            'source_id'        => $data['source_id'] ?? null,
            'source_reference' => $data['source_reference'] ?? null,
            'reason_code'      => $data['reason_code'] ?? null,
            'reason_label'     => $data['reason_label'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'user_id'          => null,
            'username'         => 'système',
            'performed_at'     => $data['performed_at'] ?? now(),
            'created_at'       => $data['performed_at'] ?? now(),
        ];

        $this->movementBuffer[] = $row;
    }

    private function flushMovements(): int
    {
        if ($this->movementBuffer === []) {
            return 0;
        }

        usort($this->movementBuffer, static fn (array $a, array $b): int => strcmp((string) $a['performed_at'], (string) $b['performed_at']));

        foreach (array_chunk($this->movementBuffer, 400) as $chunk) {
            $this->batchInsert('stock_movements', $chunk);
        }

        $count = count($this->movementBuffer);
        $this->movementBuffer = [];

        return $count;
    }

    // ==================================================================
    // ALERTES, PRÉVISIONS, ANOMALIES, SCORES
    // ==================================================================

    private function raiseAlerts(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM alerts') > 0) {
            return 0;
        }

        $results = AlertEngine::scanAll();
        return array_sum($results);
    }

    /**
     * Prévisions de demande par lissage exponentiel de Holt-Winters simplifié.
     * Les modèles spécialisés prendront le relais lorsque l'historique sera
     * suffisant (Python scikit-learn / XGBoost, phase ultérieure).
     */
    private function generateForecasts(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM demand_forecasts') > 0) {
            return 0;
        }

        $history = Database::select(
            "SELECT sm.product_id,
                    DATE(sm.performed_at) AS jour,
                    SUM(sm.quantity) AS qty
             FROM stock_movements sm
             WHERE sm.movement_type = 'SHIPMENT'
               AND sm.performed_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)
             GROUP BY sm.product_id, DATE(sm.performed_at)
             ORDER BY sm.product_id, jour"
        );

        if ($history === []) {
            return 0;
        }

        // Regroupement par produit en séries hebdomadaires
        $series = [];
        foreach ($history as $row) {
            $series[(int) $row['product_id']][] = [
                'date' => (string) $row['jour'],
                'qty'  => (float) $row['qty'],
            ];
        }

        $rows = [];
        foreach ($series as $productId => $points) {
            $values = array_column($points, 'qty');
            $n = count($values);

            if ($n < 14) {
                continue;
            }

            // Moyenne mobile sur 28 jours comme base
            $recent     = array_slice($values, -28);
            $baseline   = array_sum($recent) / max(1, count($recent));

            // Tendance : pente sur les 90 derniers points
            $trendWindow = array_slice($values, -90);
            $trend = 1.0;
            if (count($trendWindow) >= 30) {
                $first = array_sum(array_slice($trendWindow, 0, (int) (count($trendWindow) / 2))) / max(1, (int) (count($trendWindow) / 2));
                $last  = array_sum(array_slice($trendWindow, (int) (count($trendWindow) / 2))) / max(1, count($trendWindow) - (int) (count($trendWindow) / 2));
                $trend = $first > 0 ? max(0.6, min(1.8, $last / $first)) : 1.0;
            }

            // Coefficient de variation -> classification XYZ
            $mean = array_sum($values) / $n;
            $variance = 0.0;
            foreach ($values as $value) {
                $variance += ($value - $mean) ** 2;
            }
            $stdDev = sqrt($variance / $n);
            $cv     = $mean > 0 ? $stdDev / $mean : 0;

            // Prévisions hebdomadaires sur 8 semaines
            for ($week = 1; $week <= 8; $week++) {
                $forecastDate = date('Y-m-d', strtotime("+{$week} weeks"));
                $seasonal     = 1 + 0.12 * sin(($week / 8) * M_PI * 2);
                $forecastQty  = round($baseline * 7 * $trend * $seasonal, 2);

                $confidence = max(35, min(96, 92 - ($cv * 60)));

                $rows[] = [
                    'product_id'        => $productId,
                    'warehouse_id'      => null,
                    'forecast_date'     => $forecastDate,
                    'horizon_days'      => 7,
                    'period_granularity' => 'WEEK',
                    'forecast_qty'      => $forecastQty,
                    'lower_bound'       => round($forecastQty * 0.78, 2),
                    'upper_bound'       => round($forecastQty * 1.26, 2),
                    'confidence'        => round($confidence, 2),
                    'baseline_qty'      => round($baseline * 7, 2),
                    'trend_factor'      => round($trend, 4),
                    'seasonality_factor' => round($seasonal, 4),
                    'promo_factor'      => 1.0,
                    'method'            => $cv < 0.25 ? 'EXPONENTIAL_SMOOTHING' : 'MOVING_AVERAGE',
                    'model_version'     => '1.0-seed',
                    'generated_by'      => 'SYSTEM',
                ];
            }
        }

        foreach (array_chunk($rows, 400) as $chunk) {
            $this->batchInsert('demand_forecasts', $chunk);
        }

        return count($rows);
    }

    private function generateAnomalies(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM anomaly_detections') > 0) {
            return 0;
        }

        $types = [
            'SALES_SPIKE'            => ['Pic de ventes anormal', 'MEDIUM'],
            'SALES_DROP'             => ['Chute de ventes anormale', 'MEDIUM'],
            'INVENTORY_VARIANCE'     => ['Écart d\'inventaire significatif', 'HIGH'],
            'SUPPLIER_DELAY_PATTERN' => ['Dérive des délais fournisseur', 'HIGH'],
            'EXCESS_ADJUSTMENTS'     => ['Volume inhabituel d\'ajustements', 'MEDIUM'],
            'RETURN_SPIKE'           => ['Hausse anormale des retours', 'HIGH'],
            'DEAD_STOCK'             => ['Stock dormant détecté', 'LOW'],
            'COST_DEVIATION'         => ['Écart de coût d\'achat', 'MEDIUM'],
        ];

        $rows = [];
        $count = 0;

        foreach ($this->products as $product) {
            if (random_int(1, 100) > 22) {
                continue;
            }

            $type = array_rand($types);
            [$title, $severity] = $types[$type];

            $detectedAt  = date('Y-m-d H:i:s', strtotime('-' . random_int(1, 90) . ' days'));
            $expected    = round((float) $product['reorder_point'] * (random_int(50, 200) / 100), 2);
            $detected    = round($expected * (1 + (random_int(-70, 180) / 100)), 2);
            $deviation   = $expected > 0 ? round(abs($detected - $expected) / $expected * 100, 2) : 0;

            $status = ['NEW', 'INVESTIGATING', 'CONFIRMED', 'FALSE_POSITIVE', 'RESOLVED'][random_int(0, 4)];

            $rows[] = [
                'reference'      => sprintf('AN-%s-%05d', date('Y', strtotime($detectedAt)), ++$count),
                'anomaly_type'   => $type,
                'title'          => $title . ' — ' . $product['sku'],
                'description'    => sprintf(
                    'Valeur observée %s contre %s attendue pour « %s ». Écart de %s %% détecté par analyse statistique sur fenêtre glissante.',
                    number_format($detected, 2, '.', ''),
                    number_format($expected, 2, '.', ''),
                    $product['name'],
                    number_format($deviation, 1, '.', '')
                ),
                'product_id'     => (int) $product['id'],
                'warehouse_id'   => (int) $this->warehouses[array_rand($this->warehouses)]['id'],
                'detected_value' => $detected,
                'expected_value' => $expected,
                'deviation_pct'  => $deviation,
                'z_score'        => round(random_int(-450, 450) / 100, 4),
                'detection_window_start' => date('Y-m-d H:i:s', strtotime($detectedAt . ' -30 days')),
                'detection_window_end'   => $detectedAt,
                'method'         => ['ZSCORE', 'IQR', 'STATISTICAL', 'RULE'][random_int(0, 3)],
                'severity'       => $severity,
                'confidence'     => round(random_int(60, 95) + random_int(0, 99) / 100, 2),
                'status'         => $status,
                'investigation_notes' => $status === 'FALSE_POSITIVE' ? 'Variation saisonnière normale — seuil à recalibrer.' : null,
                'detected_at'    => $detectedAt,
                'created_at'     => $detectedAt,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            $this->batchInsert('anomaly_detections', $chunk);
        }

        return count($rows);
    }

    /**
     * Scoring fournisseur : respect des délais, qualité, quantité, fiabilité.
     */
    private function computeSupplierScores(): int
    {
        // Idempotence : comme les autres étapes, le scoring ne se rejoue pas
        // sur une base déjà peuplée, sinon la contrainte d'unicité de période
        // ferait échouer une réinstallation sans --reset.
        if ((int) Database::scalar('SELECT COUNT(*) FROM supplier_scorecards') > 0) {
            return 0;
        }

        $suppliers = Database::select('SELECT id, code, name, default_lead_time FROM suppliers WHERE status = :s', [':s' => 'ACTIVE']);
        $updated = 0;

        foreach ($suppliers as $supplier) {
            $stats = Database::selectOne(
                'SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN is_late = 1 THEN 1 ELSE 0 END) AS retards,
                    AVG(CASE WHEN is_late = 1 THEN delay_days END) AS retard_moyen
                 FROM purchase_orders
                 WHERE supplier_id = :id AND order_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)',
                [':id' => $supplier['id']]
            );

            $receipts = Database::selectOne(
                'SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN quality_decision IN ("REJECTED","PARTIALLY_REJECTED") THEN 1 ELSE 0 END) AS incidents,
                    SUM(qty_ordered_total) AS commande,
                    SUM(qty_received_total) AS livre
                 FROM (
                    SELECT gr.id, gr.quality_decision,
                           COALESCE(SUM(pol.qty_ordered),0) AS qty_ordered_total,
                           COALESCE(SUM(pol.qty_received),0) AS qty_received_total
                    FROM goods_receipts gr
                    LEFT JOIN purchase_order_lines pol ON pol.purchase_order_id = gr.purchase_order_id
                    WHERE gr.supplier_id = :id
                    GROUP BY gr.id, gr.quality_decision
                 ) t',
                [':id' => $supplier['id']]
            );

            $total   = (int) ($stats['total'] ?? 0);
            $retards = (int) ($stats['retards'] ?? 0);

            // Score de ponctualité
            $onTimeRate     = $total > 0 ? (($total - $retards) / $total) * 100 : 100;
            $scoreTimeliness = round(max(0, min(100, $onTimeRate)), 2);

            // Score qualité
            $receiptTotal  = (int) ($receipts['total'] ?? 0);
            $incidents     = (int) ($receipts['incidents'] ?? 0);
            $scoreQuality  = $receiptTotal > 0
                ? round(max(0, 100 - ($incidents / $receiptTotal) * 100), 2)
                : 100.0;

            // Score quantité (taux de service)
            $ordered  = (float) ($receipts['commande'] ?? 0);
            $delivered = (float) ($receipts['livre'] ?? 0);
            $scoreQuantity = $ordered > 0 ? round(max(0, min(100, ($delivered / $ordered) * 100)), 2) : 100.0;

            // Score fiabilité : régularité des délais
            $retardMoyen = (float) ($stats['retard_moyen'] ?? 0);
            $scoreReliability = round(max(0, min(100, 100 - ($retardMoyen * 3.5) - (($retards / max(1, $total)) * 25))), 2);

            // Score global pondéré
            $scoreGlobal = round(
                $scoreTimeliness * 0.4 + $scoreQuality * 0.25 + $scoreQuantity * 0.15 + $scoreReliability * 0.2,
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
            ], 'id = :id', [':id' => $supplier['id']]);

            Database::insert('supplier_scorecards', [
                'supplier_id'     => (int) $supplier['id'],
                'period_start'    => date('Y-m-d', strtotime('-365 days')),
                'period_end'      => date('Y-m-d'),
                'orders_total'    => $total,
                'orders_late'     => $retards,
                'orders_on_time'  => max(0, $total - $retards),
                'avg_delay_days'  => round($retardMoyen, 2),
                'qty_ordered'     => $ordered,
                'qty_delivered'   => $delivered,
                'incidents_count' => $incidents,
                'on_time_rate'    => round($onTimeRate, 2),
                'quality_rate'    => $scoreQuality,
                'fill_rate'       => $scoreQuantity,
                'score_timeliness' => $scoreTimeliness,
                'score_quality'   => $scoreQuality,
                'score_quantity'  => $scoreQuantity,
                'score_reliability' => $scoreReliability,
                'score_global'    => $scoreGlobal,
                'computed_by'     => 'SYSTEM',
            ]);

            $updated++;
        }

        return $updated;
    }

    // ==================================================================
    // UTILITAIRE D'INSERTION EN MASSE
    // ==================================================================

    /**
     * Insertion multi-lignes : indispensable pour charger l'historique
     * sans exécuter des dizaines de milliers d'INSERT unitaires.
     */
    private function batchInsert(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $table   = Database::assertIdentifier($table);
        $columns = array_keys($rows[0]);
        foreach ($columns as $column) {
            Database::assertIdentifier($column);
        }

        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $values = [];
        $params = [];

        foreach ($rows as $row) {
            $values[] = $placeholders;
            foreach ($columns as $column) {
                $params[] = $row[$column] ?? null;
            }
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            $table,
            implode(', ', $columns),
            implode(', ', $values)
        );

        Database::run($sql, $params);
    }

}
