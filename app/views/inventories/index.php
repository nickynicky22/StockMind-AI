<?php
/**
 * Inventaires physiques — campagnes, comptage et validation.
 */
$inventaires  = $inventaires ?? [];
$meta         = $meta ?? [];
$entrepots    = $entrepots ?? [];
$categories   = $categories ?? [];
$peutCreer    = $peutCreer ?? false;
$peutCompter  = $peutCompter ?? false;
$peutValider  = $peutValider ?? false;

$page     = max(1, (int) ($meta['page'] ?? 1));
$pages    = max(1, (int) ($meta['total_pages'] ?? 1));
$total    = (int) ($meta['total'] ?? count($inventaires));
$statutFiltre = strtoupper(trim((string) ($_GET['status'] ?? '')));
$entrepotFiltre = (int) ($_GET['warehouse_id'] ?? 0);

$statuts = [
    'DRAFT' => ['neutral', 'Brouillon'], 'OPEN' => ['warn', 'Ouvert'], 'IN_PROGRESS' => ['info', 'En cours'],
    'REVIEW' => ['warn', 'À revoir'], 'VALIDATED' => ['ok', 'Validé'], 'CANCELLED' => ['danger', 'Annulé'],
];
$typesInv = ['FULL' => 'Complet', 'CYCLE' => 'Tournant', 'SPOT' => 'Ponctuel', 'ABC' => 'ABC', 'BLIND' => 'À l’aveugle'];

