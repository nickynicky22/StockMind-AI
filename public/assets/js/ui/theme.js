/**
 * StockMind AI — commutateur de thème (clair / sombre).
 *
 * Seuil de priorité :
 *   1. Préférence explicite dans localStorage (`theme` = `light`|`dark`)
 *   2. Thème clair par défaut
 *
 * Le thème est appliqué via [data-theme="dark"] sur <html> (tokens.css).
 * Le bouton #theme-selector conserve ses icônes SVG : on ne remplace jamais
 * son contenu, on met seulement à jour ses attributs d'accessibilité.
 */

const STORAGE_KEY = 'theme';

/** Retourne le thème actuellement demandé (sans relecture du DOM). */
export function getRequestedTheme() {
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored === 'light' || stored === 'dark') {
        return stored;
    }
    return 'light';
}

/** Applique le thème sur <html> et sur toute la page. */
export function applyTheme(theme) {
    const root = document.documentElement;
    const isDarkTheme = theme === 'dark';

    root.dataset.theme = isDarkTheme ? 'dark' : 'light';
    root.style.colorScheme = isDarkTheme ? 'dark' : 'light';

    document.body.classList.toggle('dark-mode', isDarkTheme);
    document.body.classList.toggle('light-mode', !isDarkTheme);

    const selector = document.getElementById('theme-selector');
    if (selector) {
        const label = isDarkTheme ? 'Passer au thème clair' : 'Passer au thème sombre';
        selector.setAttribute('aria-label', label);
        selector.setAttribute('title', label);
        selector.dataset.themeState = isDarkTheme ? 'dark' : 'light';
    }
}

/** Indique si le bouton a déjà été câblé dans cette page. */
let selectorBound = false;

/** Branche le bouton #theme-selector une seule fois. */
export function bindThemeSelector() {
    if (selectorBound) {
        return;
    }
    const selector = document.getElementById('theme-selector');
    if (!selector) {
        return;
    }
    selectorBound = true;
    selector.addEventListener('click', () => toggleTheme());
}

/** Initialise le thème au chargement du document et branche le bouton. */
export function initTheme() {
    applyTheme(getRequestedTheme());
    bindThemeSelector();
}

/** Bascule clair <-> sombre, puis applique. */
export function toggleTheme() {
    const current = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
    const next = current === 'dark' ? 'light' : 'dark';
    try {
        localStorage.setItem(STORAGE_KEY, next);
    } catch (e) {
        // stockage indisponible : le thème reste actif pour la page courante
    }
    applyTheme(next);
}

/** Détecte si le thème actuel est sombre. */
export function isDark() {
    return document.documentElement.dataset.theme === 'dark';
}

/** Retourne le thème appliqué. */
export function currentTheme() {
    return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
}

if (typeof window !== 'undefined') {
    window.Theme = {
        getTheme: getRequestedTheme,
        applyTheme,
        initTheme,
        bindThemeSelector,
        toggleTheme,
        isDark,
        currentTheme,
    };
}
