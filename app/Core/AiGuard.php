<?php
declare(strict_types=1);

namespace App\Core;

/**
 * AiGuard — garde-fous des appels à l'IA.
 *
 * 1. Limitation de débit : un utilisateur ne peut lancer qu'un nombre borné
 *    de demandes dans une fenêtre de temps (compteur par fichier, sans table
 *    supplémentaire). Un dépassement renvoie un message clair, pas une erreur
 *    500.
 * 2. Messages d'erreur : les pannes du fournisseur sont traduites en une
 *    phrase compréhensible, avec le repli local annoncé.
 */
final class AiGuard
{
    /** Tente une demande. Retourne null si elle est acceptée, sinon le délai d'attente en secondes. */
    public static function attempt(string $scope, ?int $userId, int $max = 20, int $windowSeconds = 60): ?int
    {
        if ($max <= 0) {
            return null;
        }

        $maintenant = time();
        $bucket     = intdiv($maintenant, max(1, $windowSeconds));
        $dossier    = self::storagePath();
        $fichier    = $dossier . DIRECTORY_SEPARATOR . sprintf(
            '%s-%s-%d.json',
            preg_replace('/[^a-z0-9_-]+/i', '-', $scope),
            $userId ?? 0,
            $bucket
        );

        $compte = 0;
        if (is_file($fichier)) {
            $lu = json_decode((string) @file_get_contents($fichier), true);
            $compte = is_array($lu) ? (int) ($lu['count'] ?? 0) : 0;
        }

        if ($compte >= $max) {
            $fin = ($bucket + 1) * $windowSeconds;
            return max(1, $fin - $maintenant);
        }

        @file_put_contents($fichier, json_encode([
            'count'  => $compte + 1,
            'scope'  => $scope,
            'user'   => $userId,
            'bucket' => $bucket,
        ]), LOCK_EX);

        return null;
    }

    /** Phrase claire pour une panne du fournisseur (sans détail technique sensible). */
    public static function friendlyError(\Throwable $e): string
    {
        $message = mb_strtolower($e->getMessage());

        return match (true) {
            str_contains($message, 'quota'),
            str_contains($message, 'rate limit'),
            str_contains($message, '429')          => "Le service d'IA a atteint sa limite d'utilisation. La réponse locale calculée sur vos données reste disponible.",
            str_contains($message, 'délai'),
            str_contains($message, 'timeout')       => "Le service d'IA n'a pas répondu dans le délai. La réponse locale calculée sur vos données reste disponible.",
            str_contains($message, 'clé api'),
            str_contains($message, 'key')           => "La clé du service d'IA est absente ou invalide. La réponse locale calculée sur vos données reste disponible.",
            str_contains($message, 'high demand'),
            str_contains($message, 'unavailable'),
            str_contains($message, '503')           => "Le service d'IA est momentanément surchargé. La réponse locale calculée sur vos données reste disponible.",
            default                                  => "Le service d'IA est indisponible. La réponse locale calculée sur vos données reste disponible.",
        };
    }

    /** Nettoie les compteurs des fenêtres passées (appelé une fois sur cent). */
    public static function cleanup(int $keepSeconds = 3600): void
    {
        if (random_int(1, 100) > 1) {
            return;
        }

        $dossier = self::storagePath();
        foreach (glob($dossier . DIRECTORY_SEPARATOR . '*.json') ?: [] as $fichier) {
            if (filemtime($fichier) < time() - $keepSeconds) {
                @unlink($fichier);
            }
        }
    }

    private static function storagePath(): string
    {
        $base = defined('STOCKMIND_BASE_PATH') ? STOCKMIND_BASE_PATH : dirname(__DIR__, 2);
        $dossier = $base . '/storage/cache/ai-throttle';
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0775, true);
        }
        return $dossier;
    }
}
