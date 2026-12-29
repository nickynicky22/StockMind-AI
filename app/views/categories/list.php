<?php
/**
 * Catégories — liste des catégories de produits.
 *
 * États gérés : loading | unauthorized | forbidden | error | data (dont vide).
 * Recherche et pagination sont portées par l'URL (GET), sans JavaScript.
 */

$state      = $state ?? 'loading';
$error      = $error ?? null;
$categories = $categories ?? [];
$meta       = $meta ?? [];
$search     = $search ?? '';

$lienPagination = static function (int $page) use ($meta, $search): string {
    $params = array_filter([
        'search' => (string) $search,
        'page'   => $page,
    ], static fn ($v) => $v !== '' && $v !== null);
    return '/categories?' . http_build_query($params);
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Catégories — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <style>
        .table-wrap { overflow-x: auto; border: 1px solid var(--border-1); border-radius: var(--r-md); background-color: var(--surface-1); }
        .table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .table th { text-align: left; padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); font-weight: var(--fw-medium); border-bottom: 1px solid var(--border-1); white-space: nowrap; }
        .table td { padding: var(--sp-12) var(--sp-16); border-bottom: 1px solid var(--border-subtle); }
        .table tbody tr:hover { background-color: var(--surface-hover); }
        .toolbar { display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16); }
        .toolbar__search { flex: 1 1 280px; display: flex; gap: var(--sp-4); }
        .toolbar__search input { flex: 1; }
        .pagination { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-12); margin-top: var(--sp-16); flex-wrap: wrap; }
        .pagination__count { font-size: var(--fs-13); color: var(--text-2); }
        .pagination__nav { display: flex; gap: var(--sp-4); }
        .empty { padding: var(--sp-40) var(--sp-24); text-align: center; color: var(--text-3); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Catégories'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement des catégories…</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Vous n'avez pas la permission d'accéder à cette liste (categories.view).</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-banner"><?php echo htmlspecialchars($error['message'] ?? 'Erreur serveur.'); ?></div>
                    <?php if (!empty($error['code'])): ?>
                        <p class="text-13 text-3">Code <?php echo (int) $error['code']; ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="page-header">
                        <div class="page-header__main">
                            <h1 class="page-header__title">Catégories</h1>
                            <p class="page-header__description">Classification des produits.</p>
                        </div>
                        <div class="page-header__actions">
                            <form class="toolbar" method="get" action="/categories">
                                <div class="toolbar__search">
                                    <svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                    <input type="search" name="search" placeholder="Rechercher…" value="<?php echo htmlspecialchars((string) $search); ?>">
                                </div>
                                <button class="btn btn--sm btn--secondary" type="submit">Rechercher</button>
                                <?php if ((string) $search !== ''): ?>
                                    <a class="btn btn--sm btn--ghost" href="/categories">Réinitialiser</a>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                    <?php if ($categories === []): ?>
                        <div class="empty">
                            <?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                            <p><?php echo (string) $search !== '' ? 'Aucune catégorie ne correspond à cette recherche.' : 'Aucune catégorie enregistrée pour le moment.'; ?></p>
                            <?php if ((string) $search !== ''): ?>
                                <p><a class="back-link" href="/categories">Effacer la recherche</a></p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Nom</th>
                                        <th>Description</th>
                                        <th>Statut</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $cat): ?>
                                    <tr>
                                        <td><b><?php echo htmlspecialchars($cat['code'] ?? '—'); ?></b></td>
                                        <td><?php echo htmlspecialchars($cat['name'] ?? '—'); ?></td>
                                        <td><?php echo htmlspecialchars($cat['description'] ?? '—'); ?></td>
                                        <td>
                                            <?php if ((int) ($cat['is_active'] ?? 1) === 1): ?>
                                                <span class="status status--available">Actif</span>
                                            <?php else: ?>
                                                <span class="status status--neutral">Inactif</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (!empty($meta['total_pages'])): ?>
                            <div class="pagination">
                                <span class="pagination__count">
                                    Page <?php echo (int) $meta['page']; ?>/<?php echo (int) $meta['total_pages']; ?> · <?php echo (int) $meta['total']; ?> catégorie(s)
                                </span>
                                <div class="pagination__nav">
                                    <?php if ((int) $meta['page'] > 1): ?>
                                        <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lienPagination((int) $meta['page'] - 1)); ?>">Précédent</a>
                                    <?php endif; ?>
                                    <?php if ((int) $meta['page'] < (int) $meta['total_pages']): ?>
                                        <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lienPagination((int) $meta['page'] + 1)); ?>">Suivant</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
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

