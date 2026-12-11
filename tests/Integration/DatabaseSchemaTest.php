<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Config;
use App\Core\Database;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Intégration base de données : le schéma attendu est bien installé.
 *
 * Ces tests ne modifient rien. Ils échouent si la base n'est pas dans l'état
 * d'une installation complète (`php cli/install.php`).
 */
final class DatabaseSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        try {
            Database::connection();
        } catch (Throwable $e) {
            self::markTestSkipped('Base de données indisponible : ' . $e->getMessage());
        }
    }

    public function testLaConnexionCibleLaBaseConfiguree(): void
    {
        $base = (string) Database::scalar('SELECT DATABASE()');

        self::assertSame(Config::string('DB_DATABASE'), $base);
    }

    public function testLeSchemaCompteLesTablesAttendues(): void
    {
        $tables = (int) Database::scalar(
            "SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        );

        self::assertGreaterThanOrEqual(50, $tables, 'Schéma incomplet : l\'installation n\'a pas abouti.');
    }

    public function testLesVuesAnalytiquesExistent(): void
    {
        $vues = (int) Database::scalar(
            'SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()'
        );

        self::assertGreaterThanOrEqual(1, $vues);
    }

    /**
     * Tables indispensables au fonctionnement de la plateforme.
     *
     * @dataProvider tablesIndispensables
     */
    public function testUneTableIndispensableExiste(string $table): void
    {
        $existe = (int) Database::scalar(
            "SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema = DATABASE() AND table_name = :t",
            [':t' => $table]
        );

        self::assertSame(1, $existe, "Table manquante : {$table}");
    }

    /** @return array<string,array{string}> */
    public static function tablesIndispensables(): array
    {
        $tables = [
            'users', 'roles', 'permissions', 'user_roles', 'audit_log', 'settings',
            'products', 'categories', 'suppliers', 'customers', 'warehouses', 'locations',
            'stock_items', 'stock_movements', 'stock_reservations', 'inventories',
            'purchase_orders', 'goods_receipts', 'sales_orders', 'deliveries',
            'customer_returns', 'warehouse_tasks', 'events', 'alerts', 'notifications',
            'ai_conversations', 'ai_messages', 'demand_forecasts',
        ];

        return array_combine($tables, array_map(static fn (string $t): array => [$t], $tables));
    }

    public function testLeCompteAdministrateurExisteEtPorteSonRole(): void
    {
        $admin = Database::selectOne(
            "SELECT u.id, u.is_active, u.deleted_at
               FROM users u
               JOIN user_roles ur ON ur.user_id = u.id
               JOIN roles r ON r.id = ur.role_id
              WHERE r.code = 'ADMIN' AND u.deleted_at IS NULL
              LIMIT 1"
        );

        self::assertNotNull($admin, 'Aucun compte actif ne porte le rôle ADMIN.');
        self::assertSame(1, (int) $admin['is_active']);
    }

    public function testAucunMotDePasseNestStockeEnClair(): void
    {
        // Nowdoc : le backslash reste un backslash, le dollar n'est pas
        // interprété. Les motifs MySQL ciblent bcrypt ($2y$) et argon2.
        $sql = <<<'SQL'
            SELECT COUNT(*) FROM users
             WHERE password_hash NOT LIKE '\$2y\$%'
               AND password_hash NOT LIKE '\$argon2%'
            SQL;

        $enClair = (int) Database::scalar($sql);

        self::assertSame(0, $enClair, 'Des mots de passe ne sont pas hachés.');
    }

    public function testLesRequetesPrepareesLientCorrectementLesParametres(): void
    {
        // Un paramètre nommé réutilisé doit fonctionner : la liaison passe par
        // bindValue, jamais par une interpolation de chaîne.
        $resultat = Database::select(
            'SELECT :nom AS premiere, :nom AS seconde',
            [':nom' => 'StockMind']
        );

        self::assertSame('StockMind', $resultat[0]['premiere']);
        self::assertSame('StockMind', $resultat[0]['seconde']);
    }

    public function testUneInjectionDansUneRechercheNeRetournePasDeLignesIndues(): void
    {
        $lignes = Database::select(
            'SELECT COUNT(*) AS total FROM products WHERE name LIKE :terme',
            [':terme' => "%' OR '1'='1"]
        );

        self::assertSame(0, (int) $lignes[0]['total'], 'Une valeur liée a été interprétée comme du SQL.');
    }
}
