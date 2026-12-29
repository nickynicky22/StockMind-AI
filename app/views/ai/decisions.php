<?php
/**
 * Décisions IA — file de validation humaine.
 *
 * Données servies par la route /ai/decisions (IntelligenceController::decisions).
 *   $decisions  lignes d.* + decided_by_name
 *   $meta       pagination
 *   $peutDecider  bool — l'utilisateur peut approuver / rejeter
 */

$decisions    = $decisions ?? [];
$meta         = $meta ?? [];
$peutDecider  = $peutDecider ?? false;

$statuts = ['PENDING' => ['warn', 'En attente'], 'APPROVED' => ['ok', 'Approuvée'], 'REJECTED' => ['danger', 'Rejetée'], 'AUTO_APPROVED' => ['ok', 'Auto-approuvée'], 'EXPIRED' => ['info', 'Expirée']];
$risques = ['LOW' => ['ok', 'Faible'], 'MEDIUM' => ['warn', 'Moyen'], 'HIGH' => ['danger', 'Élevé'], 'CRITICAL' => ['danger', 'Critique']];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Décisions IA — StockMind AI</title>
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
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Décisions IA en attente</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($decisions)); ?> décision(s)</span>
                </div>

                <?php if (empty($decisions)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune décision en attente. Le moteur en crée lors de la génération de recommandations.</p></div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Type</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Risque</th>
                                    <th scope="col">Recommandation</th>
                                    <th scope="col">Décidée par</th>
                                    <th scope="col">Créée le</th>
                                    <?php if ($peutDecider): ?><th scope="col">Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($decisions as $d): ?>
                                    <?php [$sevS, $libS] = $statuts[$d['status'] ?? ''] ?? ['info', (string) ($d['status'] ?? '—')]; ?>
                                    <?php [$sevR, $libR] = $risques[$d['risk_level'] ?? ''] ?? ['info', (string) ($d['risk_level'] ?? '—')]; ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($d['decision_type'] ?? '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevS); ?>"><span class="dot"></span><?php echo htmlspecialchars($libS); ?></span></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevR); ?>"><span class="dot"></span><?php echo htmlspecialchars($libR); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($d['title'] ?? ('Décision #' . ($d['id'] ?? '—')))); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($d['decided_by_name'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($d['created_at'] ?? '—')); ?></td>
                                        <?php if ($peutDecider): ?>
                                            <td>
                                                <?php if (($d['status'] ?? '') === 'PENDING'): ?>
                                                    <div class="actions" style="display: flex; gap: var(--sp-6);">
                                                        <button class="btn btn--sm btn--primary" type="button" data-decide="<?php echo (int) $d['id']; ?>" data-approved="1">Approuver</button>
                                                        <button class="btn btn--sm btn--ghost" type="button" data-decide="<?php echo (int) $d['id']; ?>" data-approved="0">Rejeter</button>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-3">—</span>
                                                <?php endif; ?>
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
                                <a class="btn btn--sm btn--secondary" href="/ai/decisions?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="/ai/decisions?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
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
    

    // Approbation / rejet d'une décision IA (validée par un humain).
    document.querySelectorAll('[data-decide]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.dataset.decide;
            const approuve = button.dataset.approved === '1';
            if (!window.confirm(approuve ? 'Approuver cette décision ?' : 'Rejeter cette décision ?')) return;
            button.disabled = true;
            try {
                const res = await fetch('/api/ai/decisions/' + id + '/decide', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ approved: approuve }),
                });
                const data = await res.json().catch(() => null);
                if (res.ok) {
                    window.location.reload();
                } else {
                    window.alert(data?.error?.message || 'La décision a échoué.');
                    button.disabled = false;
                }
            } catch {
                window.alert('La décision a échoué.');
                button.disabled = false;
            }
        });
    });
</script>
</body>
</html>

