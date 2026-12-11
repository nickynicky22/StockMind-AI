/**
 * StockMind AI — utilitaires DOM partagés.
 *
 * Aucune dépendance externe. Ces fonctions sont volontairement petites et
 * sans effet de bord : elles ne modifient jamais le document par elles-mêmes.
 */

/** Sélecteur d'un seul élément. */
export const qs = (selector, root = document) => root.querySelector(selector);

/** Sélecteur de tous les éléments, retourné sous forme de tableau. */
export const qsa = (selector, root = document) => Array.from(root.querySelectorAll(selector));

/**
 * Abonne un gestionnaire et retourne sa fonction de désabonnement.
 * Évite les gestionnaires orphelins lors du démontage d'une vue.
 */
export function on(target, type, handler, options = {}) {
    target.addEventListener(type, handler, options);
    return () => target.removeEventListener(type, handler, options);
}

/**
 * Délégation d'événement : un seul gestionnaire pour toute une liste,
 * y compris les lignes ajoutées après coup.
 */
export function delegate(root, type, selector, handler) {
    return on(root, type, (event) => {
        const target = event.target instanceof Element ? event.target.closest(selector) : null;
        if (target && root.contains(target)) {
            handler(event, target);
        }
    });
}

/** Compteur interne pour produire des identifiants uniques. */
let uidCounter = 0;

/** Identifiant unique utilisable dans le DOM (liaisons aria-*). */
export function uid(prefix = 'sm') {
    uidCounter += 1;
    return `${prefix}-${uidCounter}`;
}

/** Éléments focalisables visibles d'un conteneur. */
export const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export function focusables(root) {
    return qsa(FOCUSABLE, root).filter((el) => {
        if (el.hasAttribute('hidden') || el.getAttribute('aria-hidden') === 'true') {
            return false;
        }
        // Un élément sans boîte de rendu n'est pas atteignable au clavier.
        return el.offsetWidth > 0 || el.offsetHeight > 0 || el === document.activeElement;
    });
}

/**
 * Piège le focus à l'intérieur d'un conteneur (modale, tiroir).
 * Retourne la fonction de nettoyage.
 */
export function trapFocus(container) {
    const handleKeydown = (event) => {
        if (event.key !== 'Tab') {
            return;
        }

        const items = focusables(container);
        if (items.length === 0) {
            event.preventDefault();
            return;
        }

        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;

        if (event.shiftKey && (active === first || !container.contains(active))) {
            event.preventDefault();
            last.focus();
            return;
        }

        if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    };

    container.addEventListener('keydown', handleKeydown);
    return () => container.removeEventListener('keydown', handleKeydown);
}

/** Diffère l'exécution jusqu'à ce que l'activité soit retombée. */
export function debounce(fn, wait = 250) {
    let timer = null;
    return (...args) => {
        if (timer !== null) {
            clearTimeout(timer);
        }
        timer = setTimeout(() => {
            timer = null;
            fn(...args);
        }, wait);
    };
}

/** Borne une valeur numérique. */
export function clamp(value, min, max) {
    return Math.min(Math.max(value, min), max);
}

/**
 * Échappe une chaîne destinée à être insérée dans du HTML.
 *
 * Règle absolue de la plateforme : toute donnée venant de l'API et injectée
 * dans le document passe par cette fonction. Les données métier contiennent
 * des désignations saisies par des utilisateurs.
 */
export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Remplit un élément avec du texte, sans jamais interpréter de HTML.
 * Préférable à innerHTML pour toute donnée métier.
 */
export function setText(el, value) {
    if (el) {
        el.textContent = String(value ?? '');
    }
}

/** Vide un élément de ses enfants. */
export function clear(el) {
    while (el && el.firstChild) {
        el.removeChild(el.firstChild);
    }
}

/** Raccourci de création d'élément. */
export function el(tag, attributes = {}, children = []) {
    const node = document.createElement(tag);

    for (const [key, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || value === false) {
            continue;
        }
        if (key === 'class') {
            node.className = value;
        } else if (key === 'dataset') {
            Object.assign(node.dataset, value);
        } else if (key === 'text') {
            node.textContent = String(value);
        } else if (key.startsWith('on') && typeof value === 'function') {
            node.addEventListener(key.slice(2).toLowerCase(), value);
        } else {
            node.setAttribute(key, String(value));
        }
    }

    for (const child of [].concat(children)) {
        if (child === null || child === undefined) {
            continue;
        }
        node.append(child instanceof Node ? child : document.createTextNode(String(child)));
    }

    return node;
}

/** Vrai si l'utilisateur préfère réduire les animations. */
export function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}
