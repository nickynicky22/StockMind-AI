<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\ClientIp;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * Adresse client, HTTPS et contrôle d'origine.
 *
 * Les en-têtes X-Forwarded-* sont impossibles à vérifier sans proxy déclaré :
 * un client ne doit donc jamais pouvoir les utiliser pour masquer son IP.
 */
final class ClientIpTest extends TestCase
{
    public function testLesEnTetesProxySontIgnoresParDefaut(): void
    {
        $server = [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
            'HTTP_X_REAL_IP' => '198.51.100.8',
        ];

        self::assertSame('203.0.113.10', ClientIp::fromServer($server));
    }

    public function testHttpsDirectEstDetecte(): void
    {
        self::assertTrue(ClientIp::isSecure(['HTTPS' => 'on']));
        self::assertFalse(ClientIp::isSecure(['HTTPS' => 'off']));
    }

    public function testHttpsProvenantDUnProxyNonDeclareEstRefuse(): void
    {
        self::assertFalse(ClientIp::isSecure([
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]));
    }

    public function testUneOrigineAvecUnAutrePortEstRefusee(): void
    {
        $request = new Request('POST', '/api/test', [], [], [], [
            'HTTP_HOST' => 'localhost:8080',
            'HTTP_ORIGIN' => 'http://localhost:8081',
        ]);

        self::assertFalse($request->isSameOrigin());
    }

    public function testUneOrigineAvecUnAutreSchemaEstRefusee(): void
    {
        $request = new Request('POST', '/api/test', [], [], [], [
            'HTTP_HOST' => 'localhost:8080',
            'HTTP_ORIGIN' => 'https://localhost:8080',
        ]);

        self::assertFalse($request->isSameOrigin());
    }

    public function testUneOrigineIdentiqueEstAcceptee(): void
    {
        $request = new Request('POST', '/api/test', [], [], [], [
            'HTTP_HOST' => 'localhost:8080',
            'HTTP_ORIGIN' => 'http://localhost:8080',
        ]);

        self::assertTrue($request->isSameOrigin());
    }

    public function testUneRequeteSansOrigineEstAcceptee(): void
    {
        $request = new Request('POST', '/api/test', [], [], [], [
            'HTTP_HOST' => 'localhost:8080',
        ]);

        self::assertTrue($request->isSameOrigin());
    }
}
