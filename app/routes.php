<?php
declare(strict_types=1);

/** StockMind AI — déclaration de l'API REST et des pages métier.
 *
 * Chaque route porte la permission RBAC requise ; le routeur vérifie
 * l'authentification puis cette permission avant d'atteindre le contrôleur.
 * Ce fichier est chargé par bootstrap/app.php et reçoit l'instance du
 * routeur dans `$router`.
 *
 *   $router  App\Core\Router
 */

use App\Core\AlertEngine;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Rbac;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Modules\AdminController;
use App\Modules\AuthController;
use App\Modules\CatalogController;
use App\Modules\FlowController;
use App\Modules\IntelligenceController;
use App\Modules\InventoryController;
use App\Modules\DashboardController;
use App\Services\Ai\AiReportService;
use App\Services\AnalyticsService;
use App\Services\ExportService;
use App\Services\FileService;
use App\Services\PdfReportService;
use App\Services\ProductImportService;
use App\Services\StockStoryService;

/** @var Router $router */

// bootstrap/app.php injecte le routeur avant l'inclusion de ce fichier ;
// le chargement direct (tests de moulinet, debug) en crée un nouveau.
if (!isset($router)) {
    $router = new Router();
}

// =====================================================================
//  AIDE AU RENDU DES PAGES
// =====================================================================

/** Rend une vue PHP : le HTML devient le corps brut de la réponse.
 *
 *  Un simple `include` renvoie int(1), que Response::success() sérialiserait
 *  en JSON à la fin de la page et avec le mauvais Content-Type. On capture
 *  donc la sortie et on renvoie une réponse HTML littérale. */
$render = static function (string $__vue, array $__donnees = []): Response {
    ob_start();
    try {
        extract($__donnees, EXTR_SKIP);
        include $__vue;
        return new Response(200, (string) ob_get_clean());
    } catch (\Throwable $__e) {
        ob_end_clean();
        throw $__e;
    }
};

/** Enrichit des lignes d'alertes pour l'affichage page (urgence, ancienneté). */
$presenteAlertes = static function (array $lignes): array {
    $urgencies = [
        'CRITICAL' => 'Immédiate',
        'HIGH'     => 'Haute',
        'MEDIUM'   => 'Moyenne',
        'LOW'      => 'Basse',
        'INFO'     => 'Info',
    ];
    $sorties = [];
    foreach ($lignes as $ligne) {
        $ts      = strtotime((string) ($ligne['triggered_at'] ?? '')) ?: time();
        $jours   = max(0, (int) floor((time() - $ts) / 86400));
        $ligne['urgency']     = $urgencies[$ligne['severity'] ?? ''] ?? '';
        $ligne['anciennete']  = $jours . ' j';
        $sorties[] = $ligne;
    }
    return $sorties;
};

// =====================================================================
//  SANTÉ ET POINT D'ENTRÉE
// =====================================================================

$router->publicRoute('GET', '/api/health', static fn () => Response::success([
    'status'  => 'ok',
    'app'     => Config::string('APP_NAME', 'StockMind AI'),
    'version' => '1.0.0',
    'time'    => now(),
]), 'health');

// Point d'entrée : connecté → tableau de bord, sinon → connexion.
$router->publicRoute('GET', '/', static fn (): Response => new Response(
    302,
    '',
    ['Location' => Auth::check() ? '/dashboard' : '/login']
), 'home');

// =====================================================================
//  CONNEXION ET PAGES PUBLIQUES
// =====================================================================

$router->publicRoute('GET', '/login', static fn (): Response => $render(__DIR__ . '/../app/views/login.php'), 'auth.login_page');

$router->publicRoute(
    'GET',
    '/register',
    static fn (): Response => $render(__DIR__ . '/../app/views/register.php', [
        'enabled' => Config::bool('ALLOW_SELF_REGISTRATION', false),
    ]),
    'auth.register_page'
);

// Documentation de développement : servie uniquement si DEV_DOCS_ENABLED=true
// (désactivé par défaut, y compris en local). Fichiers hors de public/ pour
// empêcher tout accès statique direct.
$devDocs = static function (string $fichier): Response {
    if (!Config::bool('DEV_DOCS_ENABLED', false)) {
        return Response::notFound("La documentation de développement n'est pas activée.");
    }
    $autorises = ['index.html', 'styleguide.html'];
    if (!in_array($fichier, $autorises, true)) {
        return Response::notFound('Documentation introuvable.');
    }
    $chemin = __DIR__ . '/../resources/dev/' . $fichier;
    if (!is_file($chemin)) {
        return Response::notFound('Documentation introuvable.');
    }
    return new Response(200, (string) file_get_contents($chemin), ['Content-Type' => 'text/html; charset=utf-8']);
};
$router->publicRoute('GET', '/dev', static fn (): Response => $devDocs('index.html'), 'dev.page');
$router->publicRoute('GET', '/dev/{file}', static function (Request $request) use ($devDocs): Response {
    return $devDocs(basename((string) $request->param('file')));
}, 'dev.file');
$router->publicRoute('GET', '/openapi.json', static function (): Response {
    if (!Config::bool('DEV_DOCS_ENABLED', false)) {
        return Response::notFound("La spécification de développement n'est pas activée.");
    }
    $chemin = __DIR__ . '/../documentation/openapi.json';
    if (!is_file($chemin)) {
        return Response::notFound('Spécification introuvable.');
    }
    return new Response(200, (string) file_get_contents($chemin), ['Content-Type' => 'application/json; charset=utf-8']);
}, 'dev.openapi');

// La connexion est la seule route POST publique : elle établit elle-même la
// session. Déclarée protégée, elle renvoyait 401 avant même de lire les
// identifiants, ce qui rendait toute connexion impossible.
$router->publicRoute('POST', '/api/auth/login', [AuthController::class, 'login'], 'auth.login');
$router->publicRoute('POST', '/api/auth/register', [AuthController::class, 'register'], 'auth.register');
$router->publicRoute('POST', '/api/auth/forgot-password', [AuthController::class, 'forgotPassword'], 'auth.forgot_password');
$router->publicRoute('POST', '/api/auth/reset-password', [AuthController::class, 'resetPassword'], 'auth.reset_password');

$router->group('/api/auth', null, static function (Router $router): void {
    $router->post('/logout', [AuthController::class, 'logout'], null, 'auth.logout');
    $router->get('/me', [AuthController::class, 'me'], null, 'auth.me');
    $router->post('/password', [AuthController::class, 'changePassword'], null, 'auth.password');
    $router->put('/profile', [AuthController::class, 'updateProfile'], null, 'auth.profile');
    $router->get('/notifications', [AuthController::class, 'notifications'], null, 'auth.notifications');
    $router->post('/notifications/read', [AuthController::class, 'markNotificationsRead'], null, 'auth.notifications.read');
    $router->get('/sessions', [AuthController::class, 'sessions'], null, 'auth.sessions');
});

// Catalogue de l'API : méthode, chemin, permission requise.
$router->get(
    '/api/docs',
    static fn (): Response => Response::success(['routes' => $router->routes()]),
    'settings.view',
    'api.docs'
);

// =====================================================================
//  PAGES MÉTIER (HTML)
// =====================================================================

$router->get('/dashboard', static function (Request $request) use ($render, $presenteAlertes): Response {
    $kpis  = AnalyticsService::kpis();
    $stats = AlertEngine::statistics();

    // Série quotidienne de la valeur du stock : ancrée sur la valeur
    // courante (qui intègre déjà les mouvements du jour) et reconstruite
    // vers le passé à partir des flux réels (total_cost) sur 7 jours.
    $joursChoisis = (int) $request->queryInt('days', 7);
    $fenetre = in_array($joursChoisis, [7, 14, 30, 90], true) ? $joursChoisis : 7;
    $flux = [];
    foreach (Database::select(
        "SELECT DATE(performed_at) AS jour,
                SUM(CASE direction WHEN 'IN' THEN total_cost
                                   WHEN 'OUT' THEN -total_cost
                                   ELSE 0 END) AS flux
           FROM stock_movements
          WHERE performed_at >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
          GROUP BY DATE(performed_at)
          ORDER BY jour",
        [':d' => $fenetre]
    ) as $ligne) {
        $flux[(string) $ligne['jour']] = (float) $ligne['flux'];
    }

    $valeurCourante = (float) ($kpis['valeur_stock'] ?? 0.0);
    $serie = [];
    $apres = 0.0;
    for ($i = 0; $i < $fenetre; $i++) {
        $jour = date('Y-m-d', strtotime('-' . $i . ' days'));
        // Valeur en fin de journée : on part d'aujourd'hui et on remonte.
        $serie[$jour] = round($valeurCourante - $apres, 2);
        $apres += $flux[$jour] ?? 0.0;
    }
    ksort($serie);

    $libelles = $valeurs = [];
    foreach ($serie as $jour => $valeur) {
        $libelles[] = date('d/m', strtotime($jour));
        $valeurs[]  = $valeur;
    }

    $premiere = (float) ($valeurs[0] ?? 0.0);
    $variation = abs($premiere) > 0.0001
        ? (($valeurCourante - $premiere) / $premiere) * 100.0
        : 0.0;

    // Alertes prioritaires (les 5 plus anciennes toujours ouvertes).
    $alertesOuvertes = AlertEngine::list(['status' => 'OPEN'], 1, 5);
    $donnees = $presenteAlertes($alertesOuvertes['data'] ?? []);

    // Recommandations IA en attente de décision.
    $recommandations = [];
    foreach (Database::select(
        "SELECT id, rec_type, title, impact_level, estimated_value, currency, confidence
           FROM ai_recommendations
          WHERE status = 'NEW'
          ORDER BY FIELD(impact_level,'HIGH','MEDIUM','LOW'), confidence DESC, id DESC
          LIMIT 3"
    ) as $rec) {
        $estime = (float) ($rec['estimated_value'] ?? 0.0);
        $recommandations[] = [
            'id'     => (string) $rec['id'],
            'type'   => str_replace('_', ' ', (string) $rec['rec_type']),
            'titre'  => (string) $rec['title'],
            'impact' => $estime > 0.0
                ? money($estime, $rec['currency'] ?? null)
                : (string) ($rec['impact_level'] ?? ''),
            'confidence' => (int) round((float) ($rec['confidence'] ?? 0)),
        ];
    }

    try {
        $suggestionsIa = (new \App\Services\Ai\DailyBriefingService())->suggestions(4);
    } catch (\Throwable) {
        $suggestionsIa = [];
    }

    $donneesPage = [
        'kpis' => [
            'stock_value'      => $valeurCourante,
            'stock_value_j4'   => (int) round((float) ($kpis['couverture_jours'] ?? 0)),
            'stock_value_evol' => $variation,
            'refs_sous_seuil'  => (int) ($kpis['references_sous_seuil'] ?? 0),
            'total_refs'       => (int) ($kpis['references_actives'] ?? 0),
            'risques_rupture'  => (int) ($kpis['references_en_rupture'] ?? 0),
            'alerts_ouvertes'  => (int) ($stats['ouvertes'] ?? 0),
            'service_level'    => (float) ($kpis['taux_service'] ?? 0.0),
        ],
        'tendances' => [
            'intervalle' => $fenetre,
            'valeur_j1'  => $valeurCourante,
            'devise'     => Config::string('DEFAULT_CURRENCY', 'XOF'),
            'variation'  => $variation,
        ],
        'alertes' => [
            'ouvertes' => (int) ($stats['ouvertes'] ?? 0),
            'donnees'  => $donnees,
        ],
        'ia' => ['recommandations' => $recommandations],
        'suggestions' => $suggestionsIa,
        'risques'  => [],
        'entrepots' => [],
        // Série brute consommée par le graphique (charts.js).
        'trend' => ['labels' => $libelles, 'values' => $valeurs],
        'periode' => $fenetre,
        'alertes_critiques' => (int) ($stats['critiques'] ?? 0),
        'story' => StockStoryService::home(),
    ];

    return $render(__DIR__ . '/../app/views/dashboard/index.php', ['data' => $donneesPage]);
}, 'dashboard.view');

