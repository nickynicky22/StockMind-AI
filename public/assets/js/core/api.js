/**
 * StockMind AI — client API HTTP.
 *
 * Point d'entrée unique pour toutes les appels AJAX côté frontend.
 * Gère les 5 cas d'erreur standards de l'API :
 *
 *   401  UNAUTHENTICATED — session expirée      → déclenche la redirection vers /login
 *   403  FORBIDDEN        — permission manquante → notif + exposition d'un message sécurisé
 *   409  CONFLICT         — conflit métier       → notif et balise d'état activée
 *   409  PASSWORD_CHANGE_REQUIRED — mot de passe provisoire → redirection /settings/password
 *   419  CSRF_INVALID     — jeton ou en-tête absent → notif, rechargement de la page
 *   422  VALIDATION_ERROR → données invalides    → tableau des champs en erreur
 *   500  SERVER_ERROR      → serveur en panne     → notif + bouton reload
 *
 * Usage :
 *   import { api, withAuth } from '/assets/js/core/api.js';
 *
 *   const data = await api.get('/api/auth/me');
 *   const result = await api.post('/api/stock/adjust', { qty: 10 });
 */

const API_BASE = '/api/';
const TIMEOUT = 30_000;

/**
 * Jeton CSRF de la session courante.
 *
 * L'API accepte le jeton via l'en-tête X-CSRF-Token (ou le champ _csrf) pour
 * toute requête mutante. Le jeton est publié par la connexion, /api/auth/me
 * et la balise <meta name="csrf-token"> posée par les pages.
 */
let csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || null;

/** Mémorise le jeton CSRF reçu du serveur. */
export function setCsrfToken(token) {
    if (typeof token === 'string' && token !== '') {
        csrfToken = token;
    }
}

/** Jeton CSRF courant (null si inconnu). */
export function getCsrfToken() {
    return csrfToken;
}

const ERROR_CASES = {
    UNAUTHENTICATED: {
        code: 401,
        message: 'Session expirée. Vous allez être redirigé vers la page de connexion.',
        action: () => {
            window.location.href = '/login';
        },
    },
    FORBIDDEN: {
        code: 403,
        message: "Vous n'avez pas la permission d'accéder à cette ressource.",
        action: () => {
            // Le refus est signalé par l'appelant : aucune fonction globale
            // n'est supposée exister dans le socle.
        },
    },
    CONFLICT: {
        code: 409,
        message: "Conflit métier. L'opération a été annulée.",
        action: () => {
            // Le conflit est signalé par l'appelant.
        },
    },
    PASSWORD_CHANGE_REQUIRED: {
        code: 409,
        message: 'Vous devez définir un nouveau mot de passe avant de poursuivre.',
        action: () => {
            window.location.href = '/settings/password';
        },
    },
    CSRF_INVALID: {
        code: 419,
        message: 'Votre session a expiré ou la requête a été rejetée. Rechargez la page.',
        action: () => {
            // L'appelant signale le rejet CSRF et propose de recharger.
        },
    },
    VALIDATION_ERROR: {
        code: 422,
        message: 'Les données fournies sont invalides.',
        action: (payload) => {
            const fields = payload?.error?.details;
            if (!fields) return;
            Object.entries(fields).forEach(([field, messages]) => {
                const texte = Array.isArray(messages) ? messages.join(' ') : String(messages);
                document.querySelectorAll(`[name="${CSS.escape(field)}"]`).forEach((el) => {
                    el.classList.add('invalid');
                    el.setAttribute('aria-invalid', 'true');
                    el.title = texte;
                });
            });
        },
    },
    SERVER_ERROR: {
        code: 500,
        message: "Une erreur interne est survenue. L'incident a été journalisé.",
        action: () => {
            setTimeout(() => {
                location.reload();
            }, 3000);
        },
    },
};

/**
 * Réalise une requête fetch avec gestion uniforme des erreurs.
 *
 * @param {string} method      Méthode HTTP
 * @param {string} path        Chemin d'accès (sans le préfixe /api/)
 * @param {object} [options]   Options fetch (body, headers, …)
 * @returns {Promise<object>}  Réponse JSON normalisée { success, data, error? }
 */
async function request(method, path, options = {}) {
    const url = API_BASE + String(path).replace(/^\/+/, '');
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), TIMEOUT);

    // Toute requête mutante porte le jeton CSRF de la session, en plus de
    // l'en-tête X-Requested-With exigé par le routeur pour les appels d'API.
    const methodUpper = String(method).toUpperCase();
    const mutante = ['POST', 'PUT', 'PATCH', 'DELETE'].includes(methodUpper);
    const csrfHeaders = mutante && csrfToken ? { 'X-CSRF-Token': csrfToken } : {};

    // Seul l'appel réseau est protégé par ce try : les erreurs d'API levées
    // plus bas (422, 403, 409…) doivent remonter telles quelles à l'appelant,
    // sans être transformées en erreur réseau — sinon le message et le détail
    // par champ seraient perdus.
    let res;
    try {
        res = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json; charset=utf-8',
                'X-Requested-With': 'XMLHttpRequest',
                ...csrfHeaders,
                ...options.headers,
            },
            credentials: 'include', // cookie de session HttpOnly
            body: options.body !== undefined ? JSON.stringify(options.body) : null,
            signal: controller.signal,
        });
    } catch (err) {
        clearTimeout(timer);

        // Timeout ou abort
        if (err.name === 'AbortError') {
            throw { code: 'TIMEOUT', message: "La requête a dépassé le délai d'attente." };
        }

        // Réseau / serveur
        throw { code: 'NETWORK_ERROR', message: 'Impossible de contacter le serveur.' };
    }

    clearTimeout(timer);

    const text = await res.text();
    let data;
    try {
        data = text ? JSON.parse(text) : {};
    } catch {
        data = { success: false, error: { code: 'INVALID_JSON' } };
    }

    // 5 cas d'erreur gérés par la couche d'application
    if (!res.ok) {
        const known = ERROR_CASES[data.error?.code];
        if (known) {
            const handled = known.action(data);
            if (handled === false) return data.error;
        }

        throw {
            code: data.error?.code ?? known?.code ?? 'HTTP_ERROR',
            status: res.status,
            message: data.error?.message ?? known?.message ?? 'La requête a échoué.',
            details: data.error?.details,
        };
    }

    return data;
}

/** Requête GET. */
export async function get(path, options) {
    return request('GET', path, options);
}

/** Requête POST. */
export async function post(path, body, options) {
    return request('POST', path, { body, ...options });
}

/** Requête PUT. */
export async function put(path, body, options) {
    return request('PUT', path, { body, ...options });
}

/** Requête DELETE. */
export async function del(path, options) {
    return request('DELETE', path, options);
}

/**
 * Enveloppe : ajoute le jeton CSRF si l'utilisateur est authentifié.
 * Idéal pour les requêtes non-API.
 */
export async function withAuth(method, path, payload, onUnauthorized) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const params = { ...payload };
    if (csrf) params._csrf = csrf;

    const options = { body: params };
    if (method === 'GET' || method === 'DELETE') options.body = undefined;

    try {
        return await request(method, path, options);
    } catch (err) {
        if (err.code === 'UNAUTHENTICATED' && onUnauthorized) {
            onUnauthorized();
        }
        throw err;
    }
}
