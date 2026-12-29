<?php
/**
 * Mouvements — journal des mouvements de stock.
 */
$state         = $state ?? 'loading';
$movements     = $movements ?? [];
$movementMeta  = $movementMeta ?? [];
$wmsDashboard  = $wmsDashboard ?? [];

$recherche = trim((string) ($_GET['search'] ?? ''));
$direction = strtoupper(trim((string) ($_GET['direction'] ?? '')));
$page      = max(1, (int) ($movementMeta['page'] ?? 1));
$pages     = max(1, (int) ($movementMeta['total_pages'] ?? 1));
$total     = (int) ($movementMeta['total'] ?? count($movements));
$can       = static fn (string $perm): bool => \App\Core\Rbac::can($perm);

$types = [
    'ADJUSTMENT_IN' => 'Ajustement entrée', 'ADJUSTMENT_OUT' => 'Ajustement sortie',
    'PURCHASE_RECEIPT' => 'Réception achat', 'SALES_SHIPMENT' => 'Expédition vente',
    'TRANSFER_IN' => 'Transfert entrée', 'TRANSFER_OUT' => 'Transfert sortie',
    'PUTAWAY' => 'Rangement', 'RETURN_IN' => 'Retour', 'RESERVATION' => 'Réservation',
    'RELEASE' => 'Libération', 'BLOCK' => 'Blocage', 'UNBLOCK' => 'Déblocage',
];

