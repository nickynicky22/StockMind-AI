<?php
/**
 * Dashboard â€” vue mÃ©tier de synthÃ¨se opÃ©rationnelle.
 * Style : Deep Midnight Utilitarianism & Telemetry Precision
 *
 * 4 blocs ordonnÃ©s selon la consigne INTERFACE.md :
 *   1. OÃ¹ en sommes-nous ? â€” bandeau de KPIs opÃ©rationnels
 *   2. Qu'est-ce qui a changÃ© ? â€” tendances et tÃ©lÃ©mÃ©trie de valeur
 *   3. Quels sont les risques ? â€” alertes de rupture prioritaires
 *   4. Que faire ? â€” recommandations et arbitrages IA
 *
 * Consomme l'API : GET /api/dashboard
 */

/** @var array<string,mixed> $data */
$data = $data  [];

$kpis       = $data['kpis']        [];
$tendances  = $data['tendances']   [];
$alertes    = $data['alertes']     [];
$risques    = $data['risques']     [];
$entrepots  = $data['entrepots']   [];
$ia         = $data['ia']          [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tableau de bord OpÃ©rationnel â€” StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>ðŸ“¦</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        /* Styles spÃ©cifiques au tableau de bord â€” Deep Midnight Tuning */
        .dash-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: var(--sp-16);
            flex-wrap: wrap;
            margin-bottom: var(--sp-24);
        }
        .dash-header__info {
            display: flex;
            flex-direction: column;
            gap: var(--sp-4);
        }
        .dash-header__title {
            font-family: var(--font-headline);
            font-size: var(--fs-24);
            font-weight: var(--fw-bold);
            color: var(--text-1);
            letter-spacing: -0.015em;
            line-height: var(--lh-tight);
        }
        .dash-header__desc {
            color: var(--text-3);
            font-size: var(--fs-13);
            margin: 0;
        }
        .dash-header__actions {
            display: flex;
            align-items: center;
            gap: var(--sp-8);
            flex-wrap: wrap;
        }

        /* Liste des alertes opÃ©rationnelles */
        .alerts-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: var(--sp-8);
        }
        .alert-item {
            display: flex;
            align-items: center;
            gap: var(--sp-12);
            padding: var(--sp-12) var(--sp-16);
            border: 1px solid var(--border-1);
            border-left: 3px solid var(--state-warning);
            border-radius: var(--r-md);
            background-color: var(--surface-1);
            transition: border-color var(--dur-1) var(--ease-precision),
                        transform var(--dur-1) var(--ease-precision),
                        background-color var(--dur-1) var(--ease-precision);
        }
        .alert-item:hover {
            border-color: var(--border-2);
            background-color: var(--surface-hover);
            transform: translateX(2px);
        }
        .alert-item--critical {
            border-left-color: var(--alert-coral);
        }
        .alert-item__icon {
            width: 20px;
            height: 20px;
            flex: none;
        }
        .alert-item__body {
            flex: 1;
            min-width: 0;
        }
        .alert-item__title {
            font-size: var(--fs-13);
            font-weight: var(--fw-semibold);
            color: var(--text-1);
        }
        .alert-item__message {
            font-size: var(--fs-12);
            color: var(--text-2);
            margin-top: 2px;
            line-height: var(--lh-snug);
        }
        .alert-item__meta {
            display: flex;
            align-items: center;
            gap: var(--sp-8);
            font-size: var(--fs-11);
            color: var(--text-3);
            margin-top: 4px;
        }

        /* Cartes de recommandation IA */
        .rec-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr));
            gap: var(--sp-12);
            list-style: none;
            margin: 0;
            padding: 0;
        }
        .rec-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: var(--sp-12);
            padding: var(--sp-16);
            border: 1px solid rgba(72, 224, 232, 0.25);
            border-radius: var(--r-xl);
            background-color: var(--surface-1);
            box-shadow: 0 0 10px rgba(72, 224, 232, 0.05);
            transition: border-color var(--dur-1) var(--ease-precision),
                        box-shadow var(--dur-1) var(--ease-precision),
                        transform var(--dur-1) var(--ease-precision);
        }
        .rec-card:hover {
            border-color: var(--signal-cyan);
            box-shadow: var(--glow-cyan);
            transform: translateY(-1px);
        }
        .rec-card__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--sp-8);
        }
        .rec-card__body {
            font-size: var(--fs-13);
            color: var(--text-1);
            line-height: var(--lh-snug);
            font-weight: var(--fw-medium);
        }
        .rec-card__foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--sp-8);
            padding-top: var(--sp-8);
            border-top: 1px solid var(--border-subtle);
        }

        /* Zone graphique de tendance */
        .trend-panel {
            border: 1px solid var(--border-1);
            border-radius: var(--r-xl);
            background-color: var(--surface-1);
            box-shadow: var(--sh-sm);
            overflow: hidden;
            margin-bottom: var(--sp-24);
        }
        .trend-panel__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--sp-12) var(--sp-16);
            border-bottom: 1px solid var(--border-subtle);
            background-color: var(--surface-2);
        }
        .trend-panel__title {
            font-family: var(--font-headline);
            font-size: var(--fs-14);
            font-weight: var(--fw-semibold);
            color: var(--text-1);
        }
        .trend-panel__chart {
            height: 180px;
            padding: var(--sp-16);
            display: flex;
            align-items: flex-end;
            gap: var(--sp-8);
        }
        .trend-panel__stats {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--sp-12) var(--sp-16);
            border-top: 1px solid var(--border-subtle);
            background-color: var(--surface-2);
        }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php
    $badgeAlertes = (int) ($alertes['ouvertes']  0);
    include __DIR__ . '/../partials/sidebar.php';
    ?>
    <div class="app-main">
        <?php
        $scope = 'Tableau de bord OpÃ©rationnel';
        include __DIR__ . '/../partials/topbar.php';
        ?>
        <main class="app-content page-enter" id="main">
            <div class="app-content__inner">
                <!-- En-tÃªte contextuel opÃ©rationnel avec tÃ©lÃ©mÃ©trie directe -->
                <div class="dash-header">
                    <div class="dash-header__info">
                        <div class="telemetry-pill">
                            <span class="telemetry-pill__dot telemetry-ping"></span>
                            <span class="uppercase">TÃ©lÃ©mÃ©trie Flux Direct â€¢ FrÃ©quence 1s</span>
                        </div>
                        <h1 class="dash-header__title">Tableau de bord OpÃ©rationnel des Stocks</h1>
                        <p class="dash-header__desc">Supervision en temps rÃ©el des flux, volumÃ©tries par hub et indicateurs de rotation d'entrepÃ´t.</p>
                    </div>
                    <div class="dash-header__actions">
                        <button class="btn btn--secondary" type="button" aria-label="Filtre par date">
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                            </svg>
                            <span>30 Derniers Jours</span>
                        </button>
                        <a class="btn btn--secondary" href="/api/export/stock?format=csv" download>
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                            </svg>
                            <span>Export WMS / ERP</span>
                        </a>
                        <a class="btn btn--primary" href="/ai/recommendations">
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                            </svg>
                            <span>Recommandation RÃ©appro IA</span>
                        </a>
                    </div>
                </div>

                <?php if (empty($kpis)): ?>
                    <div class="loading-block">
                        <span class="spinner spinner--lg"></span>
                        <span><?php echo htmlspecialchars($data['message']  'Chargement des flux tÃ©lÃ©mÃ©triquesâ€¦'); ?></span>
                    </div>
                <?php else: ?>
                    <!-- 1. Matrice des indicateurs clÃ©s (Rythme 4 colonnes) -->
                    <section class="grid grid--kpi" aria-label="Indicateurs clÃ©s opÃ©rationnels">
                        <!-- KPI 1 : Valeur totale -->
                        <div class="kpi-card">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">Valeur Totale Physique</span>
                                    <div class="kpi-card__value">
                                        <b><?php echo htmlspecialchars(money($kpis['stock_value']  0)); ?></b>
                                    </div>
                                </div>
                                <div class="kpi-card__icon" style="color: var(--signal-cyan);">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="2" y="4" width="20" height="16" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>
                                    </svg>
                                </div>
                            </div>
                            <div class="kpi-card__footer">
                                <div class="kpi-card__delta kpi-card__delta--up">
                                    <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                                    <span>+<?php echo number_format($kpis['stock_value_evol']  0, 1, ',', ' '); ?> %</span>
                                    <span class="text-3 fw-regular">vs N-1</span>
                                </div>
                                <span class="text-11 text-3"><?php echo (int)($kpis['total_refs']  0); ?> rÃ©f. actives</span>
                            </div>
                        </div>

                        <!-- KPI 2 : RÃ©fÃ©rences sous seuil -->
                        <div class="kpi-card">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">RÃ©fÃ©rences sous seuil</span>
                                    <div class="kpi-card__value">
                                        <b><?php echo (int)($kpis['refs_sous_seuil']  0); ?></b>
                                        <span>rÃ©fs</span>
                                    </div>
                                </div>
                                <div class="kpi-card__icon" style="color: var(--state-warning);">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                                    </svg>
                                </div>
                            </div>
                            <div class="kpi-card__footer">
                                <div class="kpi-card__delta kpi-card__delta--flat">
                                    <span class="badge badge--warning badge--sm">Seuil d'alerte</span>
                                </div>
                                <span class="text-11 text-3">sur <?php echo (int)($kpis['total_refs']  0); ?> rÃ©fs</span>
                            </div>
                        </div>

                        <!-- KPI 3 : Risques de rupture -->
                        <div class="kpi-card">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label" style="color: var(--alert-coral);">Risques de Rupture Critiques</span>
                                    <div class="kpi-card__value">
                                        <b style="color: var(--alert-coral);"><?php echo (int)($kpis['risques_rupture']  0); ?></b>
                                        <span>alertes</span>
                                    </div>
                                </div>
                                <div class="kpi-card__icon" style="color: var(--alert-coral); border-color: rgba(255,133,94,0.3); box-shadow: var(--glow-coral);">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                                    </svg>
                                </div>
                            </div>
                            <div class="kpi-card__footer">
                                <div class="kpi-card__delta kpi-card__delta--down">
                                    <span class="badge badge--coral badge--sm"><?php echo (int)($kpis['alerts_ouvertes']  0); ?> prioritaires</span>
                                </div>
                                <span class="text-11 text-3">Action immÃ©diate</span>
                            </div>
                        </div>

                        <!-- KPI 4 : Taux de service -->
                        <div class="kpi-card">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">Taux de Service Rayon</span>
                                    <div class="kpi-card__value">
                                        <b><?php echo percent($kpis['service_level']  0); ?></b>
                                    </div>
                                </div>
                                <div class="kpi-card__icon" style="color: var(--state-success);">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                                    </svg>
                                </div>
                            </div>
                            <div class="kpi-card__footer">
                                <div class="kpi-card__delta kpi-card__delta--up">
                                    <span class="badge badge--success badge--sm">Cible SLA â‰¥ 99.0%</span>
                                </div>
                                <span class="text-11 text-3">PÃ©riode courante</span>
                            </div>
                        </div>
                    </section>

                    <!-- 2. Qu'est-ce qui a changÃ© ? â€” Courbe d'Ã©volution & tÃ©lÃ©mÃ©trie -->
                    <section class="section" aria-label="Ã‰volution de la valeur du stock">
                        <div class="trend-panel">
                            <div class="trend-panel__head">
                                <div class="cluster">
                                    <span class="trend-panel__title">Ã‰volution de la Valeur du Stock</span>
                                    <span class="badge badge--neutral badge--sm"><?php echo (int)($tendances['intervalle']  7); ?> jours</span>
                                </div>
                                <div class="cluster">
                                    <span class="telemetry-pill">
                                        <span class="telemetry-pill__dot telemetry-pill__dot--success"></span>
                                        <span class="tnum font-medium">Rotation nominale</span>
                                    </span>
                                </div>
                            </div>
                            <div class="trend-panel__chart" id="trend-chart"></div>
                            <div class="trend-panel__stats">
                                <div>
                                    <span class="text-11 text-3 uppercase block">Valeur observÃ©e</span>
                                    <span class="stat-number tnum text-1"><?php echo number_format($tendances['valeur_j1']  0, 0, ',', ' '); ?> <?php echo htmlspecialchars($tendances['devise']  'EUR'); ?></span>
                                </div>
                                <div class="text-right">
                                    <span class="text-11 text-3 uppercase block">Variation calculÃ©e</span>
                                    <span class="stat-number tnum text-success"><?php echo percent($tendances['variation']  0); ?></span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Grille partagÃ©e : 3. Risques prioritaires | 4. Recommandations IA -->
                    <div class="grid grid--halves">
                        <!-- 3. Quels sont les risques ? -->
                        <section class="section" aria-label="Alertes prioritaires">
                            <div class="section__header">
                                <h2 class="section__title">
                                    <svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                                    </svg>
                                    <span>Alertes de Rupture & Seuils</span>
                                </h2>
                                <a class="btn btn--sm btn--secondary" href="/alerts">Toutes les alertes (<?php echo (int)($badgeAlertes); ?>)</a>
                            </div>

                            <?php if (empty($alertes['donnees'])): ?>
                                <div class="empty-state">
                                    <p class="text-3">Aucune alerte active dans les 30 prochains jours. Situation nominale.</p>
                                </div>
                            <?php else: ?>
                                <ul class="alerts-list">
                                    <?php foreach (array_slice($alertes['donnees'], 0, 4) as $alert): ?>
                                        <li class="alert-item <?php echo ($alert['severity']  '') === 'CRITICAL' ? 'alert-item--critical' : ''; ?>">
                                            <svg class="alert-item__icon icon <?php echo ($alert['severity']  '') === 'CRITICAL' ? 'icon--danger' : 'icon--warning'; ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                                            </svg>
                                            <div class="alert-item__body">
                                                <div class="alert-item__title"><?php echo htmlspecialchars($alert['title']  'Alerte opÃ©rationnelle'); ?></div>
                                                <div class="alert-item__message"><?php echo htmlspecialchars($alert['message']  ''); ?></div>
                                                <div class="alert-item__meta">
                                                    <?php if (!empty($alert['entity_reference'])): ?>
                                                        <span class="mono text-1"><?php echo htmlspecialchars($alert['entity_reference']); ?></span>
                                                    <?php endif; ?>
                                                    <span class="badge <?php echo ($alert['severity']  '') === 'CRITICAL' ? 'badge--coral' : 'badge--warning'; ?> badge--sm">
                                                        <?php echo htmlspecialchars($alert['severity']  'INFO'); ?>
                                                    </span>
                                                    <span>il y a <?php echo htmlspecialchars($alert['anciennete']  '1h'); ?></span>
                                                </div>
                                            </div>
                                            <a class="btn btn--sm btn--ghost" href="/alerts/<?php echo (int)($alert['id']  0); ?>">Traiter</a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </section>

                        <!-- 4. Que faire ? â€” Recommandations IA -->
                        <section class="section" aria-label="Recommandations IA">
                            <div class="section__header">
                                <h2 class="section__title">
                                    <svg class="icon icon--ai" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                                    </svg>
                                    <span>Recommandations PrÃ©dictives IA</span>
                                </h2>
                                <a class="btn btn--sm btn--ai" href="/ai/recommendations">Voir tout le plan</a>
                            </div>

                            <?php if (empty($ia['recommandations'])): ?>
                                <div class="card" style="border: 1px dashed rgba(72, 224, 232, 0.35); padding: var(--sp-20); text-align: center;">
                                    <div class="ai-copilot-node ai-copilot-node--processing" style="margin: 0 auto var(--sp-12);">
                                        <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                                        </svg>
                                    </div>
                                    <span class="font-headline font-semibold block text-1 text-14">Calculs prÃ©dictifs optimisÃ©s</span>
                                    <p class="text-3 text-12" style="margin-top: 4px;">Tous les seuils de rÃ©approvisionnement sont sous contrÃ´le opÃ©rationnel.</p>
                                </div>
                            <?php else: ?>
                                <ul class="rec-grid">
                                    <?php foreach (array_slice($ia['recommandations'], 0, 3) as $rec): ?>
                                        <li class="rec-card">
                                            <div class="rec-card__head">
                                                <span class="badge badge--ai badge--sm"><?php echo htmlspecialchars($rec['type']  'RÃ‰APPRO'); ?></span>
                                                <span class="text-11 text-3 mono">Score 98%</span>
                                            </div>
                                            <div class="rec-card__body">
                                                <?php echo htmlspecialchars($rec['titre']  'Optimisation de commande fournisseur recommandÃ©e'); ?>
                                            </div>
                                            <div class="rec-card__foot">
                                                <span class="text-11 text-3 mono"><?php echo htmlspecialchars($rec['impact']  'Ã‰vite rupture J+5'); ?></span>
                                                <a class="btn btn--sm btn--ai" href="/ai/decisions/<?php echo htmlspecialchars($rec['id']  '0'); ?>">
                                                    <span>Arbitrer</span>
                                                    <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                                                </a>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script>window.__SM_TREND__ = <?php echo json_encode($data['trend']  [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="/assets/js/vendor/chart.umd.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    import { renderDashboard } from '/assets/js/ui/charts.js';

    initTheme();

    const pane = document.getElementById('trend-chart');
    const trend = window.__SM_TREND__ || {};
    if (pane && Array.isArray(trend.labels) && trend.labels.length > 0) {
        renderDashboard(pane, trend.labels.map((jour, i) => ({
            jour,
            valeur: Number((trend.values || [])[i]  0),
        })));
    }
</script>
</body>
</html>

