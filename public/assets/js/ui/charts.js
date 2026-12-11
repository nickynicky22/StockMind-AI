/**
 * StockMind AI — composant de visualisation Chart.js.
 *
 * Centralise la construction des graphiques pour les vues métier :
 *   - Courbe d'évolution (valeur du stock)
 *   - Histogramme des mouvements
 *   - Répartition des stocks par état
 *   - Performance des entrepôts
 *
 * Dépend de : Chart.js (vendor, /assets/js/vendor/chart.umd.js, global `Chart`)
 * et de /assets/js/core/format.js.
 *
 * Usage :
 *   import { renderDashboard } from '/assets/js/ui/charts.js';
 *   renderDashboard(document.getElementById('trend-chart'), serie);
 *
 * Chaque fonction reçoit le conteneur DOM dans lequel le canvas est monté.
 */

import { money, qty } from '../core/format.js';

/** Lit une variable CSS du thème courant, avec repli. */
function cssVar(name, fallback) {
    try {
        const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return value || fallback;
    } catch {
        return fallback;
    }
}

/** Formateur de tooltips : `money` (défaut) ou `qty` selon le jeu de données. */
function renderTooltipLabel(context) {
    const prefix = context.dataset?.label ? `${context.dataset.label} : ` : '';
    const raw = context.raw;
    const value = typeof raw === 'number' ? raw : Number(context.parsed?.y ?? 0);
    const format = context.dataset?.tooltipFormat ?? 'money';
    return prefix + (format === 'qty' ? qty(value) : money(value));
}

/**
 * Construit un graphique Chart.js dans `container` et renvoie le canvas.
 *
 * @param {Element|null} container - conteneur DOM cible
 * @param {string} id - identifiant du canvas
 * @param {object} spec - { labels, datasets, type, options }
 * @returns {HTMLCanvasElement|null}
 */
export function createChart(container, id, { labels, datasets, type = 'bar', options = {} } = {}) {
    if (!container) {
        return null;
    }
    if (typeof Chart === 'undefined') {
        console.warn('[charts] Chart.js non chargé : ajoutez /assets/js/vendor/chart.umd.js avant charts.js.');
        return null;
    }

    const canvas = document.createElement('canvas');
    canvas.id = id;
    canvas.className = 'chart';
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', datasets[0]?.label ?? 'Graphique');
    container.textContent = '';
    container.appendChild(canvas);

    const gridColor = cssVar('--border-1', '#dfe4ea');
    const surface = cssVar('--surface-1', '#ffffff');
    const textColor = cssVar('--text-2', '#4b5563');

    const baseOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: surface,
                titleColor: cssVar('--text-1', '#111827'),
                bodyColor: textColor,
                borderColor: gridColor,
                borderWidth: 1,
                callbacks: { label: renderTooltipLabel },
            },
        },
        scales: {
            x: {
                grid: { color: gridColor, display: false },
                ticks: { color: textColor, maxRotation: 0 },
            },
            y: {
                beginAtZero: true,
                grid: { color: gridColor },
                ticks: { color: textColor, callback: (v) => qty(v) },
            },
        },
    };

    const config = {
        type,
        data: { labels, datasets },
        options: {
            ...baseOptions,
            ...options,
            plugins: { ...baseOptions.plugins, ...(options.plugins ?? {}) },
            scales: { ...baseOptions.scales, ...(options.scales ?? {}) },
        },
    };

    new Chart(canvas, config);
    return canvas;
}

/**
 * Histogramme des mouvements d'un produit sur N jours.
 * Données : [{ jour, entrees, sorties }]
 */
export function renderMovementChart(container, data) {
    if (!container || !data?.length) return;
    const labels = data.map((d) => d.jour ?? d.date ?? '');
    const entries = data.map((d) => Number(d.entrees ?? d.entree ?? 0));
    const exits = data.map((d) => Number(d.sorties ?? d.sortie ?? 0));

    createChart(container, container.id ?? 'movement-chart', {
        labels,
        datasets: [
            { label: 'Entrées', data: entries, tooltipFormat: 'qty', backgroundColor: '#3F7E90', borderRadius: 4 },
            { label: 'Sorties', data: exits, tooltipFormat: 'qty', backgroundColor: '#B3231C', borderRadius: 4 },
        ],
        type: 'bar',
        options: {
            plugins: { title: { display: true, text: 'Mouvements sur la période' } },
        },
    });
}

/**
 * Histogramme du stock par état (disponible, réservé, transit, bloqué, sous-seuil).
 * Données : [{ etat|state|status, qty }]
 */
export function renderStockDistribution(container, data) {
    const totals = { disponible: 0, reserve: 0, transit: 0, bloque: 0, shortage: 0 };
    (data ?? []).forEach((d) => {
        const etat = String(d.etat ?? d.state ?? d.status ?? '').toLowerCase();
        const cle = totals[etat] !== undefined ? etat : 'shortage';
        totals[cle] += Number(d.qty ?? d.total ?? 0);
    });

    const labels = Object.keys(totals);
    const values = Object.values(totals);
    const colors = ['#1C8B58', '#2C7BC4', '#1A6099', '#B3231C', '#8A5505'];

    createChart(container, container.id ?? 'stock-distribution-chart', {
        labels,
        datasets: [{ label: 'Produits', data: values, tooltipFormat: 'qty', backgroundColor: colors, borderRadius: 6 }],
        type: 'bar',
        options: { plugins: { title: { display: true, text: 'Répartition des produits par état' } } },
    });
}

/**
 * Barres horizontales des entrepôts (nom + mouvements).
 * Données : [{ code|name, mouvements }]
 */
export function renderWarehouseChart(container, data) {
    if (!container || !data?.length) return;
    const sorted = [...data].sort((a, b) => Number(b.mouvements ?? 0) - Number(a.mouvements ?? 0));
    const labels = sorted.map((d) => d.code ?? d.name ?? '');
    const values = sorted.map((d) => Number(d.mouvements ?? 0));

    createChart(container, container.id ?? 'warehouse-chart', {
        labels,
        datasets: [
            {
                label: 'Mouvements',
                data: values,
                tooltipFormat: 'qty',
                backgroundColor: '#12556A',
                borderRadius: 6,
                barPercentage: 0.6,
            },
        ],
        type: 'bar',
        options: {
            indexAxis: 'y',
            plugins: { title: { display: true, text: 'Performance des entrepôts' } },
            scales: { x: { beginAtZero: true } },
        },
    });
}

/**
 * Courbe d'évolution (tableau de bord).
 * Données : [{ jour, valeur }] — valeur en monnaie.
 */
export function renderDashboard(container, data) {
    if (!container || !data?.length) return;
    createChart(container, container.id ?? 'trend-chart', {
        labels: data.map((d) => d.jour ?? ''),
        datasets: [
            {
                label: 'Valeur du stock',
                data: data.map((d) => Number(d.valeur ?? 0)),
                tooltipFormat: 'money',
                borderColor: '#3F7E90',
                backgroundColor: 'rgba(63, 126, 144, 0.15)',
                fill: true,
                tension: 0.25,
                pointRadius: 3,
            },
        ],
        type: 'line',
        options: {
            plugins: { title: { display: true, text: 'Évolution de la valeur du stock' } },
            scales: { y: { beginAtZero: true } },
        },
    });
}
