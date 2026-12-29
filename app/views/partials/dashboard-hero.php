<?php
/**
 * Accueil — héros du récit du stock.
 * Variables attendues (fournies par dashboard/index.php) :
 *   $story, $kpis, $prenom, $dateJour, $periode, $periodes, $can, $service...
 */
$story   = $story ?? [];
$sManque = $story['manque'] ?? [];
$sDort   = $story['dormant'] ?? [];
$sCout   = $story['cout'] ?? [];
$valeurStory   = (float) ($story['valeur'] ?? $kpis['stock_value'] ?? 0.0);
$valeurMillions = $valeurStory / 1000000;
?>
<section class="story-hero" aria-labelledby="accueil-titre">
    <div class="story-hero__copy">
        <span class="story-hero__eyebrow">Votre stock aujourd’hui · <?php echo e($dateJour); ?></span>
        <h1 class="story-hero__title" id="accueil-titre">Bonjour<?php echo $prenom !== '' ? ', ' . e($prenom) : ''; ?>,<br>voici votre stock <em>aujourd’hui</em>.</h1>
        <p class="story-hero__lede">Votre stock vaut <strong><?php echo e(money_compact($valeurStory, null, false)); ?> <?php echo e(currency_label()); ?></strong>. <?php echo (int) ($story['ruptures'] ?? 0); ?> référence(s) sont en rupture et <?php echo (int) ($story['sous_seuil'] ?? 0); ?> passent sous leur seuil. <?php echo (int) ($story['surstock'] ?? 0); ?> références dorment en surstock.</p>
        <div class="story-hero__stats">
            <div class="story-hero__stat">
                <b data-countup="<?php echo e(number_format($valeurMillions, 1, '.', '')); ?>" data-decimales="1" data-suffixe=" M"><?php echo e(number_format($valeurMillions, 1, ',', ' ')); ?> M</b>
                <span><?php echo e(currency_label()); ?> de valeur · <?php echo (int) ($story['references'] ?? 0); ?> réf. actives</span>
            </div>
            <div class="story-hero__stat">
                <b data-countup="<?php echo (int) ($story['ruptures'] ?? 0); ?>" data-duree="800"><?php echo (int) ($story['ruptures'] ?? 0); ?></b>
                <span>ruptures à traiter</span>
            </div>
            <div class="story-hero__stat">
                <b data-countup="<?php echo (int) ($story['sous_seuil'] ?? 0); ?>" data-duree="900"><?php echo (int) ($story['sous_seuil'] ?? 0); ?></b>
                <span>sous le seuil minimum</span>
            </div>
            <div class="story-hero__stat">
                <b data-countup="<?php echo e(number_format((float) ($story['taux_service'] ?? 0), 1, '.', '')); ?>" data-decimales="1" data-suffixe=" %"><?php echo e(percent((float) ($story['taux_service'] ?? 0))); ?></b>
                <span>taux de service</span>
            </div>
        </div>
        <div class="story-hero__actions">
            <a class="btn btn--primary btn--sm" href="/synthese">Lire le récit du stock</a>
            <a class="btn btn--secondary btn--sm" href="/stock">Voir le stock</a>
            <div class="segmented" role="group" aria-label="Période d’analyse">
                <?php foreach ($periodes as $j => $libelle): ?>
                    <a class="segmented__item<?php echo $periode === $j ? ' is-active' : ''; ?>" href="/dashboard?days=<?php echo (int) $j; ?>" <?php echo $periode === $j ? 'aria-current="true"' : ''; ?>><?php echo e($libelle); ?></a>
                <?php endforeach; ?>
            </div>
            <a class="btn btn--secondary btn--sm" href="/api/export/stock?format=csv" download>Exporter</a>
            <button class="btn btn--sm btn--ai" type="button" data-ai-briefing>Briefing IA du jour</button>
            <?php if ($can('sales.create')): ?>
                <a class="btn btn--primary btn--sm" href="/sales?new=1">Nouvelle vente</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="story-hero__stage" aria-hidden="true">
        <canvas class="story-hero__canvas" data-hero-3d></canvas>
        <div class="story-boxes">
            <div class="story-boxes__row"><span></span><span></span><span></span></div>
            <div class="story-boxes__shelf"></div>
            <div class="story-boxes__row"><span></span><span></span><span></span></div>
            <div class="story-boxes__shelf"></div>
        </div>
    </div>
</section>

<div class="story-ticker" aria-label="Chiffres clés du stock">
    <div class="story-ticker__track">
        <?php for ($copie = 0; $copie < 2; $copie++): ?>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo e(money_compact($valeurStory, null, false)); ?> <?php echo e(currency_label()); ?></b><em>valeur du stock</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo (int) ($story['ruptures'] ?? 0); ?></b><em>ruptures</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo (int) ($story['sous_seuil'] ?? 0); ?></b><em>sous seuil</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo (int) ($story['surstock'] ?? 0); ?></b><em>en surstock</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo (int) ($story['mouvements_14j'] ?? 0); ?></b><em>mouvements sur 14 jours</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo (int) ($story['commandes_retard'] ?? 0); ?></b><em>commandes en retard</em></span>
            <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo e(percent((float) ($story['taux_service'] ?? 0))); ?></b><em>taux de service</em></span>
        <?php endfor; ?>
    </div>
