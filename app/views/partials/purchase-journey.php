<?php
/**
 * Achats — bandeau du parcours de réapprovisionnement et priorités à commander.
 * Variables attendues : $parcours (StockStoryService::reappro()).
 */
$parcours  = $parcours ?? [];
$manque    = $parcours['manque'] ?? [];
$retards   = $parcours['retards'] ?? [];
$ouvertes  = (int) ($parcours['ouvertes'] ?? 0);
$recues    = (int) ($parcours['recues'] ?? 0);
$enRetard  = (int) ($parcours['en_retard'] ?? 0);
$aValider  = (int) ($parcours['demandes_a_valider'] ?? 0);
$ruptures  = (int) ($parcours['ruptures'] ?? 0);
$sousSeuil = (int) ($parcours['sous_seuil'] ?? 0);
$besoin    = $ruptures + $sousSeuil;
?>
<section class="story-section reveal" aria-labelledby="parcours-titre" style="margin-top: 0">
    <span class="story-kicker">Le parcours de réapprovisionnement</span>
    <h2 class="story-heading" id="parcours-titre">Du manque à la commande, sans détour.</h2>
    <p class="story-lede">Chaque produit sous son seuil devient une demande d’achat, puis une commande suivie jusqu’à la réception. Voici où en est chacun des quatre temps.</p>
    <div class="journey">
        <a class="journey__step journey__step--now" href="/stock#manque">
            <span class="journey__no">1 · Le besoin</span>
            <span class="journey__value"><?php echo $besoin; ?></span>
            <span class="journey__label"><?php echo $ruptures; ?> rupture(s) et <?php echo $sousSeuil; ?> sous le seuil à couvrir</span>
        </a>
        <a class="journey__step" href="/purchase-requests">
            <span class="journey__no">2 · La demande</span>
            <span class="journey__value"><?php echo $aValider; ?></span>
            <span class="journey__label">demande(s) d’achat en attente de validation</span>
        </a>
        <a class="journey__step" href="#commandes">
            <span class="journey__no">3 · La commande</span>
            <span class="journey__value"><?php echo $ouvertes; ?></span>
            <span class="journey__label">commande(s) ouvertes, dont <strong><?php echo $enRetard; ?></strong> en retard</span>
        </a>
        <a class="journey__step" href="/deliveries">
            <span class="journey__no">4 · La réception</span>
            <span class="journey__value"><?php echo $recues; ?></span>
            <span class="journey__label">commande(s) reçues : le stock se met à jour</span>
        </a>
    </div>
</section>

<?php if (!empty($manque) || !empty($retards)): ?>
<div class="story-questions" style="margin-bottom: 18px">
    <article class="story-card story-card--manque reveal" style="grid-column: span 2">
        <div class="story-card__head"><h3 class="story-card__title">À commander en priorité</h3><span class="story-card__no">BESOIN</span></div>
        <p class="story-card__question">Quantité suggérée à partir du stock disponible, du seuil et du maximum de la fiche produit.</p>
        <ul class="story-list">
            <?php foreach ($manque as $m): ?>
                <li>
                    <span class="story-list__main">
                        <a href="/products/<?php echo (int) $m['id']; ?>"><b><?php echo e($m['nom']); ?></b></a>
                        <small><?php echo e($m['sku']); ?> · <?php echo e(qty($m['disponible'])); ?> disponible(s) · seuil <?php echo e(qty($m['seuil'])); ?> · délai <?php echo (int) $m['delai_jours']; ?> j</small>
                    </span>
                    <span class="story-list__meta">
                        <span class="status-pill status-pill--<?php echo $m['rupture'] ? 'danger' : 'warn'; ?>"><span class="dot"></span><?php echo $m['rupture'] ? 'Rupture' : 'Sous seuil'; ?></span>
                        <small class="text-3">commander <?php echo (int) $m['a_commander']; ?></small>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </article>
    <article class="story-card story-card--coute reveal" style="--delay: 80ms">
        <div class="story-card__head"><h3 class="story-card__title">Retards fournisseurs</h3><span class="story-card__no"><?php echo $enRetard; ?></span></div>
        <p class="story-card__question">Commandes attendues avant aujourd’hui et toujours ouvertes.</p>
        <ul class="story-list">
            <?php foreach ($retards as $r): ?>
                <li>
                    <span class="story-list__main"><b><?php echo e((string) $r['reference']); ?></b><small><?php echo e((string) ($r['supplier_name'] ?? 'Fournisseur')); ?> · attendue le <?php echo e(date('d/m/Y', strtotime((string) $r['expected_date']))); ?></small></span>
                    <span class="story-list__meta"><span class="status-pill status-pill--warn"><span class="dot"></span>En retard</span><small class="text-3"><?php echo e(money_compact((float) $r['total_amount'])); ?></small></span>
                </li>
            <?php endforeach; ?>
            <?php if (empty($retards)): ?>
                <li><span class="story-list__main"><b>Aucun retard</b><small>Toutes les commandes ouvertes sont dans les délais.</small></span></li>
            <?php endif; ?>
        </ul>
    </article>
</div>
<?php endif; ?>
