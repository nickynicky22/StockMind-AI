/**
 * StockMind AI — référentiels modifiables.
 *
 * L'écran de référentiel est rendu par le serveur : la page publie la
 * description des champs (`#ref-config`) et les lignes affichées (`#ref-lignes`)
 * dans deux blocs JSON. Ce module ne fait que la saisie : il ouvre la modale,
 * pose les valeurs, envoie la requête et affiche la réponse.
 *
 *   POST   /api/catalog/{ressource}        création
 *   PUT    /api/catalog/{ressource}/{id}   modification
 *   DELETE /api/catalog/{ressource}/{id}   suppression
 *
 * Règles appliquées :
 *   - un champ vide part en `null` : l'API distingue « non fourni » de
 *     « vidé volontairement », une chaîne vide échouerait la validation
 *     numérique ou obligatoire ;
 *   - les erreurs 422 de l'API sont replacées sous le champ concerné, en plus
 *     du bandeau de synthèse ;
 *   - les boutons n'existent que si le rôle porte la permission, et l'API la
 *     revérifie : masquer un bouton n'est jamais un contrôle d'accès.
 */

import { post, put, del } from '../core/api.js';
import { qs, qsa, on } from '../core/dom.js';
import { openOverlay, closeOverlay, initOverlays } from './overlay.js';
import { toast } from './toast.js';

const etat = {
    config: null,
    lignes: new Map(),
    mode: 'creation',
    id: null,
};

/** Lit un bloc JSON publié par la page. */
function lireJson(selecteur) {
    const noeud = qs(selecteur);
    if (noeud === null) return null;

    try {
        return JSON.parse(noeud.textContent || 'null');
    } catch {
        return null;
    }
}

/** Sélecteur du contrôle d'un champ, échappé pour les identifiants exotiques. */
function selecteurChamp(cle) {
    return `#ref-${CSS.escape(cle)}`;
}

/** Affiche ou efface le message d'erreur d'un champ. */
function erreurChamp(cle, message) {
    const enveloppe = qs(`.field[data-champ="${CSS.escape(cle)}"]`);
    if (enveloppe === null) return;

    const zone = enveloppe.querySelector('[data-erreur]');
    enveloppe.classList.toggle('field--invalid', Boolean(message));
    if (zone !== null) {
        zone.textContent = message ?? '';
        zone.hidden = !message;
    }
}

/** Efface toutes les erreurs affichées. */
function effacerErreurs() {
    qsa('.field--invalid').forEach((enveloppe) => enveloppe.classList.remove('field--invalid'));
    qsa('[data-erreur]').forEach((zone) => {
        zone.textContent = '';
        zone.hidden = true;
    });

    const synthese = qs('#ref-erreurs');
    if (synthese !== null) {
        synthese.hidden = true;
        synthese.textContent = '';
    }
}

/** Bandeau de synthèse : phrase déjà rédigée par l'appelant. */
function syntheseErreurs(texte) {
    const synthese = qs('#ref-erreurs');
    if (synthese === null) return;

    synthese.textContent = texte;
    synthese.hidden = false;
}

/**
 * Filtre le select d'un champ selon la valeur de son champ de rattachement.
 *
 * Un contact se rattache à un fournisseur OU à un client : la liste des tiers
 * ne doit proposer que la famille choisie, faute de quoi l'API refuserait la
 * référence (clé étrangère inexistante).
 */
function appliquerDependance() {
    const cible = qs('[data-depend-de]');
    if (cible === null) return;

    const source = qs(selecteurChamp(cible.dataset.dependDe || ''));
    const famille = source === null ? '' : source.value;

    Array.from(cible.options).forEach((option) => {
        const groupe = option.dataset.groupe || null;
        if (groupe === null) return;

        const visible = famille === '' || groupe === famille;
        option.hidden = !visible;
        option.disabled = !visible;
    });

    // La sélection courante peut appartenir à l'autre famille : on la libère
    // plutôt que de laisser une valeur invisible dans le formulaire.
    const choisie = Array.from(cible.selectedOptions)[0];
    if (choisie !== undefined && choisie.dataset.groupe && choisie.dataset.groupe !== famille) {
        cible.value = '';
    }
}

/** Pose la valeur d'un champ dans le formulaire. */
function poserValeur(champ, valeur) {
    const controle = qs(selecteurChamp(champ.cle));
    if (controle === null) return;

    if (champ.type === 'checkbox') {
        controle.checked = valeur !== null && Number(valeur) === 1;
        return;
    }

    controle.value = valeur === null || valeur === undefined ? '' : String(valeur);
}

