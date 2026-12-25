<?php
/**
 * Rapport stratégique IA Supply Chain (stocks immobilisés, fournisseurs en retard, ruptures).
 *
 * Variables attendues :
 *   $report  données issues de AiReportService::generate()
 */

$report              = $report ?? [];
$source              = $report['source'] ?? 'LOCAL';
$metrics             = $report['metrics'] ?? [];
$stocksImmobilises   = $report['stocks_immobilises'] ?? [];
$fournisseursRetard  = $report['fournisseurs_retard'] ?? [];
$rupturesProbables   = $report['ruptures_probables'] ?? [];
$markdownContent     = $report['report_markdown'] ?? '';
$generatedAt         = $report['generated_at'] ?? now();
$scope               = 'Rapport IA Supply Chain';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapport Stratégique IA — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <link rel="stylesheet" href="/assets/css/ai-insights.css">
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--sp-16); margin-bottom: var(--sp-24); }
        .kpi-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-16); display: flex; flex-direction: column; gap: var(--sp-6); }
        .kpi-card__val { font-size: var(--fs-24); font-weight: var(--fw-bold); }
        .kpi-card__lbl { font-size: var(--fs-12); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .report-paper { background: var(--surface-1); border: 1px solid var(--border-1); border-radius: var(--r-lg); padding: var(--sp-24) var(--sp-32); box-shadow: var(--sh-md); line-height: 1.7; font-size: var(--fs-14); margin-bottom: var(--sp-24); }
        .report-paper h1 { font-size: var(--fs-22); margin-top: 0; padding-bottom: var(--sp-12); border-bottom: 2px solid var(--border-2); }
        .report-paper h2 { font-size: var(--fs-18); margin-top: var(--sp-24); margin-bottom: var(--sp-12); color: var(--c-primary-700); }
        .report-paper table { width: 100%; border-collapse: collapse; margin: var(--sp-16) 0; font-size: var(--fs-13); }
        .report-paper th, .report-paper td { padding: var(--sp-8) var(--sp-12); border: 1px solid var(--border-subtle); }
        .report-paper th { background: var(--surface-2); font-weight: var(--fw-semibold); }
        .report-paper blockquote { margin: var(--sp-12) 0; padding: var(--sp-8) var(--sp-16); border-left: 4px solid var(--c-primary-500); background: var(--surface-2); border-radius: 0 var(--r-md) var(--r-md) 0; }
        .tab-nav { display: flex; flex-wrap: wrap; gap: var(--sp-8); margin-bottom: var(--sp-16); border-bottom: 1px solid var(--border-2); }
        .tab-btn { padding: var(--sp-8) var(--sp-16); border: none; background: transparent; font-weight: var(--fw-medium); color: var(--text-2); cursor: pointer; border-bottom: 2px solid transparent; }
        .tab-btn.is-active { color: var(--c-primary-600); border-bottom-color: var(--c-primary-600); }
        .tab-content { display: none; }
        .tab-content.is-active { display: block; }
        @media print {
            .app-sidebar, .app-topbar, .page-head .btn-group, .tab-nav, .kpi-grid { display: none !important; }
            .report-paper { border: none; box-shadow: none; padding: 0; }
            body { background: white; color: black; }
        }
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
                    <div>
                        <h1>Rapport Stratégique Supply Chain IA</h1>
                        <span class="page-head__hint">
                            Moteur actif : <strong><?php echo $source === 'GEMINI' ? 'Gemini (' . htmlspecialchars(\App\Core\Config::string('GEMINI_MODEL', 'gemini-3.5-flash-lite')) . ')' : 'Moteur analytique local (mode déterministe)'; ?></strong> &bull; Généré le <?php echo htmlspecialchars((string) $generatedAt); ?>
                        </span>
                    </div>
                    <div class="btn-group">
                        <button class="btn btn--sm btn--primary" id="btn-regen" type="button">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg> Régénérer le rapport
                        </button>
                        <button class="btn btn--sm btn--secondary" type="button" id="btn-print-report">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Imprimer / PDF
                        </button>
                        <a class="btn btn--sm btn--secondary" href="/api/ai/briefing/export?format=md" download>Télécharger l'analyse (.md)</a>
                        <a class="btn btn--sm btn--secondary" href="/api/ai/briefing/export?format=pdf">Télécharger l'analyse (PDF)</a>
                    </div>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--state-warning, #d97706);">
                            <?php echo money((float) ($metrics['capital_immobilise'] ?? 0)); ?>
                        </span>
                        <span class="kpi-card__lbl">Capital immobilisé (Surstock)</span>
                        <button class="ai-explain" type="button" data-ai-explain="capital_immobilise" data-ai-label="Capital immobilisé en surstock">✦ Expliquer</button>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--state-danger, #dc2626);">
                            <?php echo (int) ($metrics['commandes_retard'] ?? 0); ?>
                            <span class="text-13" style="font-weight: normal; color: var(--text-3);">(<?php echo money((float) ($metrics['montant_commandes_retard'] ?? 0)); ?>)</span>
                        </span>
                        <span class="kpi-card__lbl">Commandes fournisseurs en retard</span>
                        <button class="ai-explain" type="button" data-ai-explain="commandes_retard" data-ai-label="Commandes fournisseurs en retard">✦ Expliquer</button>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--state-danger, #dc2626);">
                            <?php echo (int) ($metrics['ruptures_probables'] ?? 0); ?>
                        </span>
                        <span class="kpi-card__lbl">Ruptures probables (30 j)</span>
                        <button class="ai-explain" type="button" data-ai-explain="ruptures_probables" data-ai-label="Ruptures probables">✦ Expliquer</button>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--c-primary-600);">
                            <?php echo (int) ($metrics['score_sante_supply'] ?? 80); ?> / 100
                        </span>
                        <span class="kpi-card__lbl">Score de santé Supply Chain</span>
                        <button class="ai-explain" type="button" data-ai-explain="score_sante" data-ai-label="Score de santé Supply Chain">✦ Expliquer</button>
                    </div>
                </div>

                <div class="tab-nav">
                    <button class="tab-btn is-active" data-tab="tab-synthesis">Synthèse Rédactionnelle</button>
                    <button class="tab-btn" data-tab="tab-overstock">Stocks immobilisés (<?php echo count($stocksImmobilises); ?>)</button>
                    <button class="tab-btn" data-tab="tab-delays">Fournisseurs en retard (<?php echo count($fournisseursRetard); ?>)</button>
                    <button class="tab-btn" data-tab="tab-ruptures">Ruptures probables (<?php echo count($rupturesProbables); ?>)</button>
                </div>

                <div class="tab-content is-active" id="tab-synthesis">
                    <article class="report-paper" id="report-body">
                        <!-- Rendu HTML dynamique du Markdown côté client pour un rendu soigné -->
                        <div id="markdown-container">Chargement de la synthèse…</div>
                    </article>
                </div>

                <div class="tab-content" id="tab-overstock">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">SKU</th>
                                    <th scope="col">Désignation</th>
                                    <th scope="col">Stock dispo</th>
                                    <th scope="col">Couverture</th>
                                    <th scope="col">Jours sans mouvement</th>
                                    <th scope="col">Capital immobilisé (<?php echo e(currency_label()); ?>)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($stocksImmobilises === []): ?>
                                    <tr><td colspan="6" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">Aucun surstock détecté.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stocksImmobilises as $s): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($s['sku'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($s['name'] ?? '—')); ?></td>
                                            <td class="mono"><?php echo round((float) ($s['qty_disponible'] ?? $s['stock_disponible'] ?? 0)); ?></td>
                                            <td class="mono"><?php echo round((float) ($s['couverture_jours'] ?? 0)); ?> j</td>
                                            <td class="mono"><?php echo htmlspecialchars((string) ($s['jours_sans_mouvement'] ?? '0')); ?> j</td>
                                            <td class="mono font-semibold" style="color: var(--state-warning);"><?php echo money((float) ($s['valeur_immobilisee'] ?? 0)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-content" id="tab-delays">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">N° Commande</th>
                                    <th scope="col">Fournisseur</th>
                                    <th scope="col">Date prévue</th>
                                    <th scope="col">Dépassement</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Montant engagé</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($fournisseursRetard === []): ?>
                                    <tr><td colspan="6" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">Aucun retard fournisseur en cours.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($fournisseursRetard as $fr): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($fr['po_number'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($fr['supplier_name'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($fr['expected_date'] ?? '—')); ?></td>
                                            <td><span class="badge badge--danger">+<?php echo (int) ($fr['jours_retard'] ?? 0); ?> jours</span></td>
                                            <td><span class="badge"><?php echo htmlspecialchars((string) ($fr['status'] ?? '—')); ?></span></td>
                                            <td class="mono font-semibold"><?php echo money((float) ($fr['total_amount'] ?? 0)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-content" id="tab-ruptures">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">SKU</th>
                                    <th scope="col">Produit</th>
                                    <th scope="col">Stock actuel</th>
                                    <th scope="col">Consommation journalière</th>
                                    <th scope="col">Couverture</th>
                                    <th scope="col">Probabilité de rupture</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($rupturesProbables === []): ?>
                                    <tr><td colspan="6" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">Aucune rupture imminente projetée.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rupturesProbables as $rp): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($rp['sku'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($rp['name'] ?? $rp['nom'] ?? '—')); ?></td>
                                            <td class="mono"><?php echo round((float) ($rp['stock_disponible'] ?? $rp['stock_actuel'] ?? 0)); ?></td>
                                            <td class="mono"><?php echo number_format((float) ($rp['demande_journaliere'] ?? $rp['consommation_jour'] ?? 0), 2, ',', ' '); ?> u/j</td>
                                            <td class="mono"><?php echo round((float) ($rp['couverture_jours'] ?? 0)); ?> j</td>
                                            <td>
                                                <span class="status-pill status-pill--danger">
                                                    <span class="dot"></span><?php echo round((float) ($rp['probabilite'] ?? $rp['probabilite_rupture'] ?? 0)); ?> %
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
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
    import { initAiInsights } from '/assets/js/ui/ai-insights.js';
    initTheme();
    initAiInsights();

    document.getElementById('btn-print-report')?.addEventListener('click', () => window.print());

    // Onglets
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => b.classList.remove('is-active'));
            tabContents.forEach(c => c.classList.remove('is-active'));
            btn.classList.add('is-active');
            const target = document.getElementById(btn.dataset.tab);
            if (target) target.classList.add('is-active');
        });
    });

    // Parseur markdown basique et élégant
    function renderMarkdown(md) {
        if (!md) return '<p>Aucun contenu.</p>';
        let html = md
            .replace(/^# (.*$)/gim, '<h1>$1</h1>')
            .replace(/^## (.*$)/gim, '<h2>$1</h2>')
            .replace(/^### (.*$)/gim, '<h3>$1</h3>')
            .replace(/^\> (.*$)/gim, '<blockquote>$1</blockquote>')
            .replace(/\*\*(.*?)\*\*/gim, '<strong>$1</strong>')
            .replace(/\*(.*?)\*/gim, '<em>$1</em>')
            .replace(/`([^`]+)`/gim, '<code class="mono">$1</code>')
            .replace(/\n\n/gim, '</p><p>');

        // Tables Markdown
        html = html.replace(/\|(.+)\|/gim, (match) => {
            const cells = match.split('|').filter(c => c.trim() !== '');
            if (cells.some(c => c.includes('---'))) return '';
            return '<tr>' + cells.map(c => `<td>${c.trim()}</td>`).join('') + '</tr>';
        });
        html = html.replace(/(<tr>.*?<\/tr>)+/gims, '<div class="table-wrap"><table>$1</table></div>');

        return '<p>' + html + '</p>';
    }

    const rawMarkdown = <?php echo json_encode($markdownContent, JSON_UNESCAPED_UNICODE); ?>;
    const container = document.getElementById('markdown-container');
    if (container) {
        container.innerHTML = renderMarkdown(rawMarkdown);
    }

    // Régénération AJAX
    const regenBtn = document.getElementById('btn-regen');
    if (regenBtn) {
        regenBtn.addEventListener('click', async () => {
            regenBtn.disabled = true;
            regenBtn.textContent = 'Génération en cours…';
            try {
                const res = await fetch('/api/ai/report', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (res.ok) {
                    window.location.reload();
                } else {
                    window.alert('La génération a échoué.');
                }
            } catch (e) {
                window.alert('Erreur réseau lors de la génération.');
            } finally {
                regenBtn.disabled = false;
                regenBtn.textContent = 'Régénérer le rapport';
            }
        });
    }
</script>
</body>
</html>

