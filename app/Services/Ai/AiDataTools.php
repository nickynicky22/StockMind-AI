<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\Rbac;
use App\Services\AnalyticsService;
use Closure;

/**
 * AiDataTools — accès en lecture seule aux données réelles de l'entreprise.
 *
 * L'IA ne reçoit jamais de SQL libre : elle appelle un jeu d'outils nommés,
 * chacun avec sa permission, ses requêtes préparées et sa provenance affichée.
 * Chaque résultat contient la date d'observation et la liste des tables lues,
 * de sorte que tout chiffre cité dans une réponse est traçable.
 *
 * Rôles : un outil n'est disponible que si l'utilisateur possède la permission
 * déclarée. Un magasinier n'obtient donc ni le chiffre d'affaires, ni les
 * données utilisateurs.
 */
final class AiDataTools
{
    /**
     * Catalogue des outils : clé => libellé, permission requise, description.
     *
     * @var array<string,array{label:string,permission:string,description:string}>
     */
    public const TOOLS = [
        'kpis' => [
            'label'       => 'KPI du tableau de bord',
            'permission'  => 'dashboard.view',
            'description' => 'Valeur du stock, références actives, ruptures, sous-seuil, rotation, couverture, taux de service.',
        ],
        'stock' => [
            'label'       => 'Niveaux de stock et seuils',
            'permission'  => 'stock.view',
            'description' => 'Quantités disponibles par produit, seuil minimum, valeur, entrepôt.',
        ],
        'ruptures' => [
            'label'       => 'Prévision des ruptures',
            'permission'  => 'stock.view',
            'description' => 'Jours de stock restants, probabilité de rupture, quantité conseillée et délai fournisseur.',
        ],
        'mouvements' => [
            'label'       => 'Mouvements de stock',
            'permission'  => 'movements.view',
            'description' => 'Entrées, sorties et transferts des derniers jours, avec quantités et valeurs.',
        ],
        'achats' => [
            'label'       => 'Commandes et réceptions',
            'permission'  => 'purchases.view',
            'description' => 'Commandes fournisseurs en retard, montants engagés, réceptions attendues.',
        ],
        'fournisseurs' => [
            'label'       => 'Fournisseurs',
            'permission'  => 'purchases.view',
            'description' => 'Score global, ponctualité, qualité, délai et niveau de risque.',
        ],
        'ventes' => [
            'label'       => 'Ventes et chiffre d\'affaires',
            'permission'  => 'sales.view',
            'description' => 'Chiffre d\'affaires, marge, meilleurs produits et évolution mensuelle.',
        ],
        'entrepots' => [
            'label'       => 'Entrepôts',
            'permission'  => 'warehouses.view',
            'description' => 'Valeur, références et activité par entrepôt.',
        ],
        'alertes' => [
            'label'       => 'Alertes',
            'permission'  => 'alerts.view',
            'description' => 'Alertes ouvertes, criticité et ancienneté.',
        ],
        'utilisateurs' => [
            'label'       => 'Utilisateurs et rôles',
            'permission'  => 'users.view',
            'description' => 'Comptes actifs par rôle (donnée de direction).',
        ],
        'anomalies' => [
            'label'       => 'Anomalies détectées',
            'permission'  => 'ai.anomaly_view',
            'description' => 'Mouvements inhabituels, écarts d\'inventaire et commandes bloquées.',
        ],
    ];

    /** @var Closure(string):bool */
    private Closure $can;

    /** @param (Closure(string):bool)|null $can Vérificateur de permission (test ou contexte système). */
    public function __construct(?Closure $can = null)
    {
        $this->can = $can ?? static fn (string $permission): bool => Rbac::can($permission);
    }

    /**
     * Filtre le catalogue selon les permissions accordées.
     * Fonction pure : elle ne lit ni la session ni la base.
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    public static function allowedTools(array $permissions, bool $admin = false): array
    {
        if ($admin) {
            return array_keys(self::TOOLS);
        }

        $autorises = [];
        foreach (self::TOOLS as $cle => $outil) {
            foreach ($permissions as $accordee) {
                if ($accordee === '*' || $accordee === $outil['permission']) {
                    $autorises[] = $cle;
                    break;
                }
                if (str_ends_with($accordee, '.*')
                    && str_starts_with($outil['permission'], substr($accordee, 0, -2) . '.')) {
                    $autorises[] = $cle;
                    break;
                }
            }
        }

        return $autorises;
    }

    /** Outils accessibles à l'utilisateur courant. @return list<string> */
    public function available(): array
    {
        $outils = [];
        foreach (self::TOOLS as $cle => $outil) {
            if (($this->can)($outil['permission'])) {
                $outils[] = $cle;
            }
        }
        return $outils;
    }

