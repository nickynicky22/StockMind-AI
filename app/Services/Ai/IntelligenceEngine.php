<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Reference;
use App\Services\AnalyticsService;

/**
 * IntelligenceEngine — moteur analytique local de la plateforme.
 *
 * Ce moteur fonctionne SANS aucun service externe. Il constitue :
 *   1. la couche de secours du copilote lorsque Gemini est indisponible ;
 *   2. la base des futurs modèles propriétaires (mêmes entrées, mêmes sorties,
 *      remplaçables par des modèles Python entraînés sur les données métier).
 *
 * Modèles implémentés :
 *   - Prévision de demande : moyenne mobile pondérée + tendance + saisonnalité
 *     (lissage de Holt en version simplifiée, sans dépendance statistique).
 *   - Détection d'anomalies : z-score sur fenêtre glissante et écart interquartile.
 *   - Risque de rupture / surstock : modèle de couverture et point de commande.
 *   - Recommandations : moteur de règles explicables.
 *   - Simulation « what-if » : propagation d'un choc sur les flux.
 */
final class IntelligenceEngine
{
    public const MIN_OBSERVATIONS = 14;

    // ==================================================================
    // PRÉVISION DE LA DEMANDE
    // ==================================================================

    /**
     * Produit les prévisions de demande d'un produit.
     *
     * Le modèle combine :
     *   - une base : moyenne mobile pondérée des 28 derniers jours ;
     *   - une tendance : ratio entre la seconde et la première moitié des 90 derniers jours ;
     *   - une saisonnalité : indice mensuel calculé sur l'historique ;
     *   - la confiance : inverse du coefficient de variation.
     *
     * @param int $horizonDays Nombre de jours à projeter
     * @param int $granularity 1 = jour, 7 = semaine, 30 = mois
     */
    public static function forecastProduct(int $productId, int $horizonDays = 30, int $granularity = 7): array
    {
        $history = self::demandSeries($productId, 540);

        if (count($history) < self::MIN_OBSERVATIONS) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'Historique insuffisant : %d observation(s) disponible(s), %d requises pour produire une prévision fiable.',
                    count($history),
                    self::MIN_OBSERVATIONS
                ),
                'product_id' => $productId,
            ];
        }

        $values = array_column($history, 'qty');
        $n      = count($values);

        // --- Base : moyenne mobile pondérée (les jours récents pèsent davantage) ---
        $window = array_slice($values, -28);
        $weightedSum = 0.0;
        $weightTotal = 0.0;
        foreach ($window as $index => $value) {
            $weight = $index + 1;
            $weightedSum += $value * $weight;
            $weightTotal += $weight;
        }
        $baseline = $weightTotal > 0 ? $weightedSum / $weightTotal : 0.0;

        // --- Tendance ---
        $trendWindow = array_slice($values, -90);
        $trend = 1.0;
        $half = (int) floor(count($trendWindow) / 2);
        if ($half >= 7) {
            $firstHalf = array_sum(array_slice($trendWindow, 0, $half)) / $half;
            $secondHalf = array_sum(array_slice($trendWindow, $half)) / (count($trendWindow) - $half);
            if ($firstHalf > 0) {
                $trend = max(0.55, min(1.75, $secondHalf / $firstHalf));
            }
        }

        // --- Saisonnalité mensuelle ---
        $seasonality = self::monthlySeasonality($history);

        // --- Variabilité ---
        $mean = array_sum($values) / $n;
        $variance = 0.0;
        foreach ($values as $value) {
            $variance += ($value - $mean) ** 2;
        }
        $stdDev = sqrt($variance / $n);
        $cv     = $mean > 0 ? $stdDev / $mean : 1.0;

        $confidence = round(max(30.0, min(97.0, 95.0 - ($cv * 55))), 2);

        // --- Projection ---
        $intervals = (int) ceil($horizonDays / max(1, $granularity));
        $projections = [];
        $cumulative  = 0.0;

        for ($i = 1; $i <= $intervals; $i++) {
            $targetTs   = strtotime("+" . ($i * $granularity) . ' days');
            $monthIndex = (int) date('n', $targetTs);
            $seasonal   = $seasonality[$monthIndex] ?? 1.0;

            // Décroissance progressive de l'effet de tendance sur l'horizon
            $trendWeight = 1 + (($trend - 1) * max(0.2, 1 - ($i / ($intervals + 4))));

            $dailyQty    = $baseline * $trendWeight * $seasonal;
            $periodQty   = round($dailyQty * $granularity, 2);

            // Intervalle de confiance élargi à mesure que l'horizon s'allonge
            $spread = max(0.12, $cv * 0.8) * (1 + ($i / $intervals) * 0.6);

            $projections[] = [
                'date'            => date('Y-m-d', $targetTs),
                'quantite_prevue' => $periodQty,
                'borne_basse'     => round($periodQty * (1 - $spread), 2),
                'borne_haute'     => round($periodQty * (1 + $spread), 2),
                'facteur_tendance' => round($trendWeight, 4),
                'facteur_saison'  => round($seasonal, 4),
                'confiance'       => max(25.0, round($confidence - ($i * 1.5), 2)),
            ];

            $cumulative += $periodQty;
        }

        return [
            'ok'         => true,
            'product_id' => $productId,
            'historique' => [
                'observations'   => $n,
                'debut'          => $history[0]['date'],
                'fin'            => $history[$n - 1]['date'],
                'moyenne_jour'   => round($mean, 3),
                'ecart_type'     => round($stdDev, 3),
                'coefficient_variation' => round($cv, 4),
                'classe_xyz'     => $cv < 0.25 ? 'X' : ($cv < 0.5 ? 'Y' : 'Z'),
            ],
            'modele' => [
                'methode'         => $cv < 0.25 ? 'EXPONENTIAL_SMOOTHING' : 'MOVING_AVERAGE',
                'base_journaliere' => round($baseline, 3),
                'tendance'        => round($trend, 4),
                'saisonnalite'    => $seasonality,
                'confiance'       => $confidence,
            ],
            'previsions'   => $projections,
            'total_prevu'  => round($cumulative, 2),
            'explication'  => sprintf(
                'Modèle %s : moyenne pondérée de %s unité(s)/jour sur 28 jours, tendance %.0f %%, coefficient de variation de %.2f (classe %s), confiance %.0f %%.',
                $cv < 0.25 ? 'de lissage exponentiel' : 'de moyenne mobile',
                qty(round($baseline, 2)),
                ($trend - 1) * 100,
                $cv,
                $cv < 0.25 ? 'X (demande stable)' : ($cv < 0.5 ? 'Y (demande variable)' : 'Z (demande irrégulière)'),
                $confidence
            ),
        ];
    }

    /** Série journalière de la demande réelle d'un produit. */
    public static function demandSeries(int $productId, int $days = 365): array
    {
        $rows = Database::select(
            "SELECT DATE(so.order_date) AS date, SUM(sol.qty_ordered) AS qty
             FROM sales_order_lines sol
             JOIN sales_orders so ON so.id = sol.sales_order_id
             WHERE sol.product_id = :pid
               AND so.order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY DATE(so.order_date)
             ORDER BY date",
            [':pid' => $productId, ':d' => $days]
        );

        // Comble les jours sans vente à zéro : indispensable pour une série continue
        $series = [];
        $byDate = [];
        foreach ($rows as $row) {
            $byDate[(string) $row['date']] = (float) $row['qty'];
        }

        for ($i = $days; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = ['date' => $date, 'qty' => $byDate[$date] ?? 0.0];
        }

        return $series;
    }

    /** Indice de saisonnalité par mois de l'année (1.0 = mois moyen). */
    public static function monthlySeasonality(array $history): array
    {
        $byMonth = [];
        foreach ($history as $point) {
            $month = (int) date('n', strtotime((string) $point['date']));
            $byMonth[$month]['sum'] = ($byMonth[$month]['sum'] ?? 0) + (float) $point['qty'];
            $byMonth[$month]['count'] = ($byMonth[$month]['count'] ?? 0) + 1;
        }

        $averages = [];
        foreach ($byMonth as $month => $data) {
            $averages[$month] = $data['count'] > 0 ? $data['sum'] / $data['count'] : 0.0;
        }

        $globalMean = $averages === [] ? 0.0 : array_sum($averages) / count($averages);
        if ($globalMean <= 0) {
            return array_fill(1, 12, 1.0);
        }

        $indices = [];
        for ($month = 1; $month <= 12; $month++) {
            $value = $averages[$month] ?? $globalMean;
            // Bornage pour éviter des coefficients aberrants sur faible historique
            $indices[$month] = round(max(0.55, min(1.85, $value / $globalMean)), 4);
        }

        return $indices;
    }

    /** Calcule et enregistre les prévisions persistées d'un lot de produits. */
    public static function persistForecasts(?int $productId = null, int $limit = 200): array
    {
        $products = $productId !== null
            ? Database::select('SELECT id, sku FROM products WHERE id = :id', [':id' => $productId])
            : Database::select(
                "SELECT p.id, p.sku
                 FROM products p
                 WHERE p.is_active = 1 AND p.deleted_at IS NULL
                   AND EXISTS (
                       SELECT 1 FROM sales_order_lines sol
                       JOIN sales_orders so ON so.id = sol.sales_order_id
                       WHERE sol.product_id = p.id
                         AND so.order_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
                   )
                 ORDER BY p.id
                 LIMIT " . max(1, min($limit, 1000))
            );

        $created = 0;

        foreach ($products as $product) {
            $forecast = self::forecastProduct((int) $product['id'], 56, 7);
            if (!($forecast['ok'] ?? false)) {
                continue;
            }

            foreach ($forecast['previsions'] as $index => $projection) {
                Database::run(
                    'INSERT INTO demand_forecasts
                        (product_id, warehouse_id, forecast_date, horizon_days, period_granularity,
                         forecast_qty, lower_bound, upper_bound, confidence, baseline_qty,
                         trend_factor, seasonality_factor, promo_factor, method, model_version, generated_by)
                     VALUES
                        (:pid, NULL, :fdate, 7, "WEEK",
                         :qty, :low, :high, :conf, :base,
                         :trend, :season, 1.0, :method, "1.0-engine", "SYSTEM")
                     ON DUPLICATE KEY UPDATE
                        forecast_qty = VALUES(forecast_qty),
                        lower_bound  = VALUES(lower_bound),
                        upper_bound  = VALUES(upper_bound),
                        confidence   = VALUES(confidence),
                        baseline_qty = VALUES(baseline_qty),
                        trend_factor = VALUES(trend_factor),
                        seasonality_factor = VALUES(seasonality_factor),
                        method       = VALUES(method)',
                    [
                        ':pid'    => (int) $product['id'],
                        ':fdate'  => $projection['date'],
                        ':qty'    => $projection['quantite_prevue'],
                        ':low'    => $projection['borne_basse'],
                        ':high'   => $projection['borne_haute'],
                        ':conf'   => $projection['confiance'],
                        ':base'   => $forecast['modele']['base_journaliere'] * 7,
                        ':trend'  => $forecast['modele']['tendance'],
                        ':season' => $projection['facteur_saison'],
                        ':method' => $forecast['modele']['methode'],
                    ]
                );
                $created++;
            }
        }

        EventBus::emit('FORECAST_UPDATED', [
            'products'    => count($products),
            'projections' => $created,
            'engine'      => 'local',
        ], 'demand_forecasts', null, 'INFO');

        return ['produits' => count($products), 'previsions' => $created];
    }

    // ==================================================================
    // DÉTECTION D'ANOMALIES
    // ==================================================================

    /**
     * Détecte les anomalies statistiques sur les séries de ventes.
     * Méthode : z-score sur fenêtre glissante de 60 jours.
     */
    public static function detectSalesAnomalies(int $limit = 100): array
    {
        $rows = Database::select(
            "SELECT sol.product_id, DATE(so.order_date) AS jour, SUM(sol.qty_ordered) AS qty
             FROM sales_order_lines sol
             JOIN sales_orders so ON so.id = sol.sales_order_id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY sol.product_id, DATE(so.order_date)
             ORDER BY sol.product_id, jour"
        );

        $series = [];
        foreach ($rows as $row) {
            $series[(int) $row['product_id']][] = ['date' => (string) $row['jour'], 'qty' => (float) $row['qty']];
        }

        $anomalies = [];

        foreach ($series as $productId => $points) {
            if (count($points) < 20) {
                continue;
            }

            $values = array_column($points, 'qty');
            $n = count($values);

            // Statistiques globales robustes : médiane et écart interquartile
            $sorted = $values;
            sort($sorted);
            $q1 = $sorted[(int) floor($n * 0.25)];
            $q3 = $sorted[(int) floor($n * 0.75)];
            $iqr = max(0.0, $q3 - $q1);
            $median = $sorted[(int) floor($n / 2)];

            $mean = array_sum($values) / $n;
            $variance = 0.0;
            foreach ($values as $value) {
                $variance += ($value - $mean) ** 2;
            }
            $stdDev = sqrt($variance / $n);

            if ($stdDev <= 0) {
                continue;
            }

            // Analyse des 30 derniers points uniquement
            $recent = array_slice($points, -30);

            foreach ($recent as $point) {
                $zScore = ($point['qty'] - $mean) / $stdDev;

                // Seuils : 2,5 écarts-types, avec confirmation par l'IQR
                $isHigh = $zScore > 2.5 && $point['qty'] > $q3 + (1.5 * $iqr);
                $isLow  = $zScore < -2.5 && $point['qty'] < $q1 - (1.5 * $iqr);

                if (!$isHigh && !$isLow) {
                    continue;
                }

                $product = Database::selectOne(
                    'SELECT id, sku, name FROM products WHERE id = :id',
                    [':id' => $productId]
                );
                if ($product === null) {
                    continue;
                }

                $deviation = $mean > 0 ? round(abs($point['qty'] - $mean) / $mean * 100, 2) : 0;

                $anomalies[] = [
                    'type'          => $isHigh ? 'SALES_SPIKE' : 'SALES_DROP',
                    'product_id'    => $productId,
                    'sku'           => $product['sku'],
                    'name'          => $product['name'],
                    'date'          => $point['date'],
                    'valeur'        => round($point['qty'], 2),
                    'moyenne'       => round($mean, 2),
                    'mediane'       => round($median, 2),
                    'ecart_type'    => round($stdDev, 3),
                    'z_score'       => round($zScore, 4),
                    'iqr'           => round($iqr, 3),
                    'deviation_pct' => $deviation,
                    'severite'      => match (true) {
                        abs($zScore) > 4.5 => 'CRITICAL',
                        abs($zScore) > 3.5 => 'HIGH',
                        abs($zScore) > 3.0 => 'MEDIUM',
                        default            => 'LOW',
                    },
                    'methode'       => 'ZSCORE',
                    'explication'   => sprintf(
                        '%s de %s unités le %s contre une moyenne de %s (z-score %.2f, écart-type %s). L\'écart dépasse le seuil statistique de 2,5 écarts-types et sort de la zone interquartile.',
                        $isHigh ? 'Pic de ventes' : 'Chute de ventes',
                        qty($point['qty']),
                        date('d/m/Y', strtotime((string) $point['date'])),
                        qty(round($mean, 2)),
                        $zScore,
                        qty(round($stdDev, 2))
                    ),
                ];
            }
        }

        usort($anomalies, static fn (array $a, array $b): int => abs($b['z_score']) <=> abs($a['z_score']));

        return array_slice($anomalies, 0, $limit);
    }

    /** Détecte les écarts d'inventaire significatifs. */
    public static function detectInventoryAnomalies(int $limit = 50): array
    {
        return Database::select(
            "SELECT il.id, il.inventory_id, i.reference AS inventory_reference, i.warehouse_id,
                    w.code AS warehouse_code,
                    il.product_id, p.sku, p.name AS product_name,
                    il.qty_expected, il.qty_counted, il.variance, il.variance_pct, il.variance_value,
                    il.counted_at, il.counted_by, u.username AS compteur
             FROM inventory_lines il
             JOIN inventories i ON i.id = il.inventory_id
             JOIN warehouses w ON w.id = i.warehouse_id
             JOIN products p ON p.id = il.product_id
             LEFT JOIN users u ON u.id = il.counted_by
             WHERE ABS(il.variance) > 0
               AND (ABS(COALESCE(il.variance_pct,0)) > 5 OR ABS(COALESCE(il.variance_value,0)) > 500)
             ORDER BY ABS(COALESCE(il.variance_value,0)) DESC
             LIMIT " . max(1, min($limit, 200))
        );
    }

    /** Détecte les volumes inhabituels d'ajustements manuels (signal de fraude ou d'erreur). */
    public static function detectAdjustmentAnomalies(int $limit = 30): array
    {
        return Database::select(
            "SELECT m.username, m.user_id, DATE(m.performed_at) AS jour,
                    COUNT(*) AS ajustements,
                    COALESCE(SUM(m.total_cost),0) AS valeur,
                    GROUP_CONCAT(DISTINCT m.reason_label SEPARATOR ' | ') AS motifs
             FROM stock_movements m
             WHERE m.movement_type IN ('ADJUSTMENT_IN','ADJUSTMENT_OUT','INVENTORY_GAIN','INVENTORY_LOSS')
               AND m.performed_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
             GROUP BY m.username, m.user_id, DATE(m.performed_at)
             HAVING ajustements >= 3 OR valeur > 2000
             ORDER BY ajustements DESC, valeur DESC
             LIMIT " . max(1, min($limit, 200))
        );
    }

    /**
     * Référence courte et réellement unique pour une table donnée.
     *
     * Un tirage aléatoire à 5 chiffres peut entrer en collision (paradoxe des
     * anniversaires dès quelques dizaines de lignes par jour) : la contrainte
     * d'unicité faisait alors échouer l'opération métier. On vérifie donc
     * l'absence en base et on retente, avec un suffixe plus large en dernier
     * recours. Le nom de table est un littéral interne, jamais une entrée.
     */
    private static function uniqueReference(string $prefix, string $table): string
    {
        for ($tentative = 0; $tentative < 10; $tentative++) {
            $reference = sprintf('%s-%s-%05d', $prefix, date('ymd'), random_int(10000, 99999));
            $existe = (int) Database::scalar(
                "SELECT COUNT(*) FROM `{$table}` WHERE reference = :reference",
                [':reference' => $reference]
            );
            if ($existe === 0) {
                return $reference;
            }
        }

        return sprintf('%s-%s-%s', $prefix, date('ymd'), substr(bin2hex(random_bytes(6)), 0, 10));
    }

    /** Persiste les anomalies détectées. */
    public static function persistAnomalies(int $limit = 60): array
    {
        $detections = array_merge(
            array_map(static fn (array $a): array => $a + ['categorie' => 'VENTES'], self::detectSalesAnomalies($limit)),
            array_map(static fn (array $a): array => [
                'type'          => 'INVENTORY_VARIANCE',
                'product_id'    => (int) $a['product_id'],
                'sku'           => $a['sku'],
                'name'          => $a['product_name'],
                'date'          => $a['counted_at'],
                'valeur'        => (float) $a['qty_counted'],
                'moyenne'       => (float) $a['qty_expected'],
                'deviation_pct' => abs((float) $a['variance_pct']),
                'z_score'       => null,
                'severite'      => abs((float) $a['variance_value']) > 2000 ? 'HIGH' : 'MEDIUM',
                'methode'       => 'RULE',
                'explication'   => sprintf(
                    "Écart d'inventaire de %s unité(s) sur %s (%s → %s) relevé par %s.",
                    qty($a['variance']),
                    $a['sku'],
                    qty($a['qty_expected']),
                    qty($a['qty_counted']),
                    $a['compteur'] ?? 'opérateur inconnu'
                ),
                'warehouse_id'  => (int) $a['warehouse_id'],
                'categorie'     => 'INVENTAIRE',
            ], self::detectInventoryAnomalies($limit))
        );

        $created = 0;

        foreach ($detections as $detection) {
            // La date de détection peut être une date seule ou un horodatage
            // complet selon la source : on ne conserve que la partie date.
            $timestamp = strtotime((string) $detection['date']);
            $dateOnly  = date('Y-m-d', $timestamp !== false ? $timestamp : time());

            $existing = Database::selectOne(
                'SELECT id FROM anomaly_detections
                 WHERE anomaly_type = :type AND product_id = :pid AND DATE(detected_at) = :date LIMIT 1',
                [
                    ':type' => $detection['type'],
                    ':pid'  => $detection['product_id'],
                    ':date' => $dateOnly,
                ]
            );

            if ($existing !== null) {
                continue;
            }

            $anomalyId = Database::insert('anomaly_detections', [
                'reference'      => self::uniqueReference('AN', 'anomaly_detections'),
                'anomaly_type'   => $detection['type'],
                'title'          => sprintf(
                    '%s — %s',
                    match ($detection['type']) {
                        'SALES_SPIKE'        => 'Pic de ventes anormal',
                        'SALES_DROP'         => 'Chute de ventes anormale',
                        'INVENTORY_VARIANCE' => "Écart d'inventaire significatif",
                        default              => 'Anomalie détectée',
                    },
                    $detection['sku']
                ),
                'description'    => $detection['explication'] ?? null,
                'product_id'     => $detection['product_id'],
                'warehouse_id'   => $detection['warehouse_id'] ?? null,
                'detected_value' => (float) $detection['valeur'],
                'expected_value' => (float) $detection['moyenne'],
                'deviation_pct'  => (float) ($detection['deviation_pct'] ?? 0),
                'z_score'        => $detection['z_score'] ?? null,
                'detection_window_start' => date('Y-m-d H:i:s', strtotime($dateOnly . ' -30 days')),
                'detection_window_end'   => $dateOnly . ' 23:59:59',
                'method'         => $detection['methode'],
                'severity'       => $detection['severite'],
                'confidence'     => round(min(98, 62 + abs((float) ($detection['z_score'] ?? 2)) * 7), 2),
                'status'         => 'NEW',
                'detected_at'    => $dateOnly . ' 08:00:00',
            ]);

            EventBus::emit('ANOMALY_DETECTED', [
                'anomaly_id' => $anomalyId,
                'type'       => $detection['type'],
                'product_id' => $detection['product_id'],
                'severity'   => $detection['severite'],
            ], 'anomaly_detections', $anomalyId, strtoupper((string) $detection['severite']) === 'CRITICAL' ? 'CRITICAL' : 'WARNING');

            $created++;
        }

        return ['detectees' => count($detections), 'enregistrees' => $created];
    }

    // ==================================================================
    // INVESTIGATION DES ANOMALIES
    // ==================================================================

    /**
     * Cycle de vie d'une anomalie.
     *
     *   NEW (nouvelle)
     *     → CONFIRMED (analysée)
     *         → INVESTIGATING (investigation)
     *             → RESOLVED (résolue)
     *             → FALSE_POSITIVE (rejetée)
     *     → FALSE_POSITIVE (rejetée sans investigation)
     *
     * Un statut terminal ne peut plus changer : une anomalie close ne doit pas
     * être rouverte silencieusement, sinon l'historique d'audit perd son sens.
     *
     * @return array<string,list<string>>
     */
    public static function anomalyTransitions(): array
    {
        return [
            'NEW'           => ['CONFIRMED', 'FALSE_POSITIVE'],
            'CONFIRMED'     => ['INVESTIGATING', 'RESOLVED', 'FALSE_POSITIVE'],
            'INVESTIGATING' => ['RESOLVED', 'FALSE_POSITIVE'],
            'RESOLVED'      => [],
            'FALSE_POSITIVE' => [],
            'IGNORED'       => [],
        ];
    }

    /** Statuts pour lesquels l'anomalie est considérée close. */
    public static function isAnomalyClosed(string $status): bool
    {
        return in_array($status, ['RESOLVED', 'FALSE_POSITIVE', 'IGNORED'], true);
    }

    /**
     * Change le statut d'une anomalie avec un commentaire obligatoire.
     *
     * L'opération est tracée trois fois, à trois niveaux complémentaires :
     *   - la ligne `anomaly_detections` (statut, notes d'investigation, dates) ;
     *   - le journal d'audit (qui a changé quoi, avec le commentaire) ;
     *   - le bus d'événements (réaction des tableaux de bord et de la supervision).
     *
     * @throws BusinessException 404 anomalie absente, 409 statut déjà atteint,
     *                           422 transition interdite ou commentaire vide
     */
    public static function updateAnomalyStatus(int $anomalyId, string $targetStatus, string $comment, ?int $userId): array
    {
        $targetStatus = strtoupper(trim($targetStatus));
        $comment      = trim($comment);

        $anomaly = Database::selectOne('SELECT * FROM anomaly_detections WHERE id = :id', [':id' => $anomalyId]);
        if ($anomaly === null) {
            throw BusinessException::notFound('Anomalie introuvable.');
        }

        $current = strtoupper((string) $anomaly['status']);
        $transitions = self::anomalyTransitions();

        if (!array_key_exists($targetStatus, $transitions)) {
            throw BusinessException::invalid("Statut « {$targetStatus} » inconnu.");
        }
        if ($targetStatus === $current) {
            throw BusinessException::conflict("L'anomalie est déjà au statut {$current}.");
        }
        if (!in_array($targetStatus, $transitions[$current] ?? [], true)) {
            throw BusinessException::invalid(sprintf(
                'Transition %s → %s impossible depuis le statut courant.',
                $current,
                $targetStatus
            ));
        }
        if (mb_strlen($comment) < 5) {
            throw BusinessException::invalid('Un commentaire de 5 caractères minimum est obligatoire pour changer le statut.');
        }

        $username  = (string) (Auth::user()['username'] ?? 'système');
        $timestamp = now();
        $entry     = sprintf('[%s] %s → %s par %s : %s', $timestamp, $current, $targetStatus, $username, $comment);
        $notes     = trim((string) ($anomaly['investigation_notes'] ?? ''));
        $notes     = $notes === '' ? $entry : $notes . "\n" . $entry;

        $fields = ['status' => $targetStatus, 'investigation_notes' => $notes];

        if ($targetStatus === 'INVESTIGATING' || $targetStatus === 'CONFIRMED') {
            $fields['investigated_by'] = $userId;
            $fields['investigated_at'] = $timestamp;
        }
        if (self::isAnomalyClosed($targetStatus)) {
            $fields['investigated_by'] = $anomaly['investigated_by'] ?? $userId;
            $fields['resolved_at']     = $timestamp;
        }

        Database::update('anomaly_detections', $fields, 'id = :id', [':id' => $anomalyId]);

        Audit::log(
            'UPDATE',
            'anomaly_detection',
            (string) $anomalyId,
            (string) ($anomaly['reference'] ?? '') . ' — ' . (string) ($anomaly['title'] ?? ''),
            'ai',
            $targetStatus === 'FALSE_POSITIVE' ? 'WARNING' : 'INFO',
            ['status' => $current],
            ['status' => $targetStatus],
            [
                'commentaire'   => $comment,
                'statut_avant'  => $current,
                'statut_apres'  => $targetStatus,
            ]
        );

        EventBus::emit('ANOMALY_STATUS_CHANGED', [
            'anomaly_id' => $anomalyId,
            'reference'  => $anomaly['reference'] ?? null,
            'from'       => $current,
            'to'         => $targetStatus,
            'comment'    => $comment,
            'closed'     => self::isAnomalyClosed($targetStatus),
        ], 'anomaly_detections', $anomalyId, $targetStatus === 'FALSE_POSITIVE' ? 'WARNING' : 'INFO');

        return [
            'id'              => $anomalyId,
            'reference'       => (string) ($anomaly['reference'] ?? ''),
            'status'          => $targetStatus,
            'statut_precedent' => $current,
            'investigation_notes' => $notes,
            'closed'          => self::isAnomalyClosed($targetStatus),
            'transitions'     => $transitions[$targetStatus] ?? [],
        ];
    }

    // ==================================================================
    // RECOMMANDATIONS
    // ==================================================================

    /**
     * Génère des recommandations explicables à partir de l'état réel des données.
     * Chaque recommandation porte une justification lisible et un impact chiffré.
     */
    public static function generateRecommendations(int $limit = 40): array
    {
        $recommendations = [];

        // --- 1. Réapprovisionnements prioritaires ---
        foreach (array_slice(AnalyticsService::stockoutRisk(30), 0, 15) as $risk) {
            if ($risk['quantite_recommandee'] <= 0 || $risk['probabilite'] < 35) {
                continue;
            }

            $supplier = Database::selectOne(
                'SELECT s.id, s.name, s.code, s.default_lead_time, s.score_global, COALESCE(ps.unit_price, p.cost_price) AS prix
                 FROM products p
                 LEFT JOIN product_suppliers ps ON ps.product_id = p.id AND ps.is_preferred = 1
                 LEFT JOIN suppliers s ON s.id = ps.supplier_id
                 WHERE p.id = :id
                 ORDER BY s.score_global DESC
                 LIMIT 1',
                [':id' => $risk['product_id']]
            );

            $cost = (float) ($supplier['prix'] ?? 0) * $risk['quantite_recommandee'];

            $recommendations[] = [
                'rec_type'       => 'REORDER',
                'title'          => sprintf('Réapprovisionner %s (%s unités)', $risk['sku'], qty($risk['quantite_recommandee'])),
                'summary'        => sprintf(
                    'Commander %s unités de %s auprès de %s. Risque de rupture estimé à %.0f %%.',
                    qty($risk['quantite_recommandee']),
                    $risk['name'],
                    $supplier['name'] ?? 'un fournisseur à définir',
                    $risk['probabilite']
                ),
                'justification'  => $risk['justification'],
                'confidence'     => $risk['probabilite'],
                'impact_level'   => $risk['probabilite'] >= 70 ? 'HIGH' : 'MEDIUM',
                'estimated_value' => round($cost, 2),
                'product_id'     => $risk['product_id'],
                'supplier_id'    => $supplier['id'] ?? null,
                'recommended_qty' => $risk['quantite_recommandee'],
                'recommended_date' => date('Y-m-d', strtotime('+' . max(1, (int) ($risk['delai_fournisseur'] / 2)) . ' days')),
                'priority'       => $risk['probabilite'] >= 70 ? 'URGENT' : 'HIGH',
                'recommended_params' => json_encode([
                    'sku' => $risk['sku'],
                    'stock_disponible' => $risk['stock_disponible'],
                    'delai_fournisseur' => $risk['delai_fournisseur'],
                    'cout_estime' => round($cost, 2),
                    'fournisseur' => $supplier['name'] ?? null,
                ]),
            ];
        }

        // --- 2. Réduction des surstocks ---
        foreach (array_slice(AnalyticsService::overstockRisk(20), 0, 10) as $over) {
            if ($over['valeur_immobilisee'] < 300) {
                continue;
            }

            $recommendations[] = [
                'rec_type'       => 'DISCOUNT_SLOW_MOVER',
                'title'          => sprintf('Déstocker %s — %s immobilisés', $over['sku'], money($over['valeur_immobilisee'])),
                'summary'        => sprintf(
                    'Le stock de %s couvre %.0f jours de consommation. Envisager une promotion ciblée, un transfert vers un entrepôt plus actif ou une suspension des commandes.',
                    $over['name'],
                    $over['couverture_jours']
                ),
                'justification'  => $over['justification'],
                'confidence'     => $over['niveau_risque'] === 'CRITIQUE' ? 88.0 : 72.0,
                'impact_level'   => $over['valeur_immobilisee'] > 5000 ? 'HIGH' : 'MEDIUM',
                'estimated_value' => $over['valeur_immobilisee'],
                'product_id'     => $over['product_id'],
                'recommended_qty' => $over['excedent'],
                'priority'       => $over['niveau_risque'] === 'CRITIQUE' ? 'HIGH' : 'NORMAL',
                'recommended_params' => json_encode([
                    'sku' => $over['sku'],
                    'couverture_jours' => $over['couverture_jours'],
                    'excedent' => $over['excedent'],
                    'risque_expiration' => $over['risque_expiration'],
                ]),
            ];
        }

        // --- 3. Changement de fournisseur ---
        $badSuppliers = Database::select(
            "SELECT s.id, s.code, s.name, s.score_global, s.risk_level, s.score_timeliness, s.score_quality,
                    COUNT(po.id) AS commandes_recentes
             FROM suppliers s
             LEFT JOIN purchase_orders po ON po.supplier_id = s.id
                  AND po.order_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
             WHERE s.status = 'ACTIVE' AND s.deleted_at IS NULL
               AND s.score_global IS NOT NULL AND s.score_global < 70
             GROUP BY s.id, s.code, s.name, s.score_global, s.risk_level, s.score_timeliness, s.score_quality
             ORDER BY s.score_global ASC
             LIMIT 8"
        );

        foreach ($badSuppliers as $supplier) {
            $alternatives = Database::select(
                'SELECT s2.id, s2.name, s2.code, s2.score_global, s2.default_lead_time
                 FROM product_suppliers ps
                 JOIN suppliers s2 ON s2.id = ps.supplier_id
                 WHERE ps.supplier_id <> :sid AND ps.is_preferred = 0
                   AND s2.status = "ACTIVE" AND s2.score_global > :score
                 GROUP BY s2.id, s2.name, s2.code, s2.score_global, s2.default_lead_time
                 ORDER BY s2.score_global DESC LIMIT 3',
                [':sid' => $supplier['id'], ':score' => $supplier['score_global']]
            );

            $recommendations[] = [
                'rec_type'       => 'CHANGE_SUPPLIER',
                'title'          => sprintf('Réexaminer le fournisseur %s (score %.0f/100)', $supplier['name'], $supplier['score_global']),
                'summary'        => sprintf(
                    'Le score global de %s est de %.0f/100 (ponctualité %.0f, qualité %.0f) sur %d commande(s) récentes. Source alternative %s.',
                    $supplier['name'],
                    $supplier['score_global'],
                    $supplier['score_timeliness'] ?? 0,
                    $supplier['score_quality'] ?? 0,
                    $supplier['commandes_recentes'],
                    $alternatives !== [] ? 'identifiée : ' . implode(', ', array_column($alternatives, 'name')) : 'non identifiée'
                ),
                'justification'  => sprintf(
                    'Un score inférieur à 70 traduit une fiabilité insuffisante : retards récurrents, incidents qualité ou écarts de quantité. Le coût caché (retards de production, ruptures aval) dépasse généralement la différence de prix négociée.'
                ),
                'confidence'     => 78.0,
                'impact_level'   => 'HIGH',
                'estimated_value' => null,
                'supplier_id'    => (int) $supplier['id'],
                'priority'       => $supplier['score_global'] < 60 ? 'HIGH' : 'NORMAL',
                'recommended_params' => json_encode([
                    'score_global' => $supplier['score_global'],
                    'alternatives' => $alternatives,
                ]),
            ];
        }

        // --- 4. Transferts de stock entre entrepôts ---
        $imbalances = Database::select(
            "SELECT p.id AS product_id, p.sku, p.name,
                    MAX(CASE WHEN r.rn = 1 THEN r.warehouse_id END) AS wh_surplus,
                    MAX(CASE WHEN r.rn = 1 THEN r.dispo END) AS surstock,
                    MAX(CASE WHEN r.rn = 2 THEN r.warehouse_id END) AS wh_deficit,
                    MAX(CASE WHEN r.rn = 2 THEN r.dispo END) AS deficit
             FROM (
                SELECT a.product_id, a.warehouse_id, SUM(a.qty_available) AS dispo,
                       ROW_NUMBER() OVER (PARTITION BY a.product_id ORDER BY SUM(a.qty_available) DESC) AS rn,
                       COUNT(*) OVER (PARTITION BY a.product_id) AS nb
                FROM v_stock_availability a
                GROUP BY a.product_id, a.warehouse_id
             ) r
             JOIN products p ON p.id = r.product_id
             WHERE r.nb >= 2
             GROUP BY p.id, p.sku, p.name
             HAVING surstock > 0 AND deficit < surstock * 0.2 AND surstock > 50
             LIMIT 8"
        );

        foreach ($imbalances as $row) {
            $transferQty = round(((float) $row['surstock'] - (float) $row['deficit']) / 2, 2);
            if ($transferQty <= 0) {
                continue;
            }

            $recommendations[] = [
                'rec_type'       => 'TRANSFER_STOCK',
                'title'          => sprintf('Rééquilibrer le stock de %s entre entrepôts', $row['sku']),
                'summary'        => sprintf(
                    'Transférer environ %s unités du produit %s vers l\'entrepôt en déficit plutôt que de commander à nouveau.',
                    qty($transferQty),
                    $row['name']
                ),
                'justification'  => sprintf(
                    "Déséquilibre constaté : %s unités disponibles sur un entrepôt contre %s sur un autre. Un transfert interne évite un achat et réduit le risque de rupture tout en désaturant l'entrepôt excédentaire.",
                    qty($row['surstock']),
                    qty($row['deficit'])
                ),
                'confidence'     => 74.0,
                'impact_level'   => 'MEDIUM',
                'estimated_value' => null,
                'product_id'     => (int) $row['product_id'],
                'warehouse_id'   => (int) ($row['wh_deficit'] ?? 0),
                'recommended_qty' => $transferQty,
                'priority'       => 'NORMAL',
                'recommended_params' => json_encode([
                    'entrepot_source' => (int) ($row['wh_surplus'] ?? 0),
                    'entrepot_cible'  => (int) ($row['wh_deficit'] ?? 0),
                ]),
            ];
        }

        // --- 5. Inventaires à réaliser ---
        // « precision » étant un mot réservé MySQL, l'alias est échappé par des accents graves.
        foreach (Database::select(
            "SELECT w.id, w.code, w.name,
                    (SELECT MAX(completed_at) FROM inventories i WHERE i.warehouse_id = w.id AND i.status='VALIDATED') AS dernier,
                    (SELECT COALESCE(AVG(inv.accuracy_rate),0) FROM inventories inv WHERE inv.warehouse_id = w.id) AS `precision`
             FROM warehouses w
             WHERE w.is_active = 1 AND w.deleted_at IS NULL
               AND ((SELECT MAX(completed_at) FROM inventories i WHERE i.warehouse_id = w.id AND i.status='VALIDATED') IS NULL
                    OR (SELECT MAX(completed_at) FROM inventories i WHERE i.warehouse_id = w.id AND i.status='VALIDATED') < DATE_SUB(CURDATE(), INTERVAL 120 DAY))
             LIMIT 5"
        ) as $warehouse) {
            $days = $warehouse['dernier'] === null
                ? null
                : (int) floor((time() - strtotime((string) $warehouse['dernier'])) / 86400);

            $recommendations[] = [
                'rec_type'       => 'RUN_INVENTORY',
                'title'          => sprintf('Programmer un inventaire : %s', $warehouse['name']),
                'summary'        => $days === null
                    ? "Aucun inventaire validé n'est enregistré pour cet entrepôt. La fiabilité des données de stock n'est pas établie."
                    : sprintf('Le dernier inventaire validé date de %d jours. Précision historique moyenne : %.1f %%.', $days, (float) $warehouse['precision']),
                'justification'  => "Des écarts d'inventaire non détectés faussent tous les indicateurs en aval : alertes de rupture, valorisation du stock, prévisions de demande et scoring fournisseur.",
                'confidence'     => 82.0,
                'impact_level'   => 'MEDIUM',
                'warehouse_id'   => (int) $warehouse['id'],
                'priority'       => 'NORMAL',
                'recommended_params' => json_encode(['precision_historique' => (float) $warehouse['precision']]),
            ];
        }

        // --- 6. Surveillance renforcée sur classes AZ / BZ ---
        foreach (Database::select(
            "SELECT id, sku, name, abc_xyz_class FROM products
             WHERE abc_class IN ('A','B') AND xyz_class = 'Z' AND is_active = 1
             ORDER BY selling_price DESC LIMIT 6"
        ) as $product) {
            $recommendations[] = [
                'rec_type'       => 'MONITOR_PRODUCT',
                'title'          => sprintf('Surveillance renforcée : %s (classe %s)', $product['sku'], $product['abc_xyz_class']),
                'summary'        => sprintf(
                    'Le produit %s combine une forte valeur et une demande très irrégulière. Le pilotage prévisionnel y est peu fiable.',
                    $product['name']
                ),
                'justification'  => sprintf(
                    'La classification %s signifie que la contribution économique est élevée (classe %s) mais que la demande est très variable (classe Z). La prévision doit céder la place à la réactivité : stock de sécurité majoré, veille rapprochée et revue fréquente du point de commande.',
                    $product['abc_xyz_class'],
                    substr((string) $product['abc_xyz_class'], 0, 1)
                ),
                'confidence'     => 76.0,
                'impact_level'   => 'MEDIUM',
                'product_id'     => (int) $product['id'],
                'priority'       => 'NORMAL',
                'recommended_params' => json_encode(['classe' => $product['abc_xyz_class']]),
            ];
        }

        return $recommendations;
    }

    /** Enregistre les recommandations générées (déduplication par type + entité). */
    public static function persistRecommendations(int $limit = 40): array
    {
        $recommendations = array_slice(self::generateRecommendations($limit), 0, $limit);
        $created = 0;

        foreach ($recommendations as $recommendation) {
            // La référence est unique par construction (séquence annuelle).
            // Un suffixe aléatoire à quatre chiffres entrait en collision dès
            // qu'une deuxième génération avait lieu le même jour — et les
            // recommandations sont régénérées à chaque analyse planifiée. Le
            // type de recommandation, lui, vit dans sa colonne dédiée.
            $reference = Reference::next('REC', 'ai_recommendations');

            $params = json_decode((string) ($recommendation['recommended_params'] ?? '{}'), true) ?: [];

            $recommendationId = Database::insert('ai_recommendations', [
                'reference'      => $reference,
                'rec_type'       => $recommendation['rec_type'],
                'title'          => $recommendation['title'],
                'summary'        => $recommendation['summary'],
                'justification'  => $recommendation['justification'],
                'confidence'     => $recommendation['confidence'],
                'impact_level'   => $recommendation['impact_level'],
                'estimated_value' => $recommendation['estimated_value'] ?? null,
                'product_id'     => $recommendation['product_id'] ?? null,
                'warehouse_id'   => $recommendation['warehouse_id'] ?? null,
                'supplier_id'    => $recommendation['supplier_id'] ?? null,
                'recommended_qty' => $recommendation['recommended_qty'] ?? null,
                'recommended_date' => $recommendation['recommended_date'] ?? null,
                'recommended_params' => json_encode($params, JSON_UNESCAPED_UNICODE),
                'generator'      => 'HYBRID',
                'model_name'     => 'stockmind-intelligence-1.0',
                'status'         => 'NEW',
                'priority'       => $recommendation['priority'],
                'valid_until'    => date('Y-m-d H:i:s', strtotime('+15 days')),
            ]);

            // Les recommandations à impact élevé exigent une validation humaine
            if (in_array($recommendation['impact_level'], ['HIGH', 'CRITICAL'], true) && ($recommendation['estimated_value'] ?? 0) > 0) {
                self::createDecisionFromRecommendation($recommendationId);
            }

            EventBus::emit('RECOMMENDATION_CREATED', [
                'recommendation_id' => $recommendationId,
                'type'   => $recommendation['rec_type'],
                'impact' => $recommendation['impact_level'],
            ], 'ai_recommendations', $recommendationId);

            $created++;
        }

        return ['analysees' => count($recommendations), 'enregistrees' => $created];
    }

    // ==================================================================
    // DÉCISION ASSISTÉE PAR IA (validation humaine obligatoire)
    // ==================================================================

    /**
     * Crée une décision soumise à validation humaine à partir d'une recommandation.
     * Cycle : Analyse > Recommandation > Explication > Validation humaine > Exécution
     */
    public static function createDecisionFromRecommendation(int $recommendationId): int
    {
        $recommendation = Database::selectOne(
            'SELECT * FROM ai_recommendations WHERE id = :id',
            [':id' => $recommendationId]
        );

        if ($recommendation === null) {
            throw BusinessException::notFound("Recommandation #{$recommendationId} introuvable.");
        }

        $existing = Database::selectOne(
            "SELECT id FROM ai_decisions WHERE recommendation_id = :rid AND status IN ('PENDING','APPROVED') LIMIT 1",
            [':rid' => $recommendationId]
        );
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $decisionId = Database::insert('ai_decisions', [
            'reference'        => self::uniqueReference('DEC', 'ai_decisions'),
            'recommendation_id' => $recommendationId,
            'decision_type'    => (string) $recommendation['rec_type'],
            'title'            => (string) $recommendation['title'],
            'ai_analysis'      => (string) $recommendation['summary'],
            'ai_recommendation' => (string) $recommendation['summary'],
            'ai_explanation'   => (string) $recommendation['justification'],
            'ai_confidence'    => $recommendation['confidence'],
            'model_name'       => (string) ($recommendation['model_name'] ?? 'stockmind-intelligence-1.0'),
            'impact_summary'   => sprintf(
                "Cette action engage un montant estimé de %s et modifie les niveaux de stock ou les engagements fournisseur.",
                money((float) ($recommendation['estimated_value'] ?? 0))
            ),
            'estimated_value'  => $recommendation['estimated_value'],
            'risk_level'       => match ($recommendation['impact_level']) {
                'CRITICAL' => 'CRITICAL',
                'HIGH'     => 'HIGH',
                'MEDIUM'   => 'MEDIUM',
                default    => 'LOW',
            },
            'entity_type'      => 'ai_recommendations',
            'entity_id'        => $recommendationId,
            'payload'          => $recommendation['recommended_params'],
            'status'           => 'PENDING',
        ]);

        EventBus::emit('DECISION_PENDING', [
            'decision_id' => $decisionId,
            'type'        => $recommendation['rec_type'],
            'risk'        => $recommendation['impact_level'],
        ], 'ai_decisions', $decisionId, 'NOTICE');

        return $decisionId;
    }

    /** Valide ou rejette une décision (validation humaine). */
    public static function decide(int $decisionId, bool $approved, ?int $userId, ?string $comment = null, ?array $modifiedPayload = null): array
    {
        $decision = Database::selectOne('SELECT * FROM ai_decisions WHERE id = :id', [':id' => $decisionId]);
        if ($decision === null) {
            throw BusinessException::notFound("Décision #{$decisionId} introuvable.");
        }
        if ($decision['status'] !== 'PENDING') {
            throw BusinessException::conflict("Cette décision a déjà été traitée (statut : {$decision['status']}).");
        }

        $status = $modifiedPayload !== null ? 'MODIFIED' : ($approved ? 'APPROVED' : 'REJECTED');

        Database::update('ai_decisions', [
            'status'          => $status,
            'decided_by'      => $userId,
            'decided_at'      => now(),
            'decision_comment' => $comment,
            'modified_payload' => $modifiedPayload !== null ? json_encode($modifiedPayload, JSON_UNESCAPED_UNICODE) : null,
        ], 'id = :id', [':id' => $decisionId]);

        if ($decision['recommendation_id'] !== null) {
            Database::update('ai_recommendations', [
                'status' => $approved ? 'ACCEPTED' : 'REJECTED',
            ], 'id = :id', [':id' => (int) $decision['recommendation_id']]);
        }

        EventBus::emit($approved ? 'DECISION_APPROVED' : 'DECISION_REJECTED', [
            'decision_id' => $decisionId,
            'type'        => $decision['decision_type'],
            'comment'     => $comment,
        ], 'ai_decisions', $decisionId, 'NOTICE');

        return ['ok' => true, 'status' => $status, 'decision_id' => $decisionId];
    }

    // ==================================================================
    // SIMULATION « WHAT-IF »
    // ==================================================================

    /**
     * Simule un scénario et mesure son impact sur les indicateurs clés.
     *
     * Scénarios supportés :
     *   DEMAND_CHANGE     : variation de la demande (ex. +20 %)
     *   SUPPLIER_DELAY    : retard fournisseur (ex. +15 jours)
     *   WAREHOUSE_DOWN    : indisponibilité d'un entrepôt
     *   LEAD_TIME_CHANGE  : variation globale des délais
     *   COST_CHANGE       : variation des coûts d'achat
     *   STOCK_POLICY_CHANGE : modification des seuils de stock
     */
    public static function simulate(array $parameters, array $scope = []): array
    {
        $type = strtoupper((string) ($parameters['scenario'] ?? 'DEMAND_CHANGE'));
        $magnitude = (float) ($parameters['magnitude'] ?? 20);

        // Périmètre : catégorie ou produits spécifiques
        $productFilter = '';
        $params = [];

        if (!empty($scope['category_id'])) {
            $productFilter = ' AND p.category_id = :cid';
            $params[':cid'] = (int) $scope['category_id'];
        }
        if (!empty($scope['product_ids']) && is_array($scope['product_ids'])) {
            $ids = array_map('intval', $scope['product_ids']);
            $productFilter .= ' AND p.id IN (' . implode(',', $ids) . ')';
        }

        // État de référence
        $baseline = Database::select(
            "SELECT p.id, p.sku, p.name, p.cost_price, p.selling_price, p.lead_time_days,
                    p.safety_stock, p.reorder_point, p.max_stock,
                    COALESCE(SUM(a.qty_available),0) AS qty_available,
                    COALESCE(SUM(a.qty_in_transit),0) AS qty_in_transit,
                    COALESCE(SUM(a.stock_value),0) AS stock_value
             FROM products p
             LEFT JOIN v_stock_availability a ON a.product_id = p.id
             WHERE p.is_active = 1 AND p.deleted_at IS NULL {$productFilter}
             GROUP BY p.id, p.sku, p.name, p.cost_price, p.selling_price, p.lead_time_days,
                      p.safety_stock, p.reorder_point, p.max_stock",
            $params
        );

        // Demande journalière observée
        $demand = [];
        foreach (Database::select(
            "SELECT sol.product_id, SUM(sol.qty_ordered) / 90.0 AS qty_jour
             FROM sales_order_lines sol
             JOIN sales_orders so ON so.id = sol.sales_order_id
             WHERE so.order_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
               AND so.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY sol.product_id"
        ) as $row) {
            $demand[(int) $row['product_id']] = (float) $row['qty_jour'];
        }

        $results = [];
        $totals = [
            'ruptures_avant' => 0, 'ruptures_apres' => 0,
            'surstock_avant' => 0, 'surstock_apres' => 0,
            'valeur_avant'   => 0.0, 'valeur_apres' => 0.0,
            'valeur_risque'  => 0.0,
            'ca_risque'      => 0.0,
        ];

        foreach ($baseline as $product) {
            $productId = (int) $product['id'];
            $demandeJour = $demand[$productId] ?? 0.0;

            if ($demandeJour <= 0) {
                continue;
            }

            $stock     = (float) $product['qty_available'];
            $transit   = (float) $product['qty_in_transit'];
            $leadTime  = max(1, (int) $product['lead_time_days']);
            $safety    = (float) $product['safety_stock'];

            // Application du choc
            $demandeAjustee = match ($type) {
                'DEMAND_CHANGE'   => $demandeJour * (1 + $magnitude / 100),
                'STOCK_POLICY_CHANGE' => $demandeJour,
                default           => $demandeJour,
            };

            $leadTimeAjuste = match ($type) {
                'SUPPLIER_DELAY'  => (int) round($leadTime * (1 + $magnitude / 100)),
                'LEAD_TIME_CHANGE' => (int) round($leadTime * (1 + $magnitude / 100)),
                default           => $leadTime,
            };

            $stockAjuste = match ($type) {
                'WAREHOUSE_DOWN' => $stock * (1 - min(0.95, $magnitude / 100)),
                default          => $stock,
            };

            $coutAjuste = match ($type) {
                'COST_CHANGE' => (float) $product['cost_price'] * (1 + $magnitude / 100),
                default       => (float) $product['cost_price'],
            };

            $safetyAjuste = match ($type) {
                'STOCK_POLICY_CHANGE' => $safety * (1 + $magnitude / 100),
                default               => $safety,
            };

            // Situation avant / après
            $couvertureAvant = $demandeJour > 0 ? $stock / $demandeJour : 0;
            $couvertureApres = $demandeAjustee > 0 ? $stockAjuste / $demandeAjustee : 0;

            $ruptureAvant = $couvertureAvant < $leadTime;
            $ruptureApres = $couvertureApres < $leadTimeAjuste;

            $surstockAvant = (float) $product['max_stock'] > 0 && $stock > (float) $product['max_stock'];
            $surstockApres = (float) $product['max_stock'] > 0 && $stockAjuste > (float) $product['max_stock'];

            // Quantité manquante projetée
            $qteManquante = round(max(0, ($demandeAjustee * ($leadTimeAjuste + 30) + $safetyAjuste) - ($stockAjuste + $transit)), 2);

            $results[] = [
                'sku'                 => $product['sku'],
                'name'                => $product['name'],
                'demande_jour_avant'  => round($demandeJour, 3),
                'demande_jour_apres'  => round($demandeAjustee, 3),
                'delai_avant'         => $leadTime,
                'delai_apres'         => $leadTimeAjuste,
                'stock_avant'         => round($stock, 2),
                'stock_apres'         => round($stockAjuste, 2),
                'couverture_avant'    => round($couvertureAvant, 1),
                'couverture_apres'    => round($couvertureApres, 1),
                'rupture_avant'       => $ruptureAvant,
                'rupture_apres'       => $ruptureApres,
                'qte_manquante'       => $qteManquante,
                'surcout_estime'      => round($qteManquante * $coutAjuste, 2),
                'ca_en_risque'        => round($qteManquante * (float) $product['selling_price'], 2),
                'impact'              => $ruptureApres && !$ruptureAvant
                    ? 'NOUVELLE_RUPTURE'
                    : ($ruptureApres && $ruptureAvant ? 'AGGRAVATION' : ($ruptureAvant && !$ruptureApres ? 'AMELIORATION' : 'STABLE')),
            ];

            $totals['ruptures_avant'] += $ruptureAvant ? 1 : 0;
            $totals['ruptures_apres'] += $ruptureApres ? 1 : 0;
            $totals['surstock_avant'] += $surstockAvant ? 1 : 0;
            $totals['surstock_apres'] += $surstockApres ? 1 : 0;
            $totals['valeur_avant'] += (float) $product['stock_value'];
            $totals['valeur_apres'] += $stockAjuste * $coutAjuste;
            $totals['valeur_risque'] += $qteManquante * $coutAjuste;
            $totals['ca_risque'] += $qteManquante * (float) $product['selling_price'];
        }

        // Classement par impact décroissant
        usort($results, static fn (array $a, array $b): int => $b['surcout_estime'] <=> $a['surcout_estime']);

        $nouveauxRuptures = (int) $totals['ruptures_apres'] - (int) $totals['ruptures_avant'];
        $risqueGlobal = $totals['valeur_avant'] > 0
            ? min(100, round(($totals['valeur_risque'] / $totals['valeur_avant']) * 100, 1))
            : 0;

        return [
            'scenario'    => $type,
            'magnitude'   => $magnitude,
            'parametres'  => $parameters,
            'perimetre'   => $scope,
            'indicateurs' => [
                'produits_analyses'    => count($results),
                'ruptures_avant'       => (int) $totals['ruptures_avant'],
                'ruptures_apres'       => (int) $totals['ruptures_apres'],
                'ruptures_supplementaires' => $nouveauxRuptures,
                'surstock_avant'       => (int) $totals['surstock_avant'],
                'surstock_apres'       => (int) $totals['surstock_apres'],
                'valeur_stock_avant'   => round($totals['valeur_avant'], 2),
                'valeur_stock_apres'   => round($totals['valeur_apres'], 2),
                'surcout_achat_estime' => round($totals['valeur_risque'], 2),
                'chiffre_affaires_risque' => round($totals['ca_risque'], 2),
                'score_risque'         => $risqueGlobal,
            ],
            'detail'      => array_slice($results, 0, 40),
            'production_susceptible_etre_affectee' => array_values(array_filter(
                $results,
                static fn (array $r): bool => $r['rupture_apres']
            )),
            'recommandation' => self::simulationAdvice($type, $magnitude, $nouveauxRuptures, $risqueGlobal),
        ];
    }

    private static function simulationAdvice(string $type, float $magnitude, int $newBreakages, float $riskScore): string
    {
        $level = match (true) {
            $newBreakages > 15 || $riskScore > 25 => 'CRITIQUE',
            $newBreakages > 5  || $riskScore > 12 => 'ELEVE',
            $newBreakages > 0                     => 'MODERE',
            default                               => 'FAIBLE',
        };

        $context = match ($type) {
            'DEMAND_CHANGE'      => sprintf('une variation de la demande de %+.0f %%', $magnitude),
            'SUPPLIER_DELAY'     => sprintf('un allongement des délais fournisseur de %+.0f %%', $magnitude),
            'WAREHOUSE_DOWN'     => sprintf('une indisponibilité de %.0f %% de la capacité d\'un entrepôt', $magnitude),
            'LEAD_TIME_CHANGE'   => sprintf('une variation globale des délais de %+.0f %%', $magnitude),
            'COST_CHANGE'        => sprintf('une variation des coûts d\'achat de %+.0f %%', $magnitude),
            'STOCK_POLICY_CHANGE' => sprintf('une modification des seuils de stock de %+.0f %%', $magnitude),
            default              => 'un changement de paramètre',
        };

        $actions = match ($level) {
            'CRITIQUE' => 'Augmenter de façon significative les stocks de sécurité sur les références touchées, sécuriser une source d\'approvisionnement alternative et mettre en place un suivi quotidien des niveaux.',
            'ELEVE'    => 'Revoir les points de commande et les stocks de sécurité des références critiques, et négocier des engagements de délai avec les fournisseurs.',
            'MODERE'   => 'Surveiller les références concernées et ajuster progressivement les seuils.',
            default    => 'Aucune action structurelle nécessaire : la situation reste maîtrisée sous ce scénario.',
        };

        return sprintf(
            'Scénario « %s » → niveau de risque %s : %d rupture(s) supplémentaire(s) projetée(s), avec %.1f %% de la valeur du stock exposée. %s',
            $context,
            $level,
            $newBreakages,
            $riskScore,
            $actions
        );
    }

    /** Enregistre une simulation pour comparaison ultérieure. */
    public static function persistSimulation(string $name, array $parameters, array $scope, array $results, ?int $userId): int
    {
        return Database::insert('simulations', [
            'reference'   => self::uniqueReference('SIM', 'simulations'),
            'name'        => mb_substr($name, 0, 190),
            'scenario_type' => strtoupper((string) ($parameters['scenario'] ?? 'CUSTOM')),
            'parameters'  => json_encode($parameters, JSON_UNESCAPED_UNICODE),
            'scope_filter' => json_encode($scope, JSON_UNESCAPED_UNICODE),
            // On conserve, en plus des indicateurs, les produits exposés et le
            // conseil du moteur : la comparaison côte à côte de scénarios
            // enregistrés doit rester possible sans recalculer le passé.
            'results'     => json_encode([
                'indicateurs'    => $results['indicateurs'] ?? [],
                'detail'         => array_slice((array) ($results['detail'] ?? []), 0, 15),
                'recommandation' => $results['recommandation'] ?? null,
            ], JSON_UNESCAPED_UNICODE),
            'baseline_metrics' => json_encode([
                'valeur_stock' => $results['indicateurs']['valeur_stock_avant'] ?? 0,
                'ruptures'     => $results['indicateurs']['ruptures_avant'] ?? 0,
            ], JSON_UNESCAPED_UNICODE),
            'impact_summary' => $results['recommandation'] ?? null,
            'recommendation' => $results['recommandation'] ?? null,
            'risk_score'  => $results['indicateurs']['score_risque'] ?? null,
            'status'      => 'COMPLETED',
            'created_by'  => $userId,
            'run_at'      => now(),
        ]);
    }

    // ==================================================================
    // ÉVALUATION DES PRÉVISIONS (apprentissage continu)
    // ==================================================================

    /**
     * Confronte les prévisions passées au réel et met à jour l'erreur (MAPE).
     * Alimente l'amélioration continue des modèles et constituera la base
     * d'entraînement des futurs modèles propriétaires.
     */
    public static function evaluateForecasts(): int
    {
        $pending = Database::select(
            "SELECT id, product_id, forecast_date, forecast_qty, horizon_days
             FROM demand_forecasts
             WHERE actual_qty IS NULL AND forecast_date < CURDATE()
             LIMIT 2000"
        );

        $updated = 0;

        foreach ($pending as $forecast) {
            $actual = Database::scalar(
                "SELECT COALESCE(SUM(sol.qty_ordered),0)
                 FROM sales_order_lines sol
                 JOIN sales_orders so ON so.id = sol.sales_order_id
                 WHERE sol.product_id = :pid
                   AND DATE(so.order_date) BETWEEN DATE_SUB(:fdate_from, INTERVAL 7 DAY) AND :fdate_to
                   AND so.status NOT IN ('CANCELLED','DRAFT')",
                [
                    ':pid'        => $forecast['product_id'],
                    ':fdate_from' => $forecast['forecast_date'],
                    ':fdate_to'   => $forecast['forecast_date'],
                ]
            );

            $actual  = (float) $actual;
            $predicted = (float) $forecast['forecast_qty'];
            $errorAbs = abs($actual - $predicted);
            $errorPct = $actual > 0 ? round($errorAbs / $actual * 100, 2) : null;

            Database::update('demand_forecasts', [
                'actual_qty' => $actual,
                'error_abs'  => $errorAbs,
                'error_pct'  => $errorPct,
            ], 'id = :id', [':id' => $forecast['id']]);

            $updated++;
        }

        return $updated;
    }
}
