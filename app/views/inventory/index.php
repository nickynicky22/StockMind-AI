<?php
/**
 * Stock — inventaire permanent par produit et emplacement.
 * Actions réelles : ajustement (IN/OUT motivé) et transfert entre emplacements.
 */
$state          = $state ?? 'loading';
$summary        = $summary ?? [];
$items          = $items ?? [];
$meta           = $meta ?? [];
$produits       = $produits ?? [];
$emplacements   = $emplacements ?? [];
$entrepots      = $entrepots ?? [];
$peutAjuster    = $peutAjuster ?? false;
$peutTransferer = $peutTransferer ?? false;

$recherche  = trim((string) ($_GET['search'] ?? ''));
$entrepotId = (int) ($_GET['warehouse_id'] ?? 0);
$page       = (int) ($meta['page'] ?? 1);
$pages      = max(1, (int) ($meta['total_pages'] ?? 1));
$total      = (int) ($meta['total'] ?? count($items));
$devise     = $summary['devise'] ?? null;

$qs = static function (array $extra = []) use ($recherche, $entrepotId): string {
    $params = array_filter(array_merge([
        'search' => $recherche,
        'warehouse_id' => $entrepotId ?: null,
    ], $extra), static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock — StockMind AI</title>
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
        <?php $scope = 'Stock'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Inventaire permanent</span>
                        <h1 class="page-head__title">Ce qui va manquer,<br>ce qui dort, ce qui coûte.</h1>
                        <p class="page-head__desc">Trois questions, un seul écran : quelles références risquent de bloquer une vente, quel capital dort sans mouvement, ce que le surstock et les retards coûtent. Le détail par emplacement reste en dessous.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/stock?format=csv" download>Exporter CSV</a>
                        <?php if ($peutTransferer): ?>
                            <button class="btn btn--secondary btn--sm" type="button" data-modal-open="modal-transfer">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18"/><path d="M15 6l6 6-6 6"/><path d="M9 6l-6 6 6 6"/></svg>
                                Transférer
                            </button>
                        <?php endif; ?>
                        <?php if ($peutAjuster): ?>
                            <button class="btn btn--primary btn--sm" type="button" id="btn-open-adjust" data-modal-open="modal-adjust">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Ajuster le stock
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — redirection vers la connexion…</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : stock.view.</div>
                <?php else: ?>

                    <?php include __DIR__ . '/../partials/stock-story.php'; ?>

                    <?php if (!empty($summary)): ?>
                    <div class="grid grid--kpi mb-24" aria-label="Indicateurs du stock">
                        <article class="kpi-card kpi-card--indigo">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">Références actives</span>
                                    <div class="kpi-card__value"><b><?php echo (int) ($summary['nb_produits'] ?? 0); ?></b></div>
                                </div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Catalogue actif</span></div>
                        </article>
                        <article class="kpi-card kpi-card--sky">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">Valeur du stock</span>
                                    <div class="kpi-card__value"><b title="<?php echo e(money((float) ($summary['stock_value'] ?? 0), $devise)); ?>"><?php echo e(money_compact((float) ($summary['stock_value'] ?? 0), $devise, false)); ?></b><span><?php echo e(currency_label($devise)); ?></span></div>
                                </div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Valorisation au coût</span></div>
                        </article>
                        <article class="kpi-card kpi-card--rose">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">En rupture</span>
                                    <div class="kpi-card__value"><b><?php echo (int) ($summary['en_rupture'] ?? 0); ?></b><span>références</span></div>
                                </div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Quantité disponible nulle</span></div>
                        </article>
                        <article class="kpi-card kpi-card--amber">
                            <div class="kpi-card__header">
                                <div>
                                    <span class="kpi-card__label">Sous le seuil</span>
                                    <div class="kpi-card__value"><b><?php echo (int) ($summary['sous_seuil'] ?? 0); ?></b><span>références</span></div>
                                </div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">À réapprovisionner</span></div>
                        </article>
                    </div>
                    <?php endif; ?>

                    <form class="filters" method="get" action="/stock" role="search">
                        <div class="filters__search">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="search" name="search" placeholder="Rechercher un produit ou un SKU…" value="<?php echo e($recherche); ?>" aria-label="Rechercher dans le stock">
                        </div>
                        <select name="warehouse_id" aria-label="Filtrer par entrepôt">
                            <option value="">Tous les entrepôts</option>
                            <?php foreach ($entrepots as $w): ?>
                                <option value="<?php echo (int) $w['id']; ?>"<?php echo $entrepotId === (int) $w['id'] ? ' selected' : ''; ?>><?php echo e((string) $w['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                        <?php if ($recherche !== '' || $entrepotId > 0): ?>
                            <a class="btn btn--ghost btn--sm" href="/stock">Réinitialiser</a>
                        <?php endif; ?>
                        <span class="filters__spacer"></span>
                        <span class="filters__count"><?php echo $total; ?> ligne(s) de stock</span>
                    </form>

                    <section class="panel">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Produit</th>
                                        <th scope="col">Emplacement</th>
                                        <th scope="col" class="num">Disponible</th>
                                        <th scope="col" class="num">Réservé</th>
                                        <th scope="col" class="num">Valeur</th>
                                        <th scope="col">État</th>
                                        <th scope="col" class="num">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($items)): ?>
                                        <tr>
                                            <td colspan="7">
                                                <div class="empty">
                                                    <?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                                    <span class="empty__title">Aucune ligne de stock</span>
                                                    <span class="empty__text">Modifiez la recherche ou le filtre d’entrepôt.</span>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($items as $item): ?>
                                            <?php
                                            $dispo = (float) ($item['qty_available'] ?? 0);
                                            $seuil = (float) ($item['reorder_point'] ?? 0);
                                            if ($dispo <= 0) {
                                                $etat = ['danger', 'Rupture'];
                                            } elseif ($seuil > 0 && $dispo <= $seuil) {
                                                $etat = ['warn', 'Sous seuil'];
                                            } else {
                                                $etat = ['ok', 'Disponible'];
                                            }
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="cell-main"><?php echo e((string) ($item['product_name'] ?? '—')); ?></span>
                                                    <span class="cell-sub mono"><?php echo e((string) ($item['sku'] ?? '')); ?><?php if (!empty($item['lot_number'])): ?> · Lot <?php echo e((string) $item['lot_number']); ?><?php endif; ?></span>
                                                </td>
                                                <td>
                                                    <span class="cell-main" style="font-weight: 500;"><?php echo e((string) ($item['warehouse_name'] ?? '—')); ?></span>
                                                    <span class="cell-sub mono"><?php echo e((string) ($item['location_code'] ?? '—')); ?></span>
                                                </td>
                                                <td class="num"><strong style="color: var(--text-1);"><?php echo e(qty($dispo)); ?></strong></td>
                                                <td class="num"><?php echo e(qty($item['qty_reserved'] ?? 0)); ?></td>
                                                <td class="num"><?php echo e(money((float) ($item['stock_value'] ?? 0), $devise)); ?></td>
                                                <td><span class="status-pill status-pill--<?php echo e($etat[0]); ?>"><span class="dot"></span><?php echo e($etat[1]); ?></span></td>
                                                <td class="num">
                                                    <div class="row-actions" style="justify-content: flex-end;">
                                                        <?php if ($peutAjuster): ?>
                                                            <button type="button" class="btn btn--sm btn--secondary js-adjust"
                                                                data-product-id="<?php echo (int) ($item['product_id'] ?? 0); ?>"
                                                                data-location-id="<?php echo (int) ($item['location_id'] ?? 0); ?>"
                                                                data-product-name="<?php echo e((string) ($item['product_name'] ?? '')); ?>"
                                                                data-location-code="<?php echo e((string) ($item['location_code'] ?? '')); ?>"
                                                                data-qty="<?php echo e(qty($dispo)); ?>">Ajuster</button>
                                                        <?php endif; ?>
                                                        <?php if ($peutTransferer): ?>
                                                            <button type="button" class="btn btn--sm btn--ghost js-transfer"
                                                                data-product-id="<?php echo (int) ($item['product_id'] ?? 0); ?>"
                                                                data-location-id="<?php echo (int) ($item['location_id'] ?? 0); ?>"
                                                                data-product-name="<?php echo e((string) ($item['product_name'] ?? '')); ?>"
                                                                data-location-code="<?php echo e((string) ($item['location_code'] ?? '')); ?>"
                                                                data-qty="<?php echo e(qty($dispo)); ?>">Transférer</button>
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
                                <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> ligne(s)</span>
                                <div class="pagination__nav">
                                    <a class="pagination__btn" href="/stock<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                    <a class="pagination__btn" href="/stock<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>

                <?php endif; ?>
            </div>
        </main>
    </div>

    <?php if ($peutAjuster): ?>
    <div class="modal-scrim" id="modal-adjust" hidden>
        <div class="modal modal--md" role="dialog" aria-modal="true" aria-labelledby="modal-adjust-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="modal-adjust-title">Ajuster le stock</h2>
                    <p class="modal__subtitle">Toute entrée ou sortie manuelle exige un motif tracé dans le journal.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-adjust">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <p class="field__hint" data-adjust-context hidden style="margin-bottom: 12px;"></p>
                    <div class="form-grid">
                        <div class="field field--full">
                            <label class="field__label" for="adj-product">Produit</label>
                            <select class="field__input" id="adj-product" name="product_id" required>
                                <option value="">Choisir un produit…</option>
                                <?php foreach ($produits as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>"><?php echo e((string) $p['name'] . ' — ' . (string) $p['sku']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field field--full">
                            <label class="field__label" for="adj-location">Emplacement</label>
                            <select class="field__input" id="adj-location" name="location_id" required>
                                <option value="">Choisir un emplacement…</option>
                                <?php foreach ($emplacements as $l): ?>
                                    <option value="<?php echo (int) $l['id']; ?>"><?php echo e((string) $l['warehouse_name'] . ' · ' . (string) $l['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="adj-direction">Sens</label>
                            <select class="field__input" id="adj-direction" name="direction">
                                <option value="IN">Entrée (+)</option>
                                <option value="OUT">Sortie (−)</option>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="adj-quantity">Quantité</label>
                            <input class="field__input" id="adj-quantity" name="quantity" type="number" min="0.001" step="any" placeholder="0" required data-autofocus>
                        </div>
                        <div class="field field--full">
                            <label class="field__label" for="adj-reason">Motif</label>
                            <input class="field__input" id="adj-reason" name="reason" type="text" maxlength="180" placeholder="Casse, écart de comptage, don, retour…" required>
                            <p class="field__hint">Le motif est enregistré dans le mouvement et le journal d’audit.</p>
                        </div>
                    </div>
                </div>
                <div class="modal__footer">
                    <button class="btn btn--secondary" type="button" data-modal-close>Annuler</button>
                    <button class="btn btn--primary" type="submit">Enregistrer l’ajustement</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($peutTransferer): ?>
    <div class="modal-scrim" id="modal-transfer" hidden>
        <div class="modal modal--md" role="dialog" aria-modal="true" aria-labelledby="modal-transfer-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="modal-transfer-title">Transférer du stock</h2>
                    <p class="modal__subtitle">Déplace une quantité d’un emplacement vers un autre. Le stock total reste identique.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-transfer">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <p class="field__hint" data-adjust-context hidden style="margin-bottom: 12px;"></p>
                    <div class="form-grid">
                        <div class="field field--full">
                            <label class="field__label" for="tr-product">Produit</label>
                            <select class="field__input" id="tr-product" name="product_id" required>
                                <option value="">Choisir un produit…</option>
                                <?php foreach ($produits as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>"><?php echo e((string) $p['name'] . ' — ' . (string) $p['sku']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="tr-from">Emplacement source</label>
                            <select class="field__input" id="tr-from" name="from_location_id" required>
                                <option value="">Source…</option>
                                <?php foreach ($emplacements as $l): ?>
                                    <option value="<?php echo (int) $l['id']; ?>"><?php echo e((string) $l['warehouse_name'] . ' · ' . (string) $l['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="tr-to">Emplacement destination</label>
                            <select class="field__input" id="tr-to" name="to_location_id" required>
                                <option value="">Destination…</option>
                                <?php foreach ($emplacements as $l): ?>
                                    <option value="<?php echo (int) $l['id']; ?>"><?php echo e((string) $l['warehouse_name'] . ' · ' . (string) $l['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="tr-qty">Quantité</label>
                            <input class="field__input" id="tr-qty" name="quantity" type="number" min="0.001" step="any" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="tr-reason">Motif</label>
                            <input class="field__input" id="tr-reason" name="reason" type="text" maxlength="180" value="Transfert manuel">
                        </div>
                    </div>
                </div>
                <div class="modal__footer">
                    <button class="btn btn--secondary" type="button" data-modal-close>Annuler</button>
                    <button class="btn btn--primary" type="submit">Valider le transfert</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/stock.js"></script>
<script type="module" src="/assets/js/ui/narrative.js"></script>
</body>
</html>
