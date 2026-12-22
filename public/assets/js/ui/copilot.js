/**
 * StockMind AI — interface du copilote IA.
 *
 * Consomme l'API réelle :
 *   GET  /api/ai/copilot/conversations
 *   GET  /api/ai/copilot/conversations/{uuid}
 *   POST /api/ai/copilot/ask           { question, conversation_uuid }
 *   POST /api/ai/copilot/messages/{id}/rate   { helpful }
 *
 * Le mode du moteur (« moteur analytique local » ou « hybride Gemini + local »)
 * est fourni par le serveur et affiché en permanence : l'utilisateur doit
 * toujours savoir qui a produit la réponse.
 *
 * Les contenus de réponse sont insérés via textContent : ils proviennent d'un
 * modèle, ils ne sont jamais interprétés comme du HTML.
 */

import { get, post } from '../core/api.js';
import { qs, qsa, on } from '../core/dom.js';

const ETAT = {
    conversationUuid: null,
    enCours: false,
    messages: [],
};

/** Crée un élément avec classe et texte facultatifs. */
function el(tag, className = '', text = '') {
    const noeud = document.createElement(tag);
    if (className) noeud.className = className;
    if (text) noeud.textContent = text;
    return noeud;
}

/** Met à jour le bandeau d'état sous la zone de saisie. */
function statut(message, estErreur = false) {
    const zone = qs('#copilot-status');
    if (!zone) return;
    zone.textContent = message;
    zone.classList.toggle('copilot-status--error', estErreur === true);
}

/** Affiche ou masque l'indicateur d'attente de la réponse. */
function occupe(actif) {
    ETAT.enCours = actif;
    const bouton = qs('#copilot-send');
    const champ = qs('#copilot-input');

    if (bouton) {
        bouton.disabled = actif;
        bouton.textContent = actif ? 'Le copilote réfléchit…' : 'Envoyer';
    }
    if (champ) champ.disabled = actif;
}

/** Formate une date d'API pour l'affichage. */
function quand(valeur) {
    if (!valeur) return '';
    const date = new Date(String(valeur).replace(' ', 'T') + 'Z');
    if (Number.isNaN(date.getTime())) return String(valeur);
    return date.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
}

// ---------------------------------------------------------------------------
//  Rendu
// ---------------------------------------------------------------------------

