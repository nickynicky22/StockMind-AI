<?php
/**
 * Tâches WMS — écran d'exécution ligne par ligne.
 *
 * Données servies par la route /tasks (InventoryController::tasks +
 * lignes chargées en une seule requête pour la page courante).
 *   $taches       lignes warehouse_tasks + warehouse_code/name, assigned_name,
 *                 progression (completed_lines / total_lines)
 *   $lignes       task_id => lignes warehouse_task_lines + sku, product_name,
 *                 from_location_code, to_location_code
 *   $meta         pagination
 *   $wmsDashboard indicateurs 30 jours (WmsService::dashboard)
 *
 * Les actions (assigner, démarrer, valider une ligne, terminer) sont des
 * requêtes POST déclenchées par public/assets/js/ui/wms-tasks.js ; les boutons
 * n'existent que si le rôle porte la permission, et l'API la revérifie.
 */

use App\Core\Rbac;

$taches   = $taches ?? [];
$lignes   = $lignes ?? [];
$meta     = $meta ?? [];
$dashboard = $wmsDashboard ?? [];

$types = [
    'PUTAWAY' => 'Rangement', 'PICK' => 'Prélèvement', 'PACK' => 'Conditionnement',
    'SHIP' => 'Expédition', 'REPLENISH' => 'Réapprovisionnement', 'CROSSDOCK' => 'Cross-docking',
    'COUNT' => 'Inventaire', 'TRANSFER' => 'Transfert', 'INSPECT' => 'Contrôle',
];

$statuts = [
    'PENDING' => ['info', 'En attente'], 'ASSIGNED' => ['info', 'Assignée'],
    'IN_PROGRESS' => ['warn', 'En cours'], 'PARTIAL' => ['warn', 'Partielle'],
    'COMPLETED' => ['ok', 'Terminée'], 'CANCELLED' => ['danger', 'Annulée'],
    'BLOCKED' => ['danger', 'Bloquée'],
];

$priorites = ['URGENT' => 'Urgente', 'HIGH' => 'Haute', 'NORMAL' => 'Normale', 'LOW' => 'Basse'];

$statutLignes = [
    'PENDING' => ['info', 'En attente'], 'PICKED' => ['ok', 'Prélevée'],
    'PLACED' => ['ok', 'Rangée'], 'SHORT' => ['danger', 'Manquant'],
    'CANCELLED' => ['danger', 'Annulée'],
];

$filtreStatus = (string) ($_GET['status'] ?? '');
$filtreType   = (string) ($_GET['task_type'] ?? '');
$filtreSearch = (string) ($_GET['search'] ?? '');

$query = $_GET;
$lienPagination = static function (int $page) use ($query): string {
    $query['page'] = $page;
    return '/tasks?' . http_build_query($query);
};

