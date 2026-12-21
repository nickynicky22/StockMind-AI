/**
 * StockMind AI — actions Achats : nouvelle commande, statuts, réception.
 */

import { apiCall, notify, notifyError, openModal, closeModal, modalError, responseMessage } from './actions.js';
import { toast } from './toast.js';

const fmtQty = (v) => {
    const n = Number(v || 0);
    return Number.isFinite(n) ? n.toLocaleString('fr-FR', { maximumFractionDigits: 2 }) : '0';
};

function todayIso() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function initLinesForm(root, { addSelector, containerSelector, templateId }) {
    const container = root.querySelector(containerSelector);
    const addBtn = root.querySelector(addSelector);
    const tpl = document.getElementById(templateId);

    const bindRemove = (row) => {
        row.querySelector('.line-row__del')?.addEventListener('click', () => {
            if (container.querySelectorAll('.line-row').length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input').forEach((i) => {
                    i.value = '';
                });
            }
            root.dispatchEvent(new CustomEvent('sm:lines-changed'));
        });
    };

    const bindPrice = (row) => {
        const select = row.querySelector('select[name="product_id"]');
        const price = row.querySelector('input[name="unit_price"]');
        if (!select || !price) return;
        select.addEventListener('change', () => {
            const opt = select.selectedOptions[0];
            const base = Number(opt?.dataset.price || 0);
            if (base > 0) price.value = base;
        });
    };

    container.querySelectorAll('.line-row').forEach((row) => {
        bindRemove(row);
        bindPrice(row);
    });

    addBtn?.addEventListener('click', () => {
        if (!tpl) return;
        const frag = tpl.content.cloneNode(true);
        const row = frag.querySelector('.line-row');
        container.appendChild(frag);
        bindRemove(row);
        bindPrice(row);
    });

    return {
        getLines() {
            return Array.from(container.querySelectorAll('.line-row'))
                .map((row) => ({
                    product_id: Number(row.querySelector('[name="product_id"]')?.value || 0),
                    quantity: Number(row.querySelector('[name="quantity"]')?.value || 0),
                    unit_price: Number(row.querySelector('[name="unit_price"]')?.value || 0),
                }))
                .filter((l) => l.product_id > 0 && l.quantity > 0);
        },
    };
}

