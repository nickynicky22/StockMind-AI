<?php
declare(strict_types=1);

/**
 * StockMind AI — Test de bout en bout par l'API HTTP.
 *
 * Contrairement à cli/test-services.php (qui appelle les services en direct),
 * cette suite interroge l'application réelle : même routeur, mêmes gardes
 * d'authentification, mêmes contrôleurs, mêmes réponses JSON que celles
 * consommées par le frontend. C'est le seul niveau capable de valider les
 * permissions RBAC, le cloisonnement des rôles et les codes HTTP.
 *
 * L'authentification de l'API repose sur un cookie de session HttpOnly :
 * chaque rôle dispose donc de son propre pot de cookies, comme le ferait un
 * navigateur distinct. Le jeton CSRF ne concerne que les requêtes non-API.
 *
 * Usage :
 *   1. Démarrer l'API : php -S 127.0.0.1:8080 -t public public/index.php
 *   2. Lancer les tests : php cli/e2e.php [http://127.0.0.1:8080]
 *
 * Sortie : code 0 si tout passe, 1 sinon (utilisable en CI).
 *
 * Les écritures créent de véritables enregistrements de démonstration
 * (commandes, réceptions, mouvements) : c'est voulu, un parcours de bout en
 * bout doit franchir toutes les étapes réelles de la chaîne.
 */

const DEFAULT_BASE_URL = 'http://127.0.0.1:8080';
const DEMO_PASSWORD    = 'Stockmind2026!';

$baseUrl = rtrim($argv[1] ?? DEFAULT_BASE_URL, '/');

// =====================================================================
//  PETIT MOTEUR DE TEST
// =====================================================================

final class Suite
{
    private int $passed = 0;
    /** @var list<array{string,string}> */
    private array $failures = [];
    private string $section = '';
    private string $cookieDir;

    public function __construct(private readonly string $baseUrl)
    {
        $this->cookieDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-e2e-' . getmypid();
        if (!is_dir($this->cookieDir)) {
            mkdir($this->cookieDir, 0777, true);
        }
    }

    public function __destruct()
    {
        foreach (glob($this->cookieDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->cookieDir);
    }

    public function section(string $title): void
    {
        $this->section = $title;
        echo "\n\033[1m── {$title} " . str_repeat('─', max(2, 64 - mb_strlen($title))) . "\033[0m\n";
    }

    public function pass(string $label, string $note = ''): void
    {
        $this->passed++;
        printf("  \033[32m[OK]\033[0m %-58s %s\n", $label, $note === '' ? '' : $note);
    }

    public function fail(string $label, string $reason): void
    {
        $this->failures[] = [$this->section, $label . ' : ' . $reason];
        printf("  \033[31m[ÉCHEC]\033[0m %s\n         ↳ %s\n", $label, $reason);
    }

    public function check(string $label, bool $ok, string $note = '', string $reason = ''): void
    {
        $ok ? $this->pass($label, $note) : $this->fail($label, $reason === '' ? $note : $reason);
    }

    // -----------------------------------------------------------------
    //  HTTP
    // -----------------------------------------------------------------

    /**
     * @param  string|null $session  Rôle dont le pot de cookies porte la session
     * @return array{status:int,body:array<string,mixed>,raw:string}
     */
    public function request(
        string $method,
        string $path,
        mixed $payload = null,
        ?string $session = null,
        ?string $rawCookie = null
    ): array {
        $ch = curl_init($this->baseUrl . $path);
        // X-Requested-With : en-tête exigé par le routeur pour toute mutation
        // d'API (défense CSRF), exactement comme le client JavaScript.
        $headers = ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
        ];

        if ($session !== null) {
            $jar = $this->cookieDir . DIRECTORY_SEPARATOR . $session . '.txt';
            $options[CURLOPT_COOKIEJAR]  = $jar;
            $options[CURLOPT_COOKIEFILE] = $jar;
        }

        if ($rawCookie !== null) {
            $headers[] = 'Cookie: ' . $rawCookie;
            $options[CURLOPT_HTTPHEADER] = $headers;
        }

        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_HTTPHEADER] = $headers;
        }

        curl_setopt_array($ch, $options);

        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);
        curl_close($ch);

        if ($raw === '' && $error !== '') {
            throw new RuntimeException("Requête {$method} {$path} impossible : {$error}");
        }

        $body = json_decode($raw, true);

        return [
            'status' => $status,
            'body'   => is_array($body) ? $body : [],
            'raw'    => $raw,
        ];
    }

    /**
     * Requête de page HTML : statut, type MIME, en-tête Location et corps brut.
     *
     * Les pages ne sérialisent pas de JSON : seul le corps brut permet de
     * vérifier qu'aucune charge utile d'API n'a été appendue à la fin du HTML.
     *
     * @return array{status:int,contentType:string,location:?string,raw:string}
     */
    public function page(string $path, ?string $session = null): array
    {
        $ch = curl_init($this->baseUrl . $path);

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER          => true,
            CURLOPT_TIMEOUT         => 30,
        ];

        if ($session !== null) {
            $jar = $this->cookieDir . DIRECTORY_SEPARATOR . $session . '.txt';
            $options[CURLOPT_COOKIEJAR]  = $jar;
            $options[CURLOPT_COOKIEFILE] = $jar;
        }

        curl_setopt_array($ch, $options);

        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === '' && $error !== '') {
            throw new RuntimeException("Requête GET {$path} impossible : {$error}");
        }

        $headerBlob = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        $location = null;
        if (preg_match('/^Location:\s*(.+)\r?$/mi', $headerBlob, $matches)) {
            $location = trim($matches[1]);
        }

        return [
            'status'      => $status,
            'contentType' => $contentType,
            'location'    => $location,
            'raw'         => (string) $body,
        ];
    }

    /** Extrait un message d'erreur lisible d'une réponse. */
    public static function errorOf(array $response): string
    {
        $error = $response['body']['error'] ?? null;
        if (is_array($error)) {
            $message = (string) ($error['message'] ?? '');
            $details = $error['details'] ?? null;
            if (is_array($details) && $details !== []) {
                $parts = [];
                foreach ($details as $field => $messages) {
                    $parts[] = $field . ' : ' . (is_array($messages) ? implode(', ', $messages) : (string) $messages);
                }
                $message .= ' (' . implode(' ; ', array_slice($parts, 0, 4)) . ')';
            }
            return $message;
        }
        if (is_string($response['body']['message'] ?? null)) {
            return (string) $response['body']['message'];
        }
        $raw = trim(preg_replace('/\s+/', ' ', $response['raw']) ?? '');
        return 'HTTP ' . $response['status'] . ($raw === '' ? '' : ' — ' . mb_substr(strip_tags($raw), 0, 160));
    }

    public function summary(): int
    {
        echo "\n" . str_repeat('═', 78) . "\n";
        if ($this->failures === []) {
            printf("  \033[32m✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (%d)\033[0m\n", $this->passed);
            echo "  La plateforme répond correctement à travers l'API HTTP.\n\n";
            return 0;
        }

        printf("  \033[31m✘ %d ÉCHEC(S) SUR %d TEST(S)\033[0m\n\n", count($this->failures), $this->passed + count($this->failures));
        foreach ($this->failures as [$section, $message]) {
            echo "  • [{$section}] {$message}\n";
        }
        echo "\n";
        return 1;
    }
}

$suite = new Suite($baseUrl);

echo "\n" . str_repeat('═', 78) . "\n";
echo "  STOCKMIND AI — TEST DE BOUT EN BOUT PAR L'API HTTP\n";
echo "  Cible : {$baseUrl}\n";
echo str_repeat('═', 78) . "\n";

// =====================================================================
//  1. SANTÉ ET AUTHENTIFICATION
// =====================================================================

$suite->section('Santé & authentification');

try {
    $health = $suite->request('GET', '/api/health');
    $suite->check(
        'Service disponible',
        $health['status'] === 200 && ($health['body']['data']['status'] ?? '') === 'ok',
        'v' . ($health['body']['data']['version'] ?? '?'),
        Suite::errorOf($health)
    );
} catch (Throwable $e) {
    echo "\n  \033[31mLe serveur ne répond pas : {$e->getMessage()}\033[0m\n";
    echo "  Démarrez-le : php -S 127.0.0.1:8080 -t public public/index.php\n\n";
    exit(1);
}

$roles = [
    'ADMIN'              => 'admin',
    'DIRECTION'          => 'direction',
    'STOCK_MANAGER'      => 'stock',
    'WAREHOUSE_OPERATOR' => 'magasinier',
    'PURCHASING'         => 'achats',
    'SALES'              => 'commercial',
    'ANALYST'            => 'analyste',
];

$permissionCounts = [];
$loginFailures = 0;

foreach ($roles as $role => $username) {
    $response = $suite->request('POST', '/api/auth/login', [
        'username' => $username,
        'password' => DEMO_PASSWORD,
    ], $role);

    $user = $response['body']['data']['user'] ?? [];
    $permissions = (array) ($response['body']['data']['permissions'] ?? []);

    if ($response['status'] !== 200 || $permissions === []) {
        $loginFailures++;
        $suite->fail("Connexion {$role}", Suite::errorOf($response));
        continue;
    }

    $permissionCounts[$role] = count($permissions);
    $suite->pass("Connexion {$role}", count($permissions) . ' permission(s)');
}

if ($loginFailures > 0) {
    echo "\n  Les connexions ont échoué : impossible de poursuivre les tests de bout en bout.\n\n";
    exit($suite->summary());
}

// Refus attendus
$badLogin = $suite->request('POST', '/api/auth/login', ['username' => 'admin', 'password' => 'mauvais']);
$suite->check('Mot de passe erroné refusé', $badLogin['status'] === 401, 'HTTP 401');

$anonymous = $suite->request('GET', '/api/stock/items');
$suite->check('Accès anonyme refusé', $anonymous['status'] === 401, 'HTTP 401');

$forgedSession = $suite->request(
    'GET',
    '/api/auth/me',
    null,
    null,
    'stockmind_session=session-inexistante-0000000000000000'
);
$suite->check('Cookie de session falsifié refusé', $forgedSession['status'] === 401, 'HTTP ' . $forgedSession['status']);

// Cloisonnement des rôles
$suite->check(
    'Le magasinier a moins de droits que l\'administrateur',
    $permissionCounts['WAREHOUSE_OPERATOR'] < $permissionCounts['ADMIN'],
    $permissionCounts['WAREHOUSE_OPERATOR'] . ' < ' . $permissionCounts['ADMIN']
);

$magasinier = $suite->request('GET', '/api/admin/users', null, 'WAREHOUSE_OPERATOR');
$suite->check('Magasinier privé de la gestion des comptes', $magasinier['status'] === 403, 'HTTP ' . $magasinier['status']);

$commercialPurchasing = $suite->request('GET', '/api/purchasing/orders', null, 'SALES');
$suite->check('Commercial privé des achats', $commercialPurchasing['status'] === 403, 'HTTP ' . $commercialPurchasing['status']);

