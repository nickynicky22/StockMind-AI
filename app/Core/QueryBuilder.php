<?php
declare(strict_types=1);

namespace App\Core;

/**
 * QueryBuilder — construction de requêtes SELECT filtrées, triées et paginées.
 *
 * Toutes les VALEURS sont liées en paramètres. Les IDENTIFIANTS passent par
 * Database::assertIdentifier() qui les valide par expression régulière.
 */
final class QueryBuilder
{
    private string $table;

    /** @var string[] */
    private array $columns = ['t.*'];

    /** @var array<int,array{sql:string,params:array}> */
    private array $conditions = [];

    /** @var array<string,array{column:string,direction:string}> */
    private array $orderings = [];

    private ?int $limit = null;

    private int $offset = 0;

    /** @var string[] Colonnes sur lesquelles s'applique la recherche libre */
    private array $searchable = [];

    private string $alias = 't';

    private function __construct(string $table, string $alias)
    {
        $this->table = Database::assertIdentifier($table);
        $this->alias = Database::assertIdentifier($alias);
    }

    public static function table(string $table, string $alias = 't'): self
    {
        return new self($table, $alias);
    }

    public function select(array $columns): self
    {
        $this->columns = [];
        foreach ($columns as $column) {
            $this->columns[] = $this->qualified($column);
        }
        if ($this->columns === []) {
            $this->columns = [$this->alias . '.*'];
        }
        return $this;
    }

    /** Colonnes candidates pour la recherche libre (insensible à la casse). */
    public function searchable(array $columns): self
    {
        foreach ($columns as $column) {
            $this->searchable[] = $this->qualified($column);
        }
        return $this;
    }

    public function where(string $sql, array $params = []): self
    {
        $this->conditions[] = ['sql' => $sql, 'params' => $params];
        return $this;
    }

    /** Égalité simple, ignorée si la valeur est null ou chaîne vide. */
    public function filterEqual(string $column, mixed $value): self
    {
        if ($value === null || $value === '' ) {
            return $this;
        }
        $col = $this->qualified($column);
        $this->conditions[] = [
            'sql'    => "{$col} = :" . ($this->key($column)),
            'params' => [':' . $this->key($column) => $value],
        ];
        return $this;
    }

    public function filterIn(string $column, array $values): self
    {
        $values = array_values(array_filter($values, static fn ($v): bool => $v !== null && $v !== ''));
        if ($values === []) {
            return $this;
        }
        $col     = $this->qualified($column);
        $holders = [];
        $params  = [];
        foreach ($values as $i => $value) {
            $ph        = ':' . $this->key($column) . '_' . $i;
            $holders[] = $ph;
            $params[$ph] = $value;
        }
        $this->conditions[] = [
            'sql'    => "{$col} IN (" . implode(', ', $holders) . ')',
            'params' => $params,
        ];
        return $this;
    }

    public function filterDateRange(string $column, ?string $from, ?string $to): self
    {
        $col = $this->qualified($column);
        if ($from !== null && $from !== '') {
            $this->conditions[] = ['sql' => "{$col} >= :" . $this->key($column) . '_from', 'params' => [':' . $this->key($column) . '_from' => $from . ' 00:00:00']];
        }
        if ($to !== null && $to !== '') {
            $this->conditions[] = ['sql' => "{$col} <= :" . $this->key($column) . '_to', 'params' => [':' . $this->key($column) . '_to' => $to . ' 23:59:59']];
        }
        return $this;
    }

    /** Recherche libre en LIKE sur les colonnes déclarées via searchable(). */
    public function search(?string $term): self
    {
        $term = $term === null ? '' : trim($term);
        if ($term === '' || $this->searchable === []) {
            return $this;
        }
        $likes  = [];
        $params = [];
        foreach ($this->searchable as $i => $column) {
            $key = ':search_' . $i;
            $likes[] = "{$column} LIKE {$key}";
            $params[$key] = '%' . $term . '%';
        }
        $this->conditions[] = ['sql' => '(' . implode(' OR ', $likes) . ')', 'params' => $params];
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderings[] = ['column' => $this->qualified($column), 'direction' => $direction];
        return $this;
    }

