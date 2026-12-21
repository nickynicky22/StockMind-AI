<?php
declare(strict_types=1);

/**
 * StockMind AI — sauvegarde, restauration et vérification de la base.
 *
 * Écrit en PHP pur (PDO) : aucune dépendance à mysqldump, donc le même outil
 * fonctionne sous WAMP64, Linux ou dans un conteneur d'intégration continue.
 *
 * Usage :
 *   php cli/backup.php create   [--dir=storage/backups] [--keep=30]
 *   php cli/backup.php list     [--dir=storage/backups]
 *   php cli/backup.php restore  --file=chemin.sql.gz [--yes]
 *   php cli/backup.php verify   --file=chemin.sql.gz [--yes]
 *
 *   create  : exporte toutes les tables et vues dans un fichier .sql.gz
 *   list    : liste les sauvegardes présentes avec leur taille
 *   restore : recharge une sauvegarde dans la base configurée (DESTRUCTIF)
 *   verify  : recharge la sauvegarde dans une base jetable, contrôle le
 *             nombre de tables, puis supprime la base — la sauvegarde est
 *             réellement éprouvée, pas seulement présente.
 *
 * Le fichier produit est un texte SQL compressé où chaque instruction est
 * séparée par une ligne repère : le découpage à la restauration est donc
 * fiable, y compris pour les instructions contenant des retours à la ligne
 * (CREATE TABLE, INSERT multi-lignes).
 */

use App\Core\Config;
use App\Core\Logger;
use App\Core\Database;

require_once __DIR__ . '/../bootstrap/autoload.php';

Config::load(__DIR__ . '/../.env');
date_default_timezone_set(Config::string('APP_TIMEZONE', 'Africa/Abidjan'));

const SEPARATEUR = "-- @@STOCKMIND_STATEMENT@@\n";
const LIGNES_PAR_LOT = 100;

$options = array_slice($argv ?? [], 1);
$commande = $options[0] ?? 'help';

/** Lit une option --clé=valeur (ou --clé=valeur court). */
function option(string $nom, ?string $defaut = null): ?string
{
    foreach ($GLOBALS['options'] as $arg) {
        if (str_starts_with($arg, "--{$nom}=")) {
            return substr($arg, strlen($nom) + 3);
        }
    }
    return $defaut;
}

/** Indicateur booléen --clé. */
function drapeau(string $nom): bool
{
    return in_array("--{$nom}", $GLOBALS['options'], true);
}

function titre(string $texte): void
{
    echo "\n" . str_repeat('═', 66) . "\n  " . $texte . "\n" . str_repeat('═', 66) . "\n";
}

function humain(int $octets): string
{
    foreach (['o', 'Ko', 'Mo', 'Go'] as $unite) {
        if ($octets < 1024) {
            return number_format($octets, $octets < 10 ? 1 : 0, ',', ' ') . ' ' . $unite;
        }
        $octets = (int) ($octets / 1024);
    }
    return $octets . ' Go';
}

// =====================================================================
//  EXPORT
// =====================================================================

/** Tables de base, dans l'ordre du schéma (respecte les dépendances). */
function tables(): array
{
    $lignes = Database::select(
        "SELECT table_name AS t FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
          ORDER BY table_name"
    );
    return array_map(static fn (array $l): string => (string) $l['t'], $lignes);
}

function vues(): array
{
    $lignes = Database::select(
        "SELECT table_name AS v FROM information_schema.views
          WHERE table_schema = DATABASE() ORDER BY table_name"
    );
    return array_map(static fn (array $l): string => (string) $l['v'], $lignes);
}

