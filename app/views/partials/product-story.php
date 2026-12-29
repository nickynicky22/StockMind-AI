<?php
/**
 * Fiche produit — récit du stock d'une référence.
 * Variables attendues : $recit (StockStoryService::produit()), $product.
 */
$recit      = $recit ?? [];
$stock      = $recit['stock'] ?? [];
$dispo      = (float) ($recit['disponible'] ?? 0);
$seuil      = (float) ($recit['reorder_point'] ?? 0);
$max        = (float) ($recit['max_stock'] ?? 0);
$etat       = (string) ($recit['etat'] ?? 'disponible');
$etats      = [
    'rupture'    => ['danger', 'Rupture', 'Stock épuisé : aucune unité disponible.'],
    'sous_seuil' => ['warn', 'Sous le seuil', 'Le stock disponible est sous le point de commande.'],
    'surstock'   => ['info', 'Surstock', 'Le stock dépasse le maximum recommandé.'],
    'disponible' => ['ok', 'Disponible', 'Le stock est au-dessus du point de commande.'],
];
[$etatSeverite, $etatLibelle, $etatPhrase] = $etats[$etat] ?? $etats['disponible'];
$gauge = $max > 0 ? min(100, max(0, ($dispo / $max) * 100)) : ($seuil > 0 ? min(100, max(0, ($dispo / $seuil) * 100)) : 0);
$gaugeClasse = $etat === 'rupture' || $etat === 'sous_seuil' ? 'product-gauge--danger' : ($etat === 'surstock' ? '' : 'product-gauge--ok');
$prixVente = (float) ($product['selling_price'] ?? 0);
$couverture = $recit['couverture_jours'] ?? null;
$mouvements = $recit['mouvements'] ?? [];
$entrepots  = $recit['entrepots'] ?? [];
$libellesType = [
    'RECEIPT' => 'Réception', 'SALE' => 'Vente', 'SHIPMENT' => 'Expédition',
    'ADJUSTMENT' => 'Ajustement', 'TRANSFER' => 'Transfert', 'RETURN' => 'Retour',
    'PRODUCTION' => 'Production', 'INVENTORY' => 'Inventaire', 'SCRAP' => 'Rebut',
];
?>
<section class="story-head" aria-labelledby="produit-titre" style="margin-bottom: 16px">
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; margin-bottom:14px">
        <div>
            <span class="story-kicker"><?php echo e((string) ($product['sku'] ?? '')); ?> · Fiche produit</span>
            <h1 class="story-heading" id="produit-titre" style="margin-bottom:4px"><?php echo e((string) ($product['name'] ?? 'Produit')); ?></h1>
            <p class="story-lede" style="margin-bottom:0">Ce que dit son stock aujourd’hui : disponibilité, seuil, valeur et derniers mouvements.</p>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center">
            <span class="status-pill status-pill--<?php echo e($etatSeverite); ?>"><span class="dot"></span><?php echo e($etatLibelle); ?></span>
            <?php if ((int) ($recit['a_commander'] ?? 0) > 0): ?>
                <a class="btn btn--primary btn--sm" href="/purchases">Commander <?php echo (int) $recit['a_commander']; ?></a>
            <?php endif; ?>
            <a class="btn btn--secondary btn--sm" href="/products">← Retour à la liste</a>
        </div>
    </div>

    <div class="product-story">
        <div class="product-story__card reveal">
            <div class="product-story__head">
                <div>
                    <span class="story-kicker">Ce que dit son stock</span>
                    <div class="product-story__sku"><?php echo e((string) ($product['sku'] ?? '')); ?></div>
                </div>
                <span class="status-pill status-pill--<?php echo e($etatSeverite); ?>"><span class="dot"></span><?php echo e($etatLibelle); ?></span>
            </div>
            <div class="product-story__qty">
                <b data-countup="<?php echo e(number_format($dispo, 1, '.', '')); ?>" data-decimales="1"><?php echo e(qty($dispo)); ?></b>
                <span>unité(s) disponible(s) — <?php echo e($etatPhrase); ?></span>
            </div>
            <div class="product-gauge <?php echo e($gaugeClasse); ?>" role="img" aria-label="Disponible <?php echo e(qty($dispo)); ?> sur un maximum de <?php echo e(qty($max)); ?>">
                <i style="--jauge: <?php echo e(number_format($gauge, 1, '.', '')); ?>%"></i>
            </div>
            <div class="product-gauge__scale">
                <span>0</span>
                <span>Seuil de commande : <?php echo e(qty($seuil)); ?></span>
                <span>Max : <?php echo e(qty($max)); ?></span>
            </div>
            <div class="product-story__facts">
                <div class="fact"><small>Valeur en stock</small><b><?php echo e(money((float) ($recit['valeur'] ?? 0))); ?></b><span>au coût moyen</span></div>
                <div class="fact"><small>Prix de vente</small><b><?php echo e(money($prixVente)); ?></b><span>par unité</span></div>
                <div class="fact"><small>Couverture</small><b><?php echo $couverture !== null ? e(number_format((float) $couverture, 0, ',', ' ')) . ' j' : '—'; ?></b><span><?php echo $couverture !== null ? 'au rythme des sorties' : 'aucune sortie sur 30 jours'; ?></span></div>
                <div class="fact"><small>Réservé</small><b><?php echo e(qty((float) ($stock['qty_reserved'] ?? 0))); ?></b><span>engagé sur commandes</span></div>
                <div class="fact"><small>Sorties 30 jours</small><b><?php echo e(qty((float) ($recit['sorties_30j'] ?? 0))); ?></b><span>unités sorties</span></div>
                <div class="fact"><small>À commander</small><b><?php echo (int) ($recit['a_commander'] ?? 0); ?></b><span><?php echo (int) ($recit['a_commander'] ?? 0) > 0 ? 'pour revenir au seuil haut' : 'stock suffisant'; ?></span></div>
            </div>
        </div>

        <div class="product-story__card reveal" style="--delay: 80ms">
            <span class="story-kicker">Derniers mouvements</span>
            <?php if ($mouvements === []): ?>
                <p class="story-card__text" style="margin-top:10px">Aucun mouvement enregistré pour cette référence. Le stock n’a pas encore bougé.</p>
            <?php else: ?>
                <ul class="story-timeline">
                    <?php foreach ($mouvements as $m): ?>
                        <?php
                        $type = $libellesType[(string) $m['movement_type']] ?? ucfirst(strtolower(str_replace('_', ' ', (string) $m['movement_type'])));
                        $entree = (string) $m['direction'] === 'IN';
                        ?>
                        <li>
                            <time datetime="<?php echo e((string) $m['performed_at']); ?>"><?php echo e(date('d/m/Y', strtotime((string) $m['performed_at']))); ?></time>
                            <span><strong><?php echo e($type); ?></strong><?php if (!empty($m['reference'])): ?> <span class="text-3">· <?php echo e((string) $m['reference']); ?></span><?php endif; ?></span>
                            <span class="<?php echo $entree ? 'pos' : 'neg'; ?>"><?php echo $entree ? '+' : '−'; ?><?php echo e(qty((float) $m['quantity'])); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (!empty($entrepots)): ?>
                <span class="story-kicker" style="display:block; margin-top:16px">Répartition par entrepôt</span>
                <ul class="story-list">
                    <?php foreach ($entrepots as $w): ?>
                        <li>
                            <span class="story-list__main"><b><?php echo e((string) $w['name']); ?></b><small><?php echo e(qty((float) $w['qty_available'])); ?> unité(s) disponible(s)</small></span>
                            <span class="story-list__meta"><small class="text-3"><?php echo e(money_compact((float) $w['valeur'])); ?></small></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</section>
