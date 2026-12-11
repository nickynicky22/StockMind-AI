<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Migrator — versionne et applique les évolutions de la base.
 *
 * Chaque migration est un fichier de database/migrations/ :
 *   - 20261211_000001_baseline.sql : schéma initial, via la directive
 *     « -- @include ../schema.sql » pour éviter de dupliquer 96 Ko de SQL ;
 *   - 20261211_000002_exemple.php : code PHP pour les changements conditionnels.
 *
 * Le nom suit AAAAJJMM_HHMMSS_description. Le numéro de version est le nom du
 * fichier sans extension. Une migration déjà appliquée ne peut plus être
 * modifiée : son empreinte SHA-256 est comparée à chaque exécution.
 */
final class Migrator
{
    public const TABLE = 'schema_migrations';

    private const MAX_INCLUDE_DEPTH = 5;

    /**
     * Découvre les migrations, triées par version.
     *
     * @return array<string,array{version:string,file:string,checksum:string}>
     */
    public static function discover(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new \RuntimeException("Dossier de migrations introuvable : {$directory}");
        }

        $files = array_merge(
            glob(rtrim($directory, '/\\') . '/*.sql') ?: [],
            glob(rtrim($directory, '/\\') . '/*.php') ?: []
        );
        sort($files, SORT_STRING);

        $migrations = [];
        foreach ($files as $file) {
            $version = pathinfo($file, PATHINFO_FILENAME);
            if (!preg_match('/^\d{8}_\d{6}_[a-z0-9_]+$/', $version)) {
                throw new \RuntimeException(
                    "Nom de migration invalide : " . basename($file)
                    . ' (attendu : AAAAJJMM_HHMMSS_description)'
                );
            }
            if (isset($migrations[$version])) {
                throw new \RuntimeException("Deux migrations portent la version {$version}.");
            }

            $checksum = hash_file('sha256', $file);
            if ($checksum === false) {
                throw new \RuntimeException('Empreinte impossible pour ' . basename($file));
            }

            $migrations[$version] = [
                'version'  => $version,
                'file'     => $file,
                'checksum' => $checksum,
            ];
        }

