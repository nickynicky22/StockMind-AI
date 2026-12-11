<?php
/**
 * Inventaire — vue de consultation et de contrôle des stocks.
 * Style : Deep Midnight Utilitarianism & Telemetry Precision
 *
 * Consomme l'API : GET /api/stock/summary
 *                   GET /api/stock/items
 */

$state = $state ?? 'loading';
$summary = $summary ?? [];
$items = $items ?? [];

// Prépare les données de la carte de répartition des états
$states = ['available' => 0, 'reserved' => 0, 'in_transit' => 0, 'blocked' => 0, 'shortage' => 0];
foreach ($items ?? [] as $item) {
    $available = (float)(($item['qty_on_hand'] ?? 0) - ($item['qty_reserved'] ?? 0) - ($item['qty_blocked'] ?? 0));
    if ($available <= 0) { $states['shortage'] += 1; }
    elseif (($item['qty_reserved'] ?? 0) > 0) { $states['reserved'] += 1; }
    elseif (($item['qty_in_transit'] ?? 0) > 0) { $states['in_transit'] += 1; }
    elseif (($item['qty_blocked'] ?? 0) > 0) { $states['blocked'] += 1; }
    else { $states['available'] += 1; }
}
$totalEtats = array_sum($states);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contrôle des Stocks — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .inv-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: var(--sp-16);
            flex-wrap: wrap;
            margin-bottom: var(--sp-20);
        }
        .inv-header__title {
            font-family: var(--font-headline);
            font-size: var(--fs-24);
            font-weight: var(--fw-bold);
            color: var(--text-1);
            letter-spacing: -0.015em;
        }
        .inv-breakdown {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr));
            gap: var(--sp-12);
            margin-bottom: var(--sp-20);
        }
        .inv-gauge-card {
            display: flex;
            flex-direction: column;
            gap: var(--sp-6);
            padding: var(--sp-12) var(--sp-16);
            border: 1px solid var(--border-1);
            border-radius: var(--r-lg);
            background-color: var(--surface-1);
        }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php
        $scope = 'Contrôle des Stocks';
        include __DIR__ . '/../partials/topbar.php';
        ?>
        <main class="app-content page-enter" id="main">
            <div class="app-content__inner">
                <!-- En-tête de page -->
                <div class="inv-header">
                    <div>
                        <div class="telemetry-pill" style="margin-bottom: var(--sp-6);">
                            <span class="telemetry-pill__dot"></span>
                            <span class="uppercase">Inventaire Permanent & Disponibilité</span>
                        </div>
                        <h1 class="inv-header__title">État Global des Stocks</h1>
                        <p class="text-3 text-13" style="margin: 4px 0 0;">Visualisation temps réel des volumes physiques, réservations et encours de transit.</p>
                    </div>
                    <div class="cluster">
                        <a class="btn btn--secondary" href="/inventories">
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3h7v7H3z"/><path d="M14 3h7v7h-7z"/><path d="M3 14h7v7H3z"/><path d="M14 14h7v7h-7z"/></svg>
                            <span>Sessions d'inventaire</span>
                        </a>
                        <a class="btn btn--secondary" href="/api/export/stock?format=csv" download>
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <span>Export CSV</span>
                        </a>
                        <a class="btn btn--primary" href="/items/add">
                            <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            <span>Saisir un mouvement</span>
                        </a>
                    </div>
                </div>

                <?php if ($state === 'loading'): ?>
                    <div class="loading-block">
                        <span class="spinner spinner--lg"></span>
                        <span>Synchronisation des états de stock…</span>
                    </div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="toast toast--danger" style="margin-bottom: var(--sp-16);">
                        <div class="toast__content">Session expirée — veuillez vous reconnecter.</div>
                    </div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="toast toast--danger" style="margin-bottom: var(--sp-16);">
                        <div class="toast__content">Permission requise : stock.view.</div>
                    </div>
                <?php else: ?>
                    <?php if (!empty($summary)): ?>
                        <!-- Indicateurs clés -->
                        <div class="grid grid--kpi" style="margin-bottom: var(--sp-20);">
                            <div class="kpi-card">
                                <div class="kpi-card__header">
                                    <div>
                                        <span class="kpi-card__label">Produits Actifs</span>
                                        <div class="kpi-card__value">
                                            <b><?php echo (int)($summary['nb_produits'] ?? 0); ?></b>
                                        </div>
                                    </div>
                                    <div class="kpi-card__icon" style="color: var(--accent-electric);">
                                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/></svg>
                                    </div>
                                </div>
                                <div class="kpi-card__footer">
                                    <span class="text-11 text-3">Catalogue actif</span>
                                </div>
                            </div>

                            <div class="kpi-card">
                                <div class="kpi-card__header">
                                    <div>
                                        <span class="kpi-card__label">Valeur Financière</span>
                                        <div class="kpi-card__value">
                                            <b><?php echo number_format($summary['stock_value'] ?? 0, 0, ',', ' '); ?></b>
                                            <span><?php echo htmlspecialchars($summary['devise'] ?? 'EUR'); ?></span>
                                        </div>
                                    </div>
                                    <div class="kpi-card__icon" style="color: var(--signal-cyan);">
                                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                                    </div>
                                </div>
                                <div class="kpi-card__footer">
                                    <span class="text-11 text-success">Valorisation nette</span>
                                </div>
                            </div>

                            <div class="kpi-card">
                                <div class="kpi-card__header">
                                    <div>
                                        <span class="kpi-card__label" style="color: var(--alert-coral);">Ruptures Immédiates</span>
                                        <div class="kpi-card__value">
                                            <b style="color: var(--alert-coral);"><?php echo (int)($summary['en_rupture'] ?? 0); ?></b>
                                            <span>réfs</span>
                                        </div>
                                    </div>
                                    <div class="kpi-card__icon" style="color: var(--alert-coral); border-color: rgba(255,133,94,0.3); box-shadow: var(--glow-coral);">
                                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    </div>
                                </div>
                                <div class="kpi-card__footer">
                                    <span class="badge badge--coral badge--sm">Priorité haute</span>
                                </div>
                            </div>

                            <div class="kpi-card">
                                <div class="kpi-card__header">
                                    <div>
                                        <span class="kpi-card__label" style="color: var(--state-warning);">Sous Seuil Minimum</span>
                                        <div class="kpi-card__value">
                                            <b style="color: var(--state-warning);"><?php echo (int)($summary['sous_seuil'] ?? 0); ?></b>
                                            <span>réfs</span>
                                        </div>
                                    </div>
                                    <div class="kpi-card__icon" style="color: var(--state-warning);">
                                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                    </div>
                                </div>
                                <div class="kpi-card__footer">
                                    <span class="badge badge--warning badge--sm">À réapprovisionner</span>
                                </div>
                            </div>
                        </div>

                        <!-- Répartition des états de volume avec jauges linéaires -->
                        <div class="inv-breakdown">
                            <div class="inv-gauge-card">
                                <div class="flex-between">
                                    <span class="text-11 uppercase text-3">Disponible</span>
                                    <span class="tnum font-semibold text-success"><?php echo (int)($states['available'] ?? 0); ?></span>
                                </div>
                                <div class="capacity-gauge">
                                    <div class="capacity-gauge__fill capacity-gauge__fill--success" style="width: <?php echo $totalEtats > 0 ? round(100 / $totalEtats * $states['available']) : 0; ?>%;"></div>
                                </div>
                            </div>
                            <div class="inv-gauge-card">
                                <div class="flex-between">
                                    <span class="text-11 uppercase text-3">Réservé</span>
                                    <span class="tnum font-semibold text-electric"><?php echo (int)($states['reserved'] ?? 0); ?></span>
                                </div>
                                <div class="capacity-gauge">
                                    <div class="capacity-gauge__fill capacity-gauge__fill--electric" style="width: <?php echo $totalEtats > 0 ? round(100 / $totalEtats * $states['reserved']) : 0; ?>%;"></div>
                                </div>
                            </div>
                            <div class="inv-gauge-card">
                                <div class="flex-between">
                                    <span class="text-11 uppercase text-3">En Transit</span>
                                    <span class="tnum font-semibold text-cyan"><?php echo (int)($states['in_transit'] ?? 0); ?></span>
                                </div>
                                <div class="capacity-gauge">
                                    <div class="capacity-gauge__fill capacity-gauge__fill--cyan" style="width: <?php echo $totalEtats > 0 ? round(100 / $totalEtats * $states['in_transit']) : 0; ?>%;"></div>
                                </div>
                            </div>
                            <div class="inv-gauge-card">
                                <div class="flex-between">
                                    <span class="text-11 uppercase text-3">Rupture / Alerte</span>
                                    <span class="tnum font-semibold text-coral"><?php echo (int)($states['shortage'] ?? 0); ?></span>
                                </div>
                                <div class="capacity-gauge">
                                    <div class="capacity-gauge__fill capacity-gauge__fill--danger" style="width: <?php echo $totalEtats > 0 ? round(100 / $totalEtats * $states['shortage']) : 0; ?>%;"></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Tableau haute densité -->
                    <div class="panel">
                        <div class="panel__header">
                            <h2 class="panel__title">
                                <svg class="icon icon--muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3h18v18H3z"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                                <span>Inventaire détaillé par référence</span>
                            </h2>
                            <span class="badge badge--neutral badge--sm"><?php echo (int)($items ? count($items) : 0); ?> références</span>
                        </div>
                        <div class="table-wrap">
                            <table class="table data-table">
                                <thead>
                                    <tr>
                                        <th>Produit</th>
                                        <th>Catégorie</th>
                                        <th>Emplacement</th>
                                        <th style="text-align: right;">Disponible (u)</th>
                                        <th style="text-align: right;">Réservé (u)</th>
                                        <th style="text-align: right;">Transit (u)</th>
                                        <th style="text-align: right;">Valeur (€)</th>
                                        <th>Dernier mouvement</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($items)): ?>
                                        <tr>
                                            <td colspan="8" style="text-align: center; padding: var(--sp-24); color: var(--text-3);">
                                                Aucun article répertorié.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($items as $item): ?>
                                            <tr>
                                                <td><span class="font-semibold text-1"><?php echo htmlspecialchars($item['product_name'] ?? '—'); ?></span></td>
                                                <td><span class="badge badge--neutral badge--sm"><?php echo htmlspecialchars($item['category'] ?? 'Général'); ?></span></td>
                                                <td><span class="mono text-2"><?php echo htmlspecialchars($item['location_code'] ?? '—'); ?></span></td>
                                                <td class="num font-semibold text-1"><?php echo htmlspecialchars(qty($item['qty_available'] ?? 0)); ?></td>
                                                <td class="num text-3"><?php echo qty($item['qty_reserved'] ?? 0); ?></td>
                                                <td class="num text-3"><?php echo qty($item['qty_in_transit'] ?? 0); ?></td>
                                                <td class="num text-1"><?php echo htmlspecialchars(money($item['stock_value'] ?? 0)); ?></td>
                                                <td class="text-3 text-12"><?php echo htmlspecialchars(dt($item['last_movement_at'] ?? null, false)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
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
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
</script>
</body>
</html>

