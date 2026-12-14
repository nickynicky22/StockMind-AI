<?php
/**
 * Journal d'audit avec diff avant/après (Administration).
 *
 * Variables attendues :
 *   $lignes  entrées paginées d'audit_log (avec before_state, after_state, context)
 *   $meta    pagination
 *   $stats   statistiques d'audit (by_action, by_severity, etc.)
 */

$lignes = $lignes ?? [];
$meta   = $meta ?? [];
$stats  = $stats ?? [];
$scope  = "Journal d'audit";

$actionsDisponibles = ['CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGIN_FAILED', 'ACCESS_DENIED', 'APPROVE', 'SETTINGS_UPDATE', 'PERMISSIONS_SYNC'];
$modulesDisponibles = ['products', 'stock', 'purchases', 'sales', 'users', 'roles', 'settings', 'auth', 'security', 'wms', 'ai'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Journal d'audit — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📜</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <style>
        .filter-bar { display: flex; flex-wrap: wrap; gap: var(--sp-12); align-items: flex-end; margin-bottom: var(--sp-16); padding: var(--sp-16); background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); }
        .filter-group { display: flex; flex-direction: column; gap: var(--sp-4); font-size: var(--fs-12); }
        .filter-group label { font-weight: var(--fw-medium); color: var(--text-2); }
        .filter-group input, .filter-group select { padding: var(--sp-6) var(--sp-10); border: 1px solid var(--border-2); border-radius: var(--r-md); background: var(--surface-2); color: var(--text-1); font-size: var(--fs-13); }
        .diff-modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 1000; align-items: center; justify-content: center; padding: var(--sp-20); }
        .diff-modal.is-open { display: flex; }
        .diff-modal__content { background: var(--surface-1); border: 1px solid var(--border-1); border-radius: var(--r-lg); max-width: 800px; width: 100%; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--sh-xl); }
        .diff-modal__header { padding: var(--sp-16); border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; }
        .diff-modal__body { padding: var(--sp-16); overflow-y: auto; flex: 1; }
        .diff-table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); margin-top: var(--sp-12); }
        .diff-table th, .diff-table td { padding: var(--sp-8) var(--sp-12); border: 1px solid var(--border-subtle); vertical-align: top; }
        .diff-table th { background: var(--surface-2); font-weight: var(--fw-semibold); }
        .diff-val--old { background: rgba(220, 38, 38, 0.12); color: var(--state-danger, #b3231c); font-family: var(--font-mono); font-size: var(--fs-12); }
        .diff-val--new { background: rgba(22, 163, 74, 0.12); color: var(--state-success, #16a34a); font-family: var(--font-mono); font-size: var(--fs-12); }
        .kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--sp-16); margin-bottom: var(--sp-16); }
        .kpi-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-16); display: flex; flex-direction: column; gap: var(--sp-4); }
        .kpi-card__val { font-size: var(--fs-24); font-weight: var(--fw-bold); color: var(--text-1); }
        .kpi-card__lbl { font-size: var(--fs-12); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
    </style>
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
                        <h1>Journal d'audit</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($lignes)); ?> entrée(s) tracée(s) &bull; Traçabilité inviolable en écriture seule avec diff avant/après</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/audit?format=csv" title="Exporter le journal en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Export CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/audit?format=excel" title="Exporter le journal en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Export Excel
                        </a>
                    </div>
                </div>

                <div class="kpi-row">
                    <div class="kpi-card">
                        <span class="kpi-card__val"><?php echo (int) ($meta['total'] ?? count($lignes)); ?></span>
                        <span class="kpi-card__lbl">Total événements</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--state-danger, #b3231c);"><?php echo (int) ($stats['denied'] ?? 0); ?></span>
                        <span class="kpi-card__lbl">Accès refusés (30j)</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--c-primary-600);"><?php echo count($stats['by_user'] ?? []); ?></span>
                        <span class="kpi-card__lbl">Utilisateurs actifs</span>
                    </div>
                </div>

                <form class="filter-bar" method="GET" action="/audit">
                    <div class="filter-group" style="flex: 1; min-width: 180px;">
                        <label for="f-search">Recherche libre</label>
                        <input id="f-search" type="search" name="search" placeholder="Utilisateur, libellé, référence…" value="<?php echo htmlspecialchars((string) ($_GET['search'] ?? '')); ?>">
                    </div>
                    <div class="filter-group">
                        <label for="f-action">Action</label>
                        <select id="f-action" name="action">
                            <option value="">Toutes les actions</option>
                            <?php foreach ($actionsDisponibles as $act): ?>
                                <option value="<?php echo $act; ?>" <?php echo (($_GET['action'] ?? '') === $act) ? 'selected' : ''; ?>><?php echo $act; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="f-module">Module</label>
                        <select id="f-module" name="module">
                            <option value="">Tous les modules</option>
                            <?php foreach ($modulesDisponibles as $mod): ?>
                                <option value="<?php echo $mod; ?>" <?php echo (($_GET['module'] ?? '') === $mod) ? 'selected' : ''; ?>><?php echo $mod; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="f-severity">Sévérité</label>
                        <select id="f-severity" name="severity">
                            <option value="">Toutes</option>
                            <option value="INFO" <?php echo (($_GET['severity'] ?? '') === 'INFO') ? 'selected' : ''; ?>>INFO</option>
                            <option value="NOTICE" <?php echo (($_GET['severity'] ?? '') === 'NOTICE') ? 'selected' : ''; ?>>NOTICE</option>
                            <option value="WARNING" <?php echo (($_GET['severity'] ?? '') === 'WARNING') ? 'selected' : ''; ?>>WARNING</option>
                            <option value="CRITICAL" <?php echo (($_GET['severity'] ?? '') === 'CRITICAL') ? 'selected' : ''; ?>>CRITICAL</option>
                        </select>
                    </div>
                    <div class="btn-group" style="margin-left: auto;">
                        <button class="btn btn--sm btn--primary" type="submit">Filtrer</button>
                        <a class="btn btn--sm btn--ghost" href="/audit">Réinitialiser</a>
                    </div>
                </form>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Date &amp; Heure</th>
                                <th scope="col">Référence</th>
                                <th scope="col">Utilisateur</th>
                                <th scope="col">Action</th>
                                <th scope="col">Entité &amp; Libellé</th>
                                <th scope="col">Module</th>
                                <th scope="col">Gravité</th>
                                <th scope="col">Diff / Détail</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($lignes === []): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: var(--sp-24); color: var(--text-3);">
                                        Aucune entrée d'audit ne correspond à vos filtres.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($lignes as $l): ?>
                                    <?php
                                    $sevClass = match ($l['severity'] ?? 'INFO') {
                                        'CRITICAL' => 'status-pill--danger',
                                        'WARNING'  => 'status-pill--warning',
                                        'NOTICE'   => 'status-pill--info',
                                        default    => 'status-pill--ok',
                                    };
                                    $hasDiff = !empty($l['before_state']) || !empty($l['after_state']) || !empty($l['context']);
                                    ?>
                                    <tr>
                                        <td class="text-12" style="white-space: nowrap;"><?php echo htmlspecialchars((string) ($l['created_at'] ?? '—')); ?></td>
                                        <td class="mono text-12"><?php echo htmlspecialchars((string) ($l['reference'] ?? '—')); ?></td>
                                        <td style="font-weight: var(--fw-medium);"><?php echo htmlspecialchars((string) ($l['username'] ?? 'anonyme')); ?></td>
                                        <td><span class="badge mono text-11"><?php echo htmlspecialchars((string) ($l['action'] ?? '—')); ?></span></td>
                                        <td>
                                            <div><?php echo htmlspecialchars((string) ($l['entity_label'] ?? $l['entity_type'] ?? '—')); ?></div>
                                            <?php if (!empty($l['entity_id'])): ?>
                                                <div class="text-11 text-3 mono">#<?php echo htmlspecialchars((string) $l['entity_id']); ?> (<?php echo htmlspecialchars((string) $l['entity_type']); ?>)</div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="mono text-12"><?php echo htmlspecialchars((string) ($l['module'] ?? 'general')); ?></span></td>
                                        <td>
                                            <span class="status-pill <?php echo $sevClass; ?>">
                                                <span class="dot"></span><?php echo htmlspecialchars((string) ($l['severity'] ?? 'INFO')); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($hasDiff): ?>
                                                <button class="btn btn--xs btn--secondary btn-diff-trigger"
                                                        type="button"
                                                        data-ref="<?php echo htmlspecialchars((string) ($l['reference'] ?? '')); ?>"
                                                        data-user="<?php echo htmlspecialchars((string) ($l['username'] ?? '')); ?>"
                                                        data-action="<?php echo htmlspecialchars((string) ($l['action'] ?? '')); ?>"
                                                        data-entity="<?php echo htmlspecialchars((string) ($l['entity_label'] ?? $l['entity_type'] ?? '')); ?>"
                                                        data-date="<?php echo htmlspecialchars((string) ($l['created_at'] ?? '')); ?>"
                                                        data-ip="<?php echo htmlspecialchars((string) ($l['ip_address'] ?? '—')); ?>"
                                                        data-before="<?php echo htmlspecialchars((string) ($l['before_state'] ?? '')); ?>"
                                                        data-after="<?php echo htmlspecialchars((string) ($l['after_state'] ?? '')); ?>"
                                                        data-context="<?php echo htmlspecialchars((string) ($l['context'] ?? '')); ?>">
                                                    Voir le diff
                                                </button>
                                            <?php else: ?>
                                                <span class="text-11 text-3">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                    <div class="pagination" style="margin-top: var(--sp-16);">
                        <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?> / <?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                        <div class="pagination__nav">
                            <?php
                            $queryParams = $_GET;
                            $queryParams['page'] = max(1, (int) ($meta['page'] ?? 1) - 1);
                            $prevUrl = '/audit?' . http_build_query($queryParams);
                            $queryParams['page'] = (int) ($meta['page'] ?? 1) + 1;
                            $nextUrl = '/audit?' . http_build_query($queryParams);
                            ?>
                            <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($prevUrl); ?>">Précédent</a>
                            <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($nextUrl); ?>">Suivant</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<div class="diff-modal" id="diff-modal" role="dialog" aria-modal="true" aria-labelledby="diff-modal-title">
    <div class="diff-modal__content">
        <div class="diff-modal__header">
            <div>
                <h3 id="diff-modal-title" style="margin: 0; font-size: var(--fs-16);">Détail &amp; Diff de l'opération</h3>
                <span id="diff-modal-ref" class="mono text-12 text-3"></span>
            </div>
            <button class="btn btn--icon btn--sm" id="diff-modal-close" aria-label="Fermer"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div class="diff-modal__body">
            <div id="diff-modal-meta" style="margin-bottom: var(--sp-16); font-size: var(--fs-13); line-height: 1.6;"></div>
            <h4>Comparaison avant / après</h4>
            <div id="diff-table-container"></div>
            <div id="diff-context-container" style="margin-top: var(--sp-16);"></div>
        </div>
    </div>