/** Construit le contenu SQL complet de la base. */
function exportSql(): array
{
    $pdo = Database::connection();
    $parties = [];
    $statistiques = ['tables' => 0, 'lignes' => 0, 'vues' => 0];

    $entete = "-- StockMind AI — sauvegarde\n"
        . '-- Base    : ' . Config::string('DB_DATABASE') . "\n"
        . '-- Serveur : ' . Config::string('DB_HOST') . ':' . Config::int('DB_PORT') . "\n"
        . '-- Date    : ' . date('Y-m-d H:i:s') . "\n"
        . '-- PHP     : ' . PHP_VERSION . "\n"
        . '-- MySQL   : ' . (string) $pdo->query('SELECT VERSION()')->fetchColumn() . "\n\n"
        . "SET NAMES utf8mb4;\n" . SEPARATEUR
        . "SET FOREIGN_KEY_CHECKS = 0;\n" . SEPARATEUR;

    $parties[] = $entete;

    $listeTables = tables();

    foreach ($listeTables as $table) {
        $nom = Database::assertIdentifier($table);

        $creation = $pdo->query("SHOW CREATE TABLE `{$nom}`")->fetch(PDO::FETCH_ASSOC);
        $ddl = (string) ($creation['Create Table'] ?? '');
        if ($ddl === '') {
            continue;
        }

        $parties[] = "DROP TABLE IF EXISTS `{$nom}`;\n" . SEPARATEUR
            . $ddl . ";\n" . SEPARATEUR;

        // Colonnes dans l'ordre déclaré, pour un INSERT explicite et stable
        $colonnes = [];
        foreach (Database::select("SHOW COLUMNS FROM `{$nom}`") as $colonne) {
            $colonnes[] = Database::assertIdentifier((string) $colonne['Field']);
        }
        if ($colonnes === []) {
            continue;
        }

        $listeColonnes = '`' . implode('`, `', $colonnes) . '`';
        $totalLignes = (int) Database::scalar("SELECT COUNT(*) FROM `{$nom}`");

        for ($offset = 0; $offset < $totalLignes; $offset += LIGNES_PAR_LOT) {
            $lignes = Database::select(
                "SELECT {$listeColonnes} FROM `{$nom}` LIMIT " . LIGNES_PAR_LOT . " OFFSET {$offset}"
            );
            if ($lignes === []) {
                continue;
            }

            $valeurs = [];
            foreach ($lignes as $ligne) {
                $cellules = [];
                foreach ($colonnes as $colonne) {
                    $valeur = $ligne[$colonne] ?? null;
                    $cellules[] = $valeur === null ? 'NULL' : $pdo->quote((string) $valeur);
                }
                $valeurs[] = '(' . implode(', ', $cellules) . ')';
            }

            $parties[] = "INSERT INTO `{$nom}` ({$listeColonnes}) VALUES\n"
                . implode(",\n", $valeurs) . ";\n" . SEPARATEUR;
        }

        $statistiques['tables']++;
        $statistiques['lignes'] += $totalLignes;
    }

    // Les vues sont créées après les tables dont elles dépendent
    foreach (vues() as $vue) {
        $nom = Database::assertIdentifier($vue);
        $creation = $pdo->query("SHOW CREATE VIEW `{$nom}`")->fetch(PDO::FETCH_ASSOC);
        $ddl = (string) ($creation['Create View'] ?? '');
        if ($ddl === '') {
            continue;
        }
        $parties[] = "DROP VIEW IF EXISTS `{$nom}`;\n" . SEPARATEUR
            . $ddl . ";\n" . SEPARATEUR;
        $statistiques['vues']++;
    }

    $parties[] = "SET FOREIGN_KEY_CHECKS = 1;\n" . SEPARATEUR;

    return [implode('', $parties), $statistiques];
}

/** Découpe un dump en instructions (séparateur repère, pas de heuristique). */
function instructions(string $sql): array
{
    $morceaux = explode(SEPARATEUR, $sql);
    $sortie = [];
    foreach ($morceaux as $morceau) {
        $morceau = trim($morceau);
        if ($morceau === '' || str_starts_with($morceau, '-- StockMind AI')
            || str_starts_with($morceau, '-- Base') || str_starts_with($morceau, '-- Serveur')
            || str_starts_with($morceau, '-- Date') || str_starts_with($morceau, '-- PHP')
            || str_starts_with($morceau, '-- MySQL')) {
            // Bandeau d'en-tête : les lignes de commentaire isolées sont ignorées
            $morceau = trim((string) preg_replace('/^--.*$/m', '', $morceau));
            if ($morceau === '') {
                continue;
            }
        }
        $sortie[] = rtrim($morceau, ';') . ';';
    }
    return $sortie;
}

