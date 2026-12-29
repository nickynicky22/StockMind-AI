<?php
/**
 * Anomalies — liste filtrable des détections.
 *
 * Données servies par la route /anomalies (IntelligenceController::anomalies).
 *   $anomalies  lignes a.* + sku / product_name / warehouse_name / supplier_name
 *   $meta       pagination
 *   $filtres    filtres actifs (status, severity, anomaly_type)
 *
 * Chaque ligne mène à /anomalies/{id}, seule page où le statut peut évoluer :
 * la liste ne propose pas d'action directe, afin qu'aucune décision
 * d'investigation ne soit prise sans motif ni contexte produit.
 */

$anomalies = $anomalies ?? [];
$meta      = $meta ?? [];
$filtres   = $filtres ?? [];

$statuts = [
    'NEW'            => ['info', 'Nouvelle'],
    'CONFIRMED'      => ['warn', 'Analysée'],
    'INVESTIGATING'  => ['warn', 'En investigation'],
    'RESOLVED'       => ['ok', 'Résolue'],
    'FALSE_POSITIVE' => ['neutral', 'Rejetée'],
    'IGNORED'        => ['neutral', 'Ignorée'],
];

$severites = [
    'CRITICAL' => ['danger', 'Critique'],
    'HIGH'     => ['danger', 'Haute'],
    'MEDIUM'   => ['warn', 'Moyenne'],
    'LOW'      => ['info', 'Basse'],
    'INFO'     => ['neutral', 'Info'],
];

$types = [
    'SALES_SPIKE' => 'Pic de ventes', 'SALES_DROP' => 'Chute de ventes',
    'MOVEMENT_SPIKE' => 'Pic de mouvements', 'UNUSUAL_CONSUMPTION' => 'Consommation inhabituelle',
    'INVENTORY_VARIANCE' => "Écart d'inventaire", 'SUPPLIER_DELAY_PATTERN' => 'Retards fournisseur',
    'COST_DEVIATION' => 'Écart de coût', 'NEGATIVE_STOCK' => 'Stock négatif',
    'EXCESS_ADJUSTMENTS' => 'Ajustements excessifs', 'RETURN_SPIKE' => 'Pic de retours',
    'UNUSUAL_RESERVATION' => 'Réservation inhabituelle', 'DEAD_STOCK' => 'Stock dormant',
    'PRICE_ANOMALY' => 'Anomalie de prix', 'LEAD_TIME_DRIFT' => 'Dérive des délais',
];

/** Lien de pagination conservant les filtres actifs. */
$lienPage = static function (int $page) use ($filtres): string {
    return '/anomalies?' . http_build_query(array_filter(
        array_merge($filtres, ['page' => $page]),
        static fn ($v): bool => $v !== null && $v !== ''
    ));
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anomalies — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <style>
        .anomaly-toolbar { display: flex; flex-wrap: wrap; gap: var(--sp-8); align-items: end; margin-bottom: var(--sp-16); }
        .anomaly-toolbar .field { min-width: 180px; }
        .anomaly-title { font-weight: var(--fw-semibold); color: var(--text-1); }
        .anomaly-desc { color: var(--text-3); font-size: var(--fs-12); margin-top: var(--sp-2); max-width: 46ch; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Anomalies'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Anomalies détectées</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($anomalies)); ?> anomalie(s) — ouvrez une fiche pour l'investiguer</span>
                </div>

                <form class="anomaly-toolbar" method="get" action="/anomalies">
                    <div class="field">
                        <label class="field__label" for="f-status">Statut</label>
                        <select class="input" id="f-status" name="status">
                            <option value="">Tous les statuts</option>
                            <?php foreach ($statuts as $code => [$variante, $libelle]): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo ($filtres['status'] ?? '') === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="f-severity">Sévérité</label>
                        <select class="input" id="f-severity" name="severity">
                            <option value="">Toutes les sévérités</option>
                            <?php foreach ($severites as $code => [$variante, $libelle]): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo ($filtres['severity'] ?? '') === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="f-type">Type</label>
                        <select class="input" id="f-type" name="anomaly_type">
                            <option value="">Tous les types</option>
                            <?php foreach ($types as $code => $libelle): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo ($filtres['anomaly_type'] ?? '') === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="align-self: end;">
                        <button class="btn btn--sm btn--primary" type="submit">Filtrer</button>
                    </div>
                    <?php if ($filtres !== []): ?>
                        <a class="btn btn--sm btn--ghost" href="/anomalies">Réinitialiser</a>
                    <?php endif; ?>
                </form>

                <?php if (empty($anomalies)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune anomalie ne correspond à ces filtres.</p></div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Anomalie</th>
                                    <th scope="col">Produit</th>
                                    <th scope="col">Sévérité</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Détectée le</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($anomalies as $a): ?>
                                    <?php [$sevS, $libS] = $statuts[$a['status'] ?? ''] ?? ['neutral', (string) ($a['status'] ?? '—')]; ?>
                                    <?php [$sevR, $libR] = $severites[$a['severity'] ?? ''] ?? ['neutral', (string) ($a['severity'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($a['reference'] ?? '—')); ?></td>
                                        <td>
                                            <div class="anomaly-title"><?php echo htmlspecialchars((string) ($a['title'] ?? '—')); ?></div>
                                            <div class="anomaly-desc"><?php echo htmlspecialchars(mb_substr((string) ($a['description'] ?? ''), 0, 120)); ?></div>
                                        </td>
                                        <td>
                                            <?php if (!empty($a['sku'])): ?>
                                                <?php echo htmlspecialchars((string) $a['sku']); ?><br>
                                                <span class="text-3" style="font-size: var(--fs-12);"><?php echo htmlspecialchars((string) ($a['product_name'] ?? '')); ?></span>
                                            <?php else: ?>
                                                <span class="text-3">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevR); ?>"><span class="dot"></span><?php echo htmlspecialchars($libR); ?></span></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevS); ?>"><span class="dot"></span><?php echo htmlspecialchars($libS); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($a['detected_at'] ?? '—')); ?></td>
                                        <td><a class="btn btn--sm btn--secondary" href="/anomalies/<?php echo (int) $a['id']; ?>">Consulter</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <?php if ((int) ($meta['page'] ?? 1) > 1): ?>
                                    <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lienPage((int) $meta['page'] - 1)); ?>">Précédent</a>
                                <?php endif; ?>
                                <?php if ((int) ($meta['page'] ?? 1) < (int) $meta['total_pages']): ?>
                                    <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lienPage((int) $meta['page'] + 1)); ?>">Suivant</a>
                                <?php endif; ?>
                            </div>
                        </div>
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