// Récit du stock : page de synthèse qui se dévoile au défilement.
$router->get('/synthese', static function () use ($render): Response {
    return $render(__DIR__ . '/../app/views/synthese/index.php', [
        'recit' => StockStoryService::synthese(),
        'scope' => 'Récit du stock',
    ]);
}, 'stock.view');

$router->get('/alerts', static function () use ($render, $presenteAlertes): Response {
    $stats  = AlertEngine::statistics();
    $lignes = AlertEngine::list(['status' => 'OPEN'], 1, 50);

    return $render(__DIR__ . '/../app/views/alerts/index.php', ['data' => [
        'stats'   => $stats,
        'alerts'  => $presenteAlertes($lignes['data'] ?? []),
        'alert'   => null,
        'message' => null,
    ]]);
}, 'alerts.view');

$router->get('/alerts/{id}', static function (Request $request) use ($render, $presenteAlertes): Response {
    $alerte = Database::selectOne(
        'SELECT * FROM alerts WHERE id = ?',
        [(int) $request->param('id')]
    );
    $stats  = AlertEngine::statistics();
    $lignes = AlertEngine::list(['status' => 'OPEN'], 1, 50);

    return $render(__DIR__ . '/../app/views/alerts/index.php', ['data' => [
        'stats'   => $stats,
        'alerts'  => $presenteAlertes($lignes['data'] ?? []),
        'alert'   => $alerte !== null ? $presenteAlertes([$alerte])[0] : null,
        'message' => $alerte === null ? 'Alerte introuvable.' : null,
    ]]);
}, 'alerts.view');

// ==== Tableaux de bord par rôle ====
// Chaque écran réutilise une permission métier existante (aucun vocabulaire
// RBAC parallèle) et sert la vue partagée app/views/dashboard/role.php.
$router->get('/dashboard/stock', static function () use ($render): Response {
    $donnees = DashboardController::stock();
    $donnees['pdfUrl'] = '/dashboard/stock/pdf';
    return $render(__DIR__ . '/../app/views/dashboard/role.php', $donnees);
}, 'stock.view');

$router->get('/dashboard/stock/pdf', static function (): Response {
    return PdfReportService::dashboard(DashboardController::stock(), 'stock', 'Pilotage des stocks');
}, 'stock.view', 'dashboard.stock.pdf');

$router->get('/dashboard/purchases', static function (Request $request) use ($render): Response {
    $donnees = DashboardController::purchases($request);
    $donnees['pdfUrl'] = '/dashboard/purchases/pdf';
    return $render(__DIR__ . '/../app/views/dashboard/role.php', $donnees);
}, 'purchases.view');

$router->get('/dashboard/purchases/pdf', static function (Request $request): Response {
    return PdfReportService::dashboard(DashboardController::purchases($request), 'purchases', 'Pilotage des achats');
}, 'purchases.view', 'dashboard.purchases.pdf');

$router->get('/dashboard/sales', static function () use ($render): Response {
    $donnees = DashboardController::sales();
    $donnees['pdfUrl'] = '/dashboard/sales/pdf';
    return $render(__DIR__ . '/../app/views/dashboard/role.php', $donnees);
}, 'sales.view');

$router->get('/dashboard/sales/pdf', static function (): Response {
    return PdfReportService::dashboard(DashboardController::sales(), 'sales', 'Pilotage des ventes');
}, 'sales.view', 'dashboard.sales.pdf');

$router->get('/dashboard/analytics', static function () use ($render): Response {
    $donnees = DashboardController::analytics();
    $donnees['pdfUrl'] = '/dashboard/analytics/pdf';
    return $render(__DIR__ . '/../app/views/dashboard/role.php', $donnees);
}, 'analytics.view');

$router->get('/dashboard/analytics/pdf', static function (): Response {
    return PdfReportService::dashboard(DashboardController::analytics(), 'analytics', 'Pilotage analytique');
}, 'analytics.view', 'dashboard.analytics.pdf');

// =====================================================================
//  PAGES MÉTIER (HTML) — catalogue, flux, analytique, administration
//
//  Chaque page appelle le contrôleur correspondant en interne (même
//  logique, mêmes règles) puis rend la vue avec les données déballées.
// =====================================================================

$ctrlStock     = new InventoryController();
$ctrlFlux      = new FlowController();
$ctrlAdmin     = new AdminController();
$ctrlIA        = new IntelligenceController();
$ctrlCatalogue = new CatalogController();

/** Déballe la charge utile (data / meta) d'une réponse contrôleur. */
$deballer = static function (Response $reponse): array {
    $payload = is_array($reponse->payload) ? $reponse->payload : [];
    return [
        'data' => $payload['data'] ?? [],
        'meta' => $payload['meta'] ?? [],
    ];
};

// --- Produits (catalogue) ----------------------------------------------

$router->get('/products', static function (Request $request) use ($render): Response {
    $page     = max(1, $request->queryInt('page', 1));
    $parPage  = 25;
    $recherche = is_string($request->query('search')) ? trim($request->query('search')) : '';

    $where  = 'p.deleted_at IS NULL';
    $params = [];
    if ($recherche !== '') {
        $where .= ' AND (p.sku LIKE :s0 OR p.name LIKE :s1 OR p.barcode LIKE :s2)';
        $term = '%' . $recherche . '%';
        $params[':s0'] = $term;
        $params[':s1'] = $term;
        $params[':s2'] = $term;
    }

    $total = (int) Database::scalar("SELECT COUNT(*) FROM products p WHERE {$where}", $params);
    $produits = Database::select(
        "SELECT p.id, p.sku, p.name, p.product_type, p.cost_price, p.selling_price, p.is_active,
                c.name AS category, p.min_stock,
                COALESCE(st.qty_available, 0) AS qty_available,
                COALESCE(st.stock_value, 0) AS stock_value
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
           LEFT JOIN (
               SELECT product_id,
                      SUM(qty_on_hand - qty_reserved - qty_blocked) AS qty_available,
                      SUM((qty_on_hand - qty_reserved - qty_blocked) * unit_cost) AS stock_value
                 FROM stock_items
                GROUP BY product_id
           ) st ON st.product_id = p.id
          WHERE {$where}
          ORDER BY p.name ASC
          LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
        $params
    );

    return $render(__DIR__ . '/../app/views/products/list.php', [
        'state'    => 'data',
        'products' => $produits,
        'meta'     => ['page' => $page, 'per_page' => $parPage, 'total' => $total, 'total_pages' => max(1, (int) ceil($total / $parPage))],
        'search'   => $recherche,
    ]);
}, 'products.view');

$router->get('/products/form', static function () use ($render): Response {
    return $render(__DIR__ . '/../app/views/products/form.php', [
        'state'      => 'idle',
        'product'    => [],
        'categories' => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
        'formAction' => '/api/catalog/products',
        'method'     => 'POST',
    ]);
}, 'products.create');

// --- Scoring fournisseur ------------------------------------------------
$router->get('/suppliers/scorecards', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->scorecards($request));

    return $render(__DIR__ . '/../app/views/suppliers/scorecards.php', [
        'scorecards' => $lignes['data'],
        'meta'       => $lignes['meta'],
    ]);
}, 'purchases.view');

// Détail du score d'un fournisseur (valeurs persistées, lecture seule).
$router->get('/suppliers/{id}/score', static function (Request $request) use ($render): Response {
    $id = (int) $request->param('id');

    $fournisseur = Database::selectOne('SELECT * FROM suppliers WHERE id = ?', [$id]);
    if ($fournisseur === null) {
        return Response::notFound('Fournisseur introuvable.');
    }

    return $render(__DIR__ . '/../app/views/suppliers/score.php', [
        'fournisseur'    => $fournisseur,
        'historique'     => Database::select(
            'SELECT * FROM supplier_scorecards WHERE supplier_id = ? ORDER BY computed_at DESC LIMIT 24',
            [$id]
        ),
        'peutRecalculer' => \App\Core\Rbac::can('suppliers.score'),
    ]);
}, 'suppliers.view');

// Les écrans fournisseurs, clients, catégories, marques et unités sont
// servis par le référentiel générique (voir $references plus bas).

$router->get('/items/add', static function () use ($render): Response {
    return $render(__DIR__ . '/../app/views/products/form.php', [
        'state'      => 'idle',
        'product'    => [],
        'categories' => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
        'formAction' => '/api/catalog/products',
        'method'     => 'POST',
    ]);
}, 'products.create');

$router->get('/products/{id}', static function (Request $request) use ($render): Response {
    $produit = Database::selectOne(
        'SELECT * FROM products WHERE id = ? AND deleted_at IS NULL',
        [(int) $request->param('id')]
    );
    if ($produit === null) {
        return Response::notFound('Produit introuvable.');
    }

    return $render(__DIR__ . '/../app/views/products/form.php', [
        'state'      => 'idle',
        'product'    => $produit,
        'categories' => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
        'formAction' => '/api/catalog/products/' . (int) $produit['id'],
        'method'     => 'PUT',
        'recit'      => StockStoryService::produit((int) $produit['id']),
    ]);
}, 'products.view');

// --- Stock et opérations -----------------------------------------------

$router->get('/stock', static function (Request $request) use ($render, $ctrlStock, $deballer): Response {
    $sommaire = $deballer($ctrlStock->summary($request))['data'];
    $lignes   = $deballer($ctrlStock->items($request));

    $produits = Database::select(
        'SELECT p.id, p.sku, p.name
           FROM products p
          WHERE p.deleted_at IS NULL AND p.is_active = 1
          ORDER BY p.name ASC'
    );
    $emplacements = Database::select(
        "SELECT l.id, l.code, l.full_code, l.warehouse_id, w.name AS warehouse_name
           FROM locations l
           JOIN warehouses w ON w.id = l.warehouse_id
          WHERE l.is_active = 1
          ORDER BY w.name ASC, l.code ASC"
    );
    $entrepots = Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC');

    return $render(__DIR__ . '/../app/views/inventory/index.php', [
        'state'   => 'data',
        'summary' => [
            'nb_produits'  => (int) ($sommaire['references_actives'] ?? 0),
            'stock_value'  => (float) ($sommaire['valeur_totale'] ?? 0),
            'devise'       => Config::string('DEFAULT_CURRENCY', 'XOF'),
            'en_rupture'   => (int) ($sommaire['en_rupture'] ?? 0),
            'sous_seuil'   => (int) ($sommaire['sous_seuil'] ?? 0),
        ],
        'items'        => $lignes['data'],
        'meta'         => $lignes['meta'],
        'produits'     => $produits,
        'emplacements' => $emplacements,
        'entrepots'    => $entrepots,
        'peutAjuster'  => Rbac::can('stock.adjust'),
        'peutTransferer' => Rbac::can('stock.transfer'),
        'recit'        => StockStoryService::stockPage(),
    ]);
}, 'stock.view');