    public function can(string $tool): bool
    {
        $outil = self::TOOLS[$tool] ?? null;
        return $outil !== null && ($this->can)($outil['permission']);
    }

    /**
     * Lit un outil et renvoie les données avec leur provenance.
     *
     * @param array<string,mixed> $params
     * @return array{tool:string,label:string,as_of:string,sources:list<string>,data:array}
     */
    public function fetch(string $tool, array $params = []): array
    {
        if (!isset(self::TOOLS[$tool])) {
            throw BusinessException::invalid("Outil de données inconnu : {$tool}.");
        }
        if (!$this->can($tool)) {
            throw new \RuntimeException("Accès refusé à l'outil de données « {$tool} ».");
        }

        $lecture = match ($tool) {
            'kpis'         => $this->kpis(),
            'stock'        => $this->stock(),
            'ruptures'     => $this->ruptures($params),
            'mouvements'   => $this->mouvements($params),
            'achats'       => $this->achats(),
            'fournisseurs' => $this->fournisseurs(),
            'ventes'       => $this->ventes(),
            'entrepots'    => $this->entrepots(),
            'alertes'      => $this->alertes(),
            'utilisateurs' => $this->utilisateurs(),
            'anomalies'    => $this->anomalies(),
            default        => ['sources' => [], 'data' => []],
        };

        return [
            'tool'    => $tool,
            'label'   => self::TOOLS[$tool]['label'],
            'as_of'   => now(),
            'sources' => $lecture['sources'],
            'data'    => $lecture['data'],
        ];
    }

    /* ================================================================== *
     *  OUTILS
     * ================================================================== */

    /** @return array{sources:list<string>,data:array} */
    private function kpis(): array
    {
        $kpis = AnalyticsService::kpis();

        return [
            'sources' => ['stock_items', 'products', 'sales_orders', 'alerts'],
            'data'    => [
                'date_du_jour'          => date('Y-m-d'),
                'valeur_stock'          => (float) ($kpis['valeur_stock'] ?? 0),
                'references_actives'    => (int) ($kpis['references_actives'] ?? 0),
                'references_en_rupture' => (int) ($kpis['references_en_rupture'] ?? 0),
                'references_sous_seuil' => (int) ($kpis['references_sous_seuil'] ?? 0),
                'references_surstock'   => (int) ($kpis['references_surstock'] ?? 0),
                'ca_30j'                => (float) ($kpis['ca_30j'] ?? 0),
                'taux_marge_30j'        => (float) ($kpis['taux_marge_30j'] ?? 0),
                'taux_service'          => (float) ($kpis['taux_service'] ?? 0),
                'rotation_stock'        => (float) ($kpis['rotation_stock'] ?? 0),
                'couverture_jours'      => (float) ($kpis['couverture_jours'] ?? 0),
                'alertes_critiques'     => (int) ($kpis['alertes_critiques'] ?? 0),
            ],
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function stock(): array
    {
        $lignes = Database::select(
            "SELECT p.sku, p.name, p.min_stock,
                    COALESCE(SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked), 0) AS qty_disponible,
                    COALESCE(SUM((si.qty_on_hand - si.qty_reserved - si.qty_blocked) * si.unit_cost), 0) AS valeur
               FROM products p
               LEFT JOIN stock_items si ON si.product_id = p.id
              WHERE p.deleted_at IS NULL AND p.is_active = 1
              GROUP BY p.id, p.sku, p.name, p.min_stock
              ORDER BY (COALESCE(SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked), 0) - p.min_stock) ASC
              LIMIT 15"
        );

        $total = Database::selectOne(
            "SELECT COUNT(DISTINCT p.id) AS nb_references,
                    COALESCE(SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked), 0) AS quantite,
                    COALESCE(SUM((si.qty_on_hand - si.qty_reserved - si.qty_blocked) * si.unit_cost), 0) AS valeur
               FROM products p
               LEFT JOIN stock_items si ON si.product_id = p.id
              WHERE p.deleted_at IS NULL AND p.is_active = 1"
        );

