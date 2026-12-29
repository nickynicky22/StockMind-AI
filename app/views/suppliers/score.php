<?php
/**
 * Fiche de score d'un fournisseur.
 *
 * Données servies par la route /suppliers/{id}/score.
 *   $fournisseur     ligne suppliers (score_* et risk_level persistés)
 *   $historique      fiches supplier_scorecards, plus récentes d'abord
 *   $peutRecalculer  bool — POST /api/purchasing/suppliers/{id}/score autorisé
 *
 * La page n'écrit rien : le recalcul est déclenché explicitement par l'utilisateur.
 */

$fournisseur     = $fournisseur ?? [];
$historique      = $historique ?? [];
$peutRecalculer  = $peutRecalculer ?? false;

$id          = (int) ($fournisseur['id'] ?? 0);
$jamaisCalcule = ($fournisseur['score_computed_at'] ?? null) === null;

$risques = ['LOW' => ['ok', 'Faible'], 'MEDIUM' => ['warn', 'Moyen'], 'HIGH' => ['danger', 'Élevé'], 'CRITICAL' => ['danger', 'Critique']];
[$sevRisque, $libRisque] = $risques[$fournisseur['risk_level'] ?? ''] ?? ['info', 'Non évalué'];

// Critères pondérés du score global (cf. PurchasingService::computeSupplierScore).
$criteres = [
    ['Ponctualité',   40, (float) ($fournisseur['score_timeliness'] ?? 0),  'Retards constatés sur les commandes reçues'],
    ['Qualité',       25, (float) ($fournisseur['score_quality'] ?? 0),     'Incidents qualité sur les réceptions'],
    ['Fiabilité',     20, (float) ($fournisseur['score_reliability'] ?? 0), 'Régularité et retours qualité'],
    ['Taux de service', 15, (float) ($fournisseur['score_quantity'] ?? 0),  'Quantités livrées et acceptées'],
];

$scoreGlobal = (float) ($fournisseur['score_global'] ?? 0);
$sevGlobal   = $scoreGlobal >= 85 ? 'ok' : ($scoreGlobal >= 70 ? 'warn' : 'danger');

