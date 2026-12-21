<?php
declare(strict_types=1);

/**
 * Export des deux scripts SQL livrables du lot 4.
 *
 *   php cli/export-sql.php            génère database/stockmind_ai_demo.sql
 *                                     et database/stockmind_ai_production.sql
 *   php cli/export-sql.php --check    vérifie que les deux fichiers existent
 *
 * Le script de démonstration part de la base courante (install.php --reset),
 * supprime les artefacts de test, conserve une seule génération de prévisions
 * et recommandations, et injecte des exemples dans transfers, simulations et
 * product_barcodes afin qu'aucun écran ne s'ouvre vide.
 *
 * Le script de production ne contient que le schéma, les référentiels, les
 * rôles/permissions et un seul administrateur (mot de passe provisoire à
 * changer). Aucune donnée fictive.
 */

use App\Core\Config;
use App\Core\Database;

require_once __DIR__ . '/../bootstrap/autoload.php';

Config::load(__DIR__ . '/../.env');
date_default_timezone_set(Config::string('APP_TIMEZONE', 'Africa/Abidjan'));

if (in_array('--check', $argv, true)) {
    foreach (['stockmind_ai_demo.sql', 'stockmind_ai_production.sql'] as $f) {
        $p = __DIR__ . '/../database/' . $f;
        printf("  %-32s %s (%d octets)\n", $f, is_file($p) ? 'OK' : 'MANQUANT', is_file($p) ? (int) filesize($p) : 0);
    }
    exit(0);
}

$pdo = Database::connection();
$dbName = Config::string('DB_DATABASE', 'stockmind_ai');
$demo = __DIR__ . '/../database/stockmind_ai_demo.sql';
$prod = __DIR__ . '/../database/stockmind_ai_production.sql';

// ---------------------------------------------------------------------------
// Étape 1 — nettoyage de la base courante (artefacts de test)
// ---------------------------------------------------------------------------

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

// 1.1 Comptes de test laissés par les suites de sécurité (secu_*_test_*, *@test.local)
$pdo->exec("DELETE FROM user_roles WHERE user_id IN (SELECT id FROM users WHERE username LIKE 'secu%' OR email LIKE '%@test.local')");
$pdo->exec("DELETE FROM audit_log WHERE username LIKE 'secu%' OR entity_label LIKE '%secu%' OR username IN (SELECT username FROM users WHERE email LIKE '%@test.local')");
$pdo->exec("DELETE FROM users WHERE username LIKE 'secu%' OR email LIKE '%@test.local'");

// 1.2 Journal de sécurité : tentative de connexion, sessions, notifications
$pdo->exec('TRUNCATE TABLE login_attempts');
$pdo->exec('TRUNCATE TABLE user_sessions');
$pdo->exec('TRUNCATE TABLE notifications');

// 1.3 Audit : on conserve uniquement les lignes dont l'utilisateur existe encore
$pdo->exec('DELETE FROM audit_log WHERE user_id IS NOT NULL AND user_id NOT IN (SELECT id FROM users)');
$pdo->exec('DELETE FROM audit_log WHERE username IS NOT NULL AND NOT EXISTS (SELECT 1 FROM users u WHERE u.username = audit_log.username)');

// 1.3b Bus d'événements : on purge les événements dont le payload porte un compte de test
$pdo->exec("DELETE FROM events WHERE payload LIKE '%secu%test%' OR payload LIKE '%@test.local%'");

// 1.4 Prévisions et recommandations : une seule génération (la plus récente)
$pdo->exec('DELETE FROM demand_forecasts WHERE created_at < (SELECT MAX(created_at) FROM (SELECT MAX(created_at) AS created_at FROM demand_forecasts) t)');
$pdo->exec('DELETE FROM ai_recommendations WHERE created_at < (SELECT MAX(created_at) FROM (SELECT MAX(created_at) AS created_at FROM ai_recommendations) t)');

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "  Nettoyage effectué : comptes de test, audit orphelin, sécurité, une seule génération.\n";

// ---------------------------------------------------------------------------
// Étape 2 — exemples pour transfers, transfer_lines, simulations, product_barcodes
// ---------------------------------------------------------------------------

