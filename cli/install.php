<?php
declare(strict_types=1);

/**
 * Installateur en ligne de commande.
 *
 * Usage :
 *   php cli/install.php              Installation complète (schéma + données)
 *   php cli/install.php --schema     Schéma uniquement
 *   php cli/install.php --seed       Données de démonstration uniquement
 *   php cli/install.php --reset      Supprime toutes les tables puis réinstalle
 *   php cli/install.php --force-password-change
 *                                    Marque tous les comptes comme devant
 *                                    renouveler leur mot de passe
 */

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Seeders\NetworkSeeder;
use App\Seeders\OperationsSeeder;
use App\Seeders\ReferenceSeeder;

require_once __DIR__ . '/../bootstrap/autoload.php';

// L'application n'est pas encore disponible : on charge la configuration seule.
// STOCKMIND_ENV_FILE permet d'installer une base de staging isolée.
$envFile = getenv('STOCKMIND_ENV_FILE');
Config::load(is_string($envFile) && $envFile !== '' ? $envFile : __DIR__ . '/../.env');
date_default_timezone_set(Config::string('APP_TIMEZONE', 'Africa/Abidjan'));

$options = $argv ?? [];
$doSchema = true;
$doSeed   = true;
$doReset  = in_array('--reset', $options, true);
$doForcePwd = in_array('--force-password-change', $options, true);

if (in_array('--schema', $options, true) && !in_array('--seed', $options, true)) {
    $doSeed = false;
}
if (in_array('--seed', $options, true) && !in_array('--schema', $options, true)) {
    $doSchema = false;
}

function banner(string $text): void
{
    echo "\n" . str_repeat('═', 66) . "\n  " . $text . "\n" . str_repeat('═', 66) . "\n";
}

function step(string $label, callable $callback): mixed
{
    $start = microtime(true);
    echo str_pad("  ▸ {$label}", 58, ' ');
    try {
        $result = $callback();
        $elapsed = number_format((microtime(true) - $start) * 1000, 0);
        $summary = is_array($result) ? array_sum(array_filter($result, 'is_numeric')) : $result;
        echo "[OK] {$summary} ({$elapsed} ms)\n";
        return $result;
    } catch (\Throwable $e) {
        echo "[ÉCHEC]\n";
        echo '     ↳ ' . $e->getMessage() . "\n";
        if (Config::isDebug()) {
            echo '     ↳ ' . $e->getFile() . ':' . $e->getLine() . "\n";
        }
        throw $e;
    }
}

banner('STOCKMIND AI — INSTALLATION');

echo '  Base de données : ' . Config::string('DB_DATABASE') . ' @ ' . Config::string('DB_HOST') . ':' . Config::int('DB_PORT') . "\n";
echo '  Environnement   : ' . Config::string('APP_ENV') . "\n";

// ---------------------------------------------------------------------------
// 1. Connexion au serveur (sans sélectionner la base, pour pouvoir la créer)
// ---------------------------------------------------------------------------
banner('1. BASE DE DONNÉES');

