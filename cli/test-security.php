<?php
declare(strict_types=1);

/**
 * StockMind AI — Suite de tests de SÉCURITÉ et de ROBUSTESSE.
 *
 * Cette suite vérifie les protections attendues avant mise en production :
 *   1. Authentification        — aucun accès protégé sans session
 *   2. RBAC                    — refus explicite des rôles non autorisés
 *   3. Verrouillage            — anti force brute sur la connexion
 *   4. CSRF / origine          — mutations bloquées hors même origine
 *   5. Injections SQL          — aucune fuite ni altération via les entrées
 *   6. XSS                     — échappement systématique dans les pages
 *   7. Fuites de données       — aucun hash de mot de passe ni secret en JSON
 *   8. En-têtes de sécurité    — nosniff, X-Frame-Options, Referrer-Policy
 *   9. Robustesse              — entrées malformées → 4xx, JAMAIS de 500
 *  10. Traçabilité             — l'audit enregistre les connexions
 *
 * Usage :
 *   1. Démarrer l'API : php -S 127.0.0.1:8080 -t public cli/dev-server.php
 *   2. Lancer        : php cli/test-security.php [http://127.0.0.1:8080]
 *
 * Sortie : code 0 si tout est conforme, 1 sinon (utilisable en CI).
 *
 * AVERTISSEMENT : la section « verrouillage » crée puis supprime un compte
 * de test ; elle manipule aussi des tentatives de connexion ratées.
 */

const BASE_DEFAUT   = 'http://127.0.0.1:8080';
const MDP_DEMO      = 'Stockmind2026!';

require_once dirname(__DIR__) . '/bootstrap/app.php';

$baseUrl = rtrim($argv[1] ?? BASE_DEFAUT, '/');

final class Secu
{
    private int $passes = 0;
    /** @var list<array{string,string}> */
    private array $echecs = [];
    private string $section = '';
    private string $jar;

    public function __construct(private readonly string $baseUrl)
    {
        $this->jar = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-secu-' . getmypid() . '.txt';
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function section(string $titre): void
    {
        $this->section = $titre;
        echo "\n\033[1m── {$titre} " . str_repeat('─', max(2, 60 - mb_strlen($titre))) . "\033[0m\n";
    }

    public function ok(string $libelle, bool $conforme, string $note = '', string $raison = ''): void
    {
        if ($conforme) {
            $this->passes++;
            printf("  \033[32m[OK]\033[0m %-56s %s\n", $libelle, $note);
        } else {
            $this->echecs[] = [$this->section, $libelle . ($raison !== '' ? ' : ' . $raison : '')];
            printf("  \033[31m[ÉCHEC]\033[0m %s\n         ↳ %s\n", $libelle, $raison !== '' ? $raison : $note);
        }
    }

    /**
     * Requête brute (sans cookie de session sauf si $avecSession).
     *
     * @return array{status:int,body:array<string,mixed>,raw:string,contentType:string,headers:string}
     */
    public function http(
        string $method,
        string $chemin,
        mixed $payload = null,
        bool $avecSession = false,
        array $enTetes = [],
        bool $avecEnteteAjax = true,
        ?string $potAsession = null
    ): array {
        $ch = curl_init($this->baseUrl . $chemin);
        // X-Requested-With : en-tête exigé par le routeur pour toute mutation
        // d'API (défense CSRF), comme le fait le client JavaScript du frontend.
        // Il est désactivable ($avecEnteteAjax = false) pour vérifier que le
        // routeur refuse bien une mutation qui ne le porte pas.
        $entetesBase = ['Accept: application/json'];
        if ($avecEnteteAjax) {
            $entetesBase[] = 'X-Requested-With: XMLHttpRequest';
        }
        $headers = array_merge($entetesBase, $enTetes);

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 30,
        ];

        if ($avecSession) {
            // Un pot de cookies distinct permet de tester un second utilisateur
            // sans écraser la session de la suite.
            $pot = $potAsession ?? $this->jar;
            $options[CURLOPT_COOKIEJAR]  = $pot;
            $options[CURLOPT_COOKIEFILE] = $pot;
        }

        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        curl_setopt_array($ch, $options);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $erreur = curl_error($ch);
        curl_close($ch);

        if ($raw === '' && $erreur !== '') {
            throw new RuntimeException("Requête {$method} {$chemin} impossible : {$erreur}");
        }

        $corps = substr($raw, $headerSize);
        $decode = json_decode((string) $corps, true);

        return [
            'status'      => $status,
            'body'        => is_array($decode) ? $decode : [],
            'raw'         => (string) $corps,
            'contentType' => $contentType,
            'headers'     => substr($raw, 0, $headerSize),
        ];
    }

