<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * AnalyticsService — couche Business Intelligence.
 *
 * Transforme les données opérationnelles en indicateurs décisionnels :
 * niveaux de stock, rotation, couverture, taux de rupture, valeur immobilisée,
 * performance fournisseur et entrepôt, classification ABC / XYZ.
 */
final class AnalyticsService
{
    // ==================================================================
    // TABLEAU DE BORD DIRECTION
    // ==================================================================

    /** Indicateurs clés consolidés. */
    public static function kpis(): array
    {
        $stock = StockService::summary();

        $ventes30 = Database::selectOne(
            "SELECT COALESCE(SUM(total_amount),0) AS ca,
                    COALESCE(SUM(margin_amount),0) AS marge,
                    COUNT(*) AS commandes
             FROM sales_orders
             WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND status NOT IN ('CANCELLED','DRAFT')"
        ) ?? ['ca' => 0, 'marge' => 0, 'commandes' => 0];

        $ventes30Prec = Database::selectOne(
            "SELECT COALESCE(SUM(total_amount),0) AS ca, COUNT(*) AS commandes
             FROM sales_orders
             WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
               AND order_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND status NOT IN ('CANCELLED','DRAFT')"
        ) ?? ['ca' => 0, 'commandes' => 0];

        $achats30 = Database::selectOne(
            "SELECT COALESCE(SUM(total_amount),0) AS montant, COUNT(*) AS commandes
             FROM purchase_orders
             WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
        ) ?? ['montant' => 0, 'commandes' => 0];

        $ruptures = (int) Database::scalar(
            "SELECT COUNT(*) FROM alerts WHERE alert_type = 'STOCKOUT' AND status IN ('OPEN','ACKNOWLEDGED')"
        );
        $alertesCritiques = (int) Database::scalar(
            "SELECT COUNT(*) FROM alerts WHERE severity = 'CRITICAL' AND status IN ('OPEN','ACKNOWLEDGED')"
        );

        $rotation = self::inventoryTurnover(90);
        $service  = self::serviceLevel(90);

        return [
            'valeur_stock'          => (float) $stock['valeur_totale'],
            'references_actives'    => (int) $stock['references_actives'],
            'references_en_rupture' => (int) $stock['en_rupture'],
            'references_sous_seuil' => (int) $stock['sous_seuil'],
            'references_surstock'   => (int) $stock['en_surstock'],
            'qty_reservee'          => (float) $stock['reserve'],
            'qty_bloquee'           => (float) $stock['bloque'],
            'qty_en_transit'        => (float) $stock['en_transit'],
            'ca_30j'                => (float) $ventes30['ca'],
            'ca_30j_precedent'      => (float) $ventes30Prec['ca'],
            'marge_30j'             => (float) $ventes30['marge'],
            'taux_marge_30j'        => pct_of((float) $ventes30['marge'], (float) $ventes30['ca']),
            'commandes_30j'         => (int) $ventes30['commandes'],
            'commandes_30j_precedent' => (int) $ventes30Prec['commandes'],
            'croissance_ca'         => (float) $ventes30Prec['ca'] > 0
                ? round((((float) $ventes30['ca'] - (float) $ventes30Prec['ca']) / (float) $ventes30Prec['ca']) * 100, 1)
                : 0.0,
            'achats_30j'            => (float) $achats30['montant'],
            'commandes_achat_30j'   => (int) $achats30['commandes'],
            'ruptures_ouvertes'     => $ruptures,
            'alertes_critiques'     => $alertesCritiques,
            'rotation_stock'        => $rotation['rotation'],
            'couverture_jours'      => $rotation['couverture_jours'],
            'taux_service'          => $service['taux_service'],
            'taux_rupture'          => $service['taux_rupture'],
            'commandes_en_cours'    => (int) Database::scalar(
                "SELECT COUNT(*) FROM sales_orders WHERE status IN ('CONFIRMED','RESERVED','PARTIALLY_RESERVED','PICKING','PACKING','READY_TO_SHIP')"
            ),
            'commandes_en_retard'   => (int) Database::scalar(
                "SELECT COUNT(*) FROM purchase_orders
                 WHERE expected_date < CURDATE() AND status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')"
            ),
            'backorders_ouverts'    => (int) Database::scalar(
                "SELECT COUNT(*) FROM backorders WHERE status IN ('OPEN','PARTIALLY_FULFILLED')"
            ),
            'retours_30j'           => (int) Database::scalar(
                'SELECT COUNT(*) FROM customer_returns WHERE requested_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)'
            ),
            'valeur_retours_30j'    => (float) Database::scalar(
                'SELECT COALESCE(SUM(total_value),0) FROM customer_returns WHERE requested_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)'
            ),
            'anomalies_ouvertes'    => (int) Database::scalar(
                "SELECT COUNT(*) FROM anomaly_detections WHERE status IN ('NEW','INVESTIGATING','CONFIRMED')"
            ),
            'recommandations_nouvelles' => (int) Database::scalar(
                "SELECT COUNT(*) FROM ai_recommendations WHERE status = 'NEW'"
            ),
            'decisions_en_attente'  => (int) Database::scalar(
                "SELECT COUNT(*) FROM ai_decisions WHERE status = 'PENDING'"
            ),
            'precision_previsions'  => self::forecastAccuracy(),
        ];
    }

