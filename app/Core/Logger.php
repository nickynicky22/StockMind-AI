<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Logger — journalisation applicative sur fichier.
 *
 * Écrit dans storage/logs/application.log avec rotation quotidienne simple.
 * Ne journalise JAMAIS de secret (clé API, mot de passe) : les valeurs
 * sensibles sont masquées avant écriture.
 */
final class Logger
{
    private const SENSITIVE_KEYS = [
        'password', 'password_hash', 'api_key', 'apikey', 'token', 'secret',
        'authorization', 'gemini_api_key', 'csrf',
    ];

    public static function log(string $level, string $message, array $context = []): void
    {
        $dir = self::logDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $entry = [
            'ts'      => date('Y-m-d H:i:s'),
            'level'   => strtoupper($level),
            'message' => $message,
            'context' => self::sanitize($context),
        ];

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents(
            $dir . '/application-' . date('Y-m-d') . '.log',
            $line . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    public static function exception(\Throwable $e, array $context = []): void
    {
        self::log('error', $e->getMessage(), array_merge($context, [
            'exception' => get_class($e),
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'trace'     => self::shortTrace($e),
        ]));
    }

    /** Masque récursivement les valeurs sensibles. */
    private static function sanitize(array $context): array
    {
        foreach ($context as $key => $value) {
            $lower = strtolower((string) $key);
            foreach (self::SENSITIVE_KEYS as $sensitive) {
                if (str_contains($lower, $sensitive)) {
                    $context[$key] = '***MASKED***';
                    continue 2;
                }
            }
            if (is_array($value)) {
                $context[$key] = self::sanitize($value);
            }
        }
        return $context;
    }

    private static function shortTrace(\Throwable $e): array
    {
        $out = [];
        foreach (array_slice($e->getTrace(), 0, 8) as $frame) {
            $out[] = sprintf(
                '%s%s%s:%s',
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'] ?? '',
                $frame['line'] ?? '?'
            );
        }
        return $out;
    }

    private static function logDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/logs';
    }
}
