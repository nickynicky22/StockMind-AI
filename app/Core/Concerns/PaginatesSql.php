<?php
declare(strict_types=1);

namespace App\Core\Concerns;

use App\Core\Database;
use App\Core\Response;

/**
 * PaginatesSql — pagination uniforme pour les listes construites en SQL brut
 * avec jointures (les requêtes jointes ne passent pas par QueryBuilder).
 *
 * Le segment `FROM ... WHERE ...` est fourni par le contrôleur ; le total est
 * calculé via une sous-requête de comptage, puis la page est prélevée. Tous
 * les paramètres sont liés, aucune valeur n'est concaténée dans le SQL.
 */
trait PaginatesSql
{
    /**
     * @param string $columns Colonnes sélectionnées (déjà validées)
     * @param string $from    Segment FROM + jointures + WHERE
     * @param array<string,mixed> $params Paramètres liés
     */
    protected function paginateSql(
        string $columns,
        string $from,
        array $params,
        string $order,
        int $page,
        int $perPage
    ): Response {
        $page    = max(1, $page);
        $perPage = max(1, min($perPage, 200));
        $offset  = ($page - 1) * $perPage;

        $total = (int) Database::scalar("SELECT COUNT(*) {$from}", $params);

        $rows = Database::select(
            "SELECT {$columns} {$from} ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return Response::paginated([
            'data' => $rows,
            'meta' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
        ]);
    }

    /**
     * Ajoute un filtre d'égalité si la valeur est renseignée.
     *
     * @param array<int,string> $where
     * @param array<string,mixed> $params
     */
    protected function addEqual(array &$where, array &$params, string $column, mixed $value, string $key): void
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return;
        }
        $where[] = "{$column} = :{$key}";
        $params[":" . $key] = $value;
    }

    /**
     * Ajoute un filtre de recherche plein texte sur plusieurs colonnes.
     *
     * @param array<int,string> $where
     * @param array<string,mixed> $params
     * @param array<int,string> $columns
     */
    protected function addSearch(array &$where, array &$params, array $columns, ?string $term, string $key = 'q'): void
    {
        if ($term === null || trim($term) === '' || $columns === []) {
            return;
        }

        $parts = [];
        foreach ($columns as $i => $column) {
            $parts[] = "{$column} LIKE :{$key}_{$i}";
            $params[":" . $key . '_' . $i] = '%' . trim($term) . '%';
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    /**
     * Ajoute un filtre de plage de dates.
     *
     * @param array<int,string> $where
     * @param array<string,mixed> $params
     */
    protected function addDateRange(array &$where, array &$params, string $column, ?string $from, ?string $to, string $key): void
    {
        if ($from !== null && $from !== '') {
            $where[] = "{$column} >= :{$key}_from";
            $params[":" . $key . '_from'] = $from;
        }
        if ($to !== null && $to !== '') {
            $where[] = "{$column} <= :{$key}_to";
            $params[":" . $key . '_to'] = $to;
        }
    }
}
