<?php
/**
 * Ventes — commandes clients.
 * Actions réelles : création, réservation, expédition, annulation.
 */
$stats        = $stats ?? [];
$orders       = $orders ?? [];
$meta         = $meta ?? [];
$clients      = $clients ?? [];
$entrepots    = $entrepots ?? [];
$produits     = $produits ?? [];
$peutCreer    = $peutCreer ?? false;
$peutReserver = $peutReserver ?? false;
$peutExpedier = $peutExpedier ?? false;
$peutAnnuler  = $peutAnnuler ?? false;

$recherche    = trim((string) ($_GET['search'] ?? ''));
$statutFiltre = strtoupper(trim((string) ($_GET['status'] ?? '')));
$page         = max(1, (int) ($meta['page'] ?? 1));
$pages        = max(1, (int) ($meta['total_pages'] ?? 1));
$total        = (int) ($meta['total'] ?? count($orders));

$statuts = [
    'DRAFT' => ['neutral', 'Brouillon'], 'CONFIRMED' => ['info', 'Confirmée'],
    'RESERVED' => ['ok', 'Réservée'], 'PARTIALLY_RESERVED' => ['warn', 'Réservation partielle'],
    'PICKING' => ['warn', 'En préparation'], 'SHIPPED' => ['info', 'Expédiée'],
    'DELIVERED' => ['ok', 'Livrée'], 'CANCELLED' => ['danger', 'Annulée'],
];

