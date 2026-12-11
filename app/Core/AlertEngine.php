<?php
declare(strict_types=1);

namespace App\Core;

/**
 * AlertEngine — moteur d'alertes et de surveillance.
 *
 * Un jeu de règles interroge en continu les données opérationnelles et crée
 * des alertes dédupliquées. Chaque alerte porte une action recommandée et
 * peut être acquittée puis résolue par un utilisateur.
 */
final class AlertEngine
{
    /**
     * Crée (ou met à jour) une alerte dédupliquée.
     *
     * @param array $data Champs de l'alerte ; dedup_key évite les doublons
     */
    public static function raise(array $data): int
    {
        $dedupKey = $data['dedup_key'] ?? null;

        if ($dedupKey !== null) {
            $existing = Database::selectOne(
                'SELECT id, status FROM alerts WHERE dedup_key = :key LIMIT 1',
                [':key' => $dedupKey]
            );

            if ($existing !== null) {
                // L'alerte existe déjà : on rafraîchit les mesures sans la dupliquer
                if (in_array($existing['status'], ['RESOLVED', 'DISMISSED'], true)) {
                    return (int) $existing['id'];
                }

                Database::update('alerts', [
                    'message'          => $data['message'] ?? null,
                    'metric_value'     => $data['metric_value'] ?? null,
                    'threshold_value'  => $data['threshold_value'] ?? null,
                    'severity'         => $data['severity'] ?? 'MEDIUM',
                    'triggered_at'     => gmdate('Y-m-d H:i:s'),
                ], 'id = :id', [':id' => $existing['id']]);

                return (int) $existing['id'];
            }
        }

        $id = Database::insert('alerts', [
            'alert_code'         => substr((string) ($data['alert_code'] ?? 'ALERT'), 0, 80),
            'alert_type'         => $data['alert_type'],
            'severity'           => $data['severity'] ?? 'MEDIUM',
            'title'              => mb_substr((string) $data['title'], 0, 190),
            'message'            => $data['message'] ?? null,
            'entity_type'        => $data['entity_type'] ?? null,
            'entity_id'          => $data['entity_id'] ?? null,
            'entity_reference'   => $data['entity_reference'] ?? null,
            'product_id'         => $data['product_id'] ?? null,
            'warehouse_id'       => $data['warehouse_id'] ?? null,
            'supplier_id'        => $data['supplier_id'] ?? null,
            'metric_value'       => $data['metric_value'] ?? null,
            'threshold_value'    => $data['threshold_value'] ?? null,
            'recommended_action' => $data['recommended_action'] ?? null,
            'source'             => $data['source'] ?? 'RULE_ENGINE',
            'ai_confidence'      => $data['ai_confidence'] ?? null,
            'dedup_key'          => $dedupKey,
            'triggered_at'       => gmdate('Y-m-d H:i:s'),
            'expires_at'         => $data['expires_at'] ?? null,
        ]);

        EventBus::emit('ALERT_CREATED', [
            'alert_id'   => $id,
            'alert_type' => $data['alert_type'],
            'severity'   => $data['severity'] ?? 'MEDIUM',
            'title'      => $data['title'],
        ], 'alerts', $id, strtoupper((string) ($data['severity'] ?? 'MEDIUM')) === 'CRITICAL' ? 'CRITICAL' : 'INFO');

        return $id;
    }

    // ==================================================================
    // RÈGLES DE SURVEILLANCE
    // ==================================================================

    /**
     * Exécute l'ensemble des règles. Retourne le décompte par règle.
     *
     * @return array<string,int>
     */
    public static function scanAll(): array
    {
        return [
            'rupture'             => self::scanStockouts(),
            'risque_rupture'      => self::scanLowStock(),
            'surstock'            => self::scanOverstock(),
            'expiration'          => self::scanExpiry(),
            'retard_fournisseur'  => self::scanSupplierDelays(),
            'approbation'         => self::scanPendingApprovals(),
            'backorder'           => self::scanBackorders(),
            'stock_dormant'       => self::scanDeadStock(),
            'inventaire'          => self::scanInventoryDue(),
        ];
    }