$operationsPage = static function (Request $request) use ($render, $ctrlStock, $deballer): Response {
    $mouvements = $deballer($ctrlStock->movements($request));
    $taches     = $deballer($ctrlStock->tasks($request));
    $wms        = $deballer($ctrlStock->wmsDashboard($request))['data'];

    return $render(__DIR__ . '/../app/views/operations/list.php', [
        'state'         => 'data',
        'movements'     => $mouvements['data'],
        'movementMeta'  => $mouvements['meta'],
        'tasks'         => $taches['data'],
        'wmsDashboard'  => $wms,
    ]);
};

$router->get('/movements', $operationsPage, 'movements.view');

// Écran WMS détaillé : la page montre les tâches avec leurs lignes une à une
// (produit, emplacements, quantités, état) et les transitions autorisées par le
// rôle. Les lignes sont chargées en une seule requête pour la page affichée.
$router->get('/tasks', static function (Request $request) use ($render, $ctrlStock, $deballer): Response {
    $taches = $deballer($ctrlStock->tasks($request));
    $wms    = $deballer($ctrlStock->wmsDashboard($request))['data'];

    $ids = array_values(array_filter(array_map('intval', array_column($taches['data'], 'id'))));
    $lignesParTache = [];
    if ($ids !== []) {
        foreach (Database::select(
            'SELECT wl.*, p.sku, p.name AS product_name,
                    lf.code AS from_location_code, lt.code AS to_location_code
               FROM warehouse_task_lines wl
               JOIN products p ON p.id = wl.product_id
               LEFT JOIN locations lf ON lf.id = wl.from_location_id
               LEFT JOIN locations lt ON lt.id = wl.to_location_id
              WHERE wl.task_id IN (' . implode(',', $ids) . ')
              ORDER BY wl.task_id, wl.sequence_no, wl.id'
        ) as $ligne) {
            $lignesParTache[(int) $ligne['task_id']][] = $ligne;
        }
    }

    return $render(__DIR__ . '/../app/views/operations/tasks.php', [
        'state'        => 'data',
        'taches'       => $taches['data'],
        'meta'         => $taches['meta'],
        'lignes'       => $lignesParTache,
        'wmsDashboard' => is_array($wms) ? $wms : [],
    ]);
}, 'wms.view');

$router->get('/inventories', static function (Request $request) use ($render, $ctrlStock, $deballer): Response {
    $lignes = $deballer($ctrlStock->inventories($request));

    return $render(__DIR__ . '/../app/views/inventories/index.php', [
        'inventaires'  => $lignes['data'],
        'meta'         => $lignes['meta'],
        'entrepots'    => Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'),
        'categories'   => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
        'peutCreer'    => Rbac::can('inventory.create'),
        'peutCompter'  => Rbac::can('inventory.count'),
        'peutValider'  => Rbac::can('inventory.validate'),
    ]);
}, 'inventory.view');

$router->get('/warehouses', static function (Request $request) use ($render): Response {
    $page    = max(1, $request->queryInt('page', 1));
    $parPage = 25;
    $total   = (int) Database::scalar('SELECT COUNT(*) FROM warehouses WHERE deleted_at IS NULL');
    $lignes  = Database::select(
        "SELECT id, code, name, warehouse_type, city, total_area_m2, max_pallet_positions, is_active
           FROM warehouses WHERE deleted_at IS NULL
          ORDER BY name ASC LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage)
    );

    return $render(__DIR__ . '/../app/views/warehouses/index.php', [
        'entrepots' => $lignes,
        'meta'      => ['page' => $page, 'per_page' => $parPage, 'total' => $total, 'total_pages' => max(1, (int) ceil($total / $parPage))],
    ]);
}, 'warehouses.view');

// =====================================================================
//  RÉFÉRENTIELS SECONDAIRES (HTML)
//
//  Dix référentiels partagent le même écran de consultation : ils ne diffèrent
//  que par leurs colonnes. La requête est celle de l'API catalogue (mêmes
//  filtres, même recherche, même pagination) et la vue
//  app/views/references/list.php est pilotée par la description ci-dessous.
//  Chaque écran porte la permission de la ressource correspondante : la page
//  et l'API restent donc protégées par la même règle RBAC.
// =====================================================================

$typesZone = [
    'RECEIVING' => 'Réception', 'STORAGE' => 'Stockage', 'PICKING' => 'Préparation',
    'PACKING' => 'Colisage', 'SHIPPING' => 'Expédition', 'QUARANTINE' => 'Quarantaine',
    'RETURNS' => 'Retours', 'CROSSDOCK' => 'Cross-docking', 'DANGER' => 'Danger',
];

$typesEmplacement = [
    'BULK' => 'Vrac', 'PALLET' => 'Palette', 'SHELF' => 'Étagère', 'BIN' => 'Casier',
    'FLOOR' => 'Sol', 'DOCK' => 'Quai', 'STAGING' => 'Zone tampon',
];

$references = [
    'categories' => [
        'chemin' => '/categories', 'titre' => 'Catégories', 'icone' => '🗂️',
        'permission' => 'categories.view',
        'description' => 'Catégories de produits : hiérarchie, description et statut. Une catégorie peut avoir une catégorie parente.',
        'placeholder' => 'Code, nom ou description…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'parent_name', 'libelle' => 'Catégorie parente'],
            ['cle' => 'description', 'libelle' => 'Description'],
            ['cle' => 'is_active', 'libelle' => 'Statut', 'format' => 'bool', 'vrai' => 'Active', 'faux' => 'Inactive'],
        ],
    ],
    'brands' => [
        'chemin' => '/brands', 'titre' => 'Marques', 'icone' => '⭐',
        'permission' => 'brands.view',
        'description' => 'Marques rattachées aux produits : code, pays, site web et statut.',
        'placeholder' => 'Code, nom ou pays…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'country', 'libelle' => 'Pays'],
            ['cle' => 'website', 'libelle' => 'Site web'],
            ['cle' => 'is_active', 'libelle' => 'Statut', 'format' => 'bool', 'vrai' => 'Active', 'faux' => 'Inactive'],
        ],
    ],
    'units' => [
        'chemin' => '/units', 'titre' => 'Unités', 'icone' => '⚖️',
        'permission' => 'units.view',
        'description' => 'Unités de mesure utilisées par les produits et les conversions : code, symbole, catégorie et statut.',
        'placeholder' => 'Code, nom ou symbole…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'symbol', 'libelle' => 'Symbole'],
            ['cle' => 'category', 'libelle' => 'Catégorie', 'format' => 'pill'],
            ['cle' => 'is_active', 'libelle' => 'Statut', 'format' => 'bool', 'vrai' => 'Active', 'faux' => 'Inactive'],
        ],
    ],
    'suppliers' => [
        'chemin' => '/suppliers', 'titre' => 'Fournisseurs', 'icone' => '🏭',
        'permission' => 'suppliers.view',
        'description' => 'Fournisseurs : coordonnées, conditions commerciales, délais, risque et statut. Ouvrez les fiches de score pour comparer leur fiabilité.',
        'placeholder' => 'Code, nom, e-mail ou ville…',
        'actions' => [
            ['href' => '/suppliers/scorecards', 'libelle' => 'Fiches de score', 'permission' => 'purchases.view'],
            ['href' => '/api/export/suppliers?format=csv', 'libelle' => 'Exporter CSV', 'download' => true],
        ],
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Fournisseur'],
            ['cle' => 'city', 'libelle' => 'Ville'],
            ['cle' => 'country', 'libelle' => 'Pays'],
            ['cle' => 'status', 'libelle' => 'Statut', 'format' => 'pill'],
            ['cle' => 'risk_level', 'libelle' => 'Risque', 'format' => 'pill'],
            ['cle' => 'score_global', 'libelle' => 'Score', 'format' => 'num', 'classe' => 'num'],
            ['cle' => 'is_preferred', 'libelle' => 'Préféré', 'format' => 'bool', 'vrai' => 'Oui', 'faux' => 'Non'],
        ],
    ],
    'customers' => [
        'chemin' => '/customers', 'titre' => 'Clients', 'icone' => '🤝',
        'permission' => 'customers.view',
        'description' => 'Clients : coordonnées, type, segment, plafond de crédit et statut.',
        'placeholder' => 'Code, nom, e-mail ou ville…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Client'],
            ['cle' => 'customer_type', 'libelle' => 'Type', 'format' => 'pill'],
            ['cle' => 'city', 'libelle' => 'Ville'],
            ['cle' => 'segment', 'libelle' => 'Segment'],
            ['cle' => 'status', 'libelle' => 'Statut', 'format' => 'pill'],
            ['cle' => 'credit_limit', 'libelle' => 'Plafond crédit', 'format' => 'money', 'classe' => 'num'],
        ],
    ],
    'lots' => [
        'chemin' => '/lots', 'titre' => 'Lots', 'icone' => '🏷️',
        'permission' => 'stock.view',
        'description' => 'Lots suivis par produit. Le statut du lot prime sur sa date pour décider de sa disponibilité.',
        'placeholder' => 'N° de lot ou produit…',
        'colonnes' => [
            ['cle' => 'lot_number', 'libelle' => 'N° de lot', 'format' => 'code'],
            ['cle' => 'product_name', 'libelle' => 'Produit'],
            ['cle' => 'supplier_name', 'libelle' => 'Fournisseur'],
            ['cle' => 'manufacture_date', 'libelle' => 'Fabrication', 'format' => 'date'],
            ['cle' => 'expiry_date', 'libelle' => 'Expiration', 'format' => 'date'],
            ['cle' => 'received_date', 'libelle' => 'Réception', 'format' => 'date'],
            ['cle' => 'status', 'libelle' => 'Statut', 'format' => 'pill'],
        ],
    ],
    'serial_numbers' => [
        'chemin' => '/serial-numbers', 'titre' => 'Numéros de série', 'icone' => '🔢',
        'permission' => 'stock.view',
        'description' => 'Traçabilité unitaire : chaque numéro de série porte son emplacement et son état, de la réception à l\'expédition.',
        'placeholder' => 'Numéro de série ou produit…',
        'colonnes' => [
            ['cle' => 'serial', 'libelle' => 'Numéro de série', 'format' => 'code'],
            ['cle' => 'product_name', 'libelle' => 'Produit'],
            ['cle' => 'status', 'libelle' => 'Statut', 'format' => 'pill'],
            ['cle' => 'location_code', 'libelle' => 'Emplacement', 'format' => 'code'],
            ['cle' => 'received_at', 'libelle' => 'Reçu le', 'format' => 'datetime'],
            ['cle' => 'shipped_at', 'libelle' => 'Expédié le', 'format' => 'datetime'],
        ],
    ],
    'sites' => [
        'chemin' => '/sites', 'titre' => 'Sites', 'icone' => '🏢',
        'permission' => 'warehouses.view',
        'description' => 'Sites de l\'entreprise : siège, entrepôts, usines, magasins et bureaux. Chaque entrepôt rattache son site.',
        'placeholder' => 'Code, nom ou ville…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'city', 'libelle' => 'Ville'],
            ['cle' => 'country', 'libelle' => 'Pays'],
            ['cle' => 'is_active', 'libelle' => 'État', 'format' => 'bool'],
        ],
    ],
    'zones' => [
        'chemin' => '/zones', 'titre' => 'Zones', 'icone' => '🧭',
        'permission' => 'locations.view',
        'description' => 'Zones d\'un entrepôt (réception, stockage, préparation…) et leur priorité de prélèvement.',
        'placeholder' => 'Code ou nom de zone…',
        'colonnes' => [
            ['cle' => 'warehouse_name', 'libelle' => 'Entrepôt'],
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'zone_type', 'libelle' => 'Type', 'format' => 'pill', 'libelles' => $typesZone],
            ['cle' => 'pick_priority', 'libelle' => 'Priorité', 'format' => 'int'],
            ['cle' => 'is_active', 'libelle' => 'État', 'format' => 'bool'],
        ],
    ],
    'racks' => [
        'chemin' => '/racks', 'titre' => 'Racks', 'icone' => '🗄️',
        'permission' => 'locations.view',
        'description' => 'Racks et rayonnages rattachés à une zone : allée, travée, nombre de niveaux et charge maximale.',
        'placeholder' => 'Code, nom ou allée…',
        'colonnes' => [
            ['cle' => 'code', 'libelle' => 'Code', 'format' => 'code'],
            ['cle' => 'name', 'libelle' => 'Nom'],
            ['cle' => 'zone_name', 'libelle' => 'Zone'],
            ['cle' => 'warehouse_name', 'libelle' => 'Entrepôt'],
            ['cle' => 'aisle', 'libelle' => 'Allée'],
            ['cle' => 'levels_count', 'libelle' => 'Niveaux', 'format' => 'int'],
            ['cle' => 'max_weight_kg', 'libelle' => 'Charge max (kg)', 'format' => 'int'],
            ['cle' => 'is_active', 'libelle' => 'État', 'format' => 'bool'],
        ],
    ],
    'locations' => [
        'chemin' => '/locations', 'titre' => 'Emplacements', 'icone' => '📍',
        'permission' => 'locations.view',
        'description' => 'Emplacements de stockage : code complet, type, capacité et état de blocage. C\'est l\'adresse logistique de chaque quantité.',
        'placeholder' => 'Code d\'emplacement…',
        'colonnes' => [
            ['cle' => 'full_code', 'libelle' => 'Code complet', 'format' => 'code'],
            ['cle' => 'warehouse_name', 'libelle' => 'Entrepôt'],
            ['cle' => 'zone_name', 'libelle' => 'Zone'],
            ['cle' => 'location_type', 'libelle' => 'Type', 'format' => 'enum', 'libelles' => $typesEmplacement],
            ['cle' => 'pick_sequence', 'libelle' => 'Ordre de prélèvement', 'format' => 'int'],
            ['cle' => 'max_qty', 'libelle' => 'Capacité', 'format' => 'qty'],
            ['cle' => 'is_blocked', 'libelle' => 'Blocage', 'format' => 'bool', 'vrai' => 'Bloqué', 'faux' => 'Libre'],
            ['cle' => 'is_active', 'libelle' => 'État', 'format' => 'bool'],
        ],
    ],
    'product_variants' => [
        'chemin' => '/product-variants', 'titre' => 'Variantes produits', 'icone' => '🎨',
        'permission' => 'products.view',
        'description' => 'Déclinaisons d\'un produit (taille, couleur, conditionnement) : chacune porte sa référence et son prix de vente.',
        'placeholder' => 'SKU, nom ou code-barres…',
        'colonnes' => [
            ['cle' => 'sku', 'libelle' => 'SKU', 'format' => 'code'],
            ['cle' => 'product_name', 'libelle' => 'Produit parent'],
            ['cle' => 'name', 'libelle' => 'Variante'],
            ['cle' => 'selling_price', 'libelle' => 'Prix de vente', 'format' => 'money'],
            ['cle' => 'is_active', 'libelle' => 'État', 'format' => 'bool'],
        ],
    ],
    'unit_conversions' => [
        'chemin' => '/unit-conversions', 'titre' => 'Conversions d\'unités', 'icone' => '📐',
        'permission' => 'units.view',
        'description' => 'Facteurs de conversion entre unités, généraux ou propres à un produit. Ils rendent les quantités comparables d\'une unité à l\'autre.',
        'placeholder' => 'Unité ou produit…',
        'colonnes' => [
            ['cle' => 'from_symbol', 'libelle' => 'De', 'format' => 'code'],
            ['cle' => 'to_symbol', 'libelle' => 'Vers', 'format' => 'code'],
            ['cle' => 'factor', 'libelle' => 'Facteur', 'format' => 'num', 'classe' => 'num'],
            ['cle' => 'product_name', 'libelle' => 'Produit (vide = générale)'],
        ],
    ],
    'contacts' => [
        'chemin' => '/contacts', 'titre' => 'Contacts', 'icone' => '📇',
        'permission' => 'customers.view',
        'description' => 'Interlocuteurs rattachés à un client ou à un fournisseur, avec leur rôle et leur contact direct.',
        'placeholder' => 'Nom, tiers, email ou téléphone…',
        'colonnes' => [
            ['cle' => 'full_name', 'libelle' => 'Nom'],
            ['cle' => 'role', 'libelle' => 'Fonction'],
            ['cle' => 'owner_name', 'libelle' => 'Rattaché à'],
            ['cle' => 'owner_type', 'libelle' => 'Type', 'format' => 'pill'],
            ['cle' => 'email', 'libelle' => 'Email'],
            ['cle' => 'phone', 'libelle' => 'Téléphone'],
            ['cle' => 'is_primary', 'libelle' => 'Contact principal', 'format' => 'bool', 'vrai' => 'Principal'],
        ],
    ],
    'supplier_contracts' => [
        'chemin' => '/supplier-contracts', 'titre' => 'Contrats fournisseurs', 'icone' => '📄',
        'permission' => 'suppliers.view',
        'description' => 'Contrats négociés avec les fournisseurs : référence, période de validité, montant et statut.',
        'placeholder' => 'Référence, intitulé ou fournisseur…',
        'colonnes' => [
            ['cle' => 'reference', 'libelle' => 'Référence', 'format' => 'code'],
            ['cle' => 'title', 'libelle' => 'Intitulé'],
            ['cle' => 'supplier_name', 'libelle' => 'Fournisseur'],
            ['cle' => 'start_date', 'libelle' => 'Début', 'format' => 'date'],
            ['cle' => 'end_date', 'libelle' => 'Fin', 'format' => 'date'],
            ['cle' => 'value', 'libelle' => 'Montant', 'format' => 'money'],
            ['cle' => 'status', 'libelle' => 'Statut', 'format' => 'pill'],
        ],
    ],
];

