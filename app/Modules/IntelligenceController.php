<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\AlertEngine;
use App\Core\AiGuard;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Concerns\PaginatesSql;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Request;
use App\Core\Response;
use App\Services\Ai\AiDataTools;
use App\Services\Ai\AiExplainService;
use App\Services\Ai\AiExportService;
use App\Services\Ai\CopilotService;
use App\Services\Ai\DailyBriefingService;
use App\Services\Ai\IntelligenceEngine;
use App\Services\AnalyticsService;

/**
 * IntelligenceController — analytics, intelligence artificielle et alertes.
 */
final class IntelligenceController extends Controller
{
    use PaginatesSql;

    /* ================================================================== *
     *  TABLEAU DE BORD ET ANALYTIQUE
     * ================================================================== */

    /** GET /api/dashboard — synthèse destinée à la direction */
    public function dashboard(Request $request): Response
    {
        $days = max(7, min($request->queryInt('days', 30), 365));

        return Response::success([
            'kpis'          => AnalyticsService::kpis(),
            'tendances'     => AnalyticsService::trends($days),
            'alertes'       => AlertEngine::statistics(),
            'risques'       => [
                'rupture'   => array_slice(AnalyticsService::stockoutRisk(20), 0, 10),
                'surstock'  => array_slice(AnalyticsService::overstockRisk(20), 0, 10),
                'peremption' => array_slice(AnalyticsService::expiryAnalysis(60), 0, 10),
            ],
            'entrepots'     => AnalyticsService::warehouseThroughput($days),
            'top_produits'  => AnalyticsService::topProducts('ca', $days, 10),
            'ia'            => [
                'configuree'        => Config::isAiConfigured(),
                'recommandations'   => (int) Database::scalar("SELECT COUNT(*) FROM ai_recommendations WHERE status = 'PENDING'"),
                'decisions_attente' => (int) Database::scalar("SELECT COUNT(*) FROM ai_decisions WHERE status = 'PENDING'"),
                'anomalies'         => (int) Database::scalar("SELECT COUNT(*) FROM anomaly_detections WHERE status IN ('NEW','INVESTIGATING')"),
                'fiabilite_prev'    => AnalyticsService::forecastAccuracy(),
            ],
            'generated_at'  => now(),
        ]);
    }

    /** GET /api/analytics/kpis */
    public function kpis(Request $request): Response
    {
        return Response::success([
            'kpis'     => AnalyticsService::kpis(),
            'rotation' => AnalyticsService::inventoryTurnover($request->queryInt('days', 90)),
            'service'  => AnalyticsService::serviceLevel($request->queryInt('days', 90)),
            'fiabilite_previsions' => AnalyticsService::forecastAccuracy(),
        ]);
    }

    /** GET /api/analytics/trends */
    public function trends(Request $request): Response
    {
        return Response::success(AnalyticsService::trends(max(7, min($request->queryInt('days', 90), 730))));
    }

    /** GET /api/analytics/stock */
    public function stockAnalytics(Request $request): Response
    {
        return Response::success([
            'par_categorie' => AnalyticsService::stockByCategory(),
            'par_entrepot'  => AnalyticsService::stockByWarehouse(),
            'rotation'      => AnalyticsService::inventoryTurnover($request->queryInt('days', 90)),
            'abc_xyz'       => Database::select(
                "SELECT abc_xyz_class, COUNT(*) AS produits,
                        COALESCE(SUM(selling_price * safety_stock), 0) AS valeur
                 FROM products WHERE deleted_at IS NULL AND abc_xyz_class IS NOT NULL
                 GROUP BY abc_xyz_class ORDER BY abc_xyz_class ASC"
            ),
        ]);
    }

    /** GET /api/analytics/warehouses */
    public function warehouseAnalytics(Request $request): Response
    {
        return Response::success([
            'performance' => AnalyticsService::warehousePerformance($request->query('from'), $request->query('to')),
            'flux'        => AnalyticsService::warehouseThroughput($request->queryInt('days', 30)),
        ]);
    }