$derniere = $historique[0] ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars((string) ($fournisseur['name'] ?? 'Fournisseur')); ?> — Score — StockMind AI</title>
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
        .critere { display: grid; grid-template-columns: minmax(140px, 200px) 1fr auto; align-items: center; gap: var(--sp-12); padding: var(--sp-10) 0; border-bottom: 1px solid var(--border-subtle); }
        .critere:last-child { border-bottom: 0; }
        .critere__nom { font-size: var(--fs-13); font-weight: var(--fw-medium); }
        .critere__poids { font-size: var(--fs-12); color: var(--text-3); }
        .critere__bar { height: 8px; border-radius: var(--r-full); background-color: var(--surface-3); overflow: hidden; }
        .critere__fill { height: 100%; border-radius: var(--r-full); background-color: var(--action-primary); }
        .critere__fill--warn { background-color: var(--state-warning); }
        .critere__fill--danger { background-color: var(--state-danger); }
        .critere__val { font-variant-numeric: var(--num-tabular); font-size: var(--fs-13); font-weight: var(--fw-semibold); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Score fournisseur'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1><?php echo htmlspecialchars((string) ($fournisseur['name'] ?? 'Fournisseur')); ?> — score</h1>
                    <span class="page-head__hint">
                        <?php echo htmlspecialchars((string) ($fournisseur['code'] ?? '')); ?>
                        <?php if (!$jamaisCalcule): ?>· calculé le <?php echo htmlspecialchars((string) $fournisseur['score_computed_at']); ?><?php endif; ?>
                    </span>
                </div>

                <div class="actions" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; margin-bottom: var(--sp-16);">
                    <a class="btn btn--secondary" href="/suppliers/scorecards">Toutes les fiches</a>
                    <a class="btn btn--ghost" href="/suppliers">Fournisseurs</a>
                    <?php if ($peutRecalculer && $id > 0): ?>
                        <button class="btn btn--primary" type="button" id="recalculer" data-supplier="<?php echo $id; ?>">Recalculer le score</button>
                    <?php endif; ?>
                </div>

                <div class="alert alert--neutral" id="score-feedback" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if ($jamaisCalcule): ?>
                    <div class="table-wrap">
                        <div class="empty-state">
                            <?php $illu = 'tableau-de-bord'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                            <p>
                            Ce fournisseur n'a pas encore de score.
                            <?php echo $peutRecalculer ? 'Lancez « Recalculer le score » pour le calculer à partir des commandes et réceptions des 365 derniers jours.' : 'Un utilisateur habilité (suppliers.score) doit lancer le calcul.'; ?>
                            </p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="chips">
                        <div class="chip">
                            <span class="chip__label">Score global</span>
                            <span class="chip__value">
                                <span class="status-pill status-pill--<?php echo htmlspecialchars($sevGlobal); ?>"><span class="dot"></span><?php echo percent($scoreGlobal); ?></span>
                            </span>
                        </div>
                        <div class="chip"><span class="chip__label">Commandes (365 j)</span><span class="chip__value"><?php echo (int) ($derniere['orders_total'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">Retards</span><span class="chip__value"><?php echo (int) ($derniere['orders_late'] ?? 0); ?></span></div>
                        <div class="chip"><span class="chip__label">Retard moyen</span><span class="chip__value"><?php echo number_format((float) ($derniere['avg_delay_days'] ?? 0), 1, ',', ' '); ?> j</span></div>
                        <div class="chip"><span class="chip__label">Risque</span><span class="chip__value"><span class="status-pill status-pill--<?php echo htmlspecialchars($sevRisque); ?>"><span class="dot"></span><?php echo htmlspecialchars($libRisque); ?></span></span></div>
                    </div>

                    <section class="section" aria-label="Répartition par critère">
                        <div class="section__header"><h2 class="section__title">Répartition par critère</h2></div>
                        <div class="table-wrap" style="padding: var(--sp-8) var(--sp-16);">
                            <?php foreach ($criteres as [$nom, $poids, $valeur, $aide]): ?>
                                <?php $sevBar = $valeur >= 85 ? '' : ($valeur >= 70 ? ' critere__fill--warn' : ' critere__fill--danger'); ?>
                                <div class="critere">
                                    <div>
                                        <div class="critere__nom"><?php echo htmlspecialchars($nom); ?></div>
                                        <div class="critere__poids"><?php echo (int) $poids; ?> % du score · <?php echo htmlspecialchars($aide); ?></div>
                                    </div>
                                    <div class="critere__bar" role="img" aria-label="<?php echo htmlspecialchars($nom . ' : ' . percent($valeur)); ?>">
                                        <div class="critere__fill<?php echo $sevBar; ?>" style="width: <?php echo max(0, min(100, $valeur)); ?>%;"></div>
                                    </div>
                                    <span class="critere__val"><?php echo percent($valeur); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="section" aria-label="Valeurs mesurées" style="margin-top: var(--sp-16);">
                        <div class="section__header"><h2 class="section__title">Valeurs mesurées (dernière fiche)</h2></div>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Période</th>
                                        <th scope="col">Commandes</th>
                                        <th scope="col">À l'heure</th>
                                        <th scope="col">En retard</th>
                                        <th scope="col">Qté commandée</th>
                                        <th scope="col">Qté livrée</th>
                                        <th scope="col">Qté refusée</th>
                                        <th scope="col">Incidents qualité</th>
                                        <th scope="col">Retours</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) ($derniere['period_start'] ?? '—')); ?> → <?php echo htmlspecialchars((string) ($derniere['period_end'] ?? '—')); ?></td>
                                        <td class="num"><?php echo (int) ($derniere['orders_total'] ?? 0); ?></td>
                                        <td class="num"><?php echo (int) ($derniere['orders_on_time'] ?? 0); ?></td>
                                        <td class="num"><?php echo (int) ($derniere['orders_late'] ?? 0); ?></td>
                                        <td class="num"><?php echo qty((float) ($derniere['qty_ordered'] ?? 0)); ?></td>
                                        <td class="num"><?php echo qty((float) ($derniere['qty_delivered'] ?? 0)); ?></td>
                                        <td class="num"><?php echo qty((float) ($derniere['qty_rejected'] ?? 0)); ?></td>
                                        <td class="num"><?php echo (int) ($derniere['incidents_count'] ?? 0); ?></td>
                                        <td class="num"><?php echo (int) ($derniere['returns_count'] ?? 0); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="section" aria-label="Historique des scores" style="margin-top: var(--sp-16);">
                    <div class="section__header"><h2 class="section__title">Historique des calculs</h2></div>
                    <?php if (empty($historique)): ?>
                        <div class="table-wrap"><div class="empty-state"><?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun calcul historisé.</p></div></div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Calculée le</th>
                                        <th scope="col">Période</th>
                                        <th scope="col">Score global</th>
                                        <th scope="col">Ponctualité</th>
                                        <th scope="col">Qualité</th>
                                        <th scope="col">Service</th>
                                        <th scope="col">Fiabilité</th>
                                        <th scope="col">Origine</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($historique as $h): ?>
                                        <?php $sevH = (float) ($h['score_global'] ?? 0) >= 85 ? 'ok' : ((float) ($h['score_global'] ?? 0) >= 70 ? 'warn' : 'danger'); ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string) ($h['computed_at'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($h['period_start'] ?? '—')); ?> → <?php echo htmlspecialchars((string) ($h['period_end'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevH); ?>"><span class="dot"></span><?php echo percent((float) ($h['score_global'] ?? 0)); ?></span></td>
                                            <td class="num"><?php echo percent((float) ($h['score_timeliness'] ?? 0)); ?></td>
                                            <td class="num"><?php echo percent((float) ($h['score_quality'] ?? 0)); ?></td>
                                            <td class="num"><?php echo percent((float) ($h['fill_rate'] ?? 0)); ?></td>
                                            <td class="num"><?php echo percent((float) ($h['score_reliability'] ?? 0)); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($h['computed_by'] ?? '—')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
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
    

    const bouton = document.getElementById('recalculer');
    const retours = document.getElementById('score-feedback');

    const message = (texte, variante) => {
        if (!retours) return;
        retours.hidden = false;
        retours.className = 'alert alert--' + (variante === 'ok' ? 'success' : 'danger');
        retours.textContent = texte;
    };

    bouton?.addEventListener('click', async () => {
        if (!window.confirm('Recalculer et historiser le score de ce fournisseur ?')) return;
        bouton.disabled = true;
        message('Calcul en cours…', 'ok');
        try {
            const res = await fetch('/api/purchasing/suppliers/' + bouton.dataset.supplier + '/score', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({}),
            });
            const data = await res.json().catch(() => null);
            if (res.ok) {
                message(data?.message || 'Score recalculé.', 'ok');
                window.location.reload();
            } else {
                message(data?.error?.message || 'Le calcul a échoué (HTTP ' + res.status + ').', 'error');
                bouton.disabled = false;
            }
        } catch {
            message('Le calcul a échoué : réseau indisponible.', 'error');
            bouton.disabled = false;
        }
    });
</script>
</body>
</html>

