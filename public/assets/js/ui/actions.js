/**
 * StockMind AI — actions d'interface génériques.
 *
 * Fournit :
 *   - des notifications cohérentes (toast) ;
 *   - un petit client d'appel API (apiCall) ;
 *   - l'ouverture / fermeture des modales (.modal-scrim) ;
 *   - la gestion générique des boutons [data-api-action] ;
 *   - la délégation des boutons [data-modal-open] / [data-modal-close].
 *
 * Ce module s'initialise seul au chargement du DOM.
 */

import { get, post, put, del } from '../core/api.js';
import { toast } from './toast.js';

/** Notification positive ou informative. */
export function notify(title, variant = 'success', text = '') {
    toast({ title, text, variant });
}

/** Notification d'erreur à partir d'une erreur d'API. */
export function notifyError(err, title = 'Action impossible') {
    const message =
        typeof err === 'string'
            ? err
            : err && err.message
              ? String(err.message)
              : 'Une erreur est survenue. Réessayez.';
    toast({ title, text: message, variant: 'danger' });
}

/** Message texte renvoyé par une réponse d'API. */
export function responseMessage(res, fallback = 'Opération enregistrée.') {
    if (!res) return fallback;
    return res.message || (res.data && res.data.message) || (res.meta && res.meta.message) || fallback;
}

/** Appel API unifié. */
export function apiCall(method, path, body) {
    const m = String(method || 'GET').toUpperCase();
    if (m === 'GET') return get(path);
    if (m === 'DELETE') return del(path);
    if (m === 'PUT') return put(path, body ?? {});
    return post(path, body ?? {});
}

/* --------------------------------------------------------------------------
   Modales
   -------------------------------------------------------------------------- */

export function openModal(target) {
    const scrim = typeof target === 'string' ? document.getElementById(target) : target;
    if (!scrim) return null;
    scrim.hidden = false;
    document.body.style.overflow = 'hidden';
    const errorBox = scrim.querySelector('[data-modal-error]');
    if (errorBox) {
        errorBox.hidden = true;
        errorBox.textContent = '';
    }
    const focusable = scrim.querySelector(
        '[data-autofocus], input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled])'
    );
    if (focusable instanceof HTMLElement) {
        window.setTimeout(() => focusable.focus(), 40);
    }
    return scrim;
}

export function closeModal(target) {
    const start = typeof target === 'string' ? document.getElementById(target) : target;
    if (!start) return;
    const scrim = start.classList?.contains('modal-scrim') ? start : start.closest('.modal-scrim');
    if (!scrim) return;
    scrim.hidden = true;
    if (!document.querySelector('.modal-scrim:not([hidden])')) {
        document.body.style.overflow = '';
    }
}

export function modalError(modal, message) {
    const scrim = typeof modal === 'string' ? document.getElementById(modal) : modal;
    const box = scrim?.querySelector('[data-modal-error]');
    if (!box) return;
    if (message) {
        box.textContent = String(message);
        box.hidden = false;
    } else {
        box.textContent = '';
        box.hidden = true;
    }
}

/* --------------------------------------------------------------------------
   Boutons génériques
   -------------------------------------------------------------------------- */

async function runApiButton(btn) {
    const path = btn.dataset.apiAction;
    if (!path) return;
    const method = (btn.dataset.method || 'POST').toUpperCase();
    let body = {};
    if (btn.dataset.body) {
        try {
            body = JSON.parse(btn.dataset.body);
        } catch (e) {
            body = {};
        }
    }
    if (btn.dataset.confirm && !window.confirm(btn.dataset.confirm)) {
        return;
    }

    const previousLabel = btn.innerHTML;
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    try {
        const res = await apiCall(method, path, body);
        const msg = btn.dataset.success || responseMessage(res);
        notify(msg, 'success');
        if (btn.dataset.success === undefined && res && res.message) {
            // titre = message serveur ; déjà couvert par notify ci-dessus
        }
        if (btn.dataset.redirect) {
            window.setTimeout(() => {
                window.location.href = btn.dataset.redirect;
            }, 300);
            return;
        }
        if (btn.dataset.reload !== 'false') {
            window.setTimeout(() => window.location.reload(), 550);
        } else {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
        }
    } catch (err) {
        notifyError(err, btn.dataset.error || 'Action impossible');
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        if (btn.innerHTML !== previousLabel && btn.dataset.keepLabel !== 'true') {
            // le libellé n'a pas été modifié pendant l'appel
        }
    }
}

/* --------------------------------------------------------------------------
   Initialisation
   -------------------------------------------------------------------------- */

function initActions() {
    // Ouverture de modale
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const opener = target.closest('[data-modal-open]');
        if (opener) {
            event.preventDefault();
            openModal(opener.getAttribute('data-modal-open'));
            return;
        }

        const closer = target.closest('[data-modal-close]');
        if (closer) {
            event.preventDefault();
            closeModal(closer);
            return;
        }

        if (target.classList.contains('modal-scrim')) {
            closeModal(target);
            return;
        }

        const apiBtn = target.closest('[data-api-action]');
        if (apiBtn && !apiBtn.dataset.apiBound) {
            // Les actions spécifiques (data-api-skip) sont gérées par leur module.
            if (apiBtn.dataset.apiSkip === 'true') return;
            event.preventDefault();
            runApiButton(apiBtn);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const open = document.querySelector('.modal-scrim:not([hidden])');
        if (open) {
            event.preventDefault();
            closeModal(open);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initActions, { once: true });
} else {
    initActions();
}
