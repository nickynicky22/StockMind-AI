<?php
/**
 * Achats — commandes fournisseurs.
 * Actions réelles : création, approbation/envoi/annulation, réception.
 */
$orders       = $orders ?? [];
$meta         = $meta ?? [];
$fournisseurs = $fournisseurs ?? [];
$entrepots    = $entrepots ?? [];
$produits     = $produits ?? [];
$peutCreer    = $peutCreer ?? false;
$peutModifier = $peutModifier ?? false;
$peutRecevoir = $peutRecevoir ?? false;

$recherche   = trim((string) ($_GET['search'] ?? ''));
$statutFiltre = strtoupper(trim((string) ($_GET['status'] ?? '')));
$page        = max(1, (int) ($meta['page'] ?? 1));
$pages       = max(1, (int) ($meta['total_pages'] ?? 1));
$total       = (int) ($meta['total'] ?? count($orders));

$statuts = [
    'DRAFT' => ['neutral', 'Brouillon'], 'PENDING_APPROVAL' => ['warn', 'À approuver'],
    'APPROVED' => ['info', 'Approuvée'], 'SENT' => ['info', 'Envoyée'],
    'ACKNOWLEDGED' => ['info', 'Confirmée'], 'PARTIALLY_RECEIVED' => ['warn', 'Partielle'],
    'RECEIVED' => ['ok', 'Reçue'], 'CLOSED' => ['ok', 'Clôturée'],
    'CANCELLED' => ['danger', 'Annulée'], 'DISPUTED' => ['danger', 'Litige'],
];

$optionsProduits = '';
foreach ($produits as $p) {
    $optionsProduits .= '<option value="' . (int) $p['id'] . '" data-price="' . e((string) ($p['cost_price'] ?? 0)) . '">'
        . e((string) $p['name'] . ' — ' . (string) $p['sku']) . '</option>';
}

