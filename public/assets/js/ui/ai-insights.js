/**
 * StockMind AI — explications IA et briefing.
 *
 * Consomme :
 *   POST /api/ai/explain       { chart }   → explication d'un graphique
 *   POST /api/ai/briefing                  → 5 à 8 points clés + synthèse
 *   GET  /api/ai/briefing/export?format=md|pdf
 *   GET  /api/ai/products/{id}/advice      → conseils d'une fiche produit
 *
 * Le texte du modèle est inséré sans HTML : seul un formatage léger
 * (titres « ### », listes « - », gras « ** ») est reconnu.
 */

import { get, post } from '../core/api.js';
import { qs } from '../core/dom.js';

/** Crée un élément avec classe et texte facultatifs. */
function el(tag, className = '', text = '') {
    const noeud = document.createElement(tag);
    if (className) noeud.className = className;
    if (text) noeud.textContent = text;
    return noeud;
}

/** Applique le gras « **texte** » sans interpréter de HTML. */
function appendInline(parent, text) {
    const morceaux = String(text).split('**');
    morceaux.forEach((morceau, index) => {
        if (morceau === '') return;
        if (index % 2 === 1) {
            parent.appendChild(el('strong', '', morceau));
        } else {
            parent.appendChild(document.createTextNode(morceau));
        }
    });
}