$analysteWrite = $suite->request('POST', '/api/stock/adjust', [
    'product_id' => 1, 'quantity' => 5, 'reason' => 'test',
], 'ANALYST');
$suite->check('Analyste en lecture seule sur les ajustements', $analysteWrite['status'] === 403, 'HTTP ' . $analysteWrite['status']);

// =====================================================================
//  2. BALAYAGE DES LECTURES
// =====================================================================

$suite->section('Balayage des points de lecture (rôle ADMIN)');

// Certains points de lecture sont paramétrés par l'entrepôt : on résout
// l'entrepôt de démonstration une fois pour toutes.
$warehouseProbe = $suite->request('GET', '/api/catalog/warehouses?per_page=1', null, 'ADMIN');
$warehouseId = (int) ($warehouseProbe['body']['data'][0]['id'] ?? 0);

/** @var list<array{string,string}> [libellé, chemin] */
$reads = [
    ['Tableau de bord',                      '/api/dashboard'],
    ['Indicateurs clés',                     '/api/analytics/kpis'],
    ['Tendances',                            '/api/analytics/trends'],
    ['Analyse du stock',                     '/api/analytics/stock'],
    ['Analyse des entrepôts',                '/api/analytics/warehouses'],
    ['Analyse des risques',                  '/api/analytics/risks'],
    ['Produits les plus vendus',             '/api/analytics/products/top'],
    ['Analyse des retours',                  '/api/analytics/returns'],
    ['Instantanés analytiques',              '/api/analytics/snapshots'],
    ['Alertes',                              '/api/alerts'],
    ['Statistiques des alertes',             '/api/alerts/statistics'],
    ['État du moteur d\'IA',                 '/api/ai/status'],
    ['Prévisions',                           '/api/ai/forecasts'],
    ['Anomalies détectées',                  '/api/ai/anomalies'],
    ['Recommandations',                      '/api/ai/recommendations'],
    ['Décisions',                            '/api/ai/decisions'],
    ['Simulations',                          '/api/ai/simulations'],
    ['Conversations du copilote',            '/api/ai/copilot/conversations'],
    ['Base documentaire',                    '/api/documents'],
    ['Journal des événements',               '/api/events'],
    ['Statistiques des événements',          '/api/events/statistics'],
    ['Synthèse intelligente',                '/api/stock/summary'],

    ['Stock consolidé',                      '/api/stock/items'],
    ['Valorisation du stock',                '/api/stock/valuation'],
    ['Produits proches de l\'expiration',    '/api/stock/expiring'],
    ['Mouvements de stock',                  '/api/stock/movements'],

    ['Sessions d\'inventaire',               '/api/inventories'],
    ['Tableau de bord entrepôt',             '/api/wms/dashboard'],
    ['Débit des entrepôts',                  '/api/wms/throughput'],
    ['Tâches d\'entrepôt',                   '/api/wms/tasks'],
    ['Réapprovisionnement',                  '/api/wms/replenishment?warehouse_id=' . $warehouseId],
    ['Cross-docking',                        '/api/wms/crossdock?warehouse_id=' . $warehouseId],

    ['Demandes d\'achat',                    '/api/purchasing/requests'],
    ['Commandes fournisseurs',               '/api/purchasing/orders'],
    ['Réceptions',                           '/api/purchasing/receipts'],
    ['Scorecards fournisseurs',              '/api/purchasing/scorecards'],
    ['Tableau de bord achats',               '/api/purchasing/dashboard'],

    ['Commandes clients',                    '/api/sales/orders'],
    ['Livraisons',                           '/api/sales/deliveries'],
    ['Reliquats',                            '/api/sales/backorders'],
    ['Retours clients',                      '/api/sales/returns'],
    ['Tableau de bord ventes',               '/api/sales/dashboard'],

    ['Produits',                             '/api/catalog/products'],
    ['Catégories',                           '/api/catalog/categories'],
    ['Marques',                              '/api/catalog/brands'],
    ['Unités',                               '/api/catalog/units'],
    ['Conversions d\'unités',                '/api/catalog/unit_conversions'],
    ['Fournisseurs',                         '/api/catalog/suppliers'],
    ['Contrats fournisseurs',                '/api/catalog/supplier_contracts'],
    ['Clients',                              '/api/catalog/customers'],
    ['Sites',                                '/api/catalog/sites'],
    ['Entrepôts',                            '/api/catalog/warehouses'],
    ['Zones',                                '/api/catalog/zones'],
    ['Racks',                                '/api/catalog/racks'],
    ['Emplacements',                         '/api/catalog/locations'],
    ['Lots',                                 '/api/catalog/lots'],
    ['Numéros de série',                     '/api/catalog/serial_numbers'],

    ['Utilisateurs',                         '/api/admin/users'],
    ['Rôles',                                '/api/admin/roles'],
    ['Permissions',                          '/api/admin/permissions'],
    ['Paramètres',                           '/api/admin/settings'],
    ['Journal d\'audit',                     '/api/admin/audit'],
    ['Statistiques d\'audit',                '/api/admin/audit/statistics'],
    ['Sécurité',                             '/api/admin/security'],
    ['Santé applicative',                    '/api/admin/health'],
];

$sweepFailures = [];
foreach ($reads as [$label, $path]) {
    $response = $suite->request('GET', $path, null, 'ADMIN');
    if ($response['status'] !== 200) {
        $sweepFailures[] = $label . ' → HTTP ' . $response['status'] . ' (' . Suite::errorOf($response) . ')';
    }
}
if ($sweepFailures === []) {
    $suite->pass('Tous les points de lecture répondent', count($reads) . ' point(s) en HTTP 200');
} else {
    foreach ($sweepFailures as $failure) {
        $suite->fail('Lecture', $failure);
    }
}

// =====================================================================
//  3. PARCOURS ACHATS : DEMANDE → APPROBATION → COMMANDE → RÉCEPTION
// =====================================================================

$suite->section('Parcours achats (de la demande à la mise en stock)');

$products      = $suite->request('GET', '/api/catalog/products?per_page=50', null, 'PURCHASING');
$suppliers     = $suite->request('GET', '/api/catalog/suppliers?per_page=50', null, 'PURCHASING');
$warehouses    = $suite->request('GET', '/api/catalog/warehouses?per_page=20', null, 'PURCHASING');

$productList   = (array) ($products['body']['data'] ?? []);
$supplierList  = (array) ($suppliers['body']['data'] ?? []);
$warehouseList = (array) ($warehouses['body']['data'] ?? []);

$poId      = 0;
$stockItem = null;

if ($productList === [] || $supplierList === [] || $warehouseList === []) {
    $suite->fail(
        'Référentiels disponibles',
        'Produits : ' . count($productList) . ', fournisseurs : ' . count($supplierList) . ', entrepôts : ' . count($warehouseList)
    );
} else {
    $product  = $productList[0];
    $supplier = $supplierList[0];
    if ($warehouseId === 0) {
        $warehouseId = (int) $warehouseList[0]['id'];
    }

    // --- Demande d'achat ---
    $request = $suite->request('POST', '/api/purchasing/requests', [
        'warehouse_id' => $warehouseId,
        'priority'     => 'NORMAL',
        'reason'       => 'Test de bout en bout — réapprovisionnement',
        'lines'        => [
            ['product_id' => (int) $product['id'], 'quantity' => 40],
        ],
    ], 'PURCHASING');

    $requestId = (int) ($request['body']['data']['id'] ?? 0);

    if ($requestId === 0) {
        $suite->fail('Création d\'une demande d\'achat', Suite::errorOf($request));
    } else {
        $suite->pass('Création d\'une demande d\'achat', '#' . $requestId);

        // --- Approbation (la direction détient le droit) ---
        $decision = $suite->request('POST', "/api/purchasing/requests/{$requestId}/decide", [
            'decision' => 'APPROVED',
            'comment'  => 'Demande validée par le test automatisé.',
        ], 'DIRECTION');

        $suite->check(
            'Approbation de la demande par la direction',
            in_array($decision['status'], [200, 201], true),
            'HTTP ' . $decision['status'],
            Suite::errorOf($decision)
        );

        // --- Bon de commande fournisseur ---
        $order = $suite->request('POST', '/api/purchasing/orders', [
            'supplier_id'   => (int) $supplier['id'],
            'warehouse_id'  => $warehouseId,
            'request_id'    => $requestId,
            'expected_date' => date('Y-m-d', strtotime('+10 days')),
            'lines'         => [
                [
                    'product_id' => (int) $product['id'],
                    'quantity'   => 40,
                    'unit_price' => (float) ($product['cost_price'] ?? 10),
                ],
            ],
        ], 'PURCHASING');

        $poId = (int) ($order['body']['data']['id'] ?? 0);

        if ($poId === 0) {
            $suite->fail('Émission du bon de commande', Suite::errorOf($order));
        } else {
            $suite->pass('Émission du bon de commande', '#' . $poId);

            // --- Réception marchandise (magasinier) ---
            $receipt = $suite->request('POST', "/api/purchasing/orders/{$poId}/receive", [
                'lines' => [
                    [
                        'product_id'   => (int) $product['id'],
                        'qty_received' => 40,
                        'qty_accepted' => 40,
                        'qty_rejected' => 0,
                    ],
                ],
                'header' => ['notes' => 'Réception du test de bout en bout.'],
            ], 'WAREHOUSE_OPERATOR');

            if (in_array($receipt['status'], [200, 201], true)) {
                $data = $receipt['body']['data'] ?? [];
                $suite->pass(
                    'Réception de la commande et mise en stock',
                    'réf. ' . ($data['reference'] ?? ($data['receipt_reference'] ?? '—'))
                );
            } else {
                $suite->fail('Réception de la commande et mise en stock', Suite::errorOf($receipt));
            }
        }
    }
}

// =====================================================================
//  4. PARCOURS VENTES : COMMANDE → RÉSERVATION → PRÉLÉVEMENT → EXPÉDITION
// =====================================================================

$suite->section('Parcours ventes (de la commande à la livraison)');

$customers = $suite->request('GET', '/api/catalog/customers?per_page=20', null, 'SALES');
$customerList = (array) ($customers['body']['data'] ?? []);
$soId = 0;

