/**
 * StockMind AI — icônes.
 *
 * Les icônes proviennent d'un sprite SVG local (public/assets/icons/sprite.svg),
 * généré par cli/build-icons.php à partir de Lucide. Aucun appel réseau, aucune
 * bibliothèque chargée à l'exécution : la page affiche ses icônes immédiatement
 * et l'application fonctionne hors ligne.
 *
 * Dans le balisage, l'usage direct reste possible :
 *   <svg class="icon"><use href="/assets/icons/sprite.svg#i-package"></use></svg>
 *
 * Ce module sert uniquement à construire des icônes depuis JavaScript.
 */

const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

/** URL du sprite, résolue quelle que soit la profondeur de la page appelante. */
const SPRITE_URL = new URL('../../icons/sprite.svg', import.meta.url).href;

/**
 * Construit une icône. L'élément produit est décoratif par défaut : il ne
 * porte pas de sens à lui seul, le libellé adjacent reste la source
 * d'information. Une icône qui porte seule un sens doit recevoir un
 * `aria-label` explicite sur son élément porteur.
 */
export function icon(name, options = {}) {
    const { size = null, className = '', title = null } = options;

    if (typeof name !== 'string' || !/^[a-z0-9-]+$/.test(name)) {
        throw new Error(`Nom d'icône invalide : ${String(name)}`);
    }

    const svg = document.createElementNS(SVG_NAMESPACE, 'svg');
    svg.setAttribute('class', ['icon', className].filter(Boolean).join(' '));
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('focusable', 'false');

    if (size !== null) {
        svg.setAttribute('width', String(size));
        svg.setAttribute('height', String(size));
    }

    if (title === null) {
        svg.setAttribute('aria-hidden', 'true');
    } else {
        svg.setAttribute('role', 'img');
        const titleNode = document.createElementNS(SVG_NAMESPACE, 'title');
        titleNode.textContent = title;
        svg.append(titleNode);
    }

    const use = document.createElementNS(SVG_NAMESPACE, 'use');
    use.setAttribute('href', `${SPRITE_URL}#i-${name}`);
    svg.append(use);

    return svg;
}

/**
 * Remplace un élément marqué `data-icon="nom"` par l'icône correspondante.
 * Utile pour les fragments construits côté serveur ou dans un gabarit.
 */
export function hydrateIcons(root = document) {
    root.querySelectorAll('[data-icon]').forEach((placeholder) => {
        const name = placeholder.getAttribute('data-icon');
        const replacement = icon(name, {
            className: placeholder.getAttribute('data-icon-class') ?? '',
            title: placeholder.getAttribute('data-icon-title'),
        });
        if (placeholder.id) {
            replacement.id = placeholder.id;
        }
        placeholder.replaceWith(replacement);
    });
}

export { SPRITE_URL };