    /** GET /api/analytics/risks */
    public function riskAnalytics(Request $request): Response
    {
        $limit      = max(1, min($request->queryInt('limit', 100), 500));
        $warehouse  = $request->queryInt('warehouse_id') ?: null;
        $category   = $request->queryInt('category_id') ?: null;

        return Response::success([
            'rupture'    => AnalyticsService::stockoutRisk($limit, $warehouse, $category),
            'surstock'   => AnalyticsService::overstockRisk($limit, $warehouse, $category),
            'peremption' => AnalyticsService::expiryAnalysis($request->queryInt('days', 60)),
        ]);
    }

    /** POST /api/analytics/abc-xyz — recalcule la classification */
    public function recomputeAbcXyz(Request $request): Response
    {
        $result = AnalyticsService::classifyAbcXyz(max(30, min($request->input('history_days', 180), 730)), true);
        return Response::success($result, 'Classification ABC/XYZ recalculée.');
    }

    /** GET /api/analytics/products/top */
    public function topProducts(Request $request): Response
    {
        $metric = in_array($request->query('metric'), ['ca', 'quantite', 'marge'], true)
            ? (string) $request->query('metric')
            : 'ca';

        return Response::success(AnalyticsService::topProducts(
            $metric,
            max(7, min($request->queryInt('days', 90), 730)),
            max(1, min($request->queryInt('limit', 20), 200))
        ));
    }

    /** GET /api/analytics/returns */
    public function returnAnalytics(Request $request): Response
    {
        $days = max(30, min($request->queryInt('days', 180), 730));
        return Response::success([
            'analyse'      => AnalyticsService::returnAnalysis($days),
            'taux_retour'  => AnalyticsService::returnRate($days),
        ]);
    }

    /** POST /api/analytics/snapshot — fige les KPI du jour */
    public function snapshot(Request $request): Response
    {
        $count = AnalyticsService::snapshotKpis();
        return Response::created(['metriques' => $count], "{$count} indicateur(s) figé(s) pour aujourd'hui.");
    }

    /** GET /api/analytics/snapshots — historique des KPI */
    public function snapshotHistory(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'metric_code', $request->query('metric_code'), 'metric');
        $this->addDateRange($where, $params, 'snapshot_date', $request->query('date_from'), $request->query('date_to'), 'snap');