function initPurchasing() {
    /* --- Nouvelle commande fournisseur --- */
    const poModal = document.getElementById('modal-po');
    const poForm = document.getElementById('form-po');
    if (poModal && poForm) {
        const lines = initLinesForm(poForm, {
            addSelector: '[data-add-line]',
            containerSelector: '[data-lines]',
            templateId: 'tpl-po-line',
        });

        poForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            modalError(poModal, '');
            const data = new FormData(poForm);
            const supplierId = Number(data.get('supplier_id') || 0);
            const warehouseId = Number(data.get('warehouse_id') || 0);
            const expected = String(data.get('expected_date') || '').trim();
            const items = lines.getLines();
            if (!supplierId || !warehouseId) {
                modalError(poModal, 'Choisissez un fournisseur et un entrepôt.');
                return;
            }
            if (items.length === 0) {
                modalError(poModal, 'Ajoutez au moins une ligne avec un produit et une quantité.');
                return;
            }
            const body = {
                supplier_id: supplierId,
                warehouse_id: warehouseId,
                lines: Array.from(poForm.querySelectorAll('[data-lines] .line-row'))
                    .map((row) => {
                        const sel = row.querySelector('[name="product_id"]');
                        const priceRaw = Number(row.querySelector('[name="unit_price"]')?.value || 0);
                        const base = Number(sel?.selectedOptions[0]?.dataset.price || 0);
                        return {
                            product_id: Number(sel?.value || 0),
                            quantity: Number(row.querySelector('[name="quantity"]')?.value || 0),
                            unit_price: priceRaw > 0 ? priceRaw : base,
                        };
                    })
                    .filter((l) => l.product_id > 0 && l.quantity > 0),
            };
            if (expected) body.expected_date = expected;

            const submit = poForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', 'purchasing/orders', body);
                notify(responseMessage(res, 'Commande fournisseur créée.'), 'success');
                closeModal(poModal);
                window.setTimeout(() => window.location.reload(), 500);
            } catch (err) {
                modalError(poModal, err?.message || 'Création impossible.');
                notifyError(err, 'Création impossible');
            } finally {
                submit.disabled = false;
            }
        });
    }

    /* --- Changement de statut --- */
    document.querySelectorAll('.js-po-status').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const status = btn.dataset.status;
            if (!id || !status) return;

            let reason;
            if (status === 'CANCELLED' || status === 'DISPUTED') {
                reason = window.prompt(
                    status === 'CANCELLED' ? 'Motif d’annulation de la commande :' : 'Motif du litige :',
                    ''
                );
                if (reason === null) return;
                if (reason.trim() === '') {
                    window.alert('Un motif est requis.');
                    return;
                }
            }
            if (!window.confirm(btn.dataset.confirm || 'Confirmer ce changement de statut ?')) return;

            btn.disabled = true;
            try {
                const res = await apiCall('POST', `purchasing/orders/${id}/status`, { status, reason });
                notify(responseMessage(res, 'Statut mis à jour.'), 'success');
                window.setTimeout(() => window.location.reload(), 500);
            } catch (err) {
                notifyError(err, 'Changement de statut impossible');
                btn.disabled = false;
            }
        });
    });

    /* --- Réception --- */
    const receiveModal = document.getElementById('modal-receive');
    const receiveForm = document.getElementById('form-receive');
    const receiveLines = document.getElementById('receive-lines');
    const receiveHead = receiveModal?.querySelector('[data-receive-head]');
    let currentOrderId = null;

    document.querySelectorAll('.js-po-receive').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            if (!id || !receiveModal || !receiveLines) return;
            currentOrderId = id;
            if (receiveHead) receiveHead.textContent = `Commande ${btn.dataset.reference || '#' + id}`;
            receiveLines.replaceChildren();
            modalError(receiveModal, '');
            openModal(receiveModal);
            const submit = receiveForm?.querySelector('[type="submit"]');
            if (submit) submit.disabled = true;
            receiveLines.innerHTML = '<p class="field__hint">Chargement des lignes…</p>';

            try {
                const res = await apiCall('GET', `purchasing/orders/${id}`);
                const lignes = res?.data?.lignes || [];
                receiveLines.replaceChildren();
                if (!lignes.length) {
                    receiveLines.innerHTML = '<p class="field__hint">Aucune ligne à réceptionner.</p>';
                    return;
                }
                const dateInput = receiveForm.querySelector('[name="receipt_date"]');
                if (dateInput && !dateInput.value) dateInput.value = todayIso();

                lignes.forEach((l) => {
                    const row = document.createElement('div');
                    row.className = 'line-row line-row--receive';
                    row.dataset.productId = String(l.product_id || '');
                    const rest = Math.max(
                        0,
                        Number(l.qty_restante ?? Number(l.qty_ordered || 0) - Number(l.qty_received || 0))
                    );

                    const info = document.createElement('div');
                    const title = document.createElement('div');
                    title.className = 'cell-main';
                    title.style.fontSize = '13px';
                    title.textContent = l.product_name || 'Produit #' + l.product_id;
                    const sub = document.createElement('div');
                    sub.className = 'line-caption';
                    sub.textContent = `${l.sku || ''} · commandé ${fmtQty(l.qty_ordered)} · reçu ${fmtQty(l.qty_received)} · reste ${fmtQty(rest)}`;
                    info.append(title, sub);

                    const ordered = document.createElement('div');
                    ordered.className = 'line-caption';
                    ordered.textContent = 'Reçu';
                    const qtyIn = document.createElement('input');
                    qtyIn.type = 'number';
                    qtyIn.min = '0';
                    qtyIn.step = 'any';
                    qtyIn.name = 'qty_received';
                    qtyIn.value = rest > 0 ? String(rest) : '';
                    qtyIn.setAttribute('aria-label', `Quantité reçue pour ${l.product_name || ''}`);

                    const rejCap = document.createElement('div');
                    rejCap.className = 'line-caption';
                    rejCap.textContent = 'Rejeté';
                    const rejIn = document.createElement('input');
                    rejIn.type = 'number';
                    rejIn.min = '0';
                    rejIn.step = 'any';
                    rejIn.name = 'qty_rejected';
                    rejIn.value = '0';
                    rejIn.setAttribute('aria-label', `Quantité rejetée pour ${l.product_name || ''}`);

                    row.append(info, ordered, qtyIn, rejIn);
                    row._qtyIn = qtyIn;
                    row._rejIn = rejIn;
                    receiveLines.appendChild(row);
                });
                if (submit) submit.disabled = false;
                receiveLines.querySelector('input')?.focus();
            } catch (err) {
                receiveLines.replaceChildren();
                modalError(receiveModal, err?.message || 'Chargement des lignes impossible.');
                notifyError(err, 'Chargement impossible');
            }
        });
    });

    if (receiveForm && receiveModal) {
        receiveForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!currentOrderId) return;
            modalError(receiveModal, '');
            const rows = Array.from(receiveLines.querySelectorAll('.line-row'));
            const lines = rows
                .map((row) => ({
                    product_id: Number(row.dataset.productId || 0),
                    qty_received: Number(row._qtyIn?.value || 0),
                    qty_rejected: Number(row._rejIn?.value || 0),
                }))
                .filter((l) => l.product_id > 0 && (l.qty_received > 0 || l.qty_rejected > 0));

            if (lines.length === 0) {
                modalError(receiveModal, 'Saisissez au moins une quantité reçue ou rejetée.');
                return;
            }
            const dateInput = receiveForm.querySelector('[name="receipt_date"]');
            const body = { lines, header: { receipt_date: dateInput?.value || todayIso() } };

            const submit = receiveForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', `purchasing/orders/${currentOrderId}/receive`, body);
                toast({
                    title: 'Réception enregistrée',
                    text: responseMessage(res, 'Le stock a été mis à jour.'),
                    variant: 'success',
                });
                closeModal(receiveModal);
                window.setTimeout(() => window.location.reload(), 650);
            } catch (err) {
                modalError(receiveModal, err?.message || 'Réception impossible.');
                notifyError(err, 'Réception impossible');
                submit.disabled = false;
            }
        });
    }
}

if (new URLSearchParams(window.location.search).has('new')) {
    const openNew = document.getElementById('btn-new-po');
    if (openNew) window.setTimeout(() => openNew.click(), 150);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPurchasing, { once: true });
} else {
    initPurchasing();
}
