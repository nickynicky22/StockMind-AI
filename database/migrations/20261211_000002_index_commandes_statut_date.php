<?php
declare(strict_types=1);

/**
 * Remplace les index simples sur le statut des commandes par des index
 * composites (statut, date). Les listes filtrent souvent par statut puis
 * trient par date : l'index composite supprime le tri temporaire observé
 * avec EXPLAIN. La migration est idempotente pour une base neuve, dont le
 * schéma contient déjà les nouveaux index.
 */
return static function (\PDO $pdo): void {
    $hasIndex = static function (string $table, string $index) use ($pdo): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.statistics
              WHERE table_schema = DATABASE() AND table_name = :table AND index_name = :index'
        );
        $stmt->execute([':table' => $table, ':index' => $index]);
        return (int) $stmt->fetchColumn() > 0;
    };

    $add = static function (string $table, string $index, string $columns) use ($pdo, $hasIndex): void {
        if (!$hasIndex($table, $index)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$index}` ({$columns})");
        }
    };

    $drop = static function (string $table, string $index) use ($pdo, $hasIndex): void {
        if ($hasIndex($table, $index)) {
            $pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
        }
    };

    $add('sales_orders', 'idx_so_status_date', '`status`, `order_date`');
    $add('purchase_orders', 'idx_po_status_date', '`status`, `order_date`');

    // L'ancien index simple est un préfixe du nouveau : il devient redondant.
    $drop('sales_orders', 'idx_so_status');
    $drop('purchase_orders', 'idx_po_status');
};