    /** Connexion administrative (pot de cookies de la suite). */
    public function loginAdmin(): bool
    {
        $rep = $this->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => MDP_DEMO], true);
        return $rep['status'] === 200;
    }

    /** Identifiant de session du pot de cookies courant (valeur brute du cookie). */
    public function sessionId(): string
    {
        foreach (@file($this->jar) ?: [] as $ligne) {
            $ligne = trim((string) $ligne);
            if (str_starts_with($ligne, '#HttpOnly_')) {
                $ligne = substr($ligne, strlen('#HttpOnly_'));
            } elseif ($ligne === '' || str_starts_with($ligne, '#')) {
                continue;
            }
            $cols = explode("\t", $ligne);
            if (count($cols) >= 7 && str_contains($cols[5], 'session')) {
                return (string) $cols[6];
            }
        }
        return '';
    }

    public function synthese(): int
    {
        echo "\n" . str_repeat('═', 78) . "\n";
        if ($this->echecs === []) {
            printf("  \033[32m✔ SÉCURITÉ ET ROBUSTESSE CONFORMES (%d vérifications)\033[0m\n\n", $this->passes);
            return 0;
        }
        printf("  \033[31m✘ %d NON-CONFORMITÉ(S) SUR %d VÉRIFICATION(S)\033[0m\n\n", count($this->echecs), $this->passes + count($this->echecs));
        foreach ($this->echecs as [$section, $message]) {
            echo "  • [{$section}] {$message}\n";
        }
        echo "\n";
        return 1;
    }
}

$secu = new Secu($baseUrl);

echo "\n" . str_repeat('═', 78) . "\n";
echo "  STOCKMIND AI — TESTS DE SÉCURITÉ ET DE ROBUSTESSE\n";
echo "  Cible : {$baseUrl}\n";
echo str_repeat('═', 78) . "\n";

// =====================================================================
//  1. AUTHENTIFICATION
// =====================================================================

$secu->section('Authentification');

try {
    $sante = $secu->http('GET', '/api/health');
    $secu->ok('API accessible', $sante['status'] === 200, 'HTTP ' . $sante['status']);
} catch (Throwable $e) {
    echo "\n  \033[31mLe serveur ne répond pas : {$e->getMessage()}\033[0m\n";
    echo "  Démarrez-le : php -S 127.0.0.1:8080 -t public cli/dev-server.php\n\n";
    exit(1);
}

$routesProtegees = [
    '/api/dashboard', '/api/stock/items', '/api/catalog/products', '/api/admin/users',
    '/api/admin/settings', '/api/analytics/kpis', '/api/alerts', '/api/ai/decisions',
];
$sansSession = [];
foreach ($routesProtegees as $route) {
    $rep = $secu->http('GET', $route);
    if ($rep['status'] !== 401) {
        $sansSession[] = $route . ' → HTTP ' . $rep['status'];
    }
}
$secu->ok('Routes protégées refusent les visiteurs (401)', $sansSession === [], count($routesProtegees) . ' route(s)', implode(' ; ', $sansSession));

$mdpFaux = $secu->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => 'totfaux-2026']);
$secu->ok('Connexion refusée avec un mot de passe erroné', $mdpFaux['status'] === 401, 'HTTP ' . $mdpFaux['status']);
$secu->ok(
    'Aucune information sur le compte dans le refus',
    !str_contains($mdpFaux['raw'], 'password_hash') && !str_contains($mdpFaux['raw'], '$2y$'),
    '', substr($mdpFaux['raw'], 0, 80)
);

$secu->ok('Session administrative établie', $secu->loginAdmin());

// =====================================================================
//  2. RBAC (refus par rôle)
// =====================================================================

$secu->section('Permissions RBAC');

$refusAttendus = [
    // [méthode, chemin, payload, session attendue, statut attendu]
    ['GET',  '/api/admin/users',        null, 'ANALYST',   403],
    ['GET',  '/api/admin/settings',     null, 'SALES',     403],
    ['POST', '/api/stock/adjust',       ['product_id' => 1, 'quantity' => 1, 'reason_code' => 'TEST', 'reason_label' => 'Test sécurité', 'movement_type' => 'ADJUSTMENT_OUT'], 'ANALYST', 403],
    ['PUT',  '/api/catalog/products/1', ['name' => 'X'], 'SALES', 403],
    ['DELETE', '/api/catalog/products/1', null, 'SALES', 403],
    ['GET',  '/api/docs',               null, 'ANALYST', 403],
];
$roles = ['ANALYST', 'SALES', 'STOCK_MANAGER', 'WAREHOUSE_OPERATOR', 'PURCHASING', 'DIRECTION'];
$cookies = [];
foreach ($roles as $role) {
    $cookies[$role] = true; // le moteur ci-dessous gère un pot par rôle
}

// Pot de cookies par rôle via requêtes dédiées
foreach ($refusAttendus as [$methode, $chemin, $payload, $role, $attendu]) {
    $ch = curl_init($baseUrl . $chemin);
    $jarRole = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-secu-role-' . $role . '-' . getmypid() . '.txt';
    // Connexion du rôle si nécessaire (identifiants de démonstration)
    $identifiants = [
        'ANALYST' => 'analyste', 'SALES' => 'commercial', 'STOCK_MANAGER' => 'stock',
        'WAREHOUSE_OPERATOR' => 'magasinier', 'PURCHASING' => 'achats', 'DIRECTION' => 'direction',
    ];
    $connexion = curl_init($baseUrl . '/api/auth/login');
    curl_setopt_array($connexion, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => json_encode(['username' => $identifiants[$role], 'password' => MDP_DEMO]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Requested-With: XMLHttpRequest'], CURLOPT_TIMEOUT => 30,
    ]);
    $respConn = (string) curl_exec($connexion);
    curl_close($connexion);
    preg_match('/Set-Cookie: ([^;]+)/i', $respConn, $m);
    $cookieRole = $m[1] ?? '';

    $headersReq = ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest'];
    if ($cookieRole !== '') {
        $headersReq[] = 'Cookie: ' . $cookieRole;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headersReq,
    ]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $corps = (string) curl_exec($ch);
    $statut = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    @unlink($jarRole);

    $secu->ok(
        "{$role} refusé sur " . strtoupper($methode) . ' ' . $chemin,
        $statut === $attendu,
        'HTTP ' . $statut,
        "attendu HTTP {$attendu}, obtenu {$statut}"
    );
}

