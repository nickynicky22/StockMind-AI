<?php
/**
 * Entrepôts — liste des sites de stockage.
 *
 * Données servies par la route /warehouses (catalogue unifié).
 *   $entrepots  lignes {id, code, name, warehouse_type, city, is_active, ...}
 *   $meta       pagination {page, per_page, total, total_pages}
 */

$entrepots = $entrepots ?? [];
$meta      = $meta ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrepôts — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <div>
                        <h1>Entrepôts</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($entrepots)); ?> entrepôt(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/warehouses?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/warehouses?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <?php if (empty($entrepots)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'livraison-commande'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun entrepôt enregistré.</p></div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Nom</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Ville</th>
                                    <th scope="col">Surface (m²)</th>
                                    <th scope="col">Positions</th>
                                    <th scope="col">Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($entrepots as $e): ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($e['code'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($e['name'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($e['warehouse_type'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($e['city'] ?? '—')); ?></td>
                                        <td class="num"><?php echo isset($e['total_area_m2']) && $e['total_area_m2'] !== null ? number_format((float) $e['total_area_m2'], 0, ',', ' ') : '—'; ?></td>
                                        <td class="num"><?php echo isset($e['max_pallet_positions']) && $e['max_pallet_positions'] !== null ? number_format((int) $e['max_pallet_positions'], 0, ',', ' ') : '—'; ?></td>
                                        <td>
                                            <span class="status-pill <?php echo ((int) ($e['is_active'] ?? 0)) === 1 ? 'status-pill--ok' : 'status-pill--info'; ?>">
                                                <span class="dot"></span><?php echo ((int) ($e['is_active'] ?? 0)) === 1 ? 'Actif' : 'Inactif'; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/warehouses?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/warehouses?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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

