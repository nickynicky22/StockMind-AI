<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Request — abstraction de la requête HTTP entrante.
 *
 * Le corps JSON est décodé une seule fois et servi via input().
 * Aucune donnée n'est considérée comme fiable : la validation se fait
 * systématiquement dans les contrôleurs via Validator.
 */
final class Request
{
/**
 * @param array<string,mixed> $query
 * @param array<string,mixed> $body
 * @param array<string,mixed> $params
 * @param array<string,mixed> $server
 * @param array<string,mixed> $files
 */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $body = [],
        private array $params = [],
        private readonly array $server = [],
        private readonly array $files = []
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        // Le chemin provient de l'URI, nettoyé de son préfixe d'installation
        $uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri  = self::stripBasePath($uri);
        $path = '/' . trim($uri, '/');

        $body = [];
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if ($method !== 'GET' && $method !== 'HEAD') {
            if (str_contains(strtolower($contentType), 'application/json')) {
                $raw = file_get_contents('php://input') ?: '';
                $decoded = json_decode($raw, true);
                $body = is_array($decoded) ? $decoded : [];
            } else {
                $body = $_POST;
            }
        }

        return new self(
            $method,
            $path,
            $_GET,
            $body,
            [],
            $_SERVER,
            $_FILES
        );
    }

    /** Retire le sous-répertoire d'installation (ex. /StockMind-AI/public). */
    private static function stripBasePath(string $uri): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $base   = str_replace('\\', '/', dirname($script));

        if ($base !== '/' && $base !== '.' && $base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }

        return $uri === '' ? '/' : $uri;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    /** Renseigné par le routeur lors de la correspondance des paramètres dynamiques. */
    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function paramInt(string $key, int $default = 0): int
    {
        $value = $this->params[$key] ?? null;
        return is_numeric($value) ? (int) $value : $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function queryInt(string $key, int $default = 0): int
    {
        $value = $this->query[$key] ?? null;
        return is_numeric($value) ? (int) $value : $default;
    }

    /** Accès au corps de la requête (JSON ou formulaire). */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    public function all(): array
    {
        return $this->body;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body);
    }

    /** Ne retourne que les clés autorisées (protection contre l'assignation de masse). */
    public function only(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->body)) {
                $out[$key] = $this->body[$key];
            }
        }
        return $out;
    }

    public function except(array $keys): array
    {
        return array_diff_key($this->body, array_flip($keys));
    }

    public function ip(): string
    {
        return ClientIp::fromServer($this->server);
    }

    /** Vrai si la requête arrive réellement en HTTPS (proxy de confiance inclus). */
    public function isSecure(): bool
    {
        return ClientIp::isSecure($this->server);
    }

    public function userAgent(): string
    {
        return substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    /** Vérifie que la requête provient bien du même site (protection CSRF implicite). */
    public function isSameOrigin(): bool
    {
        $origin = $this->server['HTTP_ORIGIN'] ?? null;
        if ($origin === null) {
            return true; // requêtes same-origin sans en-tête Origin
        }

        $parts = parse_url((string) $origin);
        if (!is_array($parts) || !isset($parts['host'], $parts['scheme'])) {
            return false;
        }

        $hostHeader = (string) ($this->server['HTTP_HOST'] ?? '');
        $hostParts  = parse_url('http://' . $hostHeader);
        if (!is_array($hostParts) || !isset($hostParts['host'])) {
            return false;
        }

        $originScheme = strtolower((string) $parts['scheme']);
        $requestScheme = $this->isSecure() ? 'https' : 'http';
        $originPort = (int) ($parts['port'] ?? ($originScheme === 'https' ? 443 : 80));
        $requestPort = (int) ($hostParts['port'] ?? ($requestScheme === 'https' ? 443 : 80));

        return $originScheme === $requestScheme
            && strcasecmp((string) $parts['host'], (string) $hostParts['host']) === 0
            && $originPort === $requestPort;
    }

    /**
     * En-tête HTTP de la requête (nom insensible à la casse), ou null.
     *
     * Sert notamment à lire X-CSRF-Token, que le routeur accepte en plus du
     * champ de formulaire _csrf pour les requêtes d'API.
     */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;

        if ($value === null && strcasecmp($name, 'Content-Type') === 0) {
            $value = $this->server['CONTENT_TYPE'] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function isAjax(): bool
    {
        return strtolower((string) ($this->server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? $file : null;
    }

    /** Extrait le jeton porteur éventuel (utilisé pour les intégrations API). */
    public function bearerToken(): ?string
    {
        $header = $this->server['HTTP_AUTHORIZATION'] ?? $this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if (is_string($header) && preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }
        return null;
    }
}
