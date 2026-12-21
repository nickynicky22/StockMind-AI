/**
 * StockMind AI — actions Ventes : nouvelle commande, réservation, expédition, annulation.
 */

import { apiCall, notify, notifyError, openModal, closeModal, modalError, responseMessage } from './actions.js';
import { toast } from './toast.js';

function todayIso() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function initSales() {
    const modal = document.getElementById('modal-so');
    const form = document.getElementById('form-so');

    if (modal && form) {
        const container = form.querySelector('[data-lines]');
        const addBtn = form.querySelector('[data-add-line]');
        const tpl = document.getElementById('tpl-so-line');

        const bindRow = (row) => {
            row.querySelector('.line-row__del')?.addEventListener('click', () => {
                if (container.querySelectorAll('.line-row').length > 1) {
                    row.remove();
                } else {
                    row.querySelectorAll('input').forEach((i) => {
                        i.value = '';
                    });
                }
            });
            const select = row.querySelector('select[name="product_id"]');
            const price = row.querySelector('input[name="unit_price"]');
            select?.addEventListener('change', () => {
                const base = Number(select.selectedOptions[0]?.dataset.price || 0);
                if (price && base > 0) price.value = base;
            });
        };

        container.querySelectorAll('.line-row').forEach(bindRow);
        addBtn?.addEventListener('click', () => {
            if (!tpl) return;
            const frag = tpl.content.cloneNode(true);
            container.appendChild(frag);
            const row = container.lastElementChild;
            if (row) bindRow(row);
        });

        const dateInput = form.querySelector('[name="requested_date"]');
        if (dateInput && !dateInput.value) dateInput.value = '';

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            modalError(modal, '');
            const data = new FormData(form);
            const customerId = Number(data.get('customer_id') || 0);
            const warehouseId = Number(data.get('warehouse_id') || 0);
            const lines = Array.from(container.querySelectorAll('.line-row'))
                .map((row) => {
                    const sel = row.querySelector('[name="product_id"]');
                    const priceRaw = Number(row.querySelector('[name="unit_price"]')?.value || 0);
                    const base = Number(sel?.selectedOptions[0]?.dataset.price || 0);
                    const price = priceRaw > 0 ? priceRaw : base;
                    return {
                        product_id: Number(sel?.value || 0),
                        quantity: Number(row.querySelector('[name="quantity"]')?.value || 0),
                        unit_price: price > 0 ? price : undefined,
                    };
                })
                .filter((l) => l.product_id > 0 && l.quantity > 0);

            if (!customerId || !warehouseId) {
                modalError(modal, 'Choisissez un client et un entrepôt.');
                return;
            }
            if (lines.length === 0) {
                modalError(modal, 'Ajoutez au moins une ligne avec un produit et une quantité.');
                return;
            }
            const body = { customer_id: customerId, warehouse_id: warehouseId, lines };
            const requested = String(data.get('requested_date') || '').trim();
            if (requested) body.requested_date = requested;

            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', 'sales/orders', body);
                toast({
                    title: 'Commande créée',
                    text: responseMessage(res, 'La commande a été enregistrée.'),
                    variant: 'success',
                });
                closeModal(modal);
                window.setTimeout(() => window.location.reload(), 600);
            } catch (err) {
                modalError(modal, err?.message || 'Création impossible.');
                notifyError(err, 'Création impossible');
            } finally {
                submit.disabled = false;
            }
        });
    }

    /* Actions par ligne */
    document.querySelectorAll('.js-so-action').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const action = btn.dataset.action;
            if (!id || !action) return;

            let body = {};
            if (action === 'cancel') {
                const reason = window.prompt(
                    'Motif d’annulation de la commande :',
                    'Annulation demandée par le client'
                );
                if (reason === null) return;
                if (reason.trim() === '') {
                    window.alert('Un motif est requis.');
                    return;
                }
                body = { reason: reason.trim() };
            }
            if (!window.confirm(btn.dataset.confirm || 'Confirmer cette action ?')) return;

            btn.disabled = true;
            try {
                const res = await apiCall('POST', `sales/orders/${id}/${action}`, body);
                notify(responseMessage(res, 'Opération effectuée.'), 'success');
                window.setTimeout(() => window.location.reload(), 550);
            } catch (err) {
                notifyError(err, 'Action impossible');
                btn.disabled = false;
            }
        });
    });
}

if (new URLSearchParams(window.location.search).has('new')) {
    const openNew = document.getElementById('btn-new-so');
    if (openNew) window.setTimeout(() => openNew.click(), 150);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSales, { once: true });
} else {
    initSales();
}
