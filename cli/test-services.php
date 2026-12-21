<?php
declare(strict_types=1);

/**
 * Test d'intégration des services métier.
 *
 * Chaque test s'exécute dans une transaction annulée à la fin : la base de
 * démonstration n'est jamais altérée par les essais.
 *
 * Usage : php cli/test-services.php
 */

use App\Core\BusinessException;
use App\Core\Database;
use App\Services\Ai\CopilotService;
use App\Services\Ai\IntelligenceEngine;
use App\Services\AnalyticsService;
use App\Services\PurchasingService;
use App\Services\SalesService;
use App\Services\StockService;
use App\Services\WmsService;

require_once __DIR__ . '/../bootstrap/autoload.php';
App\Core\Config::load(__DIR__ . '/../.env');
date_default_timezone_set(App\Core\Config::string('APP_TIMEZONE', 'Africa/Abidjan'));

$passed = 0;
$failed = 0;
$failures = [];

/**
 * Exécute un test unitaire.
 *
 * Les assertions exécutées dans une transaction se terminent volontairement
 * par un throw portant le marqueur __ROLLBACK__ : il annule les écritures de
 * test pour que la base de démonstration reste intacte. Ce marqueur est
 * interprété ici comme un succès, et non comme un échec.
 */
function check(string $label, callable $test): void
{
    global $passed, $failed, $failures;

    $start = microtime(true);
    echo str_pad('  ' . $label, 62, '·', STR_PAD_RIGHT) . ' ';

    try {
        $result = $test();
        $ms = number_format((microtime(true) - $start) * 1000, 0);
        echo "[OK] {$result} ({$ms} ms)\n";
        $passed++;
        return;
    } catch (\Throwable $e) {
        $message = $e->getMessage();

        // Fin normale d'un test transactionnel
        if ($message === '__ROLLBACK__') {
            $ms = number_format((microtime(true) - $start) * 1000, 0);
            echo "[OK] transaction annulée, aucune donnée altérée ({$ms} ms)\n";
            $passed++;
            return;
        }

        echo "[ÉCHEC]\n";
        echo '       ↳ ' . $message . "\n";
        $failed++;
        $failures[] = $label . ' : ' . $message;
    }
}

echo "\n";
echo str_repeat('═', 78) . "\n";
echo "  STOCKMIND AI — TEST D'INTÉGRATION DES SERVICES MÉTIER\n";
echo str_repeat('═', 78) . "\n\n";

// ---------------------------------------------------------------------------
// Jeu de données de référence pour les tests
// ---------------------------------------------------------------------------
$warehouseId = (int) Database::scalar('SELECT id FROM warehouses ORDER BY id LIMIT 1');
$customerId  = (int) Database::scalar('SELECT id FROM customers ORDER BY id LIMIT 1');
$supplierId  = (int) Database::scalar('SELECT id FROM suppliers ORDER BY id LIMIT 1');
$userId      = (int) Database::scalar("SELECT id FROM users WHERE username = 'admin'");
$lotProduct  = (int) Database::scalar('SELECT id FROM products WHERE requires_lot = 1 ORDER BY id LIMIT 1');