$qs = static function (array $extra = []) use ($recherche, $direction): string {
    $params = array_filter(array_merge([
        'search' => $recherche,
        'direction' => $direction,
    ], $extra), static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mouvements — StockMind AI</title>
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
        <?php $scope = 'Mouvements'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <?php $illu = 'entrees-sorties-stock'; $illuClass = 'page-head__art page-head__art--sm'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Traçabilité</span>
                        <h1 class="page-head__title">Mouvements de stock</h1>
                        <p class="page-head__desc">Toutes les entrées, sorties, transferts et réservations, avec leur motif et leur auteur.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/movements?format=csv" download>Exporter CSV</a>
                        <?php if ($can('wms.view')): ?>
                            <a class="btn btn--secondary btn--sm" href="/tasks">Tâches WMS</a>
                        <?php endif; ?>
                        <?php if ($can('stock.adjust')): ?>
                            <button class="btn btn--primary btn--sm" type="button" data-modal-open="modal-quick-adjust">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Ajuster le stock
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — redirection…</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : movements.view.</div>
                <?php else: ?>

                    <div class="grid grid--kpi mb-24">
                        <article class="kpi-card kpi-card--indigo">
                            <div class="kpi-card__header">
                                <div><span class="kpi-card__label">Mouvements enregistrés</span><div class="kpi-card__value"><b><?php echo $total; ?></b></div></div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18"/><path d="M15 6l6 6-6 6"/><path d="M9 6l-6 6 6 6"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Journal complet</span></div>
                        </article>
                        <article class="kpi-card kpi-card--amber">
                            <div class="kpi-card__header">
                                <div><span class="kpi-card__label">Tâches en attente</span><div class="kpi-card__value"><b><?php echo (int) ($wmsDashboard['en_attente'] ?? 0); ?></b></div></div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><a href="/tasks" style="color: var(--text-link); font-weight: 600;">Ouvrir les tâches</a></div>
                        </article>
                        <article class="kpi-card kpi-card--sky">
                            <div class="kpi-card__header">
                                <div><span class="kpi-card__label">Tâches en cours</span><div class="kpi-card__value"><b><?php echo (int) ($wmsDashboard['en_cours'] ?? 0); ?></b></div></div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Préparation et prélèvement</span></div>
                        </article>
                        <article class="kpi-card kpi-card--rose">
                            <div class="kpi-card__header">
                                <div><span class="kpi-card__label">Tâches urgentes</span><div class="kpi-card__value"><b><?php echo (int) ($wmsDashboard['urgentes'] ?? 0); ?></b></div></div>
                                <div class="kpi-card__icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg></div>
                            </div>
                            <div class="kpi-card__footer"><span class="text-3">Priorité haute</span></div>
                        </article>
                    </div>

                    <form class="filters" method="get" action="/movements" role="search">
                        <div class="filters__search">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="search" name="search" placeholder="Référence, motif…" value="<?php echo e($recherche); ?>" aria-label="Rechercher un mouvement">
                        </div>
                        <select name="direction" aria-label="Filtrer par sens">
                            <option value="">Tous les sens</option>
                            <option value="IN"<?php echo $direction === 'IN' ? ' selected' : ''; ?>>Entrées</option>
                            <option value="OUT"<?php echo $direction === 'OUT' ? ' selected' : ''; ?>>Sorties</option>
                        </select>
                        <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                        <?php if ($recherche !== '' || $direction !== ''): ?>
                            <a class="btn btn--ghost btn--sm" href="/movements">Réinitialiser</a>
                        <?php endif; ?>
                        <span class="filters__spacer"></span>
                        <span class="filters__count"><?php echo $total; ?> mouvement(s)</span>
                    </form>

                    <section class="panel">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Référence</th>
                                        <th scope="col">Produit</th>
                                        <th scope="col">Type</th>
                                        <th scope="col">Trajet</th>
                                        <th scope="col" class="num">Quantité</th>
                                        <th scope="col">Motif</th>
                                        <th scope="col">Par</th>
                                        <th scope="col">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($movements)): ?>
                                        <tr><td colspan="8">
                                            <div class="empty">
                                                <?php $illu = 'mouvements-cycle'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                                <span class="empty__title">Aucun mouvement trouvé</span>
                                                <span class="empty__text">Modifiez les filtres pour élargir la recherche.</span>
                                            </div>
                                        </td></tr>
                                    <?php else: ?>
                                        <?php foreach ($movements as $m): ?>
                                            <?php
                                            $estEntree = ($m['direction'] ?? '') === 'IN';
                                            $trajet = $m['from_location_code'] ?? null;
                                            $vers   = $m['to_location_code'] ?? null;
                                            ?>
                                            <tr>
                                                <td class="mono"><?php echo e((string) ($m['reference'] ?? '—')); ?></td>
                                                <td>
                                                    <span class="cell-main"><?php echo e((string) ($m['product_name'] ?? '—')); ?></span>
                                                    <span class="cell-sub mono"><?php echo e((string) ($m['sku'] ?? '')); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge <?php echo $estEntree ? 'badge--success' : 'badge--warning'; ?>"><?php echo $estEntree ? 'Entrée' : 'Sortie'; ?></span>
                                                    <span class="cell-sub"><?php echo e($types[$m['movement_type'] ?? ''] ?? (string) ($m['movement_type'] ?? '')); ?></span>
                                                </td>
                                                <td class="mono" style="font-size: 11.5px;"><?php echo e(($trajet ?? '—') . ' → ' . ($vers ?? '—')); ?></td>
                                                <td class="num"><strong style="color: var(--text-1);"><?php echo e(qty($m['quantity'] ?? 0)); ?></strong></td>
                                                <td><?php echo e((string) ($m['reason_label'] ?? '—')); ?></td>
                                                <td><?php echo e((string) ($m['username'] ?? '—')); ?></td>
                                                <td class="nowrap" style="font-size: 12px;"><?php echo e(dt($m['performed_at'] ?? null)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($pages > 1): ?>
                            <div class="pagination">
                                <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> mouvement(s)</span>
                                <div class="pagination__nav">
                                    <a class="pagination__btn" href="/movements<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                    <a class="pagination__btn" href="/movements<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <?php if ($can('stock.adjust')): ?>
    <div class="modal-scrim" id="modal-quick-adjust" hidden>
        <div class="modal modal--md" role="dialog" aria-modal="true" aria-labelledby="qa-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="qa-title">Ajuster le stock</h2>
                    <p class="modal__subtitle">Choisissez le produit et l’emplacement dans la page Stock.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="modal__body">
                <p class="field__hint" style="line-height: 1.6;">L’ajustement se fait depuis la page Stock, où chaque ligne affiche déjà le produit et l’emplacement exacts. Le formulaire s’ouvre prérempli.</p>
            </div>
            <div class="modal__footer">
                <button class="btn btn--secondary" type="button" data-modal-close>Fermer</button>
                <a class="btn btn--primary" href="/stock?adjust=1">Ouvrir la page Stock</a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/actions.js"></script>
</body>
</html>
