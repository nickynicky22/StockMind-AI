/**
 * StockMind AI — amorçage d'interface partagé.
 *
 * Rôles :
 *   - tiroir de navigation mobile (#menu-toggle + voile .app-scrim) ;
 *   - réduction / extension du menu latéral sur poste de travail (#sidebar-toggle),
 *     préférence conservée dans localStorage ;
 *   - menus contextuels (initMenus) ;
 *   - thème clair / sombre (initTheme) ;
 *   - déconnexion réelle (POST /api/auth/logout) pour tout [data-logout].
 */

import { initMenus } from './menu.js';
import { initTheme } from './theme.js';

let scrimTimer = null;

function setDrawer(open) {
    const scrim = document.querySelector('[data-sidebar-close]');

    document.body.dataset.sidebarOpen = open ? 'true' : 'false';

    if (scrim) {
        if (scrimTimer !== null) {
            clearTimeout(scrimTimer);
            scrimTimer = null;
        }

        if (open) {
            scrim.hidden = false;
            requestAnimationFrame(() => {
                scrim.dataset.visible = 'true';
            });
        } else {
            scrim.dataset.visible = 'false';
            scrimTimer = setTimeout(() => {
                scrim.hidden = true;
                scrimTimer = null;
            }, 300);
        }
    }

    const toggle = document.getElementById('menu-toggle');
    if (toggle) {
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? 'Fermer la navigation' : 'Ouvrir la navigation');
    }
}

function initSidebarDrawer() {
    const toggle = document.getElementById('menu-toggle');
    const isOpen = () => document.body.dataset.sidebarOpen === 'true';

    if (toggle) {
        toggle.setAttribute('aria-controls', 'app-sidebar');
        toggle.setAttribute('aria-expanded', isOpen() ? 'true' : 'false');
        toggle.addEventListener('click', () => setDrawer(!isOpen()));
    }

    document.addEventListener('click', (event) => {
        const closer = event.target instanceof Element ? event.target.closest('[data-sidebar-close]') : null;
        if (closer !== null && isOpen()) {
            setDrawer(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            setDrawer(false);
            toggle?.focus();
        }
    });

    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (event.matches && isOpen()) {
            setDrawer(false);
        }
    });
}

/** Réduction / extension du menu latéral (poste de travail). */
function initSidebarCollapse() {
    const app = document.querySelector('.app');
    const toggle = document.getElementById('sidebar-toggle');
    if (!app) {
        return;
    }

    const apply = (compact) => {
        app.dataset.sidebar = compact ? 'compact' : 'expanded';
        if (toggle) {
            toggle.setAttribute('aria-expanded', compact ? 'false' : 'true');
            toggle.setAttribute('title', compact ? 'Agrandir le menu' : 'Réduire le menu');
        }
    };

    let compact = false;
    try {
        compact = localStorage.getItem('sidebar') === 'compact';
    } catch (e) {
        compact = false;
    }
    apply(compact);

    if (toggle) {
        toggle.addEventListener('click', () => {
            compact = app.dataset.sidebar !== 'compact';
            apply(compact);
            try {
                localStorage.setItem('sidebar', compact ? 'compact' : 'expanded');
            } catch (e) {
                // préférence non mémorisée : l'état reste valable pour la page
            }
        });
    }
}

/** Raccourci clavier de la recherche globale (Ctrl+K ou Cmd+K). */
function initGlobalSearch() {
    const input = document.getElementById('global-search');
    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            input.focus();
            input.select();
        }
    });
}

/** Déconnexion réelle : invalide la session serveur puis revient à /login. */
function initLogout() {
    document.addEventListener('click', async (event) => {
        const btn = event.target instanceof Element ? event.target.closest('[data-logout]') : null;
        if (!btn) {
            return;
        }
        event.preventDefault();
        if (btn.dataset.busy === '1') {
            return;
        }
        btn.dataset.busy = '1';
        try {
            await fetch('/api/auth/logout', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'include',
            });
        } catch (e) {
            // même si l'appel échoue, on repart vers la page de connexion
        }
        window.location.href = '/login';
    });
}

function initApp() {
    initSidebarDrawer();
    initSidebarCollapse();
    initMenus(document);
    initTheme();
    initGlobalSearch();
    initLogout();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp, { once: true });
} else {
    initApp();
}
