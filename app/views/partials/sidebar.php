<?php
/**
 * Navigation latérale partagée — StockMind AI.
 *
 * Variables attendues (optionnelles) :
 *   $actif         chemin de la page courante (ex. '/stock')
 *   $badgeAlertes  nombre d'alertes ouvertes affiché dans le badge
 */

$badgeAlertes = $badgeAlertes ?? null;

$chemin = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
$actif  = ($actif ?? '') !== '' ? (string) $actif : $chemin;

$estActif = static function (string $href) use ($actif): bool {
    if ($href === '/dashboard') {
        return $actif === '/dashboard';
    }
    return $actif === $href || str_starts_with($actif, $href . '/');
};

$can = static fn (string $permission): bool => \App\Core\Rbac::can($permission);

$liens = [
    'Pilotage' => [
        'open' => true,
        'items' => [
            ['/dashboard', 'Tableau de bord', '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>', 'dashboard.view'],
            ['/synthese', 'Récit du stock', '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M8 7h8M8 11h6"/>', 'stock.view'],
            ['/stock', 'Stock', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>', 'stock.view'],
            ['/alerts', 'Alertes', '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>', 'alerts.view'],
            ['/analytics', 'Analytique', '<path d="M3 3v18h18"/><path d="M7 16l4-4 4 4 5-6"/>', 'analytics.view'],
        ],
    ],
    'Opérations' => [
        'open' => true,
        'items' => [
            ['/sales', 'Commandes clients', '<path d="M4 19V5"/><path d="M4 5h16v14H4z"/><path d="M8 12h8"/>', 'sales.view'],
            ['/backorders', 'Reliquats', '<path d="M4 12h16"/><path d="M8 8l-4 4 4 4"/><path d="M16 8l4 4-4 4"/>', 'sales.view'],
            ['/purchases', 'Commandes achats', '<path d="M6 2h12v4H6z"/><path d="M4 6h16v12H4z"/><path d="M12 18v-6"/><path d="M8 12h8"/>', 'purchases.view'],
            ['/purchase-requests', "Demandes d'achat", '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/>', 'purchases.view'],
            ['/deliveries', 'Livraisons', '<path d="M3 7h11v10H3z"/><path d="M14 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>', 'sales.view'],
            ['/movements', 'Mouvements', '<path d="M3 12h18"/><path d="M15 6l6 6-6 6"/><path d="M9 6l-6 6 6 6"/>', 'movements.view'],
            ['/inventories', 'Inventaires', '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>', 'inventory.view'],
            ['/tasks', 'Tâches WMS', '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>', 'wms.view'],
            ['/wms', 'Réappro & cross-docking', '<path d="M21 12a9 9 0 0 0-9-9"/><path d="M3 12a9 9 0 0 0 9 9"/><path d="M3 12h18"/><path d="m8 8-4 4 4 4"/><path d="m16 16 4-4-4-4"/>', 'wms.view'],
            ['/returns', 'Retours clients', '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>', 'returns.view'],
        ],
    ],
    'Catalogue' => [
        'open' => true,
        'items' => [
            ['/products', 'Produits', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>', 'products.view'],
            ['/suppliers', 'Fournisseurs', '<circle cx="12" cy="7" r="4"/><path d="M3 21v-2a7 7 0 0 1 14 0v2"/>', 'suppliers.view'],
            ['/customers', 'Clients', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>', 'customers.view'],
            ['/categories', 'Catégories', '<path d="M3 3h6v6H3zM15 3h6v6h-6zM9 15h6v6H9z"/>', 'categories.view'],
            ['/brands', 'Marques', '<path d="M12 2l3.5 7h7L19 14l3.5 7h-7L12 14l-3.5 7h-7L9 14l-3.5-7h7z"/>', 'brands.view'],
            ['/units', 'Unités', '<rect x="3" y="10" width="18" height="4" rx="1"/><path d="M7 10V6h10v4"/>', 'units.view'],
        ],
    ],
    'Entrepôt & référentiels' => [
        'open' => false,
        'items' => [
            ['/warehouses', 'Entrepôts', '<path d="M3 21h18"/><path d="M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/>', 'warehouses.view'],
            ['/locations', 'Emplacements', '<path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>', 'locations.view'],
            ['/zones', 'Zones', '<circle cx="12" cy="12" r="9"/><path d="m15 9-4 6-2-2 6-4z"/>', 'locations.view'],
            ['/racks', 'Racks', '<path d="M4 4h16v6H4z"/><path d="M4 14h16v6H4z"/><path d="M8 4v6M16 14v6"/>', 'locations.view'],
            ['/sites', 'Sites', '<path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V11h4v10"/>', 'warehouses.view'],
            ['/lots', 'Lots', '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>', 'stock.view'],
            ['/serial-numbers', 'Numéros de série', '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>', 'stock.view'],
            ['/product-variants', 'Variantes', '<circle cx="12" cy="12" r="9"/><circle cx="9" cy="9" r="1"/><circle cx="15" cy="9" r="1"/><circle cx="9" cy="15" r="1"/>', 'products.view'],
            ['/unit-conversions', "Conversions d'unités", '<path d="M7 4v13"/><path d="m3 8 4-4 4 4"/><path d="M17 20V7"/><path d="m13 16 4 4 4-4"/>', 'units.view'],
            ['/contacts', 'Contacts', '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M7 19c1.5-2 9.5-2 11 0"/>', 'customers.view'],
            ['/supplier-contracts', 'Contrats fournisseurs', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h4"/>', 'suppliers.view'],
            ['/suppliers/scorecards', 'Score fournisseurs', '<path d="M12 3v18"/><path d="M5 7h14"/><path d="M5 7l-3 6h6z"/><path d="M19 7l-3 6h6z"/>', 'purchases.view'],
        ],
    ],
    'Intelligence' => [
        'open' => false,
        'items' => [
            ['/ai/recommendations', 'Recommandations IA', '<path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8z"/>', 'ai.recommendation_view'],
            ['/forecasts', 'Prévisions', '<circle cx="12" cy="14" r="7"/><path d="M12 3v4"/><path d="M5.6 5.6l2.1 2.1"/><path d="M18.4 5.6l-2.1 2.1"/>', 'ai.forecast_view'],
            ['/risks', 'Risques de rupture', '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>', 'analytics.view'],
            ['/ai/copilot', 'Copilote IA', '<path d="M21 15a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2z"/><path d="M8 9h8"/><path d="M8 13h5"/>', 'ai.copilot'],
            ['/ai/decisions', 'Décisions IA', '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>', 'ai.decision_view'],
            ['/ai/simulations', 'Simulations', '<path d="M9 3h6"/><path d="M10 3v6l-5 8a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-8V3"/>', 'ai.simulation_run'],
            ['/anomalies', 'Anomalies', '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>', 'ai.anomaly_view'],
            ['/reports/ai', 'Rapport IA', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>', 'analytics.view'],
            ['/calendar', 'Calendrier', '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>', 'events.view'],
            ['/documents', 'Documentation', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>', 'documents.view'],
        ],
    ],
    'Administration' => [
        'open' => false,
        'items' => [
            ['/users', 'Utilisateurs', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>', 'users.view'],
            ['/roles', 'Rôles & Permissions', '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>', 'roles.view'],
            ['/audit', "Journal d'audit", '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>', 'audit.view'],
            ['/security', 'Sécurité', '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>', 'audit.view'],
            ['/health', 'Santé applicative', '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>', 'settings.view'],
            ['/events', 'Événements', '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>', 'events.view'],
            ['/settings', 'Paramètres', '<circle cx="12" cy="12" r="3"/><path d="M12 1v2m0 18v2M4.2 4.2l1.4 1.4m12.8 12.8l1.4 1.4M1 12h2m18 0h2"/>', 'dashboard.view'],
        ],
    ],
    'Pilotage par rôle' => [
        'open' => false,
        'items' => [
            ['/dashboard/stock', 'Pilotage stocks', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>', 'stock.view'],
            ['/dashboard/purchases', 'Pilotage achats', '<path d="M6 2h12v4H6z"/><path d="M4 6h16v12H4z"/><path d="M12 18v-6"/><path d="M8 12h8"/>', 'purchases.view'],
            ['/dashboard/sales', 'Pilotage ventes', '<path d="M4 19V5"/><path d="M4 5h16v14H4z"/><path d="M8 12h8"/>', 'sales.view'],
            ['/dashboard/analytics', 'Pilotage analytique', '<path d="M3 3v18h18"/><path d="M7 16l4-4 4 4 5-6"/>', 'analytics.view'],
        ],
    ],
];

// Utilisateur réel pour la carte de pied de barre latérale.
$sbU = \App\Core\Auth::user() ?? [];
$sbNom = trim((string) ($sbU['first_name'] ?? '') . ' ' . (string) ($sbU['last_name'] ?? ''));
$sbNomAffiche = $sbNom !== '' ? $sbNom : (string) ($sbU['username'] ?? 'Utilisateur');
$sbInitiales = strtoupper(mb_substr((string) ($sbU['first_name'] ?? $sbU['username'] ?? 'U'), 0, 1) . mb_substr((string) ($sbU['last_name'] ?? ''), 0, 1));
if ($sbInitiales === '') { $sbInitiales = 'U'; }
$sbRole = 'Utilisateur';
try {
    $sbRole = (string) (\App\Core\Database::scalar(
        'SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = :uid LIMIT 1',
        [':uid' => (int) ($sbU['id'] ?? 0)]
    ) ?? $sbRole);
} catch (\Throwable $e) {
    // rôles indisponibles : libellé neutre
}
?>
<style>
  .sidebar-status { display: none; }
  .sidebar-telemetry { display: none; }
</style>
<aside class="app-sidebar" id="app-sidebar" aria-label="Navigation principale">
    <a class="app-sidebar__brand" href="/dashboard" aria-label="StockMind AI — Accueil">
        <picture class="brand-logo-full brand-logo-full--clair">
            <source type="image/webp" srcset="/assets/img/brand/logo-horizontal-clair.webp">
            <img src="/assets/img/brand/logo-horizontal-clair.png" alt="" width="1165" height="298" decoding="async">
        </picture>
        <picture class="brand-logo-full brand-logo-full--sombre">
            <source type="image/webp" srcset="/assets/img/brand/logo-horizontal-sombre.webp">
            <img src="/assets/img/brand/logo-horizontal-sombre.png" alt="" width="1200" height="330" decoding="async">
        </picture>
        <img class="brand-logo brand-logo--compact" src="/assets/img/logo.svg" alt="" width="34" height="34">
    </a>
    <nav class="app-sidebar__nav" aria-label="Navigation">
        <?php foreach ($liens as $groupe => $groupeMeta): ?>
            <?php
            $itemsFiltres = [];
            foreach ($groupeMeta['items'] as $item) {
                $perm = $item[3] ?? null;
                if ($perm === null || $can($perm)) {
                    $itemsFiltres[] = $item;
                }
            }
            if ($itemsFiltres === []) {
                continue;
            }
            $groupeActif = false;
            foreach ($itemsFiltres as $item) {
                if ($estActif((string) $item[0])) { $groupeActif = true; break; }
            }
            $groupeOuvert = !empty($groupeMeta['open']) || $groupeActif;
            ?>
            <details class="nav-group"<?php echo $groupeOuvert ? ' open' : ''; ?>>
                <summary class="nav-group__summary">
                    <span><?php echo e($groupe); ?></span>
                    <svg class="nav-group__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                </summary>
                <div class="nav-group__items">
                    <?php foreach ($itemsFiltres as [$href, $label, $icone, $perm]): ?>
                        <?php $actifItem = $estActif((string) $href); ?>
                        <a class="nav-item<?php echo $actifItem ? ' nav-item--active is-active' : ''; ?>"
                           href="<?php echo e($href); ?>"
                           title="<?php echo e($label); ?>"
                           <?php echo $actifItem ? 'aria-current="page"' : ''; ?>>
                            <svg class="nav-item__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $icone; ?></svg>
                            <span class="nav-item__label"><?php echo e($label); ?></span>
                            <?php if ($href === '/alerts' && $badgeAlertes !== null && (int) $badgeAlertes > 0): ?>
                                <span class="nav-item__badge nav-item__badge--alert"><?php echo (int) $badgeAlertes; ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </nav>
    <div class="app-sidebar__footer">
        <div class="sidebar-user">
            <span class="sidebar-user__avatar" aria-hidden="true"><?php echo e($sbInitiales); ?></span>
            <span class="sidebar-user__meta">
                <span class="sidebar-user__name"><?php echo e($sbNomAffiche); ?></span>
                <span class="sidebar-user__role"><?php echo e($sbRole); ?></span>
            </span>
            <button class="sidebar-logout" type="button" data-logout title="Se déconnecter" aria-label="Se déconnecter">
                <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            </button>
        </div>
    </div>
</aside>
<script type="module" src="/assets/js/ui/app.js"></script>
