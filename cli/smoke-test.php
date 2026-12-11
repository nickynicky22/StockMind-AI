<?php
declare(strict_types=1);

/**
 * Diagnostic du socle applicatif.
 * Usage : php cli/smoke-test.php
 */

use App\Core\Config;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Rbac;

$app = require __DIR__ . '/../bootstrap/app.php';

$checks = [];
$failures = 0;

$check = static function (string $label, callable $test) use (&$checks, &$failures): void {
    try {
        $result = $test();
        $checks[] = [$label, true, is_string($result) ? $result : 'OK'];
    } catch (\Throwable $e) {
        $failures++;
        $checks[] = [$label, false, $e->getMessage()];
    }
};

echo "\n";
echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

$check('Version de PHP >= 8.1', static function (): string {
    if (version_compare(PHP_VERSION, '8.1.0', '<')) {
        throw new RuntimeException('PHP ' . PHP_VERSION . ' trop ancien.');
    }
    return 'PHP ' . PHP_VERSION;
});

$check('Extensions PHP requises', static function (): string {
    $required = ['pdo', 'pdo_mysql', 'json', 'mbstring', 'curl', 'openssl'];
    $missing  = array_values(array_filter($required, static fn (string $ext): bool => !extension_loaded($ext)));
    if ($missing !== []) {
        throw new RuntimeException('Extensions manquantes : ' . implode(', ', $missing));
    }
    return implode(', ', $required);
});

$check('Configuration chargée (.env)', static function (): string {
    $name = Config::string('APP_NAME');
    if ($name === '') {
        throw new RuntimeException('.env introuvable ou vide.');
    }
    return "Application : {$name}";
});

$check('Connexion MySQL', static function (): string {
    $version = Database::scalar('SELECT VERSION()');
    return 'MySQL ' . $version . ' — base « ' . Config::string('DB_DATABASE') . ' »';
});

$check('Schéma de base de données', static function (): string {
    $tables = (int) Database::scalar(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type='BASE TABLE'"
    );
    if ($tables < 50) {
        throw new RuntimeException("Seulement {$tables} tables détectées. Appliquez database/schema.sql (php cli/install.php --schema).");
    }
    return $tables . ' tables';
});

$check('Vues analytiques', static function (): string {
    $views = (int) Database::scalar(
        "SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()"
    );
    if ($views < 3) {
        throw new RuntimeException("Seulement {$views} vues détectées.");
    }
    return $views . ' vues';
});

$check('Référentiel des permissions', static function (): string {
    $count = (int) Database::scalar('SELECT COUNT(*) FROM permissions');
    if ($count === 0) {
        throw new RuntimeException('Aucune permission enregistrée. Exécutez php cli/install.php --seed.');
    }
    return $count . ' permissions';
});

$check('Comptes utilisateurs', static function (): string {
    $count = (int) Database::scalar('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL');
    if ($count === 0) {
        throw new RuntimeException('Aucun utilisateur. Exécutez php cli/install.php --seed.');
    }
    return $count . ' utilisateurs';
});

$check('Moteur RBAC', static function (): string {
    $roles = (int) Database::scalar('SELECT COUNT(*) FROM roles');
    $links = Rbac::permissionTree();
    return $roles . ' rôles, ' . count($links) . ' modules de permissions';
});

$check('Catalogue événementiel', static function (): string {
    $count = count(EventBus::CATALOG);
    if ($count < 40) {
        throw new RuntimeException('Catalogue événementiel incomplet.');
    }
    return $count . ' types d\'événements';
});

$check('Couche IA', static function (): string {
    return Config::isAiConfigured()
        ? 'Clé Gemini configurée — copilote opérationnel'
        : 'Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)';
});

$check('Dossier de journalisation accessible en écriture', static function (): string {
    $dir = STOCKMIND_BASE_PATH . '/storage/logs';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new RuntimeException("Dossier {$dir} non créé.");
    }
    if (!is_writable($dir)) {
        throw new RuntimeException("Dossier {$dir} non accessible en écriture.");
    }
    return 'storage/logs';
});

// ----------------------------------------------------------------------------
// Affichage
// ----------------------------------------------------------------------------
foreach ($checks as [$label, $ok, $detail]) {
    $icon = $ok ? '  [OK]  ' : ' [ÉCHEC]';
    printf("%s %-42s %s\n", $icon, $label, $detail);
}

echo "\n";
if ($failures === 0) {
    echo "✔ Tous les contrôles réussis (" . count($checks) . "/" . count($checks) . ").\n";
    echo "  La plateforme est prête : ouvrez " . Config::string('APP_URL') . "\n\n";
    exit(0);
}

echo "✘ {$failures} contrôle(s) en échec sur " . count($checks) . ".\n\n";
exit(1);