$peutAssigner = Rbac::can('wms.assign');
$peutExecuter = Rbac::can('wms.pick');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
    <title>Tâches WMS — StockMind AI</title>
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
        .task-block { border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); margin-bottom: var(--sp-12); overflow: hidden; }
        .task-block__head { display: flex; flex-wrap: wrap; gap: var(--sp-12); align-items: center; padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); border-bottom: 1px solid var(--border-1); }
        .task-block__id { display: flex; flex-direction: column; gap: 2px; margin-right: auto; }
        .task-block__ref { font-weight: var(--fw-semibold); }
        .task-block__meta { font-size: var(--fs-12); color: var(--text-3); }
        .task-block__actions { display: flex; gap: var(--sp-6); flex-wrap: wrap; }
        .task-lines { padding: 0; }
        .task-lines .table { border-radius: 0; border: 0; }
        .progress-bar { width: 90px; height: 6px; border-radius: var(--r-full); background-color: var(--surface-3); overflow: hidden; }
        .progress-bar > span { display: block; height: 100%; border-radius: var(--r-full); background-color: var(--state-info); }
    </style>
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
                        <h1>Tâches WMS</h1>
                        <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($taches)); ?> tâche(s)</span>
                    </div>
                    <div class="btn-group">
                        <a class="btn btn--sm btn--secondary" href="/api/export/tasks?format=csv" title="Exporter en CSV" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                        </a>
                        <a class="btn btn--sm btn--secondary" href="/api/export/tasks?format=excel" title="Exporter en Excel" download>
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                        </a>
                    </div>
                </div>

                <div class="chips">
                    <div class="chip"><span class="chip__label">Tâches en cours</span><span class="chip__value"><?php echo (int) ($dashboard['taches_en_cours'] ?? 0); ?></span></div>
                    <div class="chip"><span class="chip__label">Tâches terminées</span><span class="chip__value"><?php echo (int) ($dashboard['taches_terminees'] ?? 0); ?></span></div>
                    <div class="chip"><span class="chip__label">Mouvements 30 j</span><span class="chip__value"><?php echo (int) ($dashboard['mouvements_fensis'] ?? 0); ?></span></div>
                    <div class="chip"><span class="chip__label">Valeur mouvements</span><span class="chip__value"><?php echo money((float) ($dashboard['mouvement_value'] ?? 0), $dashboard['devise'] ?? null, 0); ?></span></div>
                </div>

                <div class="toolbar" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16);">
                    <form method="get" action="/tasks" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; flex: 1 1 auto;">
                        <input class="input" type="search" name="search" placeholder="Référence ou document source…" value="<?php echo htmlspecialchars($filtreSearch); ?>" aria-label="Rechercher une tâche">
                        <select class="input" name="status" aria-label="Statut">
                            <option value="">Tous les statuts</option>
                            <?php foreach ($statuts as $code => [, $libelle]): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $filtreStatus === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="input" name="task_type" aria-label="Type de tâche">
                            <option value="">Tous les types</option>
                            <?php foreach ($types as $code => $libelle): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $filtreType === $code ? ' selected' : ''; ?>><?php echo htmlspecialchars($libelle); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn--primary" type="submit">Filtrer</button>
                        <a class="btn btn--secondary" href="/tasks">Réinitialiser</a>
                    </form>
                </div>

                <?php if (empty($taches)): ?>
                    <div class="table-wrap"><div class="empty-state"><?php $illu = 'mouvements-cycle'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucune tâche logistique pour ces critères.</p></div></div>
                <?php else: ?>
                    <?php foreach ($taches as $t): ?>
                        <?php
                        $id = (int) ($t['id'] ?? 0);
                        [$sev, $libelleStatut] = $statuts[$t['status'] ?? ''] ?? ['info', (string) ($t['status'] ?? '—')];
                        $enCours = in_array($t['status'] ?? '', ['IN_PROGRESS', 'PARTIAL'], true);
                        $attente = in_array($t['status'] ?? '', ['PENDING', 'ASSIGNED'], true);
                        $lignesTache = $lignes[$id] ?? [];
                        ?>
                        <section class="task-block" aria-label="Tâche <?php echo htmlspecialchars((string) ($t['reference'] ?? $id)); ?>">
                            <div class="task-block__head">
                                <div class="task-block__id">
                                    <span class="task-block__ref mono"><?php echo htmlspecialchars((string) ($t['reference'] ?? '—')); ?></span>
                                    <span class="task-block__meta">
                                        <?php echo htmlspecialchars($types[$t['task_type'] ?? ''] ?? (string) ($t['task_type'] ?? '—')); ?>
                                        · <?php echo htmlspecialchars((string) ($t['warehouse_name'] ?? $t['warehouse_code'] ?? '—')); ?>
                                        <?php if (!empty($t['source_reference'])): ?>
                                            · source <span class="mono"><?php echo htmlspecialchars((string) $t['source_reference']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($t['assigned_name'])): ?>
                                            · assignée à <?php echo htmlspecialchars((string) $t['assigned_name']); ?>
                                        <?php endif; ?>
                                        <?php if (!empty($t['due_at'])): ?>
                                            · échéance <?php echo htmlspecialchars(dt((string) $t['due_at'])); ?>
                                        <?php endif; ?>
                                    </span>
                                </div>

                                <span class="status-pill status-pill--<?php echo htmlspecialchars($sev); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelleStatut); ?></span>
                                <span class="status-pill"><span class="dot"></span><?php echo htmlspecialchars($priorites[$t['priority'] ?? ''] ?? (string) ($t['priority'] ?? '—')); ?></span>

                                <span title="Lignes traitées" style="display: inline-flex; align-items: center; gap: var(--sp-6);">
                                    <span class="progress-bar"><span style="width: <?php echo (int) ($t['progression'] ?? 0); ?>%;"></span></span>
                                    <span class="text-12 tnum"><?php echo (int) ($t['completed_lines'] ?? 0); ?>/<?php echo (int) ($t['total_lines'] ?? 0); ?></span>
                                </span>

                                <div class="task-block__actions">
                                    <?php if ($peutAssigner && $attente && empty($t['assigned_to'])): ?>
                                        <button class="btn btn--sm btn--secondary" type="button" data-wms-action="assign" data-task-id="<?php echo $id; ?>">M'assigner</button>
                                    <?php endif; ?>
                                    <?php if ($peutExecuter && $attente): ?>
                                        <button class="btn btn--sm btn--primary" type="button" data-wms-action="start" data-task-id="<?php echo $id; ?>">Démarrer</button>
                                    <?php endif; ?>
                                    <?php if ($peutExecuter && $enCours): ?>
                                        <button class="btn btn--sm btn--primary" type="button" data-wms-action="complete" data-task-id="<?php echo $id; ?>">Terminer la tâche</button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="task-lines table-wrap">
                                <?php if (empty($lignesTache)): ?>
                                    <p class="empty-state">Aucune ligne enregistrée pour cette tâche.</p>
                                <?php else: ?>
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th scope="col">N°</th>
                                                <th scope="col">Produit</th>
                                                <th scope="col">De</th>
                                                <th scope="col">Vers</th>
                                                <th scope="col">Qté prévue</th>
                                                <th scope="col">Qté faite</th>
                                                <th scope="col">Manquant</th>
                                                <th scope="col">Statut</th>
                                                <th scope="col"><span class="visually-hidden">Action</span></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($lignesTache as $l): ?>
                                                <?php [$sevL, $libelleL] = $statutLignes[$l['status'] ?? ''] ?? ['info', (string) ($l['status'] ?? '—')]; ?>
                                                <tr>
                                                    <td class="num"><?php echo (int) ($l['line_number'] ?? 0); ?></td>
                                                    <td>
                                                        <span class="mono text-12"><?php echo htmlspecialchars((string) ($l['sku'] ?? '—')); ?></span>
                                                        <?php echo htmlspecialchars((string) ($l['product_name'] ?? '—')); ?>
                                                        <?php if (!empty($l['lot_number'])): ?>
                                                            <span class="text-12 text-3">lot <?php echo htmlspecialchars((string) $l['lot_number']); ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="mono"><?php echo htmlspecialchars((string) ($l['from_location_code'] ?? '—')); ?></td>
                                                    <td class="mono"><?php echo htmlspecialchars((string) ($l['to_location_code'] ?? '—')); ?></td>
                                                    <td class="num tnum"><?php echo htmlspecialchars((string) ($l['qty_expected'] ?? 0)); ?></td>
                                                    <td class="num tnum"><?php echo htmlspecialchars((string) ($l['qty_done'] ?? 0)); ?></td>
                                                    <td class="num tnum"><?php echo htmlspecialchars((string) ($l['qty_short'] ?? 0)); ?></td>
                                                    <td><span class="status-pill status-pill--<?php echo htmlspecialchars($sevL); ?>"><span class="dot"></span><?php echo htmlspecialchars($libelleL); ?></span></td>
                                                    <td>
                                                        <?php if ($peutExecuter && $enCours && ($l['status'] ?? '') === 'PENDING'): ?>
                                                            <button class="btn btn--sm btn--primary" type="button" data-wms-action="line" data-line-id="<?php echo (int) ($l['id'] ?? 0); ?>">Valider la ligne</button>
                                                        <?php else: ?>
                                                            <span class="text-3">—</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>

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
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
</script>
<script type="module" src="/assets/js/ui/wms-tasks.js"></script>
</body>
</html>