    /** Séries temporelles pour les graphiques du tableau de bord. */
    public static function trends(int $days = 90): array
    {
        return [
            'ventes' => Database::select(
                "SELECT DATE(order_date) AS jour,
                        COUNT(*) AS commandes,
                        COALESCE(SUM(total_amount),0) AS ca,
                        COALESCE(SUM(margin_amount),0) AS marge
                 FROM sales_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                   AND status NOT IN ('CANCELLED','DRAFT')
                 GROUP BY DATE(order_date) ORDER BY jour",
                [':d' => $days]
            ),
            'achats' => Database::select(
                "SELECT DATE(order_date) AS jour,
                        COUNT(*) AS commandes,
                        COALESCE(SUM(total_amount),0) AS montant
                 FROM purchase_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY DATE(order_date) ORDER BY jour",
                [':d' => $days]
            ),
            'mouvements' => Database::select(
                "SELECT DATE(performed_at) AS jour,
                        SUM(CASE WHEN direction = 'IN' THEN quantity ELSE 0 END) AS entrées,
                        SUM(CASE WHEN direction = 'OUT' THEN quantity ELSE 0 END) AS sorties
                 FROM stock_movements
                 WHERE performed_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY DATE(performed_at) ORDER BY jour",
                [':d' => $days]
            ),
            'valeur_stock' => Database::select(
                "SELECT DATE(created_at) AS jour, COALESCE(SUM(metric_value),0) AS valeur
                 FROM kpi_snapshots
                 WHERE metric_code = 'stock_value' AND created_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY DATE(created_at) ORDER BY jour",
                [':d' => $days]
            ),
        ];
    }

    /** Répartition du stock par catégorie. */
    public static function stockByCategory(): array
    {
        return Database::select(
            "SELECT COALESCE(c.name, 'Non classé') AS categorie,
                    COUNT(DISTINCT p.id) AS references_produits,
                    COALESCE(SUM(a.qty_on_hand),0) AS quantite,
                    COALESCE(SUM(a.stock_value),0) AS valeur
             FROM v_stock_availability a
             JOIN products p ON p.id = a.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             GROUP BY c.name
             ORDER BY valeur DESC"
        );
    }

    /** Répartition du stock par entrepôt. */
    public static function stockByWarehouse(): array
    {
        return Database::select(
            "SELECT w.id, w.code, w.name, w.warehouse_type,
                    COUNT(DISTINCT a.product_id) AS references_produits,
                    COALESCE(SUM(a.qty_on_hand),0) AS quantite,
                    COALESCE(SUM(a.stock_value),0) AS valeur,
                    w.total_area_m2,
                    ROUND(COALESCE(SUM(a.stock_value),0) / NULLIF(w.usable_area_m2,0), 2) AS densite_valeur
             FROM warehouses w
             LEFT JOIN v_stock_availability a ON a.warehouse_id = w.id
             WHERE w.is_active = 1 AND w.deleted_at IS NULL
             GROUP BY w.id, w.code, w.name, w.warehouse_type, w.total_area_m2, w.usable_area_m2
             ORDER BY valeur DESC"
        );
    }

    /** Progression des flux d'un entrepôt sur une période. */
    public static function warehouseThroughput(int $days = 30): array
    {
        return Database::select(
            "SELECT w.id, w.code, w.name,
                    COUNT(m.id) AS mouvements,
                    COALESCE(SUM(CASE WHEN m.direction = 'IN' THEN m.quantity END),0) AS entrees,
                    COALESCE(SUM(CASE WHEN m.direction = 'OUT' THEN m.quantity END),0) AS sorties,
                    COUNT(DISTINCT m.product_id) AS references_touchees
             FROM warehouses w
             LEFT JOIN stock_movements m ON (m.from_warehouse_id = w.id OR m.to_warehouse_id = w.id)
                  AND m.performed_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
             WHERE w.is_active = 1
             GROUP BY w.id, w.code, w.name
             ORDER BY mouvements DESC",
            [':d' => $days]
        );
    }

    // ==================================================================
    // INDICATEURS DE GESTION
    // ==================================================================

    /**
     * Rotation et couverture du stock.
     * Rotation = coût des marchandises sorties / valeur moyenne du stock.
     * Couverture = valeur du stock / consommation moyenne journalière.
     */
    public static function inventoryTurnover(int $days = 90): array
    {
        $sorties = (float) Database::scalar(
            "SELECT COALESCE(SUM(total_cost),0) FROM stock_movements
             WHERE direction = 'OUT' AND movement_type IN ('SHIPMENT','SCRAP','ADJUSTMENT_OUT','INVENTORY_LOSS')
               AND performed_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)",
            [':d' => $days]
        );

        $valeurStock = (float) Database::scalar(
            'SELECT COALESCE(SUM(qty_on_hand * unit_cost),0) FROM stock_items'
        );

        $consoJour = $days > 0 ? $sorties / $days : 0;

