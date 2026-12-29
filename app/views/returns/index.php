<?php
/**
 * Retours clients — circuit de traitement des RMA.
 *
 * Données servies par la route /returns (FlowController::returns).
 *   $retours  lignes r.* + customer_name, warehouse_name, lignes
 *   $stats    répartition par statut (COUNT + SUM(total_value))
 *   $meta     pagination
 *
 * La réception et le traitement ligne à ligne sont des actions d'API
 * (POST /api/sales/returns/{id}/receive et /process) déclenchées par
 * public/assets/js/ui/returns.js ; les boutons n'existent que si le rôle
 * porte la permission, et l'API la revérifie.
 */

use App\Core\Rbac;

$retours = $retours ?? [];
$meta    = $meta ?? [];
$stats   = $stats ?? [];

$statuts = [
    'DRAFT'      => ['info', 'Brouillon'],
    'REQUESTED'  => ['warn', 'Demandé'],
    'APPROVED'   => ['info', 'Approuvé'],
    'IN_TRANSIT' => ['warn', 'En transit'],
    'RECEIVED'   => ['info', 'Réceptionné'],
    'INSPECTED'  => ['info', 'Contrôlé'],
    'PROCESSED'  => ['ok', 'Traité'],
    'REJECTED'   => ['danger', 'Refusé'],
    'CLOSED'     => ['ok', 'Clos'],
];

$motifs = [
    'DEFECTIVE'         => 'Défectueux',
    'WRONG_ITEM'        => 'Article erroné',
    'NOT_AS_DESCRIBED'  => 'Non conforme',
    'DAMAGED_IN_TRANSIT'=> 'Endommagé en transit',
    'LATE_DELIVERY'     => 'Livraison tardive',
    'CUSTOMER_ERROR'    => 'Erreur client',
    'OVERSTOCK'         => 'Surstock',
    'WARRANTY'          => 'Sous garantie',
    'QUALITY_ISSUE'     => 'Problème de qualité',
    'OTHER'             => 'Autre',
];

// Agrégats affichés en indicateurs.
$parStatut = [];
$valeurTotale = 0.0;
foreach ($stats as $s) {
    $parStatut[(string) ($s['status'] ?? '')] = (int) ($s['nombre'] ?? 0);
    $valeurTotale += (float) ($s['valeur'] ?? 0);
}
$statutEnAttente = array_sum(array_intersect_key($parStatut, array_flip(['DRAFT', 'REQUESTED', 'APPROVED', 'IN_TRANSIT'])));
$statutRecus     = array_sum(array_intersect_key($parStatut, array_flip(['RECEIVED', 'INSPECTED'])));
$statutTraites   = array_sum(array_intersect_key($parStatut, array_flip(['PROCESSED', 'CLOSED'])));

$filtreStatus = (string) ($_GET['status'] ?? '');
$filtreMotif  = (string) ($_GET['return_reason'] ?? '');
$filtreSearch = (string) ($_GET['search'] ?? '');

// La pagination conserve les filtres en cours.
$query = $_GET;
$lienPagination = static function (int $page) use ($query): string {
    $query['page'] = $page;
    return '/returns?' . http_build_query($query);
};