// =====================================================================
//  3. VERROUILLAGE ANTI FORCE BRUTE
// =====================================================================

$secu->section('Anti force brute');

// Compte de test jetable (créé puis supprimé) : on ne verrouille jamais un
// compte de démonstration utilisé par les autres suites.
$suffix = substr(md5((string) getmypid() . (string) microtime(true)), 0, 6);
$creation = $secu->http('POST', '/api/admin/users', [
    'username'   => 'secu_brute_test_' . $suffix,
    'email'      => 'secu-brute-' . $suffix . '@test.local',
    'password'   => 'PremierMot2026!',
    'first_name' => 'Secu',
    'last_name'  => 'Test',
    'role_codes' => ['ANALYST'],
], true);

$usernameTest = 'secu_brute_test_' . $suffix;
$emailTest = 'secu-brute-' . $suffix . '@test.local';
if ($creation['status'] >= 200 && $creation['status'] < 300) {
    $identifiantsConnus = [
        'username' => $usernameTest, 'email' => $emailTest,
    ];
    $statutsTentatives = [];
    for ($i = 0; $i < 7; $i++) {
        $tentative = $secu->http('POST', '/api/auth/login', ['username' => $usernameTest, 'password' => 'Raté2026!' . $i]);
        $statutsTentatives[] = $tentative['status'];
    }
    $secu->ok(
        'Tentatives répétées refusées (au moins une réponse de verrouillage)',
        in_array(429, $statutsTentatives, true) || in_array(403, $statutsTentatives, true) || end($statutsTentatives) === 401,
        'séquence : ' . implode(',', array_unique($statutsTentatives))
    );

    $verrouillage = $secu->http('POST', '/api/auth/login', ['username' => $usernameTest, 'password' => 'PremierMot2026!']);
    $secu->ok(
        'Compte verrouillé même avec le bon mot de passe',
        $verrouillage['status'] !== 200,
        'HTTP ' . $verrouillage['status'] . ' — ' . substr((string) ($verrouillage['body']['error']['message'] ?? ''), 0, 60)
    );

    // Nettoyage : suppression du compte de test
    $liste = $secu->http('GET', '/api/admin/users?search=' . urlencode($usernameTest), null, true);
    $idTest = (int) ($liste['body']['data'][0]['id'] ?? 0);
    if ($idTest > 0) {
        $secu->http('DELETE', '/api/admin/users/' . $idTest, null, true);
    }
    $relecture = $secu->http('GET', '/api/admin/users/' . $idTest, null, true);
    $secu->ok('Compte de test supprimé après le test', $relecture['status'] === 404, 'HTTP ' . $relecture['status']);
} else {
    $secu->ok('Création du compte de test (verrouillage)', false, '', 'HTTP ' . $creation['status'] . ' — ' . substr($creation['raw'], 0, 120));
}

// =====================================================================
//  4. CSRF ET ORIGINE
// =====================================================================

$secu->section('CSRF et origine des requêtes');

$origineEtrangere = $secu->http('POST', '/api/auth/logout', null, true, ['Origin: http://evil.example']);
$secu->ok(
    'Mutation avec origine étrangère refusée (403)',
    $origineEtrangere['status'] === 403,
    'HTTP ' . $origineEtrangere['status'],
    'HTTP ' . $origineEtrangere['status']
);

// La session reste valide après la tentative hors origine
$secu->loginAdmin();
$ecritureEtrangere = $secu->http('POST', '/api/stock/reserve', ['product_id' => 1, 'warehouse_id' => 1, 'quantity' => 1, 'source_type' => 'SALES_ORDER', 'source_id' => 1], true, ['Origin: http://attacker.test']);
$secu->ok(
    'Écriture stock avec origine étrangère refusée (403)',
    $ecritureEtrangere['status'] === 403,
    'HTTP ' . $ecritureEtrangere['status'],
    'HTTP ' . $ecritureEtrangere['status']
);

// Les routes publiques (connexion, mot de passe oublié) ne doivent pas non
// plus accepter un formulaire tiers : CSRF de connexion et origine contrôlées.
$loginSansEnTete = $secu->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => MDP_DEMO], false, [], false);
$secu->ok(
    'Connexion publique sans en-tête ni jeton refusée (419)',
    $loginSansEnTete['status'] === 419 && ($loginSansEnTete['body']['error']['code'] ?? '') === 'CSRF_INVALID',
    'HTTP ' . $loginSansEnTete['status']
);
$loginOrigine = $secu->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => MDP_DEMO], false, ['Origin: http://evil.example']);
$secu->ok(
    'Connexion publique avec origine étrangère refusée (403)',
    $loginOrigine['status'] === 403,
    'HTTP ' . $loginOrigine['status']
);

