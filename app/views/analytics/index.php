<?php
/**
 * Analytique — indicateurs, tendances et produits phares.
 *
 * Données servies par la route /analytics.
 *   $kpis      AnalyticsService::kpis() (valeur_stock, ca_30j, marge_30j, taux_service…)
 *   $tendances AnalyticsService::trends() ({ventes, achats, mouvements, valeur_stock})
 *   $tops      AnalyticsService::topProducts() — {name, ca ou marge ou quantite…}
 */

$kpis      = $kpis ?? [];
$tendances = $tendances ?? [];
$tops      = $tops ?? [];

// Série CA par jour (14 derniers jours présents dans les tendances).
$ventes = array_slice((array) ($tendances['ventes'] ?? []), -14);
$serieCa = [
    'labels' => array_map(static fn (array $v): string => date('d/m', strtotime((string) $v['jour'])), $ventes),
    'values' => array_map(static fn (array $v): float => (float) ($v['ca'] ?? 0), $ventes),
];
$topDix = array_slice((array) $tops, 0, 10);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analytique — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(210px, 100%), 1fr)); gap: var(--sp-12); margin-bottom: var(--sp-16); }
        .kpi { display: flex; flex-direction: column; gap: var(--sp-4); padding: var(--sp-14); border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); }
        .kpi__label { font-size: var(--fs-11); font-weight: var(--fw-medium); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-2); }
        .kpi__value { font-size: var(--fs-20); font-weight: var(--fw-semibold); font-variant-numeric: var(--num-tabular); }
        .charts-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: var(--sp-16); }
    </style>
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
                    <?php $illu = 'bandeau-graphique'; $illuClass = 'page-head__art page-head__art--bandeau'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <h1>Analytique</h1>
                    <span class="page-head__hint">Indicateurs consolidés — période courante</span>
                </div>

                <div class="kpi-grid">
                    <div class="kpi"><span class="kpi__label">Valeur du stock</span><span class="kpi__value"><?php echo money((float) ($kpis['valeur_stock'] ?? 0)); ?></span></div>
                    <div class="kpi"><span class="kpi__label">CA 30 jours</span><span class="kpi__value"><?php echo money((float) ($kpis['ca_30j'] ?? 0)); ?></span></div>
                    <div class="kpi"><span class="kpi__label">Marge 30 jours</span><span class="kpi__value"><?php echo money((float) ($kpis['marge_30j'] ?? 0)); ?></span></div>
                    <div class="kpi"><span class="kpi__label">Taux de service</span><span class="kpi__value"><?php echo (float) ($kpis['taux_service'] ?? 0); ?> %</span></div>
                    <div class="kpi"><span class="kpi__label">Rotation du stock</span><span class="kpi__value"><?php echo number_format((float) ($kpis['rotation_stock'] ?? 0), 2, ',', ' '); ?></span></div>
                    <div class="kpi"><span class="kpi__label">Couverture (jours)</span><span class="kpi__value"><?php echo number_format((float) ($kpis['couverture_jours'] ?? 0), 0, ',', ' '); ?></span></div>
                    <div class="kpi"><span class="kpi__label">Sous seuil</span><span class="kpi__value"><?php echo (int) ($kpis['references_sous_seuil'] ?? 0); ?></span></div>
                    <div class="kpi"><span class="kpi__label">Anomalies ouvertes</span><span class="kpi__value"><?php echo (int) ($kpis['anomalies_ouvertes'] ?? 0); ?></span></div>
                </div>

                <div class="charts-grid">
                    <section class="section" aria-label="Chiffre d'affaires">
                        <div class="section__header"><h2 class="section__title">Chiffre d'affaires (14 derniers jours)</h2></div>
                        <div class="chart-box" id="ca-chart"></div>
                    </section>
                    <section class="section" aria-label="Produits phares">
                        <div class="section__header"><h2 class="section__title">Produits phares (CA 90 j)</h2></div>
                        <div class="chart-box" id="top-chart"></div>
                    </section>
                </div>

                <section class="section" aria-label="Détail des produits phares" style="margin-top: var(--sp-16);">
                    <div class="section__header"><h2 class="section__title">Détail</h2></div>
                    <?php if (empty($topDix)): ?>
                        <div class="table-wrap"><div class="empty-state"><?php $illu = 'tableau-de-bord'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune donnée de vente sur la période.</p></div></div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr><th scope="col">#</th><th scope="col">Produit</th><th scope="col">CA</th><th scope="col">Marge</th><th scope="col">Quantité</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topDix as $i => $t): ?>
                                        <tr>
                                            <td class="num"><?php echo $i + 1; ?></td>
                                            <td><?php echo htmlspecialchars((string) ($t['name'] ?? $t['product_name'] ?? '—')); ?></td>
                                            <td class="num"><?php echo money((float) ($t['ca'] ?? 0)); ?></td>
                                            <td class="num"><?php echo money((float) ($t['marge'] ?? 0)); ?></td>
                                            <td class="num"><?php echo number_format((float) ($t['quantite'] ?? $t['qty'] ?? 0), 0, ',', ' '); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script>window.__SM_CA__ = <?php echo json_encode($serieCa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>; window.__SM_TOP__ = <?php echo json_encode(array_map(static fn (array $t): array => [
    'nom' => (string) ($t['name'] ?? $t['product_name'] ?? ''),
    'ca' => (float) ($t['ca'] ?? 0),
], $topDix), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="/assets/js/vendor/chart.umd.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    import { createChart } from '/assets/js/ui/charts.js';

    initTheme();
    

    const ca = window.__SM_CA__ || { labels: [], values: [] };
    if (ca.labels.length > 0) {
        createChart(document.getElementById('ca-chart'), 'ca-chart-canvas', {
            labels: ca.labels,
            datasets: [{ label: 'CA', data: ca.values, tooltipFormat: 'money', borderColor: '#613B99', backgroundColor: 'rgba(97, 59, 153, 0.15)', fill: true, tension: 0.25, pointRadius: 2 }],
            type: 'line',
            options: { scales: { y: { beginAtZero: true } } },
        });
    }

    const tops = (window.__SM_TOP__ || []).slice().reverse();
    if (tops.length > 0) {
        createChart(document.getElementById('top-chart'), 'top-chart-canvas', {
            labels: tops.map((t) => t.nom),
            datasets: [{ label: 'CA', data: tops.map((t) => t.ca), tooltipFormat: 'money', backgroundColor: '#12556A', borderRadius: 4 }],
            type: 'bar',
            options: { indexAxis: 'y', scales: { x: { beginAtZero: true } } },
        });
    }
</script>
</body>
</html>

