<?php
/**
 * Page Stock — trois histoires : ce qui va manquer, ce qui dort, ce qui coûte.
 * Variables attendues : $recit (StockStoryService::stockPage()).
 */
$recit   = $recit ?? [];
$manque  = $recit['manque'] ?? [];
$dort    = $recit['dormant'] ?? [];
$cout    = $recit['cout'] ?? [];
$entrepotsRecit = $recit['entrepots'] ?? [];
$nbRuptures = 0;
foreach ($manque as $m) {
    if (!empty($m['rupture'])) {
        $nbRuptures++;
    }
}
?>
<div class="story-questions" aria-label="Lecture du stock">
    <article class="story-card story-card--manque reveal" id="manque">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui va manquer</h2><span class="story-card__no">01</span></div>
        <p class="story-card__question">Les références sous leur point de commande, avec la quantité à commander.</p>
        <ul class="story-list">
            <?php foreach (array_slice($manque, 0, 5) as $m): ?>
                <li>
                    <span class="story-list__main">
                        <a href="/products/<?php echo (int) $m['id']; ?>"><b><?php echo e($m['nom']); ?></b></a>
                        <small><?php echo e($m['sku']); ?> · <?php echo e(qty($m['disponible'])); ?> dispo · seuil <?php echo e(qty($m['seuil'])); ?></small>
                    </span>
                    <span class="story-list__meta">
                        <span class="status-pill status-pill--<?php echo $m['rupture'] ? 'danger' : 'warn'; ?>"><span class="dot"></span><?php echo $m['rupture'] ? 'Rupture' : 'Sous seuil'; ?></span>
                        <small class="text-3">commander <?php echo (int) $m['a_commander']; ?></small>
                    </span>
                </li>
            <?php endforeach; ?>
            <?php if ($manque === []): ?>
                <li><span class="story-list__main"><b>Aucun manque détecté</b><small>Toutes les références actives sont au-dessus de leur seuil.</small></span></li>
            <?php endif; ?>
        </ul>
        <?php if (!empty($manque)): ?>
            <div class="story-card__foot"><a class="btn btn--primary btn--sm" href="/purchases">Préparer les achats</a></div>
        <?php endif; ?>
    </article>

    <article class="story-card story-card--dort reveal" id="dort" style="--delay: 80ms">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui dort</h2><span class="story-card__no">02</span></div>
        <p class="story-card__question">Sans mouvement depuis <?php echo (int) ($dort['seuil_jours'] ?? 90); ?> jours : le capital immobilisé.</p>
        <div class="story-card__big"><span data-countup="<?php echo (int) ($dort['nombre'] ?? 0); ?>" data-duree="900"><?php echo (int) ($dort['nombre'] ?? 0); ?></span> <small>références endormies</small></div>
        <p class="story-card__text"><strong><?php echo e(money((float) ($dort['valeur'] ?? 0))); ?></strong> de valeur dort sur ces références.</p>
        <ul class="story-list">
            <?php foreach (array_slice($dort['liste'] ?? [], 0, 3) as $d): ?>
                <li>
                    <span class="story-list__main">
                        <a href="/products/<?php echo (int) $d['id']; ?>"><b><?php echo e($d['nom']); ?></b></a>
                        <small><?php echo e($d['sku']); ?> · <?php echo $d['dernier_mouvement'] ? 'dernier mouvement le ' . e(date('d/m/Y', strtotime($d['dernier_mouvement']))) : 'aucun mouvement enregistré'; ?></small>
                    </span>
                    <span class="story-list__meta"><small class="text-3"><?php echo e(money_compact($d['valeur'])); ?></small></span>
                </li>
            <?php endforeach; ?>
            <?php if (empty($dort['liste'])): ?>
                <li><span class="story-list__main"><b>Rien ne dort</b><small>Toutes les références ont bougé récemment.</small></span></li>
            <?php endif; ?>
        </ul>
    </article>

    <article class="story-card story-card--coute reveal" id="coute" style="--delay: 160ms">
        <div class="story-card__head"><h2 class="story-card__title">Ce qui coûte</h2><span class="story-card__no">03</span></div>
        <p class="story-card__question">Surstock et retards fournisseurs : ce que l'immobilisation fait perdre.</p>
        <div class="story-card__big"><span data-countup="<?php echo (int) ($cout['surstock_nombre'] ?? 0); ?>" data-duree="900"><?php echo (int) ($cout['surstock_nombre'] ?? 0); ?></span> <small>références en surstock</small></div>
        <p class="story-card__text"><strong><?php echo e(money((float) ($cout['valeur_excedent'] ?? 0))); ?></strong> au-delà du stock maximum, pour <?php echo e(money((float) ($cout['valeur_surstock'] ?? 0))); ?> de stock concerné.</p>
        <ul class="story-list">
            <li><span class="story-list__main"><b>Commandes fournisseurs en retard</b><small>montant engagé</small></span><span class="story-list__meta"><span class="status-pill status-pill--<?php echo (int) ($cout['en_retard'] ?? 0) > 0 ? 'warn' : 'ok'; ?>"><span class="dot"></span><?php echo (int) ($cout['en_retard'] ?? 0); ?></span><small class="text-3"><?php echo e(money_compact((float) ($cout['montant_retard'] ?? 0))); ?></small></span></li>
            <?php foreach (array_slice($cout['liste'] ?? [], 0, 2) as $s): ?>
                <li><span class="story-list__main"><a href="/products/<?php echo (int) $s['id']; ?>"><b><?php echo e($s['nom']); ?></b></a><small><?php echo e($s['sku']); ?> · <?php echo e(qty($s['quantite'])); ?> en stock pour un max de <?php echo e(qty($s['max_stock'])); ?></small></span><span class="story-list__meta"><small class="text-3">+<?php echo e(money_compact($s['valeur_excedent'])); ?></small></span></li>
            <?php endforeach; ?>
        </ul>
    </article>
</div>

<?php if (!empty($entrepotsRecit)): ?>
<div class="story-ticker" aria-label="Valeur du stock par entrepôt">
    <div class="story-ticker__track">
        <?php for ($copie = 0; $copie < 2; $copie++): ?>
            <?php foreach ($entrepotsRecit as $w): ?>
                <span class="story-ticker__item"<?php echo $copie === 1 ? ' aria-hidden="true"' : ''; ?>><b><?php echo e(money_compact((float) $w['valeur'])); ?></b><em><?php echo e($w['nom']); ?></em></span>
            <?php endforeach; ?>
        <?php endfor; ?>
    </div>
</div>
<?php endif; ?>
