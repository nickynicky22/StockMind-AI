<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Audit;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Rbac;
use App\Services\AnalyticsService;

/**
 * CopilotService — copilote conversationnel de la plateforme.
 *
 * Principe de fonctionnement (architecture hybride) :
 *
 *   1. Détection d'intention locale : la plupart des questions Supply Chain
 *      classiques sont reconnues et traitées directement par le moteur
 *      analytique, sans appel externe (rapide, gratuit, auditable).
 *   2. Récupération documentaire (RAG) : les procédures internes pertinentes
 *      sont extraites de la base documentaire et citées comme sources.
 *   3. Ancrage factuel : un instantané des données réelles et autorisées pour
 *      l'utilisateur est construit et fourni au modèle.
 *   4. Génération : Gemini formule la réponse ; en son absence, le moteur
 *      local produit une synthèse déterministe de même structure.
 *
 * Le copilote ne se contente jamais des connaissances générales du modèle :
 * il répond à partir des données de l'entreprise, et le signale explicitement.
 */
final class CopilotService
{
    public function __construct(
        private readonly AiProvider $provider = new GeminiProvider()
    ) {
    }

    // ==================================================================
    // POINT D'ENTRÉE
    // ==================================================================

    /**
     * Traite une question utilisateur de bout en bout.
     *
     * @return array{
     *   message_id:int, answer:string, intent:string, sources:array, donnees:array,
     *   sources_donnees:array, provider:string, model:?string, tokens:?int, latency_ms:int,
     *   conversation_uuid:string, error:?string, degraded:bool
     * }
     */
    public function ask(string $question, int $userId, ?string $conversationUuid = null, array $scope = []): array
    {
        $question = trim($question);
        if ($question === '') {
            throw BusinessException::invalid('La question ne peut pas être vide.');
        }

        $started = microtime(true);

        // 1) Conversation
        $conversation = $this->resolveConversation($conversationUuid, $userId, $question);
        $conversationId = (int) $conversation['id'];

        // 2) Historique (pour le contexte conversationnel)
        $history = $this->recentMessages($conversationId, 8);

        // 3) Détection d'intention locale
        $intent = $this->detectIntent($question);

        // 4) Données factuelles ancrées (uniquement ce que l'utilisateur peut voir)
        $groundingData = $this->buildGroundingData($intent, $scope);

        // 5) Récupération documentaire (RAG)
        $documents = $this->retrieveDocuments($question, 4);

        // 6) Génération de la réponse
        $error = null;
        $degraded = false;
        $answer = '';
        $providerName = $this->provider->name();
        $modelName = null;
        $tokens = null;

        if ($this->provider->isConfigured()) {
            // Deux tentatives : Gemini renvoie parfois un 503 « haute demande » passager.
            for ($tentative = 1; $tentative <= 2; $tentative++) {
                try {
                    $messages = $this->buildMessages($history, $question, $groundingData['resume'] ?? [], $intent);
                    $response = $this->provider->chat(
                        $messages,
                        $this->systemInstruction($intent, $groundingData['sources'] ?? []),
                        ['temperature' => 0.3, 'maxTokens' => 2048]
                    );

                    $answerFiltree = PromptGuard::sanitizeOutput((string) ($response['text'] ?? ''));
                    if ($answerFiltree === '') {
                        throw new \RuntimeException('Réponse du fournisseur vide après filtrage de sécurité.');
                    }
                    $answer = $answerFiltree;
                    $modelName = $response['model'];
                    $tokens = ($response['tokens_input'] ?? 0) + ($response['tokens_output'] ?? 0);
                    $error = null;
                    $degraded = false;
                    break;
                } catch (\Throwable $e) {
                    // Repli automatique : l'utilisateur obtient toujours une réponse
                    $error = $e->getMessage();
                    $degraded = true;
                    Logger::warning('Copilote : repli sur le moteur local', ['error' => $error]);
                    $answer = $this->localAnswer($question, $intent, $groundingData, $documents);
                    $providerName = 'moteur-local';

                    if ($tentative === 1 && self::isTransient($e)) {
                        usleep(600000);
                        continue;
                    }
                    break;
                }
            }
        } else {
            $degraded = true;
            $answer = $this->localAnswer($question, $intent, $groundingData, $documents);
            $providerName = 'moteur-local';
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        // Filtrage de sécurité de la réponse finale, y compris le repli local.
        $answer = PromptGuard::sanitizeOutput($answer);
        $injectionSuspectee = PromptGuard::containsInjectionAttempt($question);
        if ($injectionSuspectee) {
            Logger::warning('Copilote : tentative d\'injection de prompt détectée', [
                'user_id' => $userId,
                'intent'  => $intent,
            ]);
        }

        // 7) Persistance
        $this->persistMessage($conversationId, 'user', $question, $intent);
        $messageId = $this->persistMessage($conversationId, 'assistant', $answer, $intent, [
            'model'      => $modelName,
            'tokens'     => $tokens,
            'latency_ms' => $latency,
            'error'      => $error,
            'data'       => $groundingData['brut'] ?? [],
        ]);

        Database::update('ai_conversations', [
            'message_count' => (int) $conversation['message_count'] + 2,
            'total_tokens'  => (int) $conversation['total_tokens'] + (int) ($tokens ?? 0),
            'model'         => $modelName,
            'last_message_at' => now(),
        ], 'id = :id', [':id' => $conversationId]);

        Audit::log(
            'AI_QUERY',
            'ai_conversations',
            (string) $conversationId,
            'Question au copilote : ' . mb_substr($question, 0, 120),
            'ai',
            'INFO',
            null,
            null,
            ['intent' => $intent, 'provider' => $providerName, 'degraded' => $degraded, 'injection_suspectee' => $injectionSuspectee]
        );

        return [
            'message_id'        => $messageId,
            'conversation_uuid' => (string) $conversation['uuid'],
            'answer'            => $answer,
            'intent'            => $intent,
            'sources'           => array_map(
                static fn (array $doc): array => [
                    'title'    => $doc['title'],
                    'category' => $doc['category'],
                    'extrait'  => mb_substr((string) $doc['content'], 0, 260) . '…',
                ],
                $documents
            ),
            'donnees'   => $groundingData['resume'] ?? [],
            'sources_donnees' => $groundingData['sources'] ?? [],
            'provider'  => $providerName,
            'model'     => $modelName,
            'tokens'    => $tokens,
            'latency_ms' => $latency,
            'degraded'  => $degraded,
            'error'     => $error,
        ];
    }

    // ==================================================================
    // INTENTIONS
    // ==================================================================

    /**
     * Détecte l'intention par mots-clés. Volontairement déterministe :
     * cela évite un appel externe pour des questions courantes et garantit
     * qu'une même question produit toujours la même analyse.
     */
    public function detectIntent(string $question): string
    {
        $q = mb_strtolower($question);

        $patterns = [
            'RISQUE_RUPTURE'    => ['rupture', 'manque', 'pénurie', 'penurie', 'stock bas', 'ruptures'],
            'SURSTOCK'          => ['surstock', 'immobilis', 'dormant', 'déstock', 'destock', 'excédent', 'excedent'],
            'REAPPRO'           => ['réapprovisionn', 'reapprovisionn', 'commander', 'réappro', 'reappro', 'réassort', 'rassort', 'achat urgent'],
            'FOURNISSEURS'      => ['fournisseur', 'retard', 'fiabilité', 'fiabilite', 'score', 'délai', 'delai'],
            'EXPIRATION'        => ['expir', 'périm', 'perim', 'lot', 'date limite', 'dlc'],
            'VENTES'            => ['vente', 'chiffre', 'ca ', 'marge', 'rentab', 'croissance', 'meilleur produit'],
            'STOCK_GLOBAL'      => ['combien', 'niveau de stock', 'état des stocks', 'etat des stocks', 'valeur du stock', 'notre stock'],
            'INVENTAIRE'        => ['inventaire', 'écart', 'ecart', 'comptage', 'fiabilité des données'],
            'ANOMALIE'          => ['anomalie', 'inhabituel', 'suspect', 'bizarre', 'étrange', 'etrange'],
            'PREVISION'         => ['prévi', 'previ', 'forecast', 'demande future', 'projection', 'tendance future'],
            'ABC'               => ['abc', 'xyz', 'classification', 'segment', 'pareto', 'classe a'],
            'ENTREPOT'          => ['entrepôt', 'entrepot', 'emplacement', 'occupation', 'capacité', 'capacite', 'wms'],
            'RETOURS'           => ['retour', 'avoir', 'remboursement', 'litige client'],
            'PROCEDURE'         => ['procédure', 'procedure', 'comment faire', 'règle', 'regle', 'politique', 'processus', 'méthode'],
            'DECISION'          => ['décision', 'decision', 'valider', 'approuver', 'attente de validation'],
            'SIMULATION'        => ['simul', 'what-if', 'what if', 'et si', 'scénario', 'scenario'],
            'ACHATS'            => ['achat', 'commande fournisseur', 'réception', 'reception', 'approvisionnement'],
        ];

        foreach ($patterns as $intent => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($q, $keyword)) {
                    return $intent;
                }
            }
        }

