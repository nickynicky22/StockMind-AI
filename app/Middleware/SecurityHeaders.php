<?php
declare(strict_types=1);

namespace App\Middleware;

use Closure;
use App\Core\ClientIp;
use App\Core\Request;
use App\Core\Response;

/**
 * Middleware de sécurité HTTP.
 *
 * - Génère un nonce cryptographique aléatoire à chaque requête.
 * - Ajoute le header Content‑Security‑Policy incluant le nonce pour les scripts.
 * - Ajoute les headers standards de protection (X‑Frame‑Options, X‑Content‑Type‑Options,
 *   Referrer‑Policy, Permissions‑Policy, Strict‑Transport‑Security en prod).
 * - Le nonce est intégré dans la réponse via Application::send(), aucune injection
 *   nécessaire dans la requête.
 */
class SecurityHeaders
{
    /**
     * Manipule la requête et retourne la réponse.
     */
    public function __invoke(Request $request, Closure $next): Response
    {
        // Générer un nonce de 16 bytes encodé en base64 (compatible CSP)
        $nonce = base64_encode(random_bytes(16));
        // Aucun besoin de stocker le nonce dans la request, il sera ajouté dans la réponse.

        // Exécuter le prochain middleware / contrôleur
        $response = $next($request);

        // Ajouter les en‑têtes de sécurité
        $csp = "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data:; font-src 'self' data:; connect-src 'self'; media-src 'self'; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self';";
        $response->headers['Content-Security-Policy'] = $csp;
        $response->headers['X-Frame-Options'] = 'SAMEORIGIN';
        $response->headers['X-Content-Type-Options'] = 'nosniff';
        $response->headers['Referrer-Policy'] = 'strict-origin-when-cross-origin';
        $response->headers['Permissions-Policy'] = 'camera=(), microphone=(), geolocation=(), payment=(), usb=()';

        // HSTS uniquement sur une connexion HTTPS réelle ou un proxy déclaré.
        if (ClientIp::isSecure($_SERVER)) {
            $response->headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $response;
    }
}
