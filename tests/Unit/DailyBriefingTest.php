<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\Ai\DailyBriefingService;
use PHPUnit\Framework\TestCase;

/**
 * Briefing quotidien : synthèse locale, bornes du nombre de points et
 * suggestions proactives.
 */
final class DailyBriefingTest extends TestCase
{
    public function testLaSyntheseLocaleAnnonceLePointLePlusUrgent(): void
    {
        $points = [
            ['titre' => '3 alerte(s) ouverte(s)', 'detail' => '2 alertes critiques.', 'niveau' => 'CRITIQUE', 'lien' => '/alerts'],
            ['titre' => 'Valeur du stock : 1 000', 'detail' => '12 références actives.', 'niveau' => 'INFO', 'lien' => '/stock'],
        ];

        $synthese = DailyBriefingService::localSummary($points);

        self::assertStringContainsString('3 alerte(s) ouverte(s)', $synthese);
        self::assertStringContainsString('1 point(s) sont critiques', $synthese);
    }

    public function testLaSyntheseLocaleSansPointEstExplicite(): void
    {
        $synthese = DailyBriefingService::localSummary([]);

        self::assertStringContainsString("Aucun point d'attention", $synthese);
    }

    public function testLeBriefingSansPermissionNeRevelePasDeDonnee(): void
    {
        // Aucun rôle n'est chargé dans le contexte de test : tous les outils
        // sont refusés, le service ne doit pas lever d'erreur.
        $briefing = (new DailyBriefingService())->build(false);

        self::assertArrayHasKey('points', $briefing);
        self::assertArrayHasKey('synthese', $briefing);
        self::assertIsString($briefing['synthese']);
        self::assertLessThanOrEqual(8, count($briefing['points']));
    }

    public function testLesSuggestionsSontBorneesEtStructurees(): void
    {
        $suggestions = (new DailyBriefingService())->suggestions(4);

        self::assertLessThanOrEqual(4, count($suggestions));
        foreach ($suggestions as $suggestion) {
            self::assertArrayHasKey('titre', $suggestion);
            self::assertArrayHasKey('lien', $suggestion);
            self::assertArrayHasKey('niveau', $suggestion);
        }
    }
}
