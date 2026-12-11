<?php
/**
 * Alertes â€” vue d'ensemble des alertes ouvertes (+ dÃ©tail optionnel).
 *
 * Consomme les donnÃ©es prÃ©parÃ©es par les routes /alerts et /alerts/{id} :
 *   $data['stats']    statistiques (ouvertes, critiques, rÃ©solues 30j)
 *   $data['alerts']   alertes ouvertes (urgency / anciennete enrichis)
 *   $data['alert']    alerte dÃ©taillÃ©e (route /alerts/{id}, sinon null)
 *   $data['message']  Ã©ventuel message (ex. alerte introuvable)
 */

/** @var array<string,mixed> $data */
$data   = $data  [];
$stats  = $data['stats']  [];
$alerts = $data['alerts']  [];
$alert  = $data['alert']  null;

$severityLabel = ['CRITICAL' => 'Critique', 'HIGH' => 'Haute', 'MEDIUM' => 'Moyenne', 'LOW' => 'Basse', 'INFO' => 'Info'];
$statusLabel   = ['OPEN' => 'Ouverte', 'ACKNOWLEDGED' => 'AcquittÃ©e', 'IN_PROGRESS' => 'En cours', 'RESOLVED' => 'RÃ©solue', 'DISMISED' => 'Ã‰cartÃ©e', 'DISMISSED' => 'Ã‰cartÃ©e'];

