<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Database;
use App\Core\EventBus;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Bus d'événements — persistance réelle.
 *
 * Le point vérifié est celui qui a produit le plus d'erreurs en exploitation :
 * chaque type déclaré au catalogue doit pouvoir être émis et enregistré sans
 * échec ni avertissement « événement hors catalogue ».
 *
 * Toutes les écritures sont faites dans une transaction annulée en fin de test :
 * la base de démonstration reste intacte.
 */
final class EventBusPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        try {
            Database::connection();
        } catch (Throwable $e) {
            self::markTestSkipped('Base de données indisponible : ' . $e->getMessage());
        }
    }

    public function testTousLesTypesDuCatalogueSontPersistesSansEchec(): void
    {
        $persistes = [];
        $trouvesEnBase = null;

        try {
            Database::transaction(static function () use (&$persistes, &$trouvesEnBase): void {
                foreach (EventBus::CATALOG as $type) {
                    EventBus::emit($type, ['marqueur' => 'catalogue'], 'test-catalogue', null, 'INFO');
                    $persistes[] = $type;
                }

                // Relecture réelle : un échec d'insertion est intercepté par
                // EventBus et journalisé, il ne remonterait donc pas en exception.
                $trouvesEnBase = (int) Database::scalar(
                    "SELECT COUNT(*) FROM events WHERE aggregate_type = 'test-catalogue'"
                );

                // Une transaction annulée à la fin : le test ne laisse aucune trace.
                throw new RuntimeException('__ROLLBACK__');
            });
        } catch (RuntimeException $e) {
            self::assertSame('__ROLLBACK__', $e->getMessage(), 'Le retour arrière du test a échoué.');
        }

        self::assertSame(
            EventBus::CATALOG,
            $persistes,
            'Chaque type déclaré doit avoir été émis exactement une fois.'
        );

        self::assertSame(
            count(EventBus::CATALOG),
            $trouvesEnBase,
            'Tous les types déclarés doivent être réellement enregistrés en base.'
        );
    }

    public function testLEnregistrementContientLeTypeEtLaChargeUtile(): void
    {
        $marqueur = 'test-payload-' . bin2hex(random_bytes(4));
        $ligne = null;

        try {
            Database::transaction(static function () use ($marqueur, &$ligne): void {
                EventBus::emit('STOCK_ADJUSTED', ['marqueur' => $marqueur, 'quantity' => 3.5], 'test', 42, 'NOTICE');

                $ligne = Database::selectOne(
                    'SELECT event_type, aggregate_type, aggregate_id, payload, severity
                       FROM events WHERE aggregate_type = :a ORDER BY id DESC LIMIT 1',
                    [':a' => 'test']
                );

                throw new RuntimeException('__ROLLBACK__');
            });
        } catch (RuntimeException $e) {
            self::assertSame('__ROLLBACK__', $e->getMessage());
        }

        self::assertNotNull($ligne, 'L\'événement n\'a pas été enregistré.');
        self::assertSame('STOCK_ADJUSTED', $ligne['event_type']);
        self::assertSame('42', (string) $ligne['aggregate_id']);
        self::assertSame('NOTICE', $ligne['severity']);

        $charge = json_decode((string) $ligne['payload'], true);
        self::assertIsArray($charge);
        self::assertSame($marqueur, $charge['marqueur']);
        self::assertSame(3.5, (float) $charge['quantity']);
    }

    public function testUnEcouteurCibleNeRecoitQueSonPropreType(): void
    {
        $recus = [];

        EventBus::listen('STOCK_ADJUSTED', static function (string $type) use (&$recus): void {
            $recus[] = $type;
        });

        try {
            Database::transaction(static function (): void {
                EventBus::emit('STOCK_ADJUSTED', [], 'test');
                EventBus::emit('ORDER_CREATED', [], 'test');

                throw new RuntimeException('__ROLLBACK__');
            });
        } catch (RuntimeException $e) {
            self::assertSame('__ROLLBACK__', $e->getMessage());
        }

        self::assertSame(
            ['STOCK_ADJUSTED'],
            $recus,
            'Un écouteur ciblé a reçu un événement qui ne le concerne pas.'
        );
    }

    public function testUnEcouteurDefaillantNInterromptPasLOperationMetier(): void
    {
        $apres = false;

        EventBus::listen('ORDER_CREATED', static function (): void {
            throw new RuntimeException('Écouteur défaillant simulé');
        });
        EventBus::listen('ORDER_CREATED', static function () use (&$apres): void {
            $apres = true;
        });

        try {
            Database::transaction(static function (): void {
                EventBus::emit('ORDER_CREATED', [], 'test');

                throw new RuntimeException('__ROLLBACK__');
            });
        } catch (RuntimeException $e) {
            self::assertSame('__ROLLBACK__', $e->getMessage());
        }

        self::assertTrue($apres, 'Un écouteur en échec a empêché les suivants de s\'exécuter.');
    }

    public function testLesStatistiquesDevenementsSontCalculables(): void
    {
        $statistiques = EventBus::statistics(7);

        self::assertArrayHasKey('by_type', $statistiques);
        self::assertArrayHasKey('by_day', $statistiques);
        self::assertArrayHasKey('total', $statistiques);
        self::assertArrayHasKey('errors', $statistiques);
        self::assertIsInt($statistiques['total']);
    }
}