/** Une bulle de conversation (question ou réponse). */
function rendreMessage(message) {
    const estUtilisateur = message.role === 'user';

    const bloc = el('div', `copilot-msg copilot-msg--${estUtilisateur ? 'user' : 'assistant'}`);
    bloc.appendChild(el('span', 'copilot-msg__role', estUtilisateur ? 'Vous' : 'Copilote IA'));
    bloc.appendChild(el('div', 'copilot-msg__bubble', message.content ?? ''));

    if (estUtilisateur) {
        return bloc;
    }

    // Sources documentaires utilisées pour répondre
    if (Array.isArray(message.sources) && message.sources.length > 0) {
        const panneau = el('div', 'copilot-sources');
        panneau.appendChild(el('p', 'copilot-sources__title', 'Sources internes utilisées'));
        message.sources.forEach((source) => {
            const ligne = el('div', 'copilot-source');
            ligne.appendChild(el('div', 'copilot-source__title', source.title ?? 'Document'));
            if (source.category) {
                ligne.appendChild(el('div', 'copilot-source__excerpt', `catégorie : ${source.category}`));
            }
            if (source.extrait) {
                ligne.appendChild(el('div', 'copilot-source__excerpt', source.extrait));
            }
            panneau.appendChild(ligne);
        });
        bloc.appendChild(panneau);
    }

    // Sources de données réelles utilisées pour répondre
    if (Array.isArray(message.sources_donnees) && message.sources_donnees.length > 0) {
        const donnees = el('div', 'copilot-sources');
        donnees.appendChild(el('p', 'copilot-sources__title', 'Données de l\'entreprise lues'));
        const liste = el('ul');
        message.sources_donnees.forEach((source) => {
            liste.appendChild(el('li', 'copilot-source__excerpt', String(source)));
        });
        donnees.appendChild(liste);
        bloc.appendChild(donnees);
    }

    // Métadonnées et notation
    const outils = el('div', 'copilot-tools');

    if (message.model) {
        outils.appendChild(el('span', '', `${message.model}`));
    }
    if (typeof message.latency_ms === 'number') {
        outils.appendChild(el('span', '', `${message.latency_ms} ms`));
    }
    if (message.intent) {
        outils.appendChild(el('span', '', `intention : ${message.intent}`));
    }
    if (message.degraded === true) {
        outils.appendChild(el('span', '', 'réponse dégradée (moteur local seulement)'));
    }

    if (message.id) {
        const utile = el('button', 'copilot-rate', 'Utile');
        utile.type = 'button';
        utile.setAttribute('aria-pressed', message.feedback === 'HELPFUL' ? 'true' : 'false');

        const inutile = el('button', 'copilot-rate', 'Pas utile');
        inutile.type = 'button';
        inutile.setAttribute('aria-pressed', message.feedback === 'NOT_HELPFUL' ? 'true' : 'false');

        const noter = async (helpful, marche, echec) => {
            try {
                await post(`ai/copilot/messages/${message.id}/rate`, { helpful });
                marche.setAttribute('aria-pressed', 'true');
                echec.setAttribute('aria-pressed', 'false');
                statut('Merci, votre retour est enregistré.');
            } catch (erreur) {
                statut(erreur?.message ?? "Le retour n'a pas pu être enregistré.", true);
            }
        };

        on(utile, 'click', () => noter(true, utile, inutile));
        on(inutile, 'click', () => noter(false, inutile, utile));

        outils.appendChild(utile);
        outils.appendChild(inutile);
    }

    if (outils.childNodes.length > 0) {
        bloc.appendChild(outils);
    }

    return bloc;
}

/** Réaffiche intégralement le fil de conversation. */
function rendreFil() {
    const fil = qs('#copilot-thread');
    if (!fil) return;

    fil.innerHTML = '';

    if (ETAT.messages.length === 0) {
        const vide = el('div', 'copilot-empty');
        vide.appendChild(
            el(
                'p',
                '',
                'Posez une question en langage naturel : le copilote répond à partir des données de la plateforme et de la documentation interne.'
            )
        );
        vide.appendChild(
            el(
                'p',
                'text-13 text-3',
                'Exemples : « Quels produits risquent la rupture ? », « Quel est mon taux de service ? », « Où sont mes surstocks ? »'
            )
        );
        fil.appendChild(vide);
        return;
    }

    ETAT.messages.forEach((message) => fil.appendChild(rendreMessage(message)));
    fil.scrollTop = fil.scrollHeight;
}

/** Historique des conversations de l'utilisateur connecté. */
async function chargerConversations() {
    const liste = qs('#copilot-conversations');
    if (!liste) return;

    try {
        const reponse = await get('ai/copilot/conversations');
        const conversations = Array.isArray(reponse.data) ? reponse.data : [];

        liste.innerHTML = '';

        if (conversations.length === 0) {
            const vide = el('li', 'text-12 text-3', 'Aucune conversation enregistrée.');
            liste.appendChild(vide);
            return;
        }

        conversations.forEach((conversation) => {
            const item = el('li');
            const bouton = el('button', 'copilot-conversation');
            bouton.type = 'button';
            bouton.dataset.uuid = conversation.uuid;
            bouton.setAttribute('aria-current', conversation.uuid === ETAT.conversationUuid ? 'true' : 'false');
            bouton.appendChild(el('span', 'copilot-conversation__title', conversation.title ?? 'Conversation'));
            bouton.appendChild(
                el(
                    'span',
                    'copilot-conversation__meta',
                    `${conversation.message_count ?? 0} message(s) · ${quand(conversation.last_message_at)}`
                )
            );
            on(bouton, 'click', () => ouvrirConversation(conversation.uuid));
            item.appendChild(bouton);
            liste.appendChild(item);
        });
    } catch (erreur) {
        statut(erreur?.message ?? 'Historique indisponible.', true);
    }
}

