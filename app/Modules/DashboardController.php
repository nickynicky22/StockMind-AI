<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\AnalyticsService;
use App\Services\SalesService;
use App\Services\StockService;
use App\Services\WmsService;

/**
 * DashboardController — données des tableaux de bord par rôle.
 *
 * Chaque écran (stocks, achats, ventes, analytique) reçoit la même structure :
 *
 *   titre, sousTitre, kpis[], alertes[], tables[], actions[]
 *
 * Les KPI viennent des services existants (StockService, WmsService,
 * SalesService, AnalyticsService) : la page ne recalcule rien et ne fait
 * aucune écriture. L'accès reste contrôlé par le routeur via les permissions
 * `stock.view`, `purchases.view`, `sales.view` et `analytics.view`.
 */
final class DashboardController extends Controller
{
    /* ================================================================== *
     *  STOCKS — Responsable stock / Magasinier
     * ================================================================== */

    public static function stock(): array
    {
        $stock = StockService::summary();
        $wms   = WmsService::dashboard();

        $risques = array_map(static fn (array $risque): array => [
            'sku'          => (string) $risque['sku'],
            'name'         => (string) $risque['name'],
            'couverture'   => (float) $risque['couverture_jours'],
            'probabilite'  => (float) $risque['probabilite'],
            'niveau'       => (string) $risque['niveau_risque'],
            'recommande'   => (float) $risque['quantite_recommandee'],
            'valeur'       => (float) $risque['valeur_en_risque'],
        ], AnalyticsService::stockoutRisk(6));

        $sousSeuil   = (int) ($stock['sous_seuil'] ?? 0);
        $ruptures    = (int) ($stock['en_rupture'] ?? 0);
        $enAttente   = (int) ($wms['en_attente'] ?? 0);

        return [
            'titre'     => 'Stocks — pilotage opérationnel',
            'sousTitre' => 'Couverture, ruptures et charge logistique du réseau. Les alertes passent avant les analyses.',
            'kpis'      => [
                self::kpi('Valeur du stock', money($stock['valeur_totale'] ?? 0), (int) ($stock['references_actives'] ?? 0) . ' référence(s) active(s)'),
                self::kpi('Références sous seuil', (string) $sousSeuil, 'Seuil de réapprovisionnement atteint', $sousSeuil > 0 ? 'warning' : 'neutral'),
                self::kpi('Références en rupture', (string) $ruptures, 'Stock disponible nul', $ruptures > 0 ? 'danger' : 'neutral'),
                self::kpi('Surstock', (string) (int) ($stock['en_surstock'] ?? 0), money($stock['valeur_totale'] ?? 0) . ' de stock total'),
                self::kpi('Tâches WMS en attente', (string) $enAttente, (int) ($wms['urgentes'] ?? 0) . ' urgente(s) — ' . (int) ($wms['en_cours'] ?? 0) . ' en cours'),
            ],
            'alertes'   => self::alertes(['STOCKOUT', 'STOCKOUT_RISK', 'EXPIRY_RISK', 'OVERSTOCK'], 5),
            'tables'    => [
                [
                    'titre'    => 'Références les plus exposées',
                    'lien'     => ['href' => '/risks', 'label' => 'Analyse complète'],
                    'colonnes' => [
                        ['label' => 'SKU', 'key' => 'sku', 'format' => 'mono'],
                        ['label' => 'Produit', 'key' => 'name'],
                        ['label' => 'Couverture', 'key' => 'couverture', 'format' => 'jours'],
                        ['label' => 'Risque', 'key' => 'probabilite', 'format' => 'percent'],
                        ['label' => 'Niveau', 'key' => 'niveau', 'format' => 'pill'],
                        ['label' => 'À commander', 'key' => 'recommande', 'format' => 'int'],
                    ],
                    'lignes'   => $risques,
                    'vide'     => 'Aucune référence en risque sur la période analysée.',
                ],
                [
                    'titre'    => 'Charge WMS (30 derniers jours)',
                    'lien'     => ['href' => '/tasks', 'label' => 'Ouvrir les tâches'],
                    'colonnes' => [
                        ['label' => 'Type', 'key' => 'task_type', 'format' => 'pill'],
                        ['label' => 'Tâches', 'key' => 'total', 'format' => 'int'],
                        ['label' => 'En cours', 'key' => 'en_cours', 'format' => 'int'],
                        ['label' => 'Terminées', 'key' => 'terminees', 'format' => 'int'],
                        ['label' => 'Durée moyenne', 'key' => 'duree_moyenne', 'format' => 'minutes'],
                    ],
                    'lignes'   => $wms['par_type'] ?? [],
                    'vide'     => 'Aucune tâche logistique sur les 30 derniers jours.',
                ],
            ],
            'actions'   => [
                ['href' => '/stock', 'label' => 'Consulter le stock'],
                ['href' => '/tasks', 'label' => 'Traiter les tâches WMS'],
                ['href' => '/inventories', 'label' => 'Inventaires en cours'],
                ['href' => '/alerts', 'label' => 'Toutes les alertes'],
            ],
        ];
    }