/** Ouvre la modale, vide (création) ou pré-remplie (modification). */
function ouvrir(mode, id = null) {
    const modale = qs('#modal-reference');
    const formulaire = qs('#ref-form');
    if (modale === null || formulaire === null) return;

    etat.mode = mode;
    etat.id = id;
    effacerErreurs();

    const titre = qs('#modal-reference-titre');
    if (titre !== null) {
        titre.textContent = mode === 'creation' ? 'Ajouter un enregistrement' : "Modifier l'enregistrement";
    }

    const enregistrement = mode === 'modification' ? (etat.lignes.get(Number(id)) ?? null) : null;

    etat.config.champs.forEach((champ) => {
        poserValeur(champ, enregistrement === null ? null : (enregistrement[champ.cle] ?? null));
    });

    appliquerDependance();

    const soumettre = qs('#ref-submit');
    if (soumettre !== null) {
        soumettre.disabled = false;
        soumettre.textContent = mode === 'creation' ? 'Créer' : 'Enregistrer';
    }

    const premier = formulaire.querySelector('input:not([type=checkbox]), select, textarea');
    openOverlay(modale, mode === 'creation' ? qs('#ref-create') : null);
    if (premier !== null) {
        window.requestAnimationFrame(() => premier.focus());
    }
}

/**
 * Valeur envoyée pour un champ : nombre pour un champ numérique, 1/0 pour une
 * case à cocher, null pour un champ laissé vide.
 */
function valeurEnvoyee(champ) {
    const controle = qs(selecteurChamp(champ.cle));
    if (controle === null) return { valeur: null, erreur: null };

    if (champ.type === 'checkbox') {
        return { valeur: controle.checked ? 1 : 0, erreur: null };
    }

    const brut = String(controle.value ?? '').trim();

    if (brut === '') {
        // Les champs obligatoires sont signalés avant l'appel : l'API reste
        // l'autorité, mais une saisie vide évidente ne mérite pas un aller-retour.
        return {
            valeur: null,
            erreur: champ.requis ? `« ${champ.libelle || champ.cle} » est obligatoire.` : null,
        };
    }

    if (champ.type === 'json') {
        try {
            const objet = JSON.parse(brut);
            if (objet === null || typeof objet !== 'object' || Array.isArray(objet)) {
                return { valeur: brut, erreur: 'Un objet JSON est attendu, par exemple {"coloris": "Noir"}.' };
            }
        } catch {
            return { valeur: brut, erreur: 'JSON invalide : vérifiez les accolades, les guillemets et les virgules.' };
        }
        return { valeur: brut, erreur: null };
    }

    if (champ.type === 'number') {
        const nombre = Number(brut.replace(',', '.'));
        if (!Number.isFinite(nombre)) {
            return { valeur: brut, erreur: 'Une valeur numérique est attendue.' };
        }
        return { valeur: nombre, erreur: null };
    }

    return { valeur: brut, erreur: null };
}

/** Construit la charge utile et signale les champs refusés côté client. */
function collecter() {
    const charge = {};
    let invalide = false;

    etat.config.champs.forEach((champ) => {
        const { valeur, erreur } = valeurEnvoyee(champ);
        if (erreur !== null) {
            erreurChamp(champ.cle, erreur);
            invalide = true;
            return;
        }
        charge[champ.cle] = valeur;
    });

    return { charge, invalide };
}

/** Envoie le formulaire et applique la réponse de l'API. */
async function soumettre(evenement) {
    evenement.preventDefault();

    if (etat.config.droits.creer !== true && etat.mode === 'creation') return;
    if (etat.config.droits.modifier !== true && etat.mode === 'modification') return;

    effacerErreurs();
    const { charge, invalide } = collecter();

    if (invalide) {
        syntheseErreurs('Corrigez les champs signalés ci-dessous.');
        return;
    }

    const bouton = qs('#ref-submit');
    if (bouton !== null) {
        bouton.disabled = true;
        bouton.textContent = 'Enregistrement…';
    }

    try {
        if (etat.mode === 'creation') {
            await post(`catalog/${etat.config.ressource}`, charge);
            toast({ title: 'Enregistrement créé', variant: 'success' });
        } else {
            await put(`catalog/${etat.config.ressource}/${etat.id}`, charge);
            toast({ title: 'Enregistrement mis à jour', variant: 'success' });
        }

        closeOverlay();
        // Rechargement de l'URL courante : la recherche et la pagination en cours
        // sont conservées, et la liste reflète la valeur réellement enregistrée.
        window.setTimeout(() => window.location.reload(), 400);
    } catch (erreur) {
        afficherEchec(erreur);
        if (bouton !== null) {
            bouton.disabled = false;
            bouton.textContent = etat.mode === 'creation' ? 'Créer' : 'Enregistrer';
        }
    }
}

