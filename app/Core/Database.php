<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Database — couche d'accès aux données MySQL via PDO.
 *
 * Principes de sécurité appliqués :
 *  - 100 % de requêtes préparées pour les VALEURS (aucune interpolation).
 *  - Les IDENTIFIANTS (tables, colonnes) sont validés par expression régulière,
 *    PDO ne pouvant pas les paramétrer.
 *  - Les erreurs SQL ne sont jamais exposées brutes à l'utilisateur.
 */
final class Database
{
    private static ?PDO $pdo = null;

    private static int $queryCount = 0;

    /**
     * Vérifie la cohérence de la configuration de connexion.
     *
     * Un serveur de production ne doit jamais démarrer avec une base sans mot
     * de passe : mieux vaut un refus explicite au démarrage qu'une plateforme
     * exposée avec la configuration d'exemple. En environnement local, la
     * valeur vide reste acceptée (poste de développement).
     *
     * @throws \RuntimeException si la configuration est refusée
     */
    public static function assertConfiguration(): void
    {
        if (Config::string('DB_PASSWORD', '') !== '') {
            return;
        }

        if (Config::string('APP_ENV', 'production') === 'production') {
            throw new \RuntimeException(
                'Configuration refusée : DB_PASSWORD doit être renseigné lorsque APP_ENV=production. '
                . 'Définissez un mot de passe de base fort dans .env, ou passez APP_ENV à « local » '
                . 'sur un poste de développement.'
            );
        }
    }

