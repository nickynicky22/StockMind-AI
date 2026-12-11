<?php
/**
 * Calendrier â€” vue de planification et de consultation.
 *
 * Consomme l'API :
 *   GET /api/events (flux d'Ã©vÃ©nements)
 *   GET /api/events/statistics
 *   GET /api/ai/forecasts (prÃ©visions pour la planification)
 */

$state = $state  'loading';
$events = $events  [];
$stats = $stats  [];
$forecasts = $forecasts  [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Calendrier â€” StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>ðŸ“…</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .cal-nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--sp-16); }
        .cal-nav__btn { padding: var(--sp-8) var(--sp-12); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-13); font-weight: var(--fw-medium); cursor: pointer; transition: background-color var(--dur-1) var(--ease-out); }
        .cal-nav__btn:hover { background-color: var(--surface-hover); }
        .cal-nav__today { padding: var(--sp-8) var(--sp-12); border-radius: var(--r-md); background-color: var(--action-primary); color: var(--text-on-primary); font-size: var(--fs-13); font-weight: var(--fw-medium); }
        .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: var(--sp-2); margin-bottom: var(--sp-16); }
        .cal-grid__day { min-height: 140px; border: 1px solid var(--border-1); border-radius: var(--r-md); padding: var(--sp-8); background-color: var(--surface-1); cursor: pointer; transition: border-color var(--dur-1) var(--ease-out), background-color var(--dur-1) var(--ease-out); }
        .cal-grid__day:hover { border-color: var(--c-primary-300); }
        .cal-grid__day--today { border-color: var(--c-primary-500); background-color: var(--surface-selected); }
        .cal-grid__day--out { opacity: 0.4; }
        .cal-grid__day--out-range { opacity: 0.25; }
        .cal-grid__day-num { font-size: var(--fs-13); font-weight: var(--fw-medium); color: var(--text-1); margin-bottom: var(--sp-4); }
        .cal-grid__day-events { display: flex; flex-direction: column; gap: var(--sp-2); }
        .cal-grid__event { display: flex; align-items: center; gap: var(--sp-6); padding: var(--sp-4); border-radius: var(--r-sm); font-size: var(--fs-12); }
        .cal-grid__event--ai { background-color: var(--state-ai-bg); border: 1px solid var(--state-ai-bd); }
        .cal-grid__event--alert { background-color: var(--state-danger-bg); border: 1px solid var(--state-danger-bd); }
        .cal-grid__event--success { background-color: var(--state-success-bg); border: 1px solid var(--state-success-bd); }
        .cal-detail { border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); padding: var(--sp-16); margin-top: var(--sp-16); display: none; }
        .cal-detail__header { display: flex; align-items: center; gap: var(--sp-8); margin-bottom: var(--sp-12); }
        .cal-detail__title { font-size: var(--fs-17); font-weight: var(--fw-semibold); }
        .cal-detail__actions { display: flex; gap: var(--sp-8); margin-bottom: var(--sp-16); }
        .cal-event-card { padding: var(--sp-10); border-radius: var(--r-md); margin-bottom: var(--sp-8); border: 1px solid var(--border-1); }
        .cal-event-card--ai { border-color: var(--state-ai-bd); background-color: var(--state-ai-bg); }
        .cal-event-card--alert { border-color: var(--state-danger-bd); background-color: var(--state-danger-bg); }
        .cal-event-card__meta { font-size: var(--fs-12); color: var(--text-3); margin-bottom: var(--sp-4); }
        .cal-event-card__title { font-size: var(--fs-14); font-weight: var(--fw-semibold); margin-bottom: var(--sp-6); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="app-main">
        <header class="app-topbar">
            <div class="app-topbar__left">
                <button class="btn btn--icon btn--sm" id="menu-toggle" aria-label="Ouvrir la navigation"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg></button>
                <div class="app-topbar__scope">Calendrier</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thÃ¨me clair ou sombre">â˜€ï¸</button>
                <a class="btn btn--sm btn--primary" href="/tasks">Nouvelle tÃ¢che</a>
            </div>
        </header>
        <main class="app-content" id="main">
            <div class="app-content__inner">
                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement du calendrierâ€¦</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirÃ©e â€” veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : wms.view.</div>
                <?php else: ?>
                    <div class="cal-nav">
                        <button class="cal-nav__btn" id="prev-month"><svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg></button>
                        <div class="cal-nav__label">
                            <span id="month-label">Octobre 2026</span>
                            <span class="text-13" style="color: var(--text-3);">Semaine du <span id="week-label">12</span> au <span id="week-label-end">18</span></span>
                        </div>
                        <button class="cal-nav__btn" id="next-month"><svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg></button>
                        <button class="cal-nav__today" id="today-btn">Aujourd'hui</button>
                    </div>

                    <div class="cal-grid" id="cal-grid">
                        <?php for ($d = 1; $d <= 31; $d++): ?>
                            <div class="cal-grid__day <?php echo $d === (int)date('d') ? 'cal-grid__day--today' : ''; ?>" data-day="<?php echo $d; ?>">
                                <div class="cal-grid__day-num"><?php echo $d; ?></div>
                                <div class="cal-grid__day-events">
                                    <?php $dayEvents = array_filter($events  [], fn($e) => (int)date('d', strtotime($e['date']  '')) === $d); ?>
                                    <?php foreach (array_slice($dayEvents, 0, 3) as $ev): ?>
                                        <?php $isAlert = !empty($ev['alert']); ?>
                                        <div class="cal-grid__event <?php echo $isAlert ? 'cal-grid__event--alert' : 'cal-grid__event--success'; ?>">
                                            <svg class="icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><?php echo $isAlert ? '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>' : '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>'; ?></svg>
                                            <span><?php echo htmlspecialchars($ev['title']  'TÃ¢che'); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <div class="cal-detail" id="cal-detail">
                        <div class="cal-detail__header">
                            <h2 class="cal-detail__title">TÃ¢che nÂ° <span id="detail-id">-</span></h2>
                            <button class="btn btn--sm btn--ghost" id="close-detail">Fermer</button>
                        </div>
                        <div class="cal-detail__actions">
                            <a class="btn btn--sm btn--primary" href="/tasks/<span id="detail-id-url"></span>">Ouvrir</a>
                            <a class="btn btn--sm btn--ghost" href="#" id="toggle-complete">Marquer terminÃ©e</a>
                        </div>
                        <div class="cal-detail__body">
                            <p><b>AssignÃ©e Ã  :</b> <span id="detail-assigned">â€”</span></p>
                            <p><b>Emplacement :</b> <span id="detail-location">â€”</span></p>
                            <p><b>PrioritÃ© :</b> <span id="detail-priority">â€”</span></p>
                            <p><b>Statut :</b> <span id="detail-status">â€”</span></p>
                            <p class="text-13"><b>Description :</b> <span id="detail-desc">â€”</span></p>
                        </div>
                    </div>

                    <div class="stat-strip" style="margin-top: var(--sp-16);">
                        <div class="stat-row"><div class="stat-num"><?php echo (int)($stats['total']  0); ?></div><div class="stat-lbl">Ã‰vÃ©nements</div></div>
                        <div class="stat-row"><div class="stat-num"><?php echo (int)($stats['by_day']['today']  0); ?></div><div class="stat-lbl">Aujourd'hui</div></div>
                        <div class="stat-row"><div class="stat-num"><?php echo (int)($stats['by_day']['this_week']  0); ?></div><div class="stat-lbl">Cette semaine</div></div>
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
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
    
</script>
<script>
    (function () {
        const grid = document.getElementById('cal-grid');
        const detail = document.getElementById('cal-detail');
        const detailId = document.getElementById('detail-id');
        const detailIdUrl = document.getElementById('detail-id-url');
        const closeDetail = document.getElementById('close-detail');
        const toggleComplete = document.getElementById('toggle-complete');

        grid.addEventListener('click', (e) => {
            const cell = e.target.closest('.cal-grid__day');
            if (!cell) return;
            const id = cell.dataset.day;
            detail.style.display = 'block';
            detailId.textContent = id;
            detailIdUrl.textContent = id;
            detail.querySelector('.cal-detail__body p').style.display = 'none';
            toggleComplete.textContent = 'Ã‰tat initial';
        });

        closeDetail.addEventListener('click', () => { detail.style.display = 'none'; });

        toggleComplete.addEventListener('click', async () => {
            const btn = toggleComplete;
            btn.disabled = true;
            try {
                const res = await fetch('/api/tasks/999/complete', { method: 'POST' });
                const data = await res.json();
                if (res.ok) {
                    btn.textContent = data.message || 'TerminÃ©e';
                    btn.style.color = 'var(--state-success)';
                } else {
                    btn.textContent = 'Ã‰chec : ' + data.error?.message;
                    btn.style.color = 'var(--state-danger)';
                }
            } catch (e) {
                btn.textContent = 'Erreur rÃ©seau';
                btn.style.color = 'var(--state-danger)';
            } finally {
                btn.disabled = false;
            }
        });
    })();
</script>
</body>
</html>

