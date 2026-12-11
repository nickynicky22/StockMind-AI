/**
 * StockMind AI — barres d'onglets.
 *
 * Balisage attendu :
 *   <div class="tabs" role="tablist" aria-label="Sections">
 *     <button class="tab" role="tab" id="tab-1" aria-controls="panel-1"
 *             aria-selected="true" tabindex="0">Synthèse</button>
 *     <button class="tab" role="tab" id="tab-2" aria-controls="panel-2"
 *             aria-selected="false" tabindex="-1">Mouvements</button>
 *   </div>
 *   <div class="tab-panel" role="tabpanel" id="panel-1" aria-labelledby="tab-1">…</div>
 *   <div class="tab-panel" role="tabpanel" id="panel-2" aria-labelledby="tab-2" hidden>…</div>
 *
 * Navigation : flèches gauche/droite avec bouclage, Origine et Fin, un seul
 * onglet atteignable à la tabulation (tabindex mobile).
 */

import { on, qsa } from '../core/dom.js';

/** Active un onglet et affiche le panneau correspondant. */
export function selectTab(tab, { focus = true } = {}) {
    const list = tab.closest('[role="tablist"]');
    if (list === null) {
        return;
    }

    qsa('[role="tab"]', list).forEach((candidate) => {
        const selected = candidate === tab;
        candidate.setAttribute('aria-selected', selected ? 'true' : 'false');
        candidate.setAttribute('tabindex', selected ? '0' : '-1');

        const panelId = candidate.getAttribute('aria-controls');
        const panel = panelId ? document.getElementById(panelId) : null;
        if (panel !== null) {
            panel.hidden = !selected;
        }
    });

    if (focus) {
        tab.focus();
    }
}

/** Active la gestion des onglets présents dans le conteneur. */
export function initTabs(root = document) {
    const disposers = [];

    disposers.push(
        on(root, 'click', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            const tab = target.closest('[role="tab"]');
            if (tab !== null) {
                event.preventDefault();
                selectTab(tab, { focus: false });
            }
        })
    );

    disposers.push(
        on(root, 'keydown', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            const tab = target.closest('[role="tab"]');
            if (tab === null) {
                return;
            }

            const list = tab.closest('[role="tablist"]');
            const tabs = list === null ? [] : qsa('[role="tab"]', list);
            const index = tabs.indexOf(tab);

            if (tabs.length === 0) {
                return;
            }

            let next;

            switch (event.key) {
                case 'ArrowRight':
                    next = tabs[(index + 1) % tabs.length];
                    break;
                case 'ArrowLeft':
                    next = tabs[(index - 1 + tabs.length) % tabs.length];
                    break;
                case 'Home':
                    next = tabs[0];
                    break;
                case 'End':
                    next = tabs[tabs.length - 1];
                    break;
                default:
                    return;
            }

            event.preventDefault();
            selectTab(next);
        })
    );

    return () => disposers.forEach((dispose) => dispose());
}
