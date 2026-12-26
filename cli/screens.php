<?php
declare(strict_types=1);

/**
 * StockMind AI — balayage des écrans HTML.
 *
 * Chaque page métier est déclarée une seule fois (app/routes.php) avec la
 * permission qu'elle exige. Ce script s'appuie sur cette déclaration pour
 * vérifier trois propriétés, sans liste d'écrans à maintenir à la main :
 *
 *   1. sans session, chaque écran répond 401 (aucune page ne fuit) ;
 *   2. avec le rôle ADMIN, chaque écran répond 200 en text/html et n'append
 *      aucune charge JSON d'API après </html> ;
 *   3. pour chaque écran, un rôle qui ne détient PAS la permission requise
 *      reçoit 403 (un échantillon par écran suffit à prouver la garde).
 *
 * Usage :
 *   1. php -S 127.0.0.1:8080 -t public cli/dev-server.php
 *   2. php cli/screens.php [http://127.0.0.1:8080] [--table]
 *
 * Sortie : code 0 si tout passe, 1 sinon (utilisable en CI).
 */

require_once __DIR__ . '/../bootstrap/autoload.php';

use App\Core\Router;

const DEMO_PASSWORD = 'Stockmind2026!';

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

// ---------------------------------------------------------------------------
//  Déclaration des routes réelles
// ---------------------------------------------------------------------------

$router = new Router();
require __DIR__ . '/../app/routes.php';
$routes = $router->routes();

/** Pages publiques ou hors périmètre métier. */
$exclues = [
    '/', '/login', '/register', '/reset-password', '/dev', '/dev/{file}', '/openapi.json',
    // Rapports PDF : documents binaires, couverts par les tests E2E et non par le balayage HTML.
    '/dashboard/stock/pdf', '/dashboard/purchases/pdf',
    '/dashboard/sales/pdf', '/dashboard/analytics/pdf',
];

$screens = [];
foreach ($routes as $route) {
    if ($route['method'] !== 'GET' || str_starts_with($route['pattern'], '/api')) {
        continue;
    }
    if (in_array($route['pattern'], $exclues, true)) {
        continue;
    }
    $screens[] = ['pattern' => $route['pattern'], 'permission' => $route['permission']];
}

// ---------------------------------------------------------------------------
//  Client HTTP minimal (pots de cookies séparés par rôle)
// ---------------------------------------------------------------------------

$cookieDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-screens-' . getmypid();
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