    /* ================================================================== *
     *  ACHATS — Responsable achats
     * ================================================================== */

    public static function purchases(Request $request): array
    {
        $flux    = (new FlowController())->purchasingDashboard($request);
        $donnees = is_array($flux->payload) ? ($flux->payload['data'] ?? []) : [];

        $commandes   = $donnees['commandes'] ?? [];
        $demandes    = $donnees['demandes'] ?? [];
        $receptions  = $donnees['receptions'] ?? [];
        $fournisseurs = $donnees['fournisseurs'] ?? [];

        $enRetard = (int) ($commandes['en_retard'] ?? 0);

        $retards = Database::select(
            "SELECT po.reference, s.name AS fournisseur, po.expected_date, po.status, po.total_amount
               FROM purchase_orders po
               LEFT JOIN suppliers s ON s.id = po.supplier_id
              WHERE po.status NOT IN ('CLOSED','CANCELLED')
                AND po.expected_date < CURDATE()
              ORDER BY po.expected_date ASC
              LIMIT 8"
        );

        return [
            'titre'     => 'Achats — approvisionnement',
            'sousTitre' => 'Commandes ouvertes, retards fournisseurs et qualité de service. Les retards sont traités en premier.',
            'kpis'      => [
                self::kpi('Commandes ouvertes', (string) (int) ($commandes['ouvertes'] ?? 0), (int) ($commandes['total'] ?? 0) . ' commande(s) au total'),
                self::kpi('Montant engagé', money($commandes['montant_ouvert'] ?? 0), money($commandes['montant_periode'] ?? 0) . ' sur 90 jours'),
                self::kpi('Commandes en retard', (string) $enRetard, 'Date prévue dépassée', $enRetard > 0 ? 'danger' : 'neutral'),
                self::kpi('Réceptions à traiter', (string) (int) ($receptions['a_traiter'] ?? 0), (int) ($receptions['avec_ecart'] ?? 0) . ' réception(s) avec écart'),
                self::kpi('Score fournisseur moyen', number_format((float) ($fournisseurs['score_moyen'] ?? 0), 1, ',', ' ') . '/100', (int) ($fournisseurs['a_risque'] ?? 0) . ' fournisseur(s) à risque'),
            ],
            'alertes'   => self::alertes(['SUPPLIER_DELAY', 'APPROVAL_REQUIRED', 'STOCKOUT_RISK'], 5),
            'tables'    => [
                [
                    'titre'    => 'Commandes en retard',
                    'lien'     => ['href' => '/purchases', 'label' => 'Toutes les commandes'],
                    'colonnes' => [
                        ['label' => 'Référence', 'key' => 'reference', 'format' => 'mono'],
                        ['label' => 'Fournisseur', 'key' => 'fournisseur'],
                        ['label' => 'Prévue le', 'key' => 'expected_date', 'format' => 'date'],
                        ['label' => 'Statut', 'key' => 'status', 'format' => 'pill'],
                        ['label' => 'Montant', 'key' => 'total_amount', 'format' => 'money'],
                    ],
                    'lignes'   => $retards,
                    'vide'     => 'Aucune commande fournisseur en retard.',
                ],
                [
                    'titre'    => 'Principaux fournisseurs',
                    'lien'     => ['href' => '/suppliers/scorecards', 'label' => 'Scores détaillés'],
                    'colonnes' => [
                        ['label' => 'Code', 'key' => 'code', 'format' => 'mono'],
                        ['label' => 'Fournisseur', 'key' => 'name'],
                        ['label' => 'Score', 'key' => 'score_global', 'format' => 'score'],
                        ['label' => 'Ponctualité', 'key' => 'score_timeliness', 'format' => 'score'],
                        ['label' => 'Qualité', 'key' => 'score_quality', 'format' => 'score'],
                        ['label' => 'Risque', 'key' => 'risk_level', 'format' => 'pill'],
                    ],
                    'lignes'   => $donnees['top_fournisseurs'] ?? [],
                    'vide'     => 'Aucun score fournisseur calculé.',
                ],
            ],
            'actions'   => [
                ['href' => '/purchases', 'label' => 'Commandes fournisseurs'],
                ['href' => '/suppliers', 'label' => 'Fournisseurs'],
                ['href' => '/suppliers/scorecards', 'label' => 'Scores fournisseurs'],
                ['href' => '/ai/recommendations', 'label' => 'Recommandations de réassort'],
            ],
            'note'      => (int) ($demandes['a_valider'] ?? 0) > 0
                ? (int) $demandes['a_valider'] . ' demande(s) d\'achat en attente de validation, pour ' . money($demandes['montant'] ?? 0) . '.'
                : null,
        ];
    }

