<?php
/**
 * Barre supérieure partagée par les pages métier — StockMind AI.
 * Variable attendue : $scope — libellé de la page courante.
 */
$scope = $scope ?? 'StockMind AI';

$u = \App\Core\Auth::user() ?? [];
$nomComplet = trim((string) ($u['first_name'] ?? '') . ' ' . (string) ($u['last_name'] ?? ''));
$nomAffiche = $nomComplet !== '' ? $nomComplet : (string) ($u['username'] ?? 'Mon compte');
$initiales  = strtoupper(mb_substr((string) ($u['first_name'] ?? $u['username'] ?? 'U'), 0, 1) . mb_substr((string) ($u['last_name'] ?? ''), 0, 1));
if ($initiales === '') { $initiales = 'U'; }

// Badge alertes réel (calculé une seule fois par page).
if (!isset($badgeAlertes)) {
    $badgeAlertes = 0;
    try {
        if (\App\Core\Rbac::can('alerts.view')) {
            $statsAlertes = \App\Core\AlertEngine::statistics();
            $badgeAlertes = (int) ($statsAlertes['ouvertes'] ?? 0);
        }
    } catch (\Throwable $e) {
        $badgeAlertes = 0;
    }
}
?>
<header class="app-topbar">
    <div class="app-topbar__left">
        <button class="topbar-toggle topbar-menu-btn" id="menu-toggle" type="button" aria-label="Ouvrir la navigation" aria-controls="app-sidebar" aria-expanded="false">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
        </button>
        <button class="topbar-toggle" id="sidebar-toggle" type="button" aria-label="Réduire ou agrandir le menu" title="Réduire / agrandir le menu">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
        </button>
        <nav class="topbar-crumb" aria-label="Fil d'Ariane">
            <span class="topbar-crumb__root">StockMind AI</span>
            <svg class="topbar-crumb__sep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
            <span class="topbar-crumb__current"><?php echo e($scope); ?></span>
        </nav>
    </div>
    <div class="app-topbar__center">
        <form class="topbar-search" method="get" action="/products" role="search">
            <svg class="topbar-search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="search" id="global-search" name="search" class="topbar-search__input" placeholder="Rechercher un produit, un SKU…" aria-label="Rechercher un produit" value="<?php echo e((string) ($_GET['search'] ?? '')); ?>">
            <kbd class="topbar-search__kbd" aria-hidden="true">Ctrl K</kbd>
        </form>
    </div>
    <div class="app-topbar__right">
        <?php if (\App\Core\Rbac::can('alerts.view')): ?>
        <a class="topbar-icon-btn" href="/alerts" aria-label="Alertes ouvertes : <?php echo (int) $badgeAlertes; ?>" title="Alertes">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
            <?php if ((int) $badgeAlertes > 0): ?>
                <span class="topbar-notif-count" data-notif-count><?php echo (int) $badgeAlertes > 99 ? '99+' : (int) $badgeAlertes; ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
        <button class="topbar-icon-btn" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thème clair ou sombre">
            <svg class="icon theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/></svg>
            <svg class="icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </button>
        <div class="menu-wrap">
            <button class="topbar-user" type="button" data-menu-trigger="user-menu" aria-haspopup="menu" aria-expanded="false" aria-label="Menu du compte">
                <span class="topbar-user__avatar" aria-hidden="true"><?php echo e($initiales); ?></span>
                <span class="topbar-user__name"><?php echo e($nomAffiche); ?></span>
                <svg class="topbar-user__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="menu" id="user-menu" role="menu" hidden>
                <div class="menu__header">
                    <b><?php echo e($nomAffiche); ?></b>
                    <?php echo e((string) ($u['email'] ?? '')); ?>
                </div>
                <a class="menu__item" role="menuitem" href="/settings">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 1v2m0 18v2M4.2 4.2l1.4 1.4m12.8 12.8l1.4 1.4M1 12h2m18 0h2M4.2 19.8l1.4-1.4m12.8-12.8 1.4-1.4"/></svg>
                    Mon compte et paramètres
                </a>
                <a class="menu__item" role="menuitem" href="/settings/password">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Changer mon mot de passe
                </a>
                <div class="menu__sep"></div>
                <button class="menu__item menu__item--danger" role="menuitem" type="button" data-logout>
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Se déconnecter
                </button>
            </div>
        </div>
    </div>
</header>
