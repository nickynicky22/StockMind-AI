<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\EventBus;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Catalogue d'événements et branchement des écouteurs.
 *
 * Deux régressions sont ici surveillées, toutes deux constatées en production :
 *
 *  1. un écouteur ciblé était aussi enregistré sur le joker « * », si bien qu'un
 *     message propre à un cas (« Rupture de stock détectée ») était recopié sur
 *     tous les autres événements ;
 *  2. un type d'événement émis sans être déclaré au catalogue produisait un
 *     avertissement à chaque occurrence.
 */
final class EventCatalogTest extends TestCase
{
    /** Types construits dynamiquement (statuts, décisions) et leurs valeurs possibles. */
    private const TYPES_DYNAMIQUES = [
        'PURCHASE_ORDER_PENDING_APPROVAL', 'PURCHASE_ORDER_APPROVED', 'PURCHASE_ORDER_SENT',
        'PURCHASE_ORDER_ACKNOWLEDGED', 'PURCHASE_ORDER_RECEIVED', 'PURCHASE_ORDER_CLOSED',
        'PURCHASE_ORDER_CANCELLED', 'PURCHASE_ORDER_DISPUTED',
        'DECISION_APPROVED', 'DECISION_REJECTED',
        'PURCHASE_REQUEST_APPROVED', 'PURCHASE_REQUEST_REJECTED',
        // StockService::eventForType()
        'STOCK_RECEIVED', 'STOCK_PUTAWAY', 'ORDER_SHIPPED', 'STOCK_TRANSFERRED',
        'STOCK_ADJUSTED', 'RETURN_RECEIVED',
        // StockService : enregistrement générique par type d'opération
        'STOCK_RESERVED', 'STOCK_RELEASED', 'STOCK_BLOCKED', 'STOCK_UNBLOCKED',
    ];

    public function testLeCatalogueNeContientPasDeDoublon(): void
    {
        $doublons = array_keys(array_filter(array_count_values(EventBus::CATALOG), static fn (int $n): bool => $n > 1));

        self::assertSame([], $doublons, 'Types déclarés plusieurs fois : ' . implode(', ', $doublons));
    }

    public function testTousLesTypesSontEnMajusculesEtNonVides(): void
    {
        foreach (EventBus::CATALOG as $type) {
            self::assertMatchesRegularExpression('/^[A-Z][A-Z0-9_]*$/', $type, "Type invalide : {$type}");
        }
    }

    public function testTousLesTypesEmisLitteralementSontDeclares(): void
    {
        $fichiers = $this->fichiersPhp(stockmind_test_base('app'));
        $absents = [];
        $trouves = 0;

        foreach ($fichiers as $fichier) {
            $code = (string) file_get_contents($fichier);
            if (!str_contains($code, 'EventBus::emit')) {
                continue;
            }            // Un littéral suivi d'une concaténation n'est qu'un préfixe : les
            // types réellement produits sont listés dans TYPES_DYNAMIQUES.
            preg_match_all(
                "/EventBus::emit\\(\\s*'([A-Z][A-Z0-9_]*)'\\s*[,)]/",
                $code,
                $correspondances
            );

            foreach ($correspondances[1] as $type) {
                $trouves++;
                if (!in_array($type, EventBus::CATALOG, true)) {
                    $absents[] = $type . ' (' . basename($fichier) . ')';
                }
            }
        }

        self::assertGreaterThan(15, $trouves, 'Le balayage n\'a trouvé presque aucun type émis : le motif de recherche est probablement obsolète.');
        self::assertSame([], array_unique($absents), 'Types émis mais absents du catalogue : ' . implode(', ', array_unique($absents)));
    }

    public function testLesTypesConstruitsDynamiquementSontDeclares(): void
    {
        $absents = [];
        foreach (self::TYPES_DYNAMIQUES as $type) {
            if (!in_array($type, EventBus::CATALOG, true)) {
                $absents[] = $type;
            }
        }

        self::assertSame([], $absents, 'Types dynamiques absents du catalogue : ' . implode(', ', $absents));
    }

    public function testUnEcouteurCibleNEstPasBrancheSurLeJoker(): void
    {
        $listeners = $this->listeners();
        $listeners->setValue(null, []);

        EventBus::listen('STOCK_OUT', static function (): void {
        });

        $enregistres = $listeners->getValue();

        self::assertArrayHasKey('STOCK_OUT', $enregistres);
        self::assertArrayNotHasKey(
            '*',
            $enregistres,
            'Un écouteur ciblé ne doit jamais être branché sur le joker : il recevrait tous les événements.'
        );
    }

    public function testUnEcouteurGlobalNEstBrancheQueSurLeJoker(): void
    {
        $listeners = $this->listeners();
        $listeners->setValue(null, []);

        EventBus::listenAll(static function (): void {
        });

        $enregistres = $listeners->getValue();

        self::assertArrayHasKey('*', $enregistres);
        self::assertCount(1, $enregistres);
    }

    public function testLeNomDuTypeEstNormaliseEnMajuscules(): void
    {
        $listeners = $this->listeners();
        $listeners->setValue(null, []);

        EventBus::listen('stock_out', static function (): void {
        });

        self::assertArrayHasKey('STOCK_OUT', $listeners->getValue());
    }

    /** Accès à l'état interne des écouteurs (propriété privée statique). */
    private function listeners(): \ReflectionProperty
    {
        $propriete = (new ReflectionClass(EventBus::class))->getProperty('listeners');
        $propriete->setAccessible(true);

        return $propriete;
    }

    /**
     * Tous les fichiers PHP d'un répertoire.
     *
     * @return string[]
     */
    private function fichiersPhp(string $racine): array
    {
        $fichiers = [];
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine));

        foreach ($iterateur as $fichier) {
            if ($fichier instanceof \SplFileInfo && $fichier->isFile() && $fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        sort($fichiers);

        return $fichiers;
    }
}