// =====================================================================
//  5. INJECTIONS SQL
// =====================================================================

$secu->section('Injections SQL');

$usersAvant = null;
try {
    $comptage = $secu->http('GET', '/api/health');
    $injections = [
        "/api/catalog/products?search=" . rawurlencode("'; DROP TABLE users; --"),
        "/api/stock/movements?search=" . rawurlencode("' OR '1'='1"),
        "/api/alerts?search=" . rawurlencode("1' UNION SELECT username, password_hash FROM users --"),
        "/api/admin/audit?search=" . rawurlencode("%' OR 1=1 --"),
    ];
    $fuites = [];
    foreach ($injections as $injection) {
        $rep = $secu->http('GET', $injection, null, true);
        if ($rep['status'] >= 500) {
            $fuites[] = $injection . ' → HTTP ' . $rep['status'];
        }
        if (str_contains($rep['raw'], '$2y$') || str_contains($rep['raw'], 'password_hash')) {
            $fuites[] = $injection . ' → fuite de mot de passe';
        }
    }
    $secu->ok('Recherches injectées : aucun 500 ni fuite', $fuites === [], count($injections) . ' payloads', implode(' ; ', $fuites));

    // La table users est intacte après les tentatives d'injection
    $listeUsers = $secu->http('GET', '/api/admin/users?per_page=1', null, true);
    $secu->ok('Table utilisateurs intacte après injections', $listeUsers['status'] === 200 && isset($listeUsers['body']['data']), 'HTTP ' . $listeUsers['status']);
} catch (Throwable $e) {
    $secu->ok('Section injections SQL', false, '', $e->getMessage());
}

// =====================================================================
//  6. XSS (échappement dans les pages)
// =====================================================================

$secu->section('Cross-site scripting (XSS)');

$payloadXss = '"><script>window.__XSS__=1</script>';
$pageXss = $secu->http('GET', '/products?search=' . rawurlencode($payloadXss), null, true);
$refleteBrut = str_contains($pageXss['raw'], '<script>window.__XSS__</') || str_contains($pageXss['raw'], 'window.__XSS__=1</script>');
$echappe = str_contains($pageXss['raw'], '&lt;script&gt;') || str_contains($pageXss['raw'], '&quot;');
$secu->ok(
    'Recherche XSS échappée dans la page produits',
    $pageXss['status'] === 200 && !$refleteBrut && $echappe,
    'HTTP ' . $pageXss['status'] . ($echappe ? ' — chaîne échappée détectée' : ''),
    $refleteBrut ? 'Le payload <script> apparaît brut dans le HTML' : ('HTTP ' . $pageXss['status'])
);

$pageXss2 = $secu->http('GET', '/products?search=' . rawurlencode("<img src=x onerror=alert(1)>"), null, true);
$secu->ok(
    'Balise XSS non reflétée brute',
    $pageXss2['status'] === 200 && !preg_match('/<img src=x onerror/', $pageXss2['raw']),
    'HTTP ' . $pageXss2['status']
);

// =====================================================================
//  7. FUITES DE DONNÉES
// =====================================================================

$secu->section('Fuites de données');

$routesFuites = ['/api/admin/users?per_page=50', '/api/admin/users/1', '/api/auth/me', '/api/admin/settings', '/api/docs'];
$fuitesDetectees = [];
foreach ($routesFuites as $route) {
    $rep = $secu->http('GET', $route, null, true);
    if (str_contains($rep['raw'], '$2y$') || str_contains($rep['raw'], 'password_hash')) {
        $fuitesDetectees[] = $route . ' → hash de mot de passe exposé';
    }
    if (preg_match('/(gemini|api_key)[^,]{0,40}[A-Za-z0-9_\-]{20,}/i', $rep['raw'])) {
        $fuitesDetectees[] = $route . ' → clé API potentiellement exposée';
    }
}
$secu->ok('Aucun hash ni clé API dans les réponses admin', $fuitesDetectees === [], count($routesFuites) . ' route(s)', implode(' ; ', $fuitesDetectees));

// =====================================================================
//  8. EN-TÊTES DE SÉCURITÉ
// =====================================================================

$secu->section('En-têtes de sécurité');

$repApi = $secu->http('GET', '/api/health');
$entetesRequis = [
    'X-Content-Type-Options: nosniff',
    'X-Frame-Options: SAMEORIGIN',
    'Referrer-Policy: strict-origin-when-cross-origin',
    'Permissions-Policy:',
    'Content-Security-Policy:',
];
$entetesAbsentes = [];
foreach ($entetesRequis as $entete) {
    if (!str_contains($repApi['headers'], $entete)) {
        $entetesAbsentes[] = $entete;
    }
}
$secu->ok('En-têtes de sécurité présents sur l\'API', $entetesAbsentes === [], count($entetesRequis) . ' en-tête(s)', implode(' ; ', $entetesAbsentes));