$peutRecevoir = Rbac::can('returns.inspect');
$peutTraiter  = Rbac::can('returns.process');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
    <title>Retours clients — StockMind AI</title>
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
                    <div>
                        <h1>Retours clients</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($retours)); ?> retour(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/returns?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/returns?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <div class="chips">
                    <div class="chip"><span class="chip__label">En attente</span><span class="chip__value"><?php echo (int) $statutEnAttente; ?></span></div>
                    <div class="chip"><span class="chip__label">Réceptionnés</span><span class="chip__value"><?php echo (int) $statutRecus; ?></span></div>
                    <div class="chip"><span class="chip__label">Traités</span><span class="chip__value"><?php echo (int) $statutTraites; ?></span></div>
                    <div class="chip"><span class="chip__label">Refusés</span><span class="chip__value"><?php echo (int) ($parStatut['REJECTED'] ?? 0); ?></span></div>
                    <div class="chip"><span class="chip__label">Valeur déclarée</span><span class="chip__value"><?php echo money($valeurTotale); ?></span></div>
                </div>

                <div class="toolbar" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16);">
                <form method="get" action="/returns" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; flex: 1 1 auto;">
                    <input class="input" type="search" name="search" placeholder="Référence ou client…" value="<?php echo htmlspecialchars($filtreSearch); ?>" aria-label="Rechercher un retour">
                    <select class="input" name="status" aria-label="Statut">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($statuts as $code => [, $libelle]): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $filtreStatus === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="input" name="return_reason" aria-label="Motif">
                        <option value="">Tous les motifs</option>
                        <?php foreach ($motifs as $code => $libelle): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $filtreMotif === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--primary" type="submit">Filtrer</button>
                    <a class="btn btn--secondary" href="/returns">Réinitialiser</a>
                </form>
                </div>

                <?php if (empty($retours)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'mouvements-cycle'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun retour client pour ces critères.</p></div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Référence</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Entrepôt</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Motif</th>
                                    <th scope="col">Lignes</th>
                                    <th scope="col">Valeur</th>
                                    <th scope="col">Demandé le</th>
                                    <th scope="col"><span class="visually-hidden">Action</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($retours as $r): ?>
                                    <?php
                                    [$sev, $libelleStatut] = $statuts[$r['status'] ?? ''] ?? ['info', (string) ($r['status'] ?? '—')];
                                    $ident = (int) ($r['id'] ?? 0);
                                    ?>
                                    <tr>
                                        <td class="mono"><?php echo htmlspecialchars((string) ($r['reference'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($r['customer_name'] ?? '—')); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($r['warehouse_name'] ?? '—')); ?></td>
                                        <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelleStatut); ?></span></td>
                                        <td><?php echo htmlspecialchars($motifs[$r['return_reason'] ?? ''] ?? (string) ($r['return_reason'] ?? '—')); ?></td>
                                        <td class="num"><?php echo (int) ($r['lignes'] ?? 0); ?></td>
                                        <td class="num"><?php echo money((float) ($r['total_value'] ?? 0)); ?></td>
                                        <td><?php echo htmlspecialchars(dt($r['requested_at'] ?? null, false)); ?></td>
                                        <td>
                                            <button class="btn btn--sm btn--secondary" type="button" data-return-open="<?php echo $ident; ?>">Détail</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                            <div class="pagination__nav">
                                <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lienPagination(max(1, (int) ($meta['page'] ?? 1) - 1))); ?>">Précédent</a>
                                <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lienPagination((int) ($meta['page'] ?? 1) + 1)); ?>">Suivant</a>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<!-- Modale de détail : le contenu est chargé par public/assets/js/ui/returns.js -->
<div class="modal-scrim" id="modal-retour" hidden
     data-can-receive="<?php echo $peutRecevoir ? '1' : '0'; ?>"
     data-can-process="<?php echo $peutTraiter ? '1' : '0'; ?>">
    <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="modal-retour-titre">
        <div class="modal__header">
            <div class="modal__heading">
                <h2 class="modal__title" id="modal-retour-titre" tabindex="-1">Détail du retour</h2>
                <p class="modal__subtitle" data-retour-sous-titre>Chargement…</p>
            </div>
            <button class="btn btn--ghost btn--sm" type="button" data-overlay-close aria-label="Fermer">✕</button>
        </div>
        <div class="modal__body" data-retour-corps>
            <div class="loading-block"><span class="spinner"></span>Chargement du retour…</div>
        </div>
        <div class="modal__footer modal__footer--between" data-retour-actions hidden></div>
    </div>
</div>

<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
</script>
<script type="module" src="/assets/js/ui/returns.js"></script>
</body>
</html>
