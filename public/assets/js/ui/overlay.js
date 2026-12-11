/**
 * StockMind AI — recouvrements : modales et tiroirs latéraux.
 *
 * Balisage attendu :
 *   <button data-overlay-open="modal-ajustement">Ajuster</button>
 *   …
 *   <div class="modal-scrim" id="modal-ajustement" hidden>
 *     <div class="modal modal--md" role="dialog" aria-modal="true"
 *          aria-labelledby="modal-ajustement-titre">
 *       <div class="modal__header">…</div>
 *       <div class="modal__body">…</div>
 *       <div class="modal__footer">
 *         <button data-overlay-close>Annuler</button>
 *       </div>
 *     </div>
 *   </div>
 *
 * Un tiroir suit exactement le même contrat, avec .drawer-scrim et .drawer.
 *
 * Règles appliquées :
 *   - le focus est déplacé dans le recouvrement, puis piégé à l'intérieur ;
 *   - Échap ferme, sauf si l'action est explicitement non annulable ;
 *   - le clic sur le voile ferme, sauf mention contraire ;
 *   - le focus revient sur l'élément d'origine à la fermeture ;
 *   - le défilement de la page est verrouillé, sans saut de mise en page.
 */

import { focusables, on, trapFocus } from '../core/dom.js';

let current = null;
let disposeTrap = null;
let previousOverflow = '';
let previousPadding = '';

/** Recouvrement actuellement affiché, ou null. */
export function activeOverlay() {
    return current;
}

/**
 * Ouvre un recouvrement.
 * @param {HTMLElement} scrim  Conteneur (voile) portant l'élément visuel.
 * @param {HTMLElement|null} trigger Élément à refocaliser à la fermeture.
 */
export function openOverlay(scrim, trigger = null) {
    if (scrim === null || current !== null) {
        return;
    }

    const panel = scrim.querySelector('.modal, .drawer') ?? scrim;

    scrim.hidden = false;
    current = {
        scrim,
        panel,
        trigger: trigger ?? (document.activeElement instanceof HTMLElement ? document.activeElement : null),
        dismissible: scrim.dataset.dismissible !== 'false',
    };

    // Verrouillage du défilement : la compensation de largeur évite le
    // décalage horizontal lorsque la barre de défilement disparaît.
    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
    previousOverflow = document.body.style.overflow;
    previousPadding = document.body.style.paddingRight;
    document.body.style.overflow = 'hidden';
    if (scrollbarWidth > 0) {
        document.body.style.paddingRight = `${scrollbarWidth}px`;
    }

    const target = panel.querySelector('[data-autofocus]') ?? focusables(panel)[0] ?? panel;
    if (target instanceof HTMLElement) {
        // Le délai laisse l'animation d'entrée démarrer avant la prise de focus.
        window.requestAnimationFrame(() => target.focus());
    }

    disposeTrap = trapFocus(panel);
}

/** Ferme le recouvrement courant et restaure l'état de la page. */
export function closeOverlay() {
    if (current === null) {
        return;
    }

    const { scrim, trigger } = current;
    current = null;

    if (typeof disposeTrap === 'function') {
        disposeTrap();
        disposeTrap = null;
    }

    scrim.hidden = true;
    document.body.style.overflow = previousOverflow;
    document.body.style.paddingRight = previousPadding;

    if (trigger instanceof HTMLElement && trigger.isConnected) {
        trigger.focus();
    }
}

/** Active la gestion des recouvrements déclarés dans le document. */
export function initOverlays(root = document) {
    const disposers = [];

    disposers.push(
        on(root, 'click', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            const opener = target.closest('[data-overlay-open]');
            if (opener !== null) {
                event.preventDefault();
                const id = opener.getAttribute('data-overlay-open');
                const scrim = id ? root.querySelector(`#${CSS.escape(id)}`) : null;
                if (scrim !== null) {
                    openOverlay(scrim, opener);
                }
                return;
            }

            const closer = target.closest('[data-overlay-close]');
            if (closer !== null) {
                event.preventDefault();
                closeOverlay();
            }
        })
    );

    // Clic sur le voile : ferme uniquement si le recouvrement l'autorise.
    disposers.push(
        on(root, 'click', (event) => {
            if (current === null) {
                return;
            }
            if (event.target === current.scrim && current.dismissible) {
                closeOverlay();
            }
        })
    );

    disposers.push(
        on(document, 'keydown', (event) => {
            if (event.key !== 'Escape' || current === null) {
                return;
            }
            if (!current.dismissible) {
                return;
            }
            event.preventDefault();
            closeOverlay();
        })
    );

    return () => {
        closeOverlay();
        disposers.forEach((dispose) => dispose());
    };
}