$can = static fn (string $permission): bool => \App\Core\Rbac::can($permission);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alertes â€” StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>ðŸ””</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .stat-chips { display: flex; flex-wrap: wrap; gap: var(--sp-8); }
        .stat-chip { display: flex; align-items: baseline; gap: var(--sp-6); padding: var(--sp-8) var(--sp-12); border: 1px solid var(--border-1); border-radius: var(--r-full); background-color: var(--surface-1); font-size: var(--fs-13); }
        .stat-chip b { font-size: var(--fs-15); font-variant-numeric: var(--num-tabular); }
        .stat-chip--critical b { color: var(--state-danger); }
        .stat-chip--success b { color: var(--state-success); }
        .alert-table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .alert-table th { text-align: left; padding: var(--sp-8) var(--sp-10); font-size: var(--fs-11); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-3); border-bottom: 1px solid var(--border-1); }
        .alert-table td { padding: var(--sp-10); border-bottom: 1px solid var(--border-subtle); vertical-align: top; }
        .alert-table tr:last-child td { border-bottom: 0; }
        .alert-table a { color: var(--text-link); text-decoration: none; font-weight: var(--fw-medium); }
        .alert-table a:hover { text-decoration: underline; }
        .sev { display: inline-flex; align-items: center; gap: var(--sp-4); padding: 0 var(--sp-8); border-radius: var(--r-full); font-size: var(--fs-11); font-weight: var(--fw-semibold); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .sev--CRITICAL { background-color: var(--state-danger-bg); color: var(--state-danger); }
        .sev--HIGH { background-color: var(--state-warning-bg); color: var(--state-warning); }
        .sev--MEDIUM { background-color: var(--state-info-bg, var(--surface-3)); color: var(--text-2); }
        .sev--LOW, .sev--INFO { background-color: var(--surface-3); color: var(--text-3); }
        .detail-card { border: 1px solid var(--border-1); border-left: 3px solid var(--state-danger); border-radius: var(--r-lg); background-color: var(--surface-1); padding: var(--sp-16); display: flex; flex-direction: column; gap: var(--sp-10); }
        .detail-card__title { font-size: var(--fs-16); font-weight: var(--fw-semibold); }
        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: var(--sp-10); }
        .detail-grid dt { font-size: var(--fs-11); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-3); }
        .detail-grid dd { font-size: var(--fs-13); color: var(--text-1); margin: var(--sp-2) 0 0; }
        .detail-actions { display: flex; gap: var(--sp-8); flex-wrap: wrap; }
        .banner-warning { display: flex; gap: var(--sp-8); padding: var(--sp-12) var(--sp-14); border: 1px solid var(--state-warning-bd); border-radius: var(--r-md); background-color: var(--state-warning-bg); color: var(--state-warning); font-size: var(--fs-13); }
        .cell-muted { color: var(--text-3); font-size: var(--fs-12); }
        .cell-title { font-weight: var(--fw-semibold); color: var(--text-1); }
        .cell-message { color: var(--text-2); line-height: var(--lh-snug); margin-top: var(--sp-1); }
        .empty-state { color: var(--text-3); font-size: var(--fs-13); padding: var(--sp-16) 0; }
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
                <div class="app-topbar__scope">Alertes</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thÃ¨me clair ou sombre">â˜€ï¸</button>
                <div class="btn-group">
                    <a class="btn btn--sm btn--secondary" href="/api/export/alerts?format=csv" title="Exporter en CSV" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                    </a>
                    <a class="btn btn--sm btn--secondary" href="/api/export/alerts?format=excel" title="Exporter en Excel" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                    </a>
                </div>
                <div class="user-chip">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/></svg>
                    <span class="user-chip__text">Admin</span>
                </div>
            </div>
        </header>
        <main class="app-content" id="main">
            <div class="app-content__inner">
                <?php if (!empty($data['message'])): ?>
                    <div class="banner-warning"><?php echo htmlspecialchars((string) $data['message']); ?></div>
                <?php endif; ?>

                <section class="section" aria-label="Statistiques d'alertes">
                    <div class="section__header"><h2 class="section__title">Situation actuelle</h2></div>
                    <div class="stat-chips">
                        <span class="stat-chip"><b><?php echo (int) ($stats['ouvertes']  0); ?></b> ouverte(s)</span>
                        <span class="stat-chip stat-chip--critical"><b><?php echo (int) ($stats['critiques']  0); ?></b> critique(s)</span>
                        <span class="stat-chip stat-chip--success"><b><?php echo (int) ($stats['resolues_30j']  0); ?></b> rÃ©solue(s) sur 30 jours</span>
                    </div>
                </section>

                <?php if (!empty($alert)): ?>
                    <section class="section" aria-label="DÃ©tail de l'alerte">
                        <div class="section__header"><h2 class="section__title">Alerte sÃ©lectionnÃ©e</h2><a class="btn btn--sm btn--ghost" href="/alerts">Fermer</a></div>
                        <div class="detail-card">
                            <div class="detail-card__title">
                                <span class="sev sev--<?php echo htmlspecialchars((string) $alert['severity']); ?>"><?php echo htmlspecialchars($severityLabel[$alert['severity']  '']  (string) $alert['severity']); ?></span>
                                <?php echo htmlspecialchars((string) $alert['title']); ?>
                            </div>
                            <?php if (!empty($alert['message'])): ?>
                                <p class="text-2"><?php echo htmlspecialchars((string) $alert['message']); ?></p>
                            <?php endif; ?>
                            <dl class="detail-grid">
                                <div><dt>Code</dt><dd class="mono"><?php echo htmlspecialchars((string) ($alert['alert_code']  'â€”')); ?></dd></div>
                                <div><dt>RÃ©fÃ©rence</dt><dd class="mono"><?php echo htmlspecialchars((string) ($alert['entity_reference']  'â€”')); ?></dd></div>
                                <div><dt>Type</dt><dd><?php echo htmlspecialchars((string) ($alert['alert_type']  'â€”')); ?></dd></div>
                                <div><dt>Statut</dt><dd><?php echo htmlspecialchars($statusLabel[$alert['status']  '']  (string) ($alert['status']  'â€”')); ?></dd></div>
                                <div><dt>DÃ©clenchÃ©e</dt><dd><?php echo htmlspecialchars((string) ($alert['triggered_at']  'â€”')) . ' (il y a ' . htmlspecialchars((string) ($alert['anciennete']  '?')) . ')'; ?></dd></div>
                                <?php if (!empty($alert['recommended_action'])): ?>
                                    <div><dt>Action recommandÃ©e</dt><dd><?php echo htmlspecialchars((string) $alert['recommended_action']); ?></dd></div>
                                <?php endif; ?>
                            </dl>
                            <div class="detail-actions" data-alert-id="<?php echo (int) $alert['id']; ?>">
                                <?php if (($alert['status']  '') === 'OPEN' && $can('alerts.acknowledge')): ?>
                                    <button class="btn btn--sm btn--secondary" data-action="acknowledge" type="button">Acquitter</button>
                                <?php endif; ?>
                                <?php if (in_array($alert['status']  '', ['OPEN', 'ACKNOWLEDGED', 'IN_PROGRESS'], true) && $can('alerts.resolve')): ?>
                                    <button class="btn btn--sm btn--primary" data-action="resolve" type="button">RÃ©soudre</button>
                                <?php endif; ?>
                                <?php if (($alert['status']  '') === 'OPEN' && $can('alerts.dismiss')): ?>
                                    <button class="btn btn--sm btn--ghost" data-action="dismiss" type="button">Ã‰carter</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="section" aria-label="Alertes ouvertes">
                    <div class="section__header">
                        <h2 class="section__title">Alertes ouvertes</h2>
                        <span class="section__hint"><?php echo count($alerts); ?> affichÃ©e(s)</span>
                    </div>
                    <?php if (empty($alerts)): ?>
                        <p class="empty-state">Aucune alerte ouverte.</p>
                    <?php else: ?>
                        <div class="inv-card">
                            <table class="alert-table">
                                <thead>
                                    <tr>
                                        <th scope="col">SÃ©vÃ©ritÃ©</th>
                                        <th scope="col">Alerte</th>
                                        <th scope="col">RÃ©fÃ©rence</th>
                                        <th scope="col">Urgence</th>
                                        <th scope="col">AnciennetÃ©</th>
                                        <th scope="col"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($alerts as $ligne): ?>
                                        <tr>
                                            <td><span class="sev sev--<?php echo htmlspecialchars((string) $ligne['severity']); ?>"><?php echo htmlspecialchars($severityLabel[$ligne['severity']  '']  (string) $ligne['severity']); ?></span></td>
                                            <td>
                                                <div class="cell-title"><?php echo htmlspecialchars((string) $ligne['title']); ?></div>
                                                <div class="cell-message"><?php echo htmlspecialchars((string) ($ligne['message']  '')); ?></div>
                                            </td>
                                            <td class="mono cell-muted"><?php echo htmlspecialchars((string) ($ligne['entity_reference']  'â€”')); ?></td>
                                            <td class="cell-muted"><?php echo htmlspecialchars((string) ($ligne['urgency']  '')); ?></td>
                                            <td class="cell-muted">il y a <?php echo htmlspecialchars((string) ($ligne['anciennete']  '')); ?></td>
                                            <td><a href="/alerts/<?php echo (int) $ligne['id']; ?>">AccÃ©der</a></td>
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
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';

    initTheme();
    

    // Actions sur l'alerte dÃ©taillÃ©e : acquitter / rÃ©soudre / Ã©carter.
    document.querySelector('[data-alert-id]')?.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const id = event.currentTarget.getAttribute('data-alert-id');
        button.disabled = true;
        try {
            const res = await fetch('/api/alerts/' + id + '/' + button.dataset.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (res.ok) {
                window.location.href = '/alerts';
                return;
            }
            const payload = await res.json().catch(() => null);
            window.alert(payload?.error?.message || "L'action a Ã©chouÃ©.");
        } catch {
            window.alert("L'action a Ã©chouÃ©.");
        } finally {
            button.disabled = false;
        }
    });
</script>
</body>
</html>

