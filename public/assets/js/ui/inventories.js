/**
 * StockMind AI — actions Inventaires : création, comptage des lignes, validation.
 */

import { apiCall, notify, notifyError, openModal, closeModal, modalError, responseMessage } from './actions.js';
import { toast } from './toast.js';

function fmtQty(v) {
    const n = Number(v || 0);
    return Number.isFinite(n) ? n.toLocaleString('fr-FR', { maximumFractionDigits: 3 }) : '0';
}

function initInventories() {
    /* --- Création d'un inventaire --- */
    const createModal = document.getElementById('modal-inv');
    const createForm = document.getElementById('form-inv');
    if (createModal && createForm) {
        createForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            modalError(createModal, '');
            const data = new FormData(createForm);
            const body = {
                warehouse_id: Number(data.get('warehouse_id') || 0),
                inventory_type: String(data.get('inventory_type') || 'FULL'),
            };
            const categoryId = Number(data.get('category_id') || 0);
            if (categoryId > 0) body.category_id = categoryId;
            const planned = String(data.get('planned_date') || '').trim();
            if (planned) body.planned_date = planned;
            if (!body.warehouse_id) {
                modalError(createModal, 'Choisissez un entrepôt.');
                return;
            }
            const submit = createForm.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const res = await apiCall('POST', 'inventories', body);
                toast({
                    title: 'Inventaire créé',
                    text: responseMessage(res, 'Le snapshot du stock est prêt à être compté.'),
                    variant: 'success',
                });
                closeModal(createModal);
                window.setTimeout(() => window.location.reload(), 550);
            } catch (err) {
                modalError(createModal, err?.message || 'Création impossible.');
                notifyError(err, 'Création impossible');
            } finally {
                submit.disabled = false;
            }
        });
    }

    /* --- Comptage d'un inventaire --- */
    const countModal = document.getElementById('modal-count');
    const countList = document.getElementById('count-lines');
    const countHead = countModal?.querySelector('[data-count-head]');
    const validateBtn = document.getElementById('btn-validate-inv');
    let currentId = null;
    let currentStatus = null;
    let canCount = false;
    let canValidate = false;

    async function refreshDetail(id) {
        const res = await apiCall('GET', `inventories/${id}`);
        const inv = res?.data || {};
        currentStatus = inv.status || '';
        const lignes = inv.lignes || [];
        const counted = lignes.filter((l) => l.status !== 'PENDING').length;
        const editable = ['IN_PROGRESS', 'OPEN', 'REVIEW'].includes(currentStatus);

        if (countHead) {
            countHead.textContent = `${inv.reference || 'Inventaire'} · ${inv.warehouse_name || ''} · ${counted}/${lignes.length} ligne(s) comptée(s)`;
        }
        if (validateBtn) {
            validateBtn.hidden = !(canValidate && editable && lignes.length > 0);
        }
        if (!countList) return;
        countList.replaceChildren();

        if (!lignes.length) {
            countList.innerHTML =
                '<p class="field__hint">Aucune ligne dans cet inventaire (stock vide sur le périmètre choisi).</p>';
            return;
        }

        lignes.forEach((l) => {
            const row = document.createElement('div');
            row.className = 'count-row';
            row.dataset.lineId = String(l.id);

            const info = document.createElement('div');
            info.className = 'count-row__info';
            const title = document.createElement('div');
            title.className = 'cell-main';
            title.style.fontSize = '13px';
            title.textContent = l.product_name || 'Produit #' + l.product_id;
            const sub = document.createElement('div');
            sub.className = 'line-caption';
            sub.textContent = `${l.sku || ''} · ${l.location_code || ''}${l.lot_number ? ' · lot ' + l.lot_number : ''} · théorique ${fmtQty(l.qty_expected)}`;
            info.append(title, sub);

            const inputWrap = document.createElement('div');
            inputWrap.className = 'count-row__input';
            const input = document.createElement('input');
            input.type = 'number';
            input.min = '0';
            input.step = 'any';
            input.placeholder = 'Compté';
            input.value =
                l.status !== 'PENDING' && l.qty_counted !== null && l.qty_counted !== undefined
                    ? String(Number(l.qty_counted))
                    : '';
            input.disabled = !editable || !canCount;
            input.setAttribute('aria-label', `Quantité comptée pour ${l.product_name || ''}`);
            const saveBtn = document.createElement('button');
            saveBtn.type = 'button';
            saveBtn.className = 'btn btn--sm btn--secondary';
            saveBtn.textContent = 'Enregistrer';
            saveBtn.disabled = !editable || !canCount;
            inputWrap.append(input, saveBtn);

            const state = document.createElement('div');
            state.className = 'count-row__state';
            const renderState = (line) => {
                state.replaceChildren();
                const isCounted = line.status !== 'PENDING';
                const pill = document.createElement('span');
                pill.className =
                    'status-pill ' +
                    (isCounted ? (Number(line.variance) === 0 ? 'status-pill--ok' : 'status-pill--warn') : '');
                pill.textContent = isCounted
                    ? Number(line.variance) === 0
                        ? 'Conforme'
                        : `Écart ${Number(line.variance) > 0 ? '+' : ''}${fmtQty(line.variance)}`
                    : 'À compter';
                state.append(pill);
            };
            renderState(l);

            saveBtn.addEventListener('click', async () => {
                const raw = String(input.value).trim().replace(',', '.');
                if (raw === '' || Number.isNaN(Number(raw)) || Number(raw) < 0) {
                    notify('Quantité invalide', 'warning', 'Saisissez une quantité comptée positive ou nulle.');
                    input.focus();
                    return;
                }
                saveBtn.disabled = true;
                try {
                    const out = await apiCall('POST', `inventories/${id}/count`, {
                        line_id: Number(l.id),
                        qty_counted: Number(raw),
                    });
                    const line = out?.data?.ligne || out?.data;
                    if (line && typeof line === 'object') {
                        l.qty_counted = line.qty_counted ?? Number(raw);
                        l.variance = line.variance ?? Number(raw) - Number(l.qty_expected || 0);
                        l.status = line.status || 'COUNTED';
                        renderState(l);
                    } else {
                        l.qty_counted = Number(raw);
                        l.variance = Number(raw) - Number(l.qty_expected || 0);
                        l.status = 'COUNTED';
                        renderState(l);
                    }
                    notify(responseMessage(out, 'Comptage enregistré.'), 'success');
                    input.value = String(Number(l.qty_counted));
                } catch (err) {
                    notifyError(err, 'Comptage impossible');
                } finally {
                    saveBtn.disabled = false;
                }
            });

            row.append(info, inputWrap, state);
            countList.appendChild(row);
        });
    }

    document.querySelectorAll('.js-inv-count').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            if (!id || !countModal || !countList) return;
            currentId = id;
            canCount = btn.dataset.canCount === '1';
            canValidate = btn.dataset.canValidate === '1';
            countList.innerHTML = '<p class="field__hint">Chargement des lignes…</p>';
            modalError(countModal, '');
            openModal(countModal);
            try {
                await refreshDetail(id);
            } catch (err) {
                countList.replaceChildren();
                modalError(countModal, err?.message || 'Chargement impossible.');
                notifyError(err, 'Chargement impossible');
            }
        });
    });

    validateBtn?.addEventListener('click', async () => {
        if (!currentId) return;
        if (
            !window.confirm(
                'Valider cet inventaire ? Les écarts seront appliqués au stock. Cette action est définitive.'
            )
        )
            return;
        validateBtn.disabled = true;
        try {
            const res = await apiCall('POST', `inventories/${currentId}/validate`, {});
            const data = res?.data || {};
            toast({
                title: 'Inventaire validé',
                text: responseMessage(res, `${data.ajustements_appliques ?? ''} écart(s) appliqué(s).`),
                variant: 'success',
            });
            closeModal(countModal);
            window.setTimeout(() => window.location.reload(), 650);
        } catch (err) {
            notifyError(err, 'Validation impossible');
            validateBtn.disabled = false;
        }
    });
}

if (new URLSearchParams(window.location.search).has('new')) {
    const openNew = document.getElementById('btn-new-inv');
    if (openNew) window.setTimeout(() => openNew.click(), 150);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initInventories, { once: true });
} else {
    initInventories();
}
