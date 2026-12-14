<?php
/**
 * Recommandations IA — propositions générées par le moteur.
 *
 * Données servies par la route /ai/recommendations.
 *   $recommandations  lignes r.* + sku, product_name, supplier_name
 *   $meta             pagination
 */

$recommandations = $recommandations ?? [];
$meta            = $meta ?? [];

$statuts = ['NEW' => ['info', 'Nouvelle'], 'PENDING' => ['warn', 'En attente'], 'ACCEPTED' => ['ok', 'Acceptée'], 'REJECTED' => ['danger', 'Rejetée'], 'EXECUTED' => ['ok', 'Exécutée'], 'EXPIRED' => ['info', 'Expirée']];
$impacts = ['HIGH' => ['danger', 'Élevé'], 'MEDIUM' => ['warn', 'Moyen'], 'LOW' => ['info', 'Faible']];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recommandations IA — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>✨</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Recommandations IA</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($recommandations)); ?> recommandation(s)</span>
                </div>

                <?php if (empty($recommandations)): ?>
                    <div class="table-wrap"><p class="empty-state">Aucune recommandation. Générez-en via l'API : POST /api/ai/recommendations/generate.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Type</th>
                                    <th scope="col">Titre</th>
                                    <th scope="col">Produit</th>
                                    <th scope="col">Impact</th>
                                    <th scope="col">Valeur estimée</th>
                                    <th scope="col">Confiance</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Créée le</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recommandations as $r): ?>
                                    <?php [$sevI, $libI] = $impacts[$r['impact_level'] ?? ''] ?? ['info', (string) ($r['impact_level'] ?? '—')]; ?>
                                    <?php [$sevS, $libS] = $statuts[$r['status'] ?? ''] ?? ['info', (string) ($r['status'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($r['rec_type'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($r['title'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) (($r['product_name'] ?? '') !== '' ? ($r['product_name'] . ' (' . ($r['sku'] ?? '?') . ')') : '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevI); ?>"><span class="dot"></span><?php echo htmlspecialchars($libI); ?></span></td>
                                        <td class="num"><?php echo isset($r['estimated_value']) && $r['estimated_value'] !== null ? money((float) $r['estimated_value'], $r['currency'] ?? null) : '—'; ?></td>
                                        <td class="num"><?php echo isset($r['confidence']) && $r['confidence'] !== null ? number_format((float) $r['confidence'] * 100, 0, ',', ' ') . ' %' : '—'; ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevS); ?>"><span class="dot"></span><?php echo htmlspecialchars($libS); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($r['created_at'] ?? '—')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="/ai/recommendations?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/ai/recommendations?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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

