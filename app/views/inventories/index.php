<?php
/**
 * Inventaires — campagnes d'inventaire physique.
 *
 * Données servies par la route /inventories (InventoryController::inventories).
 *   $inventaires  lignes i.* + warehouse_name, zone_name, first_name, last_name
 *   $meta         pagination
 */

$inventaires = $inventaires ?? [];
$meta        = $meta ?? [];

$statuts = [
    'DRAFT' => ['info', 'Brouillon'], 'OPEN' => ['warn', 'Ouvert'], 'IN_PROGRESS' => ['warn', 'En cours'],
    'COUNTED' => ['info', 'Compté'], 'VALIDATED' => ['ok', 'Validé'], 'CANCELLED' => ['danger', 'Annulé'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventaires — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📋</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <div>
                        <h1>Inventaires physiques</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($inventaires)); ?> campagne(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/inventories?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/inventories?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <?php if (empty($inventaires)): ?>
                    <div class="table-wrap"><p class="empty-state">Aucune campagne d'inventaire. Ouvrez-en une depuis l'API : POST /api/inventories.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Zone</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Validé par</th>
                                    <th scope="col">Créée le</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($inventaires as $inv): ?>
                                    <?php [$sev, $libelle] = $statuts[$inv['status'] ?? ''] ?? ['info', (string) ($inv['status'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($inv['reference'] ?? ('INV-' . ($inv['id'] ?? '—')))); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($inv['inventory_type'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($inv['warehouse_name'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($inv['zone_name'] ?? '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelle); ?></span></td>
                                        <td><?php echo htmlspecialchars(trim(($inv['first_name'] ?? '') . ' ' . ($inv['last_name'] ?? '')) !== '' ? trim(($inv['first_name'] ?? '') . ' ' . ($inv['last_name'] ?? '')) : '—'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($inv['created_at'] ?? '—')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/inventories?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/inventories?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
    
</script>
</body>
</html>

