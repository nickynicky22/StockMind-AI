<?php
$state = $state ?? 'loading';
$error = $error ?? null;
$brands = $brands ?? [];
$meta = $meta ?? [];
$search = $search ?? '';
$lienPagination = static function (int $page) use ($meta, $search): string {
    $params = array_filter(['search' => (string)$search, 'page' => $page], static fn($v)=>$v!==''&&$v!==null);
    return '/brands?' . http_build_query($params);
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Marques — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css"><link rel="stylesheet" href="/assets/css/base.css"><link rel="stylesheet" href="/assets/css/layout.css"><link rel="stylesheet" href="/assets/css/components.css"><link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <style>.table-wrap{overflow-x:auto;border:1px solid var(--border-1);border-radius:var(--r-md);background:var(--surface-1)}.table{width:100%;border-collapse:collapse;font-size:var(--fs-13)}.table th{text-align:left;padding:var(--sp-12)var(--sp-16);background:var(--surface-2);border-bottom:1px solid var(--border-1);white-space:nowrap}.table td{padding:var(--sp-12)var(--sp-16);border-bottom:1px solid var(--border-subtle)}.toolbar{display:flex;gap:var(--sp-8);flex-wrap:wrap;align-items:center;margin-bottom:var(--sp-16)}.toolbar__search{flex:1 1 280px;display:flex;gap:var(--sp-4)}.toolbar__search input{flex:1}.pagination{display:flex;align-items:center;justify-content:space-between;gap:var(--sp-12);margin-top:var(--sp-16);flex-wrap:wrap}.pagination__count{font-size:var(--fs-13);color:var(--text-2)}.empty{padding:var(--sp-40)var(--sp-24);text-align:center;color:var(--text-3)}</style>
</head>
<body><a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__.'/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope='Marques'; include __DIR__.'/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0"><div class="app-content__inner">
            <?php if($state==='loading'): ?><div class="loading"><span class="spinner"></span>Chargement…</div>
            <?php elseif($state==='unauthorized'): ?><div class="error-banner">Session expirée.</div><script>window.location.href='/login';</script>
            <?php elseif($state==='forbidden'): ?><div class="error-banner">Permission requise : brands.view.</div>
            <?php elseif($state==='error'): ?><div class="error-banner"><?php echo htmlspecialchars($error['message'] ?? 'Erreur serveur.'); ?></div>
            <?php else: ?>
            <div class="page-header"><div class="page-header__main"><h1 class="page-header__title">Marques</h1><p class="page-header__description">Référentiel des marques.</p></div>
                <div class="page-header__actions"><form class="toolbar" method="get"><div class="toolbar__search"><svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg><input type="search" name="search" placeholder="Rechercher…" value="<?php echo htmlspecialchars($search); ?>"></div><button class="btn btn--sm btn--secondary" type="submit">Rechercher</button><?php if($search!==''): ?><a class="btn btn--sm btn--ghost" href="/brands">Réinitialiser</a><?php endif;?></form></div>
            </div>
            <?php if($brands===[]): ?><div class="empty"><?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p><?php echo $search!==''?'Aucune marque ne correspond.':'Aucune marque enregistrée.'; ?></p><?php if($search!==''): ?><p><a class="back-link" href="/brands">Effacer</a></p><?php endif;?></div>
            <?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Code</th><th>Nom</th><th>Statut</th></tr></thead><tbody>
                <?php foreach($brands as $b): ?><tr><td><b><?php echo htmlspecialchars($b['code'] ?? '—'); ?></b></td><td><?php echo htmlspecialchars($b['name'] ?? '—'); ?></td><td><?php echo (int)($b['is_active'] ?? 0)?'<span class="status status--available">Actif</span>':'<span class="status status--neutral">Inactif</span>'; ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if(!empty($meta['total_pages'])): ?><div class="pagination"><span class="pagination__count">Page <?php echo (int)$meta['page']; ?>/<?php echo (int)$meta['total_pages']; ?> · <?php echo (int)$meta['total']; ?></span><div class="pagination__nav"><?php if($meta['page']>1): ?><a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lienPagination($meta['page']-1)); ?>">Précédent</a><?php endif; ?><?php if($meta['page']<$meta['total_pages']): ?><a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lienPagination($meta['page']+1)); ?>">Suivant</a><?php endif; ?></div></div><?php endif; ?>
            <?php endif; endif; ?>
        </div></main>
    </div><div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script><script type="module" src="/assets/js/ui/menu.js"></script><script type="module">import {initTheme} from '/assets/js/ui/theme.js';initTheme();</script>
</body></html>