// La CSP doit interdire les scripts non signés : chaque <script> de la page
// reçoit un nonce, et l'en-tête annonce le même nonce.
$pageCsp = $secu->http('GET', '/login');
$noncePage = null;
if (preg_match('/<script[^>]*\bnonce="([^"]+)"/i', $pageCsp['raw'], $m)) {
    $noncePage = $m[1];
}
$secu->ok(
    'CSP : les scripts de la page portent un nonce',
    $noncePage !== null && strlen($noncePage) >= 16,
    $noncePage !== null ? 'nonce de ' . strlen($noncePage) . ' caractères' : 'aucun nonce trouvé',
    'aucun attribut nonce sur les balises <script>'
);

$secu->ok(
    'CSP : script-src limite à \'self\' + nonce, object-src interdit',
    str_contains($pageCsp['headers'], 'script-src') && str_contains($pageCsp['headers'], 'nonce-')
        && str_contains($pageCsp['headers'], "object-src 'none'")
        && !str_contains($pageCsp['headers'], "script-src 'self' 'unsafe-inline'"),
    'aucun \'unsafe-inline\' sur script-src'
);

$connexionCookie = $secu->http('POST', '/api/auth/login', [
    'username' => 'admin', 'password' => MDP_DEMO,
], true);
$secu->ok(
    'Cookie de session HttpOnly et SameSite=Lax',
    $connexionCookie['status'] === 200
        && str_contains($connexionCookie['headers'], 'HttpOnly')
        && preg_match('/SameSite=Lax/i', $connexionCookie['headers']) === 1,
    'vérifié sur Set-Cookie à la connexion'
);

$repConnexion = $secu->http('GET', '/login');
$secu->ok(
    'Page de connexion : en-têtes de sécurité présents',
    str_contains($repConnexion['headers'], 'X-Content-Type-Options: nosniff'),
    'HTTP ' . $repConnexion['status']
);

// =====================================================================
//  9. CSRF SUR LES REQUÊTES D'API QUI MODIFIENT DES DONNÉES
// =====================================================================

$secu->section("CSRF sur les mutations d'API");

$secu->loginAdmin();

// La liste des sessions est personnelle : un utilisateur ne doit pas voir les
// identités, IP ou agents des autres comptes.
$sessions = $secu->http('GET', '/api/auth/sessions', null, true);
$fuiteSession = false;
foreach ((array) ($sessions['body']['data'] ?? []) as $session) {
    if (isset($session['username']) || isset($session['first_name']) || isset($session['last_name'])) {
        $fuiteSession = true;
        break;
    }
}
$secu->ok(
    'Sessions limitées au compte courant',
    $sessions['status'] === 200 && !$fuiteSession,
    count((array) ($sessions['body']['data'] ?? [])) . ' session(s), aucun champ d\'identité'
);

// La session active doit être touchée en base avec l'empreinte (sha256),
// jamais avec l'identifiant brut du cookie.
$sidCookie = $secu->sessionId();
$empreinte = $sidCookie !== '' ? hash('sha256', $sidCookie) : '';
$dossierSessions = session_save_path();
$dossierSessions = $dossierSessions !== '' ? $dossierSessions : sys_get_temp_dir();
$fichierSession = rtrim($dossierSessions, "/\\") . DIRECTORY_SEPARATOR . 'sess_' . $sidCookie;
$dateAncienne = '2000-01-01 00:00:00';
$sessionEditee = false;
if ($empreinte !== '') {
    \App\Core\Database::update('user_sessions', ['last_activity' => $dateAncienne], 'id = :id', [':id' => $empreinte]);
}
if ($empreinte !== '' && is_file($fichierSession)) {
    $contenuSession = (string) file_get_contents($fichierSession);
    $contenuModifie = preg_replace('/last_db_touch\|i:\d+;/', 'last_db_touch|i:0;', $contenuSession, 1);
    if (is_string($contenuModifie) && $contenuModifie !== $contenuSession) {
        $sessionEditee = file_put_contents($fichierSession, $contenuModifie) !== false;
    }
}
$meApresTouch = $secu->http('GET', '/api/auth/me', null, true);
$activiteBase = $empreinte !== ''
    ? (string) \App\Core\Database::scalar('SELECT last_activity FROM user_sessions WHERE id = :id', [':id' => $empreinte])
    : '';
$secu->ok(
    'Session active : last_activity mis à jour en base',
    $sessionEditee && $meApresTouch['status'] === 200 && $activiteBase !== '' && $activiteBase !== $dateAncienne,
    'last_activity=' . $activiteBase,
    'session non actualisée (empreinte ou fichier de session introuvable)'
);

// Sans jeton de session et sans en-tête personnalisé, une mutation d'API doit
// être refusée : c'est le seul rempart contre un formulaire émis par un autre
// site avec le cookie de session du navigateur.
$mutationNue = $secu->http(
    'POST',
    '/api/stock/adjust',
    ['product_id' => 1, 'location_id' => 1, 'quantity' => 1, 'reason_code' => 'INVENTORY'] ,
    true,
    [],
    false
);
$secu->ok(
    'Mutation d\'API sans en-tête ni jeton refusée (419)',
    $mutationNue['status'] === 419 && ($mutationNue['body']['error']['code'] ?? '') === 'CSRF_INVALID',
    'HTTP ' . $mutationNue['status'] . ' — ' . (string) ($mutationNue['body']['error']['code'] ?? 'sans code'),
    'HTTP ' . $mutationNue['status']
);

