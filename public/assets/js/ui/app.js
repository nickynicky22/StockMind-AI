/**
 * StockMind AI — amorçage d'interface partagé.
 *
 * Chargé par le partial de navigation latérale : chaque écran authentifié
 * bénéficie ainsi du même comportement, sans dupliquer le code dans les vues.
 *
 * Rôles :
 *   - tiroir de navigation mobile (#menu-toggle + voile .app-scrim) ;
 *   - initialisation des menus contextuels (initMenus) ;
 *   - thème clair / sombre (initTheme) : préférence mémorisée, sinon
 *     prefers-color-scheme ; le bouton #theme-selector de la barre
 *     supérieure est câblé ici, une seule fois par page (le garde de theme.js
 *     protège contre les appels multiples).
 */

import { initMenus } from './menu.js';
import { initTheme } from './theme.js';

/** Ouvre ou referme le tiroir de navigation en mode mobile. */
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
            // Transition d'opacité : on affiche d'abord, puis on marque visible.
            requestAnimationFrame(() => {
                scrim.dataset.visible = 'true';
            });
        } else {
            scrim.dataset.visible = 'false';
            // Le voile reste affiché le temps de la transition d'opacité
            // (le voile [hidden] ne peut pas s'estomper), puis il disparaît.
            scrimTimer = setTimeout(() => {
                scrim.hidden = true;
                scrimTimer = null;
            }, 350);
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

    // Au passage en mode large, le tiroir redevient une colonne permanente :
    // il ne doit pas rester dans un état « ouvert » périméme.
    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (event.matches && isOpen()) {
            setDrawer(false);
        }
    });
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

function initApp() {
    initSidebarDrawer();
    initMenus(document);
    initTheme();
    initGlobalSearch();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp, { once: true });
} else {
    initApp();
}
