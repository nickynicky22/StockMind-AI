/**
 * StockMind AI — rendu Markdown minimal et sûr.
 *
 * Le contenu vient de l'IA ou de données métier : il est toujours échappé
 * AVANT d'appliquer les transformations Markdown. Aucune balise saisie par
 * un utilisateur ou produite par le modèle n'est donc interprétée comme HTML.
 */

import { escapeHtml } from '../core/dom.js';

export function renderMarkdown(md) {
    if (!md) return '<p>Aucun contenu.</p>';

    let html = escapeHtml(md)
        .replace(/^# (.*$)/gim, '<h1>$1</h1>')
        .replace(/^## (.*$)/gim, '<h2>$1</h2>')
        .replace(/^### (.*$)/gim, '<h3>$1</h3>')
        .replace(/^&gt; (.*$)/gim, '<blockquote>$1</blockquote>')
        .replace(/\*\*(.*?)\*\*/gim, '<strong>$1</strong>')
        .replace(/\*(.*?)\*/gim, '<em>$1</em>')
        .replace(/`([^`]+)`/gim, '<code class="mono">$1</code>')
        .replace(/\n\n/gim, '</p><p>');

    // Tables Markdown (cellules déjà échappées)
    html = html.replace(/\|(.+)\|/gim, (match) => {
        const cells = match.split('|').filter((c) => c.trim() !== '');
        if (cells.some((c) => c.includes('---'))) return '';
        return '<tr>' + cells.map((c) => `<td>${c.trim()}</td>`).join('') + '</tr>';
    });
    html = html.replace(/(<tr>.*?<\/tr>)+/gims, '<div class="table-wrap"><table>$1</table></div>');

    return '<p>' + html + '</p>';
}
