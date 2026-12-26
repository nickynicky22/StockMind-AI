<?php
/**
 * Tableau de bord — synthèse opérationnelle.
 *
 * 4 blocs : où en sommes-nous (KPI), évolution, risques (alertes),
 * et que faire (recommandations IA + actions rapides).
 *
 * @var array<string,mixed> $data
 */
$data = $data ?? [];
$kpis       = $data['kpis'] ?? [];
$tendances  = $data['tendances'] ?? [];
$alertes    = $data['alertes'] ?? [];
$ia         = $data['ia'] ?? [];
$periode    = (int) ($data['periode'] ?? 7);

$user       = \App\Core\Auth::user() ?? [];
$prenom     = trim((string) ($user['first_name'] ?? '')) ?: (string) ($user['username'] ?? '');
$can        = static fn (string $perm): bool => \App\Core\Rbac::can($perm);

$variation  = (float) ($kpis['stock_value_evol'] ?? 0.0);
$nbAlertes  = (int) ($alertes['ouvertes'] ?? $kpis['alerts_ouvertes'] ?? 0);
$nbRuptures = (int) ($kpis['risques_rupture'] ?? 0);
$nbSeuil    = (int) ($kpis['refs_sous_seuil'] ?? 0);
$totalRefs  = (int) ($kpis['total_refs'] ?? 0);
$service    = (float) ($kpis['service_level'] ?? 0.0);

