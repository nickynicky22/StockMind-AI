<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Config;
use App\Core\Database;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Garde-fou de configuration de la base.
 *
 * Une plateforme mise en ligne avec la configuration d'exemple (base sans mot
 * de passe) est une plateforme ouverte. Le démarrage doit donc être refusé
 * explicitement en production, tandis qu'un poste de développement reste
 * utilisable sans mot de passe MySQL.
 */
final class DatabaseConfigurationTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $sauvegarde = [];

    protected function setUp(): void
    {
        $this->sauvegarde = Config::all();
    }

    protected function tearDown(): void
    {
        $this->forcerConfiguration($this->sauvegarde);
    }

    /** Écrit la configuration en mémoire (aucune relecture de fichier). */
    private function forcerConfiguration(array $elements): void
    {
        $propriete = (new ReflectionClass(Config::class))->getProperty('items');
        $propriete->setAccessible(true);
        $propriete->setValue(null, $elements);
    }

    private function configuration(string $environnement, string $motDePasse): void
    {
        $this->forcerConfiguration([
            'APP_ENV'     => $environnement,
            'DB_HOST'     => '127.0.0.1',
            'DB_DATABASE' => 'stockmind_ai',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => $motDePasse,
        ]);
    }

    public function testLaProductionRefuseUneBaseSansMotDePasse(): void
    {
        $this->configuration('production', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/DB_PASSWORD/');

        Database::assertConfiguration();
    }

    public function testLaProductionAccepteUnMotDePasseDefini(): void
    {
        $this->configuration('production', 'MotDePasseBase2026!');

        Database::assertConfiguration();

        self::assertNotSame('', Config::string('DB_PASSWORD'));
    }

    public function testLEnvironnementLocalAccepteUneBaseSansMotDePasse(): void
    {
        $this->configuration('local', '');

        Database::assertConfiguration();

        self::assertSame('local', Config::string('APP_ENV'));
    }

    public function testLEnvironnementDeTestAccepteUneBaseSansMotDePasse(): void
    {
        $this->configuration('testing', '');

        Database::assertConfiguration();

        self::assertSame('testing', Config::string('APP_ENV'));
    }

    public function testLaConfigurationParDefautEstLaProduction(): void
    {
        // Si le .env est absent, la configuration par défaut doit être la plus
        // stricte : APP_ENV=production, donc mot de passe de base obligatoire.
        $this->forcerConfiguration([]);

        $this->expectException(RuntimeException::class);

        Database::assertConfiguration();
    }
}
