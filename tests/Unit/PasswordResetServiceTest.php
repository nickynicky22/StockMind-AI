<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Config;
use App\Services\MailService;
use App\Services\PasswordResetService;
use PHPUnit\Framework\TestCase;

/**
 * Contrôles sans base de données des services de réinitialisation et d'e-mail.
 */
final class PasswordResetServiceTest extends TestCase
{
    public function testUnJetonTropCourtEstRefuse(): void
    {
        $resultat = PasswordResetService::reset('abc', 'Qu4rts-De-Mer2026!', 'Qu4rts-De-Mer2026!');

        self::assertFalse($resultat['ok']);
        self::assertSame('token', $resultat['field']);
    }

    public function testUnJetonNonHexadecimalEstRefuse(): void
    {
        $resultat = PasswordResetService::reset(str_repeat('z', 64), 'Qu4rts-De-Mer2026!', 'Qu4rts-De-Mer2026!');

        self::assertFalse($resultat['ok']);
        self::assertSame('token', $resultat['field']);
    }

    public function testUneConfirmationDifferenteeEstRefuseeAvantLaBase(): void
    {
        $resultat = PasswordResetService::reset(
            str_repeat('a', 64),
            'Qu4rts-De-Mer2026!',
            'Autre-Mot-De-Passe2026!'
        );

        self::assertFalse($resultat['ok']);
        self::assertSame('confirm_password', $resultat['field']);
        self::assertStringContainsString('correspondent pas', $resultat['message']);
    }

    public function testUneAdresseEmailInvalideNEstPasEnvoyee(): void
    {
        Config::load(dirname(__DIR__, 2) . '/.env');

        self::assertFalse(MailService::send('adresse-invalide', 'Sujet', 'Corps'));
    }
}
