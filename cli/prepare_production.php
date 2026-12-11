<?php
declare(strict_types=1);

/**
 * Préparation d'une base pour la production.
 *
 * Usage :
 *   php cli/prepare_production.php            Affiche le plan (aucune écriture)
 *   php cli/prepare_production.php --force    Applique les changements
 *   php cli/prepare_production.php --force --keep-demo-users
 *
 * Ce que fait le script :
 *   1. crée (ou met à jour) le compte `admin` avec un mot de passe provisoire
 *      et `must_change_pwd = 1` ;
 *   2. lui attribue le rôle ADMIN (et seulement celui-là) ;
 *   3. désactive les comptes de démonstration dont le mot de passe est public,
 *      sauf demande contraire (--keep-demo-users) ;
 *   4. journalise l'opération dans `audit_log`.
 *
 * Ce qu'il ne fait PAS : supprimer des données métier. Une base de démo contient
 * des marques, catégories, commandes et mouvements fictifs impossibles à
 * distinguer d'un jeu réel (aucune colonne ne les marque). Pour partir d'une
 * base propre, importez `database/stockmind_ai_production.sql`, qui ne contient
 * que le schéma, les référentiels, les rôles et un administrateur.
 */

require __DIR__ . '/../bootstrap/app.php';

use App\Core\Config;
use App\Core\Database;

$apply          = in_array('--force', $argv ?? [], true);
$keepDemoUsers  = in_array('--keep-demo-users', $argv ?? [], true);
$demoUsernames  = ['direction', 'stock', 'magasinier', 'achats', 'commercial', 'analyste'];

echo "\n" . str_repeat('═', 66) . "\n  STOCKMIND AI — PRÉPARATION PRODUCTION\n" . str_repeat('═', 66) . "\n";
echo '  Base de données : ' . Config::string('DB_DATABASE') . ' @ ' . Config::string('DB_HOST') . ':' . Config::int('DB_PORT') . "\n";
echo '  Mode            : ' . ($apply ? "APPLICATION (--force)\n" : "SIMULATION (ajoutez --force pour appliquer)\n");

// Contrôle de connexion : échoue tôt si la base est absente ou inaccessible.
$adminRole = Database::selectOne("SELECT id FROM roles WHERE code = 'ADMIN'");
if ($adminRole === null) {
    fwrite(STDERR, "\n  ✗ Rôle ADMIN introuvable : la base ne contient pas le référentiel des rôles.\n");
    exit(1);
}
echo "  ✓ Connexion et rôle ADMIN vérifiés\n";

$existing = Database::selectOne("SELECT id FROM users WHERE username = 'admin' AND deleted_at IS NULL");
echo '  • Compte admin : ' . ($existing === null ? "à créer\n" : 'existant (id ' . (int) $existing['id'] . "), mot de passe à réinitialiser\n");

$demoAccounts = [];
foreach ($demoUsernames as $username) {
    $row = Database::selectOne(
        'SELECT id, username, is_active FROM users WHERE username = :u AND deleted_at IS NULL',
        [':u' => $username]
    );
    if ($row !== null) {
        $demoAccounts[] = $row;
    }
}
echo '  • Comptes de démonstration actifs : ' . count(array_filter($demoAccounts, static fn (array $u): bool => (int) $u['is_active'] === 1)) . " (désactivation" . ($keepDemoUsers ? ' ignorée' : ' prévue') . ")\n";

if (!$apply) {
    echo "\n  Aucune modification effectuée. Relancez avec --force pour appliquer.\n\n";
    exit(0);
}

$temporaryPassword = bin2hex(random_bytes(8));

Database::transaction(static function () use ($existing, $adminRole, $temporaryPassword, $demoAccounts, $keepDemoUsers): void {
    $hash = password_hash($temporaryPassword, PASSWORD_DEFAULT);

    if ($existing === null) {
        $adminId = Database::insert('users', [
            'uuid'            => uuid(),
            'username'        => 'admin',
            'email'           => 'admin@example.com',
            'password_hash'   => $hash,
            'first_name'      => 'Administrateur',
            'last_name'       => 'Général',
            'job_title'       => 'Administrateur de la plateforme',
            'is_active'       => 1,
            'must_change_pwd' => 1,
        ]);
    } else {
        $adminId = (int) $existing['id'];
        Database::run(
            'UPDATE users SET email = :email, password_hash = :hash, is_active = 1,
                    must_change_pwd = 1, failed_attempts = 0, locked_until = NULL
              WHERE id = :id',
            [':email' => 'admin@example.com', ':hash' => $hash, ':id' => $adminId]
        );
    }

    // Rôle unique ADMIN : un compte générique ne doit pas hériter d'un autre rôle.
    Database::delete('user_roles', 'user_id = :id', [':id' => $adminId]);
    Database::insert('user_roles', [
        'user_id'    => $adminId,
        'role_id'    => (int) $adminRole['id'],
        'granted_at' => now(),
    ]);

    if (!$keepDemoUsers) {
        foreach ($demoAccounts as $account) {
            if ((int) $account['id'] === $adminId) {
                continue;
            }
            Database::run('UPDATE users SET is_active = 0 WHERE id = :id', [':id' => (int) $account['id']]);
        }
    }

    Database::insert('audit_log', [
        'user_id'     => $adminId,
        'username'    => 'admin',
        'action'      => 'PRODUCTION_PREPARE',
        'entity_type' => 'user',
        'entity_id'   => (string) $adminId,
        'module'      => 'admin',
        'severity'    => 'WARNING',
        'context'     => json_encode([
            'admin_created'     => $existing === null,
            'demo_users_closed' => $keepDemoUsers ? 0 : count($demoAccounts),
        ], JSON_UNESCAPED_UNICODE),
        'ip_address'  => 'cli',
    ]);
});

echo "\n  ✓ Compte admin prêt (mot de passe provisoire ci-dessous)\n";
if (!$keepDemoUsers) {
    echo '  ✓ ' . count($demoAccounts) . " compte(s) de démonstration désactivé(s)\n";
}
echo "\n  Mot de passe provisoire : {$temporaryPassword}\n";
echo "  Le compte doit le changer à la première connexion (must_change_pwd = 1).\n\n";