$sampleCount = function (string $table): int {
    return (int) Database::scalar("SELECT COUNT(*) FROM `{$table}`");
};

if ($sampleCount('transfers') === 0) {
    $wh = Database::select("SELECT id FROM warehouses ORDER BY id LIMIT 2");
    if (count($wh) === 2) {
        [$from, $to] = [$wh[0]['id'], $wh[1]['id']];
        $now = date('Y-m-d H:i:s');

        $pdo->exec("INSERT INTO transfers (reference, transfer_type, from_warehouse_id, to_warehouse_id, status, priority, requested_by, expected_date, reason, created_at)
            VALUES
            ('TRF-2026-0001', 'INTER_WAREHOUSE', {$from}, {$to}, 'APPROVED', 'NORMAL', 1, DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Rééquilibrage de stock entre entrepôts', '{$now}'),
            ('TRF-2026-0002', 'REPLENISHMENT', {$to}, {$from}, 'IN_TRANSIT', 'HIGH', 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Réapprovisionnement urgence', '{$now}')");

        $t1 = (int) Database::scalar('SELECT id FROM transfers WHERE reference = "TRF-2026-0001"');
        $t2 = (int) Database::scalar('SELECT id FROM transfers WHERE reference = "TRF-2026-0002"');
        $loc = Database::select("SELECT id FROM locations ORDER BY id LIMIT 2");
        $l1 = $loc[0]['id'] ?? 'NULL';
        $l2 = $loc[1]['id'] ?? $l1;
        $pids = Database::select("SELECT id FROM products ORDER BY id LIMIT 3");

        foreach ($pids as $i => $p) {
            $tid = $i < 2 ? $t1 : $t2;
            $status = $i < 2 ? 'SHIPPED' : 'PENDING';
            $shipped = $i < 2 ? 5 : 0;
            $pdo->exec("INSERT INTO transfer_lines (transfer_id, product_id, from_location_id, to_location_id, qty_requested, qty_shipped, unit_cost, line_status, created_at)
                VALUES ({$tid}, {$p['id']}, {$l1}, {$l2}, 10, {$shipped}, 0, '{$status}', '{$now}')");
        }
        echo "  2 transferts + lignes d'exemple insérés.\n";
    }
}

if ($sampleCount('simulations') === 0) {
    $now = date('Y-m-d H:i:s');
    $samples = [
        ['SIM-2026-0001', 'Hausse demande +20 % (saison)', 'DEMAND_CHANGE', '{"change_pct":20}', 18.5],
        ['SIM-2026-0002', 'Retard fournisseur +5 j', 'SUPPLIER_DELAY', '{"delay_days":5}', 24.0],
    ];
    foreach ($samples as [$ref, $name, $type, $params, $risk]) {
        $results = '{"rupture_count":4,"surstock_count":10,"capital_immobilise":186779.78}';
        $baseline = '{"rupture_count":4,"surstock_count":10,"capital_immobilise":186779.78}';
        $summary = "Scénario « {$name} » : la simulation recalcule la couverture et met en évidence les produits exposés.";
        $reco = "Renforcer la couvre-stock sur les références à forte rotation et lisser les commandes sur l'horizon simulé.";
        $pdo->exec("INSERT INTO simulations (reference, name, scenario_type, parameters, results, baseline_metrics, impact_summary, recommendation, risk_score, status, created_by, run_at, created_at)
            VALUES ('{$ref}', " . Database::connection()->quote($name) . ", '{$type}', '{$params}', '{$results}', '{$baseline}', " . Database::connection()->quote($summary) . ", " . Database::connection()->quote($reco) . ", {$risk}, 'COMPLETED', 1, '{$now}', '{$now}')");
    }
    echo "  2 simulations d'exemple insérées.\n";
}

if ($sampleCount('product_barcodes') === 0) {
    $pids = Database::select("SELECT id, sku FROM products ORDER BY id LIMIT 5");
    $now = date('Y-m-d H:i:s');
    foreach ($pids as $i => $p) {
        // EAN-13 fictif déterministe et unique, préfixe interne 200000
        $core = str_pad((string) (400000 + $i), 9, '0', STR_PAD_LEFT);
        $body = '2' . $core;
        $sum = 0;
        foreach (str_split($body) as $k => $d) {
            $sum += (int) $d * (($k % 2 === 0) ? 3 : 1);
        }
        $check = (10 - ($sum % 10)) % 10;
        $barcode = $body . $check;
        $type = ($i % 2 === 0) ? 'EAN13' : 'CODE128';
        $primary = ($i === 0) ? 1 : 1;
        $pdo->exec("INSERT INTO product_barcodes (product_id, barcode, barcode_type, is_primary, created_at)
            VALUES ({$p['id']}, '{$barcode}', '{$type}', {$primary}, '{$now}')");
    }
    echo "  5 codes-barres d'exemple insérés.\n";
}

// ---------------------------------------------------------------------------
// Étape 3 — dump de la démonstration
// ---------------------------------------------------------------------------

function dumpDatabase(PDO $pdo, string $dbName, string $header, ?callable $filter = null): string
{
    $tables = $pdo->query(
        "SELECT table_name FROM information_schema.tables
         WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'
         ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);

    $views = $pdo->query(
        "SELECT table_name FROM information_schema.views WHERE table_schema = '{$dbName}' ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);

    $out = $header . "\n\n";
    // Sans SET NAMES, le client mysql de Windows interprète les OCTETS du
    // fichier en cp850 : les accents des INSERT sont alors enregistrés en
    // mojibake. La directive est exécutée avant le premier INSERT.
    $out .= "SET NAMES utf8mb4;\n";
    $out .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n" . $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows !== []) {
            $cols = array_keys($rows[0]);
            $colList = '`' . implode('`, `', $cols) . '`';
            foreach ($rows as $row) {
                if ($filter !== null && $filter($table, $row) === false) {
                    continue;
                }
                $vals = array_map(static function ($v) use ($pdo): string {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_int($v) || is_float($v)) {
                        return (string) $v;
                    }
                    return $pdo->quote((string) $v);
                }, array_values($row));
                $out .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $out .= "\n";
        }
    }

    foreach ($views as $view) {
        $create = $pdo->query("SHOW CREATE VIEW `{$view}`")->fetch(PDO::FETCH_ASSOC);
        $out .= "DROP VIEW IF EXISTS `{$view}`;\n" . $create['Create View'] . ";\n\n";
    }

    $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $out;
}

$demoHeader = "-- ============================================================================\n"
    . "-- StockMind AI — base de DÉMONSTRATION\n"
    . "-- Généré le " . date('Y-m-d H:i') . " par cli/export-sql.php\n"
    . "-- Import : mysql -u root -p stockmind_ai_demo < database/stockmind_ai_demo.sql\n"
    . "-- Contient des données fictives destinées à la démonstration uniquement.\n"
    . "-- ============================================================================\n";

file_put_contents($demo, dumpDatabase($pdo, $dbName, $demoHeader));
echo "  Écrit : database/stockmind_ai_demo.sql (" . number_format((int) filesize($demo)) . " octets)\n";

// ---------------------------------------------------------------------------
// Étape 4 — dump de production (schéma + référentiels + rôles + 1 admin)
// ---------------------------------------------------------------------------

// Référentiels réellement génériques : rôles, permissions, paramètres et
// unités de mesure. Les catégories et les marques sont des données métier :
// les livrer reviendrait à imposer la nomenclature du jeu de démonstration à
// l'entreprise qui installe la plateforme. Elles sont donc absentes du script
// de production et créées par l'administrateur.
$referenceTables = [
    'roles', 'permissions', 'role_permissions', 'settings',
    'units', 'unit_conversions',
];

$userTables = ['users', 'user_roles'];

// Mot de passe provisoire de l'administrateur : tiré au hasard à chaque
// export, haché dans le script, et communiqué UNIQUEMENT sur la sortie du
// script (jamais dans le fichier, jamais dans la documentation).
$tempAdminPassword = 'Tmp-' . bin2hex(random_bytes(8));

$prodHeader = "-- ============================================================================\n"
    . "-- StockMind AI — base de PRODUCTION\n"
    . "-- Généré le " . date('Y-m-d H:i') . " par cli/export-sql.php\n"
    . "-- Import : mysql -u root -p stockmind_ai < database/stockmind_ai_production.sql\n"
    . "-- Aucune donnée fictive : ni produits, ni clients, ni marques, ni catégories.\n"
    . "-- Un seul compte : admin (prénom et nom « Administrateur »).\n"
    . "-- E-mail de substitution à renseigner à l'installation :\n"
    . "--   UPDATE users SET email = 'votre.adresse@domaine.tld' WHERE username = 'admin';\n"
    . "-- Le mot de passe provisoire n'est PAS écrit ici : il est affiché par\n"
    . "-- l'export et doit être changé à la première connexion (must_change_pwd = 1).\n"
    . "-- ============================================================================\n";

// On fabrique le dump de production à partir des mêmes structures, filtré.
$prodDump = function () use ($pdo, $dbName, $referenceTables, $userTables, $tempAdminPassword): string {
    $tables = $pdo->query(
        "SELECT table_name FROM information_schema.tables
         WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'
         ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);
    $views = $pdo->query(
        "SELECT table_name FROM information_schema.views WHERE table_schema = '{$dbName}' ORDER BY table_name"
    )->fetchAll(PDO::FETCH_COLUMN);

    $out = "SET NAMES utf8mb4;\n";
    $out .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n" . $create['Create Table'] . ";\n\n";

        $rows = [];
        if (in_array($table, $referenceTables, true)) {
            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($table === 'users') {
            // Un seul administrateur générique, sans traces de connexion ni de
            // données personnelles héritées du jeu de démonstration.
            $stmt = $pdo->query("SELECT * FROM users WHERE username = 'admin' LIMIT 1");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['username']        = 'admin';
                $r['email']           = 'a-renseigner@example.invalid';
                $r['first_name']      = 'Administrateur';
                $r['last_name']       = 'Administrateur';
                $r['job_title']       = 'Administrateur de la plateforme';
                $r['password_hash']   = password_hash($tempAdminPassword, PASSWORD_DEFAULT);
                $r['must_change_pwd'] = 1;
                $r['failed_attempts'] = 0;
                $r['locked_until']    = null;
                $r['last_login_at']   = null;
                $r['last_login_ip']   = null;
                $r['is_active']       = 1;
                $r['deleted_at']      = null;
            }
            unset($r);
        } elseif ($table === 'user_roles') {
            $stmt = $pdo->query("SELECT ur.* FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE u.username = 'admin'");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        // Toute autre table : structure seule, aucune ligne.

        if ($rows !== []) {
            $cols = array_keys($rows[0]);
            $colList = '`' . implode('`, `', $cols) . '`';
            foreach ($rows as $row) {
                $vals = array_map(static function ($v) use ($pdo): string {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_int($v) || is_float($v)) {
                        return (string) $v;
                    }
                    return $pdo->quote((string) $v);
                }, array_values($row));
                $out .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $out .= "\n";
        }
    }

    foreach ($views as $view) {
        $create = $pdo->query("SHOW CREATE VIEW `{$view}`")->fetch(PDO::FETCH_ASSOC);
        $out .= "DROP VIEW IF EXISTS `{$view}`;\n" . $create['Create View'] . ";\n\n";
    }

    $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $out;
};

file_put_contents($prod, $prodHeader . "\n" . $prodDump());
echo "  Écrit : database/stockmind_ai_production.sql (" . number_format((int) filesize($prod)) . " octets)\n";
echo "  Administrateur : admin / {$tempAdminPassword}\n";
echo "  (mot de passe provisoire, affiché une seule fois — hors fichier et hors documentation)\n";

// ---------------------------------------------------------------------------
// Étape 5 — vérification de cohérence
// ---------------------------------------------------------------------------

foreach ([$demo, $prod] as $f) {
    $content = (string) file_get_contents($f);
    if (str_contains($content, 'secu_test_') || str_contains($content, 'secu_brute_test_')) {
        fwrite(STDERR, "  ✘ Artefact de test résiduel dans {$f}\n");
        exit(1);
    }
}
echo "  ✔ Aucun artefact de test résiduel dans les deux scripts.\n\n";
