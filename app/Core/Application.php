<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Application — amorçage, gestion des erreurs et exécution de la requête.
 *
 * Point d'entrée unique : public/index.php → Application::boot() → run().
 */
final class Application
{
    private Router $router;

    private Request $request;

    public function __construct(private readonly string $basePath)
    {
        $this->router  = new Router();
        $this->request = Request::capture();
    }

    /** Charge la configuration, les helpers, la session et les gestionnaires d'erreurs. */
    public static function boot(string $basePath): self
    {
        // STOCKMIND_ENV_FILE permet de faire tourner les suites de contrôle sur
        // une base isolée (import d'un script SQL dans un autre SGBD) sans
        // toucher au .env de développement.
        $envFile = getenv('STOCKMIND_ENV_FILE');
        Config::load(is_string($envFile) && $envFile !== '' ? $envFile : $basePath . '/.env');

        date_default_timezone_set(Config::string('APP_TIMEZONE', 'Africa/Abidjan'));
        mb_internal_encoding('UTF-8');

        $app = new self($basePath);
        $app->registerErrorHandling();
        Auth::startSession();
        $app->registerListeners();

        return $app;
    }

    public function request(): Request
    {
        return $this->request;
    }

    public function router(): Router
    {
        return $this->router;
    }

    /** Charge le fichier de routes (qui reçoit le routeur). */
    public function loadRoutes(string $routesFile): self
    {
        if (is_file($routesFile)) {
            $router = $this->router;
            require $routesFile;
        }
        return $this;
    }

    /** Exécute la requête et envoie la réponse au client. */
    public function run(): void
    {
        try {
            // Enregistrement du middleware CSP pour ajouter les en‑têtes de sécurité
            $securityMiddleware = new \App\Middleware\SecurityHeaders();
            $response = $securityMiddleware($this->request, function (Request $req) {
                $res = $this->router->dispatch($req);
                return $res ?? $this->notFoundResponse();
            });
        } catch (ValidationException $e) {
            $response = $e->response();
        } catch (BusinessException $e) {
            // Règle métier refusée : ce n'est pas un incident, le client
            // reçoit un code explicite (404/409) et le message métier.
            Logger::warning('Règle métier refusée', [
                'message' => $e->getMessage(),
                'status'  => $e->status(),
                'path'    => $this->request->path(),
            ]);
            $response = $e->response();
        } catch (Throwable $e) {
            $response = $this->exceptionResponse($e);
        }

        $this->send($response);
    }

    // ------------------------------------------------------------------
    // Gestion des erreurs
    // ------------------------------------------------------------------

    private function registerErrorHandling(): void
    {
        ini_set('display_errors', Config::isDebug() ? '1' : '0');
        error_reporting(E_ALL);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(function (Throwable $e): void {
            $this->send($this->exceptionResponse($e));
        });
    }

    private function exceptionResponse(Throwable $e): Response
    {
        if ($e instanceof BusinessException) {
            return $e->response();
        }

        if ($e instanceof \PDOException) {
            Logger::exception($e, ['type' => 'database']);
            if (!$this->request->isApi()) {
                return $this->serverErrorPage();
            }
            return Response::error(
                'DATABASE_ERROR',
                Config::isDebug()
                    ? 'Erreur base de données : ' . $e->getMessage()
                    : 'Une erreur de base de données est survenue. Vérifiez que le schéma est bien installé.',
                500
            );
        }

        Logger::exception($e);

        if (!$this->request->isApi()) {
            return $this->serverErrorPage();
        }

        $detail = Config::isDebug()
            ? ['exception' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine()]
            : [];

        return Response::error(
            'SERVER_ERROR',
            Config::isDebug()
                ? $e->getMessage()
                : 'Une erreur interne est survenue. L\'incident a été journalisé.',
            500,
            $detail
        );
    }

    private function notFoundResponse(): Response
    {
        if ($this->request->isApi()) {
            return Response::notFound("La ressource demandée n'existe pas.");
        }

        // Page inconnue hors API : page HTML illustrée, avec le statut 404.
        $view = $this->basePath . '/app/views/errors/404.php';
        if (is_file($view)) {
            ob_start();
            include $view;
            $html = (string) ob_get_clean();
            return new Response(404, $html, ['Content-Type' => 'text/html; charset=utf-8']);
        }

        return Response::notFound('Page introuvable.');
    }

    /** Page HTML d'erreur technique (hors API) : aucun détail interne exposé. */
    private function serverErrorPage(): Response
    {
        $view = $this->basePath . '/app/views/errors/500.php';
        if (is_file($view)) {
            ob_start();
            include $view;
            $html = (string) ob_get_clean();
            return new Response(500, $html, ['Content-Type' => 'text/html; charset=utf-8']);
        }

        return Response::error('SERVER_ERROR', 'Une erreur interne est survenue. L\'incident a été journalisé.', 500);
    }

