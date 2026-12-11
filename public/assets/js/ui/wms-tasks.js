/**
 * StockMind AI — écran WMS détaillé (tâches ligne par ligne).
 *
 * La page est rendue par le serveur ; ce module porte uniquement les
 * transitions d'exécution :
 *
 *   POST /api/wms/tasks/{id}/assign      s'assigner la tâche  (wms.assign)
 *   POST /api/wms/tasks/{id}/start       démarrer la tâche    (wms.pick)
 *   POST /api/wms/tasks/{id}/complete    terminer la tâche    (wms.pick)
 *   POST /api/wms/lines/{lineId}/complete  valider une ligne  (wms.pick)
 *
 * Les boutons ne sont rendus que si le rôle porte la permission (Rbac côté
 * serveur) et si l'état de la tâche autorise la transition ; l'API revérifie
 * le tout, masquer un bouton n'étant jamais un contrôle d'accès.
 */

import { post } from '../core/api.js';
import { toast } from './toast.js';

const MESSAGES = {
    assign: 'Tâche assignée à votre compte.',
    start: 'Tâche démarrée.',
    complete: 'Tâche clôturée (statut calculé selon les lignes restantes).',
    line: 'Ligne validée : le mouvement de stock est enregistré.',
};

document.addEventListener('click', async (event) => {
    const cible = event.target;
    if (!(cible instanceof Element)) {
        return;
    }

    const bouton = cible.closest('[data-wms-action]');
    if (bouton === null) {
        return;
    }

    event.preventDefault();
    const action = bouton.getAttribute('data-wms-action');
    const taskId = bouton.getAttribute('data-task-id');
    const lineId = bouton.getAttribute('data-line-id');
    if (!action) {
        return;
    }

    bouton.disabled = true;

    try {
        if (action === 'line') {
            await post(`wms/lines/${lineId}/complete`, {});
        } else {
            await post(`wms/tasks/${taskId}/${action}`, {});
        }
        toast({ title: 'Action enregistrée', text: MESSAGES[action] ?? 'Mise à jour effectuée.', variant: 'success' });
        setTimeout(() => window.location.reload(), 500);
    } catch (err) {
        toast({ title: 'Action refusée', text: err?.message ?? 'L\'opération a été annulée.', variant: 'danger' });
        bouton.disabled = false;
    }
});