        return [
            'sources' => ['products', 'stock_items'],
            'data'    => [
                'totaux'  => [
                    'references' => (int) ($total['nb_references'] ?? 0),
                    'quantite'   => (float) ($total['quantite'] ?? 0),
                    'valeur'     => (float) ($total['valeur'] ?? 0),
                ],
                'sous_seuil_ou_proches' => array_map(
                    static fn (array $l): array => [
                        'sku'             => (string) $l['sku'],
                        'produit'         => (string) $l['name'],
                        'stock_actuel'    => (float) $l['qty_disponible'],
                        'seuil_minimum'   => (float) $l['min_stock'],
                        'valeur'          => (float) $l['valeur'],
                    ],
                    $lignes
                ),
            ],
        ];
    }

    /** @param array<string,mixed> $params @return array{sources:list<string>,data:array} */
    private function ruptures(array $params): array
    {
        $limit = max(1, min((int) ($params['limit'] ?? 10), 30));
        $risques = AnalyticsService::stockoutRisk(120);
        $risques = array_values(array_filter(
            $risques,
            static fn (array $r): bool => (float) ($r['couverture_jours'] ?? 0) < 90
                || in_array((string) ($r['niveau_risque'] ?? ''), ['ELEVE', 'CRITIQUE', 'RUPTURE_PROBABLE'], true)
        ));
        usort($risques, static fn (array $a, array $b): int => ((float) ($b['probabilite'] ?? 0)) <=> ((float) ($a['probabilite'] ?? 0)));

        return [
            'sources' => ['v_stock_availability', 'sales_order_lines', 'suppliers'],
            'data'    => array_map(
                static fn (array $r): array => [
                    'sku'                  => (string) ($r['sku'] ?? ''),
                    'produit'              => (string) ($r['name'] ?? ''),
                    'stock_disponible'     => (float) ($r['stock_disponible'] ?? 0),
                    'couverture_jours'     => (float) ($r['couverture_jours'] ?? 0),
                    'consommation_journaliere' => (float) ($r['demande_journaliere'] ?? 0),
                    'delai_fournisseur_j'  => (float) ($r['delai_fournisseur'] ?? 0),
                    'probabilite_rupture'  => (float) ($r['probabilite'] ?? 0),
                    'quantite_conseillee'  => (float) ($r['quantite_recommandee'] ?? 0),
                    'niveau_risque'        => (string) ($r['niveau_risque'] ?? ''),
                ],
                array_slice($risques, 0, $limit)
            ),
        ];
    }

    /** @param array<string,mixed> $params @return array{sources:list<string>,data:array} */
    private function mouvements(array $params): array
    {
        $jours = max(1, min((int) ($params['days'] ?? 7), 90));

        $totaux = Database::selectOne(
            "SELECT SUM(CASE WHEN direction = 'IN' THEN quantity ELSE 0 END) AS entrees,
                    SUM(CASE WHEN direction = 'OUT' THEN quantity ELSE 0 END) AS sorties,
                    SUM(CASE WHEN movement_type IN ('TRANSFER','CROSSDOCK') THEN quantity ELSE 0 END) AS transferts,
                    SUM(CASE WHEN direction = 'IN' THEN total_cost ELSE 0 END) AS valeur_entrees,
                    SUM(CASE WHEN direction = 'OUT' THEN total_cost ELSE 0 END) AS valeur_sorties,
                    COUNT(*) AS mouvements
               FROM stock_movements
              WHERE performed_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)",
            [':d' => $jours]
        );

        $recent = Database::select(
            "SELECT m.reference, m.movement_type, m.direction, m.quantity, m.performed_at,
                    p.sku, p.name AS produit
               FROM stock_movements m
               LEFT JOIN products p ON p.id = m.product_id
              ORDER BY m.performed_at DESC, m.id DESC
              LIMIT 8"
        );

        return [
            'sources' => ['stock_movements', 'products'],
            'data'    => [
                'periode_jours' => $jours,
                'totaux'        => [
                    'entrees'        => (float) ($totaux['entrees'] ?? 0),
                    'sorties'        => (float) ($totaux['sorties'] ?? 0),
                    'transferts'     => (float) ($totaux['transferts'] ?? 0),
                    'valeur_entrees' => (float) ($totaux['valeur_entrees'] ?? 0),
                    'valeur_sorties' => (float) ($totaux['valeur_sorties'] ?? 0),
                    'mouvements'     => (int) ($totaux['mouvements'] ?? 0),
                ],
                'derniers' => array_map(
                    static fn (array $m): array => [
                        'reference' => (string) ($m['reference'] ?? ''),
                        'type'      => (string) ($m['movement_type'] ?? ''),
                        'sens'      => (string) ($m['direction'] ?? ''),
                        'quantite'  => (float) ($m['quantity'] ?? 0),
                        'produit'   => (string) ($m['sku'] ?? '') . ' — ' . (string) ($m['produit'] ?? ''),
                        'date'      => (string) ($m['performed_at'] ?? ''),
                    ],
                    $recent
                ),
            ],
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function achats(): array
    {
        $retards = Database::select(
            "SELECT po.reference, s.name AS fournisseur, po.expected_date,
                    DATEDIFF(CURDATE(), po.expected_date) AS jours_retard,
                    po.total_amount, po.status
               FROM purchase_orders po
               JOIN suppliers s ON s.id = po.supplier_id
              WHERE po.expected_date < CURDATE()
                AND po.status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')
              ORDER BY jours_retard DESC
              LIMIT 10"
        );

        $totaux = Database::selectOne(
            "SELECT COUNT(*) AS en_cours,
                    COALESCE(SUM(total_amount), 0) AS montant_en_cours
               FROM purchase_orders
              WHERE status IN ('DRAFT','APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')"
        );

        return [
            'sources' => ['purchase_orders', 'suppliers', 'goods_receipts'],
            'data'    => [
                'commandes_en_cours'   => (int) ($totaux['en_cours'] ?? 0),
                'montant_en_cours'     => (float) ($totaux['montant_en_cours'] ?? 0),
                'commandes_en_retard'  => count($retards),
                'retards'              => array_map(
                    static fn (array $r): array => [
                        'reference'      => (string) $r['reference'],
                        'fournisseur'    => (string) $r['fournisseur'],
                        'date_prevue'    => (string) $r['expected_date'],
                        'jours_retard'   => (int) $r['jours_retard'],
                        'montant'        => (float) $r['total_amount'],
                        'statut'         => (string) $r['status'],
                    ],
                    $retards
                ),
            ],
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function fournisseurs(): array
    {
        $lignes = Database::select(
            "SELECT s.name, s.score_global, s.score_timeliness, s.score_quality, s.risk_level,
                    s.default_lead_time,
                    COUNT(po.id) AS commandes,
                    SUM(CASE WHEN po.is_late = 1 THEN 1 ELSE 0 END) AS retards
               FROM suppliers s
               LEFT JOIN purchase_orders po ON po.supplier_id = s.id
              WHERE s.deleted_at IS NULL
              GROUP BY s.id, s.name, s.score_global, s.score_timeliness, s.score_quality, s.risk_level, s.default_lead_time
              ORDER BY s.score_global IS NULL, s.score_global ASC
              LIMIT 12"
        );

        return [
            'sources' => ['suppliers', 'purchase_orders', 'supplier_scorecards'],
            'data'    => array_map(
                static fn (array $s): array => [
                    'fournisseur'      => (string) $s['name'],
                    'score_global'     => $s['score_global'] !== null ? (float) $s['score_global'] : null,
                    'ponctualite'      => $s['score_timeliness'] !== null ? (float) $s['score_timeliness'] : null,
                    'qualite'          => $s['score_quality'] !== null ? (float) $s['score_quality'] : null,
                    'risque'           => (string) ($s['risk_level'] ?? ''),
                    'delai_jours'      => (float) ($s['default_lead_time'] ?? 0),
                    'commandes'        => (int) $s['commandes'],
                    'retards'          => (int) $s['retards'],
                ],
                $lignes
            ),
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function ventes(): array
    {
        $totaux = Database::selectOne(
            "SELECT COUNT(*) AS commandes,
                    COALESCE(SUM(total_amount), 0) AS ca
               FROM sales_orders
              WHERE status NOT IN ('CANCELLED','DRAFT')
                AND order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
        );

        $mensuel = Database::select(
            "SELECT DATE_FORMAT(order_date, '%Y-%m') AS mois,
                    COUNT(*) AS commandes,
                    COALESCE(SUM(total_amount), 0) AS ca
               FROM sales_orders
              WHERE status NOT IN ('CANCELLED','DRAFT')
                AND order_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
              GROUP BY mois
              ORDER BY mois ASC"
        );

        $top = AnalyticsService::topProducts('ca', 90, 8);

        return [
            'sources' => ['sales_orders', 'sales_order_lines', 'products'],
            'data'    => [
                'periode_jours' => 30,
                'commandes'     => (int) ($totaux['commandes'] ?? 0),
                'chiffre_affaires' => (float) ($totaux['ca'] ?? 0),
                'par_mois'      => array_map(
                    static fn (array $m): array => [
                        'mois'             => (string) $m['mois'],
                        'commandes'        => (int) $m['commandes'],
                        'chiffre_affaires' => (float) $m['ca'],
                    ],
                    $mensuel
                ),
                'meilleurs_produits' => array_map(
                    static fn (array $p): array => [
                        'sku'        => (string) ($p['sku'] ?? ''),
                        'produit'    => (string) ($p['name'] ?? ''),
                        'quantite'   => (float) ($p['quantite'] ?? 0),
                        'ca'         => (float) ($p['ca'] ?? 0),
                        'marge'      => (float) ($p['marge'] ?? 0),
                        'taux_marge' => (float) ($p['taux_marge'] ?? 0),
                    ],
                    $top
                ),
            ],
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function entrepots(): array
    {
        $lignes = AnalyticsService::stockByWarehouse();

        return [
            'sources' => ['warehouses', 'stock_items'],
            'data'    => array_map(
                static fn (array $w): array => [
                    'entrepot'   => (string) ($w['name'] ?? ''),
                    'references' => (int) ($w['references_produits'] ?? 0),
                    'quantite'   => (float) ($w['quantite'] ?? 0),
                    'valeur'     => (float) ($w['valeur'] ?? 0),
                ],
                $lignes
            ),
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function alertes(): array
    {
        $parStatut = Database::select(
            'SELECT status, severity, COUNT(*) AS nombre
               FROM alerts
              GROUP BY status, severity'
        );

        $ouvertes = Database::select(
            "SELECT title, severity, alert_type, triggered_at
               FROM alerts
              WHERE status = 'OPEN'
              ORDER BY FIELD(severity,'CRITICAL','HIGH','MEDIUM','LOW','INFO') ASC, triggered_at ASC
              LIMIT 10"
        );

        return [
            'sources' => ['alerts'],
            'data'    => [
                'repartition' => array_map(
                    static fn (array $a): array => [
                        'statut'   => (string) $a['status'],
                        'criticite'=> (string) $a['severity'],
                        'nombre'   => (int) $a['nombre'],
                    ],
                    $parStatut
                ),
                'ouvertes' => array_map(
                    static fn (array $a): array => [
                        'titre'      => (string) $a['title'],
                        'criticite'  => (string) $a['severity'],
                        'type'       => (string) $a['alert_type'],
                        'declenchee' => (string) $a['triggered_at'],
                    ],
                    $ouvertes
                ),
            ],
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function utilisateurs(): array
    {
        $lignes = Database::select(
            "SELECT r.code, COUNT(DISTINCT u.id) AS comptes
               FROM roles r
               LEFT JOIN user_roles ur ON ur.role_id = r.id
               LEFT JOIN users u ON u.id = ur.user_id AND u.deleted_at IS NULL AND u.is_active = 1
              GROUP BY r.code
              ORDER BY comptes DESC"
        );

        return [
            'sources' => ['users', 'roles', 'user_roles'],
            'data'    => array_map(
                static fn (array $r): array => [
                    'role'    => (string) $r['code'],
                    'comptes' => (int) $r['comptes'],
                ],
                $lignes
            ),
        ];
    }

    /** @return array{sources:list<string>,data:array} */
    private function anomalies(): array
    {
        $lignes = Database::select(
            "SELECT a.reference, a.anomaly_type, a.title, a.severity, a.status, a.detected_at, p.sku
               FROM anomaly_detections a
               LEFT JOIN products p ON p.id = a.product_id
              ORDER BY FIELD(a.severity,'CRITICAL','HIGH','MEDIUM','LOW','INFO') ASC, a.detected_at DESC
              LIMIT 10"
        );

        return [
            'sources' => ['anomaly_detections', 'products'],
            'data'    => array_map(
                static fn (array $a): array => [
                    'reference'   => (string) ($a['reference'] ?? ''),
                    'type'        => (string) ($a['anomaly_type'] ?? ''),
                    'titre'       => (string) ($a['title'] ?? ''),
                    'criticite'   => (string) ($a['severity'] ?? ''),
                    'statut'      => (string) ($a['status'] ?? ''),
                    'sku'         => (string) ($a['sku'] ?? ''),
                    'detectee_le' => (string) ($a['detected_at'] ?? ''),
                ],
                $lignes
            ),
        ];
    }
}