$qs = static function (array $extra = []) use ($recherche, $statutFiltre): string {
    $params = array_filter(array_merge(['search' => $recherche, 'status' => $statutFiltre], $extra), static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Achats — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Achats'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <?php $parcours = $parcours ?? []; ?>
                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Approvisionnement</span>
                        <h1 class="page-head__title">Commandes fournisseurs</h1>
                        <p class="page-head__desc">Créez vos commandes, suivez leur statut et enregistrez les réceptions pour mettre le stock à jour.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/purchases?format=csv" download>Exporter CSV</a>
                        <?php if ($peutCreer): ?>
                            <button class="btn btn--primary btn--sm" type="button" id="btn-new-po" data-modal-open="modal-po">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Nouvelle commande
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php include __DIR__ . '/../partials/purchase-journey.php'; ?>

                <form class="filters" method="get" action="/purchases" role="search">
                    <div class="filters__search">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="search" name="search" placeholder="Référence ou fournisseur…" value="<?php echo e($recherche); ?>" aria-label="Rechercher une commande achat">
                    </div>
                    <select name="status" aria-label="Filtrer par statut">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $statutFiltre === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($recherche !== '' || $statutFiltre !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="/purchases">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> commande(s)</span>
                </form>

                <section class="panel" id="commandes">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Fournisseur</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Attendue le</th>
                                    <th scope="col" class="num">Total</th>
                                    <th scope="col" class="num">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($orders)): ?>
                                    <tr><td colspan="7">
                                        <div class="empty">
                                            <?php $illu = 'bon-commande'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                            <span class="empty__title">Aucune commande fournisseur</span>
                                            <span class="empty__text"><?php echo $peutCreer ? 'Créez une première commande pour réapprovisionner votre stock.' : 'Aucune commande ne correspond aux filtres.'; ?></span>
                                            <?php if ($peutCreer): ?>
                                                <button class="btn btn--primary btn--sm" type="button" data-modal-open="modal-po" style="margin-top: 6px;">Créer une commande</button>
                                            <?php endif; ?>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($orders as $o): ?>
                                        <?php
                                        [$sev, $libelle] = $statuts[$o['status'] ?? ''] ?? ['neutral', (string) ($o['status'] ?? '—')];
                                        $st = (string) ($o['status'] ?? '');
                                        $id = (int) ($o['id'] ?? 0);
                                        $enRetard = (int) ($o['is_late'] ?? 0) === 1;
                                        $cloturee = in_array($st, ['RECEIVED', 'CLOSED', 'CANCELLED'], true);
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="cell-main mono"><?php echo e((string) ($o['reference'] ?? '—')); ?></span>
                                                <span class="cell-sub"><?php echo e((string) ($o['order_date'] ?? '')); ?> · <?php echo (int) ($o['lignes'] ?? 0); ?> ligne(s)</span>
                                            </td>
                                            <td class="cell-main" style="font-weight: 500;"><?php echo e((string) ($o['supplier_name'] ?? '—')); ?></td>
                                            <td><?php echo e((string) ($o['warehouse_name'] ?? '—')); ?></td>
                                            <td>
                                                <span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($libelle); ?></span>
                                                <?php if ($enRetard): ?><span class="badge badge--danger" style="margin-left: 4px;">En retard</span><?php endif; ?>
                                            </td>
                                            <td><?php echo e((string) ($o['expected_date'] ?? '—')); ?></td>
                                            <td class="num"><strong style="color: var(--text-1);"><?php echo e(money((float) ($o['total_amount'] ?? 0), $o['currency'] ?? null)); ?></strong></td>
                                            <td class="num">
                                                <div class="row-actions" style="justify-content: flex-end;">
                                                    <?php if ($peutModifier && $st === 'DRAFT'): ?>
                                                        <button class="btn btn--sm btn--secondary js-po-status" type="button" data-id="<?php echo $id; ?>" data-status="PENDING_APPROVAL" data-confirm="Soumettre cette commande pour approbation ?">Soumettre</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutModifier && $st === 'PENDING_APPROVAL'): ?>
                                                        <button class="btn btn--sm btn--primary js-po-status" type="button" data-id="<?php echo $id; ?>" data-status="APPROVED" data-confirm="Approuver cette commande ?">Approuver</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutModifier && $st === 'APPROVED'): ?>
                                                        <button class="btn btn--sm btn--primary js-po-status" type="button" data-id="<?php echo $id; ?>" data-status="SENT" data-confirm="Marquer la commande comme envoyée au fournisseur ?">Envoyer</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutRecevoir && in_array($st, ['SENT', 'ACKNOWLEDGED', 'PARTIALLY_RECEIVED'], true)): ?>
                                                        <button class="btn btn--sm btn--primary js-po-receive" type="button" data-id="<?php echo $id; ?>" data-reference="<?php echo e((string) ($o['reference'] ?? '')); ?>">Réceptionner</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutModifier && !$cloturee): ?>
                                                        <button class="btn btn--sm btn--ghost js-po-status" type="button" data-id="<?php echo $id; ?>" data-status="CANCELLED" data-confirm="Annuler cette commande fournisseur ?" style="color: var(--state-danger);">Annuler</button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($pages > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> commande(s)</span>
                            <div class="pagination__nav">
                                <a class="pagination__btn" href="/purchases<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                <a class="pagination__btn" href="/purchases<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

    <?php if ($peutCreer): ?>
    <div class="modal-scrim" id="modal-po" hidden>
        <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="po-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="po-title">Nouvelle commande fournisseur</h2>
                    <p class="modal__subtitle">La commande est créée en brouillon. Vous pourrez ensuite l’approuver et l’envoyer.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-po">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <div class="form-grid mb-16">
                        <div class="field">
                            <label class="field__label" for="po-supplier">Fournisseur</label>
                            <select class="field__input" id="po-supplier" name="supplier_id" required>
                                <option value="">Choisir…</option>
                                <?php foreach ($fournisseurs as $f): ?>
                                    <option value="<?php echo (int) $f['id']; ?>"><?php echo e((string) $f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="po-warehouse">Entrepôt de destination</label>
                            <select class="field__input" id="po-warehouse" name="warehouse_id" required>
                                <option value="">Choisir…</option>
                                <?php foreach ($entrepots as $w): ?>
                                    <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field field--full">
                            <label class="field__label" for="po-expected">Date d’arrivée prévue (facultatif)</label>
                            <input class="field__input" id="po-expected" name="expected_date" type="date">
                        </div>
                    </div>
                    <div class="flex items-center justify-between mb-12" style="gap: 8px;">
                        <span class="field__label">Lignes de la commande</span>
                        <button class="btn btn--sm btn--secondary" type="button" data-add-line>+ Ajouter une ligne</button>
                    </div>
                    <div class="lines" data-lines>
                        <div class="line-row">
                            <select name="product_id" aria-label="Produit"><option value="">Produit…</option><?php echo $optionsProduits; ?></select>
                            <input name="quantity" type="number" min="0.001" step="any" placeholder="Qté" aria-label="Quantité">
                            <input name="unit_price" type="number" min="0" step="any" placeholder="Prix unitaire" aria-label="Prix unitaire">
                            <button class="line-row__del" type="button" aria-label="Retirer la ligne">×</button>
                        </div>
                    </div>
                </div>
                <div class="modal__footer">
                    <button class="btn btn--secondary" type="button" data-modal-close>Annuler</button>
                    <button class="btn btn--primary" type="submit">Créer la commande</button>
                </div>
            </form>
        </div>
    </div>
    <template id="tpl-po-line">
        <div class="line-row">
            <select name="product_id" aria-label="Produit"><option value="">Produit…</option><?php echo $optionsProduits; ?></select>
            <input name="quantity" type="number" min="0.001" step="any" placeholder="Qté" aria-label="Quantité">
            <input name="unit_price" type="number" min="0" step="any" placeholder="Prix unitaire" aria-label="Prix unitaire">
            <button class="line-row__del" type="button" aria-label="Retirer la ligne">×</button>
        </div>
    </template>
    <?php endif; ?>

    <?php if ($peutRecevoir): ?>
    <div class="modal-scrim" id="modal-receive" hidden>
        <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="recv-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="recv-title">Réceptionner la commande</h2>
                    <p class="modal__subtitle" data-receive-head>Commande</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-receive">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <div class="field mb-16" style="max-width: 220px;">
                        <label class="field__label" for="recv-date">Date de réception</label>
                        <input class="field__input" id="recv-date" name="receipt_date" type="date">
                    </div>
                    <div class="lines" id="receive-lines"></div>
                </div>
                <div class="modal__footer">
                    <button class="btn btn--secondary" type="button" data-modal-close>Annuler</button>
                    <button class="btn btn--primary" type="submit">Enregistrer la réception</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/purchasing.js"></script>
<script type="module" src="/assets/js/ui/narrative.js"></script>
</body>
</html>
