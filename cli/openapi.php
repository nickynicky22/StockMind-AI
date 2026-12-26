<?php
declare(strict_types=1);

/**
 * StockMind AI — génération de la spécification OpenAPI 3.0 de l'API REST.
 *
 * La spécification est construite À PARTIR DU ROUTEUR RÉEL : ce sont les mêmes
 * routes, les mêmes permissions et les mêmes chemins que ceux servis en
 * production. Aucun document n'est maintenu à la main, donc aucun risque de
 * divergence entre la documentation et le code.
 *
 * Usage :
 *   php cli/openapi.php                          # affiche le JSON sur la sortie standard
 *   php cli/openapi.php --out=documentation/openapi.json
 *   php cli/openapi.php --out=/tmp/openapi.json --check   # échoue si la spec est vide
 *
 * Sortie : code 0 en succès, 1 si --check et que la spécification est incomplète.
 */

use App\Core\Config;
use App\Core\Router;

require_once __DIR__ . '/../bootstrap/autoload.php';

Config::load(__DIR__ . '/../.env');

$options = array_slice($argv ?? [], 1);
$sortie = null;
$controle = false;

foreach ($options as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $sortie = substr($arg, 6);
    }
    if ($arg === '--check') {
        $controle = true;
    }
}

// =====================================================================
//  1. Collecte des routes réelles
// =====================================================================

$router = new Router();
require __DIR__ . '/../app/routes.php';

$routes = $router->routes();

/** @var array<string,array<string,mixed>> $chemins */
$chemins = [];

foreach ($routes as $route) {
    $chemin = (string) $route['pattern'];
    $methode = strtolower((string) $route['method']);

    // Seules les routes d'API sont décrites : les pages HTML du frontend ne
    // sont pas des ressources au sens d'OpenAPI.
    if (!str_starts_with($chemin, '/api/')) {
        continue;
    }

    $parametres = [];
    if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $chemin, $trouves)) {
        foreach ($trouves[1] as $nom) {
            $parametres[] = [
                'name'     => $nom,
                'in'       => 'path',
                'required' => true,
                'schema'   => ['type' => 'string'],
            ];
        }
    }

    // Pagination : tous les points d'entrée de liste partagent ces bornes
    if ($methode === 'get' && $parametres === []) {
        $parametres[] = [
            'name' => 'page', 'in' => 'query', 'required' => false,
            'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
        ];
        $parametres[] = [
            'name' => 'per_page', 'in' => 'query', 'required' => false,
            'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 25],
        ];
        $parametres[] = [
            'name' => 'search', 'in' => 'query', 'required' => false,
            'description' => 'Filtre textuel, lorsque la ressource le prend en charge.',
            'schema' => ['type' => 'string'],
        ];
    }

    $reponses = [
        '200' => [
            'description' => 'Succès',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Success']]],
        ],
        '401' => ['$ref' => '#/components/responses/Unauthenticated'],
        '403' => ['$ref' => '#/components/responses/Forbidden'],
        '409' => ['$ref' => '#/components/responses/Conflict'],
        '419' => ['$ref' => '#/components/responses/Csrf'],
        '422' => ['$ref' => '#/components/responses/Validation'],
        '500' => ['$ref' => '#/components/responses/ServerError'],
    ];

    if (in_array($methode, ['post', 'put', 'patch'], true)) {
        $reponses['201'] = [
            'description' => 'Ressource créée',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Success']]],
        ];
    }

    $segments = explode('/', trim($chemin, '/'));
    $tag = $segments[1] ?? 'api';

    $operation = [
        'operationId' => (string) ($route['name'] ?? ($methode . str_replace(['/', '{', '}', '-'], '_', $chemin))),
        'tags'        => [$tag],
        'summary'     => ($route['public'] ? '[public] ' : '') . strtoupper($methode) . ' ' . $chemin,
        'security'    => $route['public'] ? [] : [['cookieAuth' => []]],
        // Extensions informatives : la permission RBAC exigée par le routeur.
        'x-permission' => $route['permission'],
        'x-audience'   => $route['public'] ? 'public' : 'authentifie',
        'parameters'   => $parametres,
        'responses'    => $reponses,
    ];

    if (!$route['public']) {
        $reponses['409'] = [
            '$ref' => '#/components/responses/Conflict',
        ];
        $operation['description'] = 'Permission requise : '
            . ($route['permission'] === null ? 'aucune (authentification seule)' : $route['permission'])
            . '. Les requêtes mutantes doivent porter l\'en-tête X-Requested-With: XMLHttpRequest '
            . 'ou un jeton CSRF (X-CSRF-Token), en plus d\'être de même origine.';
    }

    $chemins[$chemin][$methode] = $operation;
}

ksort($chemins);

$totalOperations = 0;
foreach ($chemins as $operations) {
    $totalOperations += count($operations);
}

// =====================================================================
//  2. Document OpenAPI
// =====================================================================

