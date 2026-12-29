<?php
/**
 * Calendrier des événements réels (journal events).
 * Navigation mensuelle, sélection d’un jour et détail des événements en JS.
 */
$state  = $state ?? 'data';
$events = $events ?? [];
$stats  = $stats ?? [];

$eventsPourJs = array_map(static function (array $e): array {
    return [
        'id' => (int) ($e['id'] ?? 0),
        'type' => (string) ($e['event_type'] ?? ''),
        'title' => (string) ($e['title'] ?? 'Événement'),
        'severity' => strtoupper((string) ($e['severity'] ?? 'INFO')),
        'at' => (string) ($e['occurred_at'] ?? ''),
    ];
}, $events);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Calendrier — StockMind AI</title>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Calendrier'; include __DIR__ . '/partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Activité</span>
                        <h1 class="page-head__title">Calendrier des événements</h1>
                        <p class="page-head__desc">Visualisez jour par jour les événements réels enregistrés par la plateforme : alertes, commandes, réceptions, inventaires.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/alerts">Centre d’alertes</a>
                        <?php if (\App\Core\Rbac::can('events.view')): ?>
                            <a class="btn btn--primary btn--sm" href="/events">Tous les événements</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — redirection…</div>
                    <script>window.location.href = '/login';</script>
                <?php else: ?>

                <div class="cal-layout">
                    <section class="card cal-card" aria-label="Calendrier mensuel">
                        <div class="cal-toolbar">
                            <div class="cluster" style="gap: 6px;">
                                <button class="topbar-toggle" type="button" id="cal-prev" aria-label="Mois précédent" title="Mois précédent">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                                </button>
                                <button class="topbar-toggle" type="button" id="cal-next" aria-label="Mois suivant" title="Mois suivant">
                                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                                </button>
                                <h2 class="cal-month" id="cal-month" aria-live="polite">—</h2>
                            </div>
                            <button class="btn btn--sm btn--secondary" type="button" id="cal-today">Aujourd’hui</button>
                        </div>
                        <div class="cal-grid" id="cal-dow" aria-hidden="true"></div>
                        <div class="cal-grid" id="cal-grid" role="grid" aria-label="Jours du mois"></div>
                        <div class="flex items-center gap-12 mt-16" style="flex-wrap: wrap; font-size: 11.5px; color: var(--text-3);">
                            <span class="flex items-center gap-8"><span class="cal-dot"></span> Événement</span>
                            <span class="flex items-center gap-8"><span class="cal-dot cal-dot--critical"></span> Critique</span>
                            <span class="flex items-center gap-8"><span class="cal-dot cal-dot--high"></span> Haute priorité</span>
                        </div>
                    </section>

                    <aside class="cal-side">
                        <section class="card cal-card">
                            <div class="panel__header" style="padding: 0 0 12px; border-bottom: 1px solid var(--border-subtle); margin-bottom: 12px;">
                                <h2 class="card__title" id="cal-day-title">Événements du jour</h2>
                            </div>
                            <ul class="cal-events" id="cal-events" aria-live="polite"></ul>
                        </section>
                        <section class="card cal-card">
                            <h2 class="card__title mb-12">Activité récente</h2>
                            <div class="stack stack--tight" id="cal-stats"></div>
                        </section>
                    </aside>
                </div>

                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<script>window.__SM_EVENTS__ = <?php echo json_encode($eventsPourJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script type="module">
    const events = Array.isArray(window.__SM_EVENTS__) ? window.__SM_EVENTS__ : [];
    const byDay = new Map();
    for (const ev of events) {
        const day = String(ev.at || '').slice(0, 10);
        if (!day) continue;
        if (!byDay.has(day)) byDay.set(day, []);
        byDay.get(day).push(ev);
    }
    for (const list of byDay.values()) {
        list.sort((a, b) => String(a.at).localeCompare(String(b.at)));
    }

    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const today = new Date();
    const todayIso = iso(today);
    const firstEventDay = events.length ? String(events[0].at || '').slice(0, 10) : '';
    const initialDay = byDay.has(todayIso) ? todayIso : (byDay.has(firstEventDay) ? firstEventDay : todayIso);

    let current = new Date(today.getFullYear(), today.getMonth(), 1);
    let selected = initialDay;

    const monthLabel = document.getElementById('cal-month');
    const grid = document.getElementById('cal-grid');
    const dow = document.getElementById('cal-dow');
    const dayTitle = document.getElementById('cal-day-title');
    const listEl = document.getElementById('cal-events');
    const statsEl = document.getElementById('cal-stats');

    const formatLong = (isoDay) => {
        const [y, m, d] = isoDay.split('-').map(Number);
        return new Date(y, m - 1, d).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    };

    const sevClass = (sev) => {
        if (sev === 'CRITICAL') return 'critical';
        if (sev === 'HIGH') return 'high';
        if (sev === 'INFO' || sev === 'LOW') return 'info';
        return '';
    };

    if (dow) {
        ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'].forEach((j) => {
            const c = document.createElement('div');
            c.className = 'cal-dow';
            c.textContent = j;
            dow.appendChild(c);
        });
    }

    function renderDayList() {
        if (!listEl) return;
        listEl.replaceChildren();
        const dayEvents = byDay.get(selected) || [];
        if (dayTitle) {
            const label = selected === todayIso ? 'Aujourd’hui' : formatLong(selected);
            dayTitle.textContent = label.charAt(0).toUpperCase() + label.slice(1);
        }
        if (dayEvents.length === 0) {
            const li = document.createElement('li');
            li.className = 'field__hint';
            li.style.padding = '8px 0';
            li.textContent = 'Aucun événement enregistré ce jour.';
            listEl.appendChild(li);
            return;
        }
        for (const ev of dayEvents) {
            const li = document.createElement('li');
            li.className = 'cal-event';
            const dot = document.createElement('span');
            dot.className = 'cal-event__dot' + (sevClass(ev.severity) ? ' cal-event__dot--' + sevClass(ev.severity) : '');
            const body = document.createElement('div');
            body.className = 'cal-event__body';
            const title = document.createElement('div');
            title.className = 'cal-event__title';
            title.textContent = ev.title;
            const meta = document.createElement('div');
            meta.className = 'cal-event__meta';
            const type = document.createElement('span');
            type.className = 'badge badge--neutral badge--sm';
            type.textContent = String(ev.type || 'ÉVÉNEMENT').replace(/_/g, ' ');
            meta.appendChild(type);
            body.append(title, meta);
            const time = document.createElement('span');
            time.className = 'cal-event__time';
            time.textContent = String(ev.at || '').slice(11, 16);
            li.append(dot, body, time);
            listEl.appendChild(li);
        }
    }

    function renderStats() {
        if (!statsEl) return;
        statsEl.replaceChildren();
        const total = events.length;
        const crit = events.filter((e) => e.severity === 'CRITICAL').length;
        const high = events.filter((e) => e.severity === 'HIGH').length;
        const info = total - crit - high;
        const rows = [
            ['Événements chargés', total],
            ['Critiques', crit],
            ['Haute priorité', high],
            ['Autres', info],
        ];
        for (const [label, val] of rows) {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between';
            row.style.cssText = 'padding: 8px 0; border-bottom: 1px solid var(--border-subtle); font-size: 13px;';
            const l = document.createElement('span');
            l.className = 'text-2';
            l.textContent = label;
            const v = document.createElement('strong');
            v.textContent = String(val);
            row.append(l, v);
            statsEl.appendChild(row);
        }
        if (events.length === 0) {
            const p = document.createElement('p');
            p.className = 'field__hint';
            p.textContent = 'Aucun événement enregistré pour le moment.';
            statsEl.appendChild(p);
        }
    }

    function renderGrid() {
        if (!grid) return;
        const year = current.getFullYear();
        const month = current.getMonth();
        if (monthLabel) {
            const label = current.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
            monthLabel.textContent = label.charAt(0).toUpperCase() + label.slice(1);
        }
        grid.replaceChildren();

        const first = new Date(year, month, 1);
        const startOffset = (first.getDay() + 6) % 7; // lundi = 0
        const start = new Date(year, month, 1 - startOffset);

        for (let i = 0; i < 42; i++) {
            const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
            const key = iso(d);
            const evs = byDay.get(key) || [];
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cal-day';
            if (d.getMonth() !== month) btn.classList.add('is-outside');
            if (key === todayIso) btn.classList.add('is-today');
            if (key === selected) btn.classList.add('is-selected');
            btn.dataset.date = key;
            btn.setAttribute('aria-label', `${formatLong(key)} — ${evs.length} événement(s)`);

            const num = document.createElement('span');
            num.className = 'cal-day__num';
            num.textContent = String(d.getDate());
            btn.appendChild(num);

            if (evs.length > 0) {
                const dots = document.createElement('span');
                dots.className = 'cal-day__dots';
                evs.slice(0, 3).forEach((ev) => {
                    const dot = document.createElement('span');
                    dot.className = 'cal-dot' + (sevClass(ev.severity) ? ' cal-dot--' + sevClass(ev.severity) : '');
                    dots.appendChild(dot);
                });
                btn.appendChild(dots);
                if (evs.length > 3) {
                    const count = document.createElement('span');
                    count.className = 'cal-day__count';
                    count.textContent = String(evs.length);
                    btn.appendChild(count);
                }
            }

            btn.addEventListener('click', () => {
                selected = key;
                if (d.getMonth() !== month) {
                    current = new Date(d.getFullYear(), d.getMonth(), 1);
                }
                renderGrid();
                renderDayList();
            });
            grid.appendChild(btn);
        }
    }

    document.getElementById('cal-prev')?.addEventListener('click', () => {
        current = new Date(current.getFullYear(), current.getMonth() - 1, 1);
        renderGrid();
    });
    document.getElementById('cal-next')?.addEventListener('click', () => {
        current = new Date(current.getFullYear(), current.getMonth() + 1, 1);
        renderGrid();
    });
    document.getElementById('cal-today')?.addEventListener('click', () => {
        current = new Date(today.getFullYear(), today.getMonth(), 1);
        selected = todayIso;
        renderGrid();
        renderDayList();
    });

    renderGrid();
    renderDayList();
    renderStats();
</script>
</body>
</html>