    /** Produits en rupture : aucune quantité disponible. */
    public static function scanStockouts(): int
    {
        $rows = Database::select(
            "SELECT product_id, SUM(qty_available) AS disponible
             FROM v_stock_availability
             WHERE min_stock > 0
             GROUP BY product_id
             HAVING disponible <= 0
             LIMIT 500"
        );

        $count = 0;
        foreach ($rows as $row) {
            $product = Database::selectOne(
                'SELECT id, sku, name FROM products WHERE id = :id',
                [':id' => $row['product_id']]
            );
            if ($product === null) {
                continue;
            }

            self::raise([
                'alert_code'         => 'STOCKOUT',
                'alert_type'         => 'STOCKOUT',
                'severity'           => 'CRITICAL',
                'title'              => "Rupture de stock : {$product['sku']}",
                'message'            => "Le produit « {$product['name']} » ({$product['sku']}) est en rupture totale. "
                                      . 'Aucune unité disponible pour servir les commandes en cours.',
                'entity_type'        => 'products',
                'entity_id'          => (int) $product['id'],
                'entity_reference'   => $product['sku'],
                'product_id'         => (int) $product['id'],
                'metric_value'       => (float) $row['disponible'],
                'threshold_value'    => 0,
                'recommended_action' => 'Lancer une demande de réapprovisionnement urgente auprès du fournisseur préférentiel.',
                'dedup_key'          => 'STOCKOUT:' . $product['id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Risque de rupture : stock sous le point de commande ou le stock de sécurité. */
    public static function scanLowStock(): int
    {
        $rows = Database::select(
            "SELECT product_id, sku, product_name, min_stock, safety_stock, reorder_point,
                    qty_available, qty_on_hand, qty_in_transit
             FROM v_stock_availability
             WHERE qty_available > 0
               AND (reorder_point > 0 AND qty_available <= reorder_point
                    OR safety_stock > 0 AND qty_available <= safety_stock)
             GROUP BY product_id, sku, product_name, min_stock, safety_stock, reorder_point, qty_available, qty_on_hand, qty_in_transit
             LIMIT 500"
        );

        $count = 0;
        foreach ($rows as $row) {
            $disponible = (float) $row['qty_available'];
            $seuil      = max((float) $row['reorder_point'], (float) $row['safety_stock']);

            // Le stock en transit atténue le risque
            $severity = $disponible <= $seuil * 0.5 ? 'HIGH' : 'MEDIUM';
            if ((float) $row['qty_in_transit'] > 0) {
                $severity = $disponible <= $seuil * 0.25 ? 'HIGH' : 'LOW';
            }

            self::raise([
                'alert_code'         => 'LOW_STOCK',
                'alert_type'         => 'STOCKOUT_RISK',
                'severity'           => $severity,
                'title'              => "Stock bas : {$row['sku']}",
                'message'            => sprintf(
                    'Stock disponible %s unités pour un point de commande de %s. Produit : %s.',
                    number_format($disponible, 2, ',', ' '),
                    number_format($seuil, 2, ',', ' '),
                    $row['product_name']
                ),
                'entity_type'        => 'products',
                'entity_id'          => (int) $row['product_id'],
                'entity_reference'   => $row['sku'],
                'product_id'         => (int) $row['product_id'],
                'metric_value'       => $disponible,
                'threshold_value'    => $seuil,
                'recommended_action' => 'Vérifier la consommation prévisionnelle et déclencher un réapprovisionnement.',
                'dedup_key'          => 'LOW_STOCK:' . $row['product_id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Surstock : dépassement du stock maximum ou couverture excessive. */
    public static function scanOverstock(): int
    {
        $rows = Database::select(
            "SELECT product_id, sku, product_name, max_stock, qty_available, stock_value
             FROM v_stock_availability
             WHERE max_stock > 0 AND qty_available > max_stock
             GROUP BY product_id, sku, product_name, max_stock, qty_available, stock_value
             LIMIT 500"
        );

        $count = 0;
        foreach ($rows as $row) {
            $excedent = (float) $row['qty_available'] - (float) $row['max_stock'];

            self::raise([
                'alert_code'         => 'OVERSTOCK',
                'alert_type'         => 'OVERSTOCK',
                'severity'           => $excedent > (float) $row['max_stock'] * 0.5 ? 'HIGH' : 'MEDIUM',
                'title'              => "Surstock : {$row['sku']}",
                'message'            => sprintf(
                    'Stock disponible %s unités, supérieur au maximum de %s. Excédent de %s unités. Valeur immobilisée : %s.',
                    number_format((float) $row['qty_available'], 2, ',', ' '),
                    number_format((float) $row['max_stock'], 2, ',', ' '),
                    number_format($excedent, 2, ',', ' '),
                    number_format((float) $row['stock_value'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR')
                ),
                'entity_type'        => 'products',
                'entity_id'          => (int) $row['product_id'],
                'entity_reference'   => $row['sku'],
                'product_id'         => (int) $row['product_id'],
                'metric_value'       => (float) $row['qty_available'],
                'threshold_value'    => (float) $row['max_stock'],
                'recommended_action' => 'Suspendre le réapprovisionnement, envisager une promotion ou un transfert vers un entrepôt plus actif.',
                'dedup_key'          => 'OVERSTOCK:' . $row['product_id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Lots proches de l'expiration (seuil paramétrable). */
    public static function scanExpiry(): int
    {
        $days = Config::int('ALERT_EXPIRY_DAYS', 30);

        $rows = Database::select(
            "SELECT lot_id, lot_number, expiry_date, days_to_expiry, product_id, sku, product_name,
                    warehouse_id, qty_on_hand, value_at_risk
             FROM v_expiring_stock
             WHERE days_to_expiry <= :days
             LIMIT 500",
            [':days' => $days]
        );

        $count = 0;
        foreach ($rows as $row) {
            $d = (int) $row['days_to_expiry'];

            self::raise([
                'alert_code'         => 'EXPIRY_RISK',
                'alert_type'         => $d < 0 ? 'EXPIRED' : 'EXPIRY_RISK',
                'severity'           => $d < 0 ? 'CRITICAL' : ($d <= 7 ? 'HIGH' : 'MEDIUM'),
                'title'              => sprintf(
                    '%s : lot %s (produit %s)',
                    $d < 0 ? 'Lot expiré' : 'Expiration proche',
                    $row['lot_number'],
                    $row['sku']
                ),
                'message'            => sprintf(
                    'Le lot %s du produit « %s » %s le %s (%s unités, valeur %s).',
                    $row['lot_number'],
                    $row['product_name'],
                    $d < 0 ? 'a expiré' : 'expire',
                    date('d/m/Y', strtotime((string) $row['expiry_date'])),
                    number_format((float) $row['qty_on_hand'], 2, ',', ' '),
                    number_format((float) $row['value_at_risk'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR')
                ),
                'entity_type'        => 'lots',
                'entity_id'          => (int) $row['lot_id'],
                'entity_reference'   => $row['lot_number'],
                'product_id'         => (int) $row['product_id'],
                'warehouse_id'       => (int) $row['warehouse_id'],
                'metric_value'       => (float) $row['days_to_expiry'],
                'threshold_value'    => $days,
                'recommended_action' => $d < 0
                    ? 'Bloquer le lot et déclarer une perte après contrôle qualité.'
                    : 'Prioriser la sortie de ce lot (FEFO) ou planifier une promotion ciblée.',
                'dedup_key'          => 'EXPIRY:' . $row['lot_id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Commandes fournisseurs en retard. */
    public static function scanSupplierDelays(): int
    {
        $rows = Database::select(
            "SELECT po.id, po.reference, po.expected_date, po.total_amount, po.status,
                    DATEDIFF(CURDATE(), po.expected_date) AS retard,
                    s.id AS supplier_id, s.name AS supplier_name, s.code AS supplier_code,
                    s.score_global
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             WHERE po.expected_date IS NOT NULL
               AND po.expected_date < CURDATE()
               AND po.status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')
             ORDER BY retard DESC
             LIMIT 300"
        );

        $count = 0;
        foreach ($rows as $row) {
            $retard = (int) $row['retard'];

            self::raise([
                'alert_code'         => 'SUPPLIER_DELAY',
                'alert_type'         => 'SUPPLIER_DELAY',
                'severity'           => $retard > 14 ? 'CRITICAL' : ($retard > 3 ? 'HIGH' : 'MEDIUM'),
                'title'              => "Retard fournisseur : {$row['reference']} ({$retard} j)",
                'message'            => sprintf(
                    'La commande %s auprès de « %s » devait être livrée le %s. Retard de %d jours. Montant : %s.',
                    $row['reference'],
                    $row['supplier_name'],
                    date('d/m/Y', strtotime((string) $row['expected_date'])),
                    $retard,
                    number_format((float) $row['total_amount'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR')
                ),
                'entity_type'        => 'purchase_orders',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['reference'],
                'supplier_id'        => (int) $row['supplier_id'],
                'metric_value'       => $retard,
                'threshold_value'    => 0,
                'recommended_action' => 'Relancer le fournisseur, évaluer un approvisionnement alternatif et pénaliser le score de fiabilité.',
                'dedup_key'          => 'SUPPLIER_DELAY:' . $row['id'],
            ]);
            $count++;
        }

        // Signalement de dérive structurelle du fournisseur
        $drifting = Database::select(
            "SELECT s.id, s.name, s.code, COUNT(*) AS retards
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             WHERE po.is_late = 1
               AND po.order_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
             GROUP BY s.id, s.name, s.code
             HAVING retards >= 3
             ORDER BY retards DESC
             LIMIT 50"
        );

        foreach ($drifting as $row) {
            self::raise([
                'alert_code'         => 'SUPPLIER_DELAY_PATTERN',
                'alert_type'         => 'SUPPLIER_DELAY',
                'severity'           => 'HIGH',
                'title'              => "Fournisseur en dérive : {$row['name']}",
                'message'            => sprintf(
                    '%s retards constatés sur les 90 derniers jours pour le fournisseur « %s » (%s). Fiabilité dégradée.',
                    $row['retards'],
                    $row['name'],
                    $row['code']
                ),
                'entity_type'        => 'suppliers',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['code'],
                'supplier_id'        => (int) $row['id'],
                'metric_value'       => (float) $row['retards'],
                'threshold_value'    => 3,
                'recommended_action' => 'Revoir la performance fournisseur et étudier une source alternative.',
                'dedup_key'          => 'SUPPLIER_PATTERN:' . $row['id'],
            ]);
            $count++;
        }

        return $count;
    }

    /** Opérations en attente de validation humaine. */
    public static function scanPendingApprovals(): int
    {
        $count = 0;

        $requests = Database::select(
            "SELECT pr.id, pr.reference, pr.estimated_total, pr.priority, pr.created_at,
                    DATEDIFF(CURDATE(), DATE(pr.created_at)) AS attente,
                    u.username
             FROM purchase_requests pr
             LEFT JOIN users u ON u.id = pr.requester_id
             WHERE pr.status IN ('SUBMITTED','PENDING_APPROVAL')
             ORDER BY pr.priority DESC, pr.created_at
             LIMIT 200"
        );

        foreach ($requests as $row) {
            self::raise([
                'alert_code'         => 'APPROVAL_REQUIRED',
                'alert_type'         => 'APPROVAL_REQUIRED',
                'severity'           => (int) $row['attente'] > 3 ? 'HIGH' : 'MEDIUM',
                'title'              => "Demande d'achat à valider : {$row['reference']}",
                'message'            => sprintf(
                    "Demande de %s en attente depuis %d jour(s). Montant estimé : %s.",
                    $row['username'] ?? 'utilisateur inconnu',
                    (int) $row['attente'],
                    number_format((float) $row['estimated_total'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR')
                ),
                'entity_type'        => 'purchase_requests',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['reference'],
                'recommended_action' => "Ouvrir la demande et statuer sur son approbation.",
                'dedup_key'          => 'APPROVAL:PR:' . $row['id'],
            ]);
            $count++;
        }

        $decisions = Database::select(
            "SELECT id, reference, title, decision_type, risk_level, estimated_value, created_at,
                    DATEDIFF(CURDATE(), DATE(created_at)) AS attente
             FROM ai_decisions
             WHERE status = 'PENDING'
             ORDER BY FIELD(risk_level,'CRITICAL','HIGH','MEDIUM','LOW'), created_at
             LIMIT 200"
        );

        foreach ($decisions as $row) {
            self::raise([
                'alert_code'         => 'AI_DECISION_PENDING',
                'alert_type'         => 'APPROVAL_REQUIRED',
                'severity'           => $row['risk_level'] === 'CRITICAL' ? 'CRITICAL' : 'HIGH',
                'title'              => "Décision IA à valider : {$row['title']}",
                'message'            => sprintf(
                    'Recommandation générée automatiquement en attente de validation humaine depuis %d jour(s). Impact estimé : %s.',
                    (int) $row['attente'],
                    $row['estimated_value'] !== null
                        ? number_format((float) $row['estimated_value'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR')
                        : 'non chiffré'
                ),
                'entity_type'        => 'ai_decisions',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['reference'],
                'recommended_action' => "Analyser l'analyse IA et approuver ou rejeter la décision.",
                'dedup_key'          => 'APPROVAL:DEC:' . $row['id'],
            ]);
            $count++;
        }

        return $count;
    }

    /** Reliquats de commandes clients non servis. */
    public static function scanBackorders(): int
    {
        $rows = Database::select(
            "SELECT b.id, b.qty_backordered, b.status, b.expected_date, b.created_at,
                    DATEDIFF(CURDATE(), DATE(b.created_at)) AS anciennete,
                    so.reference AS order_reference, so.priority,
                    p.sku, p.name AS product_name,
                    c.name AS customer_name
             FROM backorders b
             JOIN sales_orders so ON so.id = b.sales_order_id
             JOIN products p ON p.id = b.product_id
             LEFT JOIN customers c ON c.id = so.customer_id
             WHERE b.status IN ('OPEN','PARTIALLY_FULFILLED')
             ORDER BY b.created_at
             LIMIT 300"
        );

        $count = 0;
        foreach ($rows as $row) {
            self::raise([
                'alert_code'         => 'BACKORDER',
                'alert_type'         => 'BACKORDER',
                'severity'           => (int) $row['anciennete'] > 7 ? 'HIGH' : 'MEDIUM',
                'title'              => "Reliquat non servi : {$row['order_reference']}",
                'message'            => sprintf(
                    '%s unités de %s (%s) restent à servir au client %s depuis %d jour(s).',
                    number_format((float) $row['qty_backordered'], 2, ',', ' '),
                    $row['product_name'],
                    $row['sku'],
                    $row['customer_name'] ?? 'inconnu',
                    (int) $row['anciennete']
                ),
                'entity_type'        => 'backorders',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['order_reference'],
                'product_id'         => null,
                'recommended_action' => 'Vérifier le stock en transit, prioriser l\'allocation ou informer le client.',
                'dedup_key'          => 'BACKORDER:' . $row['id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Stock dormant : aucun mouvement depuis N jours malgré un stock positif. */
    public static function scanDeadStock(): int
    {
        $days = Config::int('ALERT_OVERSTOCK_DAYS', 90);

        $rows = Database::select(
            "SELECT p.id, p.sku, p.name,
                    SUM(si.qty_on_hand) AS qty,
                    SUM(si.qty_on_hand * si.unit_cost) AS valeur,
                    MAX(si.last_movement_at) AS dernier_mouvement
             FROM products p
             JOIN stock_items si ON si.product_id = p.id
             WHERE p.is_active = 1 AND si.qty_on_hand > 0
             GROUP BY p.id, p.sku, p.name
             HAVING dernier_mouvement IS NULL
                 OR dernier_mouvement < DATE_SUB(NOW(), INTERVAL :days DAY)
             LIMIT 200",
            [':days' => $days]
        );

        $count = 0;
        foreach ($rows as $row) {
            $jours = $row['dernier_mouvement'] === null
                ? null
                : (int) floor((time() - strtotime((string) $row['dernier_mouvement'])) / 86400);

            self::raise([
                'alert_code'         => 'DEAD_STOCK',
                'alert_type'         => 'DEAD_STOCK',
                'severity'           => 'MEDIUM',
                'title'              => "Stock dormant : {$row['sku']}",
                'message'            => sprintf(
                    'Le produit « %s » immobilise %s unités (%s) %s. Rotation insuffisante détectée.',
                    $row['name'],
                    number_format((float) $row['qty'], 2, ',', ' '),
                    number_format((float) $row['valeur'], 2, ',', ' ') . ' ' . Config::string('DEFAULT_CURRENCY', 'EUR'),
                    $jours === null ? 'sans aucun mouvement enregistré' : "sans mouvement depuis {$jours} jours"
                ),
                'entity_type'        => 'products',
                'entity_id'          => (int) $row['id'],
                'entity_reference'   => $row['sku'],
                'product_id'         => (int) $row['id'],
                'metric_value'       => $jours !== null ? (float) $jours : null,
                'threshold_value'    => $days,
                'recommended_action' => 'Envisager une remise, un déstockage ou une révision de la politique de stock.',
                'dedup_key'          => 'DEAD_STOCK:' . $row['id'],
            ]);
            $count++;
        }
        return $count;
    }

    /** Inventaires physiques à réaliser selon la périodicité définie. */
    public static function scanInventoryDue(): int
    {
        $rows = Database::select(
            "SELECT w.id, w.code, w.name,
                    (SELECT MAX(completed_at) FROM inventories i WHERE i.warehouse_id = w.id AND i.status = 'VALIDATED') AS dernier
             FROM warehouses w
             WHERE w.is_active = 1 AND w.deleted_at IS NULL"
        );

        $count = 0;
        foreach ($rows as $row) {
            $daysSince = $row['dernier'] === null
                ? null
                : (int) floor((time() - strtotime((string) $row['dernier'])) / 86400);

            if ($daysSince === null || $daysSince > 180) {
                self::raise([
                    'alert_code'         => 'INVENTORY_DUE',
                    'alert_type'         => 'INVENTORY_DUE',
                    'severity'           => 'MEDIUM',
                    'title'              => "Inventaire à planifier : {$row['name']}",
                    'message'            => $daysSince === null
                        ? "Aucun inventaire validé n'est enregistré pour l'entrepôt « {$row['name']} »."
                        : "Le dernier inventaire validé de « {$row['name']} » date de {$daysSince} jours.",
                    'entity_type'        => 'warehouses',
                    'entity_id'          => (int) $row['id'],
                    'entity_reference'   => $row['code'],
                    'warehouse_id'       => (int) $row['id'],
                    'metric_value'       => $daysSince !== null ? (float) $daysSince : null,
                    'threshold_value'    => 180,
                    'recommended_action' => 'Programmer un inventaire tournant ou complet pour fiabiliser les données.',
                    'dedup_key'          => 'INVENTORY_DUE:' . $row['id'],
                ]);
                $count++;
            }
        }
        return $count;
    }

    // ==================================================================
    // CONSULTATION
    // ==================================================================

    /** Liste filtrée des alertes. */
    public static function list(array $filters, int $page = 1, int $perPage = 25): array
    {
        $query = QueryBuilder::table('alerts', 'a')
            ->select([
                'a.id', 'a.alert_code', 'a.alert_type', 'a.severity', 'a.title', 'a.message',
                'a.entity_type', 'a.entity_id', 'a.entity_reference', 'a.metric_value',
                'a.threshold_value', 'a.recommended_action', 'a.status', 'a.source',
                'a.ai_confidence', 'a.triggered_at', 'a.acknowledged_at', 'a.resolved_at',
            ])
            ->searchable(['a.title', 'a.message', 'a.entity_reference'])
            ->search($filters['search'] ?? null)
            ->filterEqual('a.status', $filters['status'] ?? null)
            ->filterEqual('a.severity', $filters['severity'] ?? null)
            ->filterEqual('a.alert_type', $filters['alert_type'] ?? null)
            ->filterDateRange('a.triggered_at', $filters['date_from'] ?? null, $filters['date_to'] ?? null);

        if (!empty($filters['product_id'])) {
            $query->filterEqual('a.product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['warehouse_id'])) {
            $query->filterEqual('a.warehouse_id', (int) $filters['warehouse_id']);
        }

        $query->orderBy('FIELD(a.severity,\'CRITICAL\',\'HIGH\',\'MEDIUM\',\'LOW\',\'INFO\')', 'ASC')
              ->orderBy('a.triggered_at', 'DESC');

        return $query->paginate($page, $perPage);
    }

    /** Statistiques d'alertes pour le tableau de bord. */
    public static function statistics(): array
    {
        return [
            'par_severite' => Database::select(
                "SELECT severity, COUNT(*) AS total
                 FROM alerts WHERE status IN ('OPEN','ACKNOWLEDGED','IN_PROGRESS')
                 GROUP BY severity"
            ),
            'par_type' => Database::select(
                "SELECT alert_type, COUNT(*) AS total
                 FROM alerts WHERE status IN ('OPEN','ACKNOWLEDGED','IN_PROGRESS')
                 GROUP BY alert_type ORDER BY total DESC LIMIT 12"
            ),
            'ouvertes'     => (int) Database::scalar("SELECT COUNT(*) FROM alerts WHERE status = 'OPEN'"),
            'critiques'    => (int) Database::scalar("SELECT COUNT(*) FROM alerts WHERE status IN ('OPEN','ACKNOWLEDGED') AND severity = 'CRITICAL'"),
            'resolues_30j' => (int) Database::scalar(
                "SELECT COUNT(*) FROM alerts WHERE status = 'RESOLVED' AND resolved_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
            ),
            'tendance' => Database::select(
                "SELECT DATE(triggered_at) AS jour, COUNT(*) AS total
                 FROM alerts WHERE triggered_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 GROUP BY DATE(triggered_at) ORDER BY jour"
            ),
        ];
    }

    /** Acquitte une alerte. */
    public static function acknowledge(int $alertId, ?string $note = null): bool
    {
        $updated = Database::update('alerts', [
            'status'          => 'ACKNOWLEDGED',
            'acknowledged_by' => Auth::id(),
            'acknowledged_at' => gmdate('Y-m-d H:i:s'),
            'resolution_note' => $note,
        ], 'id = :id AND status = :status', [':id' => $alertId, ':status' => 'OPEN']);

        if ($updated > 0) {
            Audit::log('ALERT_ACK', 'alerts', (string) $alertId, 'Alerte acquittée', 'alerts', 'INFO', null, null, ['note' => $note]);
        }
        return $updated > 0;
    }

    /** Résout une alerte. */
    public static function resolve(int $alertId, ?string $note = null): bool
    {
        $updated = Database::update('alerts', [
            'status'          => 'RESOLVED',
            'resolved_by'     => Auth::id(),
            'resolved_at'     => gmdate('Y-m-d H:i:s'),
            'resolution_note' => $note,
        ], "id = :id AND status IN ('OPEN','ACKNOWLEDGED','IN_PROGRESS')", [':id' => $alertId]);

        if ($updated > 0) {
            Audit::log('ALERT_RESOLVE', 'alerts', (string) $alertId, 'Alerte résolue', 'alerts', 'INFO', null, null, ['note' => $note]);
        }
        return $updated > 0;
    }

    /** Ignore une alerte (faux positif). */
    public static function dismiss(int $alertId, ?string $reason = null): bool
    {
        return Database::update('alerts', [
            'status'          => 'DISMISSED',
            'resolved_by'     => Auth::id(),
            'resolved_at'     => gmdate('Y-m-d H:i:s'),
            'resolution_note' => $reason,
        ], 'id = :id', [':id' => $alertId]) > 0;
    }
}
