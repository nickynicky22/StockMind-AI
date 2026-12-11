/**
 * StockMind AI — commutateur de thème (clair / sombre).
 *
 * Seuil de priorité :
 *   1. Préférence explicite dans localStorage (`theme` = `light`|`dark`)
 *   2. Préférence système (`prefers-color-scheme: dark`)
 *   3. Thème clair par défaut
 *
 * Le thème est appliqué via [data-theme="dark"] sur <html> (tokens.css).
 *
 * Usage :
 *   import { initTheme, toggleTheme, getTheme, isDark } from '/assets/js/ui/theme.js';
 *
 *   initTheme();          // applique le thème au chargement
 *   toggleTheme();        // bascule clair <-> sombre
 *   isDark();             // true si le thème courant est sombre
 *   getTheme();           // 'light' | 'dark'
 */

const STORAGE_KEY = 'theme';
const PREFERENCE_KEY = 'prefers-color-scheme';

/** Retourne le thème actuellement demandé (sans relecture du DOM). */
export function getRequestedTheme() {
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored === 'light' || stored === 'dark') {
        return stored;
    }
    return window.matchMedia(`(${PREFERENCE_KEY}: dark)`).matches ? 'dark' : 'light';
}

/** Applique le thème sur <html> et sur toute la page. */
export function applyTheme(theme) {
    const root = document.documentElement;
    const prefersDark = window.matchMedia(`(${PREFERENCE_KEY}: dark)`).matches;

    // Préférence explicite utilisateur > préférence système
    const isDark = theme === 'dark' || (theme === 'system' && prefersDark);

    root.dataset.theme = isDark ? 'dark' : 'light';
    root.style.colorScheme = isDark ? 'dark' : 'light';

    // Mise à jour évidente de l'état de la page
    document.body.classList.toggle('dark-mode', isDark);
    document.body.classList.toggle('light-mode', !isDark);

    // Persistance de l'utilisateur
    localStorage.setItem(STORAGE_KEY, isDark ? 'dark' : 'light');

    // Mettre à jour le sélecteur de thème si présent
    const selector = document.getElementById('theme-selector');
    if (selector) {
        selector.textContent = isDark ? '🌙 Sombre' : '☀️ Clair';
    }
}

/** Indique si le bouton a déjà été câblé dans cette page. */
let selectorBound = false;

/**
 * Branche le bouton #theme-selector (barre supérieure) une seule fois.
 *
 * Plusieurs points d'entrée peuvent appeler initTheme (la vue elle-même puis
 * app.js) : le garde au niveau du module évite tout double câblage, qui
 * basculerait deux fois par clic et annulerait l'effet visible.
 */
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
    const current = getRequestedTheme();
    applyTheme(current === 'dark' ? 'light' : 'dark');
}

/** Détecte si le thème actuel est sombre. */
export function isDark() {
    return document.documentElement.dataset.theme === 'dark';
}

/** Retourne le thème appliqué. */
export function currentTheme() {
    return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
}

// Expôt global si l'environnement n'utilise pas ES modules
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
