/**
 * StockMind AI — matrice des rôles et permissions.
 *
 * La page rend la matrice complète côté serveur (une case par couple
 * rôle / permission). Ce module ne fait que :
 *   - tenir à jour le compteur de permissions accordées par rôle ;
 *   - filtrer les lignes par module, code ou description ;
 *   - enregistrer une colonne entière via
 *     PUT /api/admin/roles/{id}/permissions { permission_codes: [...] }.
 *
 * Le rôle ADMIN est rendu en cases désactivées : l'API refuse d'ailleurs de
 * modifier ses permissions (409). Le serveur revérifie `users.manage_roles` à
 * chaque écriture ; désactiver un bouton n'est qu'un confort d'affichage.
 */

import { put } from '../core/api.js';
import { qs, qsa, on } from '../core/dom.js';
import { toast } from './toast.js';

const table = qs('#permission-matrix');

if (table !== null) {
    const cases = () => qsa('input[type="checkbox"][data-role]', table);

    /** Compte les permissions cochées par rôle. */
    function rafraichirCompteurs() {
        const totaux = new Map();

        for (const c of cases()) {
            const role = c.getAttribute('data-role');
            if (!role) continue;
            totaux.set(role, (totaux.get(role) ?? 0) + (c.checked ? 1 : 0));
        }

        for (const [role, total] of totaux) {
            const compteur = qs(`[data-role-count="${CSS.escape(role)}"]`, table);
            if (compteur !== null) {
                compteur.textContent = `${total} permission(s)`;
            }
        }
    }

    /** Filtre les lignes de permission, puis masque les modules vides. */
    function filtrer(terme) {
        const recherche = terme.trim().toLowerCase();

        for (const ligne of qsa('tr[data-perm-row]', table)) {
            const texte = (ligne.textContent ?? '').toLowerCase();
            ligne.classList.toggle('matrix-row--hidden', recherche !== '' && !texte.includes(recherche));
        }

        for (const entete of qsa('tr.matrix-module', table)) {
            let suivante = entete.nextElementSibling;
            let visible = false;
            while (suivante !== null && !suivante.classList.contains('matrix-module')) {
                if (!suivante.classList.contains('matrix-row--hidden')) {
                    visible = true;
                    break;
                }
                suivante = suivante.nextElementSibling;
            }
            entete.classList.toggle('matrix-row--hidden', !visible);
        }
    }

    const champFiltre = qs('#matrix-filter');
    if (champFiltre !== null) {
        on(champFiltre, 'input', (event) => {
            const cible = event.target;
            if (cible instanceof HTMLInputElement) {
                filtrer(cible.value);
            }
        });
    }

    on(table, 'change', (event) => {
        if (event.target instanceof HTMLInputElement) {
            rafraichirCompteurs();
        }
    });

    // Enregistrement d'une colonne : les cases décochées sont retirées du rôle.
    on(table, 'click', async (event) => {
        const bouton = event.target instanceof Element ? event.target.closest('[data-save-role]') : null;
        if (bouton === null) return;

        const role = bouton.getAttribute('data-save-role');
        if (!role) return;

        const codes = cases()
            .filter((c) => c.getAttribute('data-role') === role && c.checked)
            .map((c) => c.value);

        bouton.disabled = true;
        const libelle = bouton.textContent;
        bouton.textContent = 'Enregistrement…';

        try {
            await put(`admin/roles/${encodeURIComponent(role)}/permissions`, { permission_codes: codes });
            // Le menu et les boutons dépendent des permissions du rôle courant :
            // un rechargement garantit que l'écran reflète l'état réellement stocké.
            toast({ title: 'Permissions enregistrées', variant: 'success' });
            window.setTimeout(() => window.location.reload(), 500);
        } catch (erreur) {
            toast({
                title: 'Enregistrement refusé',
                text: String(erreur?.message ?? "Les permissions n'ont pas pu être enregistrées."),
                variant: 'danger',
            });
            bouton.disabled = false;
            bouton.textContent = libelle;
        }
    });

    rafraichirCompteurs();
}
