<?php
/**
 * Livraisons — expéditions clients et confirmation de réception.
 */
$livraisons    = $livraisons ?? [];
$meta          = $meta ?? [];
$peutConfirmer = $peutConfirmer ?? false;

$page     = max(1, (int) ($meta['page'] ?? 1));
$pages    = max(1, (int) ($meta['total_pages'] ?? 1));
$total    = (int) ($meta['total'] ?? count($livraisons));
$recherche = trim((string) ($_GET['search'] ?? ''));
$statutFiltre = strtoupper(trim((string) ($_GET['status'] ?? '')));

$statuts = [
    'PLANNED' => ['info', 'Planifiée'], 'IN_TRANSIT' => ['warn', 'En transit'],
    'SHIPPED' => ['info', 'Expédiée'], 'DELIVERED' => ['ok', 'Livrée'],
    'FAILED' => ['danger', 'Échec'], 'RETURNED' => ['danger', 'Retournée'],
];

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
    <title>Livraisons — StockMind AI</title>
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
        <?php $scope = 'Livraisons'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Expéditions</span>
                        <h1 class="page-head__title">Livraisons</h1>
                        <p class="page-head__desc">Suivez les expéditions clients et confirmez la réception pour clôturer les commandes.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/deliveries?format=csv" download>Exporter CSV</a>
                        <a class="btn btn--secondary btn--sm" href="/sales">Commandes clients</a>
                    </div>
                </div>

                <form class="filters" method="get" action="/deliveries" role="search">
                    <div class="filters__search">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="search" name="search" placeholder="Référence, client, suivi…" value="<?php echo e($recherche); ?>" aria-label="Rechercher une livraison">
                    </div>
                    <select name="status" aria-label="Filtrer par statut">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $statutFiltre === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($recherche !== '' || $statutFiltre !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="/deliveries">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> livraison(s)</span>
                </form>

                <section class="panel">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Commande</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Transporteur</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Suivi</th>
                                    <th scope="col" class="num">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($livraisons)): ?>
                                    <tr><td colspan="7">
                                        <div class="empty">
                                            <?php $illu = 'livraison-commande'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                            <span class="empty__title">Aucune livraison</span>
                                            <span class="empty__text">Expédiez une commande client pour créer une livraison.</span>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($livraisons as $l): ?>
                                        <?php
                                        [$sev, $libelle] = $statuts[$l['status'] ?? ''] ?? ['info', (string) ($l['status'] ?? '—')];
                                        $st = (string) ($l['status'] ?? '');
                                        $cloture = in_array($st, ['DELIVERED', 'CANCELLED', 'RETURNED'], true);
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="cell-main mono"><?php echo e((string) ($l['reference'] ?? '—')); ?></span>
                                                <span class="cell-sub"><?php echo e((string) ($l['created_at'] ?? '')); ?></span>
                                            </td>
                                            <td class="mono"><?php echo e((string) ($l['order_reference'] ?? '—')); ?></td>
                                            <td class="cell-main" style="font-weight: 500;"><?php echo e((string) ($l['customer_name'] ?? '—')); ?></td>
                                            <td><?php echo e((string) ($l['carrier'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($libelle); ?></span></td>
                                            <td class="mono"><?php echo e((string) ($l['tracking_number'] ?? '—')); ?></td>
                                            <td class="num">
                                                <div class="row-actions" style="justify-content: flex-end;">
                                                    <?php if ($peutConfirmer && !$cloture): ?>
                                                        <button class="btn btn--sm btn--primary" type="button"
                                                            data-api-action="sales/deliveries/<?php echo (int) ($l['id'] ?? 0); ?>/confirm"
                                                            data-confirm="Confirmer la réception de cette livraison ? La commande sera marquée comme livrée."
                                                            data-success="Livraison confirmée.">Confirmer la réception</button>
                                                    <?php else: ?>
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
                            <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> livraison(s)</span>
                            <div class="pagination__nav">
                                <a class="pagination__btn" href="/deliveries<?php echo e($qs(['page' => max(1, $page - 1)])); ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                <a class="pagination__btn" href="/deliveries<?php echo e($qs(['page' => min($pages, $page + 1)])); ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/actions.js"></script>
</body>
</html>