</div>

<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();

    const modal = document.getElementById('diff-modal');
    const closeBtn = document.getElementById('diff-modal-close');
    const titleRef = document.getElementById('diff-modal-ref');
    const metaContainer = document.getElementById('diff-modal-meta');
    const tableContainer = document.getElementById('diff-table-container');
    const contextContainer = document.getElementById('diff-context-container');

    function closeModal() {
        if (modal) modal.classList.remove('is-open');
    }

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
    }

    document.querySelectorAll('.btn-diff-trigger').forEach(btn => {
        btn.addEventListener('click', () => {
            const ref = btn.dataset.ref;
            const user = btn.dataset.user;
            const action = btn.dataset.action;
            const entity = btn.dataset.entity;
            const date = btn.dataset.date;
            const ip = btn.dataset.ip;

            let before = null;
            let after = null;
            let context = null;

            try { if (btn.dataset.before) before = JSON.parse(btn.dataset.before); } catch (e) {}
            try { if (btn.dataset.after) after = JSON.parse(btn.dataset.after); } catch (e) {}
            try { if (btn.dataset.context) context = JSON.parse(btn.dataset.context); } catch (e) {}

            titleRef.textContent = `Réf. ${ref} — ${action}`;
            metaContainer.innerHTML = `
                <div><strong>Date :</strong> ${date}</div>
                <div><strong>Opérateur :</strong> ${user} &bull; <strong>IP :</strong> ${ip}</div>
                <div><strong>Cible :</strong> ${entity}</div>
            `;

            // Construction du diff
            let diffHtml = '';
            const allKeys = new Set();
            if (before && typeof before === 'object') Object.keys(before).forEach(k => allKeys.add(k));
            if (after && typeof after === 'object') Object.keys(after).forEach(k => allKeys.add(k));

            if (allKeys.size > 0) {
                diffHtml += `
                    <table class="diff-table">
                        <thead>
                            <tr>
                                <th>Champ</th>
                                <th>État avant (ancienne valeur)</th>
                                <th>État après (nouvelle valeur)</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                for (const key of allKeys) {
                    const oldVal = before ? before[key] : '—';
                    const newVal = after ? after[key] : '—';
                    const formatVal = (v) => {
                        if (v === null || v === undefined) return '<em>null</em>';
                        if (typeof v === 'object') return JSON.stringify(v);
                        return String(v);
                    };
                    diffHtml += `
                        <tr>
                            <td class="mono font-semibold">${key}</td>
                            <td class="diff-val--old">${formatVal(oldVal)}</td>
                            <td class="diff-val--new">${formatVal(newVal)}</td>
                        </tr>
                    `;
                }
                diffHtml += '</tbody></table>';
            } else if (context && context.changes) {
                diffHtml += `
                    <table class="diff-table">
                        <thead>
                            <tr>
                                <th>Champ</th>
                                <th>Avant</th>
                                <th>Après</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                for (const [key, diff] of Object.entries(context.changes)) {
                    diffHtml += `
                        <tr>
                            <td class="mono font-semibold">${key}</td>
                            <td class="diff-val--old">${diff.avant ?? '—'}</td>
                            <td class="diff-val--new">${diff.apres ?? '—'}</td>
                        </tr>
                    `;
                }
                diffHtml += '</tbody></table>';
            } else {
                diffHtml = '<p class="text-13 text-3">Aucun changement de champ atomique identifié.</p>';
            }
            tableContainer.innerHTML = diffHtml;

            if (context) {
                contextContainer.innerHTML = `
                    <h4>Contexte technique</h4>
                    <pre class="mono text-12" style="background: var(--surface-2); padding: var(--sp-12); border-radius: var(--r-md); overflow-x: auto;">${JSON.stringify(context, null, 2)}</pre>
                `;
            } else {
                contextContainer.innerHTML = '';
            }

            modal.classList.add('is-open');
        });
    });
</script>
</body>
</html>