if ($customerList === [] || $warehouseId === 0) {
    $suite->fail('Référentiel clients disponible', 'Aucun client ou entrepôt utilisable.');
} else {
    $customer = $customerList[0];

    // Produit réellement disponible : sans stock allouable, la commande naît en reliquat
    $availableProduct = null;
    $meilleureDisponibilite = 0.0;
    foreach ($productList as $candidate) {
        $availability = $suite->request(
            'GET',
            '/api/stock/availability/' . (int) $candidate['id'],
            null,
            'SALES'
        );
        $data = $availability['body']['data'] ?? [];

        // La réservation est cloisonnée par entrepôt et ne porte que sur le
        // stock prélevable : c'est qty_allocatable qui décide, jamais le stock
        // physiquement présent (une zone de transit n'est pas vendable).
        $available = 0.0;
        foreach ((array) ($data['par_entrepot'] ?? []) as $stockLine) {
            if ((int) ($stockLine['warehouse_id'] ?? 0) === $warehouseId) {
                $available = (float) ($stockLine['qty_allocatable'] ?? 0);
                break;
            }
        }
        // Prendre le produit le mieux approvisionné évite qu'une suite répétée
        // épuise le premier produit et fasse échouer le prélèvement.
        if ($available > $meilleureDisponibilite) {
            $meilleureDisponibilite = $available;
            $availableProduct = $candidate;
        }
    }

    if ($availableProduct === null || $meilleureDisponibilite < 2) {
        $suite->fail('Produit disponible pour la vente', 'Aucun produit avec au moins 2 unités prélevables dans l\'entrepôt.');
    } else {
        // La disponibilité affichée doit être réservable : c'est la promesse
        // faite au commercial au moment de saisir la commande.
        $suite->pass('Disponibilité commercialisable vérifiée', 'produit #' . $availableProduct['id']);
        $salesOrder = $suite->request('POST', '/api/sales/orders', [
            'customer_id'  => (int) $customer['id'],
            'warehouse_id' => $warehouseId,
            'priority'     => 'NORMAL',
            'channel'      => 'DIRECT',
            'lines'        => [
                ['product_id' => (int) $availableProduct['id'], 'quantity' => 2],
            ],
        ], 'SALES');

        $soId = (int) ($salesOrder['body']['data']['id'] ?? 0);

        if ($soId === 0) {
            $suite->fail('Création d\'une commande client', Suite::errorOf($salesOrder));
        } else {
            $soData = $salesOrder['body']['data'] ?? [];
            $suite->pass('Création d\'une commande client', 'réf. ' . ($soData['reference'] ?? '#') . $soId);

            $suite->check(
                'Réservation réelle du stock à la création',
                (float) ($soData['reservation']['quantite_reservee'] ?? 0) > 0,
                ($soData['reservation']['quantite_reservee'] ?? 0) . ' unité(s) réservée(s)',
                'Aucune réservation générée : risque de survente.'
            );

            // Idempotence : réserver deux fois ne doit pas échouer
            $reserveAgain = $suite->request('POST', "/api/sales/orders/{$soId}/reserve", null, 'SALES');
            $suite->check(
                'Réservation idempotente (second appel sans erreur)',
                in_array($reserveAgain['status'], [200, 201], true),
                'HTTP ' . $reserveAgain['status'],
                Suite::errorOf($reserveAgain)
            );

            // Tâche de prélèvement générée pour le magasinier
            $tasks = $suite->request('GET', '/api/wms/tasks?per_page=100', null, 'WAREHOUSE_OPERATOR');
            $taskList = (array) ($tasks['body']['data'] ?? []);
            $pickTask = null;
            foreach ($taskList as $task) {
                if ((int) ($task['source_id'] ?? 0) === $soId && ($task['task_type'] ?? '') === 'PICK') {
                    $pickTask = $task;
                    break;
                }
            }

            if ($pickTask === null) {
                // La liste est paginée et filtrée par entrepôt : on confirme par le détail
                $suite->fail(
                    'Tâche de prélèvement listée pour le magasinier',
                    'Aucune tâche PICK visible pour la commande #' . $soId
                    . ' parmi ' . count($taskList) . ' tâche(s) — le magasinier ne peut pas préparer la commande.'
                );
            }

            if ($pickTask !== null) {
                $suite->pass('Tâche de prélèvement générée', 'tâche #' . $pickTask['id']);
                $taskId = (int) $pickTask['id'];

                // L'assignation est un acte d'encadrement : le responsable
                // stock affecte la tâche, le magasinier l'exécute ensuite.
                $assign = $suite->request('POST', "/api/wms/tasks/{$taskId}/assign", null, 'STOCK_MANAGER');
                $suite->check('Assignation de la tâche au magasinier', in_array($assign['status'], [200, 201], true), 'HTTP ' . $assign['status'], Suite::errorOf($assign));

                $operatorAssign = $suite->request('POST', "/api/wms/tasks/{$taskId}/assign", null, 'WAREHOUSE_OPERATOR');
                $suite->check(
                    'Magasinier non autorisé à s\'auto-assigner une tâche',
                    $operatorAssign['status'] === 403,
                    'HTTP ' . $operatorAssign['status'],
                    'Le magasinier a pu s\'attribuer une tâche : le cloisonnement des rôles ne tient plus.'
                );

                $start = $suite->request('POST', "/api/wms/tasks/{$taskId}/start", null, 'WAREHOUSE_OPERATOR');
                $suite->check('Démarrage de la tâche', in_array($start['status'], [200, 201], true), 'HTTP ' . $start['status'], Suite::errorOf($start));

                $detail = $suite->request('GET', "/api/wms/tasks/{$taskId}", null, 'WAREHOUSE_OPERATOR');
                $lines = (array) ($detail['body']['data']['lignes'] ?? []);

                if ($lines === []) {
                    $suite->fail('Lignes de la tâche disponibles', 'La tâche #' . $taskId . ' ne contient aucune ligne : HTTP ' . $detail['status']);
                }

                // Exécution ligne par ligne : chaque ligne porte sa quantité attendue
                $completed = 0;
                $lineErrors = [];
                foreach ($lines as $line) {
                    $lineId = (int) ($line['id'] ?? 0);
                    if ($lineId === 0) {
                        continue;
                    }
                    $lineDone = $suite->request('POST', "/api/wms/lines/{$lineId}/complete", [
                        'qty_done' => (float) ($line['qty_expected'] ?? 1),
                    ], 'WAREHOUSE_OPERATOR');
                    if (in_array($lineDone['status'], [200, 201], true)) {
                        $completed++;
                    } else {
                        $lineErrors[] = '#' . $lineId . ' ' . Suite::errorOf($lineDone);
                    }
                }

                $suite->check(
                    'Prélèvement des lignes de la commande',
                    $completed > 0 && $lineErrors === [],
                    $completed . ' ligne(s) prélevée(s)',
                    implode(' | ', $lineErrors)
                );

                $complete = $suite->request('POST', "/api/wms/tasks/{$taskId}/complete", null, 'WAREHOUSE_OPERATOR');
                $suite->check('Clôture de la tâche d\'entrepôt', in_array($complete['status'], [200, 201], true), 'HTTP ' . $complete['status'], Suite::errorOf($complete));
            }

            // Expédition
            $shipment = $suite->request('POST', "/api/sales/orders/{$soId}/ship", [
                'carrier'         => 'Transporteur Test',
                'tracking_number' => 'TRK-' . date('ymdHis'),
            ], 'SALES');

            if (in_array($shipment['status'], [200, 201], true)) {
                $suite->pass('Expédition de la commande', 'HTTP ' . $shipment['status']);

                $deliveries = $suite->request('GET', '/api/sales/deliveries?per_page=50', null, 'SALES');
                $deliveryList = (array) ($deliveries['body']['data'] ?? []);
                $delivery = null;
                foreach ($deliveryList as $candidateDelivery) {
                    if ((int) ($candidateDelivery['sales_order_id'] ?? 0) === $soId) {
                        $delivery = $candidateDelivery;
                        break;
                    }
                }

                if ($delivery === null) {
                    $suite->fail('Livraison créée par l\'expédition', 'Aucune livraison rattachée à la commande #' . $soId);
                } else {
                    $suite->pass('Livraison créée', 'réf. ' . ($delivery['reference'] ?? '#'));
                    $confirm = $suite->request('POST', '/api/sales/deliveries/' . (int) $delivery['id'] . '/confirm', [
                        'received_by' => 'Réceptionnaire Test',
                    ], 'SALES');
                    $suite->check(
                        'Confirmation de la livraison au client',
                        in_array($confirm['status'], [200, 201], true),
                        'HTTP ' . $confirm['status'],
                        Suite::errorOf($confirm)
                    );
                }
            } else {
                $suite->fail('Expédition de la commande', Suite::errorOf($shipment));
            }
        }
    }
}

// =====================================================================
//  5. OPÉRATIONS D'ENTREPÔT ET DE STOCK
// =====================================================================

$suite->section('Opérations de stock et d\'entrepôt');

$stockItems = $suite->request('GET', '/api/stock/items?per_page=100', null, 'STOCK_MANAGER');
$stockList = (array) ($stockItems['body']['data'] ?? []);

foreach ($stockList as $candidateItem) {
    if ((float) ($candidateItem['qty_on_hand'] ?? 0) >= 5 && (int) ($candidateItem['location_id'] ?? 0) > 0) {
        $stockItem = $candidateItem;
        break;
    }
}

if ($stockItem === null) {
    $suite->fail('Ligne de stock disponible', 'Aucune ligne avec 5 unités ou plus dans un emplacement.');
} else {
    $stockProductId = (int) $stockItem['product_id'];
    $locationId     = (int) $stockItem['location_id'];

    // Ajustement d'inventaire justifié (droit réservé au responsable stock)
    $adjust = $suite->request('POST', '/api/stock/adjust', [
        'product_id'  => $stockProductId,
        'location_id' => $locationId,
        'quantity'    => 1,
        'direction'   => 'IN',
        'reason'      => 'Test de bout en bout — ajustement positif',
    ], 'STOCK_MANAGER');
    $suite->check('Ajustement de stock justifié', in_array($adjust['status'], [200, 201], true), 'HTTP ' . $adjust['status'], Suite::errorOf($adjust));

    // Ajustement sans motif : refusé par la règle métier
    $noReason = $suite->request('POST', '/api/stock/adjust', [
        'product_id'  => $stockProductId,
        'location_id' => $locationId,
        'quantity'    => 1,
        'direction'   => 'IN',
    ], 'STOCK_MANAGER');
    $suite->check('Ajustement sans motif refusé', $noReason['status'] === 422, 'HTTP ' . $noReason['status']);

    // Blocage qualité puis déblocage
    $block = $suite->request('POST', '/api/stock/block', [
        'product_id'  => $stockProductId,
        'location_id' => $locationId,
        'quantity'    => 1,
        'reason'      => 'Contrôle qualité — test automatisé',
    ], 'STOCK_MANAGER');
    $suite->check('Blocage qualité', in_array($block['status'], [200, 201], true), 'HTTP ' . $block['status'], Suite::errorOf($block));

    $unblock = $suite->request('POST', '/api/stock/unblock', [
        'product_id'  => $stockProductId,
        'location_id' => $locationId,
        'quantity'    => 1,
        'reason'      => 'Libération après contrôle — test automatisé',
    ], 'STOCK_MANAGER');
    $suite->check('Déblocage qualité', in_array($unblock['status'], [200, 201], true), 'HTTP ' . $unblock['status'], Suite::errorOf($unblock));

    // Sortie supérieure au disponible : refusée, et refusée proprement
    // (une règle métier ne doit jamais se présenter comme une panne serveur)
    $overdraw = $suite->request('POST', '/api/stock/movements', [
        'movement_type'    => 'ADJUSTMENT_OUT',
        'product_id'       => $stockProductId,
        'from_location_id' => $locationId,
        'quantity'         => 999999,
        'reason'           => 'Test de dépassement',
    ], 'STOCK_MANAGER');
    $suite->check(
        'Sortie supérieure au stock refusée en 409 (jamais 500)',
        $overdraw['status'] === 409,
        'HTTP ' . $overdraw['status'],
        'Attendu 409 CONFLICT, reçu ' . $overdraw['status'] . ' — ' . Suite::errorOf($overdraw)
    );

    // Ressource inexistante : 404, pas 500
    $missingOrder = $suite->request('GET', '/api/sales/orders/999999', null, 'STOCK_MANAGER');
    $suite->check(
        'Ressource inexistante renvoyée en 404',
        $missingOrder['status'] === 404,
        'HTTP ' . $missingOrder['status'],
        'Attendu 404 NOT_FOUND, reçu ' . $missingOrder['status']
    );
}

