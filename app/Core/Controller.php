<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Controller — socle commun à tous les contrôleurs de modules.
 *
 * Fournit : lecture des paramètres de liste (page, tri, filtres), réponses
 * normalisées, validation rapide et journalisation d'audit.
 */
abstract class Controller
{
    /** Page courante demandée par le client. */
    protected function page(Request $request): int
    {
        return max(1, $request->queryInt('page', 1));
    }

    /** Taille de page, bornée. */
    protected function perPage(Request $request, int $default = 25, int $max = 200): int
    {
        return max(1, min($request->queryInt('per_page', $default), $max));
    }

    /** Colonne de tri validée contre une liste blanche. */
    protected function sortColumn(Request $request, array $allowed, string $default): string
    {
        $column = $request->query('sort');
        return is_string($column) && in_array($column, $allowed, true) ? $column : $default;
    }

    protected function sortDirection(Request $request, string $default = 'ASC'): string
    {
        $dir = strtoupper((string) $request->query('dir', $default));
        return $dir === 'DESC' ? 'DESC' : 'ASC';
    }

    /** Filtres standards issus de la query string. */
    protected function filters(Request $request, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $request->query($key);
            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /**
     * Valide les données et retourne soit les données validées,
     * soit une réponse d'erreur 422.
     *
     * @return array{0:bool,1:mixed} [succès, données|réponse d'erreur]
     */
    protected function validate(Request $request, array $rules, array $labels = []): array
    {
        $validator = Validator::make($request->all(), $rules, $labels);

        if ($validator->fails()) {
            return [false, Response::validation($validator->errors())];
        }

        return [true, $validator->validated()];
    }

    /** Valide et retourne directement la réponse d'erreur si invalide. */
    protected function validateOrFail(Request $request, array $rules, array $labels = []): array
    {
        [$ok, $result] = $this->validate($request, $rules, $labels);
        if (!$ok) {
            throw new ValidationException($result);
        }
        return $result;
    }

    /** Enregistre une création dans le journal d'audit. */
    protected function auditCreate(string $module, string $entityType, int $id, string $label, array $data): void
    {
        Audit::log('CREATE', $entityType, (string) $id, $label, $module, 'INFO', null, $data);
    }

    protected function auditUpdate(string $module, string $entityType, int $id, string $label, array $before, array $after): void
    {
        Audit::updated($entityType, (string) $id, $label, $module, $before, $after);
    }

    protected function auditDelete(string $module, string $entityType, int $id, string $label, array $before): void
    {
        Audit::log('DELETE', $entityType, (string) $id, $label, $module, 'WARNING', $before, null);
    }

    /** Référence unique lisible (ex. PR-2026-000123). */
    protected function generateReference(string $prefix, string $table, string $column = 'reference'): string
    {
        $table  = Database::assertIdentifier($table);
        $column = Database::assertIdentifier($column);
        $year   = date('Y');

        $last = Database::scalar(
            "SELECT {$column} FROM {$table}
             WHERE {$column} LIKE :pattern
             ORDER BY id DESC LIMIT 1",
            [':pattern' => $prefix . '-' . $year . '-%']
        );

        $sequence = 1;
        if (is_string($last) && preg_match('/-(\d+)$/', $last, $m)) {
            $sequence = (int) $m[1] + 1;
        }

        return sprintf('%s-%s-%06d', $prefix, $year, $sequence);
    }
}