    /** Ordonne selon une colonne fournie par le client, uniquement si whitelistée. */
    public function orderByWhitelisted(?string $column, array $allowed, ?string $direction = null, string $default = 'id'): self
    {
        $column = $column !== null && in_array($column, $allowed, true) ? $column : $default;
        return $this->orderBy($column, $direction ?? 'ASC');
    }

    public function limit(int $limit, int $offset = 0): self
    {
        $this->limit  = max(0, $limit);
        $this->offset = max(0, $offset);
        return $this;
    }

    private function qualifyApply(): void
    {
        // Les colonnes ont déjà été qualifiées à l'enregistrement.
    }

    private function qualified(string $column): string
    {
        $column = trim($column);
        if ($column === '*') {
            return $this->alias . '.*';
        }
        if (str_contains($column, '(') || str_contains($column, ' ')) {
            // Expression SQL explicite : on n'ajoute pas d'alias
            return $column;
        }
        if (str_contains($column, '.')) {
            [$qualifier, $name] = explode('.', $column, 2);
            return Database::assertIdentifier($qualifier) . '.' . Database::assertIdentifier($name);
        }
        return $this->alias . '.' . Database::assertIdentifier($column);
    }

    private function key(string $column): string
    {
        return preg_replace('/[^A-Za-z0-9_]/', '_', $column) ?? 'k';
    }

    private function buildWhere(): array
    {
        if ($this->conditions === []) {
            return ['1=1', []];
        }
        $clauses = [];
        $params  = [];
        foreach ($this->conditions as $condition) {
            $clauses[] = $condition['sql'];
            $params    += $condition['params'];
        }
        return [implode(' AND ', $clauses), $params];
    }

    private function buildOrder(): string
    {
        if ($this->orderings === []) {
            return "";
        }
        $parts = [];
        foreach ($this->orderings as $ordering) {
            $parts[] = $ordering['column'] . ' ' . $ordering['direction'];
        }
        return ' ORDER BY ' . implode(', ', $parts);
    }

    /** Exécute la requête et retourne les lignes. */
    public function get(): array
    {
        [$where, $params] = $this->buildWhere();
        $sql = sprintf(
            'SELECT %s FROM %s AS %s WHERE %s%s%s',
            implode(', ', $this->columns),
            $this->table,
            $this->alias,
            $where,
            $this->buildOrder(),
            $this->limit !== null ? ' LIMIT ' . $this->limit . ' OFFSET ' . $this->offset : ''
        );
        return Database::select($sql, $params);
    }

    public function first(): ?array
    {
        $this->limit(1);
        $rows = $this->get();
        return $rows[0] ?? null;
    }

    public function count(): int
    {
        [$where, $params] = $this->buildWhere();
        return (int) Database::scalar(
            sprintf('SELECT COUNT(*) FROM %s AS %s WHERE %s', $this->table, $this->alias, $where),
            $params
        );
    }

    public function sum(string $column): float
    {
        [$where, $params] = $this->buildWhere();
        return (float) Database::scalar(
            sprintf('SELECT COALESCE(SUM(%s),0) FROM %s AS %s WHERE %s', $this->qualified($column), $this->table, $this->alias, $where),
            $params
        );
    }

    /**
     * Pagination complète : données + métadonnées.
     *
     * @return array{data:array,meta:array}
     */
    public function paginate(int $page = 1, ?int $perPage = null): array
    {
        $perPage = $perPage ?? Config::int('PAGINATION_SIZE', 25);
        $perPage = max(1, min($perPage, 200));
        $page    = max(1, $page);

        $total = $this->count();
        $rows  = $this->limit($perPage, ($page - 1) * $perPage)->get();

        return [
            'data' => $rows,
            'meta' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
        ];
    }
}