// Réapprovisionnement et cross-docking : lectures calculées par le WMS
$replenishment = $suite->request('GET', '/api/wms/replenishment?warehouse_id=' . $warehouseId, null, 'STOCK_MANAGER');
$suite->check('Besoins de réapprovisionnement calculés', $replenishment['status'] === 200, 'HTTP 200', Suite::errorOf($replenishment));

// Le cross-docking relève du droit wms.crossdock, détenu par les opérateurs d'entrepôt
$crossdock = $suite->request('GET', '/api/wms/crossdock?warehouse_id=' . $warehouseId, null, 'WAREHOUSE_OPERATOR');
$suite->check('Opportunités de cross-docking détectées', $crossdock['status'] === 200, 'HTTP 200', Suite::errorOf($crossdock));

// =====================================================================
//  6. INVENTAIRE
// =====================================================================

$suite->section('Inventaire physique');

if ($warehouseId === 0) {
    $suite->fail('Entrepôt inventoriables', 'Aucun entrepôt disponible.');
} else {
    $inventory = $suite->request('POST', '/api/inventories', [
        'warehouse_id'   => $warehouseId,
        'inventory_type' => 'CYCLE',
        'planned_date'   => date('Y-m-d'),
    ], 'STOCK_MANAGER');

    $inventoryId = (int) ($inventory['body']['data']['id'] ?? 0);

    if ($inventoryId === 0) {
        $suite->fail('Ouverture d\'une session d\'inventaire', Suite::errorOf($inventory));
    } else {
        $suite->pass('Ouverture d\'une session d\'inventaire', '#' . $inventoryId);

        $detail = $suite->request('GET', '/api/inventories/' . $inventoryId, null, 'STOCK_MANAGER');
        $lines = (array) ($detail['body']['data']['lignes'] ?? []);

        if ($lines === []) {
            $suite->fail('Lignes de comptage générées', 'La session ne contient aucune ligne.');
        } else {
            $suite->pass('Lignes de comptage générées', count($lines) . ' ligne(s)');

            // Comptage fidèle : la quantité comptée égale la quantité théorique.
            // La saisie se fait ligne par ligne, comme sur un terminal d'entrepôt.
            $countErrors = [];
            foreach (array_slice($lines, 0, 3) as $line) {
                $lineId = (int) ($line['id'] ?? 0);
                if ($lineId === 0) {
                    continue;
                }
                $counted = $suite->request('POST', "/api/inventories/{$inventoryId}/count", [
                    'line_id'     => $lineId,
                    'qty_counted' => (float) ($line['qty_expected'] ?? 0),
                ], 'STOCK_MANAGER');
                if (!in_array($counted['status'], [200, 201], true)) {
                    $countErrors[] = '#' . $lineId . ' ' . Suite::errorOf($counted);
                }
            }

            $suite->check(
                'Saisie des comptages',
                $countErrors === [],
                'comptage enregistré',
                implode(' | ', $countErrors)
            );

            $validate = $suite->request('POST', "/api/inventories/{$inventoryId}/validate", [
                'generate_adjustments' => true,
            ], 'STOCK_MANAGER');
            $suite->check(
                'Validation et régularisation de l\'inventaire',
                in_array($validate['status'], [200, 201], true),
                'HTTP ' . $validate['status'],
                Suite::errorOf($validate)
            );
        }
    }
}

// =====================================================================
//  7. INTELLIGENCE ARTIFICIELLE
// =====================================================================

$suite->section('Intelligence artificielle et copilote');

$copilot = $suite->request('POST', '/api/ai/copilot/ask', [
    'question' => 'Quelles sont les références en risque de rupture cette semaine ?',
], 'STOCK_MANAGER');

$answer = (string) ($copilot['body']['data']['answer'] ?? $copilot['body']['data']['reponse'] ?? '');
$suite->check(
    'Question au copilote et réponse exploitable',
    $copilot['status'] === 200 && mb_strlen(strip_tags($answer)) > 40,
    mb_substr(strip_tags($answer), 0, 60) . (mb_strlen(strip_tags($answer)) > 60 ? '…' : ''),
    Suite::errorOf($copilot)
);

$forecast = $suite->request('POST', '/api/ai/forecasts/generate', ['horizon_days' => 30], 'STOCK_MANAGER');
$suite->check('Génération des prévisions de demande', in_array($forecast['status'], [200, 201], true), 'HTTP ' . $forecast['status'], Suite::errorOf($forecast));

// L'investigation d'anomalie est réservée aux analystes et aux administrateurs
$anomalies = $suite->request('POST', '/api/ai/anomalies/detect', null, 'ANALYST');
$suite->check('Détection d\'anomalies statistiques', in_array($anomalies['status'], [200, 201], true), 'HTTP ' . $anomalies['status'], Suite::errorOf($anomalies));

// ---------------------------------------------------------------------
// Cycle d'investigation : nouvelle → analysée → investigation → résolue
// ---------------------------------------------------------------------
$openAnomaly = $suite->request('GET', '/api/ai/anomalies?status=NEW&per_page=1', null, 'ADMIN');
$openAnomalyId = (int) ($openAnomaly['body']['data'][0]['id'] ?? 0);

if ($openAnomalyId === 0) {
    $suite->fail('Anomalie nouvelle disponible', 'Aucune anomalie au statut NEW pour dérouler le cycle d\'investigation.');
} else {
    $statusPath = '/api/ai/anomalies/' . $openAnomalyId . '/status';

    $sansCommentaire = $suite->request('POST', $statusPath, ['status' => 'CONFIRMED'], 'ADMIN');
    $suite->check(
        'Changement de statut sans commentaire refusé',
        $sansCommentaire['status'] === 422
            && isset($sansCommentaire['body']['error']['details']['comment']),
        'HTTP 422',
        'HTTP ' . $sansCommentaire['status'] . ' — ' . Suite::errorOf($sansCommentaire)
    );

    $transitionInterdite = $suite->request('POST', $statusPath, [
        'status'  => 'RESOLVED',
        'comment' => 'Clôture directe sans analyse ni investigation.',
    ], 'ADMIN');
    $suite->check(
        'Transition NEW → RESOLVED refusée (saut d\'étapes)',
        $transitionInterdite['status'] === 422,
        'HTTP 422',
        'HTTP ' . $transitionInterdite['status'] . ' — ' . Suite::errorOf($transitionInterdite)
    );

    $magasinierAnomalie = $suite->request('POST', $statusPath, [
        'status'  => 'CONFIRMED',
        'comment' => 'Tentative de changement par un magasinier.',
    ], 'WAREHOUSE_OPERATOR');
    $suite->check(
        'Magasinier privé de l\'investigation d\'anomalie',
        $magasinierAnomalie['status'] === 403,
        'HTTP ' . $magasinierAnomalie['status'],
        'HTTP ' . $magasinierAnomalie['status'] . ' — le rôle opérateur ne doit pas investiguer'
    );

    $stockAnomalie = $suite->request('POST', $statusPath, [
        'status'  => 'CONFIRMED',
        'comment' => 'Tentative de changement par le responsable stock.',
    ], 'STOCK_MANAGER');
    $suite->check(
        'Responsable stock privé de ai.anomaly_investigate',
        $stockAnomalie['status'] === 403,
        'HTTP ' . $stockAnomalie['status'],
        'HTTP ' . $stockAnomalie['status'] . ' — permission dédiée non accordée à ce rôle'
    );

    $confirmee = $suite->request('POST', $statusPath, [
        'status'  => 'CONFIRMED',
        'comment' => 'Écart vérifié sur les données de ventes : anomalie confirmée.',
    ], 'ADMIN');
    $suite->check(
        'Anomalie marquée comme analysée (NEW → CONFIRMED)',
        $confirmee['status'] === 200
            && ($confirmee['body']['data']['status'] ?? '') === 'CONFIRMED',
        'HTTP ' . $confirmee['status'],
        Suite::errorOf($confirmee)
    );

    $investigation = $suite->request('POST', $statusPath, [
        'status'  => 'INVESTIGATING',
        'comment' => 'Investigation ouverte : contrôle des mouvements et du fournisseur.',
    ], 'ANALYST');
    $suite->check(
        'Investigation ouverte par l\'analyste (CONFIRMED → INVESTIGATING)',
        $investigation['status'] === 200
            && ($investigation['body']['data']['status'] ?? '') === 'INVESTIGATING',
        'HTTP ' . $investigation['status'],
        Suite::errorOf($investigation)
    );

    $resolue = $suite->request('POST', $statusPath, [
        'status'  => 'RESOLVED',
        'comment' => 'Cause identifiée et corrigée : délai fournisseur réaligné.',
    ], 'ADMIN');
    $suite->check(
        'Anomalie close comme résolue (INVESTIGATING → RESOLVED)',
        $resolue['status'] === 200
            && ($resolue['body']['data']['status'] ?? '') === 'RESOLVED'
            && ($resolue['body']['data']['closed'] ?? false) === true,
        'HTTP ' . $resolue['status'],
        Suite::errorOf($resolue)
    );

    $dejaClose = $suite->request('POST', $statusPath, [
        'status'  => 'RESOLVED',
        'comment' => 'Nouvelle tentative sur une anomalie déjà close.',
    ], 'ADMIN');
    $suite->check(
        'Anomalie close non modifiable (409)',
        $dejaClose['status'] === 409,
        'HTTP ' . $dejaClose['status'],
        'HTTP ' . $dejaClose['status'] . ' — ' . Suite::errorOf($dejaClose)
    );

    $ficheApi = $suite->request('GET', '/api/ai/anomalies/' . $openAnomalyId, null, 'ADMIN');
    $historique = (array) ($ficheApi['body']['data']['historique'] ?? []);
    $suite->check(
        'Historique d\'investigation consigné',
        $ficheApi['status'] === 200 && count($historique) >= 3,
        count($historique) . ' entrée(s) d\'audit',
        'HTTP ' . $ficheApi['status'] . ' — ' . Suite::errorOf($ficheApi)
    );
}

$recommendations = $suite->request('POST', '/api/ai/recommendations/generate', null, 'STOCK_MANAGER');
$recommendationsData = $recommendations['body']['data']['recommendations'] ?? $recommendations['body']['data'] ?? [];
$suite->check(
    'Génération de recommandations explicables',
    in_array($recommendations['status'], [200, 201], true),
    count((array) $recommendationsData) . ' recommandation(s)',
    Suite::errorOf($recommendations)
);

