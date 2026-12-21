/**
 * StockMind AI — mise en forme des données.
 *
 * Toutes les valeurs métier sont formatées ici : une quantité affichée dans
 * un tableau, une carte d'indicateur ou une infobulle doit suivre la même
 * règle. Le format est français : espace insécable comme séparateur de
 * milliers, virgule décimale.
 *
 * Aucune de ces fonctions n'invente de valeur : une donnée absente reste
 * affichée comme absente, jamais comme zéro.
 */

const LOCALE = 'fr-FR';

/** Tiret cadratin utilisé pour signaler une donnée absente. */
export const EMPTY = '—';

const numberFormat = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 });
const decimalFormat = new Intl.NumberFormat(LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const percentFormat = new Intl.NumberFormat(LOCALE, { style: 'percent', maximumFractionDigits: 1 });

/**
 * Quantité entière. `null` et `undefined` sont distincts d'un zéro réel :
 * l'absence de donnée ne doit jamais être présentée comme une quantité nulle.
 */
export function qty(value) {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    return Number.isFinite(numeric) ? numberFormat.format(numeric) : EMPTY;
}

/** Montant en FCFA (ou dans la devise demandée). */
export function money(value, currency = 'XOF') {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) {
        return EMPTY;
    }
    if (String(currency).toUpperCase() === 'XOF') {
        return new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(numeric) + ' FCFA';
    }
    return new Intl.NumberFormat(LOCALE, {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(numeric);
}

/** Montant compact pour une carte d'indicateur (1,2 M FCFA). */
export function moneyCompact(value, currency = 'XOF') {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) {
        return EMPTY;
    }
    if (String(currency).toUpperCase() === 'XOF') {
        return (
            new Intl.NumberFormat(LOCALE, { notation: 'compact', maximumFractionDigits: 1 }).format(numeric) + ' FCFA'
        );
    }
    return new Intl.NumberFormat(LOCALE, {
        style: 'currency',
        currency,
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(numeric);
}

/** Pourcentage. `value` est attendu entre 0 et 1. */
export function percent(value) {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    return Number.isFinite(numeric) ? percentFormat.format(numeric) : EMPTY;
}

/** Nombre décimal à deux chiffres. */
export function decimal(value) {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    return Number.isFinite(numeric) ? decimalFormat.format(numeric) : EMPTY;
}

/**
 * Variation signée (-4,2 %). Le signe est toujours explicite : l'utilisateur
 * ne doit pas avoir à comparer deux valeurs pour comprendre le sens.
 */
export function signedPercent(value) {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) {
        return EMPTY;
    }
    const formatted = percentFormat.format(Math.abs(numeric));
    if (numeric > 0) return `+${formatted}`;
    if (numeric < 0) return `−${formatted}`;
    return formatted;
}

/**
 * Date et heure. Les horodatages de l'API sont en UTC (suffixe Z) : on les
 * convertit explicitement pour ne pas dépendre du fuseau du serveur.
 */
export function dateTime(value) {
    if (!value) {
        return EMPTY;
    }
    const date = parseDate(value);
    if (date === null) {
        return EMPTY;
    }
    return new Intl.DateTimeFormat(LOCALE, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}

/** Date seule. */
export function date(value) {
    if (!value) {
        return EMPTY;
    }
    const parsed = parseDate(value);
    if (parsed === null) {
        return EMPTY;
    }
    return new Intl.DateTimeFormat(LOCALE, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    }).format(parsed);
}

/** Date relative lisible (« il y a 4 min »). */
export function relative(value) {
    if (!value) {
        return EMPTY;
    }
    const parsed = parseDate(value);
    if (parsed === null) {
        return EMPTY;
    }

    const seconds = Math.round((parsed.getTime() - Date.now()) / 1000);
    const formatter = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' });
    const thresholds = [
        ['year', 31536000],
        ['month', 2592000],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    for (const [unit, secondsPerUnit] of thresholds) {
        if (Math.abs(seconds) >= secondsPerUnit) {
            return formatter.format(Math.round(seconds / secondsPerUnit), unit);
        }
    }

    return formatter.format(seconds, 'second');
}

/** Nombre de jours restants avant une date (négatif si dépassée). */
export function daysUntil(value) {
    const parsed = value ? parseDate(value) : null;
    if (parsed === null) {
        return null;
    }
    return Math.ceil((parsed.getTime() - Date.now()) / 86400000);
}

/**
 * Analyse une date sans piéger l'utilisateur : « 2026-03-14 09:30:00 » est
 * une date UTC côté serveur, « 2026-03-14 » une date locale.
 */
function parseDate(value) {
    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }

    const raw = String(value).trim();
    if (raw === '') {
        return null;
    }

    const normalized =
        raw.includes('T') || raw.endsWith('Z')
            ? raw
            : raw.replace(' ', 'T') + (/^\d{4}-\d{2}-\d{2}$/.test(raw) ? '' : 'Z');

    const parsed = new Date(normalized);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/** Texte en majuscules techniques pour les références (SO-2026-000123). */
export function refCode(value) {
    return value === null || value === undefined || value === '' ? EMPTY : String(value);
}

/** Initiales d'un nom, pour les avatars. */
export function initials(firstName, lastName, fallback = '') {
    const parts = [firstName, lastName].filter((part) => part && String(part).trim() !== '');
    if (parts.length === 0) {
        return String(fallback).slice(0, 2).toUpperCase();
    }
    return parts
        .map((part) => String(part).trim()[0])
        .join('')
        .toUpperCase();
}