step('Connexion au serveur MySQL', static function (): string {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;charset=%s',
        Config::string('DB_HOST', '127.0.0.1'),
        Config::int('DB_PORT', 3306),
        Config::string('DB_CHARSET', 'utf8mb4')
    );

    $pdo = new PDO($dsn, Config::string('DB_USERNAME', 'root'), Config::string('DB_PASSWORD', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    return 'MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn();
});

step('Création de la base « ' . Config::string('DB_DATABASE') . ' »', static function (): string {
    // La base peut ne pas exister : on se connecte au serveur sans `dbname`.
    // Une connexion via Database::connection() échouerait ici sur une base vierge.
    $dsn = sprintf(
        'mysql:host=%s;port=%d;charset=%s',
        Config::string('DB_HOST', '127.0.0.1'),
        Config::int('DB_PORT', 3306),
        Config::string('DB_CHARSET', 'utf8mb4')
    );
    $pdo = new PDO(
        $dsn,
        Config::string('DB_USERNAME', 'root'),
        Config::string('DB_PASSWORD', ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $db = Config::string('DB_DATABASE');
    // utf8mb4_unicode_ci est commun à MySQL 5.7+/8 et MariaDB ; la collation
    // 0900_ai_ci n'existe pas sous MariaDB et ferait échouer l'installation.
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$db}`");
    return 'OK';
});

if ($doReset) {
    step('Suppression des tables existantes (--reset)', static function (): int {
        $pdo = Database::connection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $tables = Database::select(
            "SELECT table_name AS t FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        );
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . $table['t'] . '`');
        }

        $views = Database::select(
            "SELECT table_name AS v FROM information_schema.views WHERE table_schema = DATABASE()"
        );
        foreach ($views as $view) {
            $pdo->exec('DROP VIEW IF EXISTS `' . $view['v'] . '`');
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        return count($tables) + count($views);
    });
}

// ---------------------------------------------------------------------------
// 2. Schéma
// ---------------------------------------------------------------------------
if ($doSchema) {
    banner('2. SCHÉMA RELATIONNEL');

    step('Application du schéma (database/schema.sql)', static function (): int {
        $sqlFile = __DIR__ . '/../database/schema.sql';
        if (!is_file($sqlFile)) {
            throw new RuntimeException('Fichier database/schema.sql introuvable.');
        }

        $pdo = Database::connection();
        $sql = (string) file_get_contents($sqlFile);

        // Normalisation des fins de ligne puis découpage sur les points-virgules.
        // Les instructions du schéma ne contiennent aucun point-virgule interne,
        // ce découpage est donc sûr.
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);

        $statements = [];
        foreach (explode(";\n", $sql) as $chunk) {
            // Les commentaires sont retirés LIGNE PAR LIGNE : une instruction
            // précédée d'un commentaire doit être conservée, pas éliminée.
            $lines = [];
            foreach (explode("\n", $chunk) as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                    continue;
                }
                $lines[] = $line;
            }

            $statement = trim(implode("\n", $lines));
            if ($statement !== '') {
                $statements[] = $statement;
            }
        }

        $index = 0;
        foreach ($statements as $statement) {
            $index++;
            try {
                $pdo->exec($statement);
            } catch (\PDOException $e) {
                $preview = substr(preg_replace('/\s+/', ' ', $statement) ?? '', 0, 140);
                throw new RuntimeException(
                    "Instruction #{$index} en échec : {$preview}… → " . $e->getMessage(),
                    0,
                    $e
                );
            }
        }

        // Contrôle : le schéma doit produire l'intégralité des tables attendues
        $created = (int) Database::scalar(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        );
        if ($created < 50) {
            throw new RuntimeException(sprintf(
                'Schéma incomplet : %d tables créées sur environ 63 attendues. Vérifiez database/schema.sql.',
                $created
            ));
        }

        return $created;
    });

    step('Migrations de base de données', static function (): int {
        $appliquees = Migrator::migrate(__DIR__ . '/../database/migrations', static function (string $version, string $description): void {
            echo "\n     ↳ {$version} — {$description}";
        });
        return count($appliquees);
    });
}

// ---------------------------------------------------------------------------
// 3. Données de référence
// ---------------------------------------------------------------------------
if ($doSeed) {
    banner('3. DONNÉES DE RÉFÉRENCE');

    step('Sécurité, référentiels, paramètres, documentation', static fn (): array => ReferenceSeeder::run());
    step('Réseau logistique, tiers et catalogue produit', static fn (): array => NetworkSeeder::run());

    banner('4. HISTORIQUE OPÉRATIONNEL (12 MOIS)');

    step('Lots, stocks, achats, ventes, retours, alertes, IA', static fn (): array => OperationsSeeder::run());

    // Le renouvellement obligatoire couvre les comptes déjà présents, qu'ils
    // viennent d'être créés ou qu'ils existaient avant cette exécution.
    if ($doForcePwd || Config::bool('SECURITY_FORCE_PASSWORD_CHANGE', true)) {
        step('Renouvellement du mot de passe imposé aux comptes existants', static function (): int {
            return Database::update('users', ['must_change_pwd' => 1], 'deleted_at IS NULL');
        });
    }
}