// =====================================================================
//  CATALOGUE — FAMILLES DE PERMISSIONS
//
//  Une seule carte pour deux usages : elle déclare les routes de l'API CRUD
//  plus bas, et elle décide des boutons que les écrans de référentiel
//  affichent. Lecture ouverte à tous les rôles métier ; écriture réservée au
//  rôle propriétaire (mutualisée par famille : variantes → produits,
//  conversions d'unités → unités, lots et numéros de série → stock…).
// =====================================================================

$catalogue = [
    'products'           => ['products.view',    'products.create',    'products.update',    'products.delete'],
    'product_variants'   => ['products.view',    'products.create',    'products.update',    'products.delete'],
    'categories'         => ['categories.view',  'categories.create',  'categories.update',  'categories.delete'],
    'brands'             => ['brands.view',      'brands.create',      'brands.update',      'brands.delete'],
    'units'              => ['units.view',       'units.create',       'units.update',       'units.delete'],
    'unit_conversions'   => ['units.view',       'units.create',       'units.update',       'units.delete'],
    'suppliers'          => ['suppliers.view',   'suppliers.create',   'suppliers.update',   'suppliers.delete'],
    'product_suppliers'  => ['suppliers.view',   'suppliers.create',   'suppliers.update',   'suppliers.delete'],
    'supplier_contracts' => ['suppliers.view',   'suppliers.create',   'suppliers.update',   'suppliers.delete'],
    'customers'          => ['customers.view',   'customers.create',   'customers.update',   'customers.delete'],
    'contacts'           => ['customers.view',   'customers.create',   'customers.update',   'customers.delete'],
    'sites'              => ['warehouses.view',  'warehouses.create',  'warehouses.update',  'warehouses.delete'],
    'warehouses'         => ['warehouses.view',  'warehouses.create',  'warehouses.update',  'warehouses.delete'],
    'zones'              => ['locations.view',   'locations.create',   'locations.update',   'locations.delete'],
    'racks'              => ['locations.view',   'locations.create',   'locations.update',   'locations.delete'],
    'locations'          => ['locations.view',   'locations.create',   'locations.update',   'locations.delete'],
    'lots'               => ['stock.view',       'stock.adjust',       'stock.adjust',       'stock.adjust'],
    'serial_numbers'     => ['stock.view',       'stock.adjust',       'stock.adjust',       'stock.adjust'],
];

foreach ($references as $ressource => $ecran) {
    // Écran et API partagent la même carte de permissions : un bouton n'est
    // affiché que si l'action correspondante est permise par le rôle, et l'API
    // la revérifie de son côté.
    $droits = $catalogue[$ressource] ?? [
        $ecran['permission'], $ecran['permission'], $ecran['permission'], $ecran['permission'],
    ];

    /** @var array<int, array{href:string, libelle:string, permission?:string, download?:bool}> $actionsEcran */
    $actionsEcran = $ecran['actions'] ?? [];
    $actionsEcran = array_values(array_filter(
        $actionsEcran,
        static fn (array $lien): bool => !isset($lien['permission']) || Rbac::can((string) $lien['permission'])
    ));

    $router->get(
        $ecran['chemin'],
        static function (Request $request) use ($render, $ctrlCatalogue, $deballer, $ecran, $ressource, $droits, $actionsEcran): Response {
            $lignes = $deballer($ctrlCatalogue->listResource($request, $ressource));

            return $render(__DIR__ . '/../app/views/references/list.php', [
                'state'       => 'data',
                'titre'       => $ecran['titre'],
                'description' => $ecran['description'],
                'icone'       => $ecran['icone'],
                'permission'  => $ecran['permission'],
                'chemin'      => $ecran['chemin'],
                'ressource'   => $ressource,
                'recherchePlaceholder' => $ecran['placeholder'],
                'colonnes'    => $ecran['colonnes'],
                'actions'     => $actionsEcran,
                'champs'      => $ctrlCatalogue->formFields($ressource),
                'droits'      => [
                    'creer'     => Rbac::can($droits[1]),
                    'modifier'  => Rbac::can($droits[2]),
                    'supprimer' => Rbac::can($droits[3]),
                ],
                'lignes'      => $lignes['data'],
                'meta'        => $lignes['meta'],
                'recherche'   => trim((string) $request->query('search', '')),
            ]);
        },
        $ecran['permission'],
        'reference.' . $ressource
    );
}

// --- Flux de marchandise -------------------------------------------------

$router->get('/purchases', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->purchaseOrders($request));

    return $render(__DIR__ . '/../app/views/purchasing/index.php', [
        'orders'       => $lignes['data'],
        'meta'         => $lignes['meta'],
        'fournisseurs' => Database::select("SELECT id, name, code FROM suppliers WHERE status <> 'BLOCKED' ORDER BY name ASC"),
        'entrepots'    => Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'),
        'produits'     => Database::select('SELECT id, sku, name, cost_price FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name ASC'),
        'peutCreer'    => Rbac::can('purchases.create'),
        'peutModifier' => Rbac::can('purchases.update'),
        'peutRecevoir' => Rbac::can('purchases.receive'),
        'parcours'     => StockStoryService::reappro(),
    ]);
}, 'purchases.view');