register_shutdown_function(static function () use ($cookieDir): void {
    foreach (glob($cookieDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($cookieDir);
});

/**
 * @param  array<string,mixed>|null $payload
 * @return array{status:int,raw:string,json:array<string,mixed>|null}
 */
$requete = static function (string $method, string $path, ?array $payload = null, ?string $role = null, bool $suivreRedirections = false) use ($baseUrl, $cookieDir): array {
    $ch = curl_init($baseUrl . $path);
    $headers = ['Accept: text/html,application/json', 'X-Requested-With: XMLHttpRequest'];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 30,
    ];

    if ($suivreRedirections) {
        $options[CURLOPT_FOLLOWLOCATION] = true;
        $options[CURLOPT_MAXREDIRS]      = 3;
    }

    if ($role !== null) {
        $jar = $cookieDir . DIRECTORY_SEPARATOR . $role . '.txt';
        $options[CURLOPT_COOKIEJAR]  = $jar;
        $options[CURLOPT_COOKIEFILE] = $jar;
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    $options[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $options);

    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === '' && $error !== '') {
        throw new RuntimeException("Requête {$method} {$path} impossible : {$error}");
    }

    $json = json_decode($raw, true);

    return ['status' => $status, 'raw' => $raw, 'json' => is_array($json) ? $json : null];
};

// ---------------------------------------------------------------------------
//  Connexion des rôles
// ---------------------------------------------------------------------------

$roles = ['ADMIN', 'DIRECTION', 'STOCK_MANAGER', 'WAREHOUSE_OPERATOR', 'PURCHASING', 'SALES', 'ANALYST'];
$permissionsParRole = [];

foreach ($roles as $role) {
    $username = match ($role) {
        'ADMIN'              => 'admin',
        'DIRECTION'          => 'direction',
        'STOCK_MANAGER'      => 'stock',
        'WAREHOUSE_OPERATOR' => 'magasinier',
        'PURCHASING'         => 'achats',
        'SALES'              => 'commercial',
        'ANALYST'            => 'analyste',
    };

    $login = $requete('POST', '/api/auth/login', ['username' => $username, 'password' => DEMO_PASSWORD], $role);
    if ($login['status'] !== 200) {
        fwrite(STDERR, "Connexion {$role} impossible : HTTP {$login['status']}\n");
        exit(1);
    }
    $permissionsParRole[$role] = array_map(
        'strval',
        (array) ($login['json']['data']['permissions'] ?? [])
    );
}

// Identifiants réels pour les routes paramétrées.
$premierId = static function (string $apiPath) use ($requete): int {
    $reponse = $requete('GET', $apiPath, null, 'ADMIN');
    return (int) ($reponse['json']['data'][0]['id'] ?? 0);
};

$substitutions = [
    '/alerts/{id}'          => (string) $premierId('/api/alerts?per_page=1'),
    '/anomalies/{id}'       => (string) $premierId('/api/ai/anomalies?per_page=1'),
    '/products/{id}'        => (string) $premierId('/api/catalog/products?per_page=1'),
    '/suppliers/{id}/score' => (string) $premierId('/api/catalog/suppliers?per_page=1'),
];

// La comparaison exige 2 à 4 identifiants de simulations enregistrées.
$simulations = $requete('GET', '/api/ai/simulations?per_page=4', null, 'ADMIN');
$simulationIds = array_map(
    static fn (array $s): int => (int) $s['id'],
    (array) ($simulations['json']['data'] ?? [])
);

$construireUrl = static function (string $pattern) use ($substitutions, $simulationIds): ?string {
    if ($pattern === '/ai/simulations/compare') {
        return count($simulationIds) >= 2
            ? '/ai/simulations/compare?ids=' . implode(',', array_slice($simulationIds, 0, 2))
            : null;
    }

    if (!str_contains($pattern, '{')) {
        return $pattern;
    }

    $url = $pattern;
    preg_match_all('/\{[a-z]+\}/', $pattern, $m);
    foreach ($m[0] as $placeholder) {
        $id = $substitutions[$pattern] ?? '0';
        $url = str_replace($placeholder, $id, $url);
    }

    return $id !== '0' ? $url : null;
};

// ---------------------------------------------------------------------------
//  Balayage
// ---------------------------------------------------------------------------

$anonymes   = 0;
$adminOk    = 0;
$refusOk    = 0;
$echecs     = [];
$ignores    = [];
$regression = '/<\/html>\s*\{\s*"success"/';
/* Lignes du tableau final : écran, route, permission, rôles testés. */
$rapport = [];

foreach ($screens as $screen) {
    $url = $construireUrl($screen['pattern']);
    if ($url === null) {
        $ignores[] = $screen['pattern'] . ' (identifiant de démonstration indisponible)';
        continue;
    }

    // 1. Visiteur anonyme : 401 attendu.
    $anonyme = $requete('GET', $url);
    if ($anonyme['status'] === 401) {
        $anonymes++;
    } else {
        $echecs[] = sprintf('ANONYME %s → HTTP %d (401 attendu)', $screen['pattern'], $anonyme['status']);
    }

    // 2. ADMIN : 200, HTML complet, pas de JSON d'API collé à la page.
    //    Les alias d'administration (/admin/roles → /roles) sont suivis une
    //    fois : c'est la page canonique qui porte le contrat de rendu.
    $admin = $requete('GET', $url, null, 'ADMIN', true);
    $htmlValide = str_contains($admin['raw'], '</html>')
        && !preg_match($regression, $admin['raw']);

    if ($admin['status'] === 200 && $htmlValide) {
        $adminOk++;
    } else {
        $echecs[] = sprintf('ADMIN %s → HTTP %d%s', $screen['pattern'], $admin['status'], $htmlValide ? '' : ' (HTML incomplet ou JSON appendu)');
    }

    $titre = preg_match('/<title>(.*?)<\/title>/s', $admin['raw'], $tm) === 1
        ? trim(html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))
        : $screen['pattern'];
    $titre = (string) preg_replace('/\s+—\s+StockMind AI$/u', '', $titre);
    $indexRapport = count($rapport);
    $rapport[] = [
        'titre'      => $titre,
        'pattern'    => $screen['pattern'],
        'url'        => $url,
        'permission' => $screen['permission'] ?? '—',
        'anonyme'    => $anonyme['status'],
        'admin'      => $admin['status'],
        'role403'    => null,
        'refus'      => null,
    ];
    // 3. Échantillon 403 : premier rôle ne détenant pas la permission requise.
    $permission = $screen['permission'];
    if ($permission === null) {
        continue;
    }

    $roleSansDroit = null;
    foreach ($permissionsParRole as $role => $permissions) {
        if ($role !== 'ADMIN' && !in_array($permission, $permissions, true)) {
            $roleSansDroit = $role;
            break;
        }
    }

    if ($roleSansDroit === null) {
        continue; // permission détenue par tous : rien à refuser
    }

    $refus = $requete('GET', $url, null, $roleSansDroit);
    if ($refus['status'] === 403) {
        $refusOk++;
    } else {
        $echecs[] = sprintf('403 %s en %s → HTTP %d', $screen['pattern'], $roleSansDroit, $refus['status']);
    }
        $rapport[$indexRapport]['role403'] = $roleSansDroit;
        $rapport[$indexRapport]['refus'] = $refus['status'];
}

