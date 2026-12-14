<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Application;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * En-têtes de sécurité et Content-Security-Policy.
 *
 * La CSP s'appuie sur un nonce par réponse : chaque balise <script> et <style>
 * de la page reçoit l'attribut, et l'en-tête autorise ce nonce précis. Les
 * scripts injectés par un tiers ne le connaissent pas et sont donc bloqués,
 * sans recourir à 'unsafe-inline'.
 */
final class SecurityHeadersTest extends TestCase
{
    private static function entetes(?string $nonce): array
    {
        $methode = new ReflectionMethod(Application::class, 'securityHeaders');
        $methode->setAccessible(true);

        return $methode->invoke(null, $nonce);
    }

    private static function avecNonce(string $html, string $nonce): string
    {
        $methode = new ReflectionMethod(Application::class, 'addCspNonce');
        $methode->setAccessible(true);

        return $methode->invoke(null, $html, $nonce);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['REMOTE_ADDR']);
    }

    public function testLesEnTetesAttendusSontTousPresents(): void
    {
        $entetes = self::entetes('nonce-de-test');

        foreach ([
            'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy',
            'Permissions-Policy', 'Content-Security-Policy',
        ] as $nom) {
            self::assertArrayHasKey($nom, $entetes, "En-tête manquant : {$nom}");
        }
    }

    public function testLaCspAutoriseLeNonceEtPasLesScriptsEnLigne(): void
    {
        $csp = self::entetes('AbC123')['Content-Security-Policy'];

        self::assertStringContainsString("script-src 'self' 'nonce-AbC123'", $csp);
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("base-uri 'self'", $csp);
        self::assertStringContainsString("form-action 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'self'", $csp);
    }

    public function testSansNonceLaCspRetombeSurLaSeuleOrigine(): void
    {
        $csp = self::entetes(null)['Content-Security-Policy'];

        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringNotContainsString('nonce-', $csp);
    }

    public function testLesAutorisationsNavigateurSontRestreintes(): void
    {
        $permissions = self::entetes('x')['Permissions-Policy'];

        foreach (['geolocation=()', 'camera=()', 'microphone=()', 'payment=()', 'usb=()'] as $regle) {
            self::assertStringContainsString($regle, $permissions);
        }
    }

    public function testHstsNestPasEmisSansHttps(): void
    {
        $_SERVER['HTTPS'] = 'off';

        self::assertArrayNotHasKey('Strict-Transport-Security', self::entetes('x'));
    }

    public function testHstsEstEmisEnHttpsDirect(): void
    {
        $_SERVER['HTTPS'] = 'on';

        self::assertArrayHasKey('Strict-Transport-Security', self::entetes('x'));
    }

    public function testHstsNestPasEmisDerriereUnProxyNonDeclare(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        self::assertArrayNotHasKey('Strict-Transport-Security', self::entetes('x'));
    }

    public function testLeNonceEstAjouteAuxScriptsEtStyles(): void
    {
        $html = '<html><head><style>body{}</style></head><body><script>let a=1;</script>'
            . '<script type="module" src="/assets/js/core/api.js"></script></body></html>';

        $resultat = self::avecNonce($html, 'Nonce42');

        self::assertSame(3, substr_count($resultat, 'nonce="Nonce42"'));
        self::assertStringContainsString('<style nonce="Nonce42">', $resultat);
        self::assertStringContainsString('<script nonce="Nonce42">', $resultat);
        self::assertStringContainsString('<script type="module" src="/assets/js/core/api.js" nonce="Nonce42">', $resultat);
    }

    public function testLeNonceNestJamaisAjouteDeuxFois(): void
    {
        $html = '<script nonce="DejaLa">x</script>';

        self::assertSame($html, self::avecNonce($html, 'Autre'));
    }

    public function testLeHtmlSansScriptEstInchange(): void
    {
        $html = '<p>Aucun script ici.</p>';

        self::assertSame($html, self::avecNonce($html, 'Nonce42'));
    }
}