    /* ================================================================== *
     *  VENTES — Commercial
     * ================================================================== */

    public static function sales(): array
    {
        $dashboard = SalesService::dashboard(30);
        $resume    = $dashboard['resume'] ?? [];
        $kpis      = AnalyticsService::kpis();

        $enCours = (int) ($resume['en_cours'] ?? 0);

        return [
            'titre'     => 'Ventes — activité commerciale',
            'sousTitre' => 'Chiffre d\'affaires, reliquats et clients sur 30 jours. Les commandes bloquées remontent avant les analyses.',
            'kpis'      => [
                self::kpi('Chiffre d\'affaires (30 j)', money($resume['ca'] ?? 0), (int) ($resume['commandes'] ?? 0) . ' commande(s)'),
                self::kpi('Marge (30 j)', money($resume['marge'] ?? 0), percent($kpis['taux_marge_30j'] ?? 0) . ' du CA'),
                self::kpi('Panier moyen', money($resume['panier_moyen'] ?? 0), 'Sur la période courante'),
                self::kpi('Commandes en cours', (string) $enCours, (int) ($resume['avec_reliquat'] ?? 0) . ' avec reliquat', $enCours > 0 ? 'warning' : 'neutral'),
                self::kpi('Taux de service', percent($kpis['taux_service'] ?? 0), (int) ($kpis['retours_30j'] ?? 0) . ' retour(s) sur 30 jours'),
            ],
            'alertes'   => self::alertes(['BACKORDER', 'STOCKOUT'], 5),
            'tables'    => [
                [
                    'titre'    => 'Meilleurs clients (30 jours)',
                    'lien'     => ['href' => '/customers', 'label' => 'Fiches clients'],
                    'colonnes' => [
                        ['label' => 'Code', 'key' => 'code', 'format' => 'mono'],
                        ['label' => 'Client', 'key' => 'name'],
                        ['label' => 'Commandes', 'key' => 'commandes', 'format' => 'int'],
                        ['label' => 'CA', 'key' => 'ca', 'format' => 'money'],
                    ],
                    'lignes'   => $dashboard['top_clients'] ?? [],
                    'vide'     => 'Aucune commande client sur les 30 derniers jours.',
                ],
                [
                    'titre'    => 'Répartition par statut',
                    'lien'     => ['href' => '/sales', 'label' => 'Toutes les commandes'],
                    'colonnes' => [
                        ['label' => 'Statut', 'key' => 'status', 'format' => 'pill'],
                        ['label' => 'Commandes', 'key' => 'total', 'format' => 'int'],
                        ['label' => 'Montant', 'key' => 'montant', 'format' => 'money'],
                    ],
                    'lignes'   => $dashboard['par_statut'] ?? [],
                    'vide'     => 'Aucune commande sur la période.',
                ],
            ],
            'actions'   => [
                ['href' => '/sales', 'label' => 'Commandes clients'],
                ['href' => '/deliveries', 'label' => 'Livraisons'],
                ['href' => '/returns', 'label' => 'Retours clients'],
                ['href' => '/analytics', 'label' => 'Analyse des ventes'],
            ],
        ];
    }

    /* ================================================================== *
     *  ANALYTIQUE — Analyste / Direction
     * ================================================================== */

