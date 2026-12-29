<?php
/**
 * Journal des événements système (Administration).
 *
 * Variables attendues :
 *   $events  lignes issues de IntelligenceController::events()
 *   $meta    pagination
 *   $stats   statistiques issues de IntelligenceController::eventStatistics()
 */

$events = $events ?? [];
$meta   = $meta ?? [];
$stats  = $stats ?? [];
$scope  = 'Journal des événements';

$severites = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Journal des événements — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <style>
        .filter-bar { display: flex; flex-wrap: wrap; gap: var(--sp-12); align-items: flex-end; margin-bottom: var(--sp-16); padding: var(--sp-16); background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); }
        .filter-group { display: flex; flex-direction: column; gap: var(--sp-4); font-size: var(--fs-12); }
        .filter-group label { font-weight: var(--fw-medium); color: var(--text-2); }
        .filter-group input, .filter-group select { padding: var(--sp-6) var(--sp-10); border: 1px solid var(--border-2); border-radius: var(--r-md); background: var(--surface-2); color: var(--text-1); font-size: var(--fs-13); }
        .payload-preview { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-family: var(--font-mono); font-size: var(--fs-11); color: var(--text-2); }
        .kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--sp-16); margin-bottom: var(--sp-16); }
        .kpi-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-16); display: flex; flex-direction: column; gap: var(--sp-4); }
        .kpi-card__val { font-size: var(--fs-24); font-weight: var(--fw-bold); color: var(--text-1); }
        .kpi-card__lbl { font-size: var(--fs-12); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .payload-modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 1000; align-items: center; justify-content: center; padding: var(--sp-20); }
        .payload-modal.is-open { display: flex; }
        .payload-modal__content { background: var(--surface-1); border: 1px solid var(--border-1); border-radius: var(--r-lg); max-width: 650px; width: 100%; max-height: 80vh; display: flex; flex-direction: column; box-shadow: var(--sh-xl); }
        .payload-modal__header { padding: var(--sp-16); border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; }
        .payload-modal__body { padding: var(--sp-16); overflow-y: auto; flex: 1; }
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
                    <div>
                        <h1>Journal des événements</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($events)); ?> événement(s) archivé(s) &bull; Flux événementiel asynchrone et traçabilité métier (EventBus)</span>
                    </div>
                </div>

                <div class="kpi-row">
                    <div class="kpi-card">
                        <span class="kpi-card__val"><?php echo (int) ($meta['total'] ?? count($events)); ?></span>
                        <span class="kpi-card__lbl">Total événements</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: var(--c-primary-600);"><?php echo (int) ($stats['total_24h'] ?? $stats['24h'] ?? count($events)); ?></span>
                        <span class="kpi-card__lbl">Activité récente (24h)</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-card__val" style="color: <?php echo !empty($stats['critiques']) ? 'var(--state-danger)' : 'var(--state-success)'; ?>;">
                            <?php echo (int) ($stats['critiques'] ?? 0); ?>
                        </span>
                        <span class="kpi-card__lbl">Événements critiques</span>
                    </div>
                </div>

                <form class="filter-bar" method="GET" action="/events">
                    <div class="filter-group" style="flex: 1; min-width: 180px;">
                        <label for="f-search">Type ou référence</label>
                        <input id="f-search" type="search" name="search" placeholder="Type d'événement, agrégat…" value="<?php echo htmlspecialchars((string) ($_GET['search'] ?? '')); ?>">
                    </div>
                    <div class="filter-group">
                        <label for="f-severity">Sévérité</label>
                        <select id="f-severity" name="severity">
                            <option value="">Toutes</option>
                            <?php foreach ($severites as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo (($_GET['severity'] ?? '') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="btn-group" style="margin-left: auto;">
                        <button class="btn btn--sm btn--primary" type="submit">Filtrer</button>
                        <a class="btn btn--sm btn--ghost" href="/events">Réinitialiser</a>
                    </div>
                </form>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Type d'événement</th>
                                <th scope="col">Agrégat</th>
                                <th scope="col">Gravité</th>
                                <th scope="col">Charge utile (Payload)</th>
                                <th scope="col">Horodatage</th>
                                <th scope="col">Détails</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($events === []): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: var(--sp-24); color: var(--text-3);">
                                        Aucun événement ne correspond aux filtres.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($events as $ev): ?>
                                    <?php
                                    $sevClass = match ($ev['severity'] ?? 'INFO') {
                                        'CRITICAL', 'ERROR' => 'status-pill--danger',
                                        'WARNING'           => 'status-pill--warning',
                                        'NOTICE'            => 'status-pill--info',
                                        default             => 'status-pill--ok',
                                    };
                                    $payloadStr = is_array($ev['payload'] ?? null)
                                        ? json_encode($ev['payload'], JSON_UNESCAPED_UNICODE)
                                        : (string) ($ev['payload'] ?? '{}');
                                    ?>
                                    <tr>
                                        <td class="mono text-12">#<?php echo (int) $ev['id']; ?></td>
                                        <td><span class="badge mono text-11 font-semibold"><?php echo htmlspecialchars((string) ($ev['event_type'] ?? '—')); ?></span></td>
                                        <td>
                                            <?php if (!empty($ev['aggregate_type'])): ?>
                                                <span class="text-12"><?php echo htmlspecialchars((string) $ev['aggregate_type']); ?></span>
                                                <?php if (!empty($ev['aggregate_id'])): ?>
                                                    <span class="mono text-11 text-3">#<?php echo htmlspecialchars((string) $ev['aggregate_id']); ?></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-3">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-pill <?php echo $sevClass; ?>">
                                                <span class="dot"></span><?php echo htmlspecialchars((string) ($ev['severity'] ?? 'INFO')); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="payload-preview" title="<?php echo htmlspecialchars($payloadStr); ?>">
                                                <?php echo htmlspecialchars($payloadStr); ?>
                                            </div>
                                        </td>
                                        <td class="text-12" style="white-space: nowrap;"><?php echo htmlspecialchars((string) ($ev['occurred_at'] ?? '—')); ?></td>
                                        <td>
                                            <button class="btn btn--xs btn--secondary btn-payload-view"
                                                    type="button"
                                                    data-id="<?php echo (int) $ev['id']; ?>"
                                                    data-type="<?php echo htmlspecialchars((string) ($ev['event_type'] ?? '')); ?>"
                                                    data-payload="<?php echo htmlspecialchars($payloadStr); ?>">
                                                Voir JSON
                                            </button>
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
                            $prevUrl = '/events?' . http_build_query($queryParams);
                            $queryParams['page'] = (int) ($meta['page'] ?? 1) + 1;
                            $nextUrl = '/events?' . http_build_query($queryParams);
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

<div class="payload-modal" id="payload-modal" role="dialog" aria-modal="true" aria-labelledby="payload-modal-title">
    <div class="payload-modal__content">
        <div class="payload-modal__header">
            <div>
                <h3 id="payload-modal-title" style="margin: 0; font-size: var(--fs-16);">Charge utile de l'événement</h3>
                <span id="payload-modal-sub" class="mono text-12 text-3"></span>
            </div>
            <button class="btn btn--icon btn--sm" id="payload-modal-close" aria-label="Fermer"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div class="payload-modal__body">
            <pre id="payload-modal-code" class="mono text-12" style="background: var(--surface-2); padding: var(--sp-16); border-radius: var(--r-md); overflow-x: auto; max-height: 55vh;"></pre>
        </div>
    </div>
</div>

<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();

    const modal = document.getElementById('payload-modal');
    const closeBtn = document.getElementById('payload-modal-close');
    const titleSub = document.getElementById('payload-modal-sub');
    const codeBlock = document.getElementById('payload-modal-code');

    function closeModal() {
        if (modal) modal.classList.remove('is-open');
    }

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
    }

    document.querySelectorAll('.btn-payload-view').forEach(btn => {
        btn.addEventListener('click', () => {
            const evId = btn.dataset.id;
            const evType = btn.dataset.type;
            let payload = {};
            try { payload = JSON.parse(btn.dataset.payload); } catch (e) { payload = btn.dataset.payload; }

            titleSub.textContent = `#${evId} — ${evType}`;
            codeBlock.textContent = typeof payload === 'object' ? JSON.stringify(payload, null, 2) : payload;
            modal.classList.add('is-open');
        });
    });
</script>
</body>
</html>

