<?php
/**
 * Anomalie — fiche détaillée et cycle d'investigation.
 *
 * Données servies par la route GET /anomalies/{id} :
 *   $anomalie        ligne a.* enrichie (produit, entrepôt, fournisseur, enquêteur)
 *   $stock           disponibilité du produit par entrepôt (v_stock_availability)
 *   $mouvements      derniers mouvements de stock du produit
 *   $historique      journal d'audit de l'anomalie (Audit::history)
 *   $transitions     statuts autorisés depuis le statut courant
 *   $peutInvestiguer bool — permission ai.anomaly_investigate
 *   $message         éventuel message (anomalie introuvable)
 *
 * Le formulaire appelle POST /api/ai/anomalies/{id}/status : c'est la seule
 * voie de changement de statut, avec commentaire obligatoire. Les transitions
 * interdites ne sont même pas proposées.
 */

$anomalie        = $anomalie ?? null;
$stock           = $stock ?? [];
$mouvements      = $mouvements ?? [];
$historique      = $historique ?? [];
$transitions     = $transitions ?? [];
$peutInvestiguer = $peutInvestiguer ?? false;
$message         = $message ?? null;

$statuts = [
    'NEW'            => ['info', 'Nouvelle'],
    'CONFIRMED'      => ['warn', 'Analysée'],
    'INVESTIGATING'  => ['warn', 'En investigation'],
    'RESOLVED'       => ['ok', 'Résolue'],
    'FALSE_POSITIVE' => ['neutral', 'Rejetée'],
    'IGNORED'        => ['neutral', 'Ignorée'],
];

$libelleTransition = [
    'CONFIRMED'      => 'Marquer comme analysée',
    'INVESTIGATING'  => 'Ouvrir une investigation',
    'RESOLVED'       => 'Clore comme résolue',
    'FALSE_POSITIVE' => 'Rejeter (faux positif)',
    'IGNORED'        => 'Ignorer',
];

$severites = ['CRITICAL' => ['danger', 'Critique'], 'HIGH' => ['danger', 'Haute'], 'MEDIUM' => ['warn', 'Moyenne'], 'LOW' => ['info', 'Basse'], 'INFO' => ['neutral', 'Info']];

$statutCourant = (string) ($anomalie['status'] ?? '');
$etapes        = [
    'NEW'           => 'Nouvelle',
    'CONFIRMED'     => 'Analysée',
    'INVESTIGATING' => 'Investigation',
    'RESOLVED'      => 'Résolue / rejetée',
];
$positionEtape = match ($statutCourant) {
    'NEW'           => 0,
    'CONFIRMED'     => 1,
    'INVESTIGATING' => 2,
    default         => 3,
};