/** Rendu léger d'un texte Markdown : titres, listes, paragraphes. */
function renderRichText(container, text) {
    container.textContent = '';

    const lignes = String(text ?? '').split(/\r?\n/);
    let liste = null;

    const fermerListe = () => {
        if (liste) {
            container.appendChild(liste);
            liste = null;
        }
    };

    lignes.forEach((brut) => {
        const ligne = brut.trim();
        if (ligne === '' || /^[-*_]{3,}$/.test(ligne)) {
            fermerListe();
            return;
        }
        if (ligne.startsWith('#')) {
            fermerListe();
            const titre = ligne.replace(/^#+\s*/, '');
            const h = el('h4');
            appendInline(h, titre);
            container.appendChild(h);
            return;
        }
        if (/^[-*]\s+/.test(ligne) || /^\d+\.\s+/.test(ligne)) {
            if (!liste) liste = el('ul');
            const item = el('li');
            appendInline(item, ligne.replace(/^([-*]|\d+\.)\s+/, ''));
            liste.appendChild(item);
            return;
        }
        fermerListe();
        const p = el('p');
        appendInline(p, ligne);
        container.appendChild(p);
    });

    fermerListe();
}

/** Panneau latéral partagé par toutes les pages. */
function drawer() {
    let panneau = qs('#ai-drawer');
    if (panneau) return panneau;

    panneau = el('aside', 'ai-drawer');
    panneau.id = 'ai-drawer';
    panneau.setAttribute('role', 'dialog');
    panneau.setAttribute('aria-label', 'Analyse IA');

    const head = el('div', 'ai-drawer__head');
    const titres = el('div');
    const titre = el('h2', 'ai-drawer__title', 'Analyse IA');
    titre.id = 'ai-drawer-title';
    const sous = el('p', 'ai-drawer__sub', '');
    sous.id = 'ai-drawer-sub';
    titres.appendChild(titre);
    titres.appendChild(sous);

    const fermer = el('button', 'ai-drawer__close', '×');
    fermer.type = 'button';
    fermer.setAttribute('aria-label', 'Fermer le panneau');
    fermer.addEventListener('click', () => {
        panneau.hidden = true;
    });

    head.appendChild(titres);
    head.appendChild(fermer);

    const body = el('div', 'ai-drawer__body');
    body.id = 'ai-drawer-body';

    panneau.appendChild(head);
    panneau.appendChild(body);
    document.body.appendChild(panneau);

    return panneau;
}

/** Ouvre le panneau avec un titre et un contenu. */
function openDrawer(title, subtitle) {
    const panneau = drawer();
    qs('#ai-drawer-title').textContent = title;
    qs('#ai-drawer-sub').textContent = subtitle ?? '';
    const body = qs('#ai-drawer-body');
    body.textContent = '';
    panneau.hidden = false;
    body.scrollTop = 0;
    return body;
}

/** Bloc d'attente avec annonce accessible. */
function loading(body, message) {
    const bloc = el('div', 'ai-loading');
    bloc.appendChild(el('span', 'spinner'));
    bloc.appendChild(el('span', '', message));
    body.appendChild(bloc);
}

/** Affiche les sources de données sous l'analyse. */
function sourcesBlock(body, sources, provider) {
    const meta = el('div', 'ai-drawer__meta');
    const libelle =
        provider === 'gemini'
            ? 'Analyse rédigée par Gemini sur les chiffres ci-dessus.'
            : 'Analyse calculée localement sur les chiffres ci-dessus.';
    meta.appendChild(el('p', '', libelle));

    if (Array.isArray(sources) && sources.length > 0) {
        meta.appendChild(el('p', '', 'Sources de données :'));
        const liste = el('ul', 'ai-drawer__sources');
        sources.forEach((source) => liste.appendChild(el('li', '', String(source))));
        meta.appendChild(liste);
    }

    body.appendChild(meta);
}

/** Demande et affiche l'explication d'un graphique. */
async function explain(chart, label) {
    const body = openDrawer(label || 'Explication du graphique', 'Calculée sur les données du jour');
    loading(body, "Lecture des données et rédaction de l'explication…");

    try {
        const reponse = await post('ai/explain', { chart });
        const donnees = reponse.data ?? {};
        body.textContent = '';
        const texte = el('div');
        renderRichText(texte, donnees.answer ?? 'Aucune explication reçue.');
        body.appendChild(texte);

        if (Array.isArray(donnees.facts) && donnees.facts.length > 0) {
            const details = el('details');
            details.appendChild(el('summary', '', 'Voir les chiffres utilisés'));
            const liste = el('ul');
            donnees.facts.forEach((fait) => {
                liste.appendChild(el('li', '', `${fait.label} : ${fait.value} — source : ${fait.source}`));
            });
            details.appendChild(liste);
            body.appendChild(details);
        }

        sourcesBlock(body, donnees.sources, donnees.provider);

        if (donnees.link) {
            const actions = el('div', 'ai-drawer__actions');
            const lien = el('a', 'btn btn--sm btn--primary', 'Agir sur ces données');
            lien.href = donnees.link;
            actions.appendChild(lien);
            body.appendChild(actions);
        }
    } catch (erreur) {
        body.textContent = '';
        body.appendChild(el('div', 'ai-drawer__error', erreur?.message ?? "L'explication est indisponible."));
    }
}

/** Demande et affiche le briefing du jour. */
async function briefing() {
    const body = openDrawer('Briefing IA du jour', 'Points calculés sur les données réelles');
    loading(body, 'Préparation du briefing…');

    try {
        const reponse = await post('ai/briefing', {});
        const donnees = reponse.data ?? {};
        body.textContent = '';

        if (donnees.synthese) {
            const intro = el('div');
            renderRichText(intro, donnees.synthese);
            body.appendChild(intro);
        }

        const liste = el('ul', 'ai-points');
        (donnees.points ?? []).forEach((point) => {
            const item = el('li', `ai-point ai-point--${point.niveau ?? 'INFO'}`);
            item.appendChild(el('p', 'ai-point__title', point.titre ?? 'Point'));
            item.appendChild(el('p', 'ai-point__detail', point.detail ?? ''));
            if (point.lien) {
                const lien = el('a', 'ai-point__link', 'Ouvrir la page');
                lien.href = point.lien;
                item.appendChild(lien);
            }
            liste.appendChild(item);
        });
        body.appendChild(liste);

        const actions = el('div', 'ai-drawer__actions');
        const texte = el('a', 'btn btn--sm btn--secondary', 'Télécharger en texte');
        texte.href = '/api/ai/briefing/export?format=md';
        texte.download = '';
        const pdf = el('a', 'btn btn--sm btn--secondary', 'Télécharger en PDF');
        pdf.href = '/api/ai/briefing/export?format=pdf';
        pdf.download = '';
        actions.appendChild(texte);
        actions.appendChild(pdf);
        body.appendChild(actions);

        sourcesBlock(body, [], donnees.provider);
    } catch (erreur) {
        body.textContent = '';
        body.appendChild(el('div', 'ai-drawer__error', erreur?.message ?? 'Le briefing est indisponible.'));
    }
}

/** Conseils IA d'une fiche produit. */
async function productAdvice(productId, container) {
    container.textContent = '';
    loading(container, 'Analyse du produit…');

    try {
        const reponse = await get(`ai/products/${encodeURIComponent(productId)}/advice`);
        const donnees = reponse.data ?? {};
        const chiffres = donnees.chiffres ?? {};

        container.textContent = '';

        const resume = el('p', '');
        const couverture =
            chiffres.couverture_jours === null
                ? 'couverture inconnue (aucune vente sur 90 jours)'
                : `couverture ${Number(chiffres.couverture_jours).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} jours`;
        resume.textContent =
            `Stock disponible : ${Number(chiffres.stock_disponible).toLocaleString('fr-FR')} unités, ` +
            `seuil minimum : ${Number(donnees.produit?.seuil_min ?? 0).toLocaleString('fr-FR')} unités, ${couverture}. ` +
            `Source : stock disponible au ${chiffres.date_du_jour ?? 'jour'}.`;
        container.appendChild(resume);

        const liste = el('ul', 'ai-points');
        (donnees.suggestions ?? []).forEach((suggestion) => {
            const item = el('li', `ai-point ai-point--${suggestion.niveau ?? 'INFO'}`);
            item.appendChild(el('p', 'ai-point__detail', suggestion.texte ?? ''));
            if (suggestion.lien) {
                const lien = el('a', 'ai-point__link', suggestion.libelle ?? 'Ouvrir');
                lien.href = suggestion.lien;
                item.appendChild(lien);
            }
            liste.appendChild(item);
        });
        container.appendChild(liste);

        sourcesBlock(container, donnees.sources ?? [], 'moteur-local');
    } catch (erreur) {
        container.textContent = '';
        container.appendChild(el('div', 'ai-drawer__error', erreur?.message ?? 'Conseil indisponible.'));
    }
}

/** Branche tous les points d'entrée IA de la page. */
export function initAiInsights() {
    document.querySelectorAll('[data-ai-explain]').forEach((bouton) => {
        bouton.addEventListener('click', (evenement) => {
            evenement.preventDefault();
            explain(bouton.dataset.aiExplain, bouton.dataset.aiLabel ?? bouton.textContent.trim());
        });
    });

    document.querySelectorAll('[data-ai-briefing]').forEach((bouton) => {
        bouton.addEventListener('click', (evenement) => {
            evenement.preventDefault();
            briefing();
        });
    });

    document.querySelectorAll('[data-ai-advice]').forEach((zone) => {
        const id = zone.dataset.aiAdvice;
        if (id) productAdvice(id, zone);
    });
}
