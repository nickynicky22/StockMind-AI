<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Validateur d'entrées.
 *
 * Les règles vérifiées ici sont celles qui protègent les données avant
 * d'atteindre la couche métier : présence, bornes, format d'e-mail,
 * comparaison de champs et politique de mot de passe.
 */
final class ValidatorTest extends TestCase
{
    public function testUnChampObligatoireManquantEstSignale(): void
    {
        $validateur = Validator::make([], ['nom' => 'required|string']);

        self::assertTrue($validateur->fails());
        self::assertStringContainsString('obligatoire', $validateur->firstError());
    }

    public function testLesBornesDeLongueurSontRespectees(): void
    {
        $tropCourt = Validator::make(['code' => 'ab'], ['code' => 'required|string|min:3']);
        $tropLong  = Validator::make(['code' => str_repeat('a', 11)], ['code' => 'required|string|max:10']);
        $conforme  = Validator::make(['code' => 'abc'], ['code' => 'required|string|min:3|max:10']);

        self::assertTrue($tropCourt->fails());
        self::assertTrue($tropLong->fails());
        self::assertTrue($conforme->passes());
    }

    public function testUneAdresseEmailInvalideEstRefusee(): void
    {
        $validateur = Validator::make(['email' => 'pas-un-email'], ['email' => 'required|email']);

        self::assertTrue($validateur->fails());
        self::assertStringContainsString('e-mail', $validateur->firstError());
    }

    public function testDeuxChampsIdentiquesSontVerifies(): void
    {
        $different = Validator::make(
            ['mot' => 'abc', 'confirmation' => 'abd'],
            ['mot' => 'required', 'confirmation' => 'same:mot']
        );
        $identique = Validator::make(
            ['mot' => 'abc', 'confirmation' => 'abc'],
            ['mot' => 'required', 'confirmation' => 'same:mot']
        );

        self::assertTrue($different->fails());
        self::assertTrue($identique->passes());
    }

    public function testUneValeurHorsListeEstRefusee(): void
    {
        $validateur = Validator::make(['statut' => 'INCONNU'], ['statut' => 'required|in:PENDING,APPROVED']);

        self::assertTrue($validateur->fails());
    }

    public function testUnChampNullableAbsentEstAccepte(): void
    {
        $validateur = Validator::make([], ['note' => 'nullable|string|max:100']);

        self::assertTrue($validateur->passes());
        self::assertArrayNotHasKey('note', $validateur->validated());
    }

    public function testLaRegleDeMotDePasseAppliqueLaPolitique(): void
    {
        $faible = Validator::make(['password' => 'court'], ['password' => 'required|password_strength']);

        self::assertTrue($faible->fails());
        self::assertStringContainsString('12 caractères', $faible->firstError());
    }

    public function testLaRegleDeMotDePasseRefuseLIdentifiantFourniEnContexte(): void
    {
        $validateur = Validator::make(
            ['username' => 'magasinier', 'password' => 'Magasinier2026!'],
            ['username' => 'required|string', 'password' => 'required|password_strength:username']
        );

        self::assertTrue($validateur->fails());
        self::assertArrayHasKey('password', $validateur->errors());
    }

    public function testLaRegleDeMotDePasseRefuseLaPartieLocaleDeLEmail(): void
    {
        // Le mot de passe ne contient aucun mot de base : seul le contexte
        // (la partie locale de l'adresse) peut le faire refuser ici.
        $validateur = Validator::make(
            ['email' => 'achats@exemple.fr', 'password' => 'Achats2026!Quartz'],
            ['email' => 'required|email', 'password' => 'required|password_strength:email']
        );

        self::assertTrue($validateur->fails());
        self::assertArrayHasKey('password', $validateur->errors());
    }

    public function testUnMotDePasseConformeEstAccepte(): void
    {
        $validateur = Validator::make(
            ['username' => 'nouveau', 'email' => 'nouveau@exemple.fr', 'password' => 'Qu4rts-De-Mer2026!'],
            ['username' => 'required|string', 'email' => 'required|email', 'password' => 'required|password_strength:username,email']
        );

        self::assertTrue($validateur->passes(), $validateur->firstError());
    }

    public function testLeValidatedNeContientQueLesChampsValides(): void
    {
        $validateur = Validator::make(
            ['nom' => 'Entrepôt Sud', 'secret' => 'ignoré', 'ville' => 'Lyon'],
            ['nom' => 'required|string', 'ville' => 'required|string']
        );

        $valides = $validateur->validated();

        self::assertArrayHasKey('nom', $valides);
        self::assertArrayHasKey('ville', $valides);
        self::assertArrayNotHasKey('secret', $valides);
    }
}
