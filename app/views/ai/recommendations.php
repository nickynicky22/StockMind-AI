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
$peutGerer = \App\Core\Rbac::can('ai.recommendation_manage');
$impacts = ['HIGH' => ['danger', 'Élevé'], 'MEDIUM' => ['warn', 'Moyen'], 'LOW' => ['info', 'Faible']];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recommandations IA — StockMind AI</title>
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
        /* Les titres et produits sont longs : ils reviennent à la ligne pour que
           les 9 colonnes tiennent sur un écran de bureau sans défilement horizontal. */
        .table td.rec-type { white-space: normal; overflow-wrap: break-word; min-width: 118px; }
        .table td.rec-title, .table td.rec-product { white-space: normal; min-width: 0; }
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
                    <h1>Recommandations IA</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($recommandations)); ?> recommandation(s)</span>
                    <?php if ($peutGerer): ?>
                        <button class="btn btn--primary" type="button" id="rec-generate">Générer les recommandations</button>
                    <?php endif; ?>
                </div>

                <div class="alert alert--neutral" id="rec-feedback" role="status" aria-live="polite" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if (empty($recommandations)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p><?php echo $peutGerer ? 'Aucune recommandation. Cliquez sur « Générer les recommandations » pour lancer l’analyse.' : 'Aucune recommandation pour le moment.'; ?></p></div></div>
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
                                    <?php if ($peutGerer): ?><th scope="col">Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recommandations as $r): ?>
                                    <?php [$sevI, $libI] = $impacts[$r['impact_level'] ?? ''] ?? ['info', (string) ($r['impact_level'] ?? '—')]; ?>
                                    <?php [$sevS, $libS] = $statuts[$r['status'] ?? ''] ?? ['info', (string) ($r['status'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono rec-type"><?php echo htmlspecialchars((string) ($r['rec_type'] ?? '—')); ?></td>
                                        <td class="rec-title"><?php echo htmlspecialchars((string) ($r['title'] ?? '—')); ?></td>
                                        <td class="rec-product"><?php echo htmlspecialchars((string) (($r['product_name'] ?? '') !== '' ? ($r['product_name'] . ' (' . ($r['sku'] ?? '?') . ')') : '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevI); ?>"><span class="dot"></span><?php echo htmlspecialchars($libI); ?></span></td>
                                        <td class="num"><?php echo isset($r['estimated_value']) && $r['estimated_value'] !== null ? money((float) $r['estimated_value'], $r['currency'] ?? null) : '—'; ?></td>
                                        <td class="num"><?php echo isset($r['confidence']) && $r['confidence'] !== null ? number_format((float) $r['confidence'] * 100, 0, ',', ' ') . ' %' : '—'; ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevS); ?>"><span class="dot"></span><?php echo htmlspecialchars($libS); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($r['created_at'] ?? '—')); ?></td>
                                        <?php if ($peutGerer): ?>
                                            <td>
                                                <?php if (!in_array($r['status'] ?? '', ['EXECUTED', 'REJECTED', 'EXPIRED'], true)): ?>
                                                    <button class="btn btn--sm btn--secondary" type="button" data-decision="<?php echo (int) ($r['id'] ?? 0); ?>">Créer une décision</button>
                                                <?php else: ?><span class="text-3">—</span><?php endif; ?>
                                            </td>
                                        <?php endif; ?>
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

    const retour = document.getElementById('rec-feedback');
    const message = (texte, ok) => {
        if (!retour) return;
        retour.hidden = false;
        retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
        retour.textContent = texte;
    };

    const generer = document.getElementById('rec-generate');
    generer?.addEventListener('click', async () => {
        generer.disabled = true;
        message('Analyse en cours…', true);
        try {
            const res = await fetch('/api/ai/recommendations/generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({}),
            });
            const data = await res.json().catch(() => null);
            if (res.ok) {
                message(data?.message || 'Recommandations générées.', true);
                window.setTimeout(() => window.location.reload(), 700);
                return;
            }
            message(data?.error?.message || 'La génération a échoué (HTTP ' + res.status + ').', false);
        } catch {
            message('La génération a échoué : réseau indisponible.', false);
        } finally {
            generer.disabled = false;
        }
    });

    document.querySelectorAll('[data-decision]').forEach((bouton) => {
        bouton.addEventListener('click', async () => {
            bouton.disabled = true;
            message('Création de la décision…', true);
            try {
                const res = await fetch('/api/ai/recommendations/' + bouton.dataset.decision + '/decision', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({}),
                });
                const data = await res.json().catch(() => null);
                if (res.ok) {
                    message((data?.message || 'Décision créée.') + ' Elle est en attente d’arbitrage sur la page Décisions IA.', true);
                    bouton.textContent = 'Décision créée';
                    return;
                }
                message(data?.error?.message || 'La création a échoué (HTTP ' + res.status + ').', false);
            } catch {
                message('La création a échoué : réseau indisponible.', false);
            }
            bouton.disabled = false;
        });
    });
</script>
</body>
</html>