// ---------------------------------------------------------------------------
// 5. Vérification finale
// ---------------------------------------------------------------------------
banner('5. VÉRIFICATION');

$summary = [
    'Utilisateurs'           => (int) Database::scalar('SELECT COUNT(*) FROM users'),
    'Rôles'                  => (int) Database::scalar('SELECT COUNT(*) FROM roles'),
    'Permissions'            => (int) Database::scalar('SELECT COUNT(*) FROM permissions'),
    'Produits'               => (int) Database::scalar('SELECT COUNT(*) FROM products'),
    'Fournisseurs'           => (int) Database::scalar('SELECT COUNT(*) FROM suppliers'),
    'Clients'                => (int) Database::scalar('SELECT COUNT(*) FROM customers'),
    'Contacts'               => (int) Database::scalar('SELECT COUNT(*) FROM contacts'),
    'Variantes produits'     => (int) Database::scalar('SELECT COUNT(*) FROM product_variants'),
    'Numéros de série'       => (int) Database::scalar('SELECT COUNT(*) FROM serial_numbers'),
    'Entrepôts'              => (int) Database::scalar('SELECT COUNT(*) FROM warehouses'),
    'Emplacements'           => (int) Database::scalar('SELECT COUNT(*) FROM locations'),
    'Lignes de stock'        => (int) Database::scalar('SELECT COUNT(*) FROM stock_items'),
    'Mouvements de stock'    => (int) Database::scalar('SELECT COUNT(*) FROM stock_movements'),
    'Commandes fournisseurs' => (int) Database::scalar('SELECT COUNT(*) FROM purchase_orders'),
    'Réceptions'             => (int) Database::scalar('SELECT COUNT(*) FROM goods_receipts'),
    'Commandes clients'      => (int) Database::scalar('SELECT COUNT(*) FROM sales_orders'),
    'Livraisons'             => (int) Database::scalar('SELECT COUNT(*) FROM deliveries'),
    'Retours clients'        => (int) Database::scalar('SELECT COUNT(*) FROM customer_returns'),
    'Inventaires'            => (int) Database::scalar('SELECT COUNT(*) FROM inventories'),
    'Alertes'                => (int) Database::scalar('SELECT COUNT(*) FROM alerts'),
    'Événements'             => (int) Database::scalar('SELECT COUNT(*) FROM events'),
    'Prévisions'             => (int) Database::scalar('SELECT COUNT(*) FROM demand_forecasts'),
    'Anomalies détectées'    => (int) Database::scalar('SELECT COUNT(*) FROM anomaly_detections'),
    'Documents internes'     => (int) Database::scalar('SELECT COUNT(*) FROM documents'),
];

foreach ($summary as $label => $value) {
    printf("  %-26s %s\n", $label, number_format($value, 0, ',', ' '));
}

banner('INSTALLATION TERMINÉE');
echo "  URL de la plateforme : " . Config::string('APP_URL') . "\n\n";
echo "  COMPTES DE DÉMONSTRATION (mot de passe commun) :\n";
foreach (ReferenceSeeder::userDefinitions() as [$username, $email, $firstName, $lastName, $role]) {
    printf("    %-12s %-18s %s\n", $username, $role, $email);
}
echo "\n  Mot de passe provisoire : " . ReferenceSeeder::DEFAULT_PASSWORD . "\n";

$renouvellementForce = $doForcePwd || Config::bool('SECURITY_FORCE_PASSWORD_CHANGE', true);
if ($renouvellementForce) {
    echo "  ✔ Renouvellement obligatoire actif : chaque compte devra définir son\n";
    echo "    propre mot de passe dès la première connexion.\n\n";
} else {
    echo "  ⚠ SECURITY_FORCE_PASSWORD_CHANGE=false : les mots de passe de\n";
    echo "    démonstration restent utilisables. Activez l'option en production.\n\n";
}
