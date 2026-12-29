<?php
/**
 * Fournisseurs — liste et accès au score.
 */
$state     = $state ?? 'data';
$error     = $error ?? null;
$suppliers = $suppliers ?? [];
$meta      = $meta ?? [];
$search    = $search ?? '';

$page  = max(1, (int) ($meta['page'] ?? 1));
$pages = max(1, (int) ($meta['total_pages'] ?? 1));
$total = (int) ($meta['total'] ?? count($suppliers));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fournisseurs — StockMind AI</title>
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
        <?php $scope = 'Fournisseurs'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Catalogue</span>
                        <h1 class="page-head__title">Fournisseurs</h1>
                        <p class="page-head__desc">Trouvez un partenaire, consultez son contact et ouvrez sa fiche de score.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/suppliers?format=csv" download>Exporter CSV</a>
                        <?php if (\App\Core\Rbac::can('purchases.view')): ?>
                            <a class="btn btn--secondary btn--sm" href="/suppliers/scorecards">Fiches de score</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — redirection…</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : suppliers.view.</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-banner"><?php echo e((string) ($error['message'] ?? 'Erreur de chargement.')); ?></div>
                <?php else: ?>

                    <form class="filters" method="get" action="/suppliers" role="search">
                        <div class="filters__search">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="search" name="search" placeholder="Nom, code ou e-mail…" value="<?php echo e($search); ?>" aria-label="Rechercher un fournisseur">
                        </div>
                        <button class="btn btn--secondary btn--sm" type="submit">Rechercher</button>
                        <?php if ($search !== ''): ?>
                            <a class="btn btn--ghost btn--sm" href="/suppliers">Réinitialiser</a>
                        <?php endif; ?>
                        <span class="filters__spacer"></span>
                        <span class="filters__count"><?php echo $total; ?> fournisseur(s)</span>
                    </form>

                    <section class="panel">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Code</th>
                                        <th scope="col">Fournisseur</th>
                                        <th scope="col">Contact</th>
                                        <th scope="col">Ville</th>
                                        <th scope="col">Score</th>
                                        <th scope="col" class="num">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($suppliers)): ?>
                                        <tr><td colspan="6">
                                            <div class="empty">
                                                <?php $illu = 'fiches-tiers'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                                <span class="empty__title">Aucun fournisseur trouvé</span>
                                                <span class="empty__text">Modifiez votre recherche.</span>
                                            </div>
                                        </td></tr>
                                    <?php else: ?>
                                        <?php foreach ($suppliers as $s): ?>
                                            <tr>
                                                <td class="mono"><?php echo e((string) ($s['code'] ?? '—')); ?></td>
                                                <td>
                                                    <span class="cell-main"><?php echo e((string) ($s['name'] ?? '—')); ?></span>
                                                    <span class="cell-sub"><?php echo e((string) ($s['status'] ?? '')); ?></span>
                                                </td>
                                                <td>
                                                    <?php if (!empty($s['email'])): ?><span class="cell-sub" style="margin-top: 0; color: var(--text-2);"><?php echo e((string) $s['email']); ?></span><?php endif; ?>
                                                    <?php if (!empty($s['phone'])): ?><span class="cell-sub"><?php echo e((string) $s['phone']); ?></span><?php endif; ?>
                                                    <?php if (empty($s['email']) && empty($s['phone'])): ?>—<?php endif; ?>
                                                </td>
                                                <td><?php echo e((string) ($s['city'] ?? '—')); ?></td>
                                                <td>
                                                    <?php if (isset($s['score_global']) && $s['score_global'] !== null): ?>
                                                        <span class="badge <?php echo (float) $s['score_global'] >= 80 ? 'badge--success' : ((float) $s['score_global'] >= 60 ? 'badge--warning' : 'badge--danger'); ?>"><?php echo e(number_format((float) $s['score_global'], 1, ',', ' ')); ?> / 100</span>
                                                    <?php else: ?>
                                                        <span class="text-3">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="num">
                                                    <a class="btn btn--sm btn--secondary" href="/suppliers/<?php echo (int) ($s['id'] ?? 0); ?>/score">Voir le score</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($pages > 1): ?>
                            <div class="pagination">
                                <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> fournisseur(s)</span>
                                <div class="pagination__nav">
                                    <a class="pagination__btn" href="/suppliers?page=<?php echo max(1, $page - 1); ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                    <a class="pagination__btn" href="/suppliers?page=<?php echo min($pages, $page + 1); ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
</body>
</html>