$optionsProduits = '';
foreach ($produits as $p) {
    $optionsProduits .= '<option value="' . (int) $p['id'] . '" data-price="' . e((string) ($p['selling_price'] ?? 0)) . '">'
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
    <title>Ventes — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Ventes'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Commerce</span>
                        <h1 class="page-head__title">Commandes clients</h1>
                        <p class="page-head__desc">Créez une commande, réservez le stock, expédiez-la et suivez les reliquats.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/sales?format=csv" download>Exporter CSV</a>
                        <?php if ($peutCreer): ?>
                            <button class="btn btn--primary btn--sm" type="button" id="btn-new-so" data-modal-open="modal-so">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Nouvelle commande
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grid grid--kpi mb-24">
                    <article class="kpi-card kpi-card--indigo">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Commandes</span><div class="kpi-card__value"><b><?php echo (int) ($stats['total'] ?? 0); ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V5h16v14H4z"/><path d="M8 12h8"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Toutes périodes</span></div>
                    </article>
                    <article class="kpi-card kpi-card--amber">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">À préparer</span><div class="kpi-card__value"><b><?php echo (int) ($stats['a_preparer'] ?? 0); ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Confirmées, réservées ou en picking</span></div>
                    </article>
                    <article class="kpi-card kpi-card--emerald">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Chiffre d’affaires 30 j</span><div class="kpi-card__value"><b title="<?php echo e(money((float) ($stats['ca'] ?? 0))); ?>"><?php echo e(money_compact((float) ($stats['ca'] ?? 0), null, false)); ?></b><span><?php echo e(currency_label()); ?></span></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Hors commandes annulées</span></div>
                    </article>
                    <article class="kpi-card kpi-card--rose">
                        <div class="kpi-card__header">
                            <div><span class="kpi-card__label">Avec reliquat</span><div class="kpi-card__value"><b><?php echo (int) ($stats['avec_reliquat'] ?? 0); ?></b></div></div>
                            <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg></div>
                        </div>
                        <div class="kpi-card__footer"><span class="text-3">Stock partiellement disponible</span></div>
                    </article>
                </div>

                <form class="filters" method="get" action="/sales" role="search">
                    <div class="filters__search">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="search" name="search" placeholder="Référence, client, suivi…" value="<?php echo e($recherche); ?>" aria-label="Rechercher une commande client">
                    </div>
                    <select name="status" aria-label="Filtrer par statut">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $statutFiltre === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($recherche !== '' || $statutFiltre !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="/sales">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> commande(s)</span>
                </form>

                <section class="panel">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Créée le</th>
                                    <th scope="col" class="num">Total</th>
                                    <th scope="col" class="num">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($orders)): ?>
                                    <tr><td colspan="6">
                                        <div class="empty">
                                            <span class="empty__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V5h16v14H4z"/><path d="M8 12h8"/></svg></span>
                                            <span class="empty__title">Aucune commande client</span>
                                            <span class="empty__text"><?php echo $peutCreer ? 'Créez une commande : le stock disponible est réservé automatiquement.' : 'Aucune commande ne correspond aux filtres.'; ?></span>
                                            <?php if ($peutCreer): ?>
                                                <button class="btn btn--primary btn--sm" type="button" data-modal-open="modal-so" style="margin-top: 6px;">Créer une commande</button>
                                            <?php endif; ?>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($orders as $o): ?>
                                        <?php
                                        [$sev, $libelle] = $statuts[$o['status'] ?? ''] ?? ['neutral', (string) ($o['status'] ?? '—')];
                                        $st = (string) ($o['status'] ?? '');
                                        $id = (int) ($o['id'] ?? 0);
                                        $finale = in_array($st, ['SHIPPED', 'DELIVERED', 'CANCELLED'], true);
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="cell-main mono"><?php echo e((string) ($o['reference'] ?? '—')); ?></span>
                                                <span class="cell-sub"><?php echo (int) ($o['lignes'] ?? 0); ?> ligne(s)<?php echo (int) ($o['has_backorder'] ?? 0) === 1 ? ' · reliquat' : ''; ?></span>
                                            </td>
                                            <td>
                                                <span class="cell-main" style="font-weight: 500;"><?php echo e((string) ($o['customer_name'] ?? '—')); ?></span>
                                                <span class="cell-sub"><?php echo e((string) ($o['warehouse_name'] ?? '')); ?></span>
                                            </td>
                                            <td><span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($libelle); ?></span></td>
                                            <td class="nowrap"><?php echo e((string) ($o['order_date'] ?? '—')); ?></td>
                                            <td class="num"><strong style="color: var(--text-1);"><?php echo e(money((float) ($o['total_amount'] ?? 0), $o['currency'] ?? null)); ?></strong></td>
                                            <td class="num">
                                                <div class="row-actions" style="justify-content: flex-end;">
                                                    <?php if ($peutReserver && $st === 'CONFIRMED'): ?>
                                                        <button class="btn btn--sm btn--secondary js-so-action" type="button" data-id="<?php echo $id; ?>" data-action="reserve" data-confirm="Réserver le stock disponible pour cette commande ?">Réserver</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutExpedier && in_array($st, ['RESERVED', 'PARTIALLY_RESERVED', 'PICKING'], true)): ?>
                                                        <button class="btn btn--sm btn--primary js-so-action" type="button" data-id="<?php echo $id; ?>" data-action="ship" data-confirm="Expédier la commande ? Une livraison sera créée.">Expédier</button>
                                                    <?php endif; ?>
                                                    <?php if ($peutAnnuler && !$finale): ?>
                                                        <button class="btn btn--sm btn--ghost js-so-action" type="button" data-id="<?php echo $id; ?>" data-action="cancel" data-confirm="Annuler cette commande et libérer les réservations ?" style="color: var(--state-danger);">Annuler</button>
                                                    <?php endif; ?>
                                                    <?php if ($finale || (! $peutReserver && ! $peutExpedier && ! $peutAnnuler)): ?>
                                                        <span class="text-3">—</span>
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
                                <a class="pagination__btn" href="/sales<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                <a class="pagination__btn" href="/sales<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

    <?php if ($peutCreer): ?>
    <div class="modal-scrim" id="modal-so" hidden>
        <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="so-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="so-title">Nouvelle commande client</h2>
                    <p class="modal__subtitle">Le stock disponible est réservé automatiquement. Le manque éventuel devient un reliquat.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-so">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <div class="form-grid mb-16">
                        <div class="field">
                            <label class="field__label" for="so-customer">Client</label>
                            <select class="field__input" id="so-customer" name="customer_id" required>
                                <option value="">Choisir…</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>"><?php echo e((string) $c['name'] . ' (' . (string) $c['code'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="so-warehouse">Entrepôt d’expédition</label>
                            <select class="field__input" id="so-warehouse" name="warehouse_id" required>
                                <option value="">Choisir…</option>
                                <?php foreach ($entrepots as $w): ?>
                                    <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field field--full">
                            <label class="field__label" for="so-date">Date souhaitée par le client (facultatif)</label>
                            <input class="field__input" id="so-date" name="requested_date" type="date">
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
    <template id="tpl-so-line">
        <div class="line-row">
            <select name="product_id" aria-label="Produit"><option value="">Produit…</option><?php echo $optionsProduits; ?></select>
            <input name="quantity" type="number" min="0.001" step="any" placeholder="Qté" aria-label="Quantité">
            <input name="unit_price" type="number" min="0" step="any" placeholder="Prix unitaire" aria-label="Prix unitaire">
            <button class="line-row__del" type="button" aria-label="Retirer la ligne">×</button>
        </div>
    </template>
    <?php endif; ?>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/sales.js"></script>
</body>
</html>
