<?php
/**
 * Scoring fournisseur — fiches de score historisées.
 *
 * Données servies par la route /suppliers/scorecards (GET /api/purchasing/scorecards).
 *   $scorecards  lignes supplier_scorecards + supplier_name, supplier_code
 *   $meta        pagination {page, per_page, total, total_pages}
 */

$scorecards = $scorecards ?? [];
$meta       = $meta ?? [];

// La fiche de score ne stocke pas le niveau de risque : il se déduit du score
// global, avec les mêmes seuils que le moteur de calcul (≥ 85 faible, ≥ 70
// moyen, ≥ 55 élevé, sinon critique).
$severiteScore = static function ($score): string {
    $valeur = (float) $score;
    return $valeur >= 85 ? 'ok' : ($valeur >= 70 ? 'warn' : 'danger');
};

$risqueDe = static function ($score): array {
    $valeur = (float) $score;
    return match (true) {
        $valeur >= 85 => ['ok', 'Faible'],
        $valeur >= 70 => ['warn', 'Moyen'],
        $valeur >= 55 => ['danger', 'Élevé'],
        default       => ['danger', 'Critique'],
    };
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Score fournisseurs — StockMind AI</title>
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
        <?php $scope = 'Score fournisseurs'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Score fournisseurs</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($scorecards)); ?> fiche(s) de score · période glissante 365 jours</span>
                </div>

                <div class="alert alert--neutral" style="margin-bottom: var(--sp-16);">
                    <div class="alert__content">
                        <p class="alert__title">Score global pondéré</p>
                        <p class="alert__text">Ponctualité 40 % · Qualité 25 % · Fiabilité 20 % · Taux de service 15 %. Recalcul depuis la fiche d'un fournisseur.</p>
                    </div>
                </div>

                <?php if (empty($scorecards)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'tableau-de-bord'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune fiche de score. Lancez un premier calcul depuis la fiche d'un fournisseur.</p></div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Fournisseur</th>
                                    <th scope="col">Période</th>
                                    <th scope="col">Commandes</th>
                                    <th scope="col">Score global</th>
                                    <th scope="col">Ponctualité</th>
                                    <th scope="col">Qualité</th>
                                    <th scope="col">Service</th>
                                    <th scope="col">Fiabilité</th>
                                    <th scope="col">Risque</th>
                                    <th scope="col">Calculée le</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scorecards as $sc): ?>
                                    <?php [$sevR, $libR] = $risqueDe($sc['score_global'] ?? 0); ?>
                                    <?php $sevS = $severiteScore($sc['score_global'] ?? 0); ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) ($sc['supplier_name'] ?? '—')); ?><br><span class="page-head__hint"><?php echo htmlspecialchars((string) ($sc['supplier_code'] ?? '')); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($sc['period_start'] ?? '—')); ?> → <?php echo htmlspecialchars((string) ($sc['period_end'] ?? '—')); ?></td>
                                        <td class="num"><?php echo (int) ($sc['orders_total'] ?? 0); ?><?php if ((int) ($sc['orders_late'] ?? 0) > 0): ?> <span class="status-pill status-pill--warn"><span class="dot"></span><?php echo (int) $sc['orders_late']; ?> retard(s)</span><?php endif; ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevS); ?>"><span class="dot"></span><?php echo percent((float) ($sc['score_global'] ?? 0)); ?></span></td>
                                        <td class="num"><?php echo percent((float) ($sc['score_timeliness'] ?? 0)); ?></td>
                                        <td class="num"><?php echo percent((float) ($sc['score_quality'] ?? 0)); ?></td>
                                        <td class="num"><?php echo percent((float) ($sc['fill_rate'] ?? 0)); ?></td>
                                        <td class="num"><?php echo percent((float) ($sc['score_reliability'] ?? 0)); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevR); ?>"><span class="dot"></span><?php echo htmlspecialchars($libR); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($sc['computed_at'] ?? '—')); ?></td>
                                        <td><a class="btn btn--sm btn--ghost" href="/suppliers/<?php echo (int) ($sc['supplier_id'] ?? 0); ?>/score">Fiche</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/suppliers/scorecards?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/suppliers/scorecards?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
    
</script>
</body>
</html>

