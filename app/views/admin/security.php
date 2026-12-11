<?php
/**
 * Indicateurs de sÃ©curitÃ© (Administration).
 *
 * Variables attendues :
 *   $security  donnÃ©es issues de AdminController::security()
 */

$security = $security  [];
$resume   = $security['resume']  [];
$echecs   = $security['connexions_echouees']  [];
$verroux  = $security['comptes_verrouilles']  [];
$inactifs = $security['utilisateurs_inactifs']  [];
$sessions = $security['sessions_actives']  0;
$scope    = 'SÃ©curitÃ©';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Indicateurs de sÃ©curitÃ© â€” StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>ðŸ”’</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    </script>
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--sp-16); margin-bottom: var(--sp-24); }
        .kpi-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-16); display: flex; flex-direction: column; gap: var(--sp-6); }
        .kpi-card__val { font-size: var(--fs-28); font-weight: var(--fw-bold); }
        .kpi-card__lbl { font-size: var(--fs-12); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .section-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-20); margin-bottom: var(--sp-20); }
        .section-card__title { font-size: var(--fs-16); font-weight: var(--fw-semibold); margin-bottom: var(--sp-12); display: flex; align-items: center; justify-content: space-between; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main">
            <div class="app-content__inner">
                <div class="page-head">
                    <div>
                        <h1>Indicateurs de sÃ©curitÃ©</h1>
                        <span class="page-head__hint">Surveillance continue des accÃ¨s, des sessions et de l'intÃ©gritÃ© applicative</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/audit">Consulter l'audit complet</a>
                    </div>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: <?php echo ($resume['echecs_7j']  0) > 0 ? 'var(--state-warning, #d97706)' : 'var(--text-1)'; ?>;">
                            <?php echo (int) ($resume['echecs_7j']  0); ?>
                        </span>
                        <span class="kpi-card__lbl">Ã‰checs de connexion (7 j)</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--state-success, #16a34a);">
                            <?php echo (int) ($resume['succes_7j']  0); ?>
                        </span>
                        <span class="kpi-card__lbl">Connexions rÃ©ussies (7 j)</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--c-primary-600);">
                            <?php echo (int) $sessions; ?>
                        </span>
                        <span class="kpi-card__lbl">Sessions actives</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val">
                            <?php echo (int) ($resume['evenements_24h']  0); ?>
                        </span>
                        <span class="kpi-card__lbl">Ã‰vÃ©nements auditÃ©s (24 h)</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: <?php echo ($resume['critiques_24h']  0) > 0 ? 'var(--state-danger, #dc2626)' : 'var(--state-success, #16a34a)'; ?>;">
                            <?php echo (int) ($resume['critiques_24h']  0); ?>
                        </span>
                        <span class="kpi-card__lbl">Actions critiques (24 h)</span>
                    </div>
                </div>

                <div class="section-card">
                    <div class="section-card__title">
                        <span>Tentatives de connexion infructueuses (7 jours)</span>
                        <span class="badge"><?php echo count($echecs); ?> compte(s) ciblÃ©(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Identifiant ciblÃ©</th>
                                    <th scope="col">Tentatives</th>
                                    <th scope="col">DerniÃ¨re tentative</th>
                                    <th scope="col">DerniÃ¨re adresse IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($echecs === []): ?>
                                    <tr>
                                        <td colspan="4" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">
                                            Aucune tentative Ã©chouÃ©e au cours des 7 derniers jours.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($echecs as $e): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($e['username']  'â€”')); ?></td>
                                            <td><span class="badge badge--warning"><?php echo (int) ($e['tentatives']  0); ?></span></td>
                                            <td><?php echo htmlspecialchars((string) ($e['derniere']  'â€”')); ?></td>
                                            <td class="mono"><?php echo htmlspecialchars((string) ($e['derniere_ip']  'â€”')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="section-card">
                    <div class="section-card__title">
                        <span>Comptes verrouillÃ©s</span>
                        <span class="badge"><?php echo count($verroux); ?> compte(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Identifiant</th>
                                    <th scope="col">E-mail</th>
                                    <th scope="col">Ã‰checs consÃ©cutifs</th>
                                    <th scope="col">VerrouillÃ© jusqu'Ã </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($verroux === []): ?>
                                    <tr>
                                        <td colspan="4" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">
                                            Aucun compte n'est actuellement verrouillÃ©.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($verroux as $v): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($v['username']  'â€”')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($v['email']  'â€”')); ?></td>
                                            <td><span class="badge badge--danger"><?php echo (int) ($v['failed_attempts']  0); ?></span></td>
                                            <td style="color: var(--state-danger); font-weight: var(--fw-medium);"><?php echo htmlspecialchars((string) ($v['locked_until']  'â€”')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="section-card">
                    <div class="section-card__title">
                        <span>HygiÃ¨ne des accÃ¨s : comptes inactifs (&gt; 90 jours ou jamais connectÃ©s)</span>
                        <span class="badge"><?php echo count($inactifs); ?> compte(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Identifiant</th>
                                    <th scope="col">E-mail</th>
                                    <th scope="col">DerniÃ¨re connexion</th>
                                    <th scope="col">Action recommandÃ©e</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($inactifs === []): ?>
                                    <tr>
                                        <td colspan="4" style="text-align: center; color: var(--text-3); padding: var(--sp-16);">
                                            Tous les utilisateurs actifs se sont connectÃ©s rÃ©cemment.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($inactifs as $u): ?>
                                        <tr>
                                            <td class="mono font-semibold"><?php echo htmlspecialchars((string) ($u['username']  'â€”')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($u['email']  'â€”')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($u['last_login_at']  'Jamais connectÃ©')); ?></td>
                                            <td><span class="text-12 text-3">DÃ©sactiver si plus en fonction</span></td>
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
    initTheme();
</script>
</body>
</html>

