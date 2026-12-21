<?php
/**
 * Alertes — liste des alertes ouvertes et détail avec actions réelles.
 *
 *   $data['stats']   statistiques (ouvertes, critiques, resolues_30j)
 *   $data['alerts']  alertes ouvertes
 *   $data['alert']   alerte détaillée (route /alerts/{id}, sinon null)
 *   $data['message'] message éventuel
 */
$data   = $data ?? [];
$stats  = $data['stats'] ?? [];
$alerts = $data['alerts'] ?? [];
$alert  = $data['alert'] ?? null;
$message = $data['message'] ?? null;

$severityLabel = ['CRITICAL' => 'Critique', 'HIGH' => 'Haute', 'MEDIUM' => 'Moyenne', 'LOW' => 'Basse', 'INFO' => 'Info'];
$statusLabel   = ['OPEN' => 'Ouverte', 'ACKNOWLEDGED' => 'Acquittée', 'IN_PROGRESS' => 'En cours', 'RESOLVED' => 'Résolue', 'DISMISSED' => 'Écartée', 'DISMISED' => 'Écartée'];
$can = static fn (string $perm): bool => \App\Core\Rbac::can($perm);

$ouverts = (int) ($stats['ouvertes'] ?? count($alerts));
$critiques = (int) ($stats['critiques'] ?? 0);
$resolues = (int) ($stats['resolues_30j'] ?? 0);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alertes — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php
    $badgeAlertes = $ouverts;
    include __DIR__ . '/../partials/sidebar.php';
    ?>
    <div class="app-main">
        <?php $scope = 'Alertes'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Surveillance</span>
                        <h1 class="page-head__title">Centre d’alertes</h1>
                        <p class="page-head__desc">Ruptures, surstocks, retards fournisseurs et péremptions. Acquittez, résolvez ou écartez chaque alerte.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/alerts?format=csv" download>Exporter CSV</a>
                        <?php if ($can('alerts.scan')): ?>
                            <button class="btn btn--primary btn--sm" type="button"
                                data-api-action="alerts/scan"
                                data-confirm="Lancer une analyse complète des stocks et générer les nouvelles alertes ?"
                                data-success="Analyse terminée. Les nouvelles alertes sont affichées."
                                data-reload="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><polyline points="21 3 21 9 15 9"/></svg>
                                Relancer l’analyse
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grid grid--kpi mb-24">
                    <article class="kpi-card kpi-card--indigo">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Alertes ouvertes</span><div class="kpi-card__value"><b><?php echo $ouverts; ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">À traiter</span></div>
                    </article>
                    <article class="kpi-card kpi-card--rose">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Critiques</span><div class="kpi-card__value"><b><?php echo $critiques; ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Priorité immédiate</span></div>
                    </article>
                    <article class="kpi-card kpi-card--emerald">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Résolues (30 j)</span><div class="kpi-card__value"><b><?php echo $resolues; ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Traitement clôturé</span></div>
                    </article>
                </div>

                <?php if ($message !== null): ?>
                    <div class="notice notice--warning"><?php echo e((string) $message); ?></div>
                <?php endif; ?>

                <?php if ($alert !== null): ?>
                    <section class="card detail-card mb-24" aria-labelledby="alert-detail-title">
                        <div class="panel__header">
                            <div>
                                <h2 class="panel__title" id="alert-detail-title"><?php echo e((string) ($alert['title'] ?? 'Alerte')); ?></h2>
                                <p class="text-3" style="margin: 4px 0 0; font-size: 12.5px;"><?php echo e((string) ($alert['message'] ?? '')); ?></p>
                            </div>
                            <a class="btn btn--sm btn--ghost" href="/alerts">Retour à la liste</a>
                        </div>
                        <div class="panel__body">
                            <div class="detail-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 18px;">
                                <div><span class="field__hint">Gravité</span><div class="mt-8"><span class="badge badge--<?php echo ($alert['severity'] ?? '') === 'CRITICAL' ? 'danger' : (($alert['severity'] ?? '') === 'HIGH' ? 'warning' : 'neutral'); ?>"><?php echo e($severityLabel[$alert['severity'] ?? ''] ?? (string) ($alert['severity'] ?? '—')); ?></span></div></div>
                                <div><span class="field__hint">Statut</span><div class="mt-8"><span class="status-pill status-pill--info"><?php echo e($statusLabel[$alert['status'] ?? ''] ?? (string) ($alert['status'] ?? '—')); ?></span></div></div>
                                <div><span class="field__hint">Référence</span><div class="mt-8 mono" style="color: var(--text-1);"><?php echo e((string) ($alert['entity_reference'] ?? '—')); ?></div></div>
                                <div><span class="field__hint">Ancienneté</span><div class="mt-8"><?php echo e((string) ($alert['anciennete'] ?? '—')); ?></div></div>
                            </div>
                            <div class="row-actions" data-alert-actions data-alert-id="<?php echo (int) ($alert['id'] ?? 0); ?>">
                                <?php if ($can('alerts.acknowledge')): ?>
                                    <button class="btn btn--secondary btn--sm" type="button" data-api-action="alerts/<?php echo (int) $alert['id']; ?>/acknowledge" data-confirm="Acquitter cette alerte ?" data-success="Alerte acquittée." data-redirect="/alerts">Acquitter</button>
                                <?php endif; ?>
                                <?php if ($can('alerts.resolve')): ?>
                                    <button class="btn btn--success btn--sm" type="button" data-api-action="alerts/<?php echo (int) $alert['id']; ?>/resolve" data-confirm="Marquer cette alerte comme résolue ?" data-success="Alerte résolue." data-redirect="/alerts">Résoudre</button>
                                <?php endif; ?>
                                <?php if ($can('alerts.dismiss')): ?>
                                    <button class="btn btn--ghost btn--sm" type="button" data-api-action="alerts/<?php echo (int) $alert['id']; ?>/dismiss" data-confirm="Écarter cette alerte ?" data-success="Alerte écartée." data-redirect="/alerts">Écarter</button>
                                <?php endif; ?>
                                <a class="btn btn--ghost btn--sm" href="/stock">Voir le stock</a>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="panel" aria-labelledby="alerts-list-title">
                    <div class="panel__header">
                        <h2 class="panel__title" id="alerts-list-title">Alertes ouvertes</h2>
                        <span class="badge badge--neutral"><?php echo count($alerts); ?> affichée(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table alert-table">
                            <thead>
                                <tr>
                                    <th scope="col">Gravité</th>
                                    <th scope="col">Alerte</th>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Ancienneté</th>
                                    <th scope="col" class="num">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($alerts)): ?>
                                    <tr><td colspan="5">
                                        <div class="empty">
                                            <span class="empty__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span>
                                            <span class="empty__title">Aucune alerte ouverte</span>
                                            <span class="empty__text">Vos seuils sont respectés. Relancez l’analyse pour actualiser.</span>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($alerts as $ligne): ?>
                                        <?php $sev = (string) ($ligne['severity'] ?? 'INFO'); ?>
                                        <tr>
                                            <td>
                                                <span class="badge <?php echo $sev === 'CRITICAL' ? 'badge--danger' : ($sev === 'HIGH' ? 'badge--warning' : 'badge--neutral'); ?>"><?php echo e($severityLabel[$sev] ?? $sev); ?></span>
                                            </td>
                                            <td>
                                                <a class="cell-main" style="color: var(--text-1);" href="/alerts/<?php echo (int) ($ligne['id'] ?? 0); ?>"><?php echo e((string) ($ligne['title'] ?? 'Alerte')); ?></a>
                                                <span class="cell-sub" style="white-space: normal; max-width: 520px;"><?php echo e((string) ($ligne['message'] ?? '')); ?></span>
                                            </td>
                                            <td class="mono"><?php echo e((string) ($ligne['entity_reference'] ?? '—')); ?></td>
                                            <td class="nowrap">il y a <?php echo e((string) ($ligne['anciennete'] ?? '—')); ?></td>
                                            <td class="num">
                                                <a class="btn btn--sm btn--secondary" href="/alerts/<?php echo (int) ($ligne['id'] ?? 0); ?>">Traiter</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/actions.js"></script>
</body>
</html>
