<?php
/**
 * Comparaison côte à côte de 2 à 4 scénarios what-if enregistrés.
 *
 * Données servies par la route /ai/simulations/compare :
 *   $simulations  lignes simulations (results JSON décodé ici)
 *   $ids          ordre de sélection demandé par l'utilisateur
 *   $message      message d'erreur de sélection (sinon null)
 *
 * Chaque scénario expose : indicateurs avant / après et écart, produits les
 * plus exposés (detail du moteur) et conseil. Les anciennes simulations
 * enregistrées avant l'enrichissement du format restent lisibles : leurs
 * indicateurs sont stockés à la racine du JSON.
 */

$simulations = $simulations ?? [];
$ids         = $ids ?? [];
$message     = $message ?? null;

$scenarios = [
    'DEMAND_CHANGE'       => 'Variation de la demande',
    'SUPPLIER_DELAY'      => "Allongement des délais fournisseur",
    'WAREHOUSE_DOWN'      => "Capacité d'entrepôt perdue",
    'LEAD_TIME_CHANGE'    => 'Variation globale des délais',
    'COST_CHANGE'         => "Variation des coûts d'achat",
    'STOCK_POLICY_CHANGE' => 'Variation des seuils de sécurité',
    'CUSTOM'              => 'Scénario personnalisé',
];

$impactLibelle = [
    'NOUVELLE_RUPTURE' => ['Nouvelle rupture', 'danger'],
    'AGGRAVATION'      => ['Aggravation', 'danger'],
    'AMELIORATION'     => ['Amélioration', 'ok'],
    'STABLE'           => ['Stable', 'info'],
];