$specification = [
    'openapi' => '3.0.3',
    'info' => [
        'title'       => Config::string('APP_NAME', 'StockMind AI') . ' — API REST',
        'version'     => '1.0.0',
        'description' => "API de la plateforme de gestion des stocks et de la chaîne logistique.\n\n"
            . "- Authentification : session PHP, cookie `" . Config::string('SESSION_NAME', 'stockmind_session') . "` (HttpOnly, SameSite=Lax).\n"
            . "- Autorisation : RBAC, la permission exigée est exposée par `x-permission` sur chaque opération.\n"
            . "- Requêtes mutantes : même origine obligatoire, plus l'en-tête `X-Requested-With: XMLHttpRequest` ou un jeton CSRF (`X-CSRF-Token` / champ `_csrf`).\n"
            . "- Mots de passe : politique de complexité appliquée côté serveur ; un compte dont le mot de passe est provisoire reçoit `409 PASSWORD_CHANGE_REQUIRED` sur toute opération autre que la consultation de sa session, le changement de mot de passe et la déconnexion.\n"
            . "- Ce document est généré depuis le routeur réel (`php cli/openapi.php`).",
        'license' => ['name' => 'Propriétaire'],
    ],
    'servers' => [
        ['url' => rtrim(Config::string('APP_URL', 'http://localhost'), '/'), 'description' => 'Serveur configuré (APP_URL)'],
    ],
    'tags' => [],
    'paths' => $chemins,
    'components' => [
        'securitySchemes' => [
            'cookieAuth' => [
                'type'        => 'apiKey',
                'in'          => 'cookie',
                'name'        => Config::string('SESSION_NAME', 'stockmind_session'),
                'description' => 'Session établie par POST /api/auth/login.',
            ],
        ],
        'schemas' => [
            'Success' => [
                'type' => 'object',
                'properties' => [
                    'success' => ['type' => 'boolean', 'example' => true],
                    'message' => ['type' => 'string', 'nullable' => true],
                    'data'    => ['nullable' => true],
                    'meta'    => ['$ref' => '#/components/schemas/Pagination'],
                ],
            ],
            'Pagination' => [
                'type' => 'object',
                'properties' => [
                    'page'        => ['type' => 'integer', 'example' => 1],
                    'per_page'    => ['type' => 'integer', 'example' => 25],
                    'total'       => ['type' => 'integer', 'example' => 66],
                    'total_pages' => ['type' => 'integer', 'example' => 3],
                ],
            ],
            'Error' => [
                'type' => 'object',
                'properties' => [
                    'success' => ['type' => 'boolean', 'example' => false],
                    'error'   => [
                        'type' => 'object',
                        'properties' => [
                            'code'    => ['type' => 'string', 'example' => 'VALIDATION_ERROR'],
                            'message' => ['type' => 'string'],
                            'details' => ['nullable' => true],
                        ],
                    ],
                ],
            ],
        ],
        'responses' => [
            'Unauthenticated' => [
                'description' => 'Session absente ou expirée',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
            'Forbidden' => [
                'description' => 'Permission RBAC manquante, ou origine de la requête refusée',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
            'Conflict' => [
                'description' => 'Règle métier refusée, ou changement de mot de passe obligatoire (PASSWORD_CHANGE_REQUIRED)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
            'Csrf' => [
                'description' => 'Jeton CSRF ou en-tête de requête attendu manquant (CSRF_INVALID)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
            'Validation' => [
                'description' => 'Données invalides',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
            'ServerError' => [
                'description' => 'Erreur interne journalisée',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ],
        ],
    ],
];

// Étiquettes triées, avec le nombre d'opérations par préfixe d'URL
$compteur = [];
foreach ($chemins as $chemin => $operations) {
    $segment = explode('/', trim((string) $chemin, '/'))[1] ?? 'api';
    $compteur[$segment] = ($compteur[$segment] ?? 0) + count($operations);
}
ksort($compteur);
foreach ($compteur as $nom => $nombre) {
    $specification['tags'][] = ['name' => $nom, 'description' => $nombre . ' opération(s)'];
}

$json = json_encode($specification, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

if ($json === false) {
    fwrite(STDERR, "Sérialisation JSON impossible.\n");
    exit(1);
}

// =====================================================================
//  3. Sortie
// =====================================================================

if ($sortie !== null) {
    $dossier = dirname($sortie);
    if ($dossier !== '' && !is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
        fwrite(STDERR, "Dossier de sortie impossible à créer : {$dossier}\n");
        exit(1);
    }
    if (file_put_contents($sortie, $json . "\n") === false) {
        fwrite(STDERR, "Écriture impossible : {$sortie}\n");
        exit(1);
    }
    fwrite(STDOUT, sprintf(
        "Spécification OpenAPI écrite : %s\n  %d chemin(s), %d opération(s), %d étiquette(s)\n",
        $sortie, count($chemins), $totalOperations, count($compteur)
    ));
} else {
    fwrite(STDOUT, $json . "\n");
}

if ($controle) {
    if (count($chemins) < 50 || $totalOperations < 50) {
        fwrite(STDERR, sprintf(
            "Spécification incomplète : %d chemin(s), %d opération(s).\n",
            count($chemins), $totalOperations
        ));
        exit(1);
    }
    fwrite(STDOUT, "Contrôle : spécification non vide et cohérente.\n");
}

exit(0);