$abc = $suite->request('POST', '/api/analytics/abc-xyz', null, 'STOCK_MANAGER');
$suite->check('Classification ABC / XYZ', in_array($abc['status'], [200, 201], true), 'HTTP ' . $abc['status'], Suite::errorOf($abc));

// Le scénario et son ampleur vivent dans `parameters` : c'est le contrat
// consommé par l'écran /ai/simulations.
$simulation = $suite->request('POST', '/api/ai/simulate', [
    'parameters' => ['scenario' => 'DEMAND_CHANGE', 'magnitude' => 20],
    'scope'      => [],
], 'STOCK_MANAGER');
$simulationData = (array) ($simulation['body']['data'] ?? []);
$suite->check(
    'Simulation what-if (variation de la demande)',
    in_array($simulation['status'], [200, 201], true)
        && isset($simulationData['indicateurs']['ruptures_apres'])
        && isset($simulationData['indicateurs']['valeur_stock_apres'])
        && is_string($simulationData['recommandation'] ?? null),
    'indicateurs avant / après + recommandation',
    Suite::errorOf($simulation)
);

// --- Comparaison de scénarios enregistrés (2 à 4, cases à cocher) ---
$savedSims = $suite->request('GET', '/api/ai/simulations?per_page=4', null, 'STOCK_MANAGER');
$savedIds  = array_map(static fn (array $s): int => (int) $s['id'], (array) ($savedSims['body']['data'] ?? []));

if (count($savedIds) < 2) {
    foreach ([['scenario' => 'DEMAND_CHANGE', 'magnitude' => 20], ['scenario' => 'SUPPLIER_DELAY', 'magnitude' => 40]] as $index => $parametres) {
        $suite->request('POST', '/api/ai/simulate', [
            'parameters' => $parametres,
            'persist'    => 1,
            'name'       => 'Comparaison e2e ' . ($index + 1),
        ], 'STOCK_MANAGER');
    }
    $savedSims = $suite->request('GET', '/api/ai/simulations?per_page=4', null, 'STOCK_MANAGER');
    $savedIds  = array_map(static fn (array $s): int => (int) $s['id'], (array) ($savedSims['body']['data'] ?? []));
}

if (count($savedIds) < 2) {
    $suite->fail('Comparaison de scénarios enregistrés', 'Moins de deux simulations enregistrées disponibles.');
} else {
    $compareIds = implode(',', array_slice($savedIds, 0, 2));

    $comparePage = $suite->page('/ai/simulations/compare?ids=' . $compareIds, 'STOCK_MANAGER');
    $suite->check(
        'Comparaison côte à côte de deux scénarios',
        $comparePage['status'] === 200
            && str_contains($comparePage['raw'], 'Détail par scénario')
            && str_contains($comparePage['raw'], 'Produits les plus exposés')
            && str_contains($comparePage['raw'], 'Conseil du moteur')
            && str_contains($comparePage['raw'], 'Écart'),
        'indicateurs avant / après, produits exposés, conseil',
        'HTTP ' . $comparePage['status'] . ' — ' . substr(strip_tags($comparePage['raw']), 0, 120)
    );

    $selectionTropCourte = $suite->page('/ai/simulations/compare?ids=' . $savedIds[0], 'STOCK_MANAGER');
    $suite->check(
        'Sélection inférieure à deux scénarios refusée',
        str_contains($selectionTropCourte['raw'], 'entre 2 et 4 simulations'),
        'message de sélection affiché',
        'La comparaison a été rendue malgré une sélection insuffisante.'
    );

    $comparaisonInterdite = $suite->page('/ai/simulations/compare?ids=' . $compareIds, 'SALES');
    $suite->check(
        'Comparaison refusée au rôle Ventes',
        $comparaisonInterdite['status'] === 403,
        'HTTP 403',
        'HTTP ' . $comparaisonInterdite['status'] . ' — permission ai.simulation_run non accordée'
    );

    $simulationsPage = $suite->page('/ai/simulations', 'STOCK_MANAGER');
    $suite->check(
        'Sélection par cases à cocher exposée dans la liste',
        $simulationsPage['status'] === 200 && str_contains($simulationsPage['raw'], 'name="ids[]"'),
        'formulaire de comparaison présent',
        'HTTP ' . $simulationsPage['status'] . ' — aucune case à cocher de sélection'
    );
}

// Recalcul du score d'un fournisseur : réservé aux rôles acheteurs.
$supplierProbeForScore = $suite->request('GET', '/api/catalog/suppliers?per_page=1', null, 'ADMIN');
$scoreSupplierId = (int) ($supplierProbeForScore['body']['data'][0]['id'] ?? 0);
$recalculRefuse = $suite->request('POST', '/api/purchasing/suppliers/' . $scoreSupplierId . '/score', null, 'SALES');
$suite->check(
    'Recalcul du score fournisseur refusé au rôle Ventes',
    $recalculRefuse['status'] === 403,
    'HTTP ' . $recalculRefuse['status'],
    'HTTP ' . $recalculRefuse['status']
);

$recalcul = $suite->request('POST', '/api/purchasing/suppliers/' . $scoreSupplierId . '/score', null, 'PURCHASING');
$recalculData = (array) ($recalcul['body']['data'] ?? []);
$suite->check(
    'Recalcul et historisation du score fournisseur',
    in_array($recalcul['status'], [200, 201], true)
        && isset($recalculData['score_global'])
        && in_array($recalculData['risk_level'] ?? '', ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true),
    'score ' . ($recalculData['score_global'] ?? '—') . '/100 — risque ' . ($recalculData['risk_level'] ?? '—'),
    Suite::errorOf($recalcul)
);

$documentSearch = $suite->request('POST', '/api/documents/search', [
    'query' => 'procédure de réception',
], 'STOCK_MANAGER');
$suite->check(
    'Recherche documentaire assistée (RAG)',
    in_array($documentSearch['status'], [200, 201], true),
    'HTTP ' . $documentSearch['status'],
    Suite::errorOf($documentSearch)
);

$alerts = $suite->request('POST', '/api/alerts/scan', null, 'STOCK_MANAGER');
$suite->check('Analyse du moteur d\'alertes', in_array($alerts['status'], [200, 201], true), 'HTTP ' . $alerts['status'], Suite::errorOf($alerts));

// =====================================================================
//  8. ADMINISTRATION
// =====================================================================

$suite->section('Administration, sécurité et audit');

$rolesResponse = $suite->request('GET', '/api/admin/roles', null, 'ADMIN');
$roleList = (array) ($rolesResponse['body']['data'] ?? []);
$suite->check('Rôles et permissions consultables', $roleList !== [], count($roleList) . ' rôle(s)');

$security = $suite->request('GET', '/api/admin/security', null, 'ADMIN');
$suite->check('Tableau de bord sécurité', $security['status'] === 200, 'HTTP 200', Suite::errorOf($security));

$audit = $suite->request('GET', '/api/admin/audit?per_page=20', null, 'ADMIN');
$auditRows = (array) ($audit['body']['data'] ?? []);
$suite->check('Journal d\'audit alimenté par les opérations', $auditRows !== [], count($auditRows) . ' entrée(s) consultée(s)');

$auditTargetId = $soId > 0 ? $soId : 1;
$history = $suite->request('GET', "/api/admin/audit/history/sales_orders/{$auditTargetId}", null, 'ADMIN');
$suite->check('Historique d\'audit d\'une entité', $history['status'] === 200, 'HTTP 200', Suite::errorOf($history));

// Modification d'un paramètre : droit réservé à l'administrateur
$settings = $suite->request('GET', '/api/admin/settings', null, 'ADMIN');
$settingRows = (array) ($settings['body']['data']['parametres'] ?? []);
$suite->check('Paramètres système consultables', $settingRows !== [], count($settingRows) . ' paramètre(s)');

$editable = null;
foreach ($settingRows as $settingRow) {
    if ((int) ($settingRow['is_editable'] ?? 0) === 1) {
        $editable = $settingRow;
        break;
    }
}

if ($editable === null) {
    $suite->fail('Paramètre modifiable disponible', 'Aucun paramètre éditable en base.');
} else {
    // L'API attend une correspondance clé → valeur, pas une liste d'objets
    $update = $suite->request('PUT', '/api/admin/settings', [
        'settings' => [(string) $editable['setting_key'] => (string) $editable['setting_value']],
    ], 'ADMIN');
    $suite->check('Mise à jour des paramètres système', in_array($update['status'], [200, 201], true), 'HTTP ' . $update['status'], Suite::errorOf($update));
}

// Garde-fou anti-verrouillage : un administrateur ne peut pas se désactiver lui-même
$selfToggle = $suite->request('POST', '/api/admin/users/1/toggle', null, 'ADMIN');
$suite->check(
    'Protection contre l\'auto-désactivation du compte administrateur',
    $selfToggle['status'] === 409,
    'HTTP ' . $selfToggle['status'],
    'Le compte administrateur a pu être désactivé : risque de verrouillage total.'
);

// Déconnexion et vérification de l'invalidation de la session
$logout = $suite->request('POST', '/api/auth/logout', null, 'ANALYST');
$suite->check('Déconnexion acceptée', $logout['status'] === 200, 'HTTP ' . $logout['status'], Suite::errorOf($logout));

$afterLogout = $suite->request('GET', '/api/auth/me', null, 'ANALYST');
$suite->check('Session invalidée après déconnexion', $afterLogout['status'] === 401, 'HTTP ' . $afterLogout['status']);

// =====================================================================
//  9. PAGES HTML DU FRONTEND
// =====================================================================

$suite->section('Pages HTML du frontend');

// Les pages passent par le même routeur : même authentification, mêmes
// permissions. On vérifie surtout qu'aucune charge JSON d'API n'est
// appendue après le HTML (régression du contrat de rendu des pages).
$regressionJson = '/<\/html>\s*\{\s*"success"/';

$home = $suite->page('/');
$suite->check(
    'Accueil redirigé vers la connexion',
    $home['status'] === 302 && str_ends_with((string) $home['location'], '/login'),
    'HTTP 302 → /login',
    'HTTP ' . $home['status'] . ' — Location : ' . ($home['location'] ?? 'absente')
);

$loginPage = $suite->page('/login');
$suite->check(
    'Page de connexion servie en HTML',
    $loginPage['status'] === 200
        && str_contains($loginPage['contentType'], 'text/html')
        && str_contains($loginPage['raw'], 'login-card')
        && !preg_match($regressionJson, $loginPage['raw']),
    'text/html + login-card',
    'HTTP ' . $loginPage['status'] . ' — ' . $loginPage['contentType']
);

$anonDashboard = $suite->page('/dashboard');
$suite->check(
    'Tableau de bord refusé aux visiteurs',
    $anonDashboard['status'] === 401 && str_contains($anonDashboard['raw'], '/login'),
    'HTTP 401 + redirection /login',
    'HTTP ' . $anonDashboard['status'] . ' — ' . substr($anonDashboard['raw'], 0, 80)
);