/** Écart signé, formaté selon l'unité demandée. */
$ecart = static function (float $avant, float $apres, callable $format): string {
    $delta = $apres - $avant;
    $signe = $delta > 0 ? '+' : ($delta < 0 ? '−' : '');
    return $signe . $format(abs($delta));
};

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Comparaison de scénarios — StockMind AI</title>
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
        .compare-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(300px, 100%), 1fr)); gap: var(--sp-16); align-items: start; }
        .compare-card { border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); overflow: hidden; }
        .compare-card__head { padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); border-bottom: 1px solid var(--border-1); }
        .compare-card__name { font-size: var(--fs-15); font-weight: var(--fw-semibold); margin: 0; }
        .compare-card__meta { margin: var(--sp-4) 0 0; font-size: var(--fs-12); color: var(--text-3); }
        .compare-card__body { padding: var(--sp-12) var(--sp-16) var(--sp-16); display: grid; gap: var(--sp-12); }
        .compare-card__label { font-size: var(--fs-11); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-3); margin: 0 0 var(--sp-6); }
        .compare-card .table th, .compare-card .table td { padding: var(--sp-6) var(--sp-8); }
        .delta--danger { color: var(--state-danger); }
        .delta--ok { color: var(--state-success); }
        .advice { font-size: var(--fs-12); line-height: var(--lh-normal); color: var(--text-2); background-color: var(--surface-2); border-left: 3px solid var(--text-link); border-radius: var(--r-sm); padding: var(--sp-10) var(--sp-12); margin: 0; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Comparaison de scénarios'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Comparaison de scénarios</h1>
                    <div style="display: flex; gap: var(--sp-8);">
                        <a class="btn btn--sm btn--ghost" href="/ai/simulations">← Simulations</a>
                        <a class="btn btn--sm btn--secondary" href="/ai/simulations">Modifier la sélection</a>
                    </div>
                </div>

                <?php if ($message !== null): ?>
                    <div class="alert alert--danger"><?php echo htmlspecialchars((string) $message); ?></div>
                <?php elseif ($simulations === []): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune simulation à comparer.</p></div></div>
                <?php else: ?>
                    <section class="section" aria-label="Synthèse comparative">
                        <div class="section__header">
                            <h2 class="section__title">Synthèse</h2>
                            <span class="page-head__hint"><?php echo count($simulations); ?> scénario(s) — indicateurs avant / après et écart</span>
                        </div>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Scénario</th>
                                        <th scope="col">Ruptures avant</th>
                                        <th scope="col">Ruptures après</th>
                                        <th scope="col">Écart ruptures</th>
                                        <th scope="col">Surstock après</th>
                                        <th scope="col">Valeur stock avant</th>
                                        <th scope="col">Valeur stock après</th>
                                        <th scope="col">Écart valeur</th>
                                        <th scope="col">Surcoût d'achat</th>
                                        <th scope="col">CA exposé</th>
                                        <th scope="col">Score de risque</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($simulations as $s): ?>
                                        <?php
                                        $resultat    = json_decode((string) ($s['results'] ?? ''), true);
                                        $resultat    = is_array($resultat) ? $resultat : [];
                                        $ind         = (array) ($resultat['indicateurs'] ?? (isset($resultat['ruptures_avant']) ? $resultat : []));
                                        $risque      = (float) ($s['risk_score'] ?? ($ind['score_risque'] ?? 0));
                                        $sevRisque   = $risque > 25 ? 'danger' : ($risque > 12 ? 'warn' : 'ok');
                                        $ecartRupt   = (int) ($ind['ruptures_apres'] ?? 0) - (int) ($ind['ruptures_avant'] ?? 0);
                                        ?>
                                        <tr>
                                            <td>
                                                <b><?php echo htmlspecialchars((string) ($s['name'] ?? '—')); ?></b><br>
                                                <span class="mono text-3" style="font-size: var(--fs-12);"><?php echo htmlspecialchars((string) ($s['reference'] ?? '')); ?></span>
                                            </td>
                                            <td class="num"><?php echo (int) ($ind['ruptures_avant'] ?? 0); ?></td>
                                            <td class="num"><?php echo (int) ($ind['ruptures_apres'] ?? 0); ?></td>
                                            <td class="num <?php echo $ecartRupt > 0 ? 'delta--danger' : ($ecartRupt < 0 ? 'delta--ok' : ''); ?>"><?php echo ($ecartRupt > 0 ? '+' : ($ecartRupt < 0 ? '−' : '')) . abs($ecartRupt); ?></td>
                                            <td class="num"><?php echo (int) ($ind['surstock_apres'] ?? 0); ?></td>
                                            <td class="num"><?php echo htmlspecialchars(money((float) ($ind['valeur_stock_avant'] ?? 0))); ?></td>
                                            <td class="num"><?php echo htmlspecialchars(money((float) ($ind['valeur_stock_apres'] ?? 0))); ?></td>
                                            <td class="num"><?php echo htmlspecialchars($ecart((float) ($ind['valeur_stock_avant'] ?? 0), (float) ($ind['valeur_stock_apres'] ?? 0), static fn (float $v): string => money($v))); ?></td>
                                            <td class="num"><?php echo htmlspecialchars(money((float) ($ind['surcout_achat_estime'] ?? 0))); ?></td>
                                            <td class="num"><?php echo htmlspecialchars(money((float) ($ind['chiffre_affaires_risque'] ?? 0))); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevRisque); ?>"><span class="dot"></span><?php echo htmlspecialchars(percent($risque)); ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="section" aria-label="Détail par scénario" style="margin-top: var(--sp-16);">
                        <div class="section__header"><h2 class="section__title">Détail par scénario</h2></div>
                        <div class="compare-grid">
                            <?php foreach ($simulations as $s): ?>
                                <?php
                                $resultat   = json_decode((string) ($s['results'] ?? ''), true);
                                $resultat   = is_array($resultat) ? $resultat : [];
                                $ind        = (array) ($resultat['indicateurs'] ?? (isset($resultat['ruptures_avant']) ? $resultat : []));
                                $detail     = array_slice((array) ($resultat['detail'] ?? []), 0, 5);
                                $conseil    = (string) ($resultat['recommandation'] ?? ($s['recommendation'] ?? ($s['impact_summary'] ?? '')));
                                $parametres = json_decode((string) ($s['parameters'] ?? ''), true);
                                $parametres = is_array($parametres) ? $parametres : [];
                                $risque     = (float) ($s['risk_score'] ?? ($ind['score_risque'] ?? 0));
                                ?>
                                <article class="compare-card">
                                    <div class="compare-card__head">
                                        <h3 class="compare-card__name"><?php echo htmlspecialchars((string) ($s['name'] ?? '—')); ?></h3>
                                        <p class="compare-card__meta">
                                            <?php echo htmlspecialchars($scenarios[$s['scenario_type'] ?? ''] ?? (string) ($s['scenario_type'] ?? '—')); ?>
                                            <?php if (isset($parametres['magnitude'])): ?>
                                                · ampleur <?php echo htmlspecialchars(percent((float) $parametres['magnitude'], 0)); ?>
                                            <?php endif; ?>
                                            · <?php echo htmlspecialchars((string) ($s['created_by_name'] ?? '—')); ?>
                                            · <?php echo htmlspecialchars((string) ($s['run_at'] ?? $s['created_at'] ?? '—')); ?>
                                        </p>
                                    </div>
                                    <div class="compare-card__body">
                                        <div>
                                            <p class="compare-card__label">Indicateurs</p>
                                            <table class="table">
                                                <thead><tr><th scope="col">Indicateur</th><th scope="col">Avant</th><th scope="col">Après</th><th scope="col">Écart</th></tr></thead>
                                                <tbody>
                                                    <tr>
                                                        <td>Ruptures</td>
                                                        <td class="num"><?php echo (int) ($ind['ruptures_avant'] ?? 0); ?></td>
                                                        <td class="num"><?php echo (int) ($ind['ruptures_apres'] ?? 0); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars($ecart((float) ($ind['ruptures_avant'] ?? 0), (float) ($ind['ruptures_apres'] ?? 0), static fn (float $v): string => number_format($v, 0, ',', ' '))); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Produits en surstock</td>
                                                        <td class="num"><?php echo (int) ($ind['surstock_avant'] ?? 0); ?></td>
                                                        <td class="num"><?php echo (int) ($ind['surstock_apres'] ?? 0); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars($ecart((float) ($ind['surstock_avant'] ?? 0), (float) ($ind['surstock_apres'] ?? 0), static fn (float $v): string => number_format($v, 0, ',', ' '))); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Valeur du stock</td>
                                                        <td class="num"><?php echo htmlspecialchars(money((float) ($ind['valeur_stock_avant'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(money((float) ($ind['valeur_stock_apres'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars($ecart((float) ($ind['valeur_stock_avant'] ?? 0), (float) ($ind['valeur_stock_apres'] ?? 0), static fn (float $v): string => money($v))); ?></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                            <div class="chips" style="display: flex; flex-wrap: wrap; gap: var(--sp-8); margin-top: var(--sp-10); font-size: var(--fs-12);">
                                                <span class="status-pill status-pill--info"><span class="dot"></span>Surcoût d'achat : <?php echo htmlspecialchars(money((float) ($ind['surcout_achat_estime'] ?? 0))); ?></span>
                                                <span class="status-pill status-pill--warn"><span class="dot"></span>CA exposé : <?php echo htmlspecialchars(money((float) ($ind['chiffre_affaires_risque'] ?? 0))); ?></span>
                                                <span class="status-pill status-pill--danger"><span class="dot"></span>Risque : <?php echo htmlspecialchars(percent($risque)); ?></span>
                                            </div>
                                        </div>

                                        <div>
                                            <p class="compare-card__label">Produits les plus exposés</p>
                                            <?php if ($detail === []): ?>
                                                <p class="empty-state" style="font-size: var(--fs-12);">Détail produit non enregistré pour cette simulation.</p>
                                            <?php else: ?>
                                                <table class="table">
                                                    <thead><tr><th scope="col">Produit</th><th scope="col">Impact</th><th scope="col">Qté manquante</th><th scope="col">CA exposé</th></tr></thead>
                                                    <tbody>
                                                        <?php foreach ($detail as $ligne): ?>
                                                            <?php [$libelle, $severite] = $impactLibelle[$ligne['impact'] ?? ''] ?? [(string) ($ligne['impact'] ?? '—'), 'info']; ?>
                                                            <tr>
                                                                <td><?php echo htmlspecialchars((string) ($ligne['sku'] ?? '—')); ?><br><span class="text-3" style="font-size: var(--fs-12);"><?php echo htmlspecialchars((string) ($ligne['name'] ?? '')); ?></span></td>
                                                                <td><span class="status-pill status-pill--<?php echo htmlspecialchars($severite); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelle); ?></span></td>
                                                                <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qte_manquante'] ?? 0))); ?></td>
                                                                <td class="num"><?php echo htmlspecialchars(money((float) ($ligne['ca_en_risque'] ?? 0))); ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            <?php endif; ?>
                                        </div>

                                        <div>
                                            <p class="compare-card__label">Conseil du moteur</p>
                                            <p class="advice"><?php echo htmlspecialchars($conseil !== '' ? $conseil : 'Aucun conseil enregistré pour ce scénario.'); ?></p>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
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

