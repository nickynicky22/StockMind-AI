<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router — routeur REST.
 *
 * Chaque route peut déclarer la permission RBAC requise. La vérification est
 * centralisée : un contrôleur ne peut pas être atteint sans passer par elle.
 */
final class Router
{
    /** @var array<int,array{method:string,pattern:string,regex:string,handler:mixed,permission:?string,public:bool,name:?string,roles:?array}> */
    private array $routes = [];

    private string $prefix = '';

    private ?string $groupPermission = null;

    public function get(string $pattern, mixed $handler, ?string $permission = null, ?string $name = null): void
    {
        $this->add('GET', $pattern, $handler, $permission, $name);
    }

    public function post(string $pattern, mixed $handler, ?string $permission = null, ?string $name = null): void
    {
        $this->add('POST', $pattern, $handler, $permission, $name);
    }

    public function put(string $pattern, mixed $handler, ?string $permission = null, ?string $name = null): void
    {
        $this->add('PUT', $pattern, $handler, $permission, $name);
    }

    public function patch(string $pattern, mixed $handler, ?string $permission = null, ?string $name = null): void
    {
        $this->add('PATCH', $pattern, $handler, $permission, $name);
    }

    public function delete(string $pattern, mixed $handler, ?string $permission = null, ?string $name = null): void
    {
        $this->add('DELETE', $pattern, $handler, $permission, $name);
    }

    /** Déclare une route publique (sans authentification). */
    public function publicRoute(string $method, string $pattern, mixed $handler, ?string $name = null): void
    {
        $this->add($method, $pattern, $handler, null, $name, true);
    }

    /**
     * Groupe de routes partageant un préfixe et une permission par défaut.
     */
    public function group(string $prefix, ?string $permission, callable $callback): void
    {
        $previousPrefix     = $this->prefix;
        $previousPermission = $this->groupPermission;

        $this->prefix          = rtrim($previousPrefix, '/') . '/' . trim($prefix, '/');
        $this->groupPermission = $permission;

        $callback($this);

        $this->prefix          = $previousPrefix;
        $this->groupPermission = $previousPermission;
    }