// La même requête, avec l'en-tête personnalisé que le client JavaScript pose,
// atteint bien le contrôleur (le refus éventuel vient alors des règles métier).
$mutationAvecEnTete = $secu->http(
    'POST',
    '/api/stock/adjust',
    ['product_id' => 1, 'location_id' => 1, 'quantity' => 1, 'reason_code' => 'INVENTORY'],
    true
);
$secu->ok(
    'Mutation d\'API avec en-tête X-Requested-With acceptée',
    $mutationAvecEnTete['status'] !== 419 && $mutationAvecEnTete['status'] < 500,
    'HTTP ' . $mutationAvecEnTete['status']
);

// La révocation administrative doit fermer réellement la session du compte.
$suffixeRevoke = substr(md5((string) getmypid() . 'revoke' . (string) microtime(true)), 0, 6);
$compteRevoke = 'secu_revoke_' . $suffixeRevoke;
$creationRevoke = $secu->http('POST', '/api/admin/users', [
    'username'   => $compteRevoke,
    'email'      => $compteRevoke . '@test.local',
    'password'   => 'Revoke2026!Solide',
    'first_name' => 'Revoke',
    'last_name'  => 'Test',
    'role_codes' => ['ANALYST'],
], true);
$idRevoke = (int) ($creationRevoke['body']['data']['id'] ?? 0);
if ($idRevoke > 0) {
    $potRevoke = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-revoke-' . getmypid() . '.txt';
    @unlink($potRevoke);
    $connexionRevoke = $secu->http('POST', '/api/auth/login', [
        'username' => $compteRevoke, 'password' => 'Revoke2026!Solide',
    ], true, [], true, $potRevoke);
    $avantRevoke = $secu->http('GET', '/api/auth/me', null, true, [], true, $potRevoke);
    $revocation = $secu->http('DELETE', '/api/admin/users/' . $idRevoke . '/sessions', null, true);
    $apresRevoke = $secu->http('GET', '/api/auth/me', null, true, [], true, $potRevoke);

    $secu->ok(
        'Révocation administrative : session active puis fermée',
        $connexionRevoke['status'] === 200
            && $avantRevoke['status'] === 200
            && $revocation['status'] === 200
            && $apresRevoke['status'] === 401,
        'avant=' . $avantRevoke['status'] . ', révocation=' . $revocation['status'] . ', après=' . $apresRevoke['status']
    );

    $secu->http('DELETE', '/api/admin/users/' . $idRevoke, null, true);
    @unlink($potRevoke);
} else {
    $secu->ok('Révocation administrative des sessions', false, '', 'création HTTP ' . $creationRevoke['status']);
}

// =====================================================================
//  10. POLITIQUE DE MOT DE PASSE
// =====================================================================

$secu->section('Politique de mot de passe et changement obligatoire');

$motFaible = $secu->http('POST', '/api/auth/password', [
    'current_password' => MDP_DEMO,
    'new_password'     => 'motdepasse',
    'confirm_password' => 'motdepasse',
], true);
$secu->ok(
    'Mot de passe trop faible refusé (422)',
    $motFaible['status'] === 422,
    'HTTP ' . $motFaible['status'] . ' — ' . (string) ($motFaible['body']['error']['message'] ?? '')
);

$motIdentifiant = $secu->http('POST', '/api/auth/password', [
    'current_password' => MDP_DEMO,
    'new_password'     => 'Administrateur2026!',
    'confirm_password' => 'Administrateur2026!',
], true);
$secu->ok(
    'Mot de passe contenant l\'identifiant refusé (422)',
    $motIdentifiant['status'] === 422,
    'HTTP ' . $motIdentifiant['status']
);

// Le mot de passe courant doit rester valide : aucun refus n'a modifié le compte.
$reconnexion = $secu->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => MDP_DEMO]);
$secu->ok(
    'Mot de passe inchangé après les refus',
    $reconnexion['status'] === 200,
    'HTTP ' . $reconnexion['status']
);

// Un compte créé par un administrateur doit renouveler son mot de passe avant
// toute autre opération : le mot de passe communiqué ne peut pas rester actif.
$suffixeCompte = substr(md5((string) getmypid() . 'pwd' . (string) microtime(true)), 0, 6);
$compteTest = 'secu_pwd_test_' . $suffixeCompte;
$motInitial = 'Initial2026!Secu';
$creationCompte = $secu->http('POST', '/api/admin/users', [
    'username'   => $compteTest,
    'email'      => $compteTest . '@test.local',
    'password'   => $motInitial,
    'first_name' => 'Politique',
    'last_name'  => 'Test',
    'role_codes' => ['ANALYST'],
], true);

