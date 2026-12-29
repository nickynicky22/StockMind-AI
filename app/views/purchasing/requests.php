<?php
/**
 * Demandes d'achat — liste filtrable, création multi-lignes, approbation.
 *
 * Données servies par la route /purchase-requests (FlowController::purchaseRequests).
 *   $demandes, $meta, $entrepots, $fournisseurs, $produits
 *   $peutCreer, $peutApprouver, $recherche, $filtreStatut
 */
$demandes      = $demandes ?? [];
$meta          = $meta ?? [];
$entrepots     = $entrepots ?? [];
$fournisseurs  = $fournisseurs ?? [];
$produits      = $produits ?? [];
$peutCreer     = $peutCreer ?? false;
$peutApprouver = $peutApprouver ?? false;
$recherche     = $recherche ?? '';
$filtreStatut  = $filtreStatut ?? '';

$statuts = [
    'DRAFT' => ['info', 'Brouillon'], 'SUBMITTED' => ['warn', 'Soumise'],
    'PENDING_APPROVAL' => ['warn', 'À approuver'], 'APPROVED' => ['ok', 'Approuvée'],
    'REJECTED' => ['danger', 'Rejetée'], 'CONVERTED' => ['ok', 'Convertie'],
    'CANCELLED' => ['danger', 'Annulée'],
];
$priorites = [
    'LOW' => ['info', 'Basse'], 'NORMAL' => ['info', 'Normale'],
    'HIGH' => ['warn', 'Haute'], 'URGENT' => ['danger', 'Urgente'],
];
$total = (int) ($meta['total'] ?? count($demandes));
$page  = max(1, (int) ($meta['page'] ?? 1));
$pages = max(1, (int) ($meta['total_pages'] ?? 1));
$lienPage = static function (int $p) use ($recherche, $filtreStatut): string {
    return '/purchase-requests?' . http_build_query(array_filter([
        'search' => $recherche, 'status' => $filtreStatut, 'page' => $p,
    ], static fn ($v) => $v !== '' && $v !== null));
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e((string) ($csrf ?? '')); ?>">
    <title>Demandes d'achat — StockMind AI</title>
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
        <?php $scope = "Demandes d'achat"; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Achats</span>
                        <h1 class="page-head__title">Demandes d'achat</h1>
                        <p class="page-head__desc">Créez un besoin d'achat avec ses lignes, puis faites-le approuver ou rejeter.</p>
                    </div>
                    <div class="page-head__actions">
                        <?php if ($peutCreer): ?>
                            <button class="btn btn--primary" type="button" id="pr-new-toggle">Nouvelle demande</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="alert alert--neutral" id="pr-feedback" role="status" aria-live="polite" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if ($peutCreer): ?>
                <section class="panel" id="pr-create-panel" hidden style="margin-bottom: var(--sp-16);">
                    <div class="panel__header"><h2 class="panel__title">Nouvelle demande d'achat</h2></div>
                    <form class="panel__body" id="pr-form">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="pr-warehouse">Entrepôt destinataire</label>
                                <select class="field__input" id="pr-warehouse">
                                    <option value="">—</option>
                                    <?php foreach ($entrepots as $w): ?>
                                        <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label class="field__label" for="pr-supplier">Fournisseur suggéré</label>
                                <select class="field__input" id="pr-supplier">
                                    <option value="">—</option>
                                    <?php foreach ($fournisseurs as $f): ?>
                                        <option value="<?php echo (int) $f['id']; ?>"><?php echo e((string) ($f['code'] ?? '') . ' — ' . (string) $f['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label class="field__label" for="pr-priority">Priorité</label>
                                <select class="field__input" id="pr-priority">
                                    <option value="NORMAL">Normale</option>
                                    <option value="LOW">Basse</option>
                                    <option value="HIGH">Haute</option>
                                    <option value="URGENT">Urgente</option>
                                </select>
                            </div>
                            <div class="field">
                                <label class="field__label" for="pr-needed-by">Date souhaitée</label>
                                <input class="field__input" id="pr-needed-by" type="date">
                            </div>
                        </div>
                        <div class="field" style="margin-top: var(--sp-12);">
                            <label class="field__label" for="pr-justification">Justification</label>
                            <textarea class="field__input" id="pr-justification" rows="2" maxlength="1000" placeholder="Ex. Rupture prévue sur les références les plus vendues."></textarea>
                        </div>

                        <h3 style="margin: var(--sp-16) 0 var(--sp-8); font-size: var(--fs-14);">Lignes demandées</h3>
                        <div id="pr-lines" style="display: grid; gap: var(--sp-8);"></div>
                        <div style="margin-top: var(--sp-8);">
                            <button class="btn btn--secondary btn--sm" type="button" id="pr-add-line">Ajouter une ligne</button>
                        </div>

                        <div class="form-actions" style="margin-top: var(--sp-16);">
                            <button class="btn btn--primary" type="submit" id="pr-submit">Envoyer la demande</button>
                            <button class="btn btn--ghost" type="button" id="pr-cancel">Annuler</button>
                        </div>
                    </form>
                </section>
                <template id="pr-line-tpl">
                    <div class="pr-line" style="display: grid; grid-template-columns: 2fr 1fr 1fr auto; gap: var(--sp-8); align-items: end;">
                        <div class="field">
                            <label class="field__label">Produit</label>
                            <select class="field__input pr-product">
                                <option value="">— Choisir un produit —</option>
                                <?php foreach ($produits as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>" data-price="<?php echo e((string) ($p['cost_price'] ?? 0)); ?>"><?php echo e((string) $p['sku'] . ' — ' . (string) $p['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label">Quantité</label>
                            <input class="field__input pr-qty" type="number" min="0.01" step="0.01" value="1">
                        </div>
                        <div class="field">
                            <label class="field__label">Prix unitaire estimé</label>
                            <input class="field__input pr-price" type="number" min="0" step="0.01" value="0">
                        </div>
                        <button class="btn btn--ghost btn--sm pr-remove" type="button" aria-label="Retirer cette ligne">Retirer</button>
                    </div>
                </template>
                <?php endif; ?>

                <form class="filters" method="get" action="/purchase-requests" role="search" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-12);">
                    <div class="filters__search" style="flex: 1 1 260px;">
                        <input class="input" type="search" name="search" placeholder="Référence, justification, fournisseur…" value="<?php echo e($recherche); ?>" aria-label="Rechercher une demande">
                    </div>
                    <select class="input" name="status" aria-label="Filtrer par statut" style="max-width: 220px;">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $filtreStatut === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($recherche !== '' || $filtreStatut !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="/purchase-requests">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> demande(s)</span>
                </form>

                <section class="panel">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Priorité</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Fournisseur</th>
                                    <th scope="col">Demandeur</th>
                                    <th scope="col" class="num">Lignes</th>
                                    <th scope="col" class="num">Total estimé</th>
                                    <th scope="col">Créée le</th>
                                    <?php if ($peutApprouver): ?><th scope="col">Actions</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($demandes)): ?>
                                    <tr><td colspan="<?php echo $peutApprouver ? 10 : 9; ?>">
                                        <div class="empty">
                                            <?php $illu = 'bon-commande'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                            <span class="empty__title">Aucune demande d'achat</span>
                                            <span class="empty__text">Créez une demande ou modifiez les filtres.</span>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($demandes as $d): ?>
                                        <?php [$sev, $lib] = $statuts[$d['status'] ?? ''] ?? ['info', (string) ($d['status'] ?? '—')]; ?>
                                        <?php [$sevP, $libP] = $priorites[$d['priority'] ?? ''] ?? ['info', (string) ($d['priority'] ?? '—')]; ?>
                                        <tr>
                                            <td class="mono"><?php echo e((string) ($d['reference'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($lib); ?></span></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sevP); ?>"><span class="dot"></span><?php echo e($libP); ?></span></td>
                                            <td><?php echo e((string) ($d['warehouse_name'] ?? '—')); ?></td>
                                            <td><?php echo e((string) ($d['supplier_name'] ?? '—')); ?></td>
                                            <td><?php echo e(trim((string) ($d['requester_name'] ?? '—'))); ?></td>
                                            <td class="num"><?php echo (int) ($d['lignes'] ?? 0); ?></td>
                                            <td class="num"><?php echo money((float) ($d['estimated_total'] ?? 0)); ?></td>
                                            <td><?php echo e(dt((string) ($d['created_at'] ?? ''), false)); ?></td>
                                            <?php if ($peutApprouver): ?>
                                                <td>
                                                    <?php if (in_array($d['status'] ?? '', ['DRAFT', 'SUBMITTED', 'PENDING_APPROVAL'], true)): ?>
                                                        <div class="row-actions" style="display: flex; gap: var(--sp-4); flex-wrap: wrap;">
                                                            <button class="btn btn--sm btn--primary pr-approve" type="button" data-id="<?php echo (int) $d['id']; ?>" data-ref="<?php echo e((string) ($d['reference'] ?? '')); ?>">Approuver</button>
                                                            <button class="btn btn--sm btn--ghost pr-reject" type="button" data-id="<?php echo (int) $d['id']; ?>" data-ref="<?php echo e((string) ($d['reference'] ?? '')); ?>">Rejeter</button>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-3">—</span>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <?php if ($pages > 1): ?>
                    <div class="pagination">
                        <span class="pagination__count">Page <?php echo $page; ?>/<?php echo $pages; ?> · <?php echo $total; ?></span>
                        <div class="pagination__nav">
                            <?php if ($page > 1): ?><a class="btn btn--sm btn--secondary" href="<?php echo e($lienPage($page - 1)); ?>">Précédent</a><?php endif; ?>
                            <?php if ($page < $pages): ?><a class="btn btn--sm btn--primary" href="<?php echo e($lienPage($page + 1)); ?>">Suivant</a><?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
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
    const retour = document.getElementById('pr-feedback');
    const message = (texte, ok) => {
        if (!retour) return;
        retour.hidden = false;
        retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
        retour.textContent = texte;
    };

    const panneau = document.getElementById('pr-create-panel');
    const boutonNouveau = document.getElementById('pr-new-toggle');
    const formulaire = document.getElementById('pr-form');
    const zoneLignes = document.getElementById('pr-lines');
    const modele = document.getElementById('pr-line-tpl');

    const ajouterLigne = () => {
        if (!zoneLignes || !modele) return;
        const ligne = modele.content.firstElementChild.cloneNode(true);
        zoneLignes.appendChild(ligne);
        if (zoneLignes.children.length > 1) {
            ligne.querySelector('.pr-remove')?.removeAttribute('disabled');
        } else {
            ligne.querySelector('.pr-remove')?.setAttribute('disabled', 'disabled');
        }
    };
    const majRetirer = () => {
        if (!zoneLignes) return;
        Array.from(zoneLignes.children).forEach((ligne, index) => {
            const bouton = ligne.querySelector('.pr-remove');
            if (bouton) bouton.disabled = zoneLignes.children.length === 1 && index === 0;
        });
    };

    boutonNouveau?.addEventListener('click', () => {
        if (!panneau) return;
        panneau.hidden = !panneau.hidden;
        boutonNouveau.textContent = panneau.hidden ? 'Nouvelle demande' : 'Fermer le formulaire';
        if (!panneau.hidden && zoneLignes && zoneLignes.children.length === 0) {
            ajouterLigne();
        }
        if (!panneau.hidden) panneau.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    document.getElementById('pr-cancel')?.addEventListener('click', () => {
        if (panneau) panneau.hidden = true;
        if (boutonNouveau) boutonNouveau.textContent = 'Nouvelle demande';
    });
    document.getElementById('pr-add-line')?.addEventListener('click', () => {
        ajouterLigne();
        majRetirer();
    });
    zoneLignes?.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('.pr-remove');
        if (!bouton) return;
        if (zoneLignes.children.length <= 1) return;
        bouton.closest('.pr-line')?.remove();
        majRetirer();
    });
    zoneLignes?.addEventListener('change', (evenement) => {
        const select = evenement.target.closest('.pr-product');
        if (!select) return;
        const ligne = select.closest('.pr-line');
        const option = select.options[select.selectedIndex];
        const prix = option?.dataset?.price;
        const champPrix = ligne?.querySelector('.pr-price');
        if (champPrix && prix && (champPrix.value === '' || champPrix.value === '0')) {
            champPrix.value = Number(prix).toFixed(2);
        }
    });

    formulaire?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const submit = document.getElementById('pr-submit');
        const lignes = [];
        for (const ligne of Array.from(zoneLignes?.children || [])) {
            const productId = ligne.querySelector('.pr-product')?.value || '';
            const quantite = parseFloat(ligne.querySelector('.pr-qty')?.value || '0');
            const prix = parseFloat(ligne.querySelector('.pr-price')?.value || '0');
            if (!productId) {
                message('Choisissez un produit sur chaque ligne.', false);
                return;
            }
            if (!(quantite > 0)) {
                message('La quantité doit être supérieure à zéro.', false);
                return;
            }
            lignes.push({ product_id: Number(productId), quantity: quantite, unit_price: Number.isFinite(prix) ? prix : 0 });
        }
        if (lignes.length === 0) {
            message('Ajoutez au moins une ligne.', false);
            return;
        }
        const payload = {
            warehouse_id: document.getElementById('pr-warehouse').value ? Number(document.getElementById('pr-warehouse').value) : null,
            supplier_id: document.getElementById('pr-supplier').value ? Number(document.getElementById('pr-supplier').value) : null,
            priority: document.getElementById('pr-priority').value,
            needed_by_date: document.getElementById('pr-needed-by').value || null,
            justification: document.getElementById('pr-justification').value.trim() || null,
            origin: 'MANUAL',
            status: 'SUBMITTED',
            lines: lignes,
        };
        submit.disabled = true;
        message('Envoi de la demande…', true);
        try {
            const res = await fetch('/api/purchasing/requests', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => null);
            if (res.ok) {
                message((data?.message || 'Demande créée.') + ' ' + (data?.data?.reference ? '(' + data.data.reference + ')' : ''), true);
                window.setTimeout(() => window.location.reload(), 800);
                return;
            }
            message(data?.error?.message || 'La création a échoué (HTTP ' + res.status + ').', false);
        } catch {
            message('La création a échoué : réseau indisponible.', false);
        } finally {
            submit.disabled = false;
        }
    });

    const decider = async (bouton, approuve) => {
        const id = bouton.dataset.id;
        const reference = bouton.dataset.ref || '';
        let reason = null;
        if (approuve) {
            if (!window.confirm('Approuver la demande ' + reference + ' ?')) return;
        } else {
            const saisie = window.prompt('Motif du rejet de la demande ' + reference + ' (optionnel) :', '');
            if (saisie === null) return;
            reason = saisie.trim() || null;
        }
        bouton.disabled = true;
        try {
            const res = await fetch('/api/purchasing/requests/' + id + '/decide', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ approved: approuve, reason }),
            });
            const data = await res.json().catch(() => null);
            if (res.ok) {
                message(data?.message || 'Décision enregistrée.', true);
                window.setTimeout(() => window.location.reload(), 600);
                return;
            }
            message(data?.error?.message || 'La décision a échoué (HTTP ' + res.status + ').', false);
        } catch {
            message('La décision a échoué : réseau indisponible.', false);
        }
        bouton.disabled = false;
    };
    document.querySelectorAll('.pr-approve').forEach((b) => b.addEventListener('click', () => decider(b, true)));
    document.querySelectorAll('.pr-reject').forEach((b) => b.addEventListener('click', () => decider(b, false)));
</script>
</body>
</html>
