/**
 * StockMind AI — écran retours clients.
 *
 * La liste est rendue par le serveur ; ce module porte le détail et les deux
 * transitions du circuit de retour :
 *
 *   GET   /api/sales/returns/{id}           détail (en-tête + lignes)
 *   POST  /api/sales/returns/{id}/receive   réception (permission returns.inspect)
 *   POST  /api/sales/returns/{id}/process   décisions ligne à ligne (returns.process)
 *
 * Les boutons ne sont affichés que si le rôle porte la permission (publiée par
 * la vue sur #modal-retour) et si le statut du retour autorise la transition ;
 * l'API revérifie le tout côté serveur — masquer un bouton n'est jamais un
 * contrôle d'accès.
 */

import { get, post } from '../core/api.js';
import { toast } from './toast.js';
import { openOverlay, initOverlays } from './overlay.js';

const STATUTS = {
    DRAFT: ['info', 'Brouillon'],
    REQUESTED: ['warn', 'Demandé'],
    APPROVED: ['info', 'Approuvé'],
    IN_TRANSIT: ['warn', 'En transit'],
    RECEIVED: ['info', 'Réceptionné'],
    INSPECTED: ['info', 'Contrôlé'],
    PROCESSED: ['ok', 'Traité'],
    REJECTED: ['danger', 'Refusé'],
    CLOSED: ['ok', 'Clos'],
};

const MOTIFS = {
    DEFECTIVE: 'Défectueux',
    WRONG_ITEM: 'Article erroné',
    NOT_AS_DESCRIBED: 'Non conforme',
    DAMAGED_IN_TRANSIT: 'Endommagé en transit',
    LATE_DELIVERY: 'Livraison tardive',
    CUSTOMER_ERROR: 'Erreur client',
    OVERSTOCK: 'Surstock',
    WARRANTY: 'Sous garantie',
    QUALITY_ISSUE: 'Problème de qualité',
    OTHER: 'Autre',
};

const RESOLUTIONS = {
    RESTOCK: 'Remise en stock',
    QUALITY_CONTROL: 'Contrôle qualité',
    BLOCKED: 'Bloqué',
    SCRAP: 'Destruction',
    REPLACEMENT: 'Remplacement',
    REPAIR: 'Réparation',
    CREDIT_NOTE: 'Avoir',
};

/** Statuts acceptant la réception physique. */
const RECEIVABLE = ['REQUESTED', 'APPROVED', 'IN_TRANSIT'];
/** Statuts acceptant le traitement (décisions par ligne). */
const PROCESSABLE = ['RECEIVED', 'INSPECTED'];

const scrim = document.getElementById('modal-retour');

const esc = (value) =>
    String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');