        return $this->paginateSql(
            '*',
            'FROM kpi_snapshots WHERE ' . implode(' AND ', $where),
            $params,
            'snapshot_date DESC, metric_code ASC',
            $this->page($request),
            $this->perPage($request, 100)
        );
    }

    /* ================================================================== *
     *  INTELLIGENCE ARTIFICIELLE
     * ================================================================== */

    /** GET /api/ai/status */
    public function aiStatus(Request $request): Response
    {
        return Response::success((new CopilotService())->status());
    }

    /** GET /api/ai/forecasts */
    public function forecasts(Request $request): Response
    {
        $where = ['f.forecast_date >= CURDATE()'];
        $params = [];
        $this->addEqual($where, $params, 'f.product_id', $request->queryInt('product_id'), 'pid');
        $this->addEqual($where, $params, 'f.warehouse_id', $request->queryInt('warehouse_id'), 'wid');

        return $this->paginateSql(
            'f.*, p.sku, p.name AS product_name, w.name AS warehouse_name',
            'FROM demand_forecasts f
             JOIN products p ON p.id = f.product_id
             LEFT JOIN warehouses w ON w.id = f.warehouse_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'f.forecast_date ASC, p.name ASC',
            $this->page($request),
            $this->perPage($request, 50)
        );
    }

    /** GET /api/ai/forecasts/{productId} — prévision à la demande pour un produit */
    public function forecastProduct(Request $request, string $productId): Response
    {
        return Response::success(IntelligenceEngine::forecastProduct(
            (int) $productId,
            max(7, min($request->queryInt('horizon', 30), 365)),
            max(1, min($request->queryInt('granularity', 7), 30))
        ));
    }

    /** POST /api/ai/forecasts/generate */
    public function generateForecasts(Request $request): Response
    {
        $result = IntelligenceEngine::persistForecasts(
            $request->input('product_id') !== null ? (int) $request->input('product_id') : null,
            max(1, min((int) ($request->input('limit') ?? 200), 1000))
        );

        $accuracy = IntelligenceEngine::evaluateForecasts();

        return Response::created($result + ['evaluation' => $accuracy], 'Prévisions générées.');
    }

    /** GET /api/ai/anomalies */
    public function anomalies(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'a.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'a.anomaly_type', $request->query('anomaly_type'), 'type');
        $this->addEqual($where, $params, 'a.severity', $request->query('severity'), 'sev');
        $this->addEqual($where, $params, 'a.product_id', $request->queryInt('product_id'), 'pid');

        return $this->paginateSql(
            'a.*, p.sku, p.name AS product_name, w.name AS warehouse_name, s.name AS supplier_name',
            'FROM anomaly_detections a
             LEFT JOIN products p ON p.id = a.product_id
             LEFT JOIN warehouses w ON w.id = a.warehouse_id
             LEFT JOIN suppliers s ON s.id = a.supplier_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'FIELD(a.severity, "CRITICAL","HIGH","MEDIUM","LOW","INFO") ASC, a.detected_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** GET /api/ai/anomalies/{id} — fiche complète avec historique d'audit */
    public function anomaly(Request $request, string $id): Response
    {
        $anomaly = Database::selectOne(
            'SELECT a.*, p.sku, p.name AS product_name, w.name AS warehouse_name, s.name AS supplier_name,
                    u.username AS investigator_name
               FROM anomaly_detections a
               LEFT JOIN products p ON p.id = a.product_id
               LEFT JOIN warehouses w ON w.id = a.warehouse_id
               LEFT JOIN suppliers s ON s.id = a.supplier_id
               LEFT JOIN users u ON u.id = a.investigated_by
              WHERE a.id = :id',
            [':id' => (int) $id]
        );

        if ($anomaly === null) {
            return Response::notFound('Anomalie introuvable.');
        }

        $anomaly['transitions'] = IntelligenceEngine::anomalyTransitions()[$anomaly['status']] ?? [];
        $anomaly['historique']  = Audit::history('anomaly_detection', (string) (int) $id);

        return Response::success($anomaly);
    }

    /**
     * POST /api/ai/anomalies/{id}/status — changement de statut motivé.
     *
     * Le commentaire est obligatoire : une décision d'investigation sans motif
     * n'est pas exploitable en audit. La transition est validée par le moteur
     * (cycle NEW → CONFIRMED → INVESTIGATING → RESOLVED | FALSE_POSITIVE).
     */
    public function updateAnomalyStatus(Request $request, string $id): Response
    {
        [$ok, $data] = $this->validate($request, [
            'status'  => 'required|string|in:CONFIRMED,INVESTIGATING,RESOLVED,FALSE_POSITIVE,IGNORED',
            'comment' => 'required|string|min:5|max:2000',
        ], ['status' => 'statut', 'comment' => 'commentaire']);
        if (!$ok) {
            return $data;
        }

        $result = IntelligenceEngine::updateAnomalyStatus(
            (int) $id,
            (string) $data['status'],
            (string) $data['comment'],
            (int) Auth::id()
        );

        return Response::success($result, 'Statut de l\'anomalie mis à jour.');
    }

    /** POST /api/ai/anomalies/detect */
    public function detectAnomalies(Request $request): Response
    {
        $result = IntelligenceEngine::persistAnomalies(max(1, min((int) ($request->input('limit') ?? 60), 500)));
        return Response::created($result, 'Détection d\'anomalies exécutée.');
    }

    /** GET /api/ai/recommendations */
    public function recommendations(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'r.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'r.rec_type', $request->query('rec_type'), 'type');
        $this->addEqual($where, $params, 'r.impact_level', $request->query('impact_level'), 'impact');
        $this->addEqual($where, $params, 'r.product_id', $request->queryInt('product_id'), 'pid');
        $this->addSearch($where, $params, ['r.title', 'r.summary'], is_string($request->query('search')) ? $request->query('search') : null);

        return $this->paginateSql(
            'r.*, p.sku, p.name AS product_name, s.name AS supplier_name',
            'FROM ai_recommendations r
             LEFT JOIN products p ON p.id = r.product_id
             LEFT JOIN suppliers s ON s.id = r.supplier_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'FIELD(r.priority, "URGENT","HIGH","NORMAL","LOW") ASC, r.confidence DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/ai/recommendations/generate */
    public function generateRecommendations(Request $request): Response
    {
        $result = IntelligenceEngine::persistRecommendations(max(1, min((int) ($request->input('limit') ?? 40), 300)));
        return Response::created($result, 'Recommandations générées.');
    }

    /** POST /api/ai/recommendations/{id}/decision — transforme en décision à valider */
    public function createDecision(Request $request, string $id): Response
    {
        $decisionId = IntelligenceEngine::createDecisionFromRecommendation((int) $id);
        return Response::created(['decision_id' => $decisionId], 'Décision créée, en attente d\'arbitrage.');
    }

    /** GET /api/ai/decisions */
    public function decisions(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'd.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'd.decision_type', $request->query('decision_type'), 'type');
        $this->addEqual($where, $params, 'd.risk_level', $request->query('risk_level'), 'risk');

        return $this->paginateSql(
            'd.*, u.username AS decided_by_name',
            'FROM ai_decisions d
             LEFT JOIN users u ON u.id = d.decided_by
             WHERE ' . implode(' AND ', $where),
            $params,
            'FIELD(d.status, "PENDING","APPROVED","REJECTED","EXECUTED") ASC, d.created_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/ai/decisions/{id}/decide */
    public function decide(Request $request, string $id): Response
    {
        $approved = filter_var($request->input('approved', false), FILTER_VALIDATE_BOOLEAN)
            || $request->input('decision') === 'APPROVED';

        $result = IntelligenceEngine::decide(
            (int) $id,
            $approved,
            (int) Auth::id(),
            $request->input('comment') !== null ? (string) $request->input('comment') : null,
            is_array($request->input('modified_payload')) ? $request->input('modified_payload') : null
        );

        return Response::success($result, $result['message'] ?? 'Décision enregistrée.');
    }

    /** POST /api/ai/simulate — simulation what-if */
    public function simulate(Request $request): Response
    {
        $parameters = $request->input('parameters');
        if (!is_array($parameters)) {
            return Response::error('INVALID_PARAMETERS', 'Le paramètre « parameters » est requis.', 422);
        }

        $scope  = is_array($request->input('scope')) ? $request->input('scope') : [];
        $result = IntelligenceEngine::simulate($parameters, $scope);

        if ($request->input('persist') !== null && filter_var($request->input('persist'), FILTER_VALIDATE_BOOLEAN)) {
            $id = IntelligenceEngine::persistSimulation(
                (string) ($request->input('name') ?? 'Simulation ' . date('d/m/Y H:i')),
                $parameters,
                $scope,
                $result,
                Auth::id()
            );
            $result['simulation_id'] = $id;
        }

        return Response::success($result, 'Simulation calculée.');
    }

    /**
     * GET /api/ai/simulations/compare?ids=1,2,3 — comparaison de 2 à 4 scénarios.
     *
     * La sélection est validée ici : nombre (2 à 4), existence et statut
     * COMPLETED. L'écran /ai/simulations/compare consomme exactement le même
     * contrat, ce qui évite deux implémentations de la même règle.
     */
    public function simulationComparison(Request $request): Response
    {
        $brut = $request->query('ids');
        $ids  = is_array($brut) ? $brut : explode(',', (string) $brut);
        $ids  = array_values(array_unique(array_filter(
            array_map(static fn ($v): int => (int) $v, $ids),
            static fn (int $v): bool => $v > 0
        )));

        if (count($ids) < 2 || count($ids) > 4) {
            return Response::error(
                'INVALID_SELECTION',
                'Sélectionnez entre 2 et 4 simulations enregistrées pour lancer une comparaison.',
                422
            );
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::select(
            "SELECT s.*, u.username AS created_by_name
               FROM simulations s
               LEFT JOIN users u ON u.id = s.created_by
              WHERE s.id IN ({$placeholders}) AND s.status = 'COMPLETED'",
            $ids
        );

        if (count($rows) < 2) {
            return Response::error(
                'NOT_FOUND',
                'Deux simulations complètes au minimum sont nécessaires pour comparer.',
                404
            );
        }

        // Ordre des colonnes = ordre de la sélection utilisateur.
        usort($rows, static fn (array $a, array $b): int => array_search((int) $a['id'], $ids, true) <=> array_search((int) $b['id'], $ids, true));

        return Response::success(['simulations' => $rows, 'ids' => $ids]);
    }

    /** GET /api/ai/simulations */
    public function simulations(Request $request): Response
    {
        return $this->paginateSql(
            's.*, u.username AS created_by_name',
            'FROM simulations s LEFT JOIN users u ON u.id = s.created_by WHERE 1=1',
            [],
            's.run_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/ai/copilot/ask — question au copilote */
    public function copilotAsk(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'question'          => 'required|string|max:4000',
            'conversation_uuid' => 'sometimes|string|max:64',
        ], ['question' => 'question']);
        if (!$ok) {
            return $data;
        }

        $attente = AiGuard::attempt('copilot', Auth::id(), max(1, Config::int('AI_RATE_LIMIT_MAX', 20)), 60);
        if ($attente !== null) {
            return Response::error(
                'AI_RATE_LIMITED',
                "Trop de questions au copilote en peu de temps. Réessayez dans {$attente} seconde(s).",
                429
            );
        }
        AiGuard::cleanup();

        $copilot = new CopilotService();
        $answer  = $copilot->ask(
            (string) $data['question'],
            (int) Auth::id(),
            $data['conversation_uuid'] ?? null,
            is_array($request->input('scope')) ? $request->input('scope') : []
        );

        return Response::success($answer);
    }

    /** GET /api/ai/copilot/conversations */
    public function copilotConversations(Request $request): Response
    {
        $copilot = new CopilotService();
        return Response::success($copilot->conversations((int) Auth::id(), 30));
    }

    /** GET /api/ai/copilot/conversations/{uuid} */
    public function copilotMessages(Request $request, string $uuid): Response
    {
        $copilot = new CopilotService();
        return Response::success($copilot->messages($uuid, (int) Auth::id(), 100));
    }

    /** POST /api/ai/copilot/messages/{id}/rate */
    public function rateMessage(Request $request, string $id): Response
    {
        $helpful = filter_var($request->input('helpful', true), FILTER_VALIDATE_BOOLEAN);
        $copilot = new CopilotService();

        $ok = $copilot->rateMessage(
            (int) $id,
            $helpful,
            $request->input('note') !== null ? (string) $request->input('note') : null,
            (int) Auth::id()
        );

        return $ok
            ? Response::success(null, 'Merci pour votre retour.')
            : Response::notFound('Message introuvable.');
    }

    /* ================================================================== *
     *  EXPLICATION DES GRAPHIQUES, BRIEFING ET SUGGESTIONS
     * ================================================================== */

    /** GET /api/ai/charts — graphiques explicables par le rôle courant */
    public function charts(Request $request): Response
    {
        return Response::success(['charts' => (new AiExplainService())->charts()]);
    }

    /**
     * POST /api/ai/explain — explication d'un graphique à partir des données réelles.
     * Corps : { chart: "stock_value" }
     */
    public function explainChart(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'chart' => 'required|string|max:60',
        ], ['chart' => 'graphique']);
        if (!$ok) {
            return $data;
        }

        $attente = AiGuard::attempt('explain', Auth::id(), max(1, Config::int('AI_RATE_LIMIT_MAX', 20)), 60);
        if ($attente !== null) {
            return Response::error(
                'AI_RATE_LIMITED',
                "Trop de demandes d'explication en peu de temps. Réessayez dans {$attente} seconde(s).",
                429
            );
        }
        AiGuard::cleanup();

        try {
            return Response::success((new AiExplainService())->explain((string) $data['chart']));
        } catch (\App\Core\BusinessException $e) {
            return Response::error('INVALID_CHART', $e->getMessage(), 422);
        } catch (\Throwable $e) {
            return Response::error('AI_UNAVAILABLE', AiGuard::friendlyError($e), 503);
        }
    }

    /** POST /api/ai/briefing — briefing quotidien (5 à 8 points) */
    public function briefing(Request $request): Response
    {
        $attente = AiGuard::attempt('briefing', Auth::id(), max(1, Config::int('AI_RATE_LIMIT_MAX', 20)), 60);
        if ($attente !== null) {
            return Response::error(
                'AI_RATE_LIMITED',
                "Trop de demandes de briefing en peu de temps. Réessayez dans {$attente} seconde(s).",
                429
            );
        }
        AiGuard::cleanup();

        $avecIa = !filter_var($request->input('local_only', false), FILTER_VALIDATE_BOOLEAN);

        try {
            return Response::success((new DailyBriefingService())->build($avecIa));
        } catch (\Throwable $e) {
            return Response::error('AI_UNAVAILABLE', AiGuard::friendlyError($e), 503);
        }
    }

    /** GET /api/ai/briefing/export?format=md|pdf — rapport texte ou PDF */
    public function briefingExport(Request $request): Response
    {
        $briefing = (new DailyBriefingService())->build(false);
        $format = strtolower((string) $request->query('format', 'md'));

        if ($format === 'pdf') {
            return AiExportService::briefingPdf($briefing);
        }

        return AiExportService::briefingText($briefing);
    }

    /** GET /api/ai/suggestions — suggestions proactives avec lien d'action */
    public function suggestions(Request $request): Response
    {
        $limit = max(1, min($request->queryInt('limit', 4), 8));
        return Response::success(['suggestions' => (new DailyBriefingService())->suggestions($limit)]);
    }

    /**
     * GET /api/ai/products/{id}/advice — conseils IA d'une fiche produit.
     * Calcul local instantané : stock, seuil, consommation, risque, actions.
     */
    public function productAdvice(Request $request, string $id): Response
    {
        $productId = (int) $id;
        $produit = Database::selectOne(
            "SELECT p.id, p.sku, p.name, p.min_stock, p.safety_stock, p.reorder_point, p.abc_xyz_class,
                    p.is_active, c.name AS category
               FROM products p
               LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.id = :id AND p.deleted_at IS NULL",
            [':id' => $productId]
        );

        if ($produit === null) {
            return Response::notFound('Produit introuvable.');
        }

        $stock = Database::selectOne(
            "SELECT COALESCE(SUM(qty_on_hand), 0) AS qty_on_hand,
                    COALESCE(SUM(qty_reserved), 0) AS qty_reserved,
                    COALESCE(SUM(qty_blocked), 0) AS qty_blocked,
                    COALESCE(SUM(qty_on_hand - qty_reserved - qty_blocked), 0) AS qty_disponible,
                    COALESCE(SUM((qty_on_hand - qty_reserved - qty_blocked) * unit_cost), 0) AS valeur
               FROM stock_items WHERE product_id = :pid",
            [':pid' => $productId]
        ) ?? [];

        $ventes = Database::selectOne(
            "SELECT COALESCE(SUM(sol.qty_ordered), 0) AS quantite
               FROM sales_order_lines sol
               JOIN sales_orders so ON so.id = sol.sales_order_id
              WHERE sol.product_id = :pid
                AND so.status NOT IN ('CANCELLED','DRAFT')
                AND so.order_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)",
            [':pid' => $productId]
        ) ?? [];

        $disponible = (float) ($stock['qty_disponible'] ?? 0);
        $consoJour = round(((float) ($ventes['quantite'] ?? 0)) / 90, 2);
        $couverture = $consoJour > 0 ? round($disponible / $consoJour, 1) : null;
        $seuil = (float) ($produit['min_stock'] ?? 0);

        $suggestions = [];
        if ($disponible <= 0) {
            $suggestions[] = ['niveau' => 'CRITIQUE', 'texte' => 'Stock disponible nul. Créer une demande d\'achat immédiatement.', 'lien' => '/purchases?new=1', 'libelle' => 'Créer un achat'];
        } elseif ($seuil > 0 && $disponible < $seuil) {
            $suggestions[] = ['niveau' => 'HAUT', 'texte' => 'Stock disponible ' . qty($disponible) . ' sous le seuil de ' . qty($seuil) . '. Prévoir un réapprovisionnement.', 'lien' => '/purchases?new=1', 'libelle' => 'Créer un achat'];
        }

        if ($couverture !== null && $couverture < 15) {
            $suggestions[] = ['niveau' => 'HAUT', 'texte' => 'Couverture faible : ' . number_format($couverture, 1, ',', ' ') . ' jours au rythme de vente actuel (' . number_format($consoJour, 2, ',', ' ') . ' unité/jour).', 'lien' => '/forecasts', 'libelle' => 'Voir les prévisions'];
        } elseif ($couverture !== null && $couverture > 180) {
            $suggestions[] = ['niveau' => 'MOYEN', 'texte' => 'Couverture élevée : ' . number_format($couverture, 0, ',', ' ') . ' jours. Le stock immobilise ' . money((float) ($stock['valeur'] ?? 0)) . '.', 'lien' => '/risks', 'libelle' => 'Analyser le surstock'];
        }

        if ($suggestions === []) {
            $suggestions[] = ['niveau' => 'INFO', 'texte' => 'Situation normale : stock au-dessus du seuil et couverture cohérente avec les ventes des 90 derniers jours.', 'lien' => '/stock', 'libelle' => 'Voir le stock'];
        }

        return Response::success([
            'produit' => [
                'id'         => (int) $produit['id'],
                'sku'        => (string) $produit['sku'],
                'nom'        => (string) $produit['name'],
                'categorie'  => (string) ($produit['category'] ?? ''),
                'classe'     => (string) ($produit['abc_xyz_class'] ?? ''),
                'seuil_min'  => $seuil,
            ],
            'chiffres' => [
                'stock_disponible'          => $disponible,
                'stock_reserve'             => (float) ($stock['qty_reserved'] ?? 0),
                'stock_bloque'              => (float) ($stock['qty_blocked'] ?? 0),
                'valeur_stock'              => (float) ($stock['valeur'] ?? 0),
                'ventes_90_jours'           => (float) ($ventes['quantite'] ?? 0),
                'consommation_journaliere'  => $consoJour,
                'couverture_jours'          => $couverture,
                'date_du_jour'              => date('Y-m-d'),
            ],
            'sources'     => ['products', 'stock_items', 'sales_order_lines'],
            'suggestions' => $suggestions,
        ]);
    }

    /* ================================================================== *
     *  BASE DOCUMENTAIRE (RAG)
     * ================================================================== */

    /** GET /api/documents */
    public function documents(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'category', $request->query('category'), 'cat');
        if ((string) $request->query('indexed', '') === '1') {
            $where[] = 'is_indexed = 1';
        }
        $this->addSearch($where, $params, ['title', 'content', 'tags'], is_string($request->query('search')) ? $request->query('search') : null);

        return $this->paginateSql(
            'id, title, category, tags, source, version, is_indexed, indexed_at, created_at',
            'FROM documents WHERE ' . implode(' AND ', $where),
            $params,
            'updated_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** GET /api/documents/{id} */
    public function documentDetail(Request $request, string $id): Response
    {
        $doc = Database::selectOne('SELECT * FROM documents WHERE id = :id', [':id' => $id]);
        return $doc === null ? Response::notFound('Document introuvable.') : Response::success($doc);
    }

    /** POST /api/documents */
    public function createDocument(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'title'    => 'required|string|max:255',
            'content'  => 'required|string',
            'category' => 'sometimes|string|max:80',
            'tags'     => 'sometimes|string|max:255',
            'source'   => 'sometimes|string|max:120',
        ], ['title' => 'titre', 'content' => 'contenu']);
        if (!$ok) {
            return $data;
        }

        $id = Database::insert('documents', [
            'title'      => $data['title'],
            'content'    => $data['content'],
            'category'   => $data['category'] ?? 'PROCEDURE',
            'tags'       => $data['tags'] ?? null,
            'source'     => $data['source'] ?? 'MANUAL',
            'version'    => 1,
            'is_indexed' => 1,
            'indexed_at' => now(),
            'created_by' => Auth::id(),
        ]);

        return Response::created(['id' => $id], 'Document ajouté et indexé pour le copilote.');
    }

    /** PUT /api/documents/{id} */
    public function updateDocument(Request $request, string $id): Response
    {
        $doc = Database::selectOne('SELECT * FROM documents WHERE id = :id', [':id' => $id]);
        if ($doc === null) {
            return Response::notFound('Document introuvable.');
        }

        $fields = array_intersect_key($request->all(), array_flip(['title', 'content', 'category', 'tags', 'source']));
        if ($fields === []) {
            return Response::error('EMPTY_PAYLOAD', 'Aucun champ modifiable fourni.', 422);
        }

        $fields['version']    = (int) $doc['version'] + 1;
        $fields['is_indexed'] = 1;
        $fields['indexed_at'] = now();

        Database::update('documents', $fields, 'id = :id', [':id' => $id]);

        return Response::success(['id' => (int) $id], 'Document mis à jour.');
    }

    /** DELETE /api/documents/{id} */
    public function deleteDocument(Request $request, string $id): Response
    {
        $deleted = Database::delete('documents', 'id = :id', [':id' => $id]);
        return $deleted > 0 ? Response::success(null, 'Document supprimé.') : Response::notFound('Document introuvable.');
    }

    /** POST /api/documents/search — recherche documentaire brute (RAG) */
    public function searchDocuments(Request $request): Response
    {
        $query = (string) ($request->input('query') ?? $request->query('q') ?? '');
        if (trim($query) === '') {
            return Response::error('QUERY_REQUIRED', 'Le paramètre « query » est requis.', 422);
        }

        $copilot = new CopilotService();
        return Response::success([
            'requete'   => $query,
            'documents' => $copilot->retrieveDocuments($query, max(1, min((int) ($request->input('limit') ?? 4), 20))),
        ]);
    }

    /* ================================================================== *
     *  ALERTES
     * ================================================================== */

    /** GET /api/alerts */
    public function alerts(Request $request): Response
    {
        return Response::paginated(AlertEngine::list(
            $this->filters($request, [
                'status', 'severity', 'alert_type', 'product_id', 'warehouse_id',
                'date_from', 'date_to', 'search',
            ]),
            $this->page($request),
            $this->perPage($request)
        ));
    }

    /** GET /api/alerts/statistics */
    public function alertStatistics(Request $request): Response
    {
        return Response::success(AlertEngine::statistics());
    }

    /** POST /api/alerts/scan — exécute tous les contrôles de surveillance */
    public function scanAlerts(Request $request): Response
    {
        $result = AlertEngine::scanAll();

        return Response::success($result, 'Analyse de surveillance terminée.');
    }

    /**
     * POST /api/alerts/{id}/acknowledge | /resolve | /dismiss
     *
     * Chaque action dispose de sa propre route afin que sa permission soit
     * vérifiée indépendamment ; l'action est le dernier segment du chemin.
     */
    public function alertAction(Request $request, string $id): Response
    {
        $segments = explode('/', trim($request->path(), '/'));
        $action   = (string) end($segments);
        $note     = $request->input('note') !== null ? (string) $request->input('note') : null;

        $ok = match ($action) {
            'acknowledge' => AlertEngine::acknowledge((int) $id, $note),
            'resolve'     => AlertEngine::resolve((int) $id, $note),
            'dismiss'     => AlertEngine::dismiss((int) $id, $note),
            default       => null,
        };

        if ($ok === null) {
            return Response::notFound('Action d\'alerte inconnue.');
        }

        return $ok
            ? Response::success(null, 'Alerte mise à jour.')
            : Response::notFound('Alerte introuvable.');
    }

    /* ================================================================== *
     *  FLUX D'ÉVÉNEMENTS (observabilité temps réel)
     * ================================================================== */

    /** GET /api/events */
    public function events(Request $request): Response
    {
        $limit = max(1, min($request->queryInt('limit', 100), 300));
        return Response::success(EventBus::recent($limit, $request->query('type')));
    }

    /** GET /api/events/statistics */
    public function eventStatistics(Request $request): Response
    {
        return Response::success(EventBus::statistics($request->queryInt('days', 7)));
    }
}