$router->get('/sales', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->salesOrders($request));

    $stats = [
        'total'         => (int) Database::scalar('SELECT COUNT(*) FROM sales_orders'),
        'a_preparer'    => (int) Database::scalar("SELECT COUNT(*) FROM sales_orders WHERE status IN ('CONFIRMED','RESERVED','PARTIALLY_RESERVED','PICKING')"),
        'expediees'     => (int) Database::scalar("SELECT COUNT(*) FROM sales_orders WHERE status IN ('SHIPPED','DELIVERED')"),
        'avec_reliquat' => (int) Database::scalar('SELECT COUNT(*) FROM sales_orders WHERE has_backorder = 1'),
        'ca'            => (float) Database::scalar("SELECT COALESCE(SUM(total_amount),0) FROM sales_orders WHERE status <> 'CANCELLED' AND order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"),
    ];

    return $render(__DIR__ . '/../app/views/sales/index.php', [
        'stats'        => $stats,
        'orders'       => $lignes['data'],
        'meta'         => $lignes['meta'],
        'clients'      => Database::select("SELECT id, code, name FROM customers WHERE status = 'ACTIVE' ORDER BY name ASC"),
        'entrepots'    => Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'),
        'produits'     => Database::select('SELECT id, sku, name, selling_price FROM products WHERE deleted_at IS NULL AND is_active = 1 AND is_sellable = 1 ORDER BY name ASC'),
        'peutCreer'    => Rbac::can('sales.create'),
        'peutReserver' => Rbac::can('sales.reserve'),
        'peutExpedier' => Rbac::can('sales.ship'),
        'peutAnnuler'  => Rbac::can('sales.cancel'),
    ]);
}, 'sales.view');

// Demandes d'achat : liste filtrable, création multi-lignes et décision.
$router->get('/purchase-requests', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->purchaseRequests($request));

    return $render(__DIR__ . '/../app/views/purchasing/requests.php', [
        'demandes'      => $lignes['data'],
        'meta'          => $lignes['meta'],
        'entrepots'     => Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'),
        'fournisseurs'  => Database::select("SELECT id, name, code FROM suppliers WHERE deleted_at IS NULL AND status <> 'BLACKLISTED' ORDER BY name ASC"),
        'produits'      => Database::select('SELECT id, sku, name, cost_price FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name ASC'),
        'peutCreer'     => Rbac::can('purchases.create'),
        'peutApprouver' => Rbac::can('purchases.approve'),
        'recherche'     => trim((string) $request->query('search', '')),
        'filtreStatut'  => (string) ($request->query('status') ?? ''),
    ]);
}, 'purchases.view');

// Reliquats clients (backorders) : consultation, le traitement passe par la
// réservation ou l'expédition de la commande client.
$router->get('/backorders', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->backorders($request));

    return $render(__DIR__ . '/../app/views/sales/backorders.php', [
        'reliquats'    => $lignes['data'],
        'meta'         => $lignes['meta'],
        'filtreStatut' => (string) ($request->query('status') ?? ''),
    ]);
}, 'sales.view');

// WMS : réapprovisionnement des zones de prélèvement et cross-docking.
$router->get('/wms', static function (Request $request) use ($render): Response {
    return $render(__DIR__ . '/../app/views/operations/wms.php', [
        'entrepots'      => Database::select('SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'),
        'produits'       => Database::select('SELECT id, sku, name FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name ASC'),
        'peutReappro'    => Rbac::can('wms.replenish'),
        'peutCrossdock'  => Rbac::can('wms.crossdock'),
        'peutCreerTache' => Rbac::can('wms.assign'),
    ]);
}, 'wms.view');

$router->get('/deliveries', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->deliveries($request));

    return $render(__DIR__ . '/../app/views/deliveries/index.php', [
        'livraisons'    => $lignes['data'],
        'meta'          => $lignes['meta'],
        'peutConfirmer' => Rbac::can('sales.deliver'),
    ]);
}, 'sales.view');

// Retours clients : liste filtrable, répartition par statut et détail en modale
// (réception et traitement ligne à ligne sont des actions d'API, jamais rendues
// par le serveur).
$router->get('/returns', static function (Request $request) use ($render, $ctrlFlux, $deballer): Response {
    $lignes = $deballer($ctrlFlux->returns($request));
    $stats  = Database::select(
        'SELECT status, COUNT(*) AS nombre, COALESCE(SUM(total_value), 0) AS valeur
           FROM customer_returns
          GROUP BY status'
    );

    return $render(__DIR__ . '/../app/views/returns/index.php', [
        'retours' => $lignes['data'],
        'meta'    => $lignes['meta'],
        'stats'   => $stats,
    ]);
}, 'returns.view');

// --- Analytique et intelligence -----------------------------------------

$router->get('/analytics', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $kpiData  = $deballer($ctrlIA->kpis($request))['data'];
    $tendances = $deballer($ctrlIA->trends($request))['data'];
    $tops     = $deballer($ctrlIA->topProducts($request))['data'];

    return $render(__DIR__ . '/../app/views/analytics/index.php', [
        'kpis'      => is_array($kpiData['kpis'] ?? null) ? $kpiData['kpis'] : (is_array($kpiData) ? $kpiData : []),
        'tendances' => is_array($tendances) ? $tendances : [],
        'tops'      => is_array($tops) ? $tops : [],
    ]);
}, 'analytics.view');

// --- Prédiction de rupture et de surstock --------------------------------
// Niveaux de risque (faible / moyen / élevé / rupture probable) et facteurs
// explicatifs par produit, filtrables par entrepôt et catégorie. Le calcul
// est celui de l'API /api/analytics/risks : la page n'ajoute que la mise en
// forme, et le bouton « Actualiser » rejoue l'API côté client.
$router->get('/risks', static function (Request $request) use ($render): Response {
    $warehouseId = $request->queryInt('warehouse_id') ?: null;
    $categoryId  = $request->queryInt('category_id') ?: null;

    try {
        return $render(__DIR__ . '/../app/views/risks/index.php', [
            'state'      => 'data',
            'rupture'    => AnalyticsService::stockoutRisk(150, $warehouseId, $categoryId),
            'surstock'   => AnalyticsService::overstockRisk(150, $warehouseId, $categoryId),
            'entrepots'  => Database::select(
                'SELECT id, name FROM warehouses WHERE deleted_at IS NULL ORDER BY name ASC'
            ),
            'categories' => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
            'filtres'    => ['warehouse_id' => $warehouseId, 'category_id' => $categoryId],
        ]);
    } catch (\Throwable) {
        return $render(__DIR__ . '/../app/views/risks/index.php', [
            'state' => 'error',
            'error' => ['message' => 'Le calcul des prédictions de risque a échoué. Vérifiez la base de données puis réessayez.'],
        ]);
    }
}, 'analytics.view');

$router->get('/ai/recommendations', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes = $deballer($ctrlIA->recommendations($request));

    return $render(__DIR__ . '/../app/views/ai/recommendations.php', [
        'recommandations' => $lignes['data'],
        'meta'            => $lignes['meta'],
    ]);
}, 'ai.recommendation_view');

$router->get('/ai/copilot', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    // L'état de la couche IA (fournisseur, modèle, mode local ou hybride) est
    // affiché en permanence : l'utilisateur doit savoir qui produit la réponse.
    $etat = $deballer($ctrlIA->aiStatus($request))['data'];

    return $render(__DIR__ . '/../app/views/ai/copilot.php', [
        'iaEtat' => is_array($etat) ? $etat : [],
    ]);
}, 'ai.copilot');

$router->get('/ai/decisions', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes = $deballer($ctrlIA->decisions($request));

    return $render(__DIR__ . '/../app/views/ai/decisions.php', [
        'decisions'   => $lignes['data'],
        'meta'        => $lignes['meta'],
        'peutDecider' => \App\Core\Rbac::can('ai.decision_approve'),
    ]);
}, 'ai.decision_view');

// --- Prévisions de demande ----------------------------------------------
// Le tableau vient du contrôleur (pagination et filtres identiques à l'API) ;
// le graphique et les indicateurs sont agrégés ici pour rester lisibles même
// lorsque la pagination ne couvre qu'une partie de l'horizon.
$router->get('/forecasts', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes = $deballer($ctrlIA->forecasts($request));

    $serie = Database::select(
        "SELECT forecast_date,
                SUM(forecast_qty) AS prevu,
                SUM(actual_qty)   AS reel,
                COUNT(*)          AS nb
           FROM demand_forecasts
          WHERE forecast_date >= CURDATE()
          GROUP BY forecast_date
          ORDER BY forecast_date ASC
          LIMIT 30"
    );

    $totaux = Database::selectOne(
        "SELECT COUNT(*)                       AS nb,
                COALESCE(SUM(forecast_qty), 0) AS qte,
                COALESCE(AVG(confidence), 0)   AS confiance,
                COUNT(DISTINCT product_id)     AS produits
           FROM demand_forecasts
          WHERE forecast_date >= CURDATE()"
    );

    return $render(__DIR__ . '/../app/views/forecasts/index.php', [
        'previsions'  => $lignes['data'],
        'meta'        => $lignes['meta'],
        'serie'       => $serie,
        'totaux'      => is_array($totaux) ? $totaux : [],
        'mape'        => AnalyticsService::forecastAccuracy(),
        'peutGenerer' => \App\Core\Rbac::can('ai.forecast_run'),
    ]);
}, 'ai.forecast_view');

// --- Simulation what-if --------------------------------------------------
// Le calcul se fait à la demande (POST /api/ai/simulate) : la page porte le
// formulaire de scénario et l'historique des simulations enregistrées.
$router->get('/ai/simulations', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes = $deballer($ctrlIA->simulations($request));

    return $render(__DIR__ . '/../app/views/ai/simulations.php', [
        'simulations'  => $lignes['data'],
        'meta'         => $lignes['meta'],
        'categories'   => Database::select('SELECT id, name FROM categories ORDER BY name ASC'),
        'peutExecuter' => \App\Core\Rbac::can('ai.simulation_run'),
    ]);
}, 'ai.simulation_run');

// --- Comparaison de scénarios enregistrés --------------------------------
// 2 à 4 simulations sélectionnées par cases à cocher. Le contrôleur valide la
// sélection (nombre, existence, statut) ; la vue affiche les indicateurs
// avant / après, l'écart, les produits les plus exposés et le conseil moteur.
$router->get('/ai/simulations/compare', static function (Request $request) use ($render, $ctrlIA): Response {
    $reponse = $ctrlIA->simulationComparison($request);

    if ($reponse->status !== 200) {
        $erreur = is_array($reponse->payload) ? ($reponse->payload['error'] ?? []) : [];

        return $render(__DIR__ . '/../app/views/ai/simulations-compare.php', [
            'simulations' => [],
            'ids'         => [],
            'message'     => is_array($erreur) ? (string) ($erreur['message'] ?? 'Comparaison impossible.') : 'Comparaison impossible.',
        ]);
    }

    $donnees = is_array($reponse->payload) ? ($reponse->payload['data'] ?? []) : [];

    return $render(__DIR__ . '/../app/views/ai/simulations-compare.php', [
        'simulations' => (array) ($donnees['simulations'] ?? []),
        'ids'         => (array) ($donnees['ids'] ?? []),
        'message'     => null,
    ]);
}, 'ai.simulation_run');