        return [
            'valeur_stock'       => round($valeurStock, 2),
            'cout_sorties'       => round($sorties, 2),
            'periode_jours'      => $days,
            'conso_journaliere'  => round($consoJour, 2),
            'rotation'           => $valeurStock > 0 ? round($sorties / $valeurStock, 2) : 0.0,
            'couverture_jours'   => $consoJour > 0 ? round($valeurStock / $consoJour, 1) : null,
        ];
    }

    /** Taux de service et taux de rupture des commandes. */
    public static function serviceLevel(int $days = 90): array
    {
        $stats = Database::selectOne(
            "SELECT
                COUNT(DISTINCT so.id) AS commandes,
                COUNT(sol.id) AS lignes,
                SUM(CASE WHEN sol.qty_backordered > 0 THEN 1 ELSE 0 END) AS lignes_en_rupture,
                SUM(CASE WHEN sol.qty_shipped >= sol.qty_ordered THEN 1 ELSE 0 END) AS lignes_completes
             FROM sales_orders so
             JOIN sales_order_lines sol ON sol.sales_order_id = so.id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')",
            [':d' => $days]
        ) ?? [];

        $lignes = (int) ($stats['lignes'] ?? 0);
        $rupture = (int) ($stats['lignes_en_rupture'] ?? 0);

        return [
            'commandes'       => (int) ($stats['commandes'] ?? 0),
            'lignes'          => $lignes,
            'lignes_rupture'  => $rupture,
            'taux_rupture'    => pct_of($rupture, $lignes),
            'taux_service'    => $lignes > 0 ? round(100 - pct_of($rupture, $lignes), 2) : 100.0,
        ];
    }

    /** Précision moyenne des prévisions (MAPE inversé). */
    public static function forecastAccuracy(): ?float
    {
        $mape = Database::scalar(
            "SELECT AVG(error_pct) FROM demand_forecasts
             WHERE actual_qty IS NOT NULL AND error_pct IS NOT NULL
               AND forecast_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)"
        );

        if ($mape === null) {
            // Aucune prévision encore confrontée au réel : on l'estime
            // à partir de la variabilité observée des ventes.
            $cv = Database::scalar(
                "SELECT AVG(t.cv) FROM (
                    SELECT p.id,
                           STDDEV(COALESCE(v.qty,0)) / NULLIF(AVG(COALESCE(v.qty,0)),0) AS cv
                    FROM products p
                    LEFT JOIN (
                        SELECT sol.product_id, DATE(so.order_date) AS jour, SUM(sol.qty_ordered) AS qty
                        FROM sales_order_lines sol
                        JOIN sales_orders so ON so.id = sol.sales_order_id
                        WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
                        GROUP BY sol.product_id, DATE(so.order_date)
                    ) v ON v.product_id = p.id
                    GROUP BY p.id
                 ) t"
            );

            return $cv === null ? null : round(max(30, min(96, 92 - ((float) $cv * 45))), 1);
        }

        return round(max(0, 100 - (float) $mape), 1);
    }

    /**
     * Classification ABC / XYZ.
     *
     * ABC : contribution à la valeur consommée (Pareto 80 / 95 %).
     * XYZ : régularité de la demande via le coefficient de variation.
     */
    public static function classifyAbcXyz(int $historyDays = 180, bool $persist = true): array
    {
        $rows = Database::select(
            "SELECT p.id, p.sku, p.name,
                    COALESCE(SUM(sol.qty_ordered * sol.unit_cost),0) AS valeur_consommee,
                    COUNT(DISTINCT DATE(so.order_date)) AS jours_actifs,
                    COALESCE(SUM(sol.qty_ordered),0) AS quantite_totale,
                    STDDEV(sol.qty_ordered) AS ecart_type,
                    AVG(sol.qty_ordered) AS moyenne
             FROM products p
             LEFT JOIN sales_order_lines sol ON sol.product_id = p.id
             LEFT JOIN sales_orders so ON so.id = sol.sales_order_id
                  AND so.order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                  AND so.status NOT IN ('CANCELLED','DRAFT')
             WHERE p.is_active = 1 AND p.deleted_at IS NULL
             GROUP BY p.id, p.sku, p.name",
            [':d' => $historyDays]
        );

        if ($rows === []) {
            return ['classes' => [], 'resume' => []];
        }

        // --- ABC : tri par valeur décroissante, cumul en pourcentage ---
        usort($rows, static fn (array $a, array $b): int => (float) $b['valeur_consommee'] <=> (float) $a['valeur_consommee']);

        $totalValeur = array_sum(array_map(static fn (array $r): float => (float) $r['valeur_consommee'], $rows));
        $seuilA = (float) self::setting('abc.a_threshold', 80) / 100;
        $seuilB = (float) self::setting('abc.b_threshold', 95) / 100;

        $cumul = 0.0;
        $result = [];

        foreach ($rows as $row) {
            $valeur = (float) $row['valeur_consommee'];
            $cumul += $valeur;
            $part = $totalValeur > 0 ? $cumul / $totalValeur : 0;

            $abc = $valeur <= 0 ? 'C' : ($part <= $seuilA ? 'A' : ($part <= $seuilB ? 'B' : 'C'));

            // --- XYZ : coefficient de variation ---
            $moyenne = (float) ($row['moyenne'] ?? 0);
            $ecart   = (float) ($row['ecart_type'] ?? 0);
            $cv      = $moyenne > 0 ? $ecart / $moyenne : 0.0;

            $seuilX = (float) self::setting('xyz.x_threshold', 0.25);
            $seuilY = (float) self::setting('xyz.y_threshold', 0.5);

            // Une référence jamais vendue est par nature irrégulière
            $xyz = $valeur <= 0 ? 'Z' : ($cv < $seuilX ? 'X' : ($cv < $seuilY ? 'Y' : 'Z'));

            $result[] = [
                'product_id'        => (int) $row['id'],
                'sku'               => $row['sku'],
                'name'              => $row['name'],
                'valeur_consommee'  => round($valeur, 2),
                'part_valeur'       => pct_of($valeur, $totalValeur),
                'part_cumulee'      => round($part * 100, 2),
                'quantite_totale'   => round((float) $row['quantite_totale'], 2),
                'coefficient_variation' => round($cv, 4),
                'abc'               => $abc,
                'xyz'               => $xyz,
                'classe'            => $abc . $xyz,
                'strategie'         => self::strategyFor($abc . $xyz),
            ];
        }

        if ($persist) {
            self::persistAbcXyz($result);
        }

        // Résumé par croisement ABC / XYZ
        $croise = [];
        foreach ($result as $item) {
            $key = $item['classe'];
            $croise[$key]['classe']    = $key;
            $croise[$key]['references'] = ($croise[$key]['references'] ?? 0) + 1;
            $croise[$key]['valeur']     = ($croise[$key]['valeur'] ?? 0) + $item['valeur_consommee'];
            $croise[$key]['strategie']  = self::strategyFor($key);
        }
        ksort($croise);

        return [
            'classes' => $result,
            'resume'  => array_values($croise),
            'totaux'  => [
                'valeur_totale' => round($totalValeur, 2),
                'references'    => count($result),
                'periode_jours' => $historyDays,
            ],
        ];
    }

    /** Stratégie de gestion recommandée pour chaque croisement ABC / XYZ. */
    public static function strategyFor(string $classe): string
    {
        return match ($classe) {
            'AX' => 'Pilotage automatique : prévision fiable et stock tendu, réapprovisionnement régulier.',
            'AY' => 'Prévision fiable avec saisonnalité : stock de sécurité modéré et révisions périodiques.',
            'AZ' => 'Demande irrégulière sur forte valeur : privilégier la réactivité et un stock de sécurité élevé.',
            'BX' => 'Suivi standard : commandes groupées périodiques, contrôle mensuel.',
            'BY' => 'Suivi standard avec ajustement saisonnier du point de commande.',
            'BZ' => 'Surveillance renforcée : envisager un stock de sécurité majoré et des commandes plus fréquentes.',
            'CX' => 'Valeur faible et demande stable : commandes groupées espacées, peu de contrôles.',
            'CY' => 'Commande groupée périodique, contrôle semestriel.',
            'CZ' => 'Commande à la demande : éviter le stock, privilégier le sur-mesure ou le déstockage.',
            default => 'Classe non déterminée : vérifier l\'historique de ventes.',
        };
    }

    /** Enregistre les classes sur la fiche produit et historise un instantané. */
    private static function persistAbcXyz(array $classification): void
    {
        Database::transaction(static function () use ($classification): void {
            foreach ($classification as $item) {
                Database::update('products', [
                    'abc_class'     => $item['abc'],
                    'xyz_class'     => $item['xyz'],
                    'abc_xyz_class' => $item['classe'],
                ], 'id = :id', [':id' => $item['product_id']]);

                // Un seul instantané par produit et par jour : la contrainte
                // uq_kpi l'impose. Un second calcul le même jour doit donc
                // rafraîchir la valeur, pas échouer sur une violation d'unicité.
                Database::run(
                    'INSERT INTO kpi_snapshots
                        (snapshot_date, scope_type, scope_id, metric_code, metric_value, metric_unit, dimensions)
                     VALUES (:d, :scope, :sid, :code, :value, :unit, :dim)
                     ON DUPLICATE KEY UPDATE
                        metric_value = VALUES(metric_value),
                        metric_unit  = VALUES(metric_unit),
                        dimensions   = VALUES(dimensions)',
                    [
                        ':d'     => today(),
                        ':scope' => 'PRODUCT',
                        ':sid'   => (int) $item['product_id'],
                        ':code'  => 'abc_xyz_value',
                        ':value' => (float) $item['valeur_consommee'],
                        ':unit'  => 'EUR',
                        ':dim'   => json_encode([
                            'abc'    => $item['abc'],
                            'xyz'    => $item['xyz'],
                            'classe' => $item['classe'],
                        ], JSON_UNESCAPED_UNICODE),
                    ]
                );
            }
        });
    }

    // ==================================================================
    // ANALYSE DE RISQUE
    // ==================================================================

    /**
     * Risque de rupture : croise stock disponible, prévision de demande,
     * délai fournisseur et commandes en cours.
     *
     * Niveau : FAIBLE, MOYEN, ELEVE, RUPTURE_PROBABLE
     */    public static function stockoutRisk(int $limit = 100, ?int $warehouseId = null, ?int $categoryId = null): array
    {
        $rows = Database::select(
            "SELECT
                p.id, p.sku, p.name, p.cost_price, p.selling_price,
                p.lead_time_days, p.safety_stock, p.reorder_point, p.reorder_quantity,
                p.abc_class, p.xyz_class,
                COALESCE(SUM(a.qty_available),0) AS qty_available,
                COALESCE(SUM(a.qty_in_transit),0) AS qty_in_transit,
                COALESCE(SUM(a.qty_reserved),0) AS qty_reserved,
                COALESCE(SUM(a.stock_value),0) AS stock_value
             FROM products p
             LEFT JOIN v_stock_availability a ON a.product_id = p.id
                  AND (:wh IS NULL OR a.warehouse_id = :wh)
             WHERE p.is_active = 1 AND p.deleted_at IS NULL
               AND (:cat IS NULL OR p.category_id = :cat)
             GROUP BY p.id, p.sku, p.name, p.cost_price, p.selling_price, p.lead_time_days, p.safety_stock, p.reorder_point, p.reorder_quantity, p.abc_class, p.xyz_class",
            [':wh' => $warehouseId, ':cat' => $categoryId]
        );

        // Consommation moyenne journalière sur 90 jours, par produit
        $conso = [];
        foreach (Database::select(
            "SELECT sol.product_id, SUM(sol.qty_ordered) AS qty, COUNT(DISTINCT DATE(so.order_date)) AS jours
             FROM sales_order_lines sol
             JOIN sales_orders so ON so.id = sol.sales_order_id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY sol.product_id"
        ) as $row) {
            $conso[(int) $row['product_id']] = [
                'qty'   => (float) $row['qty'],
                'jours' => max(1, (int) $row['jours']),
            ];
        }

        // Prévision à 7 jours, par produit
        $previsions = [];
        foreach (Database::select(
            'SELECT product_id, SUM(forecast_qty) AS qty, AVG(confidence) AS confiance
             FROM demand_forecasts
             WHERE forecast_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
             GROUP BY product_id'
        ) as $row) {
            $previsions[(int) $row['product_id']] = [
                'qty'      => (float) $row['qty'],
                'confiance' => (float) $row['confiance'],
            ];
        }

        // Commandes fournisseurs en cours
        $enCours = [];
        foreach (Database::select(
            "SELECT pol.product_id, SUM(pol.qty_ordered - pol.qty_received) AS qty
             FROM purchase_order_lines pol
             JOIN purchase_orders po ON po.id = pol.purchase_order_id
             WHERE po.status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')
             GROUP BY pol.product_id"
        ) as $row) {
            $enCours[(int) $row['product_id']] = (float) $row['qty'];
        }

        $results = [];

        foreach ($rows as $row) {
            $productId = (int) $row['id'];
            $stock     = max(0.0, (float) $row['qty_available']);

            // Demande journalière : moyenne historique, corrigée par la prévision
            $historique = $conso[$productId] ?? ['qty' => 0.0, 'jours' => 90];
            $demandeJour = $historique['jours'] > 0 ? $historique['qty'] / $historique['jours'] : 0.0;

            if (isset($previsions[$productId]) && $previsions[$productId]['qty'] > 0) {
                $demandeJour = max($demandeJour * 0.4, $previsions[$productId]['qty'] / 14 * 0.6);
            }

            if ($demandeJour <= 0) {
                continue; // produit sans mouvement : le risque de rupture ne s'applique pas
            }

            $leadTime    = max(1, (int) $row['lead_time_days']);
            $safetyStock = (float) $row['safety_stock'];

            // Couverture en jours du stock disponible
            $couverture = $stock / $demandeJour;

            // Demande pendant le délai d'approvisionnement
            $demandeLeadTime = $demandeJour * $leadTime;

            // Stock projeté à l'arrivée de la prochaine commande
            $projete = $stock + (float) $row['qty_in_transit'] + ($enCours[$productId] ?? 0.0) - $demandeLeadTime;

            // Probabilité de rupture (heuristique bornée)
            $probabilite = 0.0;
            if ($stock <= 0) {
                $probabilite = 98.0;
            } else {
                $ratio = $couverture / max(1, $leadTime);
                $probabilite = match (true) {
                    $ratio < 0.4 => 88.0,
                    $ratio < 0.7 => 70.0,
                    $ratio < 1.0 => 52.0,
                    $ratio < 1.5 => 32.0,
                    $ratio < 2.5 => 16.0,
                    default      => 5.0,
                };
                // Ajustements : stock de sécurité non couvert, XYZ défavorable
                if ($projete < $safetyStock) {
                    $probabilite = min(97.0, $probabilite + 12);
                }
                if ($row['xyz_class'] === 'Z') {
                    $probabilite = min(97.0, $probabilite + 8);
                }
                if ((float) $row['qty_in_transit'] > 0) {
                    $probabilite = max(2.0, $probabilite - 15);
                }
                if ((float) $row['qty_reserved'] > 0) {
                    $probabilite = min(97.0, $probabilite + 6);
                }
            }

            $niveau = match (true) {
                $stock <= 0        => 'RUPTURE_PROBABLE',
                $probabilite >= 70 => 'RUPTURE_PROBABLE',
                $probabilite >= 42 => 'ELEVE',
                $probabilite >= 22 => 'MOYEN',
                default            => 'FAIBLE',
            };

            // Quantité recommandée pour couvrir le délai + un cycle
            $qteRecommandee = max(
                0,
                (int) ceil(($demandeLeadTime + ($demandeJour * 30) + $safetyStock) - ($stock + (float) $row['qty_in_transit'] + ($enCours[$productId] ?? 0.0)))
            );

            $results[] = [
                'product_id'        => $productId,
                'sku'               => $row['sku'],
                'name'              => $row['name'],
                'abc_class'         => $row['abc_class'],
                'xyz_class'         => $row['xyz_class'],
                'stock_disponible'  => round($stock, 2),
                'stock_en_transit'  => round((float) $row['qty_in_transit'], 2),
                'en_commande'       => round($enCours[$productId] ?? 0.0, 2),
                'reserve'           => round((float) $row['qty_reserved'], 2),
                'demande_journaliere' => round($demandeJour, 3),
                'delai_fournisseur' => $leadTime,
                'stock_securite'    => $safetyStock,
                'couverture_jours'  => round($couverture, 1),
                'stock_projete'     => round($projete, 2),
                'probabilite'       => round($probabilite, 1),
                'niveau_risque'     => $niveau,
                'valeur_stock'      => round((float) $row['stock_value'], 2),
                'valeur_en_risque'  => round($stock * (float) $row['selling_price'], 2),
                'quantite_recommandee' => $qteRecommandee,
                'justification'     => self::explainRisk($niveau, $couverture, $leadTime, $safetyStock, $demandeLeadTime, $stock),
            ];
        }

        usort($results, static fn (array $a, array $b): int => $b['probabilite'] <=> $a['probabilite']);

        return array_slice($results, 0, $limit);
    }

    /** Génère l'explication textuelle du risque (explicabilité IA). */
    private static function explainRisk(
        string $niveau,
        float $couverture,
        int $leadTime,
        float $safetyStock,
        float $demandeLeadTime,
        float $stock
    ): string {
        $parts = [];

        $parts[] = sprintf(
            'Le stock disponible couvre %.1f jour(s) de consommation, contre un délai d\'approvisionnement de %d jour(s).',
            $couverture,
            $leadTime
        );

        $parts[] = sprintf(
            'La demande prévue sur le délai fournisseur est de %s unité(s) pour %s en stock.',
            qty($demandeLeadTime),
            qty($stock)
        );

        if ($stock < $safetyStock) {
            $parts[] = 'Le stock de sécurité de ' . qty($safetyStock) . ' n\'est pas couvert.';
        }

        $parts[] = match ($niveau) {
            'RUPTURE_PROBABLE' => 'Conclusion : la rupture est probable à court terme, un réapprovisionnement urgent est nécessaire.',
            'ELEVE'  => 'Conclusion : risque élevé, planifier un réapprovisionnement dès maintenant.',
            'MOYEN'  => 'Conclusion : risque modéré, surveiller l\'évolution de la consommation.',
            default  => 'Conclusion : situation maîtrisée sur l\'horizon analysé.',
        };

        return implode(' ', $parts);
    }

    /**
     * Risque de surstock : stock excédentaire par rapport à la demande
     * et au stock maximum, avec évaluation de la valeur immobilisée.
     */
    public static function overstockRisk(int $limit = 100, ?int $warehouseId = null, ?int $categoryId = null): array
    {
        $rows = Database::select(
            "SELECT p.id, p.sku, p.name, p.cost_price, p.selling_price, p.max_stock,
                    p.abc_class, p.xyz_class, p.is_perishable, p.shelf_life_days,
                    COALESCE(SUM(a.qty_on_hand),0) AS qty_on_hand,
                    COALESCE(SUM(a.qty_available),0) AS qty_available,
                    COALESCE(SUM(a.stock_value),0) AS stock_value,
                    MAX(a.last_movement_at) AS dernier_mouvement
             FROM products p
             JOIN v_stock_availability a ON a.product_id = p.id
                  AND (:wh IS NULL OR a.warehouse_id = :wh)
             WHERE p.is_active = 1 AND a.qty_on_hand > 0
               AND (:cat IS NULL OR p.category_id = :cat)
             GROUP BY p.id, p.sku, p.name, p.cost_price, p.selling_price, p.max_stock,
                      p.abc_class, p.xyz_class, p.is_perishable, p.shelf_life_days",
            [':wh' => $warehouseId, ':cat' => $categoryId]
        );

        $conso = [];
        foreach (Database::select(
            "SELECT sol.product_id, SUM(sol.qty_ordered) AS qty
             FROM sales_order_lines sol
             JOIN sales_orders so ON so.id = sol.sales_order_id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
             GROUP BY sol.product_id"
        ) as $row) {
            $conso[(int) $row['product_id']] = (float) $row['qty'];
        }

        $results = [];

        foreach ($rows as $row) {
            $productId = (int) $row['id'];
            $demandeJour = isset($conso[$productId]) ? $conso[$productId] / 90 : 0.0;

            if ($demandeJour <= 0) {
                $demandeJour = 0.001; // évite la division par zéro, signale un stock dormant
            }

            $stock      = (float) $row['qty_available'];
            $couverture = $stock / $demandeJour;
            $maxStock   = (float) $row['max_stock'];

            $excedent = $maxStock > 0
                ? max(0.0, $stock - $maxStock)
                : max(0.0, $stock - ($demandeJour * 60));

            // Détection : dépassement du maximum ou couverture excessive
            if ($excedent <= 0 && $couverture < 90) {
                continue;
            }

            $joursImmobilises = $row['dernier_mouvement'] === null
                ? null
                : (int) floor((time() - strtotime((string) $row['dernier_mouvement'])) / 86400);

            $niveau = match (true) {
                $couverture > 365 || ($joursImmobilises !== null && $joursImmobilises > 180) => 'CRITIQUE',
                $couverture > 180 => 'ELEVE',
                $couverture > 120 => 'MOYEN',
                default           => 'FAIBLE',
            };

            // Risque d'expiration accru pour les produits périssables
            $risqueExpiration = (int) $row['is_perishable'] === 1 && $couverture > ((int) ($row['shelf_life_days'] ?? 180) * 0.6);

            $results[] = [
                'product_id'           => $productId,
                'sku'                  => $row['sku'],
                'name'                 => $row['name'],
                'abc_class'            => $row['abc_class'],
                'xyz_class'            => $row['xyz_class'],
                'qty_disponible'       => round($stock, 2),
                'stock_max'            => round($maxStock, 2),
                'excedent'             => round($excedent, 2),
                'couverture_jours'     => round($couverture, 1),
                'valeur_immobilisee'   => round($excedent * (float) $row['cost_price'], 2),
                'valeur_totale_stock'  => round((float) $row['stock_value'], 2),
                'dernier_mouvement'    => $row['dernier_mouvement'],
                'jours_sans_mouvement' => $joursImmobilises,
                'niveau_risque'        => $niveau,
                'risque_expiration'    => $risqueExpiration,
                'capital_immobilise_estime' => round($excedent * (float) $row['cost_price'], 2),
                'justification'        => sprintf(
                    'Stock disponible de %s unité(s) pour une consommation moyenne de %s unité(s)/jour, soit %.0f jours de couverture%s. Excédent estimé : %s unité(s), représentant %s de capital immobilisé.',
                    qty($stock),
                    qty(round($demandeJour, 3)),
                    $couverture,
                    $joursImmobilises !== null ? " et aucun mouvement depuis {$joursImmobilises} jours" : '',
                    qty($excedent),
                    money($excedent * (float) $row['cost_price'])
                ),
            ];
        }

        usort($results, static fn (array $a, array $b): int => $b['valeur_immobilisee'] <=> $a['valeur_immobilisee']);

        return array_slice($results, 0, $limit);
    }

    /** Analyse des expirations et de la valeur en risque. */
    public static function expiryAnalysis(int $days = 60): array
    {
        return [
            'lots' => Database::select(
                "SELECT e.lot_id, e.lot_number, e.expiry_date, e.days_to_expiry,
                        e.sku, e.product_name, e.warehouse_id, e.qty_on_hand, e.value_at_risk
                 FROM v_expiring_stock e
                 WHERE e.days_to_expiry <= :d
                 ORDER BY e.days_to_expiry",
                [':d' => $days]
            ),
            'totaux' => Database::selectOne(
                "SELECT
                    COUNT(*) AS lots,
                    SUM(CASE WHEN days_to_expiry < 0 THEN 1 ELSE 0 END) AS lots_expires,
                    SUM(CASE WHEN days_to_expiry BETWEEN 0 AND 7 THEN 1 ELSE 0 END) AS lots_semaine,
                    SUM(CASE WHEN days_to_expiry BETWEEN 8 AND 30 THEN 1 ELSE 0 END) AS lots_mois,
                    COALESCE(SUM(value_at_risk),0) AS valeur_totale,
                    COALESCE(SUM(CASE WHEN days_to_expiry < 0 THEN value_at_risk ELSE 0 END),0) AS valeur_perdue
                 FROM v_expiring_stock WHERE days_to_expiry <= :d",
                [':d' => $days]
            ),
        ];
    }

    /** Performance des entrepôts : activité, densité, précision d'inventaire. */
    public static function warehousePerformance(?string $from = null, ?string $to = null): array
    {
        $from = $from ?? date('Y-m-d', strtotime('-90 days'));
        $to   = $to ?? today();

        return Database::select(
            "SELECT w.id, w.code, w.name, w.warehouse_type,
                    COUNT(DISTINCT m.id) AS mouvements,
                    COALESCE(SUM(CASE WHEN m.direction='IN' THEN m.quantity END),0) AS entrees,
                    COALESCE(SUM(CASE WHEN m.direction='OUT' THEN m.quantity END),0) AS sorties,
                    COUNT(DISTINCT m.product_id) AS references_traitees,
                    COALESCE(SUM(m.total_cost),0) AS valeur_traitee,
                    (SELECT COUNT(*) FROM locations l WHERE l.warehouse_id = w.id AND l.is_active = 1) AS emplacements,
                    (SELECT COUNT(*) FROM stock_items si WHERE si.warehouse_id = w.id AND si.qty_on_hand > 0) AS emplacements_occupes,
                    (SELECT AVG(i.accuracy_rate) FROM inventories i WHERE i.warehouse_id = w.id AND i.status = 'VALIDATED') AS precision_inventaire,
                    (SELECT COALESCE(SUM(si.qty_on_hand * si.unit_cost),0) FROM stock_items si WHERE si.warehouse_id = w.id) AS valeur_stock
             FROM warehouses w
             LEFT JOIN stock_movements m ON (m.from_warehouse_id = w.id OR m.to_warehouse_id = w.id)
                  AND m.performed_at BETWEEN :from AND :to
             WHERE w.is_active = 1 AND w.deleted_at IS NULL
             GROUP BY w.id, w.code, w.name, w.warehouse_type
             ORDER BY mouvements DESC",
            [':from' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']
        );
    }

    /** Top produits par chiffre d'affaires, marge ou rotation. */
    public static function topProducts(string $metric = 'ca', int $days = 90, int $limit = 20): array
    {
        $orderBy = match ($metric) {
            'marge'     => 'marge DESC',
            'rotation'  => 'quantite DESC',
            'rentabilite' => 'taux_marge DESC',
            default     => 'ca DESC',
        };

        return Database::select(
            "SELECT p.id, p.sku, p.name,
                    COALESCE(c.name,'Non classé') AS categorie,
                    COALESCE(b.name,'—') AS marque,
                    p.abc_class, p.xyz_class,
                    COUNT(DISTINCT so.id) AS commandes,
                    SUM(sol.qty_ordered) AS quantite,
                    SUM(sol.line_total) AS ca,
                    SUM(sol.margin_amount) AS marge,
                    ROUND(SUM(sol.margin_amount) / NULLIF(SUM(sol.line_total),0) * 100, 1) AS taux_marge
             FROM products p
             JOIN sales_order_lines sol ON sol.product_id = p.id
             JOIN sales_orders so ON so.id = sol.sales_order_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY p.id, p.sku, p.name, c.name, b.name, p.abc_class, p.xyz_class
             ORDER BY {$orderBy}
             LIMIT " . max(1, min($limit, 200)),
            [':d' => $days]
        );
    }

    /** Analyse des retours par motif. */
    public static function returnAnalysis(int $days = 180): array
    {
        $byReason = Database::select(
            "SELECT return_reason AS motif,
                    COUNT(*) AS retours,
                    COALESCE(SUM(total_qty),0) AS quantite,
                    COALESCE(SUM(total_value),0) AS valeur,
                    ROUND(AVG(DATEDIFF(processed_at, requested_at)), 1) AS cycle_moyen_jours
             FROM customer_returns
             WHERE requested_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
             GROUP BY return_reason
             ORDER BY retours DESC",
            [':d' => $days]
        );

        $total = array_sum(array_column($byReason, 'retours'));

        foreach ($byReason as &$row) {
            $row['part'] = pct_of((float) $row['retours'], (float) $total);
        }
        unset($row);

        return [
            'par_motif'  => $byReason,
            'par_produit' => Database::select(
                "SELECT p.id, p.sku, p.name, COUNT(crl.id) AS retours, COALESCE(SUM(crl.qty_received),0) AS quantite
                 FROM customer_return_lines crl
                 JOIN customer_returns cr ON cr.id = crl.return_id
                 JOIN products p ON p.id = crl.product_id
                 WHERE cr.requested_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY p.id, p.sku, p.name
                 ORDER BY retours DESC LIMIT 15",
                [':d' => $days]
            ),
            'par_resolution' => Database::select(
                "SELECT resolution, COUNT(*) AS total
                 FROM customer_returns
                 WHERE requested_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY resolution ORDER BY total DESC",
                [':d' => $days]
            ),
            'taux_retour' => self::returnRate($days),
        ];
    }

    /** Taux de retour : part des lignes commandées qui reviennent. */
    public static function returnRate(int $days = 180): array
    {
        $stats = Database::selectOne(
            "SELECT
                (SELECT COALESCE(SUM(qty_ordered),0) FROM sales_order_lines sol
                 JOIN sales_orders so ON so.id = sol.sales_order_id
                 WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL :days_vendu DAY)) AS vendu,
                (SELECT COALESCE(SUM(qty_requested),0) FROM customer_return_lines crl
                 JOIN customer_returns cr ON cr.id = crl.return_id
                 WHERE cr.requested_at >= DATE_SUB(CURDATE(), INTERVAL :days_retour DAY)) AS retourne",
            [':days_vendu' => $days, ':days_retour' => $days]
        ) ?? ['vendu' => 0, 'retourne' => 0];

        $vendu = (float) $stats['vendu'];
        $retourne = (float) $stats['retourne'];

        return [
            'quantite_vendue'   => round($vendu, 2),
            'quantite_retournee' => round($retourne, 2),
            'taux_retour'       => pct_of($retourne, $vendu, 2),
        ];
    }

    // ==================================================================
    // INSTANTANÉS & EXPORT
    // ==================================================================

    /** Enregistre les indicateurs du jour pour construire l'historique de tendance. */
    public static function snapshotKpis(): int
    {
        $kpis = self::kpis();
        $metrics = [
            'stock_value'        => [$kpis['valeur_stock'], 'EUR'],
            'stock_ruptures'     => [$kpis['references_en_rupture'], 'count'],
            'stock_low'          => [$kpis['references_sous_seuil'], 'count'],
            'stock_overstock'    => [$kpis['references_surstock'], 'count'],
            'sales_30d'          => [$kpis['ca_30j'], 'EUR'],
            'margin_30d'         => [$kpis['marge_30j'], 'EUR'],
            'turnover_90d'       => [$kpis['rotation_stock'], 'ratio'],
            'coverage_days'      => [$kpis['couverture_jours'] ?? 0, 'days'],
            'service_level'      => [$kpis['taux_service'], '%'],
            'stockout_rate'      => [$kpis['taux_rupture'], '%'],
            'alerts_critical'    => [$kpis['alertes_critiques'], 'count'],
        ];

        $count = 0;
        foreach ($metrics as $code => [$value, $unit]) {
            Database::run(
                'INSERT INTO kpi_snapshots (snapshot_date, scope_type, scope_id, metric_code, metric_value, metric_unit)
                 VALUES (:d, :scope, NULL, :code, :value, :unit)
                 ON DUPLICATE KEY UPDATE metric_value = VALUES(metric_value), metric_unit = VALUES(metric_unit)',
                [
                    ':d'     => today(),
                    ':scope' => 'GLOBAL',
                    ':code'  => $code,
                    ':value' => (float) $value,
                    ':unit'  => $unit,
                ]
            );
            $count++;
        }

        return $count;
    }

    /** Lecture d'un paramètre d'analyse (table settings). */
    private static function setting(string $key, mixed $default = null): mixed
    {
        $value = Database::scalar('SELECT setting_value FROM settings WHERE setting_key = :k', [':k' => $key]);
        return $value === null ? $default : $value;
    }
}