$dashboard = $suite->page('/dashboard', 'ADMIN');
$suite->check(
    'Tableau de bord rendu avec KPI, série et graphique',
    $dashboard['status'] === 200
        && str_contains($dashboard['contentType'], 'text/html')
        && str_contains($dashboard['raw'], 'kpi-card__value')
        && str_contains($dashboard['raw'], '__SM_TREND__')
        && str_contains($dashboard['raw'], '/assets/js/vendor/chart.umd.js')
        && !preg_match($regressionJson, $dashboard['raw']),
    'text/html + KPI + série trend + Chart.js',
    'HTTP ' . $dashboard['status'] . ' — ' . $dashboard['contentType']
);

$alertsPage = $suite->page('/alerts', 'ADMIN');
$suite->check(
    'Page des alertes rendue',
    $alertsPage['status'] === 200
        && str_contains($alertsPage['contentType'], 'text/html')
        && str_contains($alertsPage['raw'], 'alert-table'),
    'text/html + tableau des alertes',
    'HTTP ' . $alertsPage['status'] . ' — ' . $alertsPage['contentType']
);

$firstAlert = $suite->request('GET', '/api/alerts?per_page=1', null, 'ADMIN');
$alertId = (int) ($firstAlert['body']['data'][0]['id'] ?? 0);
if ($alertId > 0) {
    $alertPage = $suite->page('/alerts/' . $alertId, 'ADMIN');
    $suite->check(
        'Détail d\'une alerte rendu',
        $alertPage['status'] === 200
            && str_contains($alertPage['raw'], 'detail-card')
            && !preg_match($regressionJson, $alertPage['raw']),
        'HTTP 200 + fiche détail',
        'HTTP ' . $alertPage['status'] . ' — ' . substr($alertPage['raw'], 0, 80)
    );
} else {
    $suite->fail('Détail d\'une alerte rendu', 'Aucune alerte disponible pour ouvrir une fiche.');
}

// --- Anomalies : liste et fiche d'investigation ----------------------
$anomaliesPage = $suite->page('/anomalies', 'ADMIN');
$suite->check(
    'Liste des anomalies rendue',
    $anomaliesPage['status'] === 200
        && str_contains($anomaliesPage['raw'], 'Anomalies détectées')
        && str_contains($anomaliesPage['raw'], '/anomalies/'),
    'text/html + tableau et liens de fiche',
    'HTTP ' . $anomaliesPage['status'] . ' — ' . substr(strip_tags($anomaliesPage['raw']), 0, 120)
);

$anomalyProbe = $suite->request('GET', '/api/ai/anomalies?per_page=1', null, 'ADMIN');
$anomalyPageId = (int) ($anomalyProbe['body']['data'][0]['id'] ?? 0);

if ($anomalyPageId === 0) {
    $suite->fail('Fiche d\'anomalie rendue', 'Aucune anomalie disponible pour ouvrir une fiche.');
} else {
    $anomalyPage = $suite->page('/anomalies/' . $anomalyPageId, 'ADMIN');
    $suite->check(
        'Fiche d\'anomalie rendue avec contexte et historique',
        $anomalyPage['status'] === 200
            && str_contains($anomalyPage['raw'], "Fiche d'anomalie")
            && str_contains($anomalyPage['raw'], "Journal d'investigation")
            && str_contains($anomalyPage['raw'], 'Historique')
            && !preg_match($regressionJson, $anomalyPage['raw']),
        'text/html + contexte produit + historique',
        'HTTP ' . $anomalyPage['status'] . ' — ' . substr(strip_tags($anomalyPage['raw']), 0, 120)
    );

    $anomalyAnon = $suite->page('/anomalies/' . $anomalyPageId);
    $suite->check(
        'Fiche d\'anomalie refusée aux visiteurs',
        $anomalyAnon['status'] === 401,
        'HTTP 401',
        'HTTP ' . $anomalyAnon['status'] . ' — la fiche ne doit pas fuiter sans session'
    );

    $anomalyStockPage = $suite->page('/anomalies/' . $anomalyPageId, 'STOCK_MANAGER');
    $suite->check(
        'Fiche consultable par le responsable stock (lecture seule)',
        $anomalyStockPage['status'] === 200,
        'HTTP 200',
        'HTTP ' . $anomalyStockPage['status']
    );

    $confirmedProbe = $suite->request('GET', '/api/ai/anomalies?status=CONFIRMED&per_page=1', null, 'ADMIN');
    $confirmedId = (int) ($confirmedProbe['body']['data'][0]['id'] ?? 0);
    if ($confirmedId > 0) {
        $stockReadOnly = $suite->page('/anomalies/' . $confirmedId, 'STOCK_MANAGER');
        $suite->check(
            'Formulaire de statut masqué sans ai.anomaly_investigate',
            str_contains($stockReadOnly['raw'], 'ai.anomaly_investigate')
                && !str_contains($stockReadOnly['raw'], 'id="anomaly-status-form"'),
            'lecture seule + permission requise affichée',
            'Le formulaire de changement de statut est visible sans la permission dédiée.'
        );
    }
}

// ---------------------------------------------------------------------
// Tableaux de bord par rôle et matrice des permissions
// ---------------------------------------------------------------------
$suite->section('Tableaux de bord par rôle et matrice des permissions');

$dashboardsRole = [
    ['/dashboard/stock', 'STOCK_MANAGER', 'Pilotage stocks'],
    ['/dashboard/purchases', 'PURCHASING', 'Achats — approvisionnement'],
    ['/dashboard/sales', 'SALES', 'Ventes — activité commerciale'],
    ['/dashboard/analytics', 'DIRECTION', 'Analytique — intelligence supply chain'],
];

foreach ($dashboardsRole as [$chemin, $session, $titreAttendu]) {
    $pageRole = $suite->page($chemin, $session);
    $suite->check(
        'Tableau de bord rendu : ' . $chemin,
        $pageRole['status'] === 200
            && str_contains($pageRole['contentType'], 'text/html')
            && str_contains($pageRole['raw'], $titreAttendu)
            && str_contains($pageRole['raw'], 'role-kpi__value')
            && str_contains($pageRole['raw'], 'role-alert')
            && str_contains($pageRole['raw'], 'Télécharger le PDF')
            && !preg_match($regressionJson, $pageRole['raw']),
        'text/html + KPI + alertes prioritaires',
        'HTTP ' . $pageRole['status'] . ' — ' . ($pageRole['location'] ?? substr($pageRole['raw'], 0, 80))
    );
}

// Chaque tableau de bord reste réservé à son périmètre métier.
$refusAnonyme = $suite->page('/dashboard/stock');
$suite->check(
    'Tableau de bord stocks refusé aux visiteurs',
    $refusAnonyme['status'] === 401,
    'HTTP 401',
    'HTTP ' . $refusAnonyme['status']
);

$refusAchats = $suite->page('/dashboard/purchases', 'SALES');
$suite->check(
    'Tableau de bord achats refusé au rôle Ventes',
    $refusAchats['status'] === 403,
    'HTTP 403',
    'HTTP ' . $refusAchats['status']
);

$refusVentes = $suite->page('/dashboard/sales', 'PURCHASING');
$suite->check(
    'Tableau de bord ventes refusé au rôle Achats',
    $refusVentes['status'] === 403,
    'HTTP 403',
    'HTTP ' . $refusVentes['status']
);

// Le tableau de bord analytique n'est pas ouvert au magasinier.
$refusAnalytique = $suite->page('/dashboard/analytics', 'WAREHOUSE_OPERATOR');
$suite->check(
    'Tableau de bord analytique refusé au rôle Magasinier',
    $refusAnalytique['status'] === 403,
    'HTTP 403',
    'HTTP ' . $refusAnalytique['status']
);

// Rapports PDF de pilotage : documents binaires, mêmes permissions que l'écran.
$pdfStock = $suite->page('/dashboard/stock/pdf', 'ADMIN');
$suite->check(
    'Rapport PDF stocks téléchargé',
    $pdfStock['status'] === 200
        && str_contains($pdfStock['contentType'], 'application/pdf')
        && str_starts_with($pdfStock['raw'], '%PDF-1.4')
        && str_contains($pdfStock['raw'], '/Type /Page')
        && strlen($pdfStock['raw']) > 5000,
    'application/pdf, ' . strlen($pdfStock['raw']) . ' octets',
    'HTTP ' . $pdfStock['status'] . ' — ' . $pdfStock['contentType']
);

    $pdfAnalytics = $suite->page('/dashboard/analytics/pdf', 'DIRECTION');
$suite->check(
    'Rapport PDF analytique téléchargé par la direction',
    $pdfAnalytics['status'] === 200
        && str_contains($pdfAnalytics['contentType'], 'application/pdf')
        && str_starts_with($pdfAnalytics['raw'], '%PDF-1.4'),
    'application/pdf',
    'HTTP ' . $pdfAnalytics['status']
);

$pdfAnonyme = $suite->page('/dashboard/stock/pdf');
$suite->check(
    'Rapport PDF refusé aux visiteurs',
    $pdfAnonyme['status'] === 401,
    'HTTP 401',
    'HTTP ' . $pdfAnonyme['status']
);

$pdfAchatsRefus = $suite->page('/dashboard/purchases/pdf', 'SALES');
$suite->check(
    'Rapport PDF achats refusé au rôle Ventes',
    $pdfAchatsRefus['status'] === 403,
    'HTTP 403',
    'HTTP ' . $pdfAchatsRefus['status']
);

$pdfVentesRefus = $suite->page('/dashboard/sales/pdf', 'PURCHASING');
$suite->check(
    'Rapport PDF ventes refusé au rôle Achats',
    $pdfVentesRefus['status'] === 403,
    'HTTP 403',
    'HTTP ' . $pdfVentesRefus['status']
);

// Matrice des rôles / permissions : rendue côté serveur, enregistrable par API.
$matrixPage = $suite->page('/roles', 'ADMIN');
$suite->check(
    'Matrice des rôles rendue',
    $matrixPage['status'] === 200
        && str_contains($matrixPage['contentType'], 'text/html')
        && str_contains($matrixPage['raw'], 'permission-matrix')
        && str_contains($matrixPage['raw'], 'data-save-role')
        && str_contains($matrixPage['raw'], 'name="csrf-token"')
        && !preg_match($regressionJson, $matrixPage['raw']),
    'text/html + matrice + jeton CSRF',
    'HTTP ' . $matrixPage['status'] . ' — ' . substr($matrixPage['raw'], 0, 80)
);

$vestiaireMatrix = $suite->page('/roles', 'SALES');
$suite->check(
    'Matrice des rôles refusée au rôle Ventes',
    $vestiaireMatrix['status'] === 403,
    'HTTP 403',
    'HTTP ' . $vestiaireMatrix['status']
);