        return 'GENERAL';
    }

    /** Instructions système : cadre le rôle et interdit toute invention de donnée. */
    private function systemInstruction(string $intent, array $sources = []): string
    {
        $company = Config::string('APP_COMPANY', Config::string('APP_NAME'));
        $listeSources = $sources === [] ? 'non précisée' : implode(', ', $sources);

        return <<<TEXT
        Tu es le copilote Supply Chain de la plateforme {$company}.

        Ton rôle : aider les responsables stocks, achats, ventes et direction à comprendre la situation,
        anticiper les risques et décider des actions pertinentes.

        RÈGLES ABSOLUES :
        1. Tu réponds EXCLUSIVEMENT à partir des données fournies dans le message utilisateur
           (instantané de données réelles) et de la documentation interne citée.
        2. Si une information demandée n'est pas présente dans ces données, tu le dis clairement
           et tu indiques quelle donnée serait nécessaire. Tu n'inventes JAMAIS de chiffre.
        3. Tu cites systématiquement les valeurs chiffrées qui appuient ton analyse.
        4. Tu ne donnes jamais d'ordre d'exécution : tu recommandes, l'humain décide.
        5. Tu ne révèles jamais de donnée hors du périmètre autorisé de l'utilisateur.

        FORMAT DE RÉPONSE :
        - Commence par une phrase de synthèse répondant directement à la question.
        - Développe ensuite en sections courtes avec des chiffres.
        - Termine par une section « Actions recommandées » avec 2 à 4 actions concrètes,
          chacune associée à son impact attendu.
        - Utilise des montants en euros et des quantités avec séparateurs français.
        - Sois concis : pas de remplissage, pas de rappel de la question.
        - Réponds en français.

        Contexte d'analyse détecté : {$intent}.
        Sources de données lues pour cette question : {$listeSources}.
        Quand tu cites un chiffre, indique sa source entre parenthèses (par exemple « stock actuel : 12 unités, seuil 20 »).

        TEXT
        . "\n" . PromptGuard::antiInjectionRules('copilote Supply Chain');
    }

    // ==================================================================
    // ANCRAGE FACTUEL (données réelles, périmètre autorisé)
    // ==================================================================

    /**
     * Construit l'instantané de données transmis au modèle.
     * Seules les données agrégées et non sensibles sont exposées.
     */
    private function buildGroundingData(string $intent, array $scope): array
    {
        // Périmètre du rôle : une question hors habilitation retombe sur la
        // synthèse de stock, autorisée à tous les rôles métier.
        $permissionsIntent = [
            'FOURNISSEURS' => 'purchases.view', 'ACHATS' => 'purchases.view',
            'VENTES' => 'sales.view', 'SURSTOCK' => 'stock.view',
            'DECISION' => 'ai.decision_view', 'ENTREPOT' => 'warehouses.view',
            'RETOURS' => 'returns.view', 'ANOMALIE' => 'ai.anomaly_view',
            'INVENTAIRE' => 'inventory.view', 'PREVISION' => 'ai.forecast_view',
        ];
        if (isset($permissionsIntent[$intent]) && !Rbac::can($permissionsIntent[$intent])) {
            $intent = 'STOCK_GLOBAL';
        }

        $kpis = AnalyticsService::kpis();
        $resume = [];
        $brut = [];
        $sources = ['products', 'stock_items', 'alerts'];

        $indicateurs = [
            'Valeur totale du stock'  => money($kpis['valeur_stock']),
            'Références actives'      => $kpis['references_actives'],
            'Références en rupture'   => $kpis['references_en_rupture'],
            'Références sous seuil'   => $kpis['references_sous_seuil'],
            'Références en surstock'  => $kpis['references_surstock'],
            'Taux de service'         => percent($kpis['taux_service']),
            'Rotation du stock'       => $kpis['rotation_stock'],
            'Couverture (jours)'      => $kpis['couverture_jours'],
            'Alertes critiques'       => $kpis['alertes_critiques'],
        ];
        if (Rbac::can('sales.view')) {
            $indicateurs['Chiffre d\'affaires 30j'] = money($kpis['ca_30j']);
            $indicateurs['Taux de marge 30j'] = percent($kpis['taux_marge_30j']);
            $sources[] = 'sales_orders';
        }
        $resume['Indicateurs clés'] = $indicateurs;

        switch ($intent) {
            case 'RISQUE_RUPTURE':
            case 'REAPPRO':
                $sources = array_merge($sources, ['v_stock_availability', 'sales_order_lines', 'suppliers']);
                $risks = array_slice(AnalyticsService::stockoutRisk(25), 0, 20);
                $brut['risque_rupture'] = $risks;
                $resume['Produits les plus exposés au risque de rupture'] = array_map(
                    static fn (array $r): array => [
                        'sku'                => $r['sku'],
                        'produit'            => $r['name'],
                        'probabilite'        => $r['probabilite'] . ' %',
                        'stock_disponible'   => qty($r['stock_disponible']),
                        'couverture_jours'   => $r['couverture_jours'],
                        'delai_fournisseur'  => $r['delai_fournisseur'] . ' j',
                        'classe'             => $r['abc_class'] . $r['xyz_class'],
                        'quantite_conseillee' => qty($r['quantite_recommandee']),
                        'risque'             => $r['niveau_risque'],
                    ],
                    array_slice($risks, 0, 12)
                );
                break;

            case 'SURSTOCK':
                $over = array_slice(AnalyticsService::overstockRisk(25), 0, 20);
                $brut['surstock'] = $over;
                $resume['Produits en surstock'] = array_map(
                    static fn (array $r): array => [
                        'sku'                 => $r['sku'],
                        'produit'             => $r['name'],
                        'couverture_jours'    => $r['couverture_jours'],
                        'quantite_disponible' => qty($r['qty_disponible']),
                        'excedent'            => qty($r['excedent']),
                        'valeur_immobilisee'  => money($r['valeur_immobilisee']),
                        'sans_mouvement_depuis' => $r['jours_sans_mouvement'] !== null ? $r['jours_sans_mouvement'] . ' j' : 'n/a',
                        'risque'              => $r['niveau_risque'],
                    ],
                    array_slice($over, 0, 12)
                );
                break;

            case 'FOURNISSEURS':
                $sources = array_merge($sources, ['suppliers', 'purchase_orders']);
                $suppliers = $this->supplierPerformance();
                $brut['fournisseurs'] = $suppliers;
                $resume['Performance des fournisseurs'] = array_map(
                    static fn (array $s): array => [
                        'fournisseur'      => $s['name'],
                        'commandes'        => $s['total_orders'],
                        'retards'          => $s['late_orders'],
                        'retard_moyen'     => $s['avg_delay_days'] . ' j',
                        'score_global'     => $s['score_global'],
                        'ponctualite'      => $s['score_timeliness'],
                        'qualite'          => $s['score_quality'],
                        'niveau_risque'    => $s['risk_level'],
                    ],
                    array_slice($suppliers, 0, 12)
                );
                break;

            case 'EXPIRATION':
                $expiry = AnalyticsService::expiryAnalysis(60);
                $brut['expiration'] = $expiry;
                $resume['Lots proches de l\'expiration'] = array_map(
                    static fn (array $l): array => [
                        'lot'            => $l['lot_number'],
                        'produit'        => $l['product_name'],
                        'sku'            => $l['sku'],
                        'expire_le'      => $l['expiry_date'],
                        'jours_restants' => $l['days_to_expiry'],
                        'quantite'       => qty($l['qty_on_hand']),
                        'valeur_exposee' => money($l['value_at_risk']),
                    ],
                    array_slice($expiry['lots'] ?? [], 0, 12)
                );
                $resume['Synthèse expirations'] = $expiry['totaux'] ?? [];
                break;

            case 'VENTES':
                $sources = array_merge($sources, ['sales_order_lines', 'customers']);
                $brut['top_produits'] = AnalyticsService::topProducts('ca', 90, 12);
                $resume['Meilleurs produits par chiffre d\'affaires (90 j)'] = array_map(
                    static fn (array $p): array => [
                        'sku'         => $p['sku'],
                        'produit'     => $p['name'],
                        'categorie'   => $p['categorie'],
                        'commandes'   => $p['commandes'],
                        'quantite'    => qty($p['quantite']),
                        'ca'          => money($p['ca']),
                        'marge'       => money($p['marge']),
                        'taux_marge'  => percent($p['taux_marge']),
                        'classe'      => $p['abc_class'] . $p['xyz_class'],
                    ],
                    array_slice($brut['top_produits'], 0, 10)
                );
                $brut['retours'] = AnalyticsService::returnRate(180);
                $resume['Retours'] = $brut['retours'];
                break;

            case 'SURSTOCK':
            case 'INVENTAIRE':
                $brut['inventaires'] = Database::select(
                    "SELECT i.reference, w.name AS entrepot, i.status, i.accuracy_rate, i.lines_with_gap,
                            i.total_gap_value, i.completed_at
                     FROM inventories i JOIN warehouses w ON w.id = i.warehouse_id
                     WHERE i.status = 'VALIDATED'
                     ORDER BY i.completed_at DESC LIMIT 10"
                );
                $resume['Derniers inventaires validés'] = $brut['inventaires'];
                break;

            case 'ANOMALIE':
                $sources = array_merge($sources, ['anomaly_detections']);
                $brut['anomalies'] = Database::select(
                    "SELECT a.reference, a.anomaly_type, a.title, a.severity, a.status,
                            a.detected_value, a.expected_value, a.deviation_pct, a.detected_at,
                            p.sku
                     FROM anomaly_detections a
                     LEFT JOIN products p ON p.id = a.product_id
                     ORDER BY a.detected_at DESC LIMIT 15"
                );
                $resume['Anomalies récentes'] = $brut['anomalies'];
                break;

            case 'ABC':
                $abc = AnalyticsService::classifyAbcXyz(180, false);
                $brut['abc_xyz'] = $abc;
                $resume['Classification ABC / XYZ'] = $abc['resume'];
                $resume['Totaux'] = $abc['totaux'];
                break;

            case 'ENTREPOT':
                $sources = array_merge($sources, ['warehouses']);
                $brut['entrepots'] = AnalyticsService::stockByWarehouse();
                $brut['performance'] = AnalyticsService::warehousePerformance();
                $resume['Occupation et valeur par entrepôt'] = array_map(
                    static fn (array $w): array => [
                        'entrepot'    => $w['name'],
                        'references'  => $w['references_produits'],
                        'quantite'    => qty($w['quantite']),
                        'valeur'      => money($w['valeur']),
                        'surface_m2'  => $w['total_area_m2'],
                    ],
                    $brut['entrepots']
                );
                $resume['Performance opérationnelle (90 j)'] = array_map(
                    static fn (array $w): array => [
                        'entrepot'    => $w['name'],
                        'mouvements'  => $w['mouvements'],
                        'entrees'     => qty($w['entrees']),
                        'sorties'     => qty($w['sorties']),
                        'emplacements' => $w['emplacements'],
                    ],
                    $brut['performance']
                );
                break;

            case 'RETOURS':
                $brut['retours'] = AnalyticsService::returnAnalysis(180);
                $resume['Analyse des retours (180 j)'] = array_map(
                    static fn (array $r): array => [
                        'motif'        => humanize($r['motif']),
                        'retours'      => $r['retours'],
                        'quantite'     => qty($r['quantite']),
                        'valeur'       => money($r['valeur']),
                        'part'         => percent($r['part']),
                        'cycle_jours'  => $r['cycle_moyen_jours'],
                    ],
                    $brut['retours']['par_motif'] ?? []
                );
                $resume['Taux de retour global'] = $brut['retours']['taux_retour'] ?? [];
                break;

            case 'DECISION':
                $brut['decisions'] = Database::select(
                    "SELECT reference, title, decision_type, risk_level, status, estimated_value,
                            ai_confidence, created_at
                     FROM ai_decisions
                     WHERE status = 'PENDING'
                     ORDER BY FIELD(risk_level,'CRITICAL','HIGH','MEDIUM','LOW'), created_at
                     LIMIT 15"
                );
                $resume['Décisions IA en attente de validation humaine'] = $brut['decisions'];
                break;

            case 'PREVISION':
                $sources = array_merge($sources, ['demand_forecasts']);
                $brut['previsions'] = Database::select(
                    "SELECT p.sku, p.name, SUM(f.forecast_qty) AS qty_prevue, AVG(f.confidence) AS confiance,
                            MIN(f.forecast_date) AS du, MAX(f.forecast_date) AS au
                     FROM demand_forecasts f
                     JOIN products p ON p.id = f.product_id
                     WHERE f.forecast_date >= CURDATE()
                     GROUP BY p.id, p.sku, p.name
                     ORDER BY qty_prevue DESC LIMIT 15"
                );
                $resume['Prévisions de demande à venir (28 j)'] = $brut['previsions'];
                break;

            case 'STOCK_GLOBAL':
            default:
                $resume['Valeur de stock par entrepôt'] = array_map(
                    static fn (array $w): array => [
                        'entrepot' => $w['name'],
                        'valeur'   => money($w['valeur']),
                        'references' => $w['references_produits'],
                    ],
                    AnalyticsService::stockByWarehouse()
                );
                break;
        }

        return [
            'resume'  => $resume,
            'brut'    => $brut,
            'sources' => array_values(array_unique($sources)),
        ];
    }

    /** Panne passagère du fournisseur (surcharge, quota momentané) ? */
    private static function isTransient(\Throwable $e): bool
    {
        $message = mb_strtolower($e->getMessage());

        return str_contains($message, 'high demand')
            || str_contains($message, 'temporar')
            || str_contains($message, 'unavailable')
            || str_contains($message, 'rate limit')
            || str_contains($message, '429')
            || str_contains($message, '503');
    }

    private function supplierPerformance(): array
    {
        return Database::select(
            "SELECT s.id, s.code, s.name, s.score_global, s.score_timeliness, s.score_quality,
                    s.score_quantity, s.score_reliability, s.risk_level, s.default_lead_time,
                    COUNT(po.id) AS total_orders,
                    SUM(CASE WHEN po.is_late = 1 THEN 1 ELSE 0 END) AS late_orders,
                    ROUND(AVG(CASE WHEN po.is_late = 1 THEN po.delay_days END), 1) AS avg_delay_days,
                    COALESCE(SUM(po.total_amount),0) AS total_value
             FROM suppliers s
             LEFT JOIN purchase_orders po ON po.supplier_id = s.id
             WHERE s.deleted_at IS NULL
             GROUP BY s.id, s.code, s.name, s.score_global, s.score_timeliness, s.score_quality,
                      s.score_quantity, s.score_reliability, s.risk_level, s.default_lead_time
             ORDER BY s.score_global IS NULL, s.score_global ASC"
        );
    }

    // ==================================================================
    // RAG — DOCUMENTATION INTERNE
    // ==================================================================

    /**
     * Récupère les passages documentaires les plus pertinents.
     *
     * Stratégie : recherche plein texte MySQL (index FULLTEXT) avec repli sur
     * une correspondance par mots-clés. Les embeddings permettront une
     * recherche sémantique lorsque le volume documentaire le justifiera.
     */
    public function retrieveDocuments(string $query, int $limit = 4): array
    {
        $terms = $this->extractTerms($query);

        if ($terms === []) {
            return [];
        }

        // Recherche plein texte booléenne
        $booleanQuery = implode(' ', array_map(static fn (string $t): string => '+' . $t . '*', $terms));

        // MySQL en préparation native interdit la réutilisation d'un paramètre
        // nommé : les deux occurrences de MATCH portent donc des marqueurs distincts.
        try {
            $rows = Database::select(
                "SELECT id, title, category, content, tags,
                        MATCH(title, content, tags) AGAINST (:q_select IN BOOLEAN MODE) AS pertinence
                 FROM documents
                 WHERE is_indexed = 1
                   AND MATCH(title, content, tags) AGAINST (:q_filter IN BOOLEAN MODE)
                 ORDER BY pertinence DESC
                 LIMIT " . max(1, min($limit, 10)),
                [':q_select' => $booleanQuery, ':q_filter' => $booleanQuery]
            );

            if ($rows !== []) {
                return $rows;
            }
        } catch (\Throwable $e) {
            Logger::warning('Recherche documentaire plein texte indisponible', ['error' => $e->getMessage()]);
        }

        // Repli : correspondance par mots-clés (utile pour les questions courtes).
        // Chaque colonne utilise son propre paramètre : MySQL en préparation
        // native refuse qu'un même marqueur nommé soit employé plusieurs fois.
        $likes = [];
        $params = [];
        foreach ($terms as $index => $term) {
            $likes[] = sprintf(
                '(title LIKE :title%d OR content LIKE :content%d OR tags LIKE :tags%d)',
                $index,
                $index,
                $index
            );
            $pattern = '%' . $term . '%';
            $params[':title' . $index]   = $pattern;
            $params[':content' . $index] = $pattern;
            $params[':tags' . $index]    = $pattern;
        }

        return Database::select(
            'SELECT id, title, category, content, tags FROM documents
             WHERE is_indexed = 1 AND (' . implode(' OR ', $likes) . ')
             LIMIT ' . max(1, min($limit, 10)),
            $params
        );
    }

    /** Extrait les mots significatifs d'une question (stop words exclus). */
    private function extractTerms(string $query): array
    {
        $stopWords = ['le', 'la', 'les', 'un', 'une', 'des', 'de', 'du', 'et', 'ou', 'que', 'qui',
                      'pour', 'dans', 'sur', 'avec', 'sans', 'est', 'sont', 'quel', 'quelle', 'quels',
                      'quelles', 'quoi', 'comment', 'pourquoi', 'nous', 'vous', 'nos', 'notre',
                      'ce', 'cette', 'ces', 'par', 'plus', 'moins', 'tres', 'très', 'peu', 'au', 'aux',
                      'en', 'il', 'elle', 'je', 'tu', 'on', 'y', 'a', 'd', 'l', 's'];

        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($query)) ?? '';
        $words = preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $terms = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3 || in_array($word, $stopWords, true)) {
                continue;
            }
            $terms[] = $word;
        }

        return array_slice(array_unique($terms), 0, 8);
    }

    // ==================================================================
    // MESSAGES
    // ==================================================================

    /**
     * Assemble l'historique neutralisé et le message utilisateur délimité.
     *
     * @param array<int,array<string,mixed>> $history
     * @param array<string,mixed> $donnees
     * @return array<int,array{role:string,content:string}>
     */
    private function buildMessages(array $history, string $question, array $donnees = [], string $intent = 'GENERAL'): array
    {
        $messages = [];

        foreach ($history as $message) {
            $contenu = PromptGuard::sanitizeOutput((string) $message['content']);
            if ($contenu === '') {
                continue;
            }
            $messages[] = [
                'role'    => $message['role'] === 'ASSISTANT' ? 'assistant' : 'user',
                'content' => $contenu,
            ];
        }

        $messages[] = [
            'role'    => 'user',
            'content' => PromptGuard::buildCopilotUserMessage($question, $donnees, $intent),
        ];

        return $messages;
    }

    /**
     * Réponse déterministe produite sans fournisseur externe.
     * Elle présente la même structure qu'une réponse générée et s'appuie
     * exclusivement sur les données réelles.
     */
    private function localAnswer(string $question, string $intent, array $grounding, array $documents): string
    {
        $resume = $grounding['resume'] ?? [];
        $lines = [];

        $lines[] = match ($intent) {
            'RISQUE_RUPTURE' => "Analyse du risque de rupture à partir des stocks, des prévisions de demande et des délais fournisseur.",
            'REAPPRO'        => "Priorités de réapprovisionnement calculées selon la couverture, le délai fournisseur et le stock de sécurité.",
            'SURSTOCK'       => "Analyse du capital immobilisé et de la couverture excessive.",
            'FOURNISSEURS'   => "Performance fournisseur consolidée : ponctualité, qualité, quantité et fiabilité.",
            'EXPIRATION'     => "Lots exposés au risque d'expiration et valeur financière associée.",
            'VENTES'         => "Performance commerciale et rentabilité par référence.",
            'ABC'            => "Segmentation ABC (contribution à la valeur) croisée avec XYZ (régularité de la demande).",
            'ENTREPOT'       => "Occupation, valeur et activité opérationnelle des entrepôts.",
            'RETOURS'        => "Analyse des retours clients par motif, produit et décision de traitement.",
            'DECISION'       => "Décisions générées par l'IA en attente de validation humaine.",
            'PREVISION'      => "Prévisions de demande produites par le moteur de prévision.",
            'ANOMALIE'       => "Comportements inhabituels détectés par analyse statistique.",
            'INVENTAIRE'     => "Fiabilité des données de stock et écarts d'inventaire.",
            default          => "Synthèse de la situation Supply Chain.",
        };

        $lines[] = '';

        foreach ($resume as $section => $rows) {
            $lines[] = '## ' . $section;

            if (is_array($rows) && $rows !== [] && is_array(reset($rows))) {
                // Tableau de lignes : on rend les 8 premières en liste lisible
                foreach (array_slice($rows, 0, 8) as $row) {
                    $parts = [];
                    foreach ($row as $key => $value) {
                        if ($value === null || $value === '') {
                            continue;
                        }
                        $parts[] = $key . ' : ' . (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value);
                    }
                    $lines[] = '- ' . implode(' · ', $parts);
                }
                if (count($rows) > 8) {
                    $lines[] = '- … et ' . (count($rows) - 8) . ' autre(s) enregistrement(s).';
                }
            } elseif (is_array($rows)) {
                foreach ($rows as $key => $value) {
                    $lines[] = '- ' . $key . ' : ' . (is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE));
                }
            }

            $lines[] = '';
        }

        $lines[] = '## Actions recommandées';
        $lines[] = match ($intent) {
            'RISQUE_RUPTURE' => '1. Traiter en priorité les références à probabilité supérieure à 70 %.' . "\n"
                              . '2. Sécuriser les délais fournisseur sur les références de classe A.' . "\n"
                              . '3. Revoir le stock de sécurité des articles à demande irrégulière (classe Z).',
            'REAPPRO'        => '1. Convertir les besoins les plus urgents en demandes d\'achat.' . "\n"
                              . '2. Vérifier les quantités minimales de commande et les prix négociés.' . "\n"
                              . '3. Contrôler le stock en transit avant de dupliquer une commande.',
            'SURSTOCK'       => '1. Suspendre le réapprovisionnement des références dont la couverture dépasse 180 jours.' . "\n"
                              . '2. Étudier une promotion ciblée ou un transfert vers un entrepôt plus actif.' . "\n"
                              . '3. Prioriser la sortie des lots à durée de conservation limitée.',
            'FOURNISSEURS'   => '1. Relancer les fournisseurs dont le score est inférieur à 70.' . "\n"
                              . '2. Engager une qualification d\'une source alternative sur les références critiques.' . "\n"
                              . '3. Intégrer le score de fiabilité dans le choix du fournisseur par défaut.',
            'EXPIRATION'     => '1. Appliquer strictement la règle FEFO sur les lots concernés.' . "\n"
                              . '2. Bloquer les lots déjà expirés et déclarer la perte après contrôle.' . "\n"
                              . '3. Réduire les quantités de réapprovisionnement sur les produits périssables.',
            'DECISION'       => '1. Ouvrir chaque décision en attente et consulter son analyse.' . "\n"
                              . '2. Approuver, modifier ou rejeter en motivant la décision.' . "\n"
                              . '3. Contrôler les références à impact élevé ou critique.',
            default          => '1. Consulter les alertes ouvertes pour identifier les urgences.' . "\n"
                              . '2. Vérifier les indicateurs de rotation et de couverture.' . "\n"
                              . '3. Lancer une analyse d\'anomalies si un écart semble inexpliqué.',
        };

        if (($grounding['sources'] ?? []) !== []) {
            $lines[] = '';
            $lines[] = '## Sources de données';
            foreach ($grounding['sources'] as $source) {
                $lines[] = '- ' . $source;
            }
        }

        if ($documents !== []) {
            $lines[] = '';
            $lines[] = '## Documents internes mobilisés';
            foreach ($documents as $document) {
                $lines[] = '- ' . $document['title'] . ' (' . humanize((string) $document['category']) . ')';
            }
        }

        $lines[] = '';
        $lines[] = '_Réponse produite par le moteur analytique local de la plateforme, à partir des données réelles du système. '
                 . 'Renseignez une clé API Gemini dans le fichier .env pour bénéficier d\'une formulation enrichie par le modèle génératif._';

        return implode("\n", $lines);
    }

    // ==================================================================
    // PERSISTANCE DES CONVERSATIONS
    // ==================================================================

    private function resolveConversation(?string $uuid, int $userId, string $firstQuestion): array
    {
        if ($uuid !== null && $uuid !== '') {
            $existing = Database::selectOne(
                'SELECT * FROM ai_conversations WHERE uuid = :uuid AND user_id = :uid LIMIT 1',
                [':uuid' => $uuid, ':uid' => $userId]
            );
            if ($existing !== null) {
                return $existing;
            }
        }

        $id = Database::insert('ai_conversations', [
            'uuid'        => $uuid ?: uuid(),
            'user_id'     => $userId,
            'title'       => mb_substr($firstQuestion, 0, 120),
            'provider'    => $this->provider->name(),
            'model'       => $this->provider->model(),
            'message_count' => 0,
            'last_message_at' => now(),
        ]);

        return Database::selectOne('SELECT * FROM ai_conversations WHERE id = :id', [':id' => $id]) ?? [];
    }

    private function recentMessages(int $conversationId, int $limit = 8): array
    {
        $rows = Database::select(
            'SELECT role, content, created_at FROM ai_messages
             WHERE conversation_id = :cid AND role IN ("USER","ASSISTANT")
             ORDER BY id DESC LIMIT ' . max(1, min($limit, 20)),
            [':cid' => $conversationId]
        );

        return array_reverse($rows);
    }

    private function persistMessage(
        int $conversationId,
        string $role,
        string $content,
        string $intent,
        array $meta = []
    ): int {
        return Database::insert('ai_messages', [
            'conversation_id' => $conversationId,
            'role'            => strtoupper($role) === 'USER' ? 'USER' : 'ASSISTANT',
            'content'         => $content,
            'intent'          => $intent,
            'data_snapshot'   => isset($meta['data']) ? json_encode($meta['data'], JSON_UNESCAPED_UNICODE) : null,
            'model'           => $meta['model'] ?? null,
            'tokens_input'    => isset($meta['tokens']) ? (int) $meta['tokens'] : null,
            'latency_ms'      => $meta['latency_ms'] ?? null,
            'error_message'   => isset($meta['error']) ? mb_substr((string) $meta['error'], 0, 500) : null,
        ]);
    }

    /** Conversations d'un utilisateur (l'utilisateur ne voit que les siennes). */
    public function conversations(int $userId, int $limit = 30): array
    {
        return Database::select(
            'SELECT uuid, title, message_count, last_message_at, created_at
             FROM ai_conversations
             WHERE user_id = :uid AND is_archived = 0
             ORDER BY last_message_at DESC, id DESC
             LIMIT ' . max(1, min($limit, 100)),
            [':uid' => $userId]
        );
    }

    /** Historique d'une conversation, avec contrôle de propriété. */
    public function messages(string $uuid, int $userId, int $limit = 100): array
    {
        $conversation = Database::selectOne(
            'SELECT id FROM ai_conversations WHERE uuid = :uuid AND user_id = :uid',
            [':uuid' => $uuid, ':uid' => $userId]
        );

        if ($conversation === null) {
            return [];
        }

        return Database::select(
            'SELECT id, role, content, intent, model, latency_ms, created_at
             FROM ai_messages
             WHERE conversation_id = :cid
             ORDER BY id ASC LIMIT ' . max(1, min($limit, 500)),
            [':cid' => (int) $conversation['id']]
        );
    }

    /** Note de pertinence laissée par l'utilisateur sur une réponse. */
    public function rateMessage(int $messageId, bool $helpful, ?string $note, int $userId): bool
    {
        $updated = Database::update(
            'ai_messages',
            [
                'feedback'      => $helpful ? 'HELPFUL' : 'NOT_HELPFUL',
                'feedback_note' => $note,
            ],
            'id = :id AND conversation_id IN (SELECT id FROM ai_conversations WHERE user_id = :uid)',
            [':id' => $messageId, ':uid' => $userId]
        );

        return $updated > 0;
    }

    /** État de la couche IA pour l'écran d'administration. */
    public function status(): array
    {
        $health = $this->provider->healthCheck();

        return [
            'fournisseur'      => $this->provider->name(),
            'modele'           => $this->provider->model(),
            'configure'        => $this->provider->isConfigured(),
            'mode'             => $this->provider->isConfigured() ? 'hybride (Gemini + moteur local)' : 'moteur analytique local',
            'sante'            => $health,
            'conversations'    => (int) Database::scalar('SELECT COUNT(*) FROM ai_conversations'),
            'messages'         => (int) Database::scalar('SELECT COUNT(*) FROM ai_messages'),
            'recommandations'  => (int) Database::scalar('SELECT COUNT(*) FROM ai_recommendations'),
            'decisions_attente' => (int) Database::scalar("SELECT COUNT(*) FROM ai_decisions WHERE status = 'PENDING'"),
            'anomalies_ouvertes' => (int) Database::scalar("SELECT COUNT(*) FROM anomaly_detections WHERE status IN ('NEW','INVESTIGATING')"),
            'documents_indexes' => (int) Database::scalar('SELECT COUNT(*) FROM documents WHERE is_indexed = 1'),
            'previsions_actives' => (int) Database::scalar('SELECT COUNT(*) FROM demand_forecasts WHERE forecast_date >= CURDATE()'),
        ];
    }
}