/** Rejoue un dump dans la base courante (ou dans $baseCible). */
function importer(string $sql, ?string $baseCible = null): int
{
    $pdo = Database::connection();

    if ($baseCible !== null) {
        $nom = Database::assertIdentifier($baseCible);
        $pdo->exec("DROP DATABASE IF EXISTS `{$nom}`");
        $pdo->exec("CREATE DATABASE `{$nom}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        $pdo->exec("USE `{$nom}`");
    }

    $executees = 0;
    foreach (instructions($sql) as $instruction) {
        $pdo->exec($instruction);
        $executees++;
    }

    return $executees;
}

// =====================================================================
//  COMMANDES
// =====================================================================

$dossier = option('dir', __DIR__ . '/../storage/backups') ?? __DIR__ . '/../storage/backups';

switch ($commande) {
    // -----------------------------------------------------------------
    case 'create':
        titre('SAUVEGARDE DE LA BASE');

        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            fwrite(STDERR, "Dossier de sauvegarde impossible à créer : {$dossier}\n");
            exit(1);
        }

        $debut = microtime(true);
        [$sql, $stats] = exportSql();
        $contenu = gzencode($sql, 6);

        if ($contenu === false) {
            fwrite(STDERR, "Compression impossible.\n");
            exit(1);
        }

        $fichier = rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR
            . 'stockmind_' . date('Y-m-d_His') . '.sql.gz';

        if (file_put_contents($fichier, $contenu) === false) {
            fwrite(STDERR, "Écriture impossible : {$fichier}\n");
            exit(1);
        }

        printf("  Tables   : %d\n  Lignes   : %s\n  Vues     : %d\n  Durée    : %.0f ms\n",
            $stats['tables'], number_format($stats['lignes'], 0, ',', ' '), $stats['vues'],
            (microtime(true) - $debut) * 1000);
        printf("  Fichier  : %s (%s)\n", $fichier, humain((int) filesize($fichier)));

        // Rétention : on ne conserve que les N plus récentes
        $keep = option('keep');
        if ($keep !== null && ctype_digit($keep)) {
            $fichiers = glob(rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR . 'stockmind_*.sql.gz') ?: [];
            rsort($fichiers);
            $supprimees = 0;
            foreach (array_slice($fichiers, (int) $keep) as $ancien) {
                if (@unlink($ancien)) {
                    $supprimees++;
                }
            }
            printf("  Rétention: %d conservées, %d supprimée(s)\n", (int) $keep, $supprimees);
        }

        Logger::info('Sauvegarde de base créée', ['fichier' => $fichier, 'lignes' => $stats['lignes']]);
        exit(0);

    // -----------------------------------------------------------------
    case 'list':
        titre('SAUVEGARDES DISPONIBLES');

        $fichiers = glob(rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR . 'stockmind_*.sql.gz') ?: [];
        if ($fichiers === []) {
            echo "  Aucune sauvegarde dans {$dossier}\n";
            exit(0);
        }
        rsort($fichiers);
        foreach ($fichiers as $fichier) {
            printf("  %-46s %10s  %s\n", basename($fichier), humain((int) filesize($fichier)),
                date('d/m/Y H:i', (int) filemtime($fichier)));
        }
        exit(0);

    // -----------------------------------------------------------------
    case 'restore':
    case 'verify':
        $fichier = option('file');
        if ($fichier === null || !is_file($fichier)) {
            fwrite(STDERR, "Fichier de sauvegarde introuvable. Utilisez --file=/chemin/vers/dump.sql.gz\n");
            exit(1);
        }

        $brut = file_get_contents($fichier);
        if ($brut === false) {
            fwrite(STDERR, "Lecture impossible : {$fichier}\n");
            exit(1);
        }

        // Le dump est compréssé par nos soins ; on accepte aussi un .sql brut
        $sql = str_ends_with($fichier, '.gz') ? (gzdecode($brut) ?: false) : $brut;
        if ($sql === false || $sql === '') {
            fwrite(STDERR, "Décompression impossible (fichier corrompu ?).\n");
            exit(1);
        }

        if ($commande === 'restore') {
            titre('RESTAURATION DE LA BASE');
            echo '  Cible : ' . Config::string('DB_DATABASE') . '@' . Config::string('DB_HOST') . "\n";
            echo '  Source : ' . $fichier . "\n";

            if (!drapeau('yes')) {
                echo "\n  ⚠ Cette opération ÉCRASE les données actuelles.\n";
                echo '  Relancez avec --yes pour confirmer.' . "\n";
                exit(1);
            }

            $debut = microtime(true);
            try {
                $executees = importer($sql);
            } catch (Throwable $e) {
                fwrite(STDERR, '  ✘ Restauration interrompue : ' . $e->getMessage() . "\n");
                exit(1);
            }
            printf("  Instructions rejouées : %d en %.0f ms\n", $executees, (microtime(true) - $debut) * 1000);
            Logger::warning('Base restaurée depuis une sauvegarde', ['fichier' => $fichier]);
            echo "  ✔ Restauration terminée.\n";
            exit(0);
        }

        // verify : restauration dans une base jetable, puis suppression
        titre('VÉRIFICATION DE LA SAUVEGARDE');

        $baseTemporaire = 'stockmind_verify_' . substr(md5((string) getmypid() . (string) time()), 0, 8);
        echo '  Fichier : ' . $fichier . "\n";
        echo '  Base de contrôle : ' . $baseTemporaire . "\n";

        try {
            $executees = importer($sql, $baseTemporaire);

            $tables = (int) Database::scalar(
                "SELECT COUNT(*) FROM information_schema.tables
                  WHERE table_schema = :b AND table_type = 'BASE TABLE'",
                [':b' => $baseTemporaire]
            );
            $vues = (int) Database::scalar(
                "SELECT COUNT(*) FROM information_schema.views WHERE table_schema = :b",
                [':b' => $baseTemporaire]
            );
            $utilisateurs = (int) Database::scalar("SELECT COUNT(*) FROM `{$baseTemporaire}`.users");

            printf("  Instructions rejouées : %d\n  Tables restaurées : %d\n  Vues restaurées : %d\n  Utilisateurs lisibles : %d\n",
                $executees, $tables, $vues, $utilisateurs);

            $conforme = $tables >= 50 && $vues >= 1 && $utilisateurs >= 1;

            // On revient sur la base d'origine avant de supprimer celle de contrôle
            $pdo = Database::connection();
            $pdo->exec('USE `' . Database::assertIdentifier(Config::string('DB_DATABASE')) . '`');
            $pdo->exec("DROP DATABASE IF EXISTS `{$baseTemporaire}`");

            if (!$conforme) {
                fwrite(STDERR, "  ✘ Sauvegarde incomplète : la restauration ne restitue pas la base attendue.\n");
                exit(1);
            }

            echo "  ✔ Sauvegarde exploitable : restauration contrôlée et base de contrôle supprimée.\n";
            exit(0);
        } catch (Throwable $e) {
            try {
                $pdo = Database::connection();
                $pdo->exec('USE `' . Database::assertIdentifier(Config::string('DB_DATABASE')) . '`');
                $pdo->exec("DROP DATABASE IF EXISTS `{$baseTemporaire}`");
            } catch (Throwable $ignore) {
                // La base de contrôle est supprimée au mieux
            }
            fwrite(STDERR, '  ✘ Vérification échouée : ' . $e->getMessage() . "\n");
            exit(1);
        }

    // -----------------------------------------------------------------
    default:
        echo "\nStockMind AI — sauvegarde et restauration\n\n";
        echo "  php cli/backup.php create   [--dir=storage/backups] [--keep=30]\n";
        echo "  php cli/backup.php list     [--dir=storage/backups]\n";
        echo "  php cli/backup.php restore  --file=dump.sql.gz --yes\n";
        echo "  php cli/backup.php verify   --file=dump.sql.gz\n\n";
        exit(0);
}