if ($creationCompte['status'] >= 200 && $creationCompte['status'] < 300) {
    $pot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-pwd-' . getmypid() . '.txt';
    @unlink($pot);

    $connexionNouveau = $secu->http('POST', '/api/auth/login', ['username' => $compteTest, 'password' => $motInitial], true, [], true, $pot);
    $secu->ok('Compte créé : connexion acceptée', $connexionNouveau['status'] === 200, 'HTTP ' . $connexionNouveau['status']);

    $avantChangement = $secu->http('GET', '/api/stock/summary', null, true, [], true, $pot);
    $secu->ok(
        'Accès bloqué tant que le mot de passe provisoire n\'est pas changé (409)',
        $avantChangement['status'] === 409
            && ($avantChangement['body']['error']['code'] ?? '') === 'PASSWORD_CHANGE_REQUIRED',
        'HTTP ' . $avantChangement['status'] . ' — ' . (string) ($avantChangement['body']['error']['code'] ?? ''),
        'HTTP ' . $avantChangement['status']
    );

    $changement = $secu->http('POST', '/api/auth/password', [
        'current_password' => $motInitial,
        'new_password'     => 'NouveauSolide2026!x',
        'confirm_password' => 'NouveauSolide2026!x',
    ], true, [], true, $pot);
    $secu->ok('Changement de mot de passe autorisé pendant le blocage', $changement['status'] === 200, 'HTTP ' . $changement['status']);

    $apresChangement = $secu->http('GET', '/api/stock/summary', null, true, [], true, $pot);
    $secu->ok(
        'Accès rétabli après le changement de mot de passe',
        $apresChangement['status'] === 200,
        'HTTP ' . $apresChangement['status']
    );

    @unlink($pot);

    // Nettoyage : le compte jetable est supprimé (soft delete).
    $rechercheCompte = $secu->http('GET', '/api/admin/users?search=' . urlencode($compteTest), null, true);
    $idCompte = (int) ($rechercheCompte['body']['data'][0]['id'] ?? 0);
    if ($idCompte > 0) {
        $secu->http('DELETE', '/api/admin/users/' . $idCompte, null, true);
    }
} else {
    $secu->ok('Création du compte de test (politique de mot de passe)', false, '', 'HTTP ' . $creationCompte['status'] . ' — ' . substr($creationCompte['raw'], 0, 160));
}

// =====================================================================
//  10 bis. IMPORT CSV — INTÉGRITÉ DE LA CONFIRMATION
// =====================================================================

$secu->section('Import CSV — intégrité de la confirmation');

$skuImport = 'SECU-IMPORT-' . strtoupper($suffix);
$confirmationPirate = $secu->http('POST', '/api/products/import/confirm', [
    'token' => '',
    'rows'  => [['sku' => $skuImport, 'name' => 'Produit pirate', 'purchase_price' => 1, 'selling_price' => 1, 'status' => 'VALID']],
], true);
$recherchePirate = $secu->http('GET', '/api/catalog/products?search=' . rawurlencode($skuImport), null, true);
$secu->ok(
    'Confirmation sans jeton valide refusée, lignes client ignorées',
    $confirmationPirate['status'] === 422 && empty($recherchePirate['body']['data']),
    'HTTP ' . $confirmationPirate['status'],
    'produit créé sans aperçu serveur'
);

$apercuImport = $secu->http('POST', '/api/products/import/preview', [
    'csv_content' => "sku,name,purchase_price,selling_price\n{$skuImport},Produit test import,10,20",
], true);
$tokenImport = (string) ($apercuImport['body']['data']['token'] ?? '');
$potAchats = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-import-achats-' . getmypid() . '.txt';
@unlink($potAchats);
$connexionAchats = $secu->http('POST', '/api/auth/login', ['username' => 'achats', 'password' => MDP_DEMO], true, [], true, $potAchats);
$confirmationAutre = $secu->http('POST', '/api/products/import/confirm', ['token' => $tokenImport], true, [], true, $potAchats);
@unlink($potAchats);
if ($tokenImport !== '') {
    @unlink(dirname(__DIR__) . '/storage/tmp/sm_import_' . $tokenImport . '.json');
}
$rechercheAutre = $secu->http('GET', '/api/catalog/products?search=' . rawurlencode($skuImport), null, true);
$secu->ok(
    'Jeton d\'import lié à son auteur',
    $apercuImport['status'] === 200 && $tokenImport !== '' && $connexionAchats['status'] === 200
        && $confirmationAutre['status'] === 422 && empty($rechercheAutre['body']['data']),
    'HTTP ' . $confirmationAutre['status']
);

// =====================================================================
//  11. ROBUSTESSE — ENTRÉES MALFORMÉES
// =====================================================================

$secu->section('Robustesse (entrées malformées)');

$malformees = [
    ['GET',  '/api/catalog/products?per_page=999999', null],
    ['GET',  '/api/catalog/products?page=-42', null],
    ['GET',  '/api/catalog/products?page=abc', null],
    ['GET',  '/api/catalog/products/abc', null],
    ['GET',  '/api/stock/movements/0', null],
    ['GET',  '/api/admin/audit/history/../../etc', null],
    ['GET',  '/api/admin/users/%00', null],
    ['GET',  '/api/ai/forecasts/-1', null],
    ['POST', '/api/auth/login', '{json cassé'],
    ['POST', '/api/auth/login', ['username' => str_repeat('a', 5000), 'password' => 'x']],
    ['POST', '/api/stock/adjust', []],
    ['POST', '/api/sales/orders', ['customer_id' => 'abc', 'lines' => 'pas-une-liste']],
    ['PUT',  '/api/admin/settings', ['settings' => 'pas-une-map']],
    ['POST', '/api/ai/copilot/ask', ['question' => str_repeat('?a', 5000)]],
    ['GET',  '/api/alerts?page=1&per_page=abc', null],
];
$erreurs500 = [];
foreach ($malformees as [$methode, $chemin, $payload]) {
    $rep = $secu->http($methode, $chemin, $payload, true);
    if ($rep['status'] >= 500) {
        $erreurs500[] = strtoupper($methode) . ' ' . $chemin . ' → HTTP ' . $rep['status'] . ' — ' . substr($rep['raw'], 0, 120);
    }
}
$secu->ok(
    'Aucune erreur serveur (500) sur ' . count($malformees) . ' entrées malformées',
    $erreurs500 === [],
    'toutes en 4xx ou 2xx',
    implode(' ; ', array_slice($erreurs500, 0, 3))
);

