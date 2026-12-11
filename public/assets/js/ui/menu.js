/**
 * StockMind AI — menus contextuels.
 *
 * Balisage attendu :
 *   <div class="menu-wrap">
 *     <button class="btn btn--icon" data-menu-trigger="menu-ligne-42"
 *             aria-haspopup="menu" aria-expanded="false">
 *       <svg class="icon"><use href="…/sprite.svg#i-more-horizontal"></use></svg>
 *       <span class="visually-hidden">Actions de la ligne</span>
 *     </button>
 *     <div class="menu menu--popover" id="menu-ligne-42" role="menu" hidden>
 *       <button class="menu__item" role="menuitem">Consulter</button>
 *     </div>
 *   </div>
 *
 * Comportement : un seul menu ouvert à la fois, fermeture au clic extérieur,
 * à Échap et à la tabulation, navigation par flèches, retour du focus sur le
 * déclencheur. Aucun déplacement du focus au survol.
 */

import { focusables, on, qsa } from '../core/dom.js';

let openState = null;

/** Ferme le menu ouvert, en rendant le focus à son déclencheur. */
export function closeMenu({ restoreFocus = true } = {}) {
    if (openState === null) {
        return;
    }

    const { menu, trigger } = openState;
    openState = null;

    menu.hidden = true;
    trigger.setAttribute('aria-expanded', 'false');

    if (restoreFocus && trigger.isConnected) {
        trigger.focus();
    }
}

/** Ouvre un menu et y place le focus sur le premier élément. */
export function openMenu(trigger, menu, { focusFirst = true } = {}) {
    closeMenu({ restoreFocus: false });

    menu.hidden = false;
    trigger.setAttribute('aria-expanded', 'true');
    openState = { menu, trigger };

    if (focusFirst) {
        const items = focusables(menu);
        if (items.length > 0) {
            items[0].focus();
        }
    }
}

/** Indique si un menu est actuellement ouvert. */
export function isMenuOpen() {
    return openState !== null;
}

/**
 * Active la gestion des menus sur un conteneur racine. Les lignes de tableau
 * recréées après un filtrage restent fonctionnelles (délégation d'événement).
 */
export function initMenus(root = document) {
    const disposers = [];

    const resolve = (trigger) => {
        const id = trigger.getAttribute('data-menu-trigger');
        return id ? root.querySelector(`#${CSS.escape(id)}`) : null;
    };

    disposers.push(
        on(root, 'click', (event) => {
            const trigger = event.target instanceof Element ? event.target.closest('[data-menu-trigger]') : null;

            if (trigger === null) {
                return;
            }

            event.preventDefault();
            const menu = resolve(trigger);
            if (menu === null) {
                return;
            }

            if (openState !== null && openState.menu === menu) {
                closeMenu();
                return;
            }

            openMenu(trigger, menu);
        })
    );

    // Un clic sur un élément de menu referme le menu après exécution de l'action.
    disposers.push(
        on(root, 'click', (event) => {
            if (openState === null) {
                return;
            }
            const item = event.target instanceof Element ? event.target.closest('[role="menuitem"]') : null;
            if (item !== null) {
                closeMenu({ restoreFocus: false });
            }
        })
    );

    disposers.push(
        on(document, 'click', (event) => {
            if (openState === null) {
                return;
            }
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            if (target.closest('[data-menu-trigger]') !== null || openState.menu.contains(target)) {
                return;
            }
            closeMenu({ restoreFocus: false });
        })
    );

    disposers.push(
        on(document, 'keydown', (event) => {
            if (openState === null) {
                return;
            }

            const { menu, trigger } = openState;

            switch (event.key) {
                case 'Escape':
                    event.preventDefault();
                    closeMenu();
                    break;

                case 'Tab':
                    closeMenu({ restoreFocus: false });
                    break;

                case 'ArrowDown':
                case 'ArrowUp':
                case 'Home':
                case 'End': {
                    const items = focusables(menu);
                    if (items.length === 0) {
                        break;
                    }
                    event.preventDefault();

                    const current = items.indexOf(document.activeElement);
                    let next;

                    if (event.key === 'Home') {
                        next = 0;
                    } else if (event.key === 'End') {
                        next = items.length - 1;
                    } else if (event.key === 'ArrowDown') {
                        next = current < 0 || current === items.length - 1 ? 0 : current + 1;
                    } else {
                        next = current <= 0 ? items.length - 1 : current - 1;
                    }

                    items[next].focus();
                    break;
                }

                default:
                    // Depuis le déclencheur, la flèche bas ouvre directement le menu.
                    if (event.key === 'ArrowDown' && document.activeElement === trigger) {
                        event.preventDefault();
                        openMenu(trigger, menu);
                    }
                    break;
            }
        })
    );

    // La perte de connexion du déclencheur (ligne supprimée) referme le menu.
    disposers.push(on(window, 'resize', () => closeMenu({ restoreFocus: false })));

    return () => {
        closeMenu({ restoreFocus: false });
        disposers.forEach((dispose) => dispose());
    };
}

/** Ferme tout menu ouvert lors d'un changement de vue. */
export function resetMenus() {
    qsa('[data-menu-trigger]').forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
    closeMenu({ restoreFocus: false });
}
