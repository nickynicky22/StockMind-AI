<?php
/**
 * Prévisions de demande — lecture des prévisions du moteur et génération.
 *
 * Données servies par la route /forecasts.
 *   $previsions  lignes demand_forecasts + sku, product_name, warehouse_name
 *   $meta        pagination {page, per_page, total, total_pages}
 *   $serie ?? [{forecast_date, prevu, reel, nb}] — une ligne par date future
 *   $totaux      {nb, qte, confiance, produits} sur l'horizon affiché
 *   $mape        erreur moyenne absolue des prévisions confrontées au réel (%)
 *   $peutGenerer bool — POST /api/ai/forecasts/generate autorisé
 */

$previsions  = $previsions ?? [];
$meta        = $meta ?? [];
$serie       = $serie ?? [];
$totaux      = $totaux ?? [];
$mape        = $mape ?? null;
$peutGenerer = $peutGenerer ?? false;

$methodes = [
    'MOVING_AVERAGE'       => 'Moyenne mobile',
    'EXPONENTIAL_SMOOTHING' => 'Lissage exponentiel',
    'HOLT_WINTERS'         => 'Holt-Winters',
    'LINEAR_REGRESSION'    => 'Régression linéaire',
    'SEASONAL_NAIVE'       => 'Naïve saisonnière',
    'AI_MODEL'             => 'Modèle IA',
    'GEMINI'               => 'Modèle Gemini',
];

