<?php
/**
 * Prédiction de rupture et de surstock.
 *
 * Données servies par la route /risks.
 *   $state ?? 'data' | 'error'
 *   $error ?? ['message' => ...]
 *   $rupture     liste stockoutRisk
 *   $surstock    liste overstockRisk
 *   $entrepots   liste entrepôts
 *   $categories  liste catégories
 *   $filtres ?? ['warehouse_id' => ?, 'category_id' => ?]
 */

$state      = $state ?? 'error';
$error      = $error ?? ['message' => 'Aucune donnée disponible.'];
$rupture    = $rupture ?? [];
$surstock   = $surstock ?? [];
$entrepots  = $entrepots ?? [];
$categories = $categories ?? [];
$filtres    = $filtres ?? ['warehouse_id' => null, 'category_id' => null];

$niveauClass = static function (string $niveau): string {
    return match ($niveau) {
        'RUPTURE_PROBABLE' => 'sev--CRITICAL',
        'ELEVE'            => 'sev--HIGH',
        'MOYEN'            => 'sev--MEDIUM',
        'FAIBLE'           => 'sev--LOW',
        default            => 'sev--INFO',
    };
};

$niveauLabel = static function (string $niveau): string {
    return match ($niveau) {
        'RUPTURE_PROBABLE' => 'Rupture probable',
        'ELEVE'            => 'Élevé',
        'MOYEN'            => 'Moyen',
        'FAIBLE'           => 'Faible',
        'CRITIQUE'         => 'Critique',
        default            => $niveau,
    };
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prédiction de rupture et de surstock — StockMind AI</title>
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
        .sev { display: inline-flex; align-items: center; gap: var(--sp-4); padding: 0 var(--sp-8); border-radius: var(--r-full); font-size: var(--fs-11); font-weight: var(--fw-semibold); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .sev--CRITICAL { background-color: var(--state-danger-bg); color: var(--state-danger); }
        .sev--HIGH { background-color: var(--state-warning-bg); color: var(--state-warning); }
        .sev--MEDIUM { background-color: var(--state-info-bg, var(--surface-3)); color: var(--text-2); }
        .sev--LOW { background-color: var(--surface-3); color: var(--text-3); }
        .sev--INFO { background-color: var(--surface-3); color: var(--text-3); }
        .filters { display: flex; flex-wrap: wrap; gap: var(--sp-10); align-items: flex-end; margin-bottom: var(--sp-16); }
        .filters__group { display: flex; flex-direction: column; gap: var(--sp-6); }
        .filters__label { font-size: var(--fs-12); color: var(--text-2); }
        .table td { vertical-align: top; }
        .cell-muted { color: var(--text-3); font-size: var(--fs-12); }
        .cell-message { color: var(--text-2); line-height: var(--lh-snug); margin-top: var(--sp-4); font-size: var(--fs-12); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Prédiction de rupture et de surstock</h1>
                    <span class="page-head__hint">Niveaux, facteurs explicatifs et filtres par entrepôt et catégorie</span>
                </div>

                <?php if ($state !== 'data'): ?>
                    <div class="banner-warning"><?php echo htmlspecialchars((string) ($error['message'] ?? 'Erreur de chargement.')); ?></div>
                <?php else: ?>
                    <section class="section" aria-label="Filtres">
                        <div class="section__header"><h2 class="section__title">Filtres</h2></div>
                        <form class="filters" method="get">
                            <div class="filters__group">
                                <label class="filters__label" for="warehouse_id">Entrepôt</label>
                                <select id="warehouse_id" name="warehouse_id" class="input">
                                    <option value="">Tous</option>
                                    <?php foreach ($entrepots as $e): ?>
                                        <option value="<?php echo (int) $e['id']; ?>" <?php echo ($filtres['warehouse_id'] == $e['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) ($e['name'] ?? $e['code'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filters__group">
                                <label class="filters__label" for="category_id">Catégorie</label>
                                <select id="category_id" name="category_id" class="input">
                                    <option value="">Toutes</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?php echo (int) $c['id']; ?>" <?php echo ($filtres['category_id'] == $c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $c['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filters__group">
                                <button class="btn btn--primary" type="submit">Appliquer</button>
                                <a class="btn btn--ghost" href="/risks">Réinitialiser</a>
                            </div>
                        </form>
                    </section>

                    <section class="section" aria-label="Risque de rupture">
                        <div class="section__header">
                            <h2 class="section__title">Risque de rupture</h2>
                            <span class="section__hint"><?php echo count($rupture); ?> produit(s)</span>
                        </div>
                        <?php if (empty($rupture)): ?>
                            <div class="empty-state"><?php $illu = 'alerte-stock'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun risque de rupture identifié avec ces filtres.</p></div>
                        <?php else: ?>
                            <div class="table-wrap">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Produit</th>
                                            <th scope="col">Niveau</th>
                                            <th scope="col">Probabilité</th>
                                            <th scope="col">Stock disponible</th>
                                            <th scope="col">Couverture (j)</th>
                                            <th scope="col">Délai (j)</th>
                                            <th scope="col">Stock projeté</th>
                                            <th scope="col">Qte recommandée</th>
                                            <th scope="col">Justification</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rupture as $r): ?>
                                            <tr>
                                                <td>
                                                    <div><?php echo htmlspecialchars((string) ($r['sku'] ?? '')); ?> — <?php echo htmlspecialchars((string) ($r['name'] ?? '')); ?></div>
                                                    <div class="cell-muted">ABC/XYZ: <?php echo htmlspecialchars((string) ($r['abc_class'] ?? '')); ?><?php echo htmlspecialchars((string) ($r['xyz_class'] ?? '')); ?></div>
                                                </td>
                                                <td><span class="sev <?php echo $niveauClass((string) ($r['niveau_risque'] ?? 'FAIBLE')); ?>"><?php echo $niveauLabel((string) ($r['niveau_risque'] ?? 'FAIBLE')); ?></span></td>
                                                <td class="num"><?php echo number_format((float) ($r['probabilite'] ?? 0), 1, ',', ' '); ?> %</td>
                                                <td class="num"><?php echo number_format((float) ($r['stock_disponible'] ?? 0), 0, ',', ' '); ?></td>
                                                <td class="num"><?php echo number_format((float) ($r['couverture_jours'] ?? 0), 1, ',', ' '); ?></td>
                                                <td class="num"><?php echo (int) ($r['delai_fournisseur'] ?? 0); ?></td>
                                                <td class="num"><?php echo number_format((float) ($r['stock_projete'] ?? 0), 0, ',', ' '); ?></td>
                                                <td class="num"><?php echo (int) ($r['quantite_recommandee'] ?? 0); ?></td>
                                                <td><div class="cell-message"><?php echo htmlspecialchars((string) ($r['justification'] ?? '')); ?></div></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="section" aria-label="Risque de surstock">
                        <div class="section__header">
                            <h2 class="section__title">Risque de surstock</h2>
                            <span class="section__hint"><?php echo count($surstock); ?> produit(s)</span>
                        </div>
                        <?php if (empty($surstock)): ?>
                            <div class="empty-state"><?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun risque de surstock identifié avec ces filtres.</p></div>
                        <?php else: ?>
                            <div class="table-wrap">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Produit</th>
                                            <th scope="col">Niveau</th>
                                            <th scope="col">Stock disponible</th>
                                            <th scope="col">Stock max</th>
                                            <th scope="col">Excédent</th>
                                            <th scope="col">Couverture (j)</th>
                                            <th scope="col">Valeur immobilisée</th>
                                            <th scope="col">Dernier mouvement</th>
                                            <th scope="col">Justification</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($surstock as $s): ?>
                                            <tr>
                                                <td>
                                                    <div><?php echo htmlspecialchars((string) ($s['sku'] ?? '')); ?> — <?php echo htmlspecialchars((string) ($s['name'] ?? '')); ?></div>
                                                    <div class="cell-muted">ABC/XYZ: <?php echo htmlspecialchars((string) ($s['abc_class'] ?? '')); ?><?php echo htmlspecialchars((string) ($s['xyz_class'] ?? '')); ?></div>
                                                </td>
                                                <td><span class="sev <?php echo $niveauClass((string) ($s['niveau_risque'] ?? 'FAIBLE')); ?>"><?php echo $niveauLabel((string) ($s['niveau_risque'] ?? 'FAIBLE')); ?></span></td>
                                                <td class="num"><?php echo number_format((float) ($s['qty_disponible'] ?? 0), 0, ',', ' '); ?></td>
                                                <td class="num"><?php echo number_format((float) ($s['stock_max'] ?? 0), 0, ',', ' '); ?></td>
                                                <td class="num"><?php echo number_format((float) ($s['excedent'] ?? 0), 0, ',', ' '); ?></td>
                                                <td class="num"><?php echo number_format((float) ($s['couverture_jours'] ?? 0), 1, ',', ' '); ?></td>
                                                <td class="num"><?php echo money((float) ($s['valeur_immobilisee'] ?? 0)); ?></td>
                                                <td class="cell-muted"><?php echo htmlspecialchars((string) ($s['dernier_mouvement'] ?? '—')); ?></td>
                                                <td><div class="cell-message"><?php echo htmlspecialchars((string) ($s['justification'] ?? '')); ?></div></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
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

