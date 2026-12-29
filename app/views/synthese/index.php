<?php
/**
 * Récit du stock — page de synthèse scrollytelling.
 *
 * Chaque étape du récit (valeur, manque, dormance/coût, mouvements) pilote
 * le panneau sticky de la scène pendant que la page défile.
 * Données : StockStoryService::synthese().
 */
$recit = $recit ?? [];
$scope = $scope ?? 'Récit du stock';

$valeur     = (float) ($recit['valeur'] ?? 0.0);
$ruptures   = (int) ($recit['ruptures'] ?? 0);
$sousSeuil  = (int) ($recit['sous_seuil'] ?? 0);
$surstock   = (int) ($recit['surstock'] ?? 0);
$references = (int) ($recit['references'] ?? 0);
$service    = (float) ($recit['taux_service'] ?? 0.0);
$couverture = (float) ($recit['couverture'] ?? 0.0);
$rotation   = (float) ($recit['rotation'] ?? 0.0);
$retards    = (int) ($recit['commandes_retard'] ?? 0);

$manque    = $recit['manque'] ?? [];
$dormant   = $recit['dormant'] ?? [];
$cout      = $recit['cout'] ?? [];
$entrepots = $recit['entrepots'] ?? [];
$categories = $recit['categories'] ?? [];
$mvt30     = $recit['mouvements_30j'] ?? [];
$derniers  = $recit['derniers_mouvements'] ?? [];

$maxEntrepot = 0.0;
foreach ($entrepots as $w) {
    $maxEntrepot = max($maxEntrepot, (float) ($w['valeur'] ?? 0));
}
$maxCategorie = 0.0;
foreach ($categories as $c) {
    $maxCategorie = max($maxCategorie, (float) ($c['valeur'] ?? 0));
}

// Totaux 30 jours + points du tracé SVG (entrées et sorties).
$totIn = 0;
$totOut = 0;
$maxJour = 1;
foreach ($mvt30 as $j) {
    $totIn += (int) $j['entrees'];
    $totOut += (int) $j['sorties'];
    $maxJour = max($maxJour, (int) $j['entrees'], (int) $j['sorties']);
}
$nbJours = max(1, count($mvt30));
$trace = static function (string $cle) use ($mvt30, $maxJour, $nbJours): string {
    $points = [];
    foreach ($mvt30 as $i => $j) {
        $x = $nbJours > 1 ? (int) round(($i / ($nbJours - 1)) * 600) : 0;
        $y = (int) round(180 - (((int) $j[$cle]) / $maxJour) * 150);
        $points[] = $x . ',' . $y;
    }
    return implode(' ', $points);
};