$periodes = [7 => '7 jours', 14 => '14 jours', 30 => '30 jours', 90 => '90 jours'];
$dateJour = date('d/m/Y');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tableau de bord — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/ai-insights.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php
    $badgeAlertes = $nbAlertes;
    include __DIR__ . '/../partials/sidebar.php';
    ?>
    <div class="app-main">
        <?php
        $scope = 'Tableau de bord';
        include __DIR__ . '/../partials/topbar.php';
        ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <?php $illu = 'bandeau-graphique'; $illuClass = 'page-head__art page-head__art--bandeau'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Synthèse du <?php echo e($dateJour); ?></span>
                        <h1 class="page-head__title">Bonjour<?php echo $prenom !== '' ? ', ' . e($prenom) : ''; ?></h1>
                        <p class="page-head__desc">L’essentiel de votre stock en un coup d’œil : valeur, ruptures, alertes et actions à mener.</p>
                    </div>
                    <div class="page-head__actions">
                        <div class="segmented" role="group" aria-label="Période d’analyse">
                            <?php foreach ($periodes as $j => $libelle): ?>
                                <a class="segmented__item<?php echo $periode === $j ? ' is-active' : ''; ?>"
                                   href="/dashboard?days=<?php echo (int) $j; ?>"
                                   <?php echo $periode === $j ? 'aria-current="true"' : ''; ?>><?php echo e($libelle); ?></a>
                            <?php endforeach; ?>
                        </div>
                        <a class="btn btn--secondary btn--sm" href="/api/export/stock?format=csv" download>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            Exporter
                        </a>
                        <button class="btn btn--sm btn--ai" type="button" data-ai-briefing>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8z"/></svg>
                            Briefing IA du jour
                        </button>
                        <?php if ($can('sales.create')): ?>
                            <a class="btn btn--primary btn--sm" href="/sales?new=1">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Nouvelle vente
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (empty($kpis)): ?>
                    <div class="empty loading-brand">
                        <svg class="loading-brand__art" viewBox="0 0 64 64" width="56" height="56" aria-hidden="true">
                            <circle cx="32" cy="32" r="27" fill="none" stroke="#C7D2FE" stroke-width="3" stroke-linecap="round" stroke-dasharray="7 9"/>
                            <g transform="translate(16 15) scale(0.5)">
                                <polygon points="32,7 54,19 32,31 10,19" fill="#818CF8"/>
                                <polygon points="10,19 32,31 32,57 10,45" fill="#4F46E5"/>
                                <polygon points="32,31 54,19 54,45 32,57" fill="#3730A3"/>
                                <path d="M10 19 32 31 54 19M32 31v26" fill="none" stroke="#FFFFFF" stroke-opacity="0.8" stroke-width="2" stroke-linejoin="round"/>
                                <polygon points="32,11 34.5,16.5 40,19 34.5,21.5 32,27 29.5,21.5 24,19 29.5,16.5" fill="#0EA5E9"/>
                            </g>
                        </svg>
                        <span>Chargement des indicateurs…</span>
                    </div>
                <?php else: ?>

                <div class="grid grid--kpi mb-24" aria-label="Indicateurs clés">
                    <article class="kpi-card kpi-card--indigo">
                        <div class="kpi-card__header">
                            <div>
                                <span class="kpi-card__label">Valeur du stock</span>
                                <div class="kpi-card__value"><b title="<?php echo e(money((float) ($kpis['stock_value'] ?? 0))); ?>"><?php echo e(money_compact((float) ($kpis['stock_value'] ?? 0), null, false)); ?></b><span><?php echo e(currency_label()); ?></span></div>
                            </div>
                            <div class="kpi-card__icon" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/></svg>
                            </div>
                        </div>
                        <div class="kpi-card__footer">
                            <span class="kpi-card__delta <?php echo $variation >= 0 ? 'text-success' : 'text-danger'; ?>" style="color: <?php echo $variation >= 0 ? 'var(--state-success)' : 'var(--state-danger)'; ?>;">
                                <?php echo $variation >= 0 ? '+' : ''; ?><?php echo number_format($variation, 1, ',', ' '); ?> % sur <?php echo (int) $periode; ?> j
                            </span>
                            <span class="text-3"><?php echo $totalRefs; ?> réf. actives</span>
                            <button class="ai-explain" type="button" data-ai-explain="stock_value" data-ai-label="Valeur du stock">✦ Expliquer</button>
                        </div>
                    </article>

                    <article class="kpi-card kpi-card--rose">
                        <div class="kpi-card__header">
                            <div>
                                <span class="kpi-card__label">Ruptures de stock</span>
                                <div class="kpi-card__value"><b><?php echo $nbRuptures; ?></b><span>références</span></div>
                            </div>
                            <div class="kpi-card__icon" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                            </div>
                        </div>
                        <div class="kpi-card__footer">
                            <a class="text-link" style="color: var(--text-link); font-weight: 600;" href="/stock">Voir le stock</a>
                            <span class="text-3"><?php echo (int) ($data['alertes_critiques'] ?? 0); ?> alerte(s) critique(s)</span>
                            <button class="ai-explain" type="button" data-ai-explain="ruptures" data-ai-label="Ruptures de stock">✦ Expliquer</button>
                        </div>
                    </article>

                    <article class="kpi-card kpi-card--amber">
                        <div class="kpi-card__header">
                            <div>
                                <span class="kpi-card__label">Sous le seuil minimum</span>
                                <div class="kpi-card__value"><b><?php echo $nbSeuil; ?></b><span>références</span></div>
                            </div>
                            <div class="kpi-card__icon" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg>
                            </div>
                        </div>
                        <div class="kpi-card__footer">
                            <a href="/products" style="color: var(--text-link); font-weight: 600;">À réapprovisionner</a>
                            <a href="/purchases" style="color: var(--text-link); font-weight: 600;">Créer un achat</a>
                            <button class="ai-explain" type="button" data-ai-explain="sous_seuil" data-ai-label="Sous le seuil minimum">✦ Expliquer</button>
                        </div>
                    </article>

                    <article class="kpi-card kpi-card--emerald">
                        <div class="kpi-card__header">
                            <div>
                                <span class="kpi-card__label">Taux de service</span>
                                <div class="kpi-card__value"><b><?php echo e(percent($service)); ?></b></div>
                            </div>
                            <div class="kpi-card__icon" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            </div>
                        </div>
                        <div class="kpi-card__footer">
                            <span class="text-3">Commandes servies</span>
                            <a href="/analytics" style="color: var(--text-link); font-weight: 600;">Analyser</a>
                            <button class="ai-explain" type="button" data-ai-explain="taux_service" data-ai-label="Taux de service">✦ Expliquer</button>
                        </div>
                    </article>
                </div>

                <?php if (!empty($data['suggestions'])): ?>
                    <section class="panel mb-24" aria-labelledby="ai-suggest-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="ai-suggest-title">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8z"/></svg>
                                Suggestions de l'IA
                            </h2>
                            <button class="btn btn--sm btn--ai" type="button" data-ai-briefing>Briefing complet</button>
                        </div>
                        <div class="panel__body">
                            <div class="ai-suggestions">
                                <?php foreach ($data['suggestions'] as $suggestion): ?>
                                    <div class="ai-suggestion ai-suggestion--<?php echo e((string) ($suggestion['niveau'] ?? 'INFO')); ?>">
                                        <div class="ai-suggestion__main">
                                            <p class="ai-suggestion__title"><?php echo e((string) ($suggestion['titre'] ?? '')); ?></p>
                                            <p class="ai-suggestion__detail"><?php echo e((string) ($suggestion['detail'] ?? '')); ?></p>
                                        </div>
                                        <div class="text-right">
                                            <span class="ai-suggestion__level"><?php echo e((string) ($suggestion['niveau'] ?? 'INFO')); ?></span><br>
                                            <a class="text-link" style="color: var(--text-link); font-weight: 600; font-size: 12.5px;" href="<?php echo e((string) ($suggestion['lien'] ?? '#')); ?>"><?php echo e((string) ($suggestion['libelle_lien'] ?? 'Ouvrir')); ?></a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="grid dashboard-split" style="gap: 16px; align-items: start; margin-bottom: 24px;">
                    <section class="panel" aria-labelledby="trend-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="trend-title">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="M7 16l4-4 4 4 5-6"/></svg>
                                Évolution de la valeur du stock
                            </h2>
                            <div class="flex items-center gap-8">
                                <span class="badge badge--neutral"><?php echo (int) $periode; ?> derniers jours</span>
                                <button class="ai-explain" type="button" data-ai-explain="stock_value" data-ai-label="Évolution de la valeur du stock">✦ Expliquer</button>
                            </div>
                        </div>
                        <div class="chart-panel__canvas" id="trend-chart"></div>
                        <div class="panel__footer flex items-center justify-between" style="flex-wrap: wrap; gap: 12px;">
                            <div>
                                <span class="text-3" style="display: block; font-size: 11.5px;">Valeur actuelle</span>
                                <strong style="font-size: 15px;"><?php echo e(money((float) ($tendances['valeur_j1'] ?? ($kpis['stock_value'] ?? 0)))); ?></strong>
                            </div>
                            <div class="text-right">
                                <span class="text-3" style="display: block; font-size: 11.5px;">Variation sur la période</span>
                                <strong style="font-size: 15px; color: <?php echo $variation >= 0 ? 'var(--state-success)' : 'var(--state-danger)'; ?>;"><?php echo $variation >= 0 ? '+' : ''; ?><?php echo percent($variation); ?></strong>
                            </div>
                        </div>
                    </section>

                    <section class="panel" aria-labelledby="quick-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="quick-title">Actions rapides</h2>
                        </div>
                        <div class="panel__body" style="display: flex; flex-direction: column; gap: 8px;">
                            <?php if ($can('stock.adjust')): ?>
                                <a class="quick-action" href="/stock?adjust=1">
                                    <span class="quick-action__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></span>
                                    <span><b>Ajuster le stock</b><small>Entrée ou sortie manuelle motivée</small></span>
                                </a>
                            <?php endif; ?>
                            <?php if ($can('sales.create')): ?>
                                <a class="quick-action" href="/sales?new=1">
                                    <span class="quick-action__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V5h16v14H4z"/><path d="M8 12h8"/></svg></span>
                                    <span><b>Nouvelle commande client</b><small>Réserve le stock disponible</small></span>
                                </a>
                            <?php endif; ?>
                            <?php if ($can('purchases.create')): ?>
                                <a class="quick-action" href="/purchases?new=1">
                                    <span class="quick-action__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h12v4H6z"/><path d="M4 6h16v12H4z"/><path d="M12 18v-6"/></svg></span>
                                    <span><b>Nouvelle commande fournisseur</b><small>Prépare un réapprovisionnement</small></span>
                                </a>
                            <?php endif; ?>
                            <?php if ($can('inventory.create')): ?>
                                <a class="quick-action" href="/inventories?new=1">
                                    <span class="quick-action__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span>
                                    <span><b>Ouvrir un inventaire</b><small>Comptage physique et écarts</small></span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

                <div class="grid grid--halves" style="align-items: start;">
                    <section class="panel" aria-labelledby="alerts-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="alerts-title">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                                Alertes prioritaires
                            </h2>
                            <a class="btn btn--sm btn--secondary" href="/alerts">Toutes les alertes<?php echo $nbAlertes > 0 ? ' (' . $nbAlertes . ')' : ''; ?></a>
                        </div>
                        <?php if (empty($alertes['donnees'])): ?>
                            <div class="panel__body">
                                <div class="empty">
                                    <?php $illu = 'confirmation-simple'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                    <span class="empty__title">Aucune alerte active</span>
                                    <span class="empty__text">Tous les seuils de stock sont sous contrôle.</span>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="panel__body" style="padding-top: 8px; padding-bottom: 8px;">
                                <ul class="alert-feed">
                                    <?php foreach (array_slice($alertes['donnees'], 0, 5) as $alert): ?>
                                        <?php $crit = ($alert['severity'] ?? '') === 'CRITICAL'; ?>
                                        <li class="alert-feed__item">
                                            <span class="alert-feed__dot <?php echo $crit ? 'alert-feed__dot--critical' : ''; ?>" aria-hidden="true"></span>
                                            <div class="alert-feed__body">
                                                <a class="alert-feed__title" href="/alerts/<?php echo (int) ($alert['id'] ?? 0); ?>"><?php echo e((string) ($alert['title'] ?? 'Alerte')); ?></a>
                                                <span class="alert-feed__meta">
                                                    <?php if (!empty($alert['entity_reference'])): ?>
                                                        <span class="mono"><?php echo e((string) $alert['entity_reference']); ?></span>
                                                    <?php endif; ?>
                                                    <span>il y a <?php echo e((string) ($alert['anciennete'] ?? '—')); ?></span>
                                                </span>
                                            </div>
                                            <a class="btn btn--sm btn--ghost" href="/alerts/<?php echo (int) ($alert['id'] ?? 0); ?>">Traiter</a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="panel" aria-labelledby="recs-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="recs-title">
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8z"/></svg>
                                Recommandations IA
                            </h2>
                            <a class="btn btn--sm btn--ai" href="/ai/recommendations">Voir tout</a>
                        </div>
                        <?php if (empty($ia['recommandations'])): ?>
                            <div class="panel__body">
                                <div class="empty">
                                    <?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                    <span class="empty__title">Aucune recommandation en attente</span>
                                    <span class="empty__text">Le moteur n’a pas de nouvelle action à proposer.</span>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="panel__body" style="padding-top: 10px;">
                                <ul class="rec-list">
                                    <?php foreach (array_slice($ia['recommandations'], 0, 3) as $rec): ?>
                                        <li class="rec-item">
                                            <div class="rec-item__head">
                                                <span class="badge badge--ai"><?php echo e((string) ($rec['type'] ?? 'IA')); ?></span>
                                                <?php if (!empty($rec['confidence'])): ?>
                                                    <span class="text-3" style="font-size: 11.5px;">Confiance <?php echo (int) $rec['confidence']; ?> %</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="rec-item__title"><?php echo e((string) ($rec['titre'] ?? '')); ?></div>
                                            <div class="rec-item__foot">
                                                <span class="text-3" style="font-size: 12px;"><?php echo e((string) ($rec['impact'] ?? '')); ?></span>
                                                <a class="btn btn--sm btn--secondary" href="/ai/recommendations">Décider</a>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<script>window.__SM_TREND__ = <?php echo json_encode($data['trend'] ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="/assets/js/vendor/chart.umd.js"></script>
<script type="module">
    import { renderDashboard } from '/assets/js/ui/charts.js';
    import { initAiInsights } from '/assets/js/ui/ai-insights.js';

    initAiInsights();

    const pane = document.getElementById('trend-chart');
    const trend = window.__SM_TREND__ || {};
    if (pane && Array.isArray(trend.labels) && trend.labels.length > 0) {
        renderDashboard(pane, trend.labels.map((jour, i) => ({
            jour,
            valeur: Number((trend.values || [])[i] ?? 0),
        })));
    }
</script>
</body>
</html>