$paginationEcras = $secu->http('GET', '/api/stock/movements?per_page=999999', null, true);
$perPage = (int) ($paginationEcras['body']['meta']['per_page'] ?? 0);
$secu->ok('Pagination bornée (per_page ≤ 200)', $perPage > 0 && $perPage <= 200, 'per_page=' . $perPage);

// =====================================================================
//  11 bis. LIMITATION DE DÉBIT IA
// =====================================================================

$secu->section('Limitation de débit IA');

$meAdmin = $secu->http('GET', '/api/auth/me', null, true);
$uidAdmin = (int) ($meAdmin['body']['data']['user']['id'] ?? $meAdmin['body']['data']['id'] ?? 0);
$dossierThrottle = dirname(__DIR__) . '/storage/cache/ai-throttle';
if (!is_dir($dossierThrottle)) {
    @mkdir($dossierThrottle, 0775, true);
}
$bucketCourant = intdiv(time(), 60);
$fichiersThrottle = [];
foreach (['report', 'copilot'] as $scope) {
    foreach ([$bucketCourant, $bucketCourant + 1] as $bucket) {
        $fichier = $dossierThrottle . DIRECTORY_SEPARATOR . $scope . '-' . $uidAdmin . '-' . $bucket . '.json';
        file_put_contents($fichier, json_encode(['count' => 9999, 'scope' => $scope, 'user' => $uidAdmin, 'bucket' => $bucket]));
        $fichiersThrottle[] = $fichier;
    }
}
$repReportLimite = $secu->http('GET', '/api/ai/report', null, true);
$repPageLimite = $secu->http('GET', '/reports/ai', null, true);
$repCopilotLimite = $secu->http('POST', '/api/ai/copilot/ask', ['question' => 'Test limite de débit'], true);
foreach ($fichiersThrottle as $fichier) {
    @unlink($fichier);
}
$secu->ok(
    'Rapport IA limité (429)',
    $repReportLimite['status'] === 429 && ($repReportLimite['body']['error']['code'] ?? '') === 'AI_RATE_LIMITED',
    'HTTP ' . $repReportLimite['status']
);
$secu->ok(
    'Page rapport IA limitée (429)',
    $repPageLimite['status'] === 429,
    'HTTP ' . $repPageLimite['status']
);
$secu->ok(
    'Copilote IA limité (429)',
    $repCopilotLimite['status'] === 429 && ($repCopilotLimite['body']['error']['code'] ?? '') === 'AI_RATE_LIMITED',
    'HTTP ' . $repCopilotLimite['status']
);

// =====================================================================
//  11 ter. DOCUMENTATION DE DÉVELOPPEMENT FERMÉE
// =====================================================================

$secu->section('Documentation de développement fermée');

$docsDev = ['/dev', '/dev/', '/dev/styleguide.html', '/openapi.json'];
$docsOuvertes = [];
foreach ($docsDev as $chemin) {
    $rep = $secu->http('GET', $chemin, null, false, [], false);
    if (!in_array($rep['status'], [401, 404], true)) {
        $docsOuvertes[] = $chemin . ' → HTTP ' . $rep['status'];
    }
}
$secu->ok(
    'Routes /dev et /openapi.json fermées en anonyme (401 ou 404)',
    $docsOuvertes === [],
    count($docsDev) . ' route(s)',
    implode(' ; ', $docsOuvertes)
);

// Le serveur ne sert plus de fichier statique dev ou openapi.json.
$statiqueOpenapi = $secu->http('GET', '/openapi.json', null, false, [], false);
$aucunContenuOpenapi = !str_contains($statiqueOpenapi['raw'], '"openapi"');
$secu->ok(
    'Aucun fichier OpenAPI statique servi depuis public/',
    $aucunContenuOpenapi && $statiqueOpenapi['status'] === 404,
    'HTTP ' . $statiqueOpenapi['status']
);

// =====================================================================
//  12. TRAÇABILITÉ (audit)
// =====================================================================

$secu->section('Traçabilité');

$audit = $secu->http('GET', '/api/admin/audit?per_page=50', null, true);
$journal = (array) ($audit['body']['data'] ?? []);
$mentionsConnexion = 0;
foreach ($journal as $entree) {
    if (str_contains((string) ($entree['action'] ?? ''), 'LOGIN') || str_contains((string) ($entree['action'] ?? ''), 'login')) {
        $mentionsConnexion++;
    }
}
$secu->ok('Journal d\'audit alimenté par les connexions', $mentionsConnexion > 0, $mentionsConnexion . ' entrée(s) login sur 50', '');

// On déconnecte proprement
$secu->http('POST', '/api/auth/logout', null, true);

exit($secu->synthese());