</div>

<div class="story-questions">
    <article class="story-card story-card--manque reveal">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui va manquer</h2><span class="story-card__no">01</span></div>
        <p class="story-card__question">Quelles références risquent de bloquer une vente cette semaine ?</p>
        <ul class="story-list">
            <?php foreach (array_slice($sManque, 0, 3) as $m): ?>
                <li>
                    <span class="story-list__main"><a href="/products/<?php echo (int) $m['id']; ?>"><b><?php echo e($m['nom']); ?></b></a><small><?php echo e($m['sku']); ?> · seuil <?php echo e(qty($m['seuil'])); ?></small></span>
                    <span class="story-list__meta"><span class="status-pill status-pill--<?php echo $m['rupture'] ? 'danger' : 'warn'; ?>"><span class="dot"></span><?php echo $m['rupture'] ? 'Rupture' : 'Sous seuil'; ?></span><small class="text-3">commander <?php echo (int) $m['a_commander']; ?></small></span>
                </li>
            <?php endforeach; ?>
            <?php if ($sManque === []): ?>
                <li><span class="story-list__main"><b>Aucun manque détecté</b><small>Toutes les références sont au-dessus de leur seuil.</small></span></li>
            <?php endif; ?>
        </ul>
        <div class="story-card__foot"><a class="btn btn--primary btn--sm" href="/stock#manque">Voir les manques</a></div>
    </article>
    <article class="story-card story-card--dort reveal" style="--delay: 80ms">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui dort</h2><span class="story-card__no">02</span></div>
        <p class="story-card__question">Quel capital est immobilisé dans des produits qui ne bougent plus ?</p>
        <div class="story-card__big"><span data-countup="<?php echo (int) ($sDort['nombre'] ?? 0); ?>" data-duree="900"><?php echo (int) ($sDort['nombre'] ?? 0); ?></span> <small>références sans mouvement depuis <?php echo (int) ($sDort['seuil_jours'] ?? 90); ?> jours</small></div>
        <p class="story-card__text"><strong><?php echo e(money((float) ($sDort['valeur'] ?? 0))); ?></strong> de stock endormi. Une partie peut être déstockée ou arrêtée en commande.</p>
        <?php if (!empty($sDort['liste'][0])): ?>
            <ul class="story-list">
                <?php foreach (array_slice($sDort['liste'], 0, 2) as $d): ?>
                    <li><span class="story-list__main"><a href="/products/<?php echo (int) $d['id']; ?>"><b><?php echo e($d['nom']); ?></b></a><small><?php echo e($d['sku']); ?></small></span><span class="story-list__meta"><small class="text-3"><?php echo e(money_compact($d['valeur'])); ?></small></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="story-card__foot"><a class="btn btn--secondary btn--sm" href="/stock#dort">Voir ce qui dort</a></div>
    </article>
    <article class="story-card story-card--coute reveal" style="--delay: 160ms">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui coûte</h2><span class="story-card__no">03</span></div>
        <p class="story-card__question">Combien coûtent le surstock et les retards fournisseurs ?</p>
        <div class="story-card__big"><span data-countup="<?php echo (int) ($sCout['en_retard'] ?? 0); ?>" data-duree="900"><?php echo (int) ($sCout['en_retard'] ?? 0); ?></span> <small>commandes en retard</small></div>
        <p class="story-card__text">Surstock : <?php echo (int) ($sCout['surstock_nombre'] ?? 0); ?> références au-dessus de leur maximum, soit <strong><?php echo e(money((float) ($sCout['valeur_excedent'] ?? 0))); ?></strong> au-delà du seuil haut.</p>
        <ul class="story-list">
            <li><span class="story-list__main"><b>Montant des commandes en retard</b><small>à relancer chez les fournisseurs</small></span><span class="story-list__meta"><small class="text-3"><?php echo e(money_compact((float) ($sCout['montant_retard'] ?? 0))); ?></small></span></li>
            <li><span class="story-list__main"><b>Couverture du stock</b><small><?php echo e(number_format((float) ($story['couverture'] ?? 0), 0, ',', ' ')); ?> jours de vente</small></span><span class="story-list__meta"><small class="text-3">rotation <?php echo e(number_format((float) ($story['rotation'] ?? 0), 2, ',', ' ')); ?></small></span></li>
        </ul>
        <div class="story-card__foot"><a class="btn btn--secondary btn--sm" href="/purchases">Préparer un achat</a></div>
    </article>
</div>

<div class="story-section reveal" style="margin-top: 8px">
    <span class="story-kicker">Vos indicateurs</span>
    <h2 class="story-heading">La situation en quatre chiffres</h2>
</div>