$matrixApi = $suite->request('GET', '/api/admin/roles/matrix', null, 'ADMIN');
$matrixRoles = $matrixApi['body']['data']['roles'] ?? [];
$adminRoleId = 0;
foreach ($matrixRoles as $role) {
    if (($role['code'] ?? '') === 'ADMIN') {
        $adminRoleId = (int) $role['id'];
    }
}
$suite->check(
    'API matrice : rôles, arbre et liens exposés',
    $matrixApi['status'] === 200
        && $matrixRoles !== []
        && ($matrixApi['body']['data']['arbre'] ?? []) !== []
        && ($matrixApi['body']['data']['role_perms'] ?? []) !== [],
    count($matrixRoles) . ' rôle(s) et arbre de permissions',
    'HTTP ' . $matrixApi['status'] . ' — ' . $suite->errorOf($matrixApi)
);

if ($adminRoleId > 0) {
    $matrixAdmin = $suite->request('PUT', '/api/admin/roles/' . $adminRoleId . '/permissions', [
        'permission_codes' => [],
    ], 'ADMIN');
    $suite->check(
        'Permissions du rôle ADMIN non modifiables',
        $matrixAdmin['status'] === 409,
        'HTTP 409',
        'HTTP ' . $matrixAdmin['status'] . ' — ' . $suite->errorOf($matrixAdmin)
    );
}

$matrixRefusee = $suite->request('GET', '/api/admin/roles/matrix', null, 'SALES');
$suite->check(
    'API matrice refusée au rôle Ventes',
    $matrixRefusee['status'] === 403,
    'HTTP 403',
    'HTTP ' . $matrixRefusee['status']
);

// Balayage complet de la navigation : aucun lien du menu ne doit renvoyer 404.
// La fiche de score est paramétrée par fournisseur : on résout un identifiant.
$supplierProbe = $suite->request('GET', '/api/catalog/suppliers?per_page=1', null, 'ADMIN');
$supplierId = (int) ($supplierProbe['body']['data'][0]['id'] ?? 0);

$pagesNav = [
    '/products', '/products/form', '/products/1', '/stock', '/movements', '/tasks',
    '/inventories', '/warehouses', '/purchases', '/sales', '/deliveries',
    '/analytics', '/users', '/settings', '/settings/password', '/calendar',
    '/ai/copilot', '/ai/recommendations', '/ai/decisions', '/alerts', '/reset-password',
    '/suppliers', '/customers', '/categories',
    '/forecasts', '/ai/simulations', '/suppliers/scorecards', '/suppliers/' . $supplierId . '/score',
    '/lots', '/serial-numbers', '/sites', '/zones', '/racks', '/locations',
    '/product-variants', '/unit-conversions', '/contacts', '/supplier-contracts',
    '/dashboard/stock', '/dashboard/purchases', '/dashboard/sales', '/dashboard/analytics',
    '/roles',
];
$pagesEnEchec = [];
foreach ($pagesNav as $chemin) {
    $pageNav = $suite->page($chemin, 'ADMIN');
    if ($pageNav['status'] !== 200 || !str_contains($pageNav['contentType'], 'text/html') || preg_match($regressionJson, $pageNav['raw'])) {
        $pagesEnEchec[] = $chemin . ' → HTTP ' . $pageNav['status'];
    }
}
$suite->check(
    'Balayage de la navigation : aucune page en échec',
    $pagesEnEchec === [],
    count($pagesNav) . ' page(s) servies en HTML',
    implode(' ; ', $pagesEnEchec)
);

// Les permissions RBAC s'appliquent aussi aux pages.
$pageVentesAchats = $suite->page('/purchases', 'SALES');
$suite->check(
    'Page achats refusée au rôle Ventes',
    $pageVentesAchats['status'] === 403,
    'HTTP 403',
    'HTTP ' . $pageVentesAchats['status']
);

// Les écrans du lot B exposent les nouveaux contrôles attendus.
// Session ANALYST déjà close par le test de déconnexion : on interroge avec ADMIN.
$forecastPage = $suite->page('/forecasts', 'ADMIN');
$suite->check(
    'Page prévisions rendue avec graphique et génération',
    $forecastPage['status'] === 200
        && str_contains($forecastPage['raw'], '__SM_FORECAST__')
        && str_contains($forecastPage['raw'], '/assets/js/vendor/chart.umd.js'),
    'text/html + série prévu/réel + Chart.js',
    'HTTP ' . $forecastPage['status'] . ' — ' . $forecastPage['contentType']
);

// Le magasinier n'a pas ai.forecast_view : la page doit le refuser, comme l'API.
$forecastRefuse = $suite->page('/forecasts', 'WAREHOUSE_OPERATOR');
$suite->check(
    'Page prévisions refusée au rôle Magasinier',
    $forecastRefuse['status'] === 403,
    'HTTP 403',
    'HTTP ' . $forecastRefuse['status']
);

$scorecardPage = $suite->page('/suppliers/' . $supplierId . '/score', 'PURCHASING');
$suite->check(
    'Fiche de score fournisseur rendue',
    $scorecardPage['status'] === 200
        && str_contains($scorecardPage['raw'], 'critere__bar')
        && str_contains($scorecardPage['raw'], 'Répartition par critère'),
    'text/html + répartition par critère',
    'HTTP ' . $scorecardPage['status'] . ' — ' . $scorecardPage['contentType']
);

$simulationsPage = $suite->page('/ai/simulations', 'ADMIN');
$suite->check(
    'Page simulation what-if rendue',
    $simulationsPage['status'] === 200
        && str_contains($simulationsPage['raw'], 'id="sim-form"')
        && str_contains($simulationsPage['raw'], 'id="sim-compare"'),
    'text/html + formulaire de scénario',
    'HTTP ' . $simulationsPage['status'] . ' — ' . $simulationsPage['contentType']
);

$simulationsRefusees = $suite->page('/ai/simulations', 'SALES');
$suite->check(
    'Page simulation refusée au rôle Ventes',
    $simulationsRefusees['status'] === 403,
    'HTTP 403',
    'HTTP ' . $simulationsRefusees['status']
);

// Référentiels secondaires : même écran générique, mêmes règles que l'API.
$locationsPage = $suite->page('/locations', 'STOCK_MANAGER');
$suite->check(
    'Page emplacements rendue avec recherche et pagination',
    $locationsPage['status'] === 200
        && str_contains($locationsPage['raw'], 'name="search"')
        && str_contains($locationsPage['raw'], 'Ordre de prélèvement')
        && str_contains($locationsPage['raw'], 'pagination__nav')
        && str_contains($locationsPage['raw'], '/api/catalog/locations'),
    'text/html + recherche + pagination + lien API',
    'HTTP ' . $locationsPage['status'] . ' — ' . $locationsPage['contentType']
);

// La recherche passe par la requête de l'API : un terme absent doit vider la liste.
$locationsVide = $suite->page('/locations?search=zzz-aucun-emplacement-zzz', 'STOCK_MANAGER');
$suite->check(
    'Recherche d\'un terme absent : état vide explicite',
    $locationsVide['status'] === 200
        && str_contains($locationsVide['raw'], 'Aucun enregistrement ne correspond')
        && !str_contains($locationsVide['raw'], 'pagination__nav'),
    'état vide, aucune pagination',
    'HTTP ' . $locationsVide['status']
);

// Les permissions des écrans sont celles des ressources de l'API.
$contactsRefuses = $suite->page('/contacts', 'WAREHOUSE_OPERATOR');
$suite->check(
    'Page contacts refusée au rôle Magasinier',
    $contactsRefuses['status'] === 403,
    'HTTP 403',
    'HTTP ' . $contactsRefuses['status']
);

$contratsRefuses = $suite->page('/supplier-contracts', 'SALES');
$suite->check(
    'Page contrats fournisseurs refusée au rôle Ventes',
    $contratsRefuses['status'] === 403,
    'HTTP 403',
    'HTTP ' . $contratsRefuses['status']
);

// =====================================================================
//  ÉCRANS RETOURS CLIENTS ET WMS DÉTAILLÉ
// =====================================================================

$suite->section('Écrans retours clients et tâches WMS détaillées');

$returnsPage = $suite->page('/returns', 'ADMIN');
$suite->check(
    'Page retours clients rendue (liste + modale de détail)',
    $returnsPage['status'] === 200
        && str_contains($returnsPage['raw'], 'Retours clients')
        && str_contains($returnsPage['raw'], 'data-return-open=')
        && str_contains($returnsPage['raw'], 'id="modal-retour"')
        && str_contains($returnsPage['raw'], 'returns.js')
        && str_contains($returnsPage['raw'], 'name="csrf-token"'),
    'text/html + liste + modale + jeton CSRF',
    'HTTP ' . $returnsPage['status'] . ' — ' . $returnsPage['contentType']
);

// La modale consomme l'API de détail : c'est elle qui porte en-tête et lignes.
$returnsListe = $suite->request('GET', '/api/sales/returns?per_page=1', null, 'ADMIN');
$returnsPremierId = (int) ($returnsListe['body']['data'][0]['id'] ?? 0);
$returnsDetail = $returnsPremierId > 0
    ? $suite->request('GET', '/api/sales/returns/' . $returnsPremierId, null, 'ADMIN')
    : ['status' => 0, 'body' => []];
$suite->check(
    'API détail retour : en-tête et lignes exposés à la modale',
    $returnsPremierId > 0
        && $returnsDetail['status'] === 200
        && !empty($returnsDetail['body']['success'])
        && isset($returnsDetail['body']['data']['retour']['reference'])
        && array_key_exists('lignes', $returnsDetail['body']['data'] ?? []),
    'en-tête + lignes',
    'HTTP ' . $returnsDetail['status'] . ' — retour #' . $returnsPremierId
);

// Les transitions affichées dépendent du rôle : le magasinier réceptionne
// (returns.inspect) mais ne traite pas (returns.process) — l'API revérifie.
$returnsMagasinier = $suite->page('/returns', 'WAREHOUSE_OPERATOR');
$suite->check(
    'Page retours : transitions conditionnées par le rôle',
    $returnsMagasinier['status'] === 200
        && str_contains($returnsMagasinier['raw'], 'data-can-receive="1"')
        && str_contains($returnsMagasinier['raw'], 'data-can-process="0"'),
    'réception affichée, traitement masqué',
    'HTTP ' . $returnsMagasinier['status']
);

$returnsRefuses = $suite->page('/returns', 'PURCHASING');
$suite->check(
    'Page retours refusée au rôle Achats',
    $returnsRefuses['status'] === 403,
    'HTTP 403',
    'HTTP ' . $returnsRefuses['status']
);

$tasksPage = $suite->page('/tasks', 'ADMIN');
$suite->check(
    'Page tâches WMS détaillée rendue (blocs + actions)',
    $tasksPage['status'] === 200
        && str_contains($tasksPage['raw'], 'class="task-block"')
        && str_contains($tasksPage['raw'], 'data-wms-action=')
        && str_contains($tasksPage['raw'], 'wms-tasks.js')
        && str_contains($tasksPage['raw'], 'name="csrf-token"'),
    'text/html + blocs de tâches + actions + jeton CSRF',
    'HTTP ' . $tasksPage['status'] . ' — ' . $tasksPage['contentType']
);

$tasksRefusees = $suite->page('/tasks', 'PURCHASING');
$suite->check(
    'Page tâches WMS refusée au rôle Achats',
    $tasksRefusees['status'] === 403,
    'HTTP 403',
    'HTTP ' . $tasksRefusees['status']
);