/** Charge et affiche une conversation existante. */
async function ouvrirConversation(uuid) {
    try {
        const reponse = await get(`ai/copilot/conversations/${encodeURIComponent(uuid)}`);
        ETAT.conversationUuid = uuid;
        ETAT.messages = Array.isArray(reponse.data) ? reponse.data.map((m) => ({ ...m })) : [];
        rendreFil();
        qsa('.copilot-conversation').forEach((bouton) => {
            bouton.setAttribute('aria-current', bouton.dataset.uuid === uuid ? 'true' : 'false');
        });
        statut(`${ETAT.messages.length} message(s) dans cette conversation.`);
    } catch (erreur) {
        statut(erreur?.message ?? 'Conversation indisponible.', true);
    }
}

/** Envoie une question et affiche la réponse. */
async function demander(question) {
    const texte = String(question ?? '').trim();
    if (texte === '' || ETAT.enCours) return;

    ETAT.messages.push({ role: 'user', content: texte });
    rendreFil();
    occupe(true);
    statut('Le copilote analyse les données…');

    const corps = { question: texte };
    if (ETAT.conversationUuid) corps.conversation_uuid = ETAT.conversationUuid;

    try {
        const reponse = await post('ai/copilot/ask', corps);
        const donnees = reponse.data ?? {};

        ETAT.conversationUuid = donnees.conversation_uuid ?? ETAT.conversationUuid;
        ETAT.messages.push({
            id: donnees.message_id,
            role: 'assistant',
            content: donnees.answer ?? '(réponse vide)',
            sources: donnees.sources ?? [],
            sources_donnees: donnees.sources_donnees ?? [],
            intent: donnees.intent ?? null,
            model: donnees.model ?? null,
            latency_ms: donnees.latency_ms ?? null,
            degraded: donnees.degraded === true,
        });
        rendreFil();

        statut(
            donnees.degraded === true
                ? 'Réponse produite par le moteur analytique local.'
                : `Réponse produite par ${donnees.provider ?? 'le modèle'} en ${donnees.latency_ms ?? '?'} ms.`
        );

        await chargerConversations();
    } catch (erreur) {
        ETAT.messages.push({
            role: 'assistant',
            content: "La question n'a pas pu être traitée. " + (erreur?.message ?? ''),
        });
        rendreFil();
        statut(erreur?.message ?? 'Le copilote est indisponible.', true);
    } finally {
        occupe(false);
        const champ = qs('#copilot-input');
        if (champ) {
            champ.value = '';
            champ.focus();
        }
    }
}

// ---------------------------------------------------------------------------
//  Initialisation
// ---------------------------------------------------------------------------

/** Branche l'interface complète du copilote. */
export function initCopilot() {
    const formulaire = qs('#copilot-form');
    if (!formulaire) return;

    on(formulaire, 'submit', (evenement) => {
        evenement.preventDefault();
        demander(qs('#copilot-input')?.value ?? '');
    });

    // Entrée envoie, Maj+Entrée passe à la ligne
    on(qs('#copilot-input'), 'keydown', (evenement) => {
        if (evenement.key === 'Enter' && !evenement.shiftKey) {
            evenement.preventDefault();
            formulaire.requestSubmit();
        }
    });

    qsa('.copilot-suggestion').forEach((bouton) => {
        on(bouton, 'click', () => {
            const champ = qs('#copilot-input');
            if (champ) champ.value = bouton.dataset.question ?? bouton.textContent ?? '';
            formulaire.requestSubmit();
        });
    });

    on(qs('#copilot-new'), 'click', () => {
        ETAT.conversationUuid = null;
        ETAT.messages = [];
        rendreFil();
        chargerConversations();
        statut('Nouvelle conversation. Posez votre question.');
    });

    rendreFil();
    chargerConversations();

    statut("Prêt. Les réponses citent leurs sources internes lorsqu'elles en utilisent.");
}
