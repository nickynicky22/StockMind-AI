<?php
/**
 * Opérations — liste d'agrégation des opérations (mouvements, par exemple).
 *
 * Consomme l'API : GET /api/stock/movements
 *                   GET /api/wms/tasks
 */

$state = $state ?? 'loading';
$movements = $movements ?? [];
$movementMeta = $movementMeta ?? [];
$tasks = $tasks ?? [];
$wmsDashboard = $wmsDashboard ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Opérations — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .stat-strip { display: flex; flex-direction: column; gap: var(--sp-12); margin-bottom: var(--sp-16); }
        .stat-row { display: flex; gap: var(--sp-12); align-items: center; }
        .stat-num { font-size: var(--fs-20); font-weight: var(--fw-semibold); font-variant-numeric: var(--num-tabular); }
        .stat-lbl { font-size: var(--fs-12); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .table-wrap { overflow-x: auto; border: 1px solid var(--border-1); border-radius: var(--r-md); background-color: var(--surface-1); }
        .table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .table th { text-align: left; padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); border-bottom: 1px solid var(--border-1); white-space: nowrap; }
        .table td { padding: var(--sp-12) var(--sp-16); border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        .table tbody tr:hover { background-color: var(--surface-hover); }
        .status-pill { display: inline-flex; align-items: center; gap: 6px; padding: 2px var(--sp-8); border-radius: var(--r-full); font-size: var(--fs-12); font-weight: var(--fw-medium); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .status-pill .dot { width: 6px; height: 6px; border-radius: var(--r-full); background-color: currentColor; flex: none; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <header class="app-topbar">
            <div class="app-topbar__left">
                <button class="btn btn--icon btn--sm" id="menu-toggle" aria-label="Ouvrir la navigation"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg></button>
                <div class="app-topbar__scope">Opérations</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thème clair ou sombre">☀️</button>
                <div class="btn-group">
                    <a class="btn btn--sm btn--secondary" href="/api/export/movements?format=csv" title="Exporter en CSV" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                    </a>
                    <a class="btn btn--sm btn--secondary" href="/api/export/movements?format=excel" title="Exporter en Excel" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                    </a>
                </div>
            </div>
        </header>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement des opérations…</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : movements.view.</div>
                <?php else: ?>
                    <?php if (empty($wmsDashboard)): ?>
                        <div class="loading"><span class="spinner"></span>Chargement…</div>
                    <?php else: ?>
                        <div class="stat-strip">
                            <div class="stat-row">
                                <div class="stat-num"><?php echo (int)($wmsDashboard['mouvements_fensis'] ?? 0); ?></div>
                                <div class="stat-lbl">Mouvements cette semaine</div>
                            </div>
                            <div class="stat-row">
                                <div class="stat-num"><?php echo (int)($wmsDashboard['taches_en_cours'] ?? 0); ?></div>
                                <div class="stat-lbl">Tâches en cours</div>
                            </div>
                            <div class="stat-row">
                                <div class="stat-num"><?php echo (int)($wmsDashboard['taches_terminees'] ?? 0); ?></div>
                                <div class="stat-lbl">Tâches terminées</div>
                            </div>
                            <div class="stat-row">
                                <div class="stat-num"><?php echo number_format($wmsDashboard['mouvement_value'] ?? 0, 0, ',', ' '); ?> <?php echo htmlspecialchars($wmsDashboard['devise'] ?? 'EUR'); ?></div>
                                <div class="stat-lbl">Valeur des mouvements</div>
                            </div>
                        </div>

                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Référence</th>
                                        <th>Produit</th>
                                        <th>Quantité</h1></th>
                                        <th>Unite</th>
                                        <th>Emplacement source</th>
                                        <th>Emplacement destination</th>
                                        <th>Statut</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($movements, 0, 40) as $m): ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars($m['reference'] ?? '—'); ?></td>
                                        <td><?php echo htmlspecialchars($m['product_name'] ?? '—'); ?></td>
                                        <td class="tnum"><?php echo number_format($m['qty'] ?? 0, 2, ',', ' '); ?></td>
                                        <td class="mono"><?php echo htmlspecialchars($m['unit_code'] ?? '—'); ?></td>
                                        <td><?php echo htmlspecialchars($m['source_code'] ?? '—'); ?></td>
                                        <td><?php echo htmlspecialchars($m['dest_code'] ?? '—'); ?></td>
                                        <td><span class="status-pill" style="color: var(--state-info); border: 1px solid var(--state-info-bd);"><span class="dot"></span><?php echo htmlspecialchars($m['status'] ?? 'IN_TRANSIT'); ?></span></td>
                                        <td class="text-13"><?php echo htmlspecialchars(dt($m['created_at'] ?? null, false)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="pagination">
                            <span class="pagination__count"><?php echo (int)($movementMeta['page'] ?? 0); ?>/<?php echo (int)($movementMeta['total_pages'] ?? 0); ?> · <?php echo (int)($movementMeta['total'] ?? 0); ?></span>
                            <div class="pagination__nav"><a class="btn btn--sm btn--secondary" href="/movements?page=<?php echo (int)($movementMeta['page'] ?? 1) - 1; ?>">Précédent</a><a class="btn btn--sm btn--primary" href="/movements?page=<?php echo (int)($movementMeta['page'] ?? 1) + 1; ?>">Suivant</a></div>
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