// =====================================================================
//  JEU DE DÉMONSTRATION DES RÉFÉRENTIELS DE TRAÇABILITÉ
// =====================================================================

$suite->section('Jeu de démonstration : contacts, variantes, numéros de série');

// Ces trois référentiels étaient vides en démonstration : les écrans
// s'ouvraient sur leur état vide et l'API ne renvoyait aucune ligne.
foreach ([
    ['contacts', 'Contacts'],
    ['product_variants', 'Variantes produits'],
    ['serial_numbers', 'Numéros de série'],
] as [$ressource, $libelle]) {
    $compte = $suite->request('GET', '/api/catalog/' . $ressource . '?per_page=1', null, 'ADMIN');
    $total  = (int) ($compte['body']['meta']['total'] ?? 0);
    $suite->check(
        $libelle . ' : référentiel alimenté',
        $compte['status'] === 200 && $total > 0,
        $total . ' enregistrement(s)',
        Suite::errorOf($compte)
    );
}

// Un contact expose l'organisation du tiers, pas son identifiant interne :
// le rattachement polymorphe est résolu côté requête.
$contactsPage = $suite->page('/contacts', 'ADMIN');
$suite->check(
    'Page contacts : nom du tiers et email affichés',
    $contactsPage['status'] === 200
        && str_contains($contactsPage['raw'], 'TechnoVision Distribution')
        && str_contains($contactsPage['raw'], '@f-001-demo.fr'),
    'text/html + organisation + adresse',
    'HTTP ' . $contactsPage['status']
);

// La recherche libre porte aussi sur le nom du tiers rattaché.
$contactsParTiers = $suite->page('/contacts?search=TechnoVision', 'ADMIN');
$suite->check(
    'Page contacts : recherche par nom de tiers',
    $contactsParTiers['status'] === 200
        && str_contains($contactsParTiers['raw'], '@f-001-demo.fr')
        && !str_contains($contactsParTiers['raw'], 'Aucun enregistrement ne correspond'),
    'résultats filtrés',
    'HTTP ' . $contactsParTiers['status']
);

// Chaque variante porte sa référence et son produit parent.
$variantsPage = $suite->page('/product-variants', 'ADMIN');
$suite->check(
    'Page variantes : déclinaisons rattachées au produit parent',
    $variantsPage['status'] === 200
        && str_contains($variantsPage['raw'], 'HOME-FUR-002-NOIR')
        && str_contains($variantsPage['raw'], 'Chaise ergonomique lombaire'),
    'text/html + SKU de variante + produit parent',
    'HTTP ' . $variantsPage['status']
);

// Les unités suivies couvrent tout le cycle de vie.
$serialsEnStock = $suite->request('GET', '/api/catalog/serial_numbers?per_page=1', null, 'ADMIN');
$serialsExpedies = $suite->request('GET', '/api/catalog/serial_numbers?status=SHIPPED&per_page=1', null, 'ADMIN');
$serialsEnStockTotal = (int) ($serialsEnStock['body']['meta']['total'] ?? 0);
$serialsExpediesTotal = (int) ($serialsExpedies['body']['meta']['total'] ?? 0);
$suite->check(
    'Numéros de série : unités en stock et unités expédiées',
    $serialsEnStockTotal > $serialsExpediesTotal && $serialsExpediesTotal > 0,
    $serialsEnStockTotal . ' unité(s) dont ' . $serialsExpediesTotal . ' expédiée(s)',
    Suite::errorOf($serialsEnStock)
);

// Une unité en stock est toujours localisée ; une unité expédiée est datée.
$serialsListe = $suite->request('GET', '/api/catalog/serial_numbers?status=IN_STOCK&per_page=200', null, 'ADMIN');
$serialsSansLieu = 0;
foreach ((array) ($serialsListe['body']['data'] ?? []) as $serie) {
    if (($serie['location_code'] ?? null) === null) {
        $serialsSansLieu++;
    }
}
$suite->check(
    'Numéros de série en stock : emplacement renseigné',
    $serialsListe['status'] === 200 && $serialsSansLieu === 0,
    count((array) ($serialsListe['body']['data'] ?? [])) . ' unité(s) contrôlée(s)',
    $serialsSansLieu . ' unité(s) sans emplacement'
);

$serialCible = $suite->page('/serial-numbers?search=ELEC-INFO-001-SN-', 'ADMIN');
$suite->check(
    'Page numéros de série : recherche d\'un produit tracé',
    $serialCible['status'] === 200
        && str_contains($serialCible['raw'], 'ELEC-INFO-001-SN-')
        && !str_contains($serialCible['raw'], 'Aucun enregistrement ne correspond'),
    'unités du produit trouvées',
    'HTTP ' . $serialCible['status']
);

// =====================================================================
//  RÉFÉRENTIELS : ÉCRITURE DEPUIS L'ÉCRAN
// =====================================================================

$suite->section('Référentiels : écriture depuis l\'écran');

// L'écran publie le formulaire, les actions et le client qui les anime.
$contactsDroits = $suite->page('/contacts', 'ADMIN');
$suite->check(
    'Écran contacts : formulaire et actions exposés au rôle qui écrit',
    $contactsDroits['status'] === 200
        && str_contains($contactsDroits['raw'], 'id="ref-create"')
        && str_contains($contactsDroits['raw'], 'id="ref-form"')
        && str_contains($contactsDroits['raw'], 'data-champ="owner_type"')
        && str_contains($contactsDroits['raw'], 'data-depend-de="owner_type"')
        && str_contains($contactsDroits['raw'], 'id="modal-suppression"')
        && str_contains($contactsDroits['raw'], 'reference-crud.js'),
    'formulaire complet + client de saisie',
    'HTTP ' . $contactsDroits['status']
);

// Un rôle qui lit sans écrire ne reçoit ni bouton ni formulaire : les droits
// sont calculés avec la même carte de permissions que celle de l'API.
// La session de l'analyste a été fermée par le test de déconnexion : on la
// rouvre, sinon les contrôles porteraient sur un visiteur anonyme (401).
$suite->request('POST', '/api/auth/login', [
    'username' => 'analyste',
    'password' => DEMO_PASSWORD,
], 'ANALYST');

$contactsLecture = $suite->page('/contacts', 'ANALYST');
$suite->check(
    'Écran contacts : aucun contrôle d\'écriture pour un rôle en lecture seule',
    $contactsLecture['status'] === 200
        && !str_contains($contactsLecture['raw'], 'id="ref-create"')
        && !str_contains($contactsLecture['raw'], 'data-ref-edit=')
        && !str_contains($contactsLecture['raw'], 'data-ref-delete=')
        && str_contains($contactsLecture['raw'], 'Consultation seule'),
    'consultation seule annoncée',
    'HTTP ' . $contactsLecture['status']
);

$emplacementsStock = $suite->page('/locations', 'STOCK_MANAGER');
$suite->check(
    'Écran emplacements : formulaire d\'écriture pour le responsable stock',
    $emplacementsStock['status'] === 200
        && str_contains($emplacementsStock['raw'], 'data-champ="warehouse_id"')
        && str_contains($emplacementsStock['raw'], 'data-champ="is_pickable"'),
    'sélections de relation et cases à cocher',
    'HTTP ' . $emplacementsStock['status']
);

$scriptSaisie = $suite->page('/assets/js/ui/reference-crud.js', 'ADMIN');
$suite->check(
    'Client de saisie des référentiels servi en JavaScript',
    $scriptSaisie['status'] === 200 && str_contains($scriptSaisie['contentType'], 'javascript'),
    $scriptSaisie['contentType'],
    'HTTP ' . $scriptSaisie['status'] . ' — ' . $scriptSaisie['contentType']
);

// Cycle complet par l'API que l'écran appelle (création, modification,
// suppression). La ressource choisie n'alimente aucun autre parcours :
// les conversions d'unités ne portent ni stock ni commande.
$unites = $suite->request('GET', '/api/catalog/units?per_page=2', null, 'ADMIN');
$uniteDepart = (int) ($unites['body']['data'][0]['id'] ?? 0);
$uniteArrivee = (int) ($unites['body']['data'][1]['id'] ?? 0);

$conversion = $suite->request('POST', '/api/catalog/unit_conversions', [
    'from_unit_id' => $uniteDepart,
    'to_unit_id'   => $uniteArrivee,
    'factor'       => 12.5,
], 'ADMIN');
$conversionId = (int) ($conversion['body']['data']['id'] ?? 0);
$suite->check(
    'Création d\'une conversion d\'unités',
    $conversion['status'] === 201 && $conversionId > 0,
    '#' . $conversionId,
    Suite::errorOf($conversion)
);

// La nouvelle ligne apparaît sur l'écran, avec ses actions.
$conversionsPage = $suite->page('/unit-conversions', 'ADMIN');
$suite->check(
    'Écran des conversions : la ligne créée est listée avec ses actions',
    $conversionsPage['status'] === 200
        && str_contains($conversionsPage['raw'], 'data-ref-edit="' . $conversionId . '"')
        && str_contains($conversionsPage['raw'], 'data-ref-delete="' . $conversionId . '"'),
    'ligne #' . $conversionId . ' présente',
    'HTTP ' . $conversionsPage['status']
);

$modification = $suite->request('PUT', '/api/catalog/unit_conversions/' . $conversionId, [
    'from_unit_id' => $uniteDepart,
    'to_unit_id'   => $uniteArrivee,
    'factor'       => 3.5,
], 'ADMIN');
$relecture = $suite->request('GET', '/api/catalog/unit_conversions/' . $conversionId, null, 'ADMIN');
$suite->check(
    'Modification de la conversion',
    $modification['status'] === 200
        && abs((float) ($relecture['body']['data']['factor'] ?? 0) - 3.5) < 0.0001,
    'facteur 3,5 en base',
    Suite::errorOf($modification)
);

// L'écran masque les boutons d'un rôle en lecture ; l'API doit refuser tout
// autant : masquer n'est pas protéger.
$refusEcriture = $suite->request('POST', '/api/catalog/unit_conversions', [
    'from_unit_id' => $uniteDepart,
    'to_unit_id'   => $uniteArrivee,
    'factor'       => 1,
], 'ANALYST');
$suite->check(
    'Écriture de référentiel refusée au rôle en lecture seule',
    $refusEcriture['status'] === 403,
    'HTTP ' . $refusEcriture['status'],
    Suite::errorOf($refusEcriture)
);

$suppression = $suite->request('DELETE', '/api/catalog/unit_conversions/' . $conversionId, null, 'ADMIN');
$disparue = $suite->request('GET', '/api/catalog/unit_conversions/' . $conversionId, null, 'ADMIN');
$suite->check(
    'Suppression de la conversion',
    $suppression['status'] === 200 && $disparue['status'] === 404,
    'HTTP ' . $suppression['status'] . ' puis 404',
    Suite::errorOf($suppression)
);

// =====================================================================
//  SYNTHÈSE
// =====================================================================

exit($suite->summary());
