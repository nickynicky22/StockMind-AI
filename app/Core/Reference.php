<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Reference — génération de références métier uniques (INV-2026-000123).
 *
 * La numérotation ne repose pas sur COUNT(*) : un simple comptage entre en
 * collision dès qu'une ligne est supprimée, qu'un import crée des trous ou
 * qu'un doublon de séquence existe. On lit ici le plus grand suffixe
 * numérique déjà utilisé pour l'année courante, puis on incrémente.
 *
 * Le format reste lisible et stable : PREFIX-AAAA-NNNNNN.
 */
final class Reference
{
    /**
     * Prochaine référence disponible pour un préfixe et une table donnés.
     *
     * @param string $prefix Préfixe métier (SO, PO, DL, GR, INV, RT…)
     * @param string $table  Table porteuse de la colonne de référence
     */
    public static function next(string $prefix, string $table, string $column = 'reference', ?string $year = null): string
    {
        $table  = Database::assertIdentifier($table);
        $column = Database::assertIdentifier($column);
        $year   = $year ?? date('Y');

        // Le suffixe est le dernier segment après le tiret : on en prend le
        // maximum numérique pour l'année concernée, ce qui garantit l'unicité
        // même en présence de trous dans la numérotation.
        $max = Database::scalar(
            "SELECT MAX(CAST(SUBSTRING_INDEX({$column}, '-', -1) AS UNSIGNED))
             FROM {$table}
             WHERE {$column} LIKE :pattern",
            [':pattern' => $prefix . '-' . $year . '-%']
        );

        return sprintf('%s-%s-%06d', $prefix, $year, (int) $max + 1);
    }
}