    private function add(
        string $method,
        string $pattern,
        mixed $handler,
        ?string $permission,
        ?string $name,
        bool $public = false
    ): void {
        $full   = rtrim($this->prefix, '/') . '/' . ltrim($pattern, '/');
        $full   = rtrim($full, '/') ?: '/';
        $regex  = $this->compile($full);

        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => $full,
            'regex'      => $regex,
            'handler'    => $handler,
            'permission' => $permission ?? $this->groupPermission,
            'public'     => $public,
            'name'       => $name,
            'roles'      => null,
        ];
    }

    /** Transforme /api/products/{id} en expression régulière nommée. */
    private function compile(string $pattern): string
    {
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $m): string => '(?P<' . $m[1] . '>[^/]+)',
            $pattern
        );
        return '#^' . $regex . '$#';
    }

    /**
     * Résout et exécute la route correspondante.
     * Retourne null si aucune route ne correspond (404 géré par l'appelant).
     */
    public function dispatch(Request $request): ?Response
    {
        $method = $request->method();
        $path   = $request->path();

        // Autorise le contournement de méthode via _method (utile en formulaire)
        $override = $request->input('_method') ?? $request->query('_method');
        if (is_string($override) && in_array(strtoupper($override), ['PUT', 'PATCH', 'DELETE'], true)) {
            $method = strtoupper($override);
        }

        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $pathMatched = true;

            if ($route['method'] !== $method) {
                continue;
            }

            // Extraction des paramètres dynamiques
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }
            $request->setParams($params);

            // 1) Authentification
            if (!$route['public'] && !Auth::check()) {
                return $request->isApi()
                    ? Response::unauthorized()
                    : Response::json(['redirect' => '/login'], 401);
            }            // 2) Changement de mot de passe obligatoire
            //    Tant que le mot de passe provisoire (création de compte ou
            //    réinitialisation par un administrateur) n'a pas été remplacé,
            //    aucune autre opération n'est autorisée : c'est ce qui empêche
            //    un mot de passe par défaut de rester en service.
            if (Auth::check() && Auth::mustChangePassword() && !self::passwordChangeOnly($request, $route)) {
                return $request->isApi()
                    ? Response::error(
                        'PASSWORD_CHANGE_REQUIRED',
                        'Vous devez définir un nouveau mot de passe avant de poursuivre.',
                        409
                    )
                    : new Response(302, '', ['Location' => '/settings/password']);
            }

            // 3) Autorisation RBAC
            if ($route['permission'] !== null && !Rbac::can($route['permission'])) {
                Audit::denied($route['permission'], $route['pattern']);

                return Response::forbidden(
                    "Permission requise : {$route['permission']}"
                );
            }

            // 4) Protection CSRF sur TOUTES les requêtes mutantes, API comprise,
            //    y compris les routes publiques (connexion, inscription, mot de
            //    passe oublié). Le contrôle d'origine seul ne suffit pas : un
            //    formulaire HTML simple émis par un autre site n'envoie pas
            //    toujours d'en-tête Origin exploitable. On exige donc, en plus
            //    de la même origine, soit le jeton de session, soit l'en-tête
            //    personnalisé X-Requested-With qu'un site tiers ne peut pas
            //    poser sans contrôle CORS préalable.
            if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                if (!$request->isSameOrigin()) {
                    return Response::forbidden('Origine de la requête non autorisée.');
                }

                $token = $request->input('_csrf') ?? $request->header('X-CSRF-Token');
                $valid = is_string($token) && Auth::verifyCsrf($token);

                if ($request->isApi()) {
                    $valid = $valid || $request->isAjax();
                }

                if (!$valid) {
                    return Response::error(
                        'CSRF_INVALID',
                        'Jeton CSRF ou en-tête de requête attendu manquant ou invalide.',
                        419
                    );
                }
            }

            return $this->invoke($route['handler'], $request, $params);
        }

        if ($pathMatched) {
            return Response::error('METHOD_NOT_ALLOWED', "La méthode {$method} n'est pas autorisée sur cette ressource.", 405);
        }

        return null;
    }

    /**
     * Vrai si la route fait partie du strict nécessaire pour qu'un utilisateur
     * soumis au changement de mot de passe obligatoire puisse s'en acquitter :
     * consulter sa session, changer son mot de passe, lire ses notifications
     * et se déconnecter.
     *
     * @param array<string,mixed> $route
     */
    private static function passwordChangeOnly(Request $request, array $route): bool
    {
        $name = (string) ($route['name'] ?? '');

        return in_array($name, [
            'auth.me',
            'auth.password',
            'auth.logout',
            'auth.notifications',
            'auth.notifications.read',
            'auth.reset_password_page',
        ], true) || $request->path() === '/settings/password';
    }

    /**
     * Instancie le contrôleur et appelle l'action.
     *
     * Les paramètres dynamiques de l'URL sont transmis positionnellement
     * après l'objet Request, dans l'ordre où ils apparaissent dans le motif
     * de route — d'où des signatures typées telles que
     * `show(Request $request, string $resource, string $id)`.
     *
     * @param array<string,string> $params
     */
    private function invoke(mixed $handler, Request $request, array $params = []): Response
    {
        if (is_callable($handler)) {
            $result = $handler($request);
            return $result instanceof Response ? $result : Response::success($result);
        }

        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            if (!class_exists($class)) {
                throw new \RuntimeException("Contrôleur introuvable : {$class}");
            }
            $controller = new $class();
            if (!method_exists($controller, $method)) {
                throw new \RuntimeException("Action introuvable : {$class}::{$method}");
            }

            $reflection = new \ReflectionMethod($controller, $method);
            $arguments  = [$request];

            foreach (array_slice($reflection->getParameters(), 1) as $index => $parameter) {
                $name = $parameter->getName();
                $arguments[] = $params[$name] ?? ($parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null);
            }

            $result = $controller->{$method}(...$arguments);
            return $result instanceof Response ? $result : Response::success($result);
        }

        throw new \RuntimeException('Gestionnaire de route invalide.');
    }

    /** Liste des routes déclarées (documentation API). */
    public function routes(): array
    {
        return array_map(
            static fn (array $r): array => [
                'method'     => $r['method'],
                'pattern'    => $r['pattern'],
                'permission' => $r['permission'],
                'public'     => $r['public'],
                'name'       => $r['name'],
            ],
            $this->routes
        );
    }
}
