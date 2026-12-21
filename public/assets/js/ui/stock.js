/**
 * StockMind AI — actions de la page Stock : ajustement et transfert.
 */

import { apiCall, notify, notifyError, openModal, closeModal, modalError } from './actions.js';

function fillContext(modal, trigger) {
    const info = modal.querySelector('[data-adjust-context]');
    if (info) {
        const name = trigger.dataset.productName || '';
        const loc = trigger.dataset.locationCode || '';
        const dispo = trigger.dataset.qty || '0';
        info.textContent = `${name} — ${loc} · disponible : ${dispo}`;
        info.hidden = false;
    }
}

function initStock() {
    const adjustModal = document.getElementById('modal-adjust');
    const adjustForm = document.getElementById('form-adjust');

    if (adjustModal && adjustForm) {
        const productSelect = adjustForm.querySelector('[name="product_id"]');
        const locationSelect = adjustForm.querySelector('[name="location_id"]');

        document.querySelectorAll('.js-adjust').forEach((btn) => {
            btn.addEventListener('click', () => {
                fillContext(adjustModal, btn);
                if (productSelect && btn.dataset.productId) productSelect.value = btn.dataset.productId;
                if (locationSelect && btn.dataset.locationId) locationSelect.value = btn.dataset.locationId;
                const reason = adjustForm.querySelector('[name="reason"]');
                if (reason && !reason.value) reason.value = 'Ajustement manuel';
                adjustForm.querySelector('[name="direction"]').value = btn.dataset.direction || 'IN';
                adjustForm.querySelector('[name="quantity"]').value = '';
                openModal(adjustModal);
                adjustForm.querySelector('[name="quantity"]')?.focus();
            });
        });

        adjustForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            modalError(adjustModal, '');
            const data = new FormData(adjustForm);
            const productId = Number(data.get('product_id') || 0);
            const locationId = Number(data.get('location_id') || 0);
            const quantity = Number(String(data.get('quantity') || '').replace(',', '.'));
            const direction = String(data.get('direction') || 'IN');
            const reason = String(data.get('reason') || '').trim();

            if (!productId || !locationId || !(quantity > 0) || reason.length < 3) {
                modalError(adjustModal, 'Choisissez un produit, un emplacement, une quantité positive et un motif.');
                return;
            }

            const submit = adjustForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', 'stock/adjust', {
                    product_id: productId,
                    location_id: locationId,
                    quantity,
                    direction,
                    reason,
                });
                notify(res?.message || 'Stock ajusté.', 'success');
                closeModal(adjustModal);
                window.setTimeout(() => window.location.reload(), 500);
            } catch (err) {
                modalError(adjustModal, err?.message || 'Ajustement impossible.');
                notifyError(err, 'Ajustement impossible');
            } finally {
                submit.disabled = false;
            }
        });
    }

    const transferModal = document.getElementById('modal-transfer');
    const transferForm = document.getElementById('form-transfer');
    if (transferModal && transferForm) {
        document.querySelectorAll('.js-transfer').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (btn.dataset.productId)
                    transferForm.querySelector('[name="product_id"]').value = btn.dataset.productId;
                if (btn.dataset.locationId)
                    transferForm.querySelector('[name="from_location_id"]').value = btn.dataset.locationId;
                const ctx = transferModal.querySelector('[data-adjust-context]');
                if (ctx) {
                    ctx.textContent = `${btn.dataset.productName || ''} — depuis ${btn.dataset.locationCode || ''} · disponible : ${btn.dataset.qty || '0'}`;
                    ctx.hidden = false;
                }
                openModal(transferModal);
            });
        });

        transferForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            modalError(transferModal, '');
            const data = new FormData(transferForm);
            const body = {
                product_id: Number(data.get('product_id') || 0),
                from_location_id: Number(data.get('from_location_id') || 0),
                to_location_id: Number(data.get('to_location_id') || 0),
                quantity: Number(String(data.get('quantity') || '').replace(',', '.')),
                reason: String(data.get('reason') || '').trim() || 'Transfert manuel',
            };
            if (!body.product_id || !body.from_location_id || !body.to_location_id || !(body.quantity > 0)) {
                modalError(transferModal, 'Renseignez le produit, les deux emplacements et une quantité positive.');
                return;
            }
            if (body.from_location_id === body.to_location_id) {
                modalError(transferModal, 'Les emplacements de départ et d’arrivée doivent être différents.');
                return;
            }
            const submit = transferForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', 'stock/transfer', body);
                notify(res?.message || 'Transfert enregistré.', 'success');
                closeModal(transferModal);
                window.setTimeout(() => window.location.reload(), 500);
            } catch (err) {
                modalError(transferModal, err?.message || 'Transfert impossible.');
                notifyError(err, 'Transfert impossible');
            } finally {
                submit.disabled = false;
            }
        });
    }
}

if (new URLSearchParams(window.location.search).has('adjust')) {
    const openAdjust = document.getElementById('btn-open-adjust');
    if (openAdjust) window.setTimeout(() => openAdjust.click(), 150);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initStock, { once: true });
} else {
    initStock();
}
