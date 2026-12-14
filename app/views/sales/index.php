<?php
/**
 * Ventes — commandes clients.
 *
 * Données servies par la route /sales (FlowController).
 *   $resume  chiffres clés {commandes, livrees, en_cours, avec_reliquat, ca, marge, panier_moyen}
 *   $orders  lignes so.* + customer_name
 *   $meta    pagination
 */

$resume = $resume ?? [];
$orders = $orders ?? [];
$meta   = $meta ?? [];

$statuts = [
    'DRAFT' => ['info', 'Brouillon'], 'CONFIRMED' => ['info', 'Confirmée'],
    'RESERVED' => ['ok', 'Réservée'], 'PARTIALLY_RESERVED' => ['warn', 'Réservation partielle'],
    'PICKING' => ['warn', 'En préparation'], 'SHIPPED' => ['info', 'Expédiée'],
    'DELIVERED' => ['ok', 'Livrée'], 'CANCELLED' => ['danger', 'Annulée'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ventes — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🧾</text></svg>">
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
                        <h1>Commandes clients</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($orders)); ?> commande(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/sales?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/sales?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <?php if (!empty($resume)): ?>
                    <div class="chips">
                        <div class="chip"><span class="chip__label">Commandes</span><span class="chip__value"><?php echo (int) ($resume['commandes'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">En cours</span><span class="chip__value"><?php echo (int) ($resume['en_cours'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">Livrées</span><span class="chip__value"><?php echo (int) ($resume['livrees'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">Avec reliquat</span><span class="chip__value"><?php echo (int) ($resume['avec_reliquat'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">CA 30 j</span><span class="chip__value"><?php echo money((float) ($resume['ca'] ?? 0)); ?></span></div>
                        <div class="chip"><span class="chip__label">Panier moyen</span><span class="chip__value"><?php echo money((float) ($resume['panier_moyen'] ?? 0)); ?></span></div>
                    </div>
                <?php endif; ?>

                <?php if (empty($orders)): ?>
                    <div class="table-wrap"><p class="empty-state">Aucune commande client.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Canal</th>
                                    <th scope="col">Priorité</th>
                                    <th scope="col">Commandée le</th>
                                    <th scope="col">Total</th>
                                    <th scope="col">Reliquat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $o): ?>
                                    <?php [$sev, $libelle] = $statuts[$o['status'] ?? ''] ?? ['info', (string) ($o['status'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($o['reference'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['customer_name'] ?? '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelle); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($o['channel'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['priority'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($o['order_date'] ?? '—')); ?></td>
                                        <td class="num"><?php echo money((float) ($o['total_amount'] ?? 0), $o['currency'] ?? null, 2); ?></td>
                                        <td>
                                            <?php if ((int) ($o['has_backorder'] ?? 0) === 1): ?>
                                                <span class="status-pill status-pill--warn"><span class="dot"></span>Oui</span>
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
                                <a class="btn btn--sm btn--secondary" href="/sales?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/sales?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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

