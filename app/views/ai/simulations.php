<?php
/**
 * Simulation what-if — scénario de rupture, comparaison avant / après.
 *
 * Données servies par la route /ai/simulations.
 *   $simulations   lignes simulations + created_by_name (JSON decodé côté vue)
 *   $meta          pagination
 *   $categories ?? [{id, name}] pour restreindre le périmètre du scénario
 *   $peutExecuter  bool — POST /api/ai/simulate autorisé
 *
 * Les résultats d'un scénario ne sont pas calculés au rendu de la page : le
 * formulaire appelle l'API et affiche la comparaison renvoyée.
 */

$simulations   = $simulations ?? [];
$meta          = $meta ?? [];
$categories    = $categories ?? [];
$peutExecuter  = $peutExecuter ?? false;

$scenarios = [
    'DEMAND_CHANGE'       => "Variation de la demande",
    'SUPPLIER_DELAY'      => "Allongement des délais fournisseur",
    'WAREHOUSE_DOWN'      => "Capacité d'entrepôt perdue",
    'LEAD_TIME_CHANGE'    => "Variation globale des délais",
    'COST_CHANGE'         => "Variation des coûts d'achat",
    'STOCK_POLICY_CHANGE' => "Variation des seuils de stock (sécurité)",
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Simulation what-if — StockMind AI</title>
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
        .sim-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr)); gap: var(--sp-12); align-items: end; }
        .sim-form__actions { display: flex; gap: var(--sp-8); align-items: center; }
        .sim-compare-bar { display: flex; flex-wrap: wrap; gap: var(--sp-12); align-items: center; justify-content: space-between; padding: var(--sp-10) var(--sp-12); border: 1px solid var(--border-1); border-top: 0; background-color: var(--surface-2); }
        .sim-compare-bar .page-head__hint { margin: 0; }
    </style>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Simulation what-if'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Simulation what-if</h1>
                    <span class="page-head__hint">Mesure l'impact d'un scénario sur les ruptures, la valeur du stock et le chiffre d'affaires exposé</span>
                </div>

                <div class="alert alert--neutral" id="sim-feedback" hidden style="margin-bottom: var(--sp-12);"></div>

                <section class="section" aria-label="Scénario">
                    <div class="section__header"><h2 class="section__title">Scénario</h2></div>
                    <form class="sim-form" id="sim-form">
                        <div class="field">
                            <label class="field__label" for="sim-scenario">Type de scénario</label>
                            <select class="input" id="sim-scenario" name="scenario">
                                <?php foreach ($scenarios as $code => $libelle): ?>
                                    <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($libelle); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="sim-magnitude">Ampleur (%)</label>
                            <input class="input" type="number" id="sim-magnitude" name="magnitude" value="20" min="1" max="500" step="1">
                        </div>
                        <div class="field">
                            <label class="field__label" for="sim-category">Périmètre — catégorie</label>
                            <select class="input" id="sim-category" name="category_id">
                                <option value="">Toutes les catégories</option>
                                <?php foreach ($categories as $categorie): ?>
                                    <option value="<?php echo (int) $categorie['id']; ?>"><?php echo htmlspecialchars((string) $categorie['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="sim-name">Nom de la simulation</label>
                            <input class="input" type="text" id="sim-name" name="name" maxlength="190" placeholder="Ex. Rupture fournisseur principal">
                        </div>
                        <div class="sim-form__actions">
                            <?php if ($peutExecuter): ?>
                                <label class="checkbox">
                                    <input type="checkbox" id="sim-persist" name="persist" checked>
                                    <span class="checkbox__text">Enregistrer</span>
                                </label>
                                <button class="btn btn--primary" type="submit" id="sim-run">Lancer la simulation</button>
                            <?php else: ?>
                                <span class="page-head__hint">Permission ai.simulation_run requise pour lancer un calcul.</span>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>

                <section class="section" id="sim-results" aria-label="Résultats du scénario" hidden style="margin-top: var(--sp-16);">
                    <div class="section__header"><h2 class="section__title">Résultats</h2></div>
                    <div class="chips" id="sim-chips"></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Indicateur</th><th scope="col">Avant</th><th scope="col">Après</th><th scope="col">Écart</th></tr>
                            </thead>
                            <tbody id="sim-compare"></tbody>
                        </table>
                    </div>
                    <div class="ai-note" id="sim-advice" style="margin-top: var(--sp-12);"></div>
                    <div class="section__header" style="margin-top: var(--sp-16);"><h2 class="section__title">Produits les plus exposés</h2></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Produit</th><th scope="col">Impact</th><th scope="col">Qté manquante</th><th scope="col">Surcoût estimé</th><th scope="col">CA exposé</th><th scope="col">Couverture avant → après</th></tr>
                            </thead>
                            <tbody id="sim-detail"></tbody>
                        </table>
                    </div>
                </section>

                <section class="section" aria-label="Simulations enregistrées" style="margin-top: var(--sp-16);">
                    <div class="section__header"><h2 class="section__title">Simulations enregistrées</h2></div>
                    <?php if (empty($simulations)): ?>
                        <div class="table-wrap"><div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune simulation enregistrée.<?php echo $peutExecuter ? ' Cochez « Enregistrer » puis lancez un scénario.' : ''; ?></p></div></div>
                    <?php else: ?>
                        <form method="get" action="/ai/simulations/compare" id="compare-form">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col"><span class="visually-hidden">Sélection</span></th>
                                        <th scope="col">Référence</th>
                                        <th scope="col">Nom</th>
                                        <th scope="col">Scénario</th>
                                        <th scope="col">Score de risque</th>
                                        <th scope="col">Lancée par</th>
                                        <th scope="col">Le</th>
                                        <th scope="col">Indicateurs</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($simulations as $s): ?>
                                        <?php
                                        $resultat    = json_decode((string) ($s['results'] ?? ''), true);
                                        $resultat    = is_array($resultat) ? $resultat : [];
                                        // Anciennes lignes : les indicateurs étaient stockés à la racine.
                                        $indicateurs = (array) ($resultat['indicateurs'] ?? (isset($resultat['ruptures_avant']) ? $resultat : []));
                                        $risque      = (float) ($s['risk_score'] ?? 0);
                                        $sevRisque   = $risque > 25 ? 'danger' : ($risque > 12 ? 'warn' : 'ok');
                                        ?>
                                        <tr>
                                            <td><input type="checkbox" class="sim-select" name="ids[]" value="<?php echo (int) $s['id']; ?>" aria-label="Sélectionner la simulation <?php echo htmlspecialchars((string) ($s['reference'] ?? '')); ?>"></td>
                                            <td class="mono"><?php echo htmlspecialchars((string) ($s['reference'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($s['name'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars($scenarios[$s['scenario_type'] ?? ''] ?? (string) ($s['scenario_type'] ?? '—')); ?></td>
                                            <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevRisque); ?>"><span class="dot"></span><?php echo percent($risque); ?></span></td>
                                            <td><?php echo htmlspecialchars((string) ($s['created_by_name'] ?? '—')); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($s['run_at'] ?? $s['created_at'] ?? '—')); ?></td>
                                            <td>
                                                <?php if ($indicateurs === []): ?>
                                                    —
                                                <?php else: ?>
                                                    <details>
                                                        <summary>Voir (<?php echo count($indicateurs); ?>)</summary>
                                                        <ul style="margin: var(--sp-8) 0 0; padding-left: var(--sp-16); font-size: var(--fs-12);">
                                                            <?php foreach ($indicateurs as $cle => $valeur): ?>
                                                                <li><?php echo htmlspecialchars((string) $cle); ?> : <span class="num"><?php echo htmlspecialchars(is_scalar($valeur) ? (string) $valeur : json_encode($valeur, JSON_UNESCAPED_UNICODE)); ?></span></li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    </details>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="sim-compare-bar">
                            <span class="page-head__hint" id="compare-count">0 scénario sélectionné</span>
                            <button class="btn btn--sm btn--primary" type="submit" id="compare-submit" disabled>Comparer la sélection (2 à 4)</button>
                        </div>
                        </form>
                        <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                            <div class="pagination">
                                <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                                <div class="pagination__nav">
                                    <a class="btn btn--sm btn--secondary" href="/ai/simulations?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                                    <a class="btn btn--sm btn--primary" href="/ai/simulations?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
                                </div>
                            </div>
                        <?php endif; ?>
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
    import { money, qty, percent, decimal } from '/assets/js/core/format.js';

    initTheme();

    // --- Sélection des scénarios à comparer (2 à 4) ---------------------
    const cases          = Array.from(document.querySelectorAll('.sim-select'));
    const compteur       = document.getElementById('compare-count');
    const boutonComparer = document.getElementById('compare-submit');

    const majSelection = () => {
        const coches = cases.filter((c) => c.checked).length;
        if (compteur) {
            compteur.textContent = coches + ' scénario' + (coches > 1 ? 's' : '') + ' sélectionné' + (coches > 1 ? 's' : '');
        }
        if (boutonComparer) {
            boutonComparer.disabled = coches < 2 || coches > 4;
            boutonComparer.title = coches > 4
                ? 'Quatre scénarios au maximum'
                : (coches < 2 ? 'Sélectionnez au moins deux scénarios' : '');
        }
    };

    cases.forEach((c) => c.addEventListener('change', () => {
        // Au-delà de quatre, la dernière case cochée est refusée explicitement :
        // décocher silencieusement un autre choix surprendrait l'utilisateur.
        if (cases.filter((x) => x.checked).length > 4) {
            c.checked = false;
        }
        majSelection();
    }));
    majSelection();

    const formulaire = document.getElementById('sim-form');
    const bouton     = document.getElementById('sim-run');
    const retours    = document.getElementById('sim-feedback');

    const message = (texte, variante) => {
        if (!retours) return;
        retours.hidden = false;
        retours.className = 'alert alert--' + (variante === 'ok' ? 'success' : 'danger');
        retours.textContent = texte;
    };

    /** Ligne de tableau construite en DOM : aucune donnée serveur n'est injectée
     *  en HTML, donc pas de surface XSS. */
    const ligne = (valeurs, classes = []) => {
        const tr = document.createElement('tr');
        valeurs.forEach((valeur, index) => {
            const td = document.createElement('td');
            if (classes[index]) td.className = classes[index];
            td.textContent = valeur;
            tr.appendChild(td);
        });
        return tr;
    };

    const impactLibelle = {
        NOUVELLE_RUPTURE: ['Nouvelle rupture', 'danger'],
        AGGRAVATION: ['Aggravation', 'danger'],
        AMELIORATION: ['Amélioration', 'ok'],
        STABLE: ['Stable', 'info'],
    };

    const afficher = (resultat) => {
        const ind = resultat.indicateurs || {};

        const chips = document.getElementById('sim-chips');
        chips.replaceChildren();
        [
            ['Produits analysés', String(ind.produits_analyses ?? 0)],
            ['Ruptures supplémentaires', String(ind.ruptures_supplementaires ?? 0)],
            ['Surcoût d\'achat estimé', money(ind.surcout_achat_estime || 0)],
            ['Chiffre d\'affaires exposé', money(ind.chiffre_affaires_risque || 0)],
            // `percent()` attend un ratio : le score de risque arrive déjà en %.
            ['Score de risque', percent((Number(ind.score_risque) || 0) / 100)],
        ].forEach(([label, valeur]) => {
            const chip = document.createElement('div');
            chip.className = 'chip';
            const l = document.createElement('span');
            l.className = 'chip__label';
            l.textContent = label;
            const v = document.createElement('span');
            v.className = 'chip__value';
            v.textContent = valeur;
            chip.append(l, v);
            chips.appendChild(chip);
        });

        const comparaisons = [
            ['Ruptures de stock', ind.ruptures_avant ?? 0, ind.ruptures_apres ?? 0, (v) => String(v)],
            ['Produits en surstock', ind.surstock_avant ?? 0, ind.surstock_apres ?? 0, (v) => String(v)],
            ['Valeur du stock', ind.valeur_stock_avant ?? 0, ind.valeur_stock_apres ?? 0, (v) => money(v)],
        ];
        const corps = document.getElementById('sim-compare');
        corps.replaceChildren();
        comparaisons.forEach(([label, avant, apres, format]) => {
            const ecart = Number(apres) - Number(avant);
            const signe = ecart > 0 ? '+' : (ecart < 0 ? '−' : '');
            corps.appendChild(ligne([
                label,
                format(avant),
                format(apres),
                signe + format(Math.abs(ecart)),
            ], ['', 'num', 'num', 'num']));
        });

        document.getElementById('sim-advice').textContent = resultat.recommandation || '';

        const detail = document.getElementById('sim-detail');
        detail.replaceChildren();
        (resultat.detail || []).forEach((l) => {
            const [libelle, severite] = impactLibelle[l.impact] || [l.impact || '—', 'info'];
            const tr = document.createElement('tr');
            const tdProduit = document.createElement('td');
            tdProduit.textContent = `${l.name} — ${l.sku}`;
            const tdImpact = document.createElement('td');
            const pill = document.createElement('span');
            pill.className = 'status-pill status-pill--' + severite;
            const dot = document.createElement('span');
            dot.className = 'dot';
            pill.append(dot, document.createTextNode(libelle));
            tdImpact.appendChild(pill);
            const tdQte = document.createElement('td');
            tdQte.className = 'num';
            tdQte.textContent = qty(l.qte_manquante || 0);
            const tdCout = document.createElement('td');
            tdCout.className = 'num';
            tdCout.textContent = money(l.surcout_estime || 0);
            const tdCa = document.createElement('td');
            tdCa.className = 'num';
            tdCa.textContent = money(l.ca_en_risque || 0);
            const tdCouv = document.createElement('td');
            tdCouv.className = 'num';
            tdCouv.textContent = `${decimal(l.couverture_avant)} j → ${decimal(l.couverture_apres)} j`;
            tr.append(tdProduit, tdImpact, tdQte, tdCout, tdCa, tdCouv);
            detail.appendChild(tr);
        });
        if ((resultat.detail || []).length === 0) {
            detail.appendChild(ligne(['Aucun produit exposé sur ce périmètre.', '', '', '', '', '']));
        }

        document.getElementById('sim-results').hidden = false;
    };

    formulaire?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        if (!bouton) return;

        const categorie = document.getElementById('sim-category').value;
        const corpsRequete = {
            parameters: {
                scenario: document.getElementById('sim-scenario').value,
                magnitude: Number(document.getElementById('sim-magnitude').value || 0),
            },
            scope: categorie !== '' ? { category_id: Number(categorie) } : {},
            persist: document.getElementById('sim-persist').checked ? 1 : 0,
            name: document.getElementById('sim-name').value || undefined,
        };

        bouton.disabled = true;
        message('Simulation en cours…', 'ok');
        try {
            const res = await fetch('/api/ai/simulate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(corpsRequete),
            });
            const data = await res.json().catch(() => null);
            if (res.ok && data && data.data) {
                afficher(data.data);
                message(data.message || 'Simulation calculée.', 'ok');
                if (corpsRequete.persist) window.setTimeout(() => window.location.reload(), 1200);
            } else {
                message(data?.error?.message || 'La simulation a échoué (HTTP ' + res.status + ').', 'error');
            }
        } catch {
            message('La simulation a échoué : réseau indisponible.', 'error');
        } finally {
            bouton.disabled = false;
        }
    });
</script>
</body>
</html>