$router->get('/anomalies', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes  = $deballer($ctrlIA->anomalies($request));
    $filtres = array_filter([
        'status'       => $request->query('status'),
        'severity'     => $request->query('severity'),
        'anomaly_type' => $request->query('anomaly_type'),
    ], static fn ($v): bool => is_string($v) && $v !== '');

    return $render(__DIR__ . '/../app/views/anomalies/index.php', [
        'anomalies' => $lignes['data'],
        'meta'      => $lignes['meta'],
        'filtres'   => $filtres,
    ]);
}, 'ai.anomaly_view');

// Fiche d'anomalie : contexte produit, journal d'investigation et historique
// d'audit. Le changement de statut vit dans l'API (POST .../status) afin que
// la permission et les règles de transition soient vérifiées au même endroit
// pour l'interface et pour tout autre client.
$router->get('/anomalies/{id}', static function (Request $request) use ($render): Response {
    $id = (int) $request->param('id');

    $anomalie = Database::selectOne(
        'SELECT a.*, p.sku, p.name AS product_name, w.name AS warehouse_name, s.name AS supplier_name,
                u.username AS investigator_name
           FROM anomaly_detections a
           LEFT JOIN products p ON p.id = a.product_id
           LEFT JOIN warehouses w ON w.id = a.warehouse_id
           LEFT JOIN suppliers s ON s.id = a.supplier_id
           LEFT JOIN users u ON u.id = a.investigated_by
          WHERE a.id = :id',
        [':id' => $id]
    );

    $stock = [];
    $mouvements = [];
    $historique = [];
    $transitions = [];

    if ($anomalie !== null) {
        if (!empty($anomalie['product_id'])) {
            $stock = Database::select(
                "SELECT w.name AS warehouse_name,
                        SUM(a.qty_on_hand) AS qty_on_hand, SUM(a.qty_reserved) AS qty_reserved,
                        SUM(a.qty_blocked) AS qty_blocked, SUM(a.qty_available) AS qty_available,
                        SUM(a.qty_in_transit) AS qty_in_transit
                   FROM v_stock_availability a
                   JOIN warehouses w ON w.id = a.warehouse_id
                  WHERE a.product_id = :pid
                  GROUP BY w.id, w.name
                  ORDER BY w.name",
                [':pid' => (int) $anomalie['product_id']]
            );

            $mouvements = Database::select(
                'SELECT reference, movement_type, quantity, username, performed_at
                   FROM stock_movements
                  WHERE product_id = :pid
                  ORDER BY performed_at DESC, id DESC
                  LIMIT 8',
                [':pid' => (int) $anomalie['product_id']]
            );
        }

        $historique  = \App\Core\Audit::history('anomaly_detection', (string) $id);
        $transitions = \App\Services\Ai\IntelligenceEngine::anomalyTransitions()[$anomalie['status']] ?? [];
    }

    return $render(__DIR__ . '/../app/views/anomalies/view.php', [
        'anomalie'        => $anomalie,
        'stock'           => $stock,
        'mouvements'      => $mouvements,
        'historique'      => $historique,
        'transitions'     => $transitions,
        'peutInvestiguer' => Rbac::can('ai.anomaly_investigate'),
        'message'         => $anomalie === null ? 'Anomalie introuvable.' : null,
    ]);
}, 'ai.anomaly_view');

$router->get('/documents', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $lignes = $deballer($ctrlIA->documents($request));
    $ids = array_map(static fn (array $doc): int => (int) ($doc['id'] ?? 0), $lignes['data']);

    return $render(__DIR__ . '/../app/views/documents/index.php', [
        'documents' => $lignes['data'],
        'meta'      => $lignes['meta'],
        'fichiers'  => FileService::forDocuments($ids),
        'peutGerer' => Rbac::can('documents.update'),
    ]);
}, 'documents.view');

// --- Rapport IA Supply Chain ---------------------------------------------
$router->get('/reports/ai', static function (Request $request) use ($render): Response {
    $attente = \App\Core\AiGuard::attempt('report', Auth::id(), max(1, Config::int('AI_RATE_LIMIT_MAX', 20)), 60);
    if ($attente !== null) {
        return Response::error('AI_RATE_LIMITED', "Trop de générations de rapport en peu de temps. Réessayez dans {$attente} seconde(s).", 429);
    }
    \App\Core\AiGuard::cleanup();
    $report = AiReportService::generate();
    return $render(__DIR__ . '/../app/views/ai/report.php', [
        'report' => $report,
    ]);
}, 'analytics.view');

// --- Administration et paramètres ----------------------------------------

$router->get('/users', static function (Request $request) use ($render, $ctrlAdmin, $deballer): Response {
    $lignes = $deballer($ctrlAdmin->users($request));

    return $render(__DIR__ . '/../app/views/users/index.php', [
        'utilisateurs' => $lignes['data'],
        'meta'         => $lignes['meta'],
        'roles'        => Database::select('SELECT code, name FROM roles ORDER BY level DESC, name ASC'),
    ]);
}, 'users.view');

$router->get('/roles', static function (Request $request) use ($render, $ctrlAdmin): Response {
    $matrix = $ctrlAdmin->matrix($request);
    $data = is_array($matrix->payload) ? ($matrix->payload['data'] ?? []) : [];
    return $render(__DIR__ . '/../app/views/admin/roles.php', $data);
}, 'roles.view');
$router->get('/admin/roles', static fn (Request $r): Response => new Response(302, '', ['Location' => '/roles']), 'roles.view');

$router->get('/audit', static function (Request $request) use ($render, $ctrlAdmin, $deballer): Response {
    $res = $deballer($ctrlAdmin->audit($request));
    $stats = $deballer($ctrlAdmin->auditStatistics($request))['data'] ?? [];
    return $render(__DIR__ . '/../app/views/admin/audit.php', [
        'lignes' => $res['data'] ?? [],
        'meta'   => $res['meta'] ?? [],
        'stats'  => $stats,
    ]);
}, 'audit.view');
$router->get('/admin/audit', static fn (Request $r): Response => new Response(302, '', ['Location' => '/audit']), 'audit.view');

$router->get('/security', static function (Request $request) use ($render, $ctrlAdmin, $deballer): Response {
    $res = $deballer($ctrlAdmin->security($request))['data'] ?? [];
    return $render(__DIR__ . '/../app/views/admin/security.php', [
        'security' => $res,
    ]);
}, 'audit.view');
$router->get('/admin/security', static fn (Request $r): Response => new Response(302, '', ['Location' => '/security']), 'audit.view');

$router->get('/health', static function (Request $request) use ($render, $ctrlAdmin, $deballer): Response {
    $res = $deballer($ctrlAdmin->health($request))['data'] ?? [];
    return $render(__DIR__ . '/../app/views/admin/health.php', [
        'health' => $res,
    ]);
}, 'settings.view');
$router->get('/admin/health', static fn (Request $r): Response => new Response(302, '', ['Location' => '/health']), 'settings.view');

$router->get('/events', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $res = $deballer($ctrlIA->events($request));
    $stats = $deballer($ctrlIA->eventStatistics($request))['data'] ?? [];
    return $render(__DIR__ . '/../app/views/admin/events.php', [
        'events' => $res['data'] ?? [],
        'meta'   => $res['meta'] ?? [],
        'stats'  => $stats,
    ]);
}, 'events.view');
$router->get('/admin/events', static fn (Request $r): Response => new Response(302, '', ['Location' => '/events']), 'events.view');