$valeurM = $valeur / 1000000;
$dormantValeur = (float) ($dormant['valeur'] ?? 0.0);
$dormantNombre = (int) ($dormant['nombre'] ?? 0);
$dormantSeuil = (int) ($dormant['seuil_jours'] ?? 90);
$dormantListe = $recit['dormant_liste'] ?? ($dormant['liste'] ?? []);
$couteListe = $cout['liste'] ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Récit du stock — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Récit du stock</span>
                        <h1 class="page-head__title">Votre stock,<br>raconté en quatre temps.</h1>
                        <p class="page-head__desc">Faites défiler la page : chaque étape éclaire une question. Où est la valeur ? Que risque-t-on de manquer ? Que coûte l’immobilisation ? Et que disent les mouvements des 30 derniers jours ?</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/dashboard">Tableau de bord</a>
                        <a class="btn btn--primary btn--sm" href="/stock">Ouvrir le stock</a>
                    </div>
                </div>

                <div class="story-metrics" aria-label="Chiffres clés du stock">
                    <div class="story-metric reveal">
                        <small>Valeur du stock</small>
                        <b data-countup="<?php echo e(number_format($valeurM, 1, '.', '')); ?>" data-decimales="1" data-suffixe=" M"><?php echo e(number_format($valeurM, 1, ',', ' ')); ?> M</b>
                        <span><?php echo e(currency_label()); ?> · <?php echo $references; ?> références actives</span>
                    </div>
                    <div class="story-metric reveal" style="--delay: 70ms">
                        <small>Ruptures</small>
                        <b data-countup="<?php echo $ruptures; ?>" data-duree="800"><?php echo $ruptures; ?></b>
                        <span><?php echo $sousSeuil; ?> références sous le seuil</span>
                    </div>
                    <div class="story-metric reveal" style="--delay: 140ms">
                        <small>Surstock</small>
                        <b data-countup="<?php echo $surstock; ?>" data-duree="900"><?php echo $surstock; ?></b>
                        <span>références au-dessus du stock maxi</span>
                    </div>
                    <div class="story-metric reveal" style="--delay: 210ms">
                        <small>Taux de service</small>
                        <b data-countup="<?php echo e(number_format($service, 1, '.', '')); ?>" data-decimales="1" data-suffixe=" %"><?php echo e(percent($service)); ?></b>
                        <span>couverture <?php echo e(number_format($couverture, 1, ',', ' ')); ?> j · rotation <?php echo e(number_format($rotation, 2, ',', ' ')); ?></span>
                    </div>
                </div>

                <section class="scrolly" data-scrolly aria-label="Le stock raconté au défilement">
                    <div class="scrolly__stage" aria-live="polite">
                        <div class="scrolly__panel is-active" data-panel="0">
                            <span class="stage-kicker" style="font-size:10.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--sm-indigo,#4F46E5);">01 · La valeur</span>
                            <div class="stage-big"><span data-countup="<?php echo e(number_format($valeurM, 1, '.', '')); ?>" data-decimales="1"><?php echo e(number_format($valeurM, 1, ',', ' ')); ?></span><small>M <?php echo e(currency_label()); ?></small></div>
                            <p class="stage-sub">Répartie sur <?php echo count($entrepots); ?> entrepôt(s). Voici où se concentre le capital.</p>
                            <div class="stage-bars">
                                <?php foreach (array_slice($entrepots, 0, 5) as $w): ?>
                                    <?php $pct = $maxEntrepot > 0 ? round(((float) $w['valeur'] / $maxEntrepot) * 100) : 0; ?>
                                    <div class="stage-bar">
                                        <span title="<?php echo e($w['nom']); ?>"><?php echo e($w['nom']); ?></span>
                                        <span class="stage-bar__track"><span class="stage-bar__fill" style="--w: <?php echo max(2, $pct); ?>%"></span></span>
                                        <b style="grid-column: 2; font-size: 11px; color: var(--text-2); font-weight: 600; margin-top:-6px;"><?php echo e(money_compact((float) $w['valeur'], null, false)); ?> <?php echo e(currency_label()); ?> · <?php echo (int) $w['references']; ?> réf.</b>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="scrolly__panel" data-panel="1">
                            <span style="font-size:10.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#B42318;">02 · Le manque</span>
                            <div class="stage-big"><?php echo $ruptures; ?><small>rupture(s)</small></div>
                            <p class="stage-sub"><?php echo $sousSeuil; ?> références passent sous leur seuil de réapprovisionnement. Les plus urgentes :</p>
                            <ul class="story-list">
                                <?php foreach (array_slice($manque, 0, 4) as $m): ?>
                                    <li>
                                        <span class="story-list__main">
                                            <a href="/products/<?php echo (int) $m['id']; ?>"><b><?php echo e($m['nom']); ?></b></a>
                                            <small><?php echo e($m['sku']); ?> · dispo <?php echo e(qty($m['disponible'])); ?> / seuil <?php echo e(qty($m['seuil'])); ?></small>
                                        </span>
                                        <span class="story-list__meta">
                                            <span class="status-pill status-pill--<?php echo $m['rupture'] ? 'danger' : 'warn'; ?>"><span class="dot"></span><?php echo $m['rupture'] ? 'Rupture' : 'Sous seuil'; ?></span>
                                            <small class="text-3">commander <?php echo (int) $m['a_commander']; ?></small>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                <?php if ($manque === []): ?>
                                    <li><span class="story-list__main"><b>Aucun manque détecté</b><small>Toutes les références sont au-dessus de leur seuil.</small></span></li>
                                <?php endif; ?>
                            </ul>
                        </div>

                        <div class="scrolly__panel" data-panel="2">
                            <span style="font-size:10.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--sm-violet,#7C3AED);">03 · L’immobilisation</span>
                            <div class="stage-big"><span data-countup="<?php echo e(number_format($dormantValeur / 1000000, 1, '.', '')); ?>" data-decimales="1"><?php echo e(number_format($dormantValeur / 1000000, 1, ',', ' ')); ?></span><small>M <?php echo e(currency_label()); ?> qui dorment</small></div>
                            <p class="stage-sub"><?php echo $dormantNombre; ?> références sans mouvement depuis <?php echo $dormantSeuil; ?> jours. <?php echo $surstock; ?> références sont en surstock, pour <?php echo e(money_compact((float) ($cout['valeur_excedent'] ?? 0), null, false)); ?> <?php echo e(currency_label()); ?> au-dessus du maximum. <?php echo $retards; ?> commande(s) fournisseur sont en retard.</p>
                            <ul class="story-list">
                                <?php foreach (array_slice($dormantListe, 0, 3) as $d): ?>
                                    <li>
                                        <span class="story-list__main">
                                            <a href="/products/<?php echo (int) $d['id']; ?>"><b><?php echo e($d['nom']); ?></b></a>
                                            <small><?php echo e($d['sku']); ?> · <?php echo e(qty($d['quantite'])); ?> en stock</small>
                                        </span>
                                        <span class="story-list__meta"><b style="font-size:12.5px;color:var(--text-1);"><?php echo e(money_compact((float) $d['valeur'], null, false)); ?> <?php echo e(currency_label()); ?></b></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <div class="scrolly__panel" data-panel="3">
                            <span style="font-size:10.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--sm-cyan,#0EA5E9);">04 · Le mouvement</span>
                            <div class="stage-big"><span data-countup="<?php echo $totIn + $totOut; ?>" data-duree="900"><?php echo $totIn + $totOut; ?></span><small>mouvements en 30 jours</small></div>
                            <p class="stage-sub"><?php echo $totIn; ?> entrées et <?php echo $totOut; ?> sorties enregistrées. La courbe montre l’activité jour par jour.</p>
                            <svg class="stage-chart" viewBox="0 0 600 190" role="img" aria-label="Activité des mouvements sur 30 jours : <?php echo $totIn; ?> entrées, <?php echo $totOut; ?> sorties.">
                                <line x1="0" y1="180" x2="600" y2="180" stroke="#E5DECF" stroke-width="1"/>
                                <polyline class="draw-line" fill="none" stroke="#4F46E5" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="<?php echo e($trace('entrees')); ?>"/>
                                <polyline class="draw-line" fill="none" stroke="#0EA5E9" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="<?php echo e($trace('sorties')); ?>" style="animation-delay:180ms;"/>
                            </svg>
                            <div class="stage-bars-chart" aria-hidden="true">
                                <?php foreach ($mvt30 as $j): ?>
                                    <?php $h = max(6, (int) round(((int) $j['sorties'] / $maxJour) * 100)); ?>
                                    <span class="out" style="height: <?php echo $h; ?>%;" title="<?php echo e($j['libelle']); ?> : <?php echo (int) $j['sorties']; ?> sorties"></span>
                                <?php endforeach; ?>
                            </div>
                            <p class="stage-sub" style="font-size:11px;color:var(--sm-faint,#7A7566);">Barres cyan : sorties quotidiennes. Courbe indigo : entrées · courbe cyan : sorties.</p>
                        </div>
                    </div>

                    <div class="scrolly__steps">
                        <article class="scrolly__step is-active">
                            <span class="scrolly__step-no">01 · La valeur</span>
                            <h2>Où est l’argent ?</h2>
                            <p>Le stock vaut <strong><?php echo e(money($valeur)); ?></strong> pour <?php echo $references; ?> références actives. <?php echo count($entrepots); ?> entrepôts se partagent ce capital. Le plus chargé concentre à lui seul la majorité de la valeur : c’est là que chaque écart de comptage pèse le plus lourd.</p>
                        </article>
                        <article class="scrolly__step">
                            <span class="scrolly__step-no">02 · Le manque</span>
                            <h2>Que risque-t-on de manquer ?</h2>
                            <p><strong><?php echo $ruptures; ?> références sont en rupture</strong> et <?php echo $sousSeuil; ?> passent sous leur point de commande. Pour chacune, la quantité à commander est déjà calculée à partir du seuil et du stock maximum. Un clic sur la référence ouvre sa fiche.</p>
                        </article>
                        <article class="scrolly__step">
                            <span class="scrolly__step-no">03 · L’immobilisation</span>
                            <h2>Quel capital dort ou coûte ?</h2>
                            <p><strong><?php echo e(money($dormantValeur)); ?></strong> dorment dans <?php echo $dormantNombre; ?> références sans mouvement depuis <?php echo $dormantSeuil; ?> jours. Le surstock ajoute <?php echo e(money((float) ($cout['valeur_excedent'] ?? 0))); ?> au-dessus du maximum, et <?php echo $retards; ?> commandes en retard retardent l’arrivée des produits attendus.</p>
                        </article>
                        <article class="scrolly__step">
                            <span class="scrolly__step-no">04 · Le mouvement</span>
                            <h2>Le stock bouge-t-il vraiment ?</h2>
                            <p>Sur 30 jours, le système a enregistré <strong><?php echo $totIn + $totOut; ?> mouvements</strong> : <?php echo $totIn; ?> entrées et <?php echo $totOut; ?> sorties. La rotation est de <?php echo e(number_format($rotation, 2, ',', ' ')); ?> et la couverture actuelle atteint <?php echo e(number_format($couverture, 1, ',', ' ')); ?> jours.</p>
                        </article>
                    </div>
                </section>

                <?php if (!empty($derniers)): ?>
                <section class="story-section reveal" aria-labelledby="derniers-titre">
                    <span class="story-kicker">Derniers mouvements</span>
                    <h2 class="story-heading" id="derniers-titre">Ce qui vient de bouger</h2>
                    <p class="story-lede">Les six derniers mouvements enregistrés dans le journal du stock.</p>
                    <div class="panel">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Produit</th>
                                        <th scope="col">Type</th>
                                        <th scope="col" class="num">Quantité</th>
                                        <th scope="col" class="num">Valeur</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($derniers as $m): ?>
                                        <tr>
                                            <td><span class="mono" style="font-size:12px;"><?php echo e(date('d/m/Y H:i', strtotime((string) ($m['date'] ?? 'now')))); ?></span></td>
                                            <td>
                                                <span class="cell-main"><?php echo e((string) $m['produit']); ?></span>
                                                <span class="cell-sub mono"><?php echo e((string) $m['sku']); ?></span>
                                            </td>
                                            <td>
                                                <span class="status-pill status-pill--<?php echo ($m['direction'] ?? '') === 'IN' ? 'ok' : 'warn'; ?>"><span class="dot"></span><?php echo e((string) $m['type']); ?></span>
                                            </td>
                                            <td class="num"><strong class="<?php echo ($m['direction'] ?? '') === 'IN' ? 'pos' : 'neg'; ?>" style="color: <?php echo ($m['direction'] ?? '') === 'IN' ? '#067647' : '#B42318'; ?>;"><?php echo ($m['direction'] ?? '') === 'IN' ? '+' : '−'; ?><?php echo e(qty((float) $m['quantite'])); ?></strong></td>
                                            <td class="num"><?php echo e(money((float) $m['valeur'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <section class="story-cta reveal" aria-labelledby="suite-titre">
                    <div>
                        <h2 id="suite-titre">Maintenant, agissez.</h2>
                        <p>Le récit est terminé. Le stock, lui, continue de vivre : ouvrez les manques pour ajuster les seuils, ou lancez un réapprovisionnement pour les références en rupture.</p>
                    </div>
                    <div class="story-cta__actions">
                        <a class="btn btn--primary" href="/stock#manque">Voir ce qui manque</a>
                        <a class="btn btn--secondary" href="/purchases">Réapprovisionner</a>
                        <a class="btn btn--ghost" href="/dashboard">Retour à l’accueil</a>
                    </div>
                </section>

            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/ui/narrative.js"></script>
</body>
</html>
