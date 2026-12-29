<?php
/**
 * Reliquats clients (backorders) — consultation et filtrage par statut.
 *
 * Données servies par la route /backorders (FlowController::backorders).
 * Le traitement d'un reliquat se fait par la réservation ou l'expédition de
 * la commande client concernée.
 */
$reliquats    = $reliquats ?? [];
$meta         = $meta ?? [];
$filtreStatut = $filtreStatut ?? '';

$statuts = [
    'OPEN' => ['warn', 'Ouvert'], 'PARTIALLY_FULFILLED' => ['info', 'Partiellement servi'],
    'FULFILLED' => ['ok', 'Servi'], 'CANCELLED' => ['danger', 'Annulé'],
];
$priorites = [
    'LOW' => ['info', 'Basse'], 'NORMAL' => ['info', 'Normale'],
    'HIGH' => ['warn', 'Haute'], 'URGENT' => ['danger', 'Urgente'],
];
$total = (int) ($meta['total'] ?? count($reliquats));
$page  = max(1, (int) ($meta['page'] ?? 1));
$pages = max(1, (int) ($meta['total_pages'] ?? 1));
$lienPage = static function (int $p) use ($filtreStatut): string {
    return '/backorders?' . http_build_query(array_filter([
        'status' => $filtreStatut, 'page' => $p,
    ], static fn ($v) => $v !== '' && $v !== null));
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reliquats — StockMind AI</title>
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
        <?php $scope = 'Reliquats'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Ventes</span>
                        <h1 class="page-head__title">Reliquats clients</h1>
                        <p class="page-head__desc">Quantités commandées non encore servies. Traitez-les en réservant et en expédiant la commande client.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/sales">Ouvrir les commandes clients</a>
                    </div>
                </div>

                <div class="alert alert--neutral" style="margin-bottom: var(--sp-12);">
                    <div class="alert__content"><p class="alert__text">Un reliquat se résorbe quand le stock redevient disponible : ouvrez la commande dans « Commandes clients », puis lancez la réservation et l'expédition. Les reliquats se mettent à jour automatiquement.</p></div>
                </div>

                <form class="filters" method="get" action="/backorders" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-12);">
                    <select class="input" name="status" aria-label="Filtrer par statut" style="max-width: 240px;">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [$sev, $lib]): ?>
                            <option value="<?php echo e($code); ?>"<?php echo $filtreStatut === $code ? ' selected' : ''; ?>><?php echo e($lib); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--secondary btn--sm" type="submit">Filtrer</button>
                    <?php if ($filtreStatut !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="/backorders">Réinitialiser</a>
                    <?php endif; ?>
                    <span class="filters__spacer"></span>
                    <span class="filters__count"><?php echo $total; ?> reliquat(s)</span>
                </form>

                <section class="panel">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Commande</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Produit</th>
                                    <th scope="col" class="num">Reliquat</th>
                                    <th scope="col" class="num">Déjà servi</th>
                                    <th scope="col" class="num">Restant</th>
                                    <th scope="col">Priorité</th>
                                    <th scope="col">Date prévue</th>
                                    <th scope="col">Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reliquats)): ?>
                                    <tr><td colspan="9">
                                        <div class="empty">
                                            <?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                            <span class="empty__title">Aucun reliquat</span>
                                            <span class="empty__text">Toutes les commandes sont servies pour ce filtre.</span>
                                        </div>
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($reliquats as $r): ?>
                                        <?php [$sev, $lib] = $statuts[$r['status'] ?? ''] ?? ['info', (string) ($r['status'] ?? '—')]; ?>
                                        <?php [$sevP, $libP] = $priorites[$r['priority'] ?? ''] ?? ['info', (string) ($r['priority'] ?? '—')]; ?>
                                        <tr>
                                            <td class="mono"><?php echo e((string) ($r['order_reference'] ?? '—')); ?></td>
                                            <td><?php echo e((string) ($r['customer_name'] ?? '—')); ?></td>
                                            <td>
                                                <span class="cell-main"><?php echo e((string) ($r['product_name'] ?? '—')); ?></span>
                                                <span class="cell-sub mono"><?php echo e((string) ($r['sku'] ?? '')); ?></span>
                                            </td>
                                            <td class="num"><?php echo e(rtrim(rtrim(number_format((float) ($r['qty_backordered'] ?? 0), 3, ',', ' '), '0'), ',')); ?></td>
                                            <td class="num"><?php echo e(rtrim(rtrim(number_format((float) ($r['qty_fulfilled'] ?? 0), 3, ',', ' '), '0'), ',')); ?></td>
                                            <td class="num"><?php echo e(rtrim(rtrim(number_format((float) ($r['qty_restante'] ?? 0), 3, ',', ' '), '0'), ',')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sevP); ?>"><span class="dot"></span><?php echo e($libP); ?></span></td>
                                            <td><?php echo e((string) ($r['expected_date'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo e($sev); ?>"><span class="dot"></span><?php echo e($lib); ?></span></td>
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
</script>
</body>
</html>
