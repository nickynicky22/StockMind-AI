/**
 * StockMind AI — rendu sûr de la modale de diff d'audit.
 *
 * Toutes les valeurs (opérateur, cible, clés et valeurs du diff, contexte)
 * proviennent de journaux pouvant contenir des saisies utilisateurs : elles
 * sont systématiquement échappées avant insertion dans le DOM.
 */

import { escapeHtml } from '../core/dom.js';

export function renderAuditMeta(date, user, ip, entity) {
    return `
        <div><strong>Date :</strong> ${escapeHtml(date)}</div>
        <div><strong>Opérateur :</strong> ${escapeHtml(user)} &bull; <strong>IP :</strong> ${escapeHtml(ip)}</div>
        <div><strong>Cible :</strong> ${escapeHtml(entity)}</div>
    `;
}

function formatVal(v) {
    if (v === null || v === undefined) return '<em>null</em>';
    if (typeof v === 'object') return escapeHtml(JSON.stringify(v));
    return escapeHtml(String(v));
}

export function renderAuditDiff(before, after, context) {
    let diffHtml = '';
    const allKeys = new Set();
    if (before && typeof before === 'object') Object.keys(before).forEach((k) => allKeys.add(k));
    if (after && typeof after === 'object') Object.keys(after).forEach((k) => allKeys.add(k));

    if (allKeys.size > 0) {
        diffHtml += `
            <table class="diff-table">
                <thead>
                    <tr>
                        <th>Champ</th>
                        <th>État avant (ancienne valeur)</th>
                        <th>État après (nouvelle valeur)</th>
                    </tr>
                </thead>
                <tbody>
        `;
        for (const key of allKeys) {
            const oldVal = before ? before[key] : '—';
            const newVal = after ? after[key] : '—';
            diffHtml += `
                <tr>
                    <td class="mono font-semibold">${escapeHtml(key)}</td>
                    <td class="diff-val--old">${formatVal(oldVal)}</td>
                    <td class="diff-val--new">${formatVal(newVal)}</td>
                </tr>
            `;
        }
        diffHtml += '</tbody></table>';
    } else if (context && context.changes && typeof context.changes === 'object') {
        diffHtml += `
            <table class="diff-table">
                <thead>
                    <tr>
                        <th>Champ</th>
                        <th>Avant</th>
                        <th>Après</th>
                    </tr>
                </thead>
                <tbody>
        `;
        for (const [key, diff] of Object.entries(context.changes)) {
            diffHtml += `
                <tr>
                    <td class="mono font-semibold">${escapeHtml(key)}</td>
                    <td class="diff-val--old">${escapeHtml(diff?.avant ?? '—')}</td>
                    <td class="diff-val--new">${escapeHtml(diff?.apres ?? '—')}</td>
                </tr>
            `;
        }
        diffHtml += '</tbody></table>';
    } else {
        diffHtml = '<p class="text-13 text-3">Aucun changement de champ atomique identifié.</p>';
    }

    return diffHtml;
}

export function renderAuditContext(context) {
    if (!context) return '';
    return `
        <h4>Contexte technique</h4>
        <pre class="mono text-12" style="background: var(--surface-2); padding: var(--sp-12); border-radius: var(--r-md); overflow-x: auto;">${escapeHtml(JSON.stringify(context, null, 2))}</pre>
    `;
}
