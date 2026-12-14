<?php
/**
 * Navigation latérale partagée par les pages métier.
 *
 * Variables attendues (optionnelles) :
 *   $actif         chemin de la page courant (ex. '/stock') pour aria-current
 *   $badgeAlertes  nombre d'alertes ouvertes affiché dans le badge (optionnel)
 */

$badgeAlertes  = $badgeAlertes ?? null;

// Page courante : si la vue ne l'indique pas, on la déduit de l'URL afin que
// l'élément actif (aria-current) soit correct sur tous les écrans.
$chemin = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
$actif  = ($actif ?? '') !== '' ? (string) $actif : $chemin;

$estActif = static function (string $href) use ($actif): bool {
    // « /dashboard » est le préfixe des tableaux de bord par rôle : sans cette
    // exception, l'entrée principale resterait active sur /dashboard/stock.
    if ($href === '/dashboard') {
        return $actif === '/dashboard';
    }

    return $actif === $href || str_starts_with($actif, $href . '/');
};

$can = static fn (string $permission): bool => \App\Core\Rbac::can($permission);

$liens = [
    'Vue générale' => [
        ['/dashboard', 'Tableau de bord', '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>', 'dashboard.view'],
        ['/dashboard/stock', 'Pilotage stocks', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>', 'stock.view'],
        ['/dashboard/purchases', 'Pilotage achats', '<path d="M6 2h12v4H6z"/><path d="M4 6h16v12H4z"/><path d="M12 18v-6"/><path d="M8 12h8"/>', 'purchases.view'],
        ['/dashboard/sales', 'Pilotage ventes', '<path d="M4 19V5"/><path d="M4 5h16v14H4z"/><path d="M8 12h8"/>', 'sales.view'],
        ['/dashboard/analytics', 'Pilotage analytique', '<path d="M3 3v18h18"/><path d="M7 16l4-4 4 4 5-6"/>', 'analytics.view'],
    ],
    'Opérations' => [
        ['/stock', 'Stock', '<path d="M21 12a8 8 0 1 0-12.4 4.8"/><path d="M21 3v5h-5"/><path d="M21 12a8 8 0 1 0-6 6.4"/>', 'stock.view'],
        ['/movements', 'Mouvements', '<path d="M3 3h18v18H3z"/><path d="M3 9h18"/><path d="M9 21V9"/>', 'movements.view'],
        ['/warehouses', 'Entrepôts', '<path d="M3 21h18"/><path d="M5 21V10"/><path d="M19 21V7"/><path d="M1 14h4"/><path d="M19 14h4"/>', 'warehouses.view'],
        ['/calendar', 'Calendrier', '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>', 'events.view'],
        ['/inventories', 'Inventaires', '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>', 'inventory.view'],
        ['/tasks', 'Tâches WMS', '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>', 'wms.view'],
    ],
    'Approvisionnement' => [
        ['/purchases', 'Achat', '<path d="M6 2h12v4H6z"/><path d="M4 6h16v12H4z"/><path d="M12 18v-6"/><path d="M8 12h8"/>', 'purchases.view'],
        ['/suppliers/scorecards', 'Score fournisseurs', '<path d="M12 3v18"/><path d="M5 7h14"/><path d="M5 7l-3 6h6z"/><path d="M19 7l-3 6h6z"/>', 'purchases.view'],
    ],
    'Ventes' => [
        ['/sales', 'Commandes', '<path d="M4 19V5"/><path d="M4 5h16v14H4z"/><path d="M8 12h8"/>', 'sales.view'],
        ['/deliveries', 'Livraisons', '<path d="M5 12h14"/><path d="M9 12v4l3-3"/><circle cx="12" cy="12" r="10"/>', 'sales.view'],
        ['/returns', 'Retours clients', '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>', 'returns.view'],
    ],
    'Catalogue' => [
        ['/products', 'Produits', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>', 'products.view'],
        ['/suppliers', 'Fournisseurs', '<circle cx="12" cy="7" r="4"/><path d="M3 21v-2a7 7 0 0114 0v2"/>', 'suppliers.view'],
        ['/customers', 'Clients', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>', 'customers.view'],
        ['/categories', 'Catégories', '<path d="M3 3h6v6H3zM15 3h6v6h-6zM9 15h6v6H9z"/>', 'categories.view'],
        ['/brands', 'Marques', '<path d="M12 2l3.5 7h7L19 14l3.5 7h-7L12 14l-3.5 7h-7L9 14l-3.5-7h7z"/>', 'brands.view'],
        ['/units', 'Unités', '<rect x="3" y="10" width="18" height="4" rx="1"/><path d="M7 10V6h10v4"/>', 'units.view'],
    ],
    'Référentiels' => [
        ['/product-variants', 'Variantes', '<circle cx="12" cy="12" r="9"/><circle cx="9" cy="9" r="1"/><circle cx="15" cy="9" r="1"/><circle cx="9" cy="15" r="1"/>', 'products.view'],
        ['/unit-conversions', 'Conversions d\'unités', '<path d="M7 4v13"/><path d="m3 8 4-4 4 4"/><path d="M17 20V7"/><path d="m13 16 4 4 4-4"/>', 'units.view'],
        ['/lots', 'Lots', '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>', 'stock.view'],
        ['/serial-numbers', 'Numéros de série', '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>', 'stock.view'],
        ['/contacts', 'Contacts', '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M7 19c1.5-2 9.5-2 11 0"/>', 'customers.view'],
        ['/supplier-contracts', 'Contrats fournisseurs', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h4"/>', 'suppliers.view'],
        ['/sites', 'Sites', '<path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V11h4v10"/>', 'warehouses.view'],
        ['/zones', 'Zones', '<circle cx="12" cy="12" r="9"/><path d="m15 9-4 6-2-2 6-4z"/>', 'locations.view'],
        ['/racks', 'Racks', '<path d="M4 4h16v6H4z"/><path d="M4 14h16v6H4z"/><path d="M8 4v6M16 14v6"/>', 'locations.view'],
        ['/locations', 'Emplacements', '<path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>', 'locations.view'],
    ],
    'Analyse et intelligence' => [
        ['/analytics', 'Analytique', '<path d="M3 3v18h18"/><path d="M7 16l4-4 4 4 5-6"/>', 'analytics.view'],
        ['/risks', 'Risques de rupture', '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>', 'analytics.view'],
        ['/forecasts', 'Prévisions', '<circle cx="12" cy="14" r="7"/><path d="M12 3v4"/><path d="M5.6 5.6l2.1 2.1"/><path d="M18.4 5.6l-2.1 2.1"/>', 'ai.forecast_view'],
        ['/alerts', 'Alertes', '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h12s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>', 'alerts.view'],
        ['/ai/copilot', 'Copilote IA', '<path d="M21 15a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2z"/><path d="M8 9h8"/><path d="M8 13h5"/>', 'ai.copilot'],
        ['/ai/recommendations', 'Recommandations IA', '<path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8z"/>', 'ai.recommendation_view'],
        ['/ai/decisions', 'Décisions IA', '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>', 'ai.decision_view'],
        ['/ai/simulations', 'Simulations', '<path d="M9 3h6"/><path d="M10 3v6l-5 8a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-8V3"/>', 'ai.simulation_run'],
        ['/anomalies', 'Anomalies', '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>', 'ai.anomaly_view'],
        ['/reports/ai', 'Rapport IA', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>', 'analytics.view'],
        ['/documents', 'Documentation', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>', 'documents.view'],
    ],
    'Administration' => [
        ['/users', 'Utilisateurs', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>', 'users.view'],
        ['/roles', 'Rôles & Permissions', '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>', 'roles.view'],
        ['/audit', 'Journal d\'audit', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>', 'audit.view'],
        ['/security', 'Sécurité', '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>', 'audit.view'],
        ['/health', 'Santé applicative', '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>', 'settings.view'],
        ['/events', 'Événements', '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>', 'events.view'],
        ['/settings', 'Paramètres', '<circle cx="12" cy="12" r="3"/><path d="M12 1v2m0 18v2M4.2 4.2l1.4 1.4m12.8 12.8l1.4 1.4M1 12h2m18 0h2"/>', 'dashboard.view'],
    ],
];
?>
<style>
  .sidebar-status { display: flex; align-items: center; margin-left: auto; flex: none; }
  .sidebar-status__dot { width: 7px; height: 7px; border-radius: 50%; background-color: #10B981; box-shadow: 0 0 6px rgba(16,185,129,0.6); }
  .sidebar-telemetry { display: flex; align-items: center; gap: 6px; padding: 6px 8px; border-radius: 6px; background: #0B1730; border: 1px solid #1E293B; font-size: 11px; }
  .sidebar-telemetry__dot { width: 6px; height: 6px; border-radius: 50%; background-color: #48E0E8; box-shadow: 0 0 6px rgba(72,224,232,0.5); flex: none; }
  .sidebar-telemetry__label { color: #94A3B8; flex: 1; }
  .sidebar-telemetry__value { color: #10B981; background-color: #0B1730; font-weight: 600; font-variant-numeric: tabular-nums; }
</style>
    <aside class="app-sidebar" id="app-sidebar">
        <div class="app-sidebar__brand">
            <div class="brand-mark" aria-hidden="true">
  <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
    <path d="M12 3L3 7.5v9L12 21l9-4.5v-9z"/>
    <path d="M12 3v18M3 7.5l9 4.5 9-4.5"/>
  </svg>
</div>
            <div class="brand-text">
                <span class="brand-text__name">StockMind AI</span>
                <span class="brand-text__org"><?php echo htmlspecialchars(\App\Core\Config::string('APP_COMPANY', 'NovaDistrib Industrie')); ?></span>
            </div>
            <span class="sidebar-status" title="Système opérationnel">
  <span class="sidebar-status__dot telemetry-ping"></span>
</span>
        </div>
        <nav class="app-sidebar__nav">
            <?php foreach ($liens as $groupe => $items): ?>
                <?php
                $itemsFiltres = [];
                foreach ($items as $item) {
                    $perm = $item[3] ?? null;
                    if ($perm === null || $can($perm)) {
                        $itemsFiltres[] = $item;
                    }
                }
                if ($itemsFiltres === []) {
                    continue;
                }
                ?>
                <div class="nav-group">
                    <p class="nav-group__label"><?php echo htmlspecialchars($groupe); ?></p>
                    <?php foreach ($itemsFiltres as [$href, $label, $icone, $perm]): ?>
                        <a class="nav-item<?php echo $estActif($href) ? ' nav-item--active is-active' : ''; ?>"
                           href="<?php echo htmlspecialchars($href); ?>"
                           aria-label="<?php echo htmlspecialchars($label); ?>"
                           <?php echo $estActif($href) ? 'aria-current="page"' : ''; ?>>
                            <svg class="nav-item__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><?php echo $icone; ?></svg>
                            <span class="nav-item__label"><?php echo htmlspecialchars($label); ?></span>
                            <?php if ($href === '/alerts' && $badgeAlertes !== null): ?>
                                <span class="nav-item__badge nav-item__badge--alert"><?php echo (int) $badgeAlertes; ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="app-sidebar__footer">
  <div class="sidebar-telemetry">
    <span class="sidebar-telemetry__dot telemetry-ping"></span>
    <span class="sidebar-telemetry__label">Télémétrie L2</span>
    <span class="sidebar-telemetry__value">12ms</span>
  </div>
</div>
    </aside>
    <script type="module" src="/assets/js/ui/app.js"></script>