[$sevStatut, $libStatut] = $statuts[$statutCourant] ?? ['neutral', $statutCourant !== '' ? $statutCourant : '—'];
[$sevSeverite, $libSeverite] = $severites[$anomalie['severity'] ?? ''] ?? ['neutral', (string) ($anomalie['severity'] ?? '—')];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anomalie <?php echo htmlspecialchars((string) ($anomalie['reference'] ?? '')); ?> — StockMind AI</title>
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
        .anomaly-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: var(--sp-16); }
        .anomaly-card { border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); padding: var(--sp-16); }
        .anomaly-card__title { font-size: var(--fs-15); font-weight: var(--fw-semibold); margin-bottom: var(--sp-12); }
        .anomaly-dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--sp-10); margin: 0; }
        .anomaly-dl dt { font-size: var(--fs-11); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-3); }
        .anomaly-dl dd { margin: var(--sp-2) 0 0; font-size: var(--fs-13); color: var(--text-1); }
        .steps { display: flex; flex-wrap: wrap; gap: var(--sp-8); list-style: none; padding: 0; margin: 0 0 var(--sp-16); }
        .step { display: flex; align-items: center; gap: var(--sp-8); padding: var(--sp-8) var(--sp-12); border: 1px solid var(--border-1); border-radius: var(--r-full); font-size: var(--fs-12); color: var(--text-3); background-color: var(--surface-1); }
        .step--done { border-color: var(--state-success-bd, var(--border-1)); color: var(--state-success); }
        .step--current { border-color: var(--text-link); color: var(--text-link); font-weight: var(--fw-semibold); }
        .step__index { display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; border-radius: 50%; background-color: var(--surface-3); font-size: var(--fs-11); }
        .notes { white-space: pre-wrap; font-family: var(--font-mono, monospace); font-size: var(--fs-12); line-height: var(--lh-normal); background-color: var(--surface-2); border: 1px solid var(--border-subtle); border-radius: var(--r-md); padding: var(--sp-12); margin: 0; max-height: 260px; overflow: auto; }
        .history-comment { color: var(--text-2); font-size: var(--fs-12); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = "Anomalie " . (string) ($anomalie['reference'] ?? ''); include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Fiche d'anomalie</h1>
                    <a class="btn btn--sm btn--ghost" href="/anomalies">← Retour à la liste</a>
                </div>

                <?php if ($anomalie === null): ?>
                    <div class="alert alert--danger"><?php echo htmlspecialchars((string) ($message ?? 'Anomalie introuvable.')); ?></div>
                <?php else: ?>
                    <div class="page-head" style="margin-bottom: var(--sp-12);">
                        <div>
                            <div class="mono text-3"><?php echo htmlspecialchars((string) $anomalie['reference']); ?></div>
                            <h2 style="margin: var(--sp-4) 0 0;"><?php echo htmlspecialchars((string) $anomalie['title']); ?></h2>
                        </div>
                        <div style="display: flex; gap: var(--sp-8); flex-wrap: wrap;">
                            <span class="status-pill status-pill--<?php echo htmlspecialchars($sevSeverite); ?>"><span class="dot"></span><?php echo htmlspecialchars($libSeverite); ?></span>
                            <span class="status-pill status-pill--<?php echo htmlspecialchars($sevStatut); ?>"><span class="dot"></span><?php echo htmlspecialchars($libStatut); ?></span>
                        </div>
                    </div>

                    <ol class="steps" aria-label="Cycle d'investigation">
                        <?php $i = 0; foreach ($etapes as $code => $libelle): ?>
                            <?php
                            $classe = 'step';
                            if ($i < $positionEtape) {
                                $classe .= ' step--done';
                            } elseif ($i === $positionEtape) {
                                $classe .= ' step--current';
                            }
                            ?>
                            <li class="<?php echo $classe; ?>"><span class="step__index"><?php echo $i + 1; ?></span><?php echo htmlspecialchars($libelle); ?></li>
                            <?php $i++; endforeach; ?>
                    </ol>

                    <div class="alert alert--neutral" id="anomaly-feedback" hidden style="margin-bottom: var(--sp-12);"></div>

                    <div class="anomaly-grid">
                        <section class="anomaly-card" aria-label="Caractéristiques de l'anomalie">
                            <h3 class="anomaly-card__title">Détection</h3>
                            <dl class="anomaly-dl">
                                <div><dt>Type</dt><dd><?php echo htmlspecialchars((string) ($anomalie['anomaly_type'] ?? '—')); ?></dd></div>
                                <div><dt>Méthode</dt><dd><?php echo htmlspecialchars((string) ($anomalie['method'] ?? '—')); ?></dd></div>
                                <div><dt>Détectée le</dt><dd><?php echo htmlspecialchars((string) ($anomalie['detected_at'] ?? '—')); ?></dd></div>
                                <div><dt>Fenêtre</dt><dd><?php echo htmlspecialchars((string) ($anomalie['detection_window_start'] ?? '—')); ?> → <?php echo htmlspecialchars((string) ($anomalie['detection_window_end'] ?? '—')); ?></dd></div>
                                <div><dt>Valeur observée</dt><dd class="num"><?php echo htmlspecialchars((string) ($anomalie['detected_value'] ?? '—')); ?></dd></div>
                                <div><dt>Valeur attendue</dt><dd class="num"><?php echo htmlspecialchars((string) ($anomalie['expected_value'] ?? '—')); ?></dd></div>
                                <div><dt>Écart</dt><dd class="num"><?php echo $anomalie['deviation_pct'] !== null ? htmlspecialchars(percent((float) $anomalie['deviation_pct'] / 100)) : '—'; ?></dd></div>
                                <div><dt>Score z</dt><dd class="num"><?php echo $anomalie['z_score'] !== null ? htmlspecialchars(number_format((float) $anomalie['z_score'], 2, ',', ' ')) : '—'; ?></dd></div>
                                <div><dt>Confiance</dt><dd class="num"><?php echo $anomalie['confidence'] !== null ? htmlspecialchars(percent((float) $anomalie['confidence'] / 100)) : '—'; ?></dd></div>
                            </dl>
                            <?php if (!empty($anomalie['description'])): ?>
                                <p class="text-2" style="margin-top: var(--sp-12); font-size: var(--fs-13);"><?php echo htmlspecialchars((string) $anomalie['description']); ?></p>
                            <?php endif; ?>
                        </section>

                        <section class="anomaly-card" aria-label="Contexte du produit">
                            <h3 class="anomaly-card__title">Produit concerné</h3>
                            <?php if (empty($anomalie['product_id'])): ?>
                                <p class="empty-state">Anomalie non rattachée à un produit (portée globale).</p>
                            <?php else: ?>
                                <dl class="anomaly-dl">
                                    <div><dt>SKU</dt><dd class="mono"><?php echo htmlspecialchars((string) ($anomalie['sku'] ?? '—')); ?></dd></div>
                                    <div><dt>Nom</dt><dd><?php echo htmlspecialchars((string) ($anomalie['product_name'] ?? '—')); ?></dd></div>
                                    <div><dt>Entrepôt</dt><dd><?php echo htmlspecialchars((string) ($anomalie['warehouse_name'] ?? 'Tous')); ?></dd></div>
                                    <div><dt>Fournisseur</dt><dd><?php echo htmlspecialchars((string) ($anomalie['supplier_name'] ?? '—')); ?></dd></div>
                                </dl>
                                <?php if ($stock === []): ?>
                                    <p class="empty-state" style="margin-top: var(--sp-12);">Aucun stock enregistré pour ce produit.</p>
                                <?php else: ?>
                                    <div class="table-wrap" style="margin-top: var(--sp-12);">
                                        <table class="table">
                                            <thead><tr><th scope="col">Entrepôt</th><th scope="col">Physique</th><th scope="col">Réservé</th><th scope="col">Bloqué</th><th scope="col">Disponible</th><th scope="col">En transit</th></tr></thead>
                                            <tbody>
                                                <?php foreach ($stock as $ligne): ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars((string) ($ligne['warehouse_name'] ?? '—')); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qty_on_hand'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qty_reserved'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qty_blocked'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qty_available'] ?? 0))); ?></td>
                                                        <td class="num"><?php echo htmlspecialchars(qty((float) ($ligne['qty_in_transit'] ?? 0))); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </section>

                        <?php if ($mouvements !== []): ?>
                            <section class="anomaly-card" aria-label="Derniers mouvements du produit">
                                <h3 class="anomaly-card__title">Derniers mouvements</h3>
                                <div class="table-wrap">
                                    <table class="table">
                                        <thead><tr><th scope="col">Référence</th><th scope="col">Type</th><th scope="col">Quantité</th><th scope="col">Opérateur</th><th scope="col">Date</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($mouvements as $m): ?>
                                                <tr>
                                                    <td class="mono"><?php echo htmlspecialchars((string) ($m['reference'] ?? '—')); ?></td>
                                                    <td><?php echo htmlspecialchars((string) ($m['movement_type'] ?? '—')); ?></td>
                                                    <td class="num"><?php echo htmlspecialchars(qty((float) ($m['quantity'] ?? 0))); ?></td>
                                                    <td><?php echo htmlspecialchars((string) ($m['username'] ?? '—')); ?></td>
                                                    <td><?php echo htmlspecialchars((string) ($m['performed_at'] ?? '—')); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        <?php endif; ?>

                        <section class="anomaly-card" aria-label="Investigation">
                            <h3 class="anomaly-card__title">Investigation</h3>
                            <dl class="anomaly-dl">
                                <div><dt>Enquêteur</dt><dd><?php echo htmlspecialchars((string) ($anomalie['investigator_name'] ?? '—')); ?></dd></div>
                                <div><dt>Ouverte le</dt><dd><?php echo htmlspecialchars((string) ($anomalie['investigated_at'] ?? '—')); ?></dd></div>
                                <div><dt>Close le</dt><dd><?php echo htmlspecialchars((string) ($anomalie['resolved_at'] ?? '—')); ?></dd></div>
                            </dl>

                            <?php if ($transitions === []): ?>
                                <p class="empty-state" style="margin-top: var(--sp-12);">Anomalie close : aucune transition supplémentaire possible.</p>
                            <?php elseif (!$peutInvestiguer): ?>
                                <p class="empty-state" style="margin-top: var(--sp-12);">Permission <code>ai.anomaly_investigate</code> requise pour changer le statut.</p>
                            <?php else: ?>
                                <form id="anomaly-status-form" style="margin-top: var(--sp-12); display: grid; gap: var(--sp-10);">
                                    <div class="field">
                                        <label class="field__label" for="anomaly-status">Nouveau statut</label>
                                        <select class="input" id="anomaly-status" name="status" required>
                                            <?php foreach ($transitions as $code): ?>
                                                <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($libelleTransition[$code] ?? $code); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <label class="field__label" for="anomaly-comment">Commentaire d'investigation (obligatoire)</label>
                                        <textarea class="input" id="anomaly-comment" name="comment" rows="4" minlength="5" maxlength="2000" required placeholder="Constat, vérifications effectuées, décision et suite donnée…"></textarea>
                                    </div>
                                    <div>
                                        <button class="btn btn--primary" type="submit" id="anomaly-submit">Enregistrer le changement</button>
                                    </div>
                                </form>
                            <?php endif; ?>

                            <h4 style="margin: var(--sp-16) 0 var(--sp-8); font-size: var(--fs-13);">Journal d'investigation</h4>
                            <?php if (empty($anomalie['investigation_notes'])): ?>
                                <div class="empty-state"><?php $illu = 'ia-pilotage'; $illuClass = 'empty__art empty__art--sm'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune note d'investigation enregistrée.</p></div>
                            <?php else: ?>
                                <pre class="notes" id="anomaly-notes"><?php echo htmlspecialchars((string) $anomalie['investigation_notes']); ?></pre>
                            <?php endif; ?>
                        </section>
                    </div>

                    <section class="section" aria-label="Historique des changements" style="margin-top: var(--sp-16);">
                        <div class="section__header"><h2 class="section__title">Historique</h2></div>
                        <?php if ($historique === []): ?>
                            <p class="empty-state">Aucun changement enregistré : l'anomalie est encore dans son état de détection.</p>
                        <?php else: ?>
                            <div class="table-wrap">
                                <table class="table">
                                    <thead><tr><th scope="col">Date</th><th scope="col">Utilisateur</th><th scope="col">Statut</th><th scope="col">Commentaire</th><th scope="col">Référence d'audit</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($historique as $h): ?>
                                            <?php
                                            $contexte   = json_decode((string) ($h['context'] ?? ''), true);
                                            $contexte   = is_array($contexte) ? $contexte : [];
                                            $etatAvant  = json_decode((string) ($h['before_state'] ?? ''), true);
                                            $etatApres  = json_decode((string) ($h['after_state'] ?? ''), true);
                                            $avant      = $contexte['statut_avant'] ?? (is_array($etatAvant) ? ($etatAvant['status'] ?? '—') : '—');
                                            $apres      = $contexte['statut_apres'] ?? (is_array($etatApres) ? ($etatApres['status'] ?? '—') : '—');
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars((string) ($h['created_at'] ?? '—')); ?></td>
                                                <td><?php echo htmlspecialchars((string) ($h['username'] ?? '—')); ?></td>
                                                <td><?php echo htmlspecialchars((string) $avant); ?> → <b><?php echo htmlspecialchars((string) $apres); ?></b></td>
                                                <td class="history-comment"><?php echo htmlspecialchars((string) ($contexte['commentaire'] ?? '—')); ?></td>
                                                <td class="mono"><?php echo htmlspecialchars((string) ($h['reference'] ?? '—')); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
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

    const formulaire = document.getElementById('anomaly-status-form');
    const retour     = document.getElementById('anomaly-feedback');

    const message = (texte, ok) => {
        if (!retour) return;
        retour.hidden = false;
        retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
        retour.textContent = texte;
    };

    formulaire?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const statut  = document.getElementById('anomaly-status').value;
        const comment = document.getElementById('anomaly-comment').value.trim();
        const bouton  = document.getElementById('anomaly-submit');

        if (comment.length < 5) {
            message("Le commentaire d'investigation est obligatoire (5 caractères minimum).", false);
            return;
        }

        bouton.disabled = true;
        message('Enregistrement…', true);
        try {
            const res = await fetch('/api/ai/anomalies/<?php echo (int) ($anomalie['id'] ?? 0); ?>/status', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ status: statut, comment: comment }),
            });
            const data = await res.json().catch(() => null);
            if (res.ok && data?.success) {
                message(data.message || 'Statut mis à jour.', true);
                window.setTimeout(() => window.location.reload(), 600);
                return;
            }
            message(data?.error?.message || 'Le changement de statut a échoué (HTTP ' + res.status + ').', false);
        } catch {
            message('Le changement de statut a échoué : réseau indisponible.', false);
        } finally {
            bouton.disabled = false;
        }
    });
</script>
</body>
</html>

