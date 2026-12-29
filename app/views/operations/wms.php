<?php
/**
 * WMS — réapprovisionnement des zones de prélèvement et cross-docking.
 *
 * Les analyses appellent les API /api/wms/replenishment et /api/wms/crossdock.
 * La création des tâches passe par /api/wms/replenishment/tasks et /api/wms/tasks.
 * Les tâches créées se pilotent ensuite dans « Tâches WMS » (/tasks).
 */
$entrepots      = $entrepots ?? [];
$produits       = $produits ?? [];
$peutReappro    = $peutReappro ?? false;
$peutCrossdock  = $peutCrossdock ?? false;
$peutCreerTache = $peutCreerTache ?? false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e((string) ($csrf ?? '')); ?>">
    <title>Réapprovisionnement &amp; cross-docking — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Réappro & cross-docking'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Entrepôt</span>
                        <h1 class="page-head__title">Réapprovisionnement &amp; cross-docking</h1>
                        <p class="page-head__desc">Détectez les besoins de réapprovisionnement des zones de prélèvement et les opportunités de cross-docking, puis créez les tâches WMS.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/tasks">Tâches WMS</a>
                    </div>
                </div>

                <div class="alert alert--neutral" id="wms-feedback" role="status" aria-live="polite" hidden style="margin-bottom: var(--sp-12);"></div>

                <section class="panel" style="margin-bottom: var(--sp-16);">
                    <div class="panel__header">
                        <div>
                            <h2 class="panel__title">Réapprovisionnement des zones de prélèvement</h2>
                            <p class="text-3" style="margin: 4px 0 0; font-size: 12.5px;">Produits dont le stock prélevable est inférieur au seuil (% du point de commande) alors qu'il reste du stock en réserve.</p>
                        </div>
                    </div>
                    <div class="panel__body">
                        <?php if (!$peutReappro): ?>
                            <div class="alert alert--neutral"><div class="alert__content"><p class="alert__text">Permission <code>wms.replenish</code> requise pour analyser et créer les tâches de réapprovisionnement.</p></div></div>
                        <?php else: ?>
                            <form id="rep-form" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: end;">
                                <div class="field" style="min-width: 240px;">
                                    <label class="field__label" for="rep-warehouse">Entrepôt</label>
                                    <select class="field__input" id="rep-warehouse" required>
                                        <option value="">— Choisir un entrepôt —</option>
                                        <?php foreach ($entrepots as $w): ?>
                                            <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field" style="max-width: 180px;">
                                    <label class="field__label" for="rep-threshold">Seuil (% du point de commande)</label>
                                    <input class="field__input" id="rep-threshold" type="number" min="1" max="100" step="1" value="20">
                                </div>
                                <button class="btn btn--primary" type="submit" id="rep-analyze">Analyser les besoins</button>
                            </form>
                            <p class="field__hint" id="rep-empty" hidden style="margin-top: var(--sp-12);">Aucun besoin de réapprovisionnement pour cet entrepôt à ce seuil.</p>
                            <div id="rep-result" hidden style="margin-top: var(--sp-12);">
                                <div class="table-wrap">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Produit</th>
                                                <th scope="col" class="num">Stock prélevable</th>
                                                <th scope="col" class="num">Stock réserve</th>
                                                <th scope="col" class="num">Point de commande</th>
                                            </tr>
                                        </thead>
                                        <tbody id="rep-body"></tbody>
                                    </table>
                                </div>
                                <div style="margin-top: var(--sp-12); display: flex; gap: var(--sp-8); align-items: center; flex-wrap: wrap;">
                                    <?php if ($peutCreerTache): ?>
                                        <button class="btn btn--primary" type="button" id="rep-create">Créer les tâches de réapprovisionnement</button>
                                    <?php else: ?>
                                        <span class="field__hint">Permission <code>wms.assign</code> requise pour créer les tâches.</span>
                                    <?php endif; ?>
                                    <span class="field__hint">Les tâches créées apparaissent dans « Tâches WMS » avec le type Réapprovisionnement.</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel__header">
                        <div>
                            <h2 class="panel__title">Cross-docking</h2>
                            <p class="text-3" style="margin: 4px 0 0; font-size: 12.5px;">Réorientation directe de marchandises reçues vers une commande client en attente, sans passage en stockage. Une tâche est créée automatiquement à la réception lorsqu'un produit reçu est attendu par une commande client.</p>
                        </div>
                    </div>
                    <div class="panel__body">
                        <?php if (!$peutCrossdock): ?>
                            <div class="alert alert--neutral"><div class="alert__content"><p class="alert__text">Permission <code>wms.crossdock</code> requise pour analyser les opportunités de cross-docking.</p></div></div>
                        <?php else: ?>
                            <form id="xd-form" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: end;">
                                <div class="field" style="min-width: 240px;">
                                    <label class="field__label" for="xd-warehouse">Entrepôt</label>
                                    <select class="field__input" id="xd-warehouse" required>
                                        <option value="">— Choisir un entrepôt —</option>
                                        <?php foreach ($entrepots as $w): ?>
                                            <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn--primary" type="submit" id="xd-analyze">Analyser les opportunités</button>
                            </form>
                            <p class="field__hint" id="xd-empty" hidden style="margin-top: var(--sp-12);">Aucune opportunité en attente : une tâche de cross-docking est créée automatiquement à la réception lorsqu'une commande client attend le produit. La liste montre les réceptions des 30 derniers jours sans tâche de cross-docking.</p>
                            <div id="xd-result" hidden style="margin-top: var(--sp-12);">
                                <div class="table-wrap">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Réception</th>
                                                <th scope="col">Produit</th>
                                                <th scope="col" class="num">Qté acceptée</th>
                                                <th scope="col">Commande client</th>
                                                <th scope="col">Client</th>
                                                <th scope="col" class="num">Qté en attente</th>
                                                <?php if ($peutCreerTache): ?><th scope="col">Action</th><?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody id="xd-body"></tbody>
                                    </table>
                                </div>
                            </div>

                            <?php if ($peutCreerTache): ?>
                            <hr style="margin: var(--sp-16) 0; border: 0; border-top: 1px solid var(--border-1);">
                            <h3 style="margin: 0 0 var(--sp-8); font-size: var(--fs-14);">Créer une tâche de cross-docking manuelle</h3>
                            <form id="xd-manual-form" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: end;">
                                <div class="field" style="min-width: 200px;">
                                    <label class="field__label" for="xd-m-warehouse">Entrepôt</label>
                                    <select class="field__input" id="xd-m-warehouse" required>
                                        <option value="">— Choisir —</option>
                                        <?php foreach ($entrepots as $w): ?>
                                            <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field" style="min-width: 280px;">
                                    <label class="field__label" for="xd-m-product">Produit</label>
                                    <select class="field__input" id="xd-m-product" required>
                                        <option value="">— Choisir un produit —</option>
                                        <?php foreach ($produits as $p): ?>
                                            <option value="<?php echo (int) $p['id']; ?>"><?php echo e((string) $p['sku'] . ' — ' . (string) $p['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field" style="max-width: 130px;">
                                    <label class="field__label" for="xd-m-qty">Quantité</label>
                                    <input class="field__input" id="xd-m-qty" type="number" min="0.01" step="0.01" value="1" required>
                                </div>
                                <div class="field" style="min-width: 190px;">
                                    <label class="field__label" for="xd-m-ref">Référence commande</label>
                                    <input class="field__input" id="xd-m-ref" type="text" maxlength="60" placeholder="Ex. SO-2026-000001">
                                </div>
                                <button class="btn btn--primary" type="submit" id="xd-m-submit">Créer la tâche</button>
                            </form>
                            <p class="field__hint" style="margin-top: var(--sp-6);">La quantité est dirigée vers la zone d'expédition (ou de colisage) de l'entrepôt. Validez ensuite la ligne dans « Tâches WMS ».</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const retour = document.getElementById('wms-feedback');
    const message = (texte, ok) => {
        if (!retour) return;
        retour.hidden = false;
        retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
        retour.textContent = texte;
    };
    const formatQty = (valeur) => {
        const n = Number(valeur) || 0;
        return n.toLocaleString('fr-FR', { maximumFractionDigits: 3 });
    };
    const cellule = (texte, classe = '') => {
        const td = document.createElement('td');
        if (classe) td.className = classe;
        td.textContent = texte;
        return td;
    };
    const appel = async (method, url, body = null) => {
        const res = await fetch(url, {
            method,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf,
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
        const data = await res.json().catch(() => null);
        return { res, data };
    };

    // ---- Réapprovisionnement -------------------------------------------
    const repForm = document.getElementById('rep-form');
    const repResult = document.getElementById('rep-result');
    const repBody = document.getElementById('rep-body');
    const repEmpty = document.getElementById('rep-empty');
    const repCreate = document.getElementById('rep-create');
    let derniereReponse = null;

    repForm?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const warehouseId = document.getElementById('rep-warehouse').value;
        const threshold = document.getElementById('rep-threshold').value || '20';
        if (!warehouseId) { message('Choisissez un entrepôt.', false); return; }
        const bouton = document.getElementById('rep-analyze');
        bouton.disabled = true;
        message('Analyse des besoins…', true);
        try {
            const { res, data } = await appel('GET', '/api/wms/replenishment?warehouse_id=' + encodeURIComponent(warehouseId) + '&threshold=' + encodeURIComponent(threshold));
            if (!res.ok || !data?.success) {
                message(data?.error?.message || 'L’analyse a échoué (HTTP ' + res.status + ').', false);
                return;
            }
            derniereReponse = warehouseId;
            repBody.replaceChildren();
            const besoins = data.data || [];
            besoins.forEach((b) => {
                const tr = document.createElement('tr');
                tr.appendChild(cellule((b.sku || '') + ' — ' + (b.name || '')));
                tr.appendChild(cellule(formatQty(b.qty_picking), 'num'));
                tr.appendChild(cellule(formatQty(b.qty_reserve), 'num'));
                tr.appendChild(cellule(formatQty(b.reorder_point), 'num'));
                repBody.appendChild(tr);
            });
            const vide = besoins.length === 0;
            if (repEmpty) repEmpty.hidden = !vide;
            if (repResult) repResult.hidden = vide;
            if (repCreate) repCreate.disabled = vide;
            message(vide ? 'Aucun besoin détecté pour cet entrepôt.' : besoins.length + ' besoin(s) de réapprovisionnement détecté(s).', true);
        } catch {
            message('L’analyse a échoué : réseau indisponible.', false);
        } finally {
            bouton.disabled = false;
        }
    });

    repCreate?.addEventListener('click', async () => {
        const warehouseId = document.getElementById('rep-warehouse').value || derniereReponse;
        if (!warehouseId) return;
        repCreate.disabled = true;
        try {
            const { res, data } = await appel('POST', '/api/wms/replenishment/tasks', { warehouse_id: Number(warehouseId) });
            if (!res.ok || !data?.success) {
                message(data?.error?.message || 'La création des tâches a échoué (HTTP ' + res.status + ').', false);
                repCreate.disabled = false;
                return;
            }
            message(data.message || 'Tâches de réapprovisionnement créées.', true);
            if ((data.data?.taches_creees ?? 0) > 0) {
                window.setTimeout(() => { window.location.href = '/tasks'; }, 1200);
            } else {
                repCreate.disabled = false;
            }
        } catch {
            message('La création a échoué : réseau indisponible.', false);
            repCreate.disabled = false;
        }
    });

    // ---- Cross-docking : opportunités ----------------------------------
    const xdForm = document.getElementById('xd-form');
    const xdResult = document.getElementById('xd-result');
    const xdBody = document.getElementById('xd-body');
    const xdEmpty = document.getElementById('xd-empty');
    const peutCreerTache = <?php echo $peutCreerTache ? 'true' : 'false'; ?>;

    const creerTacheCrossdock = async (payload) => {
        const { res, data } = await appel('POST', '/api/wms/tasks', payload);
        if (!res.ok || !data?.success) {
            message(data?.error?.message || 'La création de la tâche a échoué (HTTP ' + res.status + ').', false);
            return false;
        }
        message((data.message || 'Tâche de cross-docking créée.') + ' Ouvrez « Tâches WMS » pour l’assigner, la démarrer et valider la ligne.', true);
        return true;
    };

    xdForm?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const warehouseId = document.getElementById('xd-warehouse').value;
        if (!warehouseId) { message('Choisissez un entrepôt.', false); return; }
        const bouton = document.getElementById('xd-analyze');
        bouton.disabled = true;
        message('Analyse des opportunités…', true);
        try {
            const { res, data } = await appel('GET', '/api/wms/crossdock?warehouse_id=' + encodeURIComponent(warehouseId));
            if (!res.ok || !data?.success) {
                message(data?.error?.message || 'L’analyse a échoué (HTTP ' + res.status + ').', false);
                return;
            }
            xdBody.replaceChildren();
            const opportunites = data.data || [];
            opportunites.forEach((o) => {
                const tr = document.createElement('tr');
                tr.appendChild(cellule(o.receipt_reference || '—', 'mono'));
                tr.appendChild(cellule((o.sku || '') + ' — ' + (o.name || '')));
                tr.appendChild(cellule(formatQty(o.qty_accepted), 'num'));
                tr.appendChild(cellule(o.order_reference || '—', 'mono'));
                tr.appendChild(cellule(o.customer_name || '—'));
                tr.appendChild(cellule(formatQty(o.qty_backordered), 'num'));
                if (peutCreerTache) {
                    const td = document.createElement('td');
                    const boutonCreer = document.createElement('button');
                    boutonCreer.type = 'button';
                    boutonCreer.className = 'btn btn--sm btn--primary';
                    boutonCreer.textContent = 'Créer la tâche';
                    boutonCreer.addEventListener('click', async () => {
                        boutonCreer.disabled = true;
                        const ok = await creerTacheCrossdock({
                            task_type: 'CROSSDOCK',
                            warehouse_id: Number(warehouseId),
                            priority: 'HIGH',
                            source_type: 'SALES_ORDER',
                            source_id: Number(o.order_id),
                            source_reference: o.order_reference || null,
                            lines: [{
                                product_id: Number(o.product_id),
                                qty_expected: Number(o.qty_backordered),
                                notes: 'Cross-docking depuis la réception ' + (o.receipt_reference || ''),
                            }],
                        });
                        boutonCreer.textContent = ok ? 'Tâche créée' : 'Créer la tâche';
                        if (!ok) boutonCreer.disabled = false;
                    });
                    td.appendChild(boutonCreer);
                    tr.appendChild(td);
                }
                xdBody.appendChild(tr);
            });
            const vide = opportunites.length === 0;
            if (xdEmpty) xdEmpty.hidden = !vide;
            if (xdResult) xdResult.hidden = vide;
            message(vide ? 'Aucune opportunité de cross-docking détectée.' : opportunites.length + ' opportunité(s) de cross-docking détectée(s).', true);
        } catch {
            message('L’analyse a échoué : réseau indisponible.', false);
        } finally {
            bouton.disabled = false;
        }
    });

    // ---- Cross-docking : création manuelle -----------------------------
    const manuelForm = document.getElementById('xd-manual-form');
    manuelForm?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const warehouseId = document.getElementById('xd-m-warehouse').value;
        const productId = document.getElementById('xd-m-product').value;
        const qty = parseFloat(document.getElementById('xd-m-qty').value || '0');
        const reference = document.getElementById('xd-m-ref').value.trim();
        if (!warehouseId || !productId) { message('Choisissez un entrepôt et un produit.', false); return; }
        if (!(qty > 0)) { message('La quantité doit être supérieure à zéro.', false); return; }
        const bouton = document.getElementById('xd-m-submit');
        bouton.disabled = true;
        try {
            const ok = await creerTacheCrossdock({
                task_type: 'CROSSDOCK',
                warehouse_id: Number(warehouseId),
                priority: 'NORMAL',
                source_type: 'MANUAL',
                source_reference: reference || 'Cross-docking manuel',
                lines: [{ product_id: Number(productId), qty_expected: qty }],
            });
            if (ok) {
                document.getElementById('xd-m-qty').value = '1';
                document.getElementById('xd-m-ref').value = '';
            }
        } catch {
            message('La création a échoué : réseau indisponible.', false);
        } finally {
            bouton.disabled = false;
        }
    });
</script>
</body>
</html>