const fmtQty = (value) => Number(value ?? 0).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
const fmtMoney = (value) => Number(value ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' });
const fmtDate = (value) => {
    if (!value || String(value).startsWith('0000')) return '—';
    const date = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString('fr-FR');
};

/** Construit la ligne factuelle (clé / valeur) de l'en-tête du détail. */
function champ(libelle, valeur) {
    return (
        `<div><dt class="text-12 uppercase text-2">${esc(libelle)}</dt>` +
        `<dd class="text-13">${valeur === null || valeur === '' || valeur === undefined ? '—' : esc(valeur)}</dd></div>`
    );
}

function renduLignes(lignes, { selection } = {}) {
    const lignesHtml = lignes
        .map((ligne) => {
            const quantite =
                Number(ligne.qty_received ?? 0) > 0 ? Number(ligne.qty_received) : Number(ligne.qty_requested ?? 0);
            let cellule = `<span class="status-pill"><span class="dot"></span>${esc(ligne.resolution && ligne.resolution !== 'PENDING' ? (RESOLUTIONS[ligne.resolution] ?? ligne.resolution) : 'En attente')}</span>`;
            if (selection) {
                cellule = `
                <select class="input" data-line-resolution="${esc(ligne.id)}" aria-label="Décision pour la ligne ${esc(ligne.id)}">
                    ${Object.entries(RESOLUTIONS)
                        .map(
                            ([code, libelle]) =>
                                `<option value="${code}"${ligne.resolution === code ? ' selected' : ''}>${esc(libelle)}</option>`
                        )
                        .join('')}
                </select>
                <input class="input" style="max-width: 92px;" type="number" min="0" step="0.01" value="${quantite}"
                       data-line-qty="${esc(ligne.id)}" aria-label="Quantité acceptée pour la ligne ${esc(ligne.id)}">`;
            }
            return `
            <tr>
                <td class="mono">${esc(ligne.sku ?? '—')}</td>
                <td>${esc(ligne.product_name ?? '—')}</td>
                <td class="num">${fmtQty(ligne.qty_requested)}</td>
                <td class="num">${fmtQty(ligne.qty_received)}</td>
                <td>${cellule}</td>
            </tr>`;
        })
        .join('');

    return `
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">SKU</th>
                        <th scope="col">Produit</th>
                        <th scope="col">Qté demandée</th>
                        <th scope="col">Qté reçue</th>
                        <th scope="col">${selection ? 'Décision (quantité acceptée)' : 'Résolution'}</th>
                    </tr>
                </thead>
                <tbody>${lignesHtml}</tbody>
            </table>
        </div>`;
}

/** Remplit la modale avec le détail du retour et les actions possibles. */
function rendre(retour, lignes) {
    const corps = scrim.querySelector('[data-retour-corps]');
    const actions = scrim.querySelector('[data-retour-actions]');
    const sousTitre = scrim.querySelector('[data-retour-sous-titre]');

    const [sev, libelleStatut] = STATUTS[retour.status] ?? ['info', String(retour.status ?? '—')];
    sousTitre.textContent = `${retour.reference ?? ''} — ${retour.customer_name ?? ''}`;

    const traitable = PROCESSABLE.includes(retour.status);
    corps.innerHTML = `
        <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: var(--sp-12); margin-bottom: var(--sp-16);">
            ${champ('Statut', `<span class="status-pill status-pill--${esc(sev)}"><span class="dot"></span>${esc(libelleStatut)}</span>`)}
            ${champ('Motif', MOTIFS[retour.return_reason] ?? retour.return_reason ?? '—')}
            ${champ('Détail du motif', retour.reason_detail)}
            ${champ('Entrepôt', retour.warehouse_name)}
            ${champ('Demandé le', fmtDate(retour.requested_at))}
            ${champ('Réceptionné le', fmtDate(retour.received_at))}
            ${champ('Résolution', RESOLUTIONS[retour.resolution] ?? retour.resolution)}
            ${champ('Valeur totale', fmtMoney(retour.total_value))}
        </dl>
        ${renduLignes(lignes, { selection: traitable })}`;

    const peutRecevoir = scrim.dataset.canReceive === '1' && RECEIVABLE.includes(retour.status);
    const peutTraiter = scrim.dataset.canProcess === '1' && traitable;
    const boutons = [];
    if (peutRecevoir) {
        boutons.push(
            '<button class="btn btn--primary" type="button" data-return-receive>Réceptionner le retour</button>'
        );
    }
    if (peutTraiter) {
        boutons.push('<button class="btn btn--primary" type="button" data-return-process>Traiter le retour</button>');
    }
    boutons.push('<button class="btn btn--secondary" type="button" data-overlay-close>Fermer</button>');

    actions.innerHTML = boutons.join('');
    actions.hidden = false;
}

/** Charge le détail d'un retour dans la modale. */
async function charger(id, trigger) {
    scrim.dataset.activeId = String(id);
    const corps = scrim.querySelector('[data-retour-corps]');
    const actions = scrim.querySelector('[data-retour-actions]');
    scrim.querySelector('[data-retour-sous-titre]').textContent = 'Chargement…';
    corps.innerHTML = '<div class="loading-block"><span class="spinner"></span>Chargement du retour…</div>';
    actions.hidden = true;
    actions.innerHTML = '';
    openOverlay(scrim, trigger);

    try {
        const reponse = await get(`sales/returns/${id}`);
        rendre(reponse.data.retour, reponse.data.lignes ?? []);
    } catch (err) {
        corps.innerHTML = `<p class="text-danger text-13">Impossible de charger ce retour : ${esc(err?.message ?? 'erreur inconnue')}</p>`;
        actions.hidden = false;
        actions.innerHTML = '<button class="btn btn--secondary" type="button" data-overlay-close>Fermer</button>';
    }
}

/** POST /api/sales/returns/{id}/receive */
async function recevoir(id) {
    try {
        await post(`sales/returns/${id}/receive`, {});
        toast({
            title: 'Retour réceptionné',
            text: 'La quantité déclarée est considérée comme physiquement reçue.',
            variant: 'success',
        });
        setTimeout(() => window.location.reload(), 600);
    } catch (err) {
        toast({ title: 'Réception impossible', text: err?.message ?? 'Conflit métier.', variant: 'danger' });
    }
}

/** POST /api/sales/returns/{id}/process — une décision par ligne affichée. */
async function traiter(id) {
    const lignes = [...scrim.querySelectorAll('[data-line-resolution]')].map((select) => {
        const lineId = select.getAttribute('data-line-resolution');
        const quantite = scrim.querySelector(`[data-line-qty="${CSS.escape(lineId)}"]`);
        return {
            line_id: Number(lineId),
            resolution: select.value,
            qty_accepted: Number(quantite?.value ?? 0),
        };
    });

    if (lignes.length === 0) {
        toast({ title: 'Aucune ligne', text: 'Ce retour ne comporte aucune ligne à traiter.', variant: 'warning' });
        return;
    }

    try {
        await post(`sales/returns/${id}/process`, { decisions: lignes });
        toast({ title: 'Retour traité', text: `${lignes.length} ligne(s) traitée(s).`, variant: 'success' });
        setTimeout(() => window.location.reload(), 600);
    } catch (err) {
        toast({ title: 'Traitement impossible', text: err?.message ?? 'Conflit métier.', variant: 'danger' });
    }
}

if (scrim !== null) {
    initOverlays();

    document.addEventListener('click', (event) => {
        const cible = event.target;
        if (!(cible instanceof Element)) {
            return;
        }

        const ouvreur = cible.closest('[data-return-open]');
        if (ouvreur !== null) {
            charger(Number(ouvreur.getAttribute('data-return-open')), ouvreur);
            return;
        }

        if (cible.closest('[data-return-receive]') !== null) {
            recevoir(activeId());
            return;
        }
        if (cible.closest('[data-return-process]') !== null) {
            traiter(activeId());
        }
    });
}

/** Identifiant du retour affiché dans la modale (repassé par le bouton). */
function activeId() {
    return Number(scrim.dataset.activeId ?? 0);
}