/** Affiche l'échec d'une requête : détail des champs ou message global. */
function afficherEchec(erreur) {
    const details = erreur?.details;
    const messages = [];

    if (details !== null && typeof details === 'object') {
        Object.entries(details).forEach(([champ, liste]) => {
            const texte = Array.isArray(liste) ? String(liste[0] ?? '') : String(liste);
            messages.push(texte);
            if (etat.config.champs.some((champDecrit) => champDecrit.cle === champ)) {
                erreurChamp(champ, texte);
            }
        });
    }

    const global = String(erreur?.message ?? "L'opération a été refusée.");
    toast({ title: 'Enregistrement refusé', text: global, variant: 'danger' });

    if (messages.length > 0) {
        syntheseErreurs(
            messages.length === 1 ? messages[0] : `${messages.length} valeurs ont été refusées : ${messages.join(' ')}`
        );
    }
}

/** Ouvre la confirmation de suppression. */
function demanderSuppression(bouton) {
    const modale = qs('#modal-suppression');
    if (modale === null) return;

    etat.id = Number(bouton.dataset.refDelete);
    const libelle = qs('#ref-suppression-libelle');
    if (libelle !== null) {
        const etiquette = bouton.dataset.refLibelle || '#' + etat.id;
        libelle.textContent = `${etiquette} (fiche n° ${etat.id})`;
    }

    const zone = qs('#ref-suppression-erreur');
    if (zone !== null) {
        zone.hidden = true;
        zone.textContent = '';
    }

    openOverlay(modale, bouton);
}

/** Confirme la suppression. */
async function confirmerSuppression() {
    const bouton = qs('#ref-supprimer-confirme');
    if (bouton !== null) {
        bouton.disabled = true;
        bouton.textContent = 'Suppression…';
    }

    try {
        await del(`catalog/${etat.config.ressource}/${etat.id}`);
        toast({ title: 'Enregistrement supprimé', variant: 'success' });
        closeOverlay();
        window.setTimeout(() => window.location.reload(), 400);
    } catch (erreur) {
        toast({
            title: 'Suppression refusée',
            text: String(erreur?.message ?? "L'enregistrement n'a pas pu être supprimé."),
            variant: 'danger',
        });

        const zone = qs('#ref-suppression-erreur');
        if (zone !== null) {
            zone.textContent = String(erreur?.message ?? 'Suppression refusée.');
            zone.hidden = false;
        }
    } finally {
        if (bouton !== null) {
            bouton.disabled = false;
            bouton.textContent = 'Supprimer';
        }
    }
}

/** Branche l'écran sur les données publiées par la page. */
export function initReferenceCrud() {
    const config = lireJson('#ref-config');
    if (config === null || typeof config.ressource !== 'string' || config.ressource === '') {
        return;
    }

    config.champs = Array.isArray(config.champs) ? config.champs : [];
    config.droits = config.droits ?? { creer: false, modifier: false, supprimer: false };
    etat.config = config;

    const lignes = lireJson('#ref-lignes');
    (Array.isArray(lignes) ? lignes : []).forEach((ligne) => {
        if (ligne !== null && typeof ligne === 'object' && ligne.id !== undefined) {
            etat.lignes.set(Number(ligne.id), ligne);
        }
    });

    initOverlays();

    on(document, 'click', (evenement) => {
        const cible = evenement.target;
        if (!(cible instanceof Element)) return;

        const creation = cible.closest('#ref-create');
        if (creation !== null) {
            evenement.preventDefault();
            ouvrir('creation');
            return;
        }

        const modification = cible.closest('[data-ref-edit]');
        if (modification !== null) {
            evenement.preventDefault();
            ouvrir('modification', Number(modification.dataset.refEdit));
            return;
        }

        const suppression = cible.closest('[data-ref-delete]');
        if (suppression !== null) {
            evenement.preventDefault();
            demanderSuppression(suppression);
        }
    });

    const formulaire = qs('#ref-form');
    if (formulaire !== null) {
        on(formulaire, 'submit', soumettre);

        const dependance = qs('[data-depend-de]');
        if (dependance !== null) {
            const source = qs(selecteurChamp(dependance.dataset.dependDe || ''));
            if (source !== null) {
                on(source, 'change', appliquerDependance);
            }
        }
    }

    const confirmer = qs('#ref-supprimer-confirme');
    if (confirmer !== null) {
        on(confirmer, 'click', confirmerSuppression);
    }
}