    /** Retourne la connexion PDO unique (lazy singleton). */
    public static function connection(): PDO
    {
        self::assertConfiguration();

        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host    = Config::string('DB_HOST', '127.0.0.1');
        $port    = Config::int('DB_PORT', 3306);
        $name    = Config::string('DB_DATABASE', 'stockmind_ai');
        $charset = Config::string('DB_CHARSET', 'utf8mb4');
        $user    = Config::string('DB_USERNAME', 'root');
        $secret  = Config::string('DB_PASSWORD', '');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$pdo = new PDO(
                $dsn,
                $user,
                $secret,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION', time_zone='+00:00'",
                ]
            );
        } catch (PDOException $e) {
            Logger::error('Connexion base de données impossible', ['error' => $e->getMessage()]);
            throw new \RuntimeException(
                'Connexion à la base de données impossible. Vérifiez que MySQL est démarré et que le fichier .env est correct.',
                0,
                $e
            );
        }

        return self::$pdo;
    }

    /** Vérifie que l'identifiant SQL est sûr (table, colonne, alias). */
    public static function assertIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $identifier)) {
            throw new \InvalidArgumentException("Identifiant SQL invalide : {$identifier}");
        }
        return $identifier;
    }

    /**
     * Exécute une requête préparée et retourne le statement.
     * Les valeurs passent TOUJOURS par les paramètres liés.
     */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        self::$queryCount++;

        // MySQL natif (EMULATE_PREPARES = false) refuse qu'un même paramètre
        // nommé soit utilisé plusieurs fois : il reçoit alors autant de marqueurs
        // que d'occurrences mais une seule valeur liée, et répond SQLSTATE[HY093].
        // On duplique donc les marqueurs répétés sous des noms distincts, ce qui
        // permet d'écrire naturellement « ... LIKE :terme OR ... LIKE :terme ».
        [$sql, $params] = self::expandRepeatedPlaceholders($sql, $params);

        try {
            $stmt = self::connection()->prepare($sql);
            foreach ($params as $key => $value) {
                $param = is_int($key) ? $key + 1 : ':' . ltrim((string) $key, ':');
                $stmt->bindValue($param, $value, self::pdoType($value));
            }
            $stmt->execute();
            return $stmt;
        } catch (PDOException $e) {
            Logger::error('Erreur SQL', ['sql' => $sql, 'error' => $e->getMessage(), 'code' => $e->getCode()]);
            throw $e;
        }
    }

    public static function select(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function selectOne(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** Retourne une valeur unique (première colonne de la première ligne). */
    public static function scalar(string $sql, array $params = []): mixed
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function count(string $table, string $where = '1=1', array $params = []): int
    {
        $table = self::assertIdentifier($table);
        return (int) self::scalar("SELECT COUNT(*) FROM {$table} WHERE {$where}", $params);
    }

    /** INSERT sécurisé à partir d'un tableau associatif. */
    public static function insert(string $table, array $data): int
    {
        $table = self::assertIdentifier($table);
        if ($data === []) {
            throw new \InvalidArgumentException('Aucune donnée à insérer.');
        }

        $columns = array_map([self::class, 'assertIdentifier'], array_keys($data));
        $holders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', $holders)
        );

        $params = [];
        foreach ($data as $column => $value) {
            $params[':' . $column] = $value;
        }

        self::run($sql, $params);
        return (int) self::connection()->lastInsertId();
    }

    /** UPDATE sécurisé. */
    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $table = self::assertIdentifier($table);
        if ($data === []) {
            return 0;
        }

        $sets = [];
        $params = [];
        foreach ($data as $column => $value) {
            $column = self::assertIdentifier($column);
            $sets[] = "{$column} = :set_{$column}";
            $params[':set_' . $column] = $value;
        }
        foreach ($whereParams as $key => $value) {
            $params[is_int($key) ? $key + 1 : ':' . ltrim((string) $key, ':')] = $value;
        }

        $sql = sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $sets), $where);
        return self::run($sql, $params)->rowCount();
    }

    public static function delete(string $table, string $where, array $params = []): int
    {
        $table = self::assertIdentifier($table);
        return self::run("DELETE FROM {$table} WHERE {$where}", $params)->rowCount();
    }

    /**
     * Duplique les marqueurs nommés utilisés plusieurs fois dans une requête.
     *
     * Chaque occurrence au-delà de la première reçoit un nom distinct
     * (`:terme__2`, `:terme__3`…) lié à la même valeur. La requête reste donc
     * strictement préparée : aucune valeur n'est insérée dans le SQL.
     *
     * @return array{0:string,1:array<string|int,mixed>}
     */
    private static function expandRepeatedPlaceholders(string $sql, array $params): array
    {
        if (!str_contains($sql, ':')) {
            return [$sql, $params];
        }

        $distincts = [];
        foreach (array_keys($params) as $cle) {
            if (is_string($cle) && $cle !== '') {
                $distincts[ltrim($cle, ':')] = true;
            }
        }

        if ($distincts === []) {
            return [$sql, $params];
        }

        $ajouts = [];

        foreach (array_keys($distincts) as $nom) {
            $motif = '/:' . preg_quote($nom, '/') . '(?![a-zA-Z0-9_])/';

            // Deux occurrences au moins ? Sinon rien à faire pour ce paramètre.
            if (preg_match_all($motif, $sql) < 2) {
                continue;
            }

            $occurrence = 0;
            $resultat = preg_replace_callback(
                $motif,
                static function (array $correspondance) use (&$occurrence, &$ajouts, $nom, $params): string {
                    $occurrence++;
                    if ($occurrence === 1) {
                        return $correspondance[0];
                    }

                    $alias = ':' . $nom . '__' . $occurrence;
                    $ajouts[$alias] = $params[':' . $nom] ?? $params[$nom] ?? null;

                    return $alias;
                },
                $sql
            );

            if (is_string($resultat)) {
                $sql = $resultat;
            }
        }

        return [$sql, $ajouts === [] ? $params : array_merge($params, $ajouts)];
    }

    /**
     * Exécute une closure dans une transaction.
     * Rollback automatique en cas d'exception.
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();

        if ($pdo->inTransaction()) {
            return $callback();
        }

        $pdo->beginTransaction();
        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Un retour arrière n'est pas en soi une panne : l'exception
            // remonte à l'appelant, qui décide du niveau de journalisation
            // adapté (règle métier refusée, refus de validation…). Journaliser
            // chaque rollback en ERROR saturait les journaux de bruit inutile.
            Logger::log('notice', 'Transaction annulée', ['raison' => $e->getMessage()]);
            throw $e;
        }
    }

    /** Compteur de requêtes (utile pour le diagnostic de performance). */
    public static function queryCount(): int
    {
        return self::$queryCount;
    }

    private static function pdoType(mixed $value): int
    {
        return match (true) {
            is_int($value)  => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            is_null($value) => PDO::PARAM_NULL,
            default         => PDO::PARAM_STR,
        };
    }
}
