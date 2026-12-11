<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Migrator;
use PHPUnit\Framework\TestCase;

/**
 * Découverte des migrations, sans connexion à la base.
 */
final class MigratorTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/stockmind_migrations_' . bin2hex(random_bytes(4));
        mkdir($this->dossier, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier . '/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        rmdir($this->dossier);
    }

    public function testLesMigrationsSontTrieesParVersion(): void
    {
        file_put_contents($this->dossier . '/20260102_000001_seconde.sql', 'SELECT 2;');
        file_put_contents($this->dossier . '/20260101_000001_premiere.sql', 'SELECT 1;');

        $versions = array_keys(Migrator::discover($this->dossier));

        self::assertSame(['20260101_000001_premiere', '20260102_000001_seconde'], $versions);
    }

    public function testChaqueMigrationPorteUneEmpreinteSha256(): void
    {
        file_put_contents($this->dossier . '/20260101_000001_premiere.sql', 'SELECT 1;');

        $migration = Migrator::discover($this->dossier)['20260101_000001_premiere'];

        self::assertSame(64, strlen($migration['checksum']));
        self::assertSame(hash('sha256', 'SELECT 1;'), $migration['checksum']);
    }

    public function testUnNomInvalideEstRefuse(): void
    {
        file_put_contents($this->dossier . '/migration_libre.sql', 'SELECT 1;');

        $this->expectException(\RuntimeException::class);
        Migrator::discover($this->dossier);
    }

    public function testDeuxFichiersPourLaMemeVersionSontRefuses(): void
    {
        file_put_contents($this->dossier . '/20260101_000001_doublon.sql', 'SELECT 1;');
        file_put_contents($this->dossier . '/20260101_000001_doublon.php', '<?php return static function (): void {};');

        $this->expectException(\RuntimeException::class);
        Migrator::discover($this->dossier);
    }
}
