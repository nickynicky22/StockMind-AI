<?php
/**
 * Livraisons â€” expÃ©ditions clients.
 *
 * DonnÃ©es servies par la route /deliveries (FlowController::deliveries).
 *   $livraisons  lignes d.* + customer_name, warehouse_name, order_reference
 *   $meta        pagination
 */

$livraisons = $livraisons  [];
$meta       = $meta  [];

$statuts = [
    'PLANNED' => ['info', 'PlanifiÃ©e'], 'IN_TRANSIT' => ['warn', 'En transit'],
    'DELIVERED' => ['ok', 'LivrÃ©e'], 'FAILED' => ['danger', 'Ã‰chec'], 'RETURNED' => ['danger', 'RetournÃ©e'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Livraisons â€” StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>ðŸšš</text></svg>">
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
        <main class="app-content" id="main">
            <div class="app-content__inner">
                <div class="page-head">
                    <div>
                        <h1>Livraisons</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total']  count($livraisons)); ?> livraison(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/deliveries?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/deliveries?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <?php if (empty($livraisons)): ?>
                    <div class="table-wrap"><p class="empty-state">Aucune livraison.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">RÃ©fÃ©rence</th>
                                    <th scope="col">Commande</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">EntrepÃ´t</th>
                                    <th scope="col">Transporteur</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Suivi</th>
                                    <th scope="col">CrÃ©Ã©e le</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($livraisons as $l): ?>
                                    <?php [$sev, $libelle] = $statuts[$l['status']  '']  ['info', (string) ($l['status']  'â€”')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($l['reference']  'â€”')); ?></td>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($l['order_reference']  'â€”')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($l['customer_name']  'â€”')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($l['warehouse_name']  'â€”')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($l['carrier']  'â€”')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelle); ?></span></td>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($l['tracking_number']  'â€”')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($l['created_at']  'â€”')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages']  1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page']  1); ?>/<?php echo (int) ($meta['total_pages']  1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/deliveries?page=<?php echo max(1, (int) ($meta['page']  1) - 1); ?>">PrÃ©cÃ©dent</a>
                                <a class="btn btn--sm btn--primary" href="/deliveries?page=<?php echo (int) ($meta['page']  1) + 1; ?>">Suivant</a>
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

