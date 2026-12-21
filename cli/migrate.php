<?php
declare(strict_types=1);

/**
 * StockMind AI — migrations de base de données.
 *
 * Usage :
 *   php cli/migrate.php            Applique les migrations en attente
 *   php cli/migrate.php --status   Affiche l'état des migrations
 *   php cli/migrate.php --check    Échoue si une migration est en attente
 *   php cli/migrate.php --dir=...  Utilise un autre dossier (tests)
 */

use App\Core\Config;
use App\Core\Migrator;

require_once __DIR__ . '/../bootstrap/autoload.php';

Config::load(__DIR__ . '/../.env');
date_default_timezone_set(Config::string('APP_TIMEZONE', 'Africa/Abidjan'));

$options = array_slice($argv ?? [], 1);
$status  = in_array('--status', $options, true);
$check   = in_array('--check', $options, true);
$dir     = __DIR__ . '/../database/migrations';

foreach ($options as $option) {
    if (str_starts_with($option, '--dir=')) {
        $dir = substr($option, 6);
    }
}

function banner(string $text): void
{
    echo "\n" . str_repeat('═', 66) . "\n  {$text}\n" . str_repeat('═', 66) . "\n";
}

function etat(string $label, string $value): void
{
    printf("  %-34s %s\n", $label, $value);
}

try {
    $dir = realpath($dir) ?: $dir;

    if ($status) {
        banner('ÉTAT DES MIGRATIONS');
        etat('Base', Config::string('DB_DATABASE') . '@' . Config::string('DB_HOST'));
        etat('Dossier', $dir);

        $lignes = Migrator::status($dir);
        if ($lignes === []) {
            echo "\n  Aucune migration.\n";
            exit(0);
        }

        echo "\n";
        foreach ($lignes as $ligne) {
            printf(
                "  %-28s %-11s %s\n",
                $ligne['version'],
                $ligne['state'],
                $ligne['applied_at'] ?? '—'
            );
        }

        $enAttente = count(array_filter($lignes, static fn (array $l): bool => $l['state'] === 'en attente'));
        echo "\n  " . count($lignes) . " migration(s), {$enAttente} en attente.\n";
        exit($enAttente === 0 ? 0 : 1);
    }

    if ($check) {
        $enAttente = Migrator::pending($dir);
        if ($enAttente > 0) {
            fwrite(STDERR, "  ✘ {$enAttente} migration(s) en attente. Lancez php cli/migrate.php.\n");
            exit(1);
        }
        echo "  ✔ Base à jour : aucune migration en attente.\n";
        exit(0);
    }

    banner('MIGRATIONS DE BASE DE DONNÉES');
    etat('Base', Config::string('DB_DATABASE') . '@' . Config::string('DB_HOST'));
    etat('Dossier', $dir);

    $debut = microtime(true);
    $appliquees = Migrator::migrate($dir, static function (string $version, string $description): void {
        printf("  ▸ %-28s %s\n", $version, $description);
    });

    $duree = number_format((microtime(true) - $debut) * 1000, 0);
    echo "\n";
    if ($appliquees === []) {
        echo "  ✔ Base déjà à jour ({$duree} ms).\n";
    } else {
        echo '  ✔ ' . count($appliquees) . " migration(s) appliquée(s) ({$duree} ms).\n";
    }
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, "\n  ✘ Migration interrompue : " . $e->getMessage() . "\n");
    if (Config::isDebug()) {
        fwrite(STDERR, '     ' . $e->getFile() . ':' . $e->getLine() . "\n");
    }
    exit(1);
}