// ---------------------------------------------------------------------------
//  Rapport
// ---------------------------------------------------------------------------

$total = count($screens) - count($ignores);

echo "\n" . str_repeat('═', 78) . "\n";
echo "  STOCKMIND AI — BALAYAGE DES ÉCRANS HTML\n";
echo "  Cible : {$baseUrl}\n";
echo str_repeat('═', 78) . "\n\n";
printf("  Écrans balayés            : %d\n", $total);
printf("  Visiteurs anonymes en 401 : %d/%d\n", $anonymes, $total);
printf("  Rendu ADMIN en 200        : %d/%d\n", $adminOk, $total);
printf("  Refus 403 par rôle        : %d\n", $refusOk);

if ($ignores !== []) {
    echo "\n  Ignorés :\n";
    foreach ($ignores as $ignore) {
        echo "    - {$ignore}\n";
    }
}

if (in_array('--table', $argv ?? [], true)) {
    echo "## Tableau final des écrans\n\n";
    echo "| Écran | Route | Permission | Rôles testés | Vérifié |\n";
    echo "|---|---|---|---|---|\n";
    foreach ($rapport as $r) {
        $roles = sprintf('ADMIN (%d), anonyme (%d)', $r['admin'], $r['anonyme']);
        $roles .= $r['role403'] === null
            ? ', aucun refus attendu (permission détenue par les 7 rôles)'
            : sprintf(', %s (%d)', $r['role403'], $r['refus']);
        $verifie = $r['admin'] === 200
            && $r['anonyme'] === 401
            && ($r['role403'] === null || $r['refus'] === 403);
        printf("| %s | `%s` | `%s` | %s | %s |\n", $r['titre'], $r['url'], $r['permission'], $roles, $verifie ? 'oui' : 'NON');
    }
    echo "\n";
}
if ($echecs === []) {
    echo "\n  ✔ Tous les écrans respectent le contrat d'accès et de rendu.\n\n";
    exit(0);
}

echo "\n  ✘ " . count($echecs) . " écart(s) :\n";
foreach ($echecs as $echec) {
    echo "    - {$echec}\n";
}
echo "\n";
exit(1);