    private function send(Response $response): void
    {
        [$status, $body] = $response->render();
        $contentType = $response->contentType();

        // Les pages HTML embarquent leurs scripts : on leur attribue un nonce
        // imprévisible afin que la Content-Security-Policy puisse interdire
        // les scripts injectés (XSS) sans recourir à 'unsafe-inline'.
        $nonce = null;
        if ($body !== '' && str_contains(strtolower($contentType), 'text/html')) {
            $nonce = self::cspNonce();
            $body  = self::addCspNonce($body, $nonce);
        }

        if (!headers_sent()) {
            http_response_code($response->status);
            header('Content-Type: ' . $contentType);

            foreach ($response->headers as $name => $value) {
                if (strtolower($name) !== 'content-type') {
                    header("{$name}: {$value}");
                }
            }

            // Après les en-têtes du middleware : le nonce du corps doit être
            // celui de la CSP, sinon les scripts en ligne sont bloqués.
            foreach (self::securityHeaders($nonce) as $name => $value) {
                header("{$name}: {$value}");
            }

            // Les réponses personnalisées ne doivent jamais être mises en cache.
            // Les pages HTML contiennent des données de compte : elles non plus.
            if ($response->status >= 400 || $this->request->isApi() || str_contains(strtolower($contentType), 'text/html')) {
                header('Cache-Control: no-store, no-cache, must-revalidate, private');
            }
        }

        if ($status !== 204 && $body !== '') {
            echo $body;
        }
    }

    /**
     * En-têtes de sécurité appliqués à toutes les réponses dynamiques.
     *
     * @return array<string,string>
     */
    private static function securityHeaders(?string $nonce): array
    {
        $scriptSrc = "'self'";
        if ($nonce !== null && $nonce !== '') {
            $scriptSrc .= " 'nonce-{$nonce}'";
        }

        $headers = [
            'X-Content-Type-Options'  => 'nosniff',
            'X-Frame-Options'         => 'SAMEORIGIN',
            'X-XSS-Protection'        => '0',
            'Referrer-Policy'         => 'strict-origin-when-cross-origin',
            'Permissions-Policy'      => 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()',
            // Les styles en ligne (attributs style="…") ne peuvent pas porter
            // de nonce : ils restent autorisés, les scripts non.
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src {$scriptSrc}",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "media-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]),
        ];

        // HSTS uniquement lorsque la requête arrive réellement en HTTPS.
        if (ClientIp::isSecure($_SERVER)) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $headers;
    }

    /** Nonce CSP : 128 bits encodés en base64url (sans « = » final). */
    private static function cspNonce(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    /** Attribue le nonce à chaque balise <script> et <style> de la page. */
    private static function addCspNonce(string $html, string $nonce): string
    {
        $attribute = ' nonce="' . $nonce . '"';

        return preg_replace_callback(
            '/<(script|style)\b([^>]*)>/i',
            static function (array $m) use ($attribute): string {
                if (stripos($m[2], 'nonce=') !== false) {
                    return $m[0];
                }
                return '<' . $m[1] . $m[2] . $attribute . '>';
            },
            $html
        ) ?? $html;
    }

    /**
     * Branche les écouteurs d'événements : notifications, alertes temps réel,
     * cache analytique et signaux pour l'IA.
     */
    private function registerListeners(): void
    {
        // Toute alerte critique génère une notification pour les administrateurs
        EventBus::listen('ALERT_CREATED', static function (string $type, array $payload): void {
            $severity = strtoupper((string) ($payload['severity'] ?? 'MEDIUM'));
            if (!in_array($severity, ['CRITICAL', 'HIGH'], true)) {
                return;
            }

            $admins = Database::select(
                "SELECT DISTINCT u.id
                 FROM users u
                 JOIN user_roles ur ON ur.user_id = u.id
                 JOIN roles r ON r.id = ur.role_id
                 WHERE r.code IN ('ADMIN','STOCK_MANAGER','PURCHASING') AND u.is_active = 1"
            );

            foreach ($admins as $admin) {
                Notification::push(
                    (int) $admin['id'],
                    (string) ($payload['title'] ?? 'Alerte'),
                    (string) ($payload['message'] ?? ''),
                    $severity === 'CRITICAL' ? 'CRITICAL' : 'HIGH',
                    isset($payload['alert_id']) ? (int) $payload['alert_id'] : null,
                    '/alerts'
                );
            }
        });

        // Surveillance métier : chaque événement sensible est journalisé avec
        // un libellé propre à son cas. Un message unique recopié pour tous les
        // avertissements rendrait le journal inexploitable.
        EventBus::listenAll(static function (string $type, array $payload): void {
            $surveillance = [
                'STOCK_OUT'            => ['Rupture de stock détectée', 'warning'],
                'STOCK_LOW'            => ['Stock sous le seuil de réapprovisionnement', 'warning'],
                'STOCK_OVERSTOCK'      => ['Surstock détecté', 'notice'],
                'STOCK_BLOCKED'        => ['Stock bloqué', 'notice'],
                'PRODUCT_EXPIRED'      => ['Produit expiré encore en stock', 'warning'],
                'INVENTORY_VARIANCE'   => ['Écart d\'inventaire constaté', 'warning'],
                'RECEIPT_GAP_DETECTED' => ['Écart constaté à la réception', 'warning'],
                'SUPPLIER_DELAYED'     => ['Retard fournisseur constaté', 'warning'],
                'ANOMALY_DETECTED'     => ['Anomalie de stock détectée', 'warning'],
                'ORDER_BACKORDERED'    => ['Commande client partiellement reliquatée', 'notice'],
            ];

            if (!isset($surveillance[$type])) {
                // Les autres événements restent consultables dans la table
                // `events` : le journal applicatif ne reçoit que les signaux.
                return;
            }

            [$message, $level] = $surveillance[$type];
            Logger::log($level, $message, $payload + ['event' => $type]);
        });
    }
}
