<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\PasswordPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Politique de complexité des mots de passe.
 *
 * Ces règles protègent l'accès à la plateforme : elles sont vérifiées côté
 * serveur à la création de compte, au changement volontaire et à la
 * réinitialisation par un administrateur.
 */
final class PasswordPolicyTest extends TestCase
{
    public function testUnMotDePasseLongEtComposeEstAccepte(): void
    {
        self::assertNull(PasswordPolicy::check('Qu4rts-De-Mer2026!'));
    }

    public function testLeMotDePasseDeDemonstrationEstRefuseCommeNouveauMotDePasse(): void
    {
        // Le mot de passe livré avec le jeu de démonstration reprend le nom du
        // produit : il permet de se connecter une première fois, mais ne doit
        // pas pouvoir être conservé. C'est ce qui donne son sens au changement
        // obligatoire à la première connexion.
        $erreur = PasswordPolicy::check(\App\Seeders\ReferenceSeeder::DEFAULT_PASSWORD);

        self::assertNotNull($erreur);
        self::assertStringContainsString('courant', $erreur);
    }

    public function testLesSubstitutionsDeChiffresSontDetectees(): void
    {
        // « P4ssw0rd!2026b » se lit « password!biobe » une fois normalisé.
        self::assertNotNull(PasswordPolicy::check('P4ssw0rd!2026b'));
    }

    public function testUnMotDePasseTropCourtEstRefuse(): void
    {
        $erreur = PasswordPolicy::check('Court1!a');

        self::assertNotNull($erreur);
        self::assertStringContainsString((string) PasswordPolicy::MIN_LENGTH, $erreur);
    }

    /**
     * Chaque classe de caractères manquante doit être signalée nommément.
     *
     * @dataProvider classesManquantes
     */
    public function testChaqueClasseDeCaracteresEstExigee(string $motDePasse, string $classeAttendue): void
    {
        $erreur = PasswordPolicy::check($motDePasse);

        self::assertNotNull($erreur);
        self::assertStringContainsString($classeAttendue, $erreur);
    }

    /** @return array<string,array{string,string}> */
    public static function classesManquantes(): array
    {
        return [
            'sans majuscule' => ['minuscule2026!x', 'majuscule'],
            'sans minuscule' => ['MAJUSCULE2026!X', 'minuscule'],
            'sans chiffre'   => ['MotDePasse!abc', 'chiffre'],
            'sans spécial'   => ['MotDePasse2026x', 'caractère spécial'],
        ];
    }

    public function testUnMotDePasseTropRepanduEstRefuse(): void
    {
        // Longueur et familles de caractères satisfaites : seul le mot de base
        // contenu dans le mot de passe peut le faire refuser ici.
        $erreur = PasswordPolicy::check('Azerty2026!xY');

        self::assertNotNull($erreur);
        self::assertStringContainsString('courant', $erreur);
    }

    public function testUnMotDePasseContenantLIdentifiantEstRefuse(): void
    {
        $erreur = PasswordPolicy::check('Admin2026!Solide', ['admin', 'admin@stockmind.local', 'admin']);

        self::assertNotNull($erreur);
        self::assertStringContainsString('identifiant', $erreur);
    }

    public function testUnMotDePasseContenantLaPartieLocaleDeLEmailEstRefuse(): void
    {
        $erreur = PasswordPolicy::check('Direction2026!Solide', ['direction', 'direction@exemple.fr', 'direction']);

        self::assertNotNull($erreur);
    }

    public function testLeContexteEstIgnoreQuandIlEstTropCourtPourEtreSignificatif(): void
    {
        // Un contexte de moins de 3 caractères est trop banal pour être opposé
        // à l'utilisateur (un identifiant « a » interdirait trop de mots).
        self::assertNull(PasswordPolicy::check('Qu4rts-De-Mer2026!', ['a', '']));
    }

    public function testLaDescriptionAnnonceLaLongueurMinimale(): void
    {
        self::assertStringContainsString((string) PasswordPolicy::MIN_LENGTH, PasswordPolicy::describe());
    }

    public function testUnMotDePasseTropLongEstRefuse(): void
    {
        $erreur = PasswordPolicy::check(str_repeat('Aa1!', 60));

        self::assertNotNull($erreur);
        self::assertStringContainsString((string) PasswordPolicy::MAX_LENGTH, $erreur);
    }
}