$qs = static function (array $extra = []) use ($statutFiltre, $entrepotFiltre): string {
    $params = array_filter(array_merge([
        'status' => $statutFiltre,
        'warehouse_id' => $entrepotFiltre ?: null,
    ], $extra), static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventaires — StockMind AI</title>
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
        <?php $scope = 'Inventaires'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Contrôle physique</span>
                        <h1 class="page-head__title">Inventaires</h1>
                        <p class="page-head__desc">Ouvrez une campagne, saisissez les quantités comptées puis validez pour appliquer les écarts au stock.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/inventories?format=csv" download>Exporter CSV</a>
                        <?php if ($peutCreer): ?>
                            <button class="btn btn--primary btn--sm" type="button" id="btn-new-inv" data-modal-open="modal-inv">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Nouvel inventaire
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <form class="filters" method="get" action="/inventories">
                    <select name="status" aria-label="Filtrer par statut">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $statutFiltre === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="warehouse_id" aria-label="Filtrer par entrepôt">
                        <option value="">Tous les entrepôts</option>
                        <?php foreach ($entrepots as $w): ?>
                            <option value="<?php echo (int) $w['id']; ?>"<?php echo $entrepotFiltre === (int) $w['id'] ? ' selected' : ''; ?>><?php echo e((string) $w['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($statutFiltre !== '' || $entrepotFiltre > 0): ?>
                        <a class="btn btn--ghost btn--sm" href="/inventories">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> campagne(s)</span>
                </form>

                <section class="panel">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Avancement</th>
                                    <th scope="col">Fiabilité</th>
                                    <th scope="col">Créée le</th>
                                    <th scope="col" class="num">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($inventaires)): ?>
                                    <tr><td colspan="8">
                                        <div class="empty">
                                            <span class="empty__icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg></span>
                                            <span class="empty__title">Aucune campagne d’inventaire</span>
                                            <span class="empty__text"><?php echo $peutCreer ? 'Ouvrez un inventaire pour figer le stock théorique et démarrer le comptage.' : 'Aucune campagne ne correspond aux filtres.'; ?></span>
                                            <?php if ($peutCreer): ?>
                                                <button class="btn btn--primary btn--sm" type="button" data-modal-open="modal-inv" style="margin-top: 6px;">Ouvrir un inventaire</button>
                                            <?php endif; ?>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($inventaires as $inv): ?>
                                        <?php
                                        [$sev, $libelle] = $statuts[$inv['status'] ?? ''] ?? ['info', (string) ($inv['status'] ?? '—')];
                                        $st = (string) ($inv['status'] ?? '');
                                        $editable = in_array($st, ['IN_PROGRESS', 'OPEN', 'REVIEW'], true);
                                        $totalLignes = (int) ($inv['total_lines'] ?? 0);
                                        $comptees = (int) ($inv['counted_lines'] ?? 0);
                                        $pct = $totalLignes > 0 ? min(100, (int) round($comptees / $totalLignes * 100)) : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="cell-main mono"><?php echo e((string) ($inv['reference'] ?? '—')); ?></span>
                                                <span class="cell-sub"><?php echo e((string) ($inv['zone_name'] ?? '')); ?></span>
                                            </td>
                                            <td><span class="badge badge--neutral"><?php echo e($typesInv[$inv['inventory_type'] ?? ''] ?? (string) ($inv['inventory_type'] ?? '—')); ?></span></td>
                                            <td><?php echo e((string) ($inv['warehouse_name'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($libelle); ?></span></td>
                                            <td>
                                                <div style="min-width: 110px;">
                                                    <div style="display: flex; justify-content: space-between; font-size: 11.5px; color: var(--text-3); margin-bottom: 4px;">
                                                        <span><?php echo $comptees; ?>/<?php echo $totalLignes; ?></span><span><?php echo $pct; ?> %</span>
                                                    </div>
                                                    <div style="height: 5px; border-radius: 99px; background: var(--surface-3); overflow: hidden;"><div style="height: 100%; width: <?php echo $pct; ?>%; background: #6366F1; border-radius: 99px;"></div></div>
                                                </div>
                                            </td>
                                            <td><?php echo $inv['accuracy_rate'] !== null ? e(number_format((float) $inv['accuracy_rate'], 1, ',', ' ')) . ' %' : '—'; ?></td>
                                            <td class="nowrap" style="font-size: 12px;"><?php echo e(dt($inv['created_at'] ?? null)); ?></td>
                                            <td class="num">
                                                <div class="row-actions" style="justify-content: flex-end;">
                                                    <button class="btn btn--sm <?php echo $editable && $peutCompter ? 'btn--primary' : 'btn--secondary'; ?> js-inv-count" type="button"
                                                        data-id="<?php echo (int) ($inv['id'] ?? 0); ?>"
                                                        data-can-count="<?php echo $editable && $peutCompter ? '1' : '0'; ?>"
                                                        data-can-validate="<?php echo $editable && $peutValider ? '1' : '0'; ?>">
                                                        <?php echo $editable && $peutCompter ? 'Compter' : 'Consulter'; ?>
                                                    </button>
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
                            <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> campagne(s)</span>
                            <div class="pagination__nav">
                                <a class="pagination__btn" href="/inventories<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                <a class="pagination__btn" href="/inventories<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

    <?php if ($peutCreer): ?>
    <div class="modal-scrim" id="modal-inv" hidden>
        <div class="modal modal--md" role="dialog" aria-modal="true" aria-labelledby="inv-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="inv-title">Nouvel inventaire</h2>
                    <p class="modal__subtitle">Le stock théorique est figé à l’ouverture. Le comptage se fait ensuite ligne par ligne.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="form-inv">
                <div class="modal__body">
                    <div class="modal__error" data-modal-error hidden></div>
                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label" for="inv-warehouse">Entrepôt</label>
                            <select class="field__input" id="inv-warehouse" name="warehouse_id" required>
                                <option value="">Choisir…</option>
                                <?php foreach ($entrepots as $w): ?>
                                    <option value="<?php echo (int) $w['id']; ?>"><?php echo e((string) $w['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="inv-type">Type d’inventaire</label>
                            <select class="field__input" id="inv-type" name="inventory_type">
                                <?php foreach ($typesInv as $code => $lib): ?>
                                    <option value="<?php echo e($code); ?>"><?php echo e($lib); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="inv-category">Catégorie (facultatif)</label>
                            <select class="field__input" id="inv-category" name="category_id">
                                <option value="">Toutes les catégories</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>"><?php echo e((string) $c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="inv-date">Date planifiée</label>
                            <input class="field__input" id="inv-date" name="planned_date" type="date" value="<?php echo e(date('Y-m-d')); ?>">
                        </div>
                    </div>
                </div>
                <div class="modal__footer">
                    <button class="btn btn--secondary" type="button" data-modal-close>Annuler</button>
                    <button class="btn btn--primary" type="submit">Ouvrir l’inventaire</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="modal-scrim" id="modal-count" hidden>
        <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="count-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="count-title">Comptage de l’inventaire</h2>
                    <p class="modal__subtitle" data-count-head>Chargement…</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="modal__body">
                <div class="modal__error" data-modal-error hidden></div>
                <div class="count-list" id="count-lines"></div>
            </div>
            <div class="modal__footer">
                <button class="btn btn--secondary" type="button" data-modal-close>Fermer</button>
                <button class="btn btn--primary" type="button" id="btn-validate-inv" hidden>Valider l’inventaire</button>
            </div>
        </div>
    </div>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/inventories.js"></script>
</body>
</html>