$settingsPage = static function () use ($render): Response {
    $user = Auth::user() ?? [];
    $peutVoirSysteme = Rbac::can('settings.view');
    $peutModifierSysteme = Rbac::can('settings.update');
    $parametres = [];
    if ($peutVoirSysteme) {
        try {
            foreach (Database::select(
                'SELECT setting_key, setting_value, value_type, category, label, description
                   FROM settings WHERE is_editable = 1 ORDER BY category ASC, label ASC'
            ) as $row) {
                $parametres[] = [
                    'key'         => (string) $row['setting_key'],
                    'value'       => (string) ($row['setting_value'] ?? ''),
                    'type'        => (string) ($row['value_type'] ?? 'STRING'),
                    'category'    => (string) ($row['category'] ?? 'general'),
                    'label'       => (string) ($row['label'] ?? $row['setting_key']),
                    'description' => (string) ($row['description'] ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            $parametres = [];
        }
    }
    return $render(__DIR__ . '/../app/views/settings.php', [
        'user'                 => $user,
        'parametres'           => $parametres,
        'peutVoirSysteme'      => $peutVoirSysteme,
        'peutModifierSysteme'  => $peutModifierSysteme,
    ]);
};

$router->get('/settings', $settingsPage, 'dashboard.view');
$router->get('/settings/password', $settingsPage, 'dashboard.view');

$router->get('/calendar', static function (Request $request) use ($render, $ctrlIA, $deballer): Response {
    $stats = $deballer($ctrlIA->eventStatistics($request))['data'];

    $lignes = Database::select(
        'SELECT id, event_type, aggregate_type, aggregate_id, payload, severity, occurred_at
           FROM events ORDER BY occurred_at DESC LIMIT 300'
    );
    $events = [];
    foreach ($lignes as $ligne) {
        $payload = json_decode((string) ($ligne['payload'] ?? ''), true);
        $payload = is_array($payload) ? $payload : [];
        $titre = $payload['title'] ?? $payload['message'] ?? $payload['reference'] ?? null;
        $events[] = [
            'id'             => (int) $ligne['id'],
            'event_type'     => (string) $ligne['event_type'],
            'aggregate_type' => (string) ($ligne['aggregate_type'] ?? ''),
            'aggregate_id'   => $ligne['aggregate_id'],
            'title'          => is_string($titre) && $titre !== '' ? $titre : humanize((string) $ligne['event_type']),
            'severity'       => (string) ($payload['severity'] ?? $ligne['severity'] ?? 'INFO'),
            'occurred_at'    => (string) $ligne['occurred_at'],
        ];
    }

    return $render(__DIR__ . '/../app/views/calendar.php', [
        'state'  => 'data',
        'events' => $events,
        'stats'  => is_array($stats) ? $stats : [],
    ]);
}, 'events.view');

$router->publicRoute(
    'GET',
    '/reset-password',
    static fn (): Response => $render(__DIR__ . '/../app/views/reset-password.php'),
    'auth.reset_password_page'
);

// =====================================================================
//  CATALOGUE — API CRUD UNIFIÉE
//
//  Les familles de permissions sont déclarées plus haut (section des
//  référentiels secondaires) : elles servent aussi bien aux boutons des
//  écrans qu'aux routes ci-dessous.
// =====================================================================

foreach ($catalogue as $ressource => [$lire, $creer, $modifier, $supprimer]) {
    $router->get('/api/catalog/' . $ressource, [CatalogController::class, 'index'], $lire, 'catalog.' . $ressource . '.index');
    $router->get('/api/catalog/' . $ressource . '/{id}', [CatalogController::class, 'show'], $lire, 'catalog.' . $ressource . '.show');
    $router->post('/api/catalog/' . $ressource, [CatalogController::class, 'store'], $creer, 'catalog.' . $ressource . '.store');
    $router->put('/api/catalog/' . $ressource . '/{id}', [CatalogController::class, 'update'], $modifier, 'catalog.' . $ressource . '.update');
    $router->delete('/api/catalog/' . $ressource . '/{id}', [CatalogController::class, 'destroy'], $supprimer, 'catalog.' . $ressource . '.destroy');
}

// =====================================================================
//  DASHBOARD, ANALYTIQUE ET INTELLIGENCE
// =====================================================================

$router->get('/api/dashboard', [IntelligenceController::class, 'dashboard'], 'dashboard.view', 'dashboard.api');

// --- Analytique -----------------------------------------------------
$router->get('/api/analytics/kpis', [IntelligenceController::class, 'kpis'], 'analytics.view', 'analytics.kpis');
$router->get('/api/analytics/trends', [IntelligenceController::class, 'trends'], 'analytics.view', 'analytics.trends');
$router->get('/api/analytics/stock', [IntelligenceController::class, 'stockAnalytics'], 'analytics.view', 'analytics.stock');
$router->get('/api/analytics/warehouses', [IntelligenceController::class, 'warehouseAnalytics'], 'analytics.view', 'analytics.warehouses');
$router->get('/api/analytics/risks', [IntelligenceController::class, 'riskAnalytics'], 'analytics.view', 'analytics.risks');
$router->get('/api/analytics/products/top', [IntelligenceController::class, 'topProducts'], 'analytics.view', 'analytics.top');
$router->get('/api/analytics/returns', [IntelligenceController::class, 'returnAnalytics'], 'analytics.view', 'analytics.returns');
$router->post('/api/analytics/abc-xyz', [IntelligenceController::class, 'recomputeAbcXyz'], 'analytics.run', 'analytics.abc_xyz');
$router->post('/api/analytics/snapshot', [IntelligenceController::class, 'snapshot'], 'analytics.run', 'analytics.snapshot');
$router->get('/api/analytics/snapshots', [IntelligenceController::class, 'snapshotHistory'], 'analytics.view', 'analytics.snapshots');

// --- Intelligence artificielle --------------------------------------
$router->get('/api/ai/status', [IntelligenceController::class, 'aiStatus'], 'ai.forecast_view', 'ai.status');
$router->get('/api/ai/forecasts', [IntelligenceController::class, 'forecasts'], 'ai.forecast_view', 'ai.forecasts');
$router->get('/api/ai/forecasts/{productId}', [IntelligenceController::class, 'forecastProduct'], 'ai.forecast_view', 'ai.forecast');
$router->post('/api/ai/forecasts/generate', [IntelligenceController::class, 'generateForecasts'], 'ai.forecast_run', 'ai.forecasts.generate');
$router->get('/api/ai/anomalies', [IntelligenceController::class, 'anomalies'], 'ai.anomaly_view', 'ai.anomalies');
$router->get('/api/ai/anomalies/{id}', [IntelligenceController::class, 'anomaly'], 'ai.anomaly_view', 'ai.anomalies.show');
$router->post('/api/ai/anomalies/detect', [IntelligenceController::class, 'detectAnomalies'], 'ai.anomaly_investigate', 'ai.anomalies.detect');
$router->post('/api/ai/anomalies/{id}/status', [IntelligenceController::class, 'updateAnomalyStatus'], 'ai.anomaly_investigate', 'ai.anomalies.status');
$router->get('/api/ai/recommendations', [IntelligenceController::class, 'recommendations'], 'ai.recommendation_view', 'ai.recommendations');
$router->post('/api/ai/recommendations/generate', [IntelligenceController::class, 'generateRecommendations'], 'ai.recommendation_manage', 'ai.recommendations.generate');
$router->post('/api/ai/recommendations/{id}/decision', [IntelligenceController::class, 'createDecision'], 'ai.recommendation_manage', 'ai.recommendations.decision');
$router->get('/api/ai/decisions', [IntelligenceController::class, 'decisions'], 'ai.decision_view', 'ai.decisions');
$router->post('/api/ai/decisions/{id}/decide', [IntelligenceController::class, 'decide'], 'ai.decision_approve', 'ai.decisions.decide');
$router->post('/api/ai/simulate', [IntelligenceController::class, 'simulate'], 'ai.simulation_run', 'ai.simulate');
$router->get('/api/ai/simulations', [IntelligenceController::class, 'simulations'], 'ai.simulation_run', 'ai.simulations');
$router->post('/api/ai/copilot/ask', [IntelligenceController::class, 'copilotAsk'], 'ai.copilot', 'ai.copilot.ask');
$router->get('/api/ai/copilot/conversations', [IntelligenceController::class, 'copilotConversations'], 'ai.copilot', 'ai.copilot.conversations');
$router->get('/api/ai/copilot/conversations/{uuid}', [IntelligenceController::class, 'copilotMessages'], 'ai.copilot', 'ai.copilot.messages');
$router->post('/api/ai/copilot/messages/{id}/rate', [IntelligenceController::class, 'rateMessage'], 'ai.copilot', 'ai.copilot.rate');

// --- IA connectée aux données : explications, briefing, suggestions --------
// Chaque route vérifie sa permission ; les outils de données appliquent en plus
// le périmètre du rôle (un magasinier n'obtient pas les données de direction).
$router->get('/api/ai/charts', [IntelligenceController::class, 'charts'], 'ai.copilot', 'ai.charts');
$router->post('/api/ai/explain', [IntelligenceController::class, 'explainChart'], 'ai.copilot', 'ai.explain');
$router->post('/api/ai/briefing', [IntelligenceController::class, 'briefing'], 'ai.copilot', 'ai.briefing');
$router->get('/api/ai/briefing/export', [IntelligenceController::class, 'briefingExport'], 'ai.copilot', 'ai.briefing.export');
$router->get('/api/ai/suggestions', [IntelligenceController::class, 'suggestions'], 'ai.copilot', 'ai.suggestions');
$router->get('/api/ai/products/{id}/advice', [IntelligenceController::class, 'productAdvice'], 'products.view', 'ai.product.advice');

// --- Documents ------------------------------------------------------
$router->get('/api/documents', [IntelligenceController::class, 'documents'], 'documents.view', 'documents.index');
$router->post('/api/documents/search', [IntelligenceController::class, 'searchDocuments'], 'documents.view', 'documents.search');
$router->post('/api/documents', [IntelligenceController::class, 'createDocument'], 'documents.create', 'documents.store');
$router->get('/api/documents/{id}', [IntelligenceController::class, 'documentDetail'], 'documents.view', 'documents.show');
$router->put('/api/documents/{id}', [IntelligenceController::class, 'updateDocument'], 'documents.update', 'documents.update');
$router->delete('/api/documents/{id}', [IntelligenceController::class, 'deleteDocument'], 'documents.delete', 'documents.destroy');

// --- Fichiers joints à la documentation ---------------------------
$router->get('/api/documents/{id}/files', [\App\Modules\FileController::class, 'listForDocument'], 'documents.view', 'documents.files.index');
$router->post('/api/documents/{id}/files', [\App\Modules\FileController::class, 'upload'], 'documents.update', 'documents.files.store');
$router->get('/api/files/{uuid}/download', [\App\Modules\FileController::class, 'download'], 'documents.view', 'files.download');
$router->delete('/api/files/{uuid}', [\App\Modules\FileController::class, 'destroy'], 'documents.update', 'files.destroy');

// --- Alertes --------------------------------------------------------
$router->get('/api/alerts', [IntelligenceController::class, 'alerts'], 'alerts.view', 'alerts.index');
$router->get('/api/alerts/statistics', [IntelligenceController::class, 'alertStatistics'], 'alerts.view', 'alerts.statistics');
$router->post('/api/alerts/scan', [IntelligenceController::class, 'scanAlerts'], 'alerts.scan', 'alerts.scan');
// L'action est le dernier segment du chemin ; chaque action possède sa
// propre route pour que sa permission RBAC soit vérifiée indépendamment.
$router->post('/api/alerts/{id}/acknowledge', [IntelligenceController::class, 'alertAction'], 'alerts.acknowledge', 'alerts.acknowledge');
$router->post('/api/alerts/{id}/resolve', [IntelligenceController::class, 'alertAction'], 'alerts.resolve', 'alerts.resolve');
$router->post('/api/alerts/{id}/dismiss', [IntelligenceController::class, 'alertAction'], 'alerts.dismiss', 'alerts.dismiss');

// --- Flux d'événements (observabilité) ------------------------------
$router->get('/api/events', [IntelligenceController::class, 'events'], 'events.view', 'events.index');
$router->get('/api/events/statistics', [IntelligenceController::class, 'eventStatistics'], 'events.view', 'events.statistics');

// =====================================================================
//  STOCK ET WMS
// =====================================================================

$router->get('/api/stock/summary', [InventoryController::class, 'summary'], 'stock.view', 'stock.summary');
$router->get('/api/stock/items', [InventoryController::class, 'items'], 'stock.view', 'stock.items');
$router->get('/api/stock/availability/{productId}', [InventoryController::class, 'availability'], 'stock.view', 'stock.availability');
$router->get('/api/stock/movements', [InventoryController::class, 'movements'], 'movements.view', 'movements.index');
$router->get('/api/stock/movements/{id}', [InventoryController::class, 'movementDetail'], 'movements.view', 'movements.show');
$router->get('/api/stock/expiring', [InventoryController::class, 'expiring'], 'stock.view', 'stock.expiring');
$router->get('/api/stock/valuation', [InventoryController::class, 'valuation'], 'stock.view', 'stock.valuation');
$router->post('/api/stock/movements', [InventoryController::class, 'createMovement'], 'stock.adjust', 'movements.store');
$router->post('/api/stock/adjust', [InventoryController::class, 'adjust'], 'stock.adjust', 'stock.adjust');
$router->post('/api/stock/transfer', [InventoryController::class, 'transfer'], 'stock.transfer', 'stock.transfer');
$router->post('/api/stock/putaway', [InventoryController::class, 'putaway'], 'wms.putaway', 'stock.putaway');
$router->post('/api/stock/reserve', [InventoryController::class, 'reserve'], 'stock.reserve', 'stock.reserve');
$router->post('/api/stock/release', [InventoryController::class, 'release'], 'stock.release', 'stock.release');
$router->post('/api/stock/block', [InventoryController::class, 'block'], 'stock.block', 'stock.block');
$router->post('/api/stock/unblock', [InventoryController::class, 'unblock'], 'stock.unblock', 'stock.unblock');

// --- Inventaires ----------------------------------------------------
$router->get('/api/inventories', [InventoryController::class, 'inventories'], 'inventory.view', 'inventories.index');
$router->post('/api/inventories', [InventoryController::class, 'createInventory'], 'inventory.create', 'inventories.store');
$router->get('/api/inventories/{id}', [InventoryController::class, 'inventoryDetail'], 'inventory.view', 'inventories.show');
$router->post('/api/inventories/{id}/count', [InventoryController::class, 'countLine'], 'inventory.count', 'inventories.count');
$router->post('/api/inventories/{id}/validate', [InventoryController::class, 'validateInventory'], 'inventory.validate', 'inventories.validate');

// --- WMS (entrepôt) -------------------------------------------------
$router->get('/api/wms/dashboard', [InventoryController::class, 'wmsDashboard'], 'wms.view', 'wms.dashboard');
$router->get('/api/wms/tasks', [InventoryController::class, 'tasks'], 'wms.view', 'wms.tasks');
$router->get('/api/wms/tasks/{id}', [InventoryController::class, 'taskDetail'], 'wms.view', 'wms.task');
$router->post('/api/wms/tasks', [InventoryController::class, 'createTask'], 'wms.assign', 'wms.tasks.store');
// L'action logistique est le dernier segment ; assignation réservée aux
// encadreants, exécution (démarrage / fin) aux opérateurs.
$router->post('/api/wms/tasks/{id}/assign', [InventoryController::class, 'taskAction'], 'wms.assign', 'wms.tasks.assign');
$router->post('/api/wms/tasks/{id}/start', [InventoryController::class, 'taskAction'], 'wms.pick', 'wms.tasks.start');
$router->post('/api/wms/tasks/{id}/complete', [InventoryController::class, 'taskAction'], 'wms.pick', 'wms.tasks.complete');
$router->post('/api/wms/lines/{lineId}/complete', [InventoryController::class, 'completeLine'], 'wms.pick', 'wms.lines.complete');
$router->get('/api/wms/replenishment', [InventoryController::class, 'replenishment'], 'wms.replenish', 'wms.replenishment');
$router->post('/api/wms/replenishment/tasks', [InventoryController::class, 'createReplenishmentTasks'], 'wms.replenish', 'wms.replenishment.store');
$router->get('/api/wms/crossdock', [InventoryController::class, 'crossdock'], 'wms.crossdock', 'wms.crossdock');
$router->post('/api/wms/allocate', [InventoryController::class, 'allocate'], 'wms.view', 'wms.allocate');
$router->get('/api/wms/throughput', [InventoryController::class, 'throughput'], 'wms.view', 'wms.throughput');

// =====================================================================
//  FLUX DE MARCHANDISE — APPROVISIONNEMENT
// =====================================================================

$router->get('/api/purchasing/dashboard', [FlowController::class, 'purchasingDashboard'], 'purchases.view', 'purchasing.dashboard');
$router->get('/api/purchasing/requests', [FlowController::class, 'purchaseRequests'], 'purchases.view', 'purchasing.requests');
$router->post('/api/purchasing/requests', [FlowController::class, 'createPurchaseRequest'], 'purchases.create', 'purchasing.requests.store');
$router->get('/api/purchasing/requests/{id}', [FlowController::class, 'purchaseRequestDetail'], 'purchases.view', 'purchasing.request');
$router->post('/api/purchasing/requests/{id}/decide', [FlowController::class, 'decidePurchaseRequest'], 'purchases.approve', 'purchasing.request.decide');
$router->get('/api/purchasing/orders', [FlowController::class, 'purchaseOrders'], 'purchases.view', 'purchasing.orders');
$router->post('/api/purchasing/orders', [FlowController::class, 'createPurchaseOrder'], 'purchases.create', 'purchasing.orders.store');
$router->get('/api/purchasing/orders/{id}', [FlowController::class, 'purchaseOrderDetail'], 'purchases.view', 'purchasing.order');
$router->post('/api/purchasing/orders/{id}/status', [FlowController::class, 'changePurchaseOrderStatus'], 'purchases.update', 'purchasing.order.status');
$router->post('/api/purchasing/orders/{id}/receive', [FlowController::class, 'receivePurchaseOrder'], 'purchases.receive', 'purchasing.order.receive');
$router->get('/api/purchasing/receipts', [FlowController::class, 'receipts'], 'purchases.view', 'purchasing.receipts');
$router->get('/api/purchasing/receipts/{id}', [FlowController::class, 'receiptDetail'], 'purchases.view', 'purchasing.receipt');
$router->get('/api/purchasing/suppliers/{id}/score', [FlowController::class, 'supplierScore'], 'purchases.view', 'purchasing.supplier.score');
$router->post('/api/purchasing/suppliers/{id}/score', [FlowController::class, 'computeSupplierScore'], 'suppliers.score', 'purchasing.supplier.score.compute');
$router->get('/api/purchasing/scorecards', [FlowController::class, 'scorecards'], 'purchases.view', 'purchasing.scorecards');

// =====================================================================
//  FLUX DE MARCHANDISE — VENTES ET LOGISTIQUE DE SORTIE
// =====================================================================

$router->get('/api/sales/dashboard', [FlowController::class, 'salesDashboard'], 'sales.view', 'sales.dashboard');
$router->get('/api/sales/orders', [FlowController::class, 'salesOrders'], 'sales.view', 'sales.orders');
$router->post('/api/sales/orders', [FlowController::class, 'createSalesOrder'], 'sales.create', 'sales.orders.store');
$router->get('/api/sales/orders/{id}', [FlowController::class, 'salesOrderDetail'], 'sales.view', 'sales.order');
$router->post('/api/sales/orders/{id}/reserve', [FlowController::class, 'reserveSalesOrder'], 'sales.reserve', 'sales.order.reserve');
$router->post('/api/sales/orders/{id}/ship', [FlowController::class, 'shipSalesOrder'], 'sales.ship', 'sales.order.ship');
$router->post('/api/sales/orders/{id}/cancel', [FlowController::class, 'cancelSalesOrder'], 'sales.cancel', 'sales.order.cancel');
$router->get('/api/sales/deliveries', [FlowController::class, 'deliveries'], 'sales.view', 'sales.deliveries');
$router->post('/api/sales/deliveries/{id}/confirm', [FlowController::class, 'confirmDelivery'], 'sales.deliver', 'sales.delivery.confirm');
$router->get('/api/sales/backorders', [FlowController::class, 'backorders'], 'sales.view', 'sales.backorders');
$router->get('/api/sales/returns', [FlowController::class, 'returns'], 'returns.view', 'sales.returns');
$router->post('/api/sales/returns', [FlowController::class, 'createReturn'], 'returns.create', 'sales.returns.store');
$router->get('/api/sales/returns/{id}', [FlowController::class, 'returnDetail'], 'returns.view', 'sales.return');
$router->post('/api/sales/returns/{id}/receive', [FlowController::class, 'receiveReturn'], 'returns.inspect', 'sales.return.receive');
$router->post('/api/sales/returns/{id}/process', [FlowController::class, 'processReturn'], 'returns.process', 'sales.return.process');

// =====================================================================
//  ADMINISTRATION
// =====================================================================

$router->get('/api/admin/users', [AdminController::class, 'users'], 'users.view', 'admin.users');
$router->get('/api/admin/users/{id}', [AdminController::class, 'userDetail'], 'users.view', 'admin.user');
$router->post('/api/admin/users', [AdminController::class, 'createUser'], 'users.create', 'admin.users.store');
$router->put('/api/admin/users/{id}', [AdminController::class, 'updateUser'], 'users.update', 'admin.users.update');
$router->post('/api/admin/users/{id}/reset-password', [AdminController::class, 'resetPassword'], 'users.reset_password', 'admin.users.reset_password');
$router->post('/api/admin/users/{id}/toggle', [AdminController::class, 'toggleUser'], 'users.update', 'admin.users.toggle');
$router->delete('/api/admin/users/{id}/sessions', [AdminController::class, 'revokeUserSessions'], 'users.update', 'admin.users.sessions');
$router->delete('/api/admin/users/{id}', [AdminController::class, 'deleteUser'], 'users.delete', 'admin.users.delete');

$router->get('/api/admin/roles', [AdminController::class, 'roles'], 'roles.view', 'admin.roles');
$router->get('/api/admin/roles/matrix', [AdminController::class, 'matrix'], 'roles.view', 'admin.roles.matrix');
$router->get('/api/admin/roles/{id}', [AdminController::class, 'roleDetail'], 'roles.view', 'admin.role');
$router->get('/api/admin/permissions', [AdminController::class, 'permissions'], 'roles.view', 'admin.permissions');
$router->put('/api/admin/roles/{id}/permissions', [AdminController::class, 'syncRolePermissions'], 'users.manage_roles', 'admin.role.permissions');

$router->get('/api/admin/settings', [AdminController::class, 'settings'], 'settings.view', 'admin.settings');
$router->put('/api/admin/settings', [AdminController::class, 'updateSettings'], 'settings.update', 'admin.settings.update');

$router->get('/api/admin/audit', [AdminController::class, 'audit'], 'audit.view', 'admin.audit');
$router->get('/api/admin/audit/statistics', [AdminController::class, 'auditStatistics'], 'audit.view', 'admin.audit.statistics');
$router->get('/api/admin/audit/history/{entityType}/{entityId}', [AdminController::class, 'auditHistory'], 'audit.view', 'admin.audit.history');
$router->get('/api/admin/security', [AdminController::class, 'security'], 'audit.view', 'admin.security');
$router->get('/api/admin/health', [AdminController::class, 'health'], 'settings.view', 'admin.health');

// =====================================================================
//  EXPORTS ET IMPORT (CSV & EXCEL)
// =====================================================================

$router->get('/api/export/{resource}', static function (Request $request): Response {
    $resource = (string) $request->param('resource');
    $format = (string) $request->query('format', 'csv');
    return ExportService::export($resource, $format);
}, null, 'export.resource');

$router->post('/api/products/import/preview', static function (Request $request): Response {
    $content = (string) ($request->input('csv_content') ?? '');
    if ($content === '' && isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $content = (string) file_get_contents($_FILES['file']['tmp_name']);
    }
    if ($content === '') {
        return Response::validation(['file' => ['Veuillez fournir un fichier CSV ou le contenu textuel.']]);
    }
    $preview = ProductImportService::preview($content);
    return Response::success($preview);
}, 'products.create', 'products.import.preview');

$router->post('/api/catalog/products/import/preview', static function (Request $request): Response {
    $content = (string) ($request->input('csv_content') ?? '');
    if ($content === '' && isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $content = (string) file_get_contents($_FILES['file']['tmp_name']);
    }
    if ($content === '') {
        return Response::validation(['file' => ['Veuillez fournir un fichier CSV ou le contenu textuel.']]);
    }
    $preview = ProductImportService::preview($content);
    return Response::success($preview);
}, 'products.create', 'catalog.products.import.preview');

$router->post('/api/products/import/confirm', static function (Request $request): Response {
    $token = (string) ($request->input('token') ?? '');
    $result = ProductImportService::confirm($token);
    if (!empty($result['success'])) {
        return Response::success($result, $result['message'] ?? 'Importation réussie.');
    }
    return Response::error('IMPORT_FAILED', $result['message'] ?? 'Échec de l\'importation.', 422);
}, 'products.create', 'products.import.confirm');

$router->post('/api/catalog/products/import/confirm', static function (Request $request): Response {
    $token = (string) ($request->input('token') ?? '');
    $result = ProductImportService::confirm($token);
    if (!empty($result['success'])) {
        return Response::success($result, $result['message'] ?? 'Importation réussie.');
    }
    return Response::error('IMPORT_FAILED', $result['message'] ?? 'Échec de l\'importation.', 422);
}, 'products.create', 'catalog.products.import.confirm');

// =====================================================================
//  RAPPORT STRATÉGIQUE IA
// =====================================================================

$genererRapportIa = static function (): Response {
    $attente = \App\Core\AiGuard::attempt('report', Auth::id(), max(1, Config::int('AI_RATE_LIMIT_MAX', 20)), 60);
    if ($attente !== null) {
        return Response::error('AI_RATE_LIMITED', "Trop de générations de rapport en peu de temps. Réessayez dans {$attente} seconde(s).", 429);
    }
    \App\Core\AiGuard::cleanup();
    return Response::success(AiReportService::generate());
};
$router->get('/api/ai/report', $genererRapportIa, 'analytics.view', 'ai.report.get');
$router->post('/api/ai/report', $genererRapportIa, 'analytics.view', 'ai.report.post');