        ksort($migrations, SORT_STRING);
        return $migrations;
    }

    /** Crée la table de suivi si elle n'existe pas. */
    public static function ensureTable(): void
    {
        Database::connection()->exec(
            'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
                `version`    VARCHAR(191) NOT NULL,
                `checksum`   CHAR(64)     NOT NULL,
                `applied_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`version`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * Applique les migrations en attente. Une base déjà installée par
     * cli/install.php reçoit la baseline comme « déjà appliquée » : le schéma
     * courant n'est pas rejoué inutilement.
     *
     * @return list<array{version:string,file:string,checksum:string}>
     */
    public static function migrate(string $directory, ?callable $log = null): array
    {
        self::ensureTable();

        $migrations = self::discover($directory);
        $applied    = self::applied();
        $executed   = [];

        if ($applied === [] && self::hasTable('users')) {
            $baseline = self::baselineVersion($migrations);
            if ($baseline !== null) {
                self::record($migrations[$baseline]);
                $applied[$baseline] = [
                    'version'    => $baseline,
                    'checksum'   => $migrations[$baseline]['checksum'],
                    'applied_at' => gmdate('Y-m-d H:i:s'),
                ];
                if ($log !== null) {
                    $log($baseline, 'Schéma existant marqué comme baseline');
                }
            }
        }

        foreach ($migrations as $version => $migration) {
            if (isset($applied[$version])) {
                if (!hash_equals((string) $applied[$version]['checksum'], $migration['checksum'])) {
                    throw new \RuntimeException(
                        "La migration {$version} a été modifiée après son application."
                    );
                }
                continue;
            }

            self::apply($migration['file']);
            self::record($migration);
            $executed[] = $migration;

            if ($log !== null) {
                $log($version, self::description($version));
            }
        }

        return $executed;
    }

    /**
     * État des migrations.
     *
     * @return list<array{version:string,description:string,state:string,checksum:string,applied_at:?string}>
     */
    public static function status(string $directory): array
    {
        self::ensureTable();
        $applied = self::applied();
        $rows    = [];

        foreach (self::discover($directory) as $version => $migration) {
            $row = $applied[$version] ?? null;
            $rows[] = [
                'version'     => $version,
                'description' => self::description($version),
                'state'       => $row === null
                    ? 'en attente'
                    : (hash_equals((string) $row['checksum'], $migration['checksum']) ? 'appliquée' : 'modifiée'),
                'checksum'    => $migration['checksum'],
                'applied_at'  => $row['applied_at'] ?? null,
            ];
        }

        return $rows;
    }

    /** Nombre de migrations en attente. */
    public static function pending(string $directory): int
    {
        self::ensureTable();
        $applied = self::applied();
        $count   = 0;
        foreach (self::discover($directory) as $version => $migration) {
            if (!isset($applied[$version])) {
                $count++;
            }
        }
        return $count;
    }

    /** @return array<string,array{version:string,checksum:string,applied_at:string}> */
    private static function applied(): array
    {
        $rows = Database::select(
            'SELECT version, checksum, applied_at FROM `' . self::TABLE . '` ORDER BY version ASC'
        );

        $applied = [];
        foreach ($rows as $row) {
            $applied[(string) $row['version']] = [
                'version'    => (string) $row['version'],
                'checksum'   => (string) $row['checksum'],
                'applied_at' => (string) $row['applied_at'],
            ];
        }
        return $applied;
    }

    /** @param array{version:string,file:string,checksum:string} $migration */
    private static function record(array $migration): void
    {
        Database::insert(self::TABLE, [
            'version'    => $migration['version'],
            'checksum'   => $migration['checksum'],
            'applied_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string,array{version:string,file:string,checksum:string}> $migrations */
    private static function baselineVersion(array $migrations): ?string
    {
        foreach (array_keys($migrations) as $version) {
            if (str_ends_with($version, '_baseline')) {
                return $version;
            }
        }
        return null;
    }

    private static function hasTable(string $table): bool
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema = DATABASE() AND table_name = :table',
            [':table' => $table]
        ) > 0;
    }

    private static function apply(string $file): void
    {
        if (str_ends_with($file, '.php')) {
            $callback = require $file;
            if (!is_callable($callback)) {
                throw new \RuntimeException(
                    'La migration PHP doit retourner une fonction : ' . basename($file)
                );
            }
            $callback(Database::connection());
            return;
        }

        self::applySqlFile($file, 0);
    }

    private static function applySqlFile(string $file, int $depth): void
    {
        if ($depth > self::MAX_INCLUDE_DEPTH) {
            throw new \RuntimeException('Imbrication de migrations trop profonde : ' . basename($file));
        }

        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException('Lecture impossible : ' . basename($file));
        }

        if (preg_match('/^\s*--\s*@include\s+(.+?)\s*$/mi', $sql, $match)) {
            $include = realpath(dirname($file) . DIRECTORY_SEPARATOR . trim($match[1]));
            $base    = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database');

            if ($include === false || !is_file($include)) {
                throw new \RuntimeException('Fichier inclus introuvable : ' . trim($match[1]));
            }
            if ($base === false || !str_starts_with($include, $base . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Inclusion hors de database/ refusée : ' . trim($match[1]));
            }

            self::applySqlFile($include, $depth + 1);
            return;
        }

        $pdo = Database::connection();
        foreach (self::statements($sql) as $index => $statement) {
            try {
                $pdo->exec($statement);
            } catch (\PDOException $e) {
                $preview = substr(preg_replace('/\s+/', ' ', $statement) ?? '', 0, 140);
                throw new \RuntimeException(
                    'Migration ' . basename($file) . " — instruction #" . ($index + 1)
                    . " en échec : {$preview}… → " . $e->getMessage(),
                    0,
                    $e
                );
            }
        }
    }

    /**
     * Découpe un fichier SQL en instructions.
     *
     * Les migrations contiennent des instructions simples (DDL, index). Les
     * commentaires de ligne sont retirés ; un point-virgule en fin de ligne
     * sépare deux instructions.
     *
     * @return list<string>
     */
    private static function statements(string $sql): array
    {
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);
        $statements = [];

        foreach (preg_split('/;\s*\n/', $sql) ?: [] as $chunk) {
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

        return $statements;
    }

    private static function description(string $version): string
    {
        $description = substr($version, 16);
        return ucfirst(str_replace('_', ' ', $description));
    }
}