    public static function analytics(): array
    {
        $kpis = AnalyticsService::kpis();

        $anomalies = Database::select(
            "SELECT a.anomaly_type, a.severity, a.status, a.detected_at,
                    p.sku, p.name AS produit
               FROM anomaly_detections a
               LEFT JOIN products p ON p.id = a.product_id
              ORDER BY FIELD(a.severity,'CRITICAL','HIGH','MEDIUM','LOW','INFO') ASC, a.detected_at DESC
              LIMIT 8"
        );

        $recommandations = Database::select(
            "SELECT title, rec_type, impact_level, status, estimated_value
               FROM ai_recommendations
              ORDER BY FIELD(impact_level,'HIGH','MEDIUM','LOW') ASC, id DESC
              LIMIT 8"
        );

        $precision = $kpis['precision_previsions'] ?? null;

        return [
            'titre'     => 'Analytique — intelligence supply chain',
            'sousTitre' => 'Rotation, prévisions et anomalies détectées. Les problèmes détectés passent avant les tendances.',
            'kpis'      => [
                self::kpi('Rotation du stock', number_format((float) ($kpis['rotation_stock'] ?? 0), 2, ',', ' ') . '×', 'Sur 90 jours glissants'),
                self::kpi('Couverture', number_format((float) ($kpis['couverture_jours'] ?? 0), 0, ',', ' ') . ' j', 'Jours de stock disponibles'),
                self::kpi('Taux de rupture', percent($kpis['taux_rupture'] ?? 0), 'Commandes non servies', (float) ($kpis['taux_rupture'] ?? 0) > 5 ? 'warning' : 'neutral'),
                self::kpi('Précision des prévisions', $precision === null ? '—' : percent($precision), 'Erreur comparée au réel sur 90 jours'),
                self::kpi('Anomalies ouvertes', (string) (int) ($kpis['anomalies_ouvertes'] ?? 0), (int) ($kpis['recommandations_nouvelles'] ?? 0) . ' recommandation(s) à décider', (int) ($kpis['anomalies_ouvertes'] ?? 0) > 0 ? 'warning' : 'neutral'),
            ],
            'alertes'   => self::alertes(['STOCKOUT_RISK', 'DEAD_STOCK', 'OVERSTOCK', 'STOCKOUT'], 5),
            'tables'    => [
                [
                    'titre'    => 'Anomalies détectées',
                    'lien'     => ['href' => '/anomalies', 'label' => 'Toutes les anomalies'],
                    'colonnes' => [
                        ['label' => 'Type', 'key' => 'anomaly_type', 'format' => 'pill'],
                        ['label' => 'Gravité', 'key' => 'severity', 'format' => 'pill'],
                        ['label' => 'Produit', 'key' => 'produit'],
                        ['label' => 'Statut', 'key' => 'status', 'format' => 'pill'],
                        ['label' => 'Détectée le', 'key' => 'detected_at', 'format' => 'date'],
                    ],
                    'lignes'   => $anomalies,
                    'vide'     => 'Aucune anomalie détectée.',
                ],
                [
                    'titre'    => 'Recommandations IA',
                    'lien'     => ['href' => '/ai/recommendations', 'label' => 'Toutes les recommandations'],
                    'colonnes' => [
                        ['label' => 'Recommandation', 'key' => 'title'],
                        ['label' => 'Type', 'key' => 'rec_type', 'format' => 'pill'],
                        ['label' => 'Impact', 'key' => 'impact_level', 'format' => 'pill'],
                        ['label' => 'Statut', 'key' => 'status', 'format' => 'pill'],
                        ['label' => 'Valeur estimée', 'key' => 'estimated_value', 'format' => 'money'],
                    ],
                    'lignes'   => $recommandations,
                    'vide'     => 'Aucune recommandation générée.',
                ],
            ],
            'actions'   => [
                ['href' => '/analytics', 'label' => 'Analytique détaillée'],
                ['href' => '/risks', 'label' => 'Risques de rupture'],
                ['href' => '/forecasts', 'label' => 'Prévisions de demande'],
                ['href' => '/ai/simulations', 'label' => 'Simuler un scénario'],
            ],
        ];
    }

    /* ================================================================== *
     *  HELPERS DE PRÉSENTATION
     * ================================================================== */

    /** Construit une carte KPI. */
    private static function kpi(string $label, string $value, string $hint = '', string $tone = 'neutral'): array
    {
        return ['label' => $label, 'value' => $value, 'hint' => $hint, 'tone' => $tone];
    }

    /**
     * Alertes ouvertes des types demandés, les plus graves d'abord.
     *
     * @param list<string> $types
     * @return list<array{severity:string,title:string,message:string,meta:string,link:string}>
     */
    private static function alertes(array $types, int $limit): array
    {
        if ($types === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($types), '?'));
        $rows = Database::select(
            "SELECT id, alert_type, severity, title, message, entity_reference, triggered_at
               FROM alerts
              WHERE status = 'OPEN' AND alert_type IN ({$placeholders})
              ORDER BY FIELD(severity,'CRITICAL','HIGH','MEDIUM','LOW','INFO') ASC, triggered_at DESC
              LIMIT {$limit}",
            array_values($types)
        );

        return array_map(static fn (array $row): array => [
            'severity' => (string) $row['severity'],
            'title'    => (string) $row['title'],
            'message'  => (string) $row['message'],
            'meta'     => trim(str_replace('_', ' ', (string) $row['alert_type'])) . ' · ' . (string) ($row['entity_reference'] ?? '') . ' · ' . (string) $row['triggered_at'],
            'link'     => '/alerts/' . (int) $row['id'],
        ], $rows);
    }
}
