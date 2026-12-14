<?php
/**
 * Achats — commandes fournisseurs et suivi d'approvisionnement.
 *
 * Données servies par la route /purchases (FlowController).
 *   $orders  lignes po.* + supplier_name, warehouse_name, lignes, jours_restants
 *   $meta    pagination
 */

$orders = $orders ?? [];
$meta   = $meta ?? [];

$statuts = [
    'DRAFT' => ['info', 'Brouillon'], 'PENDING_APPROVAL' => ['warn', 'Attente validation'],
    'APPROVED' => ['ok', 'Approuvée'], 'SENT' => ['info', 'Envoyée'], 'PARTIALLY_RECEIVED' => ['warn', 'Réception partielle'],
    'RECEIVED' => ['ok', 'Reçue'], 'CANCELLED' => ['danger', 'Annulée'], 'CLOSED' => ['info', 'Clôturée'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Achats — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛒</text></svg>">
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
                        <h1>Commandes fournisseurs</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($orders)); ?> commande(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/purchases?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/purchases?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <?php if (empty($orders)): ?>
                    <div class="table-wrap"><p class="empty-state">Aucune commande fournisseur.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Fournisseur</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Commandée le</th>
                                    <th scope="col">Attendue</th>
                                    <th scope="col">Lignes</th>
                                    <th scope="col">Total</th>
                                    <th scope="col">Retard</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $o): ?>
                                    <?php [$sev, $libelle] = $statuts[$o['status'] ?? ''] ?? ['info', (string) ($o['status'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($o['reference'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['supplier_name'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['warehouse_name'] ?? '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelle); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($o['order_date'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['expected_date'] ?? '—')); ?></td>
                                        <td class="num"><?php echo (int) ($o['lignes'] ?? 0); ?></td>
                                        <td class="num"><?php echo money((float) ($o['total_amount'] ?? 0), $o['currency'] ?? null, 2); ?></td>
                                        <td>
                                            <?php if ((int) ($o['is_late'] ?? 0) === 1): ?>
                                                <span class="status-pill status-pill--danger"><span class="dot"></span>En retard</span>
                                            <?php else: ?>
                                                <span class="text-3">—</span>
                                            <?php endif; ?>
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
                                <a class="btn btn--sm btn--secondary" href="/purchases?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/purchases?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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