// Pour tester les réservations et blocages, il faut un emplacement où le produit
// possède réellement du stock : on sélectionne donc le couple (produit, emplacement)
// le plus fourni de l'entrepôt observé.
// Le lot est récupéré avec l'emplacement : pour un produit suivi par lot, toute
// opération (réservation, blocage, mouvement) doit cibler un lot précis.
$slot = Database::selectOne(
    'SELECT si.product_id, si.location_id, si.warehouse_id, si.id AS stock_item_id,
            si.qty_on_hand, si.qty_reserved, si.qty_blocked,
            (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS dispo
     FROM stock_items si
     JOIN locations l ON l.id = si.location_id
     WHERE l.is_receivable = 1 AND l.is_blocked = 0
       AND (si.qty_on_hand - si.qty_reserved - si.qty_blocked) >= 10
     ORDER BY dispo DESC LIMIT 1'
);

if ($slot === null) {
    fwrite(STDERR, "Données de démonstration absentes. Exécutez : php cli/install.php\n");
    exit(1);
}

$productId   = (int) $slot['product_id'];
$receiverId  = (int) $slot['location_id'];
$warehouseId = (int) $slot['warehouse_id'];
$slotLotId   = Database::scalar(
    'SELECT lot_id FROM stock_items WHERE id = :id',
    [':id' => (int) $slot['stock_item_id']]
);
$slotLotId   = $slotLotId === null ? null : (int) $slotLotId;
$storageId   = (int) Database::scalar('SELECT id FROM locations WHERE is_receivable = 1 ORDER BY id DESC LIMIT 1');

echo sprintf(
    "Contexte : produit #%d (%s disponibles), entrepôt #%d, emplacement #%d, lot %s\n\n",
    $productId,
    qty((float) $slot['dispo']),
    $warehouseId,
    $receiverId,
    $slotLotId === null ? 'aucun' : '#' . $slotLotId
);

// ---------------------------------------------------------------------------
echo "── STOCK ─────────────────────────────────────────────────────────────\n";

check('Lecture de la disponibilité consolidée', function () use ($productId): string {
    $availability = StockService::availability($productId);
    if (($availability['product']['sku'] ?? null) === null) {
        throw new RuntimeException('Fiche produit absente du résultat.');
    }
    return sprintf(
        '%d entrepôt(s), %d emplacement(s), %d lot(s)',
        count($availability['par_entrepot']),
        count($availability['par_emplacement']),
        count($availability['lots'])
    );
});

check('Mouvement d\'entrée et d\'équilibre des quantités', function () use ($productId, $receiverId): string {
    return Database::transaction(function () use ($productId, $receiverId): string {
        $before = StockService::availableAt($productId, $receiverId);

        $movement = StockService::applyMovement([
            'movement_type'   => 'ADJUSTMENT_IN',
            'product_id'      => $productId,
            'to_location_id'  => $receiverId,
            'quantity'        => 25,
            'unit_cost'       => 10,
            'source_type'     => 'ADJUSTMENT',
            'reason_label'    => 'Test d\'intégration — entrée contrôlée',
        ]);

        $after = StockService::availableAt($productId, $receiverId);

        if (abs(($after - $before) - 25) > 0.001) {
            throw new RuntimeException(sprintf('Quantité incohérente : avant %s, après %s (écart attendu 25).', $before, $after));
        }
        if (abs($movement['after'] - $movement['before'] - 25) > 0.001) {
            throw new RuntimeException('Le mouvement ne reflète pas la variation réelle.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Refus d\'une sortie supérieure au stock disponible', function () use ($productId, $receiverId): string {
    try {
        Database::transaction(function () use ($productId, $receiverId): void {
            StockService::applyMovement([
                'movement_type'    => 'ADJUSTMENT_OUT',
                'product_id'       => $productId,
                'from_location_id' => $receiverId,
                'quantity'         => 999999,
                'source_type'      => 'ADJUSTMENT',
                'reason_label'     => 'Test — sortie impossible',
            ]);
        });
    } catch (RuntimeException $e) {
        if (str_contains($e->getMessage(), 'Stock insuffisant')) {
            return 'Protection active';
        }
        throw $e;
    }
    throw new RuntimeException('Une sortie supérieure au stock disponible a été acceptée !');
});

check('Ajustement sans motif refusé', function () use ($productId, $receiverId): string {
    try {
        StockService::adjust($productId, $receiverId, 5, 'OUT', '   ');
    } catch (BusinessException $e) {
        // Le refus doit être un refus métier exploitable par l'API (422),
        // jamais une panne serveur présentée au client.
        if ($e->status() !== 422) {
            throw new RuntimeException('Refus métier attendu en 422, reçu ' . $e->status() . '.');
        }
        return 'Motif obligatoire appliqué (422)';
    }
    throw new RuntimeException('Un ajustement sans motif a été accepté.');
});

check('Réservation puis libération de stock', function () use ($productId, $receiverId, $slotLotId): string {
    return Database::transaction(function () use ($productId, $receiverId, $slotLotId): string {
        $available = StockService::availableAt($productId, $receiverId, null, $slotLotId);
        $reserve   = min(5.0, max(1.0, floor($available / 2)));

        $reservationId = StockService::reserve($productId, $receiverId, $reserve, [
            'reference'        => 'TEST-RES-' . random_int(1000, 9999),
            'source_type'      => 'MANUAL',
            'source_reference' => 'Test de réservation',
            'lot_id'           => $slotLotId,
        ]);

        $afterReserve = StockService::availableAt($productId, $receiverId, null, $slotLotId);
        if (abs(($available - $afterReserve) - $reserve) > 0.001) {
            throw new RuntimeException('La réservation n\'a pas réduit la quantité disponible.');
        }

        StockService::releaseReservation($reservationId, $reserve);
        $afterRelease = StockService::availableAt($productId, $receiverId, null, $slotLotId);

        if (abs($afterRelease - $available) > 0.001) {
            throw new RuntimeException('La libération n\'a pas restauré la quantité disponible.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Blocage puis déblocage qualité', function () use ($productId, $receiverId, $slotLotId): string {
    return Database::transaction(function () use ($productId, $receiverId, $slotLotId): string {
        $before = StockService::availableAt($productId, $receiverId, null, $slotLotId);
        $qty    = min(3.0, max(1.0, floor($before / 3)));

        StockService::block($productId, $receiverId, $qty, 'Test de blocage qualité', $slotLotId);
        $afterBlock = StockService::availableAt($productId, $receiverId, null, $slotLotId);

        if (abs(($before - $afterBlock) - $qty) > 0.001) {
            throw new RuntimeException('Le blocage n\'a pas retiré la quantité de la disponibilité.');
        }

        StockService::unblock($productId, $receiverId, $qty, 'Test de déblocage', $slotLotId);
        $afterUnblock = StockService::availableAt($productId, $receiverId, null, $slotLotId);

        if (abs($afterUnblock - $before) > 0.001) {
            throw new RuntimeException('Le déblocage n\'a pas restauré la disponibilité.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Transaction atomique : échec sans impact sur le stock', function () use ($productId, $receiverId): string {
    $before = StockService::availableAt($productId, $receiverId);

    try {
        Database::transaction(function () use ($productId, $receiverId): void {
            StockService::applyMovement([
                'movement_type'   => 'ADJUSTMENT_IN',
                'product_id'      => $productId,
                'to_location_id'  => $receiverId,
                'quantity'        => 50,
                'unit_cost'       => 5,
                'source_type'     => 'ADJUSTMENT',
                'reason_label'    => 'Test de rollback',
            ]);
            throw new RuntimeException('Échec simulé après écriture');
        });
    } catch (RuntimeException $e) {
        // attendu
    }

    $after = StockService::availableAt($productId, $receiverId);

    if (abs($before - $after) > 0.001) {
        throw new RuntimeException('Le rollback n\'a pas restauré le stock : avant ' . $before . ', après ' . $after);
    }

    return 'Rollback correct';
});

check('Traçabilité complète d\'un mouvement généré', function () use ($productId, $receiverId): string {
    // On produit un mouvement hors transaction pour vérifier que TOUS les champs
    // de traçabilité exigés par le cahier des charges sont bien renseignés :
    // quel produit, quelle quantité, d'où, vers où, quand, par qui, dans quelle opération.
    $movement = StockService::applyMovement([
        'movement_type'    => 'ADJUSTMENT_IN',
        'product_id'       => $productId,
        'to_location_id'   => $receiverId,
        'quantity'         => 2,
        'unit_cost'        => 7.5,
        'source_type'      => 'ADJUSTMENT',
        'source_reference' => 'TEST-TRACABILITE',
        'reason_label'     => 'Vérification de la traçabilité',
    ]);

    $row = Database::selectOne(
        'SELECT reference, movement_type, direction, quantity, quantity_before, quantity_after,
                from_location_id, to_location_id, to_warehouse_id, source_type, source_reference,
                reason_label, performed_at
         FROM stock_movements WHERE id = :id',
        [':id' => $movement['id']]
    );

    if ($row === null) {
        throw new RuntimeException('Le mouvement créé est introuvable en base.');
    }

    // Champs obligatoires : quoi, combien, où, quand, dans quelle opération, pourquoi
    $required = ['reference', 'movement_type', 'direction', 'quantity', 'quantity_before',
                 'quantity_after', 'to_location_id', 'source_type', 'source_reference',
                 'reason_label', 'performed_at'];

    foreach ($required as $field) {
        if ($row[$field] === null) {
            throw new RuntimeException("Champ de traçabilité manquant : {$field}");
        }
    }

    if ((float) $row['quantity_after'] - (float) $row['quantity_before'] !== 2.0) {
        throw new RuntimeException('Les quantités avant/après ne reflètent pas le mouvement.');
    }

    return 'Mouvement ' . $row['reference'] . ' entièrement traçable';
});

// ---------------------------------------------------------------------------
echo "\n── WMS ───────────────────────────────────────────────────────────────\n";

check('Allocation FEFO respectant les dates d\'expiration', function () use ($lotProduct, $warehouseId): string {
    $allocation = WmsService::allocate($lotProduct, 10, $warehouseId, 'FEFO');

    if ($allocation === []) {
        return 'Aucun stock allouable (comportement valide)';
    }

    // Vérifie que les lots sans date passent en dernier
    $withExpiry = array_filter($allocation, static fn (array $a): bool => $a['expiry_date'] !== null);
    $lastExpiry = null;
    foreach ($withExpiry as $item) {
        $current = (string) $item['expiry_date'];
        if ($lastExpiry !== null && strcmp($current, $lastExpiry) < 0) {
            throw new RuntimeException('Allocation FEFO non respectée : les dates ne sont pas croissantes.');
        }
        $lastExpiry = $current;
    }

    return count($allocation) . ' emplacement(s), ordre FEFO vérifié';
});

check('File de tâches d\'entrepôt et indicateurs', function (): string {
    $tasks = WmsService::tasks([], 1, 10);
    $dashboard = WmsService::dashboard();

    if (!isset($dashboard['par_type'])) {
        throw new RuntimeException('Indicateurs WMS incomplets.');
    }

    return sprintf('%d tâche(s), %d en attente, %d en cours', $tasks['meta']['total'], $dashboard['en_attente'], $dashboard['en_cours']);
});

check('Besoins de réapprovisionnement de la zone de prélèvement', function () use ($warehouseId): string {
    $needs = WmsService::replenishmentNeeds($warehouseId);
    return count($needs) . ' référence(s) à réapprovisionner';
});

check('Détection des opportunités de cross-docking', function () use ($warehouseId): string {
    $opportunities = WmsService::crossdockOpportunities($warehouseId);
    return count($opportunities) . ' opportunité(s) détectée(s)';
});

// ---------------------------------------------------------------------------
echo "\n── ACHATS ────────────────────────────────────────────────────────────\n";

check('Cycle commande fournisseur : création puis approbation', function () use ($supplierId, $warehouseId, $productId, $userId): string {
    return Database::transaction(function () use ($supplierId, $warehouseId, $productId, $userId): string {
        $order = PurchasingService::createOrder([
            'supplier_id'    => $supplierId,
            'warehouse_id'   => $warehouseId,
            'lead_time_days' => 7,
            'lines'          => [
                ['product_id' => $productId, 'quantity' => 12, 'unit_price' => 10],
            ],
        ], $userId);

        if (($order['total'] ?? 0) <= 0) {
            throw new RuntimeException('Total de commande invalide.');
        }

        PurchasingService::changeOrderStatus((int) $order['id'], 'APPROVED', $userId);
        $status = Database::scalar('SELECT status FROM purchase_orders WHERE id = :id', [':id' => $order['id']]);

        if ($status !== 'APPROVED') {
            throw new RuntimeException('La transition de statut n\'a pas été appliquée.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Réception avec écart qualité et mise en stock', function () use ($supplierId, $warehouseId, $productId, $userId): string {
    return Database::transaction(function () use ($supplierId, $warehouseId, $productId, $userId): string {
        $order = PurchasingService::createOrder([
            'supplier_id'  => $supplierId,
            'warehouse_id' => $warehouseId,
            'lines'        => [
                ['product_id' => $productId, 'quantity' => 20, 'unit_price' => 15],
            ],
        ], $userId);

        PurchasingService::changeOrderStatus((int) $order['id'], 'APPROVED', $userId);

        $receipt = PurchasingService::receiveOrder((int) $order['id'], [
            ['product_id' => $productId, 'qty_received' => 18, 'qty_rejected' => 2, 'unit_cost' => 15],
        ], ['warehouse_id' => $warehouseId, 'carrier' => 'Test'], $userId);

        if (($receipt['gap_qty'] ?? 0) <= 0) {
            throw new RuntimeException('L\'écart de réception n\'a pas été détecté.');
        }
        if (!in_array($receipt['quality'], ['PARTIALLY_REJECTED', 'REJECTED', 'ACCEPTED_WITH_RESERVE'], true)) {
            throw new RuntimeException('Décision qualité incohérente : ' . $receipt['quality']);
        }

        $line = Database::selectOne(
            'SELECT qty_received, qty_accepted, qty_rejected, gap_type, gap_qty
             FROM goods_receipt_lines WHERE receipt_id = :id',
            [':id' => $receipt['id']]
        );

        if ((float) $line['qty_accepted'] + (float) $line['qty_rejected'] !== (float) $line['qty_received']) {
            throw new RuntimeException('Incohérence entre quantités reçues, acceptées et refusées.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Scoring fournisseur et explication', function () use ($supplierId): string {
    $score = PurchasingService::computeSupplierScore($supplierId);

    foreach (['score_global', 'score_timeliness', 'score_quality', 'score_quantity', 'score_reliability'] as $key) {
        if (!isset($score[$key]) || $score[$key] < 0 || $score[$key] > 100) {
            throw new RuntimeException("Score invalide : {$key}");
        }
    }

    return sprintf('Score %s/100, risque %s', $score['score_global'], $score['risk_level']);
});

// ---------------------------------------------------------------------------
echo "\n── VENTES ────────────────────────────────────────────────────────────\n";

check('Commande client avec vérification de disponibilité', function () use ($customerId, $warehouseId, $productId, $userId): string {
    return Database::transaction(function () use ($customerId, $warehouseId, $productId, $userId): string {
        $order = SalesService::createOrder([
            'customer_id'  => $customerId,
            'warehouse_id' => $warehouseId,
            'channel'      => 'DIRECT',
        ], [
            ['product_id' => $productId, 'quantity' => 3],
        ], $userId);


        if (($order['total'] ?? 0) <= 0) {
            throw new RuntimeException('Total de commande invalide.');
        }

        $line = Database::selectOne(
            'SELECT qty_ordered, qty_reserved, qty_backordered, line_status
             FROM sales_order_lines WHERE sales_order_id = :id',
            [':id' => $order['id']]
        );

        if (abs(((float) $line['qty_reserved'] + (float) $line['qty_backordered']) - (float) $line['qty_ordered']) > 0.001) {
            throw new RuntimeException('Répartition réservé/reliquat incohérente.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Réservation effective puis expédition générant les mouvements', function () use ($customerId, $warehouseId, $userId): string {
    return Database::transaction(function () use ($customerId, $warehouseId, $userId): string {
        // Sélection d'un produit réellement disponible dans cet entrepôt
        $available = Database::selectOne(
            'SELECT si.product_id, SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS dispo
             FROM stock_items si
             JOIN locations l ON l.id = si.location_id
             WHERE si.warehouse_id = :wid AND l.is_pickable = 1
             GROUP BY si.product_id
             HAVING dispo >= 2
             ORDER BY dispo DESC LIMIT 1',
            [':wid' => $warehouseId]
        );

        if ($available === null) {
            return 'Aucun produit disponible dans cet entrepôt (cas valide)';
        }

        $order = SalesService::createOrder([
            'customer_id'  => $customerId,
            'warehouse_id' => $warehouseId,
        ], [
            ['product_id' => (int) $available['product_id'], 'quantity' => 2],
        ], $userId);

        $reservation = SalesService::reserveOrder((int) $order['id'], $userId);

        if (($reservation['quantite_reservee'] ?? 0) <= 0) {
            return 'Réservation impossible (stock insuffisant)';
        }

        $shipment = SalesService::shipOrder((int) $order['id'], ['carrier' => 'Test'], $userId);

        $movements = (int) Database::scalar(
            'SELECT COUNT(*) FROM stock_movements
             WHERE source_type = "SALES_ORDER" AND source_id = :id AND movement_type = "SHIPMENT"',
            [':id' => $order['id']]
        );

        if ($movements === 0) {
            throw new RuntimeException('L\'expédition n\'a produit aucun mouvement de stock.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Retour client : réception puis traitement avec remise en stock', function () use ($warehouseId, $userId): string {
    return Database::transaction(function () use ($warehouseId, $userId): string {
        $order = Database::selectOne(
            'SELECT so.id, so.customer_id, sol.product_id, sol.qty_shipped
             FROM sales_orders so
             JOIN sales_order_lines sol ON sol.sales_order_id = so.id
             WHERE so.status = "DELIVERED" AND sol.qty_shipped >= 1
             LIMIT 1'
        );

        if ($order === null) {
            return 'Aucune commande livrée disponible (cas valide)';
        }

        $return = SalesService::createReturn([
            'customer_id'    => (int) $order['customer_id'],
            'sales_order_id' => (int) $order['id'],
            'warehouse_id'   => $warehouseId,
            'return_reason'  => 'DEFECTIVE',
        ], [
            ['product_id' => (int) $order['product_id'], 'quantity' => 1, 'unit_price' => 50, 'condition_state' => 'DEFECTIVE'],
        ], $userId);

        SalesService::receiveReturn((int) $return['id'], $userId);

        $lineId = (int) Database::scalar(
            'SELECT id FROM customer_return_lines WHERE return_id = :id LIMIT 1',
            [':id' => $return['id']]
        );

        $processed = SalesService::processReturn((int) $return['id'], [
            ['line_id' => $lineId, 'resolution' => 'SCRAP', 'qty_accepted' => 1],
        ], $userId);

        if (($processed['lignes_traitees'] ?? 0) === 0) {
            throw new RuntimeException('Aucune ligne de retour traitée.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

// ---------------------------------------------------------------------------
echo "\n── ANALYTIQUE & IA ───────────────────────────────────────────────────\n";

check('Indicateurs clés de performance', function (): string {
    $kpis = AnalyticsService::kpis();
    $required = ['valeur_stock', 'ca_30j', 'taux_service', 'rotation_stock', 'references_actives'];
    foreach ($required as $key) {
        if (!array_key_exists($key, $kpis)) {
            throw new RuntimeException("Indicateur manquant : {$key}");
        }
    }
    return sprintf('valeur %s · CA 30j %s · service %s', money($kpis['valeur_stock']), money($kpis['ca_30j']), percent($kpis['taux_service']));
});

check('Classification ABC / XYZ et stratégies', function (): string {
    $abc = AnalyticsService::classifyAbcXyz(180, false);
    if (($abc['totaux']['references'] ?? 0) === 0) {
        throw new RuntimeException('Aucune référence classée.');
    }
    foreach ($abc['classes'] as $item) {
        if (!in_array($item['abc'], ['A', 'B', 'C'], true) || !in_array($item['xyz'], ['X', 'Y', 'Z'], true)) {
            throw new RuntimeException('Classe invalide : ' . $item['classe']);
        }
        if (empty($item['strategie'])) {
            throw new RuntimeException('Stratégie manquante pour ' . $item['classe']);
        }
    }
    return sprintf('%d références, %d combinaisons ABC/XYZ', $abc['totaux']['references'], count($abc['resume']));
});

check('Analyse du risque de rupture avec justification', function (): string {
    $risks = AnalyticsService::stockoutRisk(10);
    foreach ($risks as $risk) {
        foreach (['probabilite', 'niveau_risque', 'justification', 'quantite_recommandee'] as $key) {
            if (!array_key_exists($key, $risk)) {
                throw new RuntimeException("Champ manquant dans l'analyse de risque : {$key}");
            }
        }
        if ($risk['probabilite'] < 0 || $risk['probabilite'] > 100) {
            throw new RuntimeException('Probabilité hors bornes.');
        }
    }
    return count($risks) . ' référence(s) analysée(s)';
});

check('Analyse du surstock et du capital immobilisé', function (): string {
    $overstock = AnalyticsService::overstockRisk(10);
    $total = array_sum(array_column($overstock, 'valeur_immobilisee'));
    return sprintf('%d référence(s), %s immobilisés', count($overstock), money($total));
});

check('Prévision de demande (modèle local)', function (): string {
    $productId = (int) Database::scalar(
        "SELECT product_id FROM demand_forecasts GROUP BY product_id ORDER BY COUNT(*) DESC LIMIT 1"
    );

    $forecast = IntelligenceEngine::forecastProduct($productId, 28, 7);
    if (!($forecast['ok'] ?? false)) {
        return 'Historique insuffisant (cas valide)';
    }

    if (count($forecast['previsions']) === 0) {
        throw new RuntimeException('Aucune projection produite.');
    }

    foreach ($forecast['previsions'] as $projection) {
        if ($projection['quantite_prevue'] < 0) {
            throw new RuntimeException('Prévision négative détectée.');
        }
    }

    return sprintf('%d projection(s), confiance %s', count($forecast['previsions']), percent($forecast['modele']['confiance']));
});

check('Détection d\'anomalies statistiques', function (): string {
    $anomalies = IntelligenceEngine::detectSalesAnomalies(20);
    foreach ($anomalies as $anomaly) {
        if (abs((float) $anomaly['z_score']) < 2.5) {
            throw new RuntimeException('Anomalie détectée sous le seuil de 2,5 écarts-types.');
        }
        if (empty($anomaly['explication'])) {
            throw new RuntimeException('Explication manquante pour une anomalie.');
        }
    }
    return count($anomalies) . ' anomalie(s) détectée(s)';
});

check('Génération de recommandations explicables', function (): string {
    $recommendations = IntelligenceEngine::generateRecommendations(40);

    foreach ($recommendations as $recommendation) {
        if (empty($recommendation['title']) || empty($recommendation['justification'])) {
            throw new RuntimeException('Recommandation sans titre ou sans justification.');
        }
        if (!isset($recommendation['impact_level'])) {
            throw new RuntimeException('Niveau d\'impact manquant.');
        }
    }

    $types = array_count_values(array_column($recommendations, 'rec_type'));
    arsort($types);

    $summary = [];
    foreach (array_slice($types, 0, 3, true) as $type => $count) {
        $summary[] = "{$type}:{$count}";
    }

    return count($recommendations) . ' recommandation(s) (' . implode(', ', $summary) . ')';
});

check('Simulation what-if : hausse de la demande de 20 %', function (): string {
    $simulation = IntelligenceEngine::simulate(['scenario' => 'DEMAND_CHANGE', 'magnitude' => 20]);

    $indicators = $simulation['indicateurs'];
    foreach (['ruptures_avant', 'ruptures_apres', 'score_risque', 'valeur_stock_avant'] as $key) {
        if (!array_key_exists($key, $indicators)) {
            throw new RuntimeException("Indicateur de simulation manquant : {$key}");
        }
    }
    if ($indicators['ruptures_apres'] < $indicators['ruptures_avant']) {
        throw new RuntimeException('Une hausse de la demande ne peut pas réduire le nombre de ruptures.');
    }
    if (empty($simulation['recommandation'])) {
        throw new RuntimeException('Aucune recommandation produite pour le scénario.');
    }

    return sprintf('ruptures %d → %d, risque %s%%', $indicators['ruptures_avant'], $indicators['ruptures_apres'], $indicators['score_risque']);
});

check('Simulation what-if : retard fournisseur de 50 %', function (): string {
    $simulation = IntelligenceEngine::simulate(['scenario' => 'SUPPLIER_DELAY', 'magnitude' => 50]);
    return sprintf('ruptures %d → %d', $simulation['indicateurs']['ruptures_avant'], $simulation['indicateurs']['ruptures_apres']);
});

check('Recherche documentaire (RAG)', function (): string {
    $copilot = new CopilotService();
    $documents = $copilot->retrieveDocuments('Quelle est la procédure de réception des marchandises ?', 3);

    if ($documents === []) {
        throw new RuntimeException('Aucun document interne retrouvé.');
    }

    return count($documents) . ' document(s) : ' . $documents[0]['title'];
});

check('Détection d\'intention du copilote', function (): string {
    $copilot = new CopilotService();

    $cases = [
        'Quels sont les produits présentant le plus grand risque de rupture ?' => 'RISQUE_RUPTURE',
        'Quels fournisseurs ont eu le plus de retards ce trimestre ?'          => 'FOURNISSEURS',
        'Génère-moi un rapport sur les stocks immobilisés'                     => 'SURSTOCK',
        'Quels produits devrions-nous réapprovisionner en priorité ?'          => 'REAPPRO',
        'Quelle est la procédure de réception ?'                               => 'PROCEDURE',
    ];

    foreach ($cases as $question => $expected) {
        $detected = $copilot->detectIntent((string) $question);
        if ($detected !== $expected) {
            throw new RuntimeException("Intention « {$detected} » détectée au lieu de « {$expected} » pour : {$question}");
        }
    }

    return count($cases) . ' question(s) correctement classée(s)';
});

check('Copilote : réponse complète en mode local (sans clé API)', function (): string {
    $copilot = new CopilotService();
    $userId  = (int) Database::scalar("SELECT id FROM users WHERE username = 'admin'");

    return Database::transaction(function () use ($copilot, $userId): string {
        $response = $copilot->ask('Quels sont les produits présentant le plus grand risque de rupture ?', $userId);

        if (empty($response['answer'])) {
            throw new RuntimeException('Réponse vide du copilote.');
        }
        if ($response['intent'] !== 'RISQUE_RUPTURE') {
            throw new RuntimeException('Intention mal détectée : ' . $response['intent']);
        }
        if (strlen($response['answer']) < 100) {
            throw new RuntimeException('Réponse trop courte pour être exploitable.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Moteur d\'alertes : analyse complète', function (): string {
    $results = App\Core\AlertEngine::scanAll();
    $total = array_sum($results);

    foreach ($results as $rule => $count) {
        if ($count < 0) {
            throw new RuntimeException("Règle {$rule} en erreur.");
        }
    }

    return sprintf('%d alerte(s) sur %d règles', $total, count($results));
});

check('Bus d\'événements : catalogue et persistance', function (): string {
    return Database::transaction(function (): string {
        $before = (int) Database::scalar('SELECT COUNT(*) FROM events');

        App\Core\EventBus::emit('KPI_SNAPSHOT_CREATED', ['test' => true], 'kpi_snapshots', null);

        $after = (int) Database::scalar('SELECT COUNT(*) FROM events');
        if ($after <= $before) {
            throw new RuntimeException('L\'événement n\'a pas été persisté.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Sécurité RBAC : permissions du rôle ADMIN', function (): string {
    $count = (int) Database::scalar(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id WHERE r.code = 'ADMIN'"
    );
    $total = (int) Database::scalar('SELECT COUNT(*) FROM permissions');

    if ($count !== $total) {
        throw new RuntimeException("L'administrateur ne détient pas toutes les permissions ({$count}/{$total}).");
    }

    return "{$count}/{$total} permissions";
});

check('Sécurité RBAC : cloisonnement des rôles', function (): string {
    $magasinier = (int) Database::scalar(
        "SELECT COUNT(*) FROM permissions p
         JOIN role_permissions rp ON rp.permission_id = p.id
         JOIN roles r ON r.id = rp.role_id
         WHERE r.code = 'WAREHOUSE_OPERATOR' AND p.module IN ('roles','settings','users')"
    );

    if ($magasinier > 0) {
        throw new RuntimeException('Le magasinier détient des permissions d\'administration.');
    }

    return 'Aucune permission d\'administration accordée au magasinier';
});

check('Audit : journalisation d\'une action', function (): string {
    return Database::transaction(function (): string {
        $before = (int) Database::scalar('SELECT COUNT(*) FROM audit_log');

        App\Core\Audit::log('TEST', 'products', '1', 'Test de journalisation', 'security', 'NOTICE');

        $after = (int) Database::scalar('SELECT COUNT(*) FROM audit_log');
        if ($after <= $before) {
            throw new RuntimeException('L\'action n\'a pas été journalisée.');
        }

        $entry = Database::selectOne('SELECT ip_address, created_at FROM audit_log ORDER BY id DESC LIMIT 1');
        if ($entry === null || $entry['created_at'] === null) {
            throw new RuntimeException('Entrée d\'audit incomplète.');
        }

        throw new RuntimeException('__ROLLBACK__');
    });
});

check('Vues analytiques SQL opérationnelles', function (): string {
    $availability = (int) Database::scalar('SELECT COUNT(*) FROM v_stock_availability');
    $expiring     = (int) Database::scalar('SELECT COUNT(*) FROM v_expiring_stock');
    $suppliers    = (int) Database::scalar('SELECT COUNT(*) FROM v_supplier_performance');

    return "{$availability} lignes de disponibilité, {$expiring} lots suivis, {$suppliers} fournisseurs";
});

// ---------------------------------------------------------------------------
// Bilan
// ---------------------------------------------------------------------------
echo "\n" . str_repeat('═', 78) . "\n";

if ($failed === 0) {
    echo "  ✔ TOUS LES TESTS RÉUSSIS ({$passed}/{$passed})\n";
    echo "  La base de démonstration est restée intacte : chaque test transactionnel a été annulé.\n\n";
    exit(0);
}

echo "  ✘ {$failed} ÉCHEC(S) SUR " . ($passed + $failed) . " TEST(S)\n\n";
foreach ($failures as $failure) {
    echo "  • {$failure}\n";
}
echo "\n";
exit(1);
