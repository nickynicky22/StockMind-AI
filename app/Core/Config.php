<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Config — chargement et accès à la configuration de l'application.
 *
 * La configuration provient d'un fichier .env (clé=valeur) chargé au démarrage.
 * Aucune valeur sensible n'est jamais exposée au frontend : la clé Gemini
 * reste strictement côté serveur.
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $items = [];

    private static bool $loaded = false;

    /** Charge le fichier .env en mémoire (idempotent). */
    public static function load(string $envPath): void
    {
        if (self::$loaded && file_exists($envPath)) {
            return;
        }

        if (!is_file($envPath)) {
            self::$items = self::defaults();
            self::$loaded = true;
            return;
        }

        self::$items = self::defaults();
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value);

            // On retire les guillemets encadrants éventuels
            if (strlen($value) >= 2) {
                $first = $value[0];
                $last  = $value[strlen($value) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            self::$items[$key] = self::cast($value);
        }

        self::$loaded = true;
    }

    /** Valeurs par défaut, utilisées si le .env est incomplet. */
    private static function defaults(): array
    {
        return [
            'APP_NAME'          => 'StockMind AI',
            'APP_ENV'           => 'production',
            'APP_DEBUG'         => false,
            'APP_URL'           => 'http://localhost/StockMind-AI/public',
            'APP_TIMEZONE'      => 'Africa/Abidjan',
            'APP_LOCALE'        => 'fr',
            'DB_HOST'           => '127.0.0.1',
            'DB_PORT'           => 3306,
            'DB_DATABASE'       => 'stockmind_ai',
            'DB_USERNAME'       => 'root',
            'DB_PASSWORD'       => '',
            'DB_CHARSET'        => 'utf8mb4',
            'SESSION_NAME'      => 'stockmind_session',
            'SESSION_LIFETIME'  => 7200,
            'SESSION_SECURE'    => false,
            'TRUST_PROXY_HEADERS' => false,
            'TRUSTED_PROXIES'     => '',
            'MAIL_DRIVER'       => 'log',
            'MAIL_FROM'         => 'no-reply@stockmind.local',
            'MAIL_FROM_NAME'    => 'StockMind AI',
            'PASSWORD_RESET_TTL' => 60,
            'UPLOAD_MAX_MB'    => 10,
            'ALLOW_SELF_REGISTRATION' => false,
            // Documentation de développement (/dev, /openapi.json) : fermée
            // par défaut, y compris en accès anonyme.
            'DEV_DOCS_ENABLED'  => false,
            'AI_ENABLED'        => true,
            'AI_PROVIDER'       => 'gemini',
            'GEMINI_API_KEY'    => '',
            'GEMINI_MODEL'      => 'gemini-3.5-flash-lite',
            'GEMINI_ENDPOINT'   => 'https://generativelanguage.googleapis.com/v1beta/models',
            // Bundle de certificats CA utilisé pour valider le TLS de l'API Gemini.
            'AI_CA_BUNDLE'      => 'storage/certs/cacert.pem',
            'AI_MAX_TOKENS'     => 2048,
            'AI_TIMEOUT'        => 45,
            'SECURITY_MAX_LOGIN_ATTEMPTS' => 5,
            'SECURITY_LOCK_MINUTES'       => 15,
            'SECURITY_MAX_IP_ATTEMPTS'    => 60,
            'SECURITY_IP_WINDOW_MINUTES'  => 15,
            // Force le renouvellement du mot de passe des comptes créés par
            // l'installateur : les identifiants de démonstration ne peuvent pas
            // rester en service.
            'SECURITY_FORCE_PASSWORD_CHANGE' => true,
            'ALERT_EXPIRY_DAYS'           => 30,
            'ALERT_OVERSTOCK_DAYS'        => 90,
            'DEFAULT_CURRENCY'  => 'XOF',
            'PAGINATION_SIZE'   => 25,
        ];
    }

    private static function cast(string $value): mixed
    {
        return match (strtolower($value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default            => is_numeric($value) ? ($value + 0) : $value,
        };
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$items[$key] ?? $default;
    }

    public static function string(string $key, string $default = ''): string
    {
        $value = self::get($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, $default);
        return is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, $default);
        return is_bool($value) ? $value : (bool) $value;
    }

    public static function isDebug(): bool
    {
        return self::bool('APP_DEBUG', false);
    }

    public static function isAiConfigured(): bool
    {
        $key = self::string('GEMINI_API_KEY');
        return self::bool('AI_ENABLED', true) && $key !== '' && $key !== 'VOTRE_CLE_API_GEMINI';
    }

    public static function all(): array
    {
        return self::$items;
    }
}
