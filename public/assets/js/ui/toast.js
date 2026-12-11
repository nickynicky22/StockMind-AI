/**
 * StockMind AI — notifications temporaires (toasts).
 *
 * Règles appliquées :
 *   - la zone est annoncée aux technologies d'assistance (aria-live) ;
 *   - une erreur ou un échec d'action reste affiché plus longtemps et n'est
 *     jamais annoncé de façon polie : il est urgent ;
 *   - le compte à rebours est suspendu au survol et à la prise de focus, pour
 *     laisser le temps de lire ou d'annuler ;
 *   - le nombre de notifications simultanées est borné : au-delà, la plus
 *     ancienne est retirée pour ne pas envahir l'écran ;
 *   - une action peut être proposée (« Annuler ») sans jamais être exécutée
 *     automatiquement.
 */

import { el, on, uid } from '../core/dom.js';
import { icon } from './icons.js';

const MAX_VISIBLE = 4;

const ICONS = {
    success: 'circle-check',
    danger: 'circle-alert',
    warning: 'alert-triangle',
    info: 'info',
};

const DEFAULT_TIMEOUT = {
    success: 5000,
    info: 6000,
    warning: 9000,
    danger: 0, // une erreur ne disparaît pas toute seule
};

let region = null;
const live = new Map();

/** Crée la zone de notifications si elle n'existe pas encore. */
function ensureRegion() {
    if (region !== null && region.isConnected) {
        return region;
    }

    region = document.querySelector('.toast-region');
    if (region === null) {
        region = el('div', {
            class: 'toast-region',
            role: 'region',
            'aria-label': 'Notifications',
        });
        document.body.append(region);
    }

    return region;
}

/**
 * Affiche une notification.
 *
 * @param {object} options
 * @param {string} options.title    Intitulé court et factuel.
 * @param {string} [options.text]   Détail utile.
 * @param {string} [options.variant] success | info | warning | danger
 * @param {number} [options.timeout] Durée en ms, 0 pour un affichage permanent.
 * @param {Array}  [options.actions] Boutons {label, onClick, variant}.
 * @param {string} [options.key]    Identifiant de déduplication.
 * @returns {() => void} Fonction de fermeture.
 */
export function toast(options = {}) {
    const {
        title = '',
        text = '',
        variant = 'info',
        timeout = DEFAULT_TIMEOUT[variant] ?? 6000,
        actions = [],
        key = null,
    } = options;

    const host = ensureRegion();

    // Déduplication : une même alerte répétée ne s'empile pas.
    if (key !== null && live.has(key)) {
        live.get(key).remove();
        live.delete(key);
    }

    const node = el('div', {
        class: `toast toast--${variant}`,
        role: variant === 'danger' ? 'alert' : 'status',
        'aria-live': variant === 'danger' ? 'assertive' : 'polite',
    });

    node.append(icon(ICONS[variant] ?? 'info', { className: 'toast__icon' }));

    const content = el('div', { class: 'toast__content' });
    if (title !== '') {
        content.append(el('div', { class: 'toast__title', text: title }));
    }
    if (text !== '') {
        content.append(el('div', { class: 'toast__text', text }));
    }

    if (actions.length > 0) {
        const actionBar = el('div', { class: 'toast__actions' });
        actions.forEach((action) => {
            actionBar.append(
                el('button', {
                    type: 'button',
                    class: `btn btn--sm ${action.variant === 'primary' ? 'btn--primary' : 'btn--secondary'}`,
                    text: action.label,
                    onClick: () => {
                        if (typeof action.onClick === 'function') {
                            action.onClick();
                        }
                        remove();
                    },
                })
            );
        });
        content.append(actionBar);
    }

    node.append(content);

    const closeButton = el('button', {
        type: 'button',
        class: 'btn btn--icon btn--sm btn--ghost toast__close',
        'aria-label': 'Fermer la notification',
        onClick: () => remove(),
    });
    closeButton.append(icon('x', { className: 'icon--sm' }));
    node.append(closeButton);

    host.append(node);

    // Bornage du nombre de notifications simultanées.
    const visible = Array.from(host.children);
    if (visible.length > MAX_VISIBLE) {
        visible.slice(0, visible.length - MAX_VISIBLE).forEach((extra) => extra.remove());
    }

    let timer = null;
    let remaining = timeout;
    let startedAt = 0;

    const start = () => {
        if (timeout === 0 || remaining <= 0) {
            return;
        }
        startedAt = Date.now();
        timer = window.setTimeout(remove, remaining);
    };

    const pause = () => {
        if (timer === null) {
            return;
        }
        window.clearTimeout(timer);
        timer = null;
        remaining -= Date.now() - startedAt;
    };

    function remove() {
        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }
        if (key !== null) {
            live.delete(key);
        }
        node.remove();
    }

    on(node, 'mouseenter', pause);
    on(node, 'focusin', pause);
    on(node, 'mouseleave', start);
    on(node, 'focusout', start);

    start();

    if (key !== null) {
        live.set(key, node);
    }

    return remove;
}

/** Ferme toutes les notifications affichées. */
export function clearToasts() {
    const host = document.querySelector('.toast-region');
    if (host !== null) {
        host.replaceChildren();
    }
    live.clear();
}

export { uid };