// Le graphique ne trace que les dates réellement observées pour le réel :
// une série `null` interrompt proprement la courbe au lieu de la ramener à zéro.
$labels = array_map(static fn (array $l): string => date('d/m', strtotime((string) $l['forecast_date'])), $serie);
$prevu  = array_map(static fn (array $l): float => round((float) ($l['prevu'] ?? 0), 2), $serie);
$reel   = array_map(static fn (array $l): ?float => ($l['reel'] ?? null)  ? null : round((float) $l['reel'], 2), $serie);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prévisions de demande — StockMind AI</title>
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
        <?php $scope = 'Prévisions'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Prévisions de demande</h1>
                    <span class="page-head__hint"><?php echo (int) ($totaux['nb'] ?? $meta['total'] ?? count($previsions)); ?> prévision(s) à venir · <?php echo (int) ($totaux['produits'] ?? 0); ?> référence(s)</span>
                </div>

                <div class="alert alert--neutral" id="forecast-feedback" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if ($peutGenerer): ?>
                    <div class="actions" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; margin-bottom: var(--sp-16);">
                        <button class="btn btn--primary" type="button" id="generate-forecasts">Générer les prévisions</button>
                        <span class="page-head__hint">Recalcule les prévisions des références les plus actives (200 max) puis les confronte au réel.</span>
                    </div>
                <?php endif; ?>

                <div class="chips">
                    <div class="chip"><span class="chip__label">Prévisions à venir</span><span class="chip__value"><?php echo (int) ($totaux['nb'] ?? 0); ?></span></div>
                    <div class="chip"><span class="chip__label">Quantité prévue</span><span class="chip__value"><?php echo qty((float) ($totaux['qte'] ?? 0)); ?></span></div>
                    <div class="chip"><span class="chip__label">Confiance moyenne</span><span class="chip__value"><?php echo percent((float) ($totaux['confiance'] ?? 0)); ?></span></div>
                    <div class="chip"><span class="chip__label">Erreur MAPE (90 j)</span><span class="chip__value"><?php echo $mape  ? '—' : percent((float) $mape); ?></span></div>
                </div>

                <section class="section" aria-label="Prévu contre réel">
                    <div class="section__header"><h2 class="section__title">Prévu contre réel (par date de prévision)</h2></div>
                    <?php if ($serie === []): ?>
                        <div class="table-wrap"><div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune prévision à venir.<?php echo $peutGenerer ? ' Utilisez « Générer les prévisions ».' : ''; ?></p></div></div>
                    <?php else: ?>
                        <div class="chart-box" id="forecast-chart"></div>
                    <?php endif; ?>
                </section>

                <?php if (empty($previsions)): ?>
                    <div class="table-wrap" style="margin-top: var(--sp-16);"><p class="empty-state">Aucune ligne de prévision sur cette page.</p></div>
                <?php else: ?>
                    <div class="table-wrap" style="margin-top: var(--sp-16);">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Produit</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Horizon</th>
                                    <th scope="col">Qté prévue</th>
                                    <th scope="col">Intervalle</th>
                                    <th scope="col">Confiance</th>
                                    <th scope="col">Méthode</th>
                                    <th scope="col">Réel</th>
                                    <th scope="col">Écart</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($previsions as $p): ?>
                                    <?php
                                    $confiance = isset($p['confidence']) && $p['confidence'] !== null ? (float) $p['confidence'] : null;
                                    $sevConf   = $confiance  ? 'info' : ($confiance >= 75 ? 'ok' : ($confiance >= 50 ? 'warn' : 'danger'));
                                    $borneBas  = $p['lower_bound'] ?? null;
                                    $borneHaut = $p['upper_bound'] ?? null;
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) (($p['product_name'] ?? '') !== '' ? ($p['product_name'] . ' — ' . ($p['sku'] ?? '?')) : ($p['sku'] ?? '—'))); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($p['warehouse_name'] ?? 'Tous')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($p['forecast_date'] ?? '—')); ?></td>
                                        <td class="num"><?php echo (int) ($p['horizon_days'] ?? 0); ?> j</td>
                                        <td class="num"><?php echo qty((float) ($p['forecast_qty'] ?? 0)); ?></td>
                                        <?php // Une quantité ne peut pas être négative : la borne basse d'un intervalle de prévision, si, on la ramène à zéro à l'affichage. ?>
                                        <td class="num"><?php echo ($borneBas !== null && $borneHaut !== null) ? '—' : (qty(max(0.0, (float) $borneBas)) . ' – ' . qty((float) $borneHaut)); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevConf); ?>"><span class="dot"></span><?php echo $confiance  ? 'n/d' : percent($confiance); ?></span></td>
                                        <td><?php echo htmlspecialchars($methodes[$p['method'] ?? ''] ?? (string) ($p['method'] ?? '—')); ?></td>
                                        <td class="num"><?php echo $p['actual_qty']  ? '<span class="status-pill status-pill--info"><span class="dot"></span>En attente</span>' : qty((float) $p['actual_qty']); ?></td>
                                        <td class="num"><?php echo $p['error_pct']  ? '—' : percent((float) $p['error_pct']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?> · <?php echo (int) ($meta['total'] ?? 0); ?> prévision(s)</span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/forecasts?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/forecasts?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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
<script>window.__SM_FORECAST__ = <?php echo json_encode(['labels' => $labels, 'prevu' => $prevu, 'reel' => $reel], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="/assets/js/vendor/chart.umd.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    import { createChart } from '/assets/js/ui/charts.js';

    initTheme();

    const serie = window.__SM_FORECAST__ || { labels: [], prevu: [], reel: [] };
    if (serie.labels.length > 0) {
        createChart(document.getElementById('forecast-chart'), 'forecast-chart-canvas', {
            labels: serie.labels,
            datasets: [
                { label: 'Prévu', data: serie.prevu, tooltipFormat: 'qty', borderColor: '#613B99', backgroundColor: 'rgba(97, 59, 153, 0.15)', fill: true, tension: 0.25, pointRadius: 2 },
                { label: 'Réel', data: serie.reel, tooltipFormat: 'qty', borderColor: '#12556A', backgroundColor: 'rgba(18, 85, 106, 0.10)', tension: 0.25, pointRadius: 2, spanGaps: false },
            ],
            type: 'line',
            options: { scales: { y: { beginAtZero: true } } },
        });
    }

    // Génération des prévisions : action mutante, protégée par la même origine
    // et l'en-tête X-Requested-With (le routeur refuse les POST sans l'un des deux).
    const generateur = document.getElementById('generate-forecasts');
    const retours = document.getElementById('forecast-feedback');

    const message = (texte, variante) => {
        if (!retours) return;
        retours.hidden = false;
        retours.className = 'alert alert--' + (variante === 'ok' ? 'success' : 'danger');
        retours.textContent = texte;
    };

    generateur?.addEventListener('click', async () => {
        if (!window.confirm('Recalculer les prévisions de demande ?')) return;
        generateur.disabled = true;
        message('Génération des prévisions en cours…', 'ok');
        try {
            const res = await fetch('/api/ai/forecasts/generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ limit: 200 }),
            });
            const data = await res.json().catch(() => null);
            if (res.ok) {
                message(data?.message || 'Prévisions générées.', 'ok');
                window.location.reload();
            } else {
                message(data?.error?.message || 'La génération a échoué (HTTP ' + res.status + ').', 'error');
                generateur.disabled = false;
            }
        } catch {
            message('La génération a échoué : réseau indisponible.', 'error');
            generateur.disabled = false;
        }
    });
</script>
</body>
</html>

