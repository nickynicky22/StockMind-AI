<?php
/**
 * Tableau de bord par rôle — vue partagée.
 *
 * Variables attendues :
 *   $titre, $sousTitre   en-tête de page
 *   $kpis                liste de cartes [label, value, hint, tone]
 *   $alertes             liste [severity, title, message, meta, link]
 *   $tables              liste de blocs [titre, lien, colonnes, lignes, vide]
 *   $actions             liste de liens [href, label]
 *   $pdfUrl              lien de téléchargement du rapport PDF (facultatif)
 *   $note                remarque facultative affichée sous les KPI
 *
 * L'ordre de la page suit la priorité métier : alertes d'abord, puis KPI,
 * puis tableaux d'analyse, puis raccourcis.
 */

$titre     = $titre ?? 'Tableau de bord';
$sousTitre = $sousTitre ?? '';
$kpis      = $kpis ?? [];
$alertes   = $alertes ?? [];
$tables    = $tables ?? [];
$actions   = $actions ?? [];
$pdfUrl    = $pdfUrl ?? null;
$note      = $note ?? null;
$scope     = $titre;

/** Classe de pastille pour un statut ou une gravité. */
$pillClass = static function (string $valeur): string {
    return match (strtoupper($valeur)) {
        'CRITICAL', 'RUPTURE_PROBABLE', 'HIGH', 'ELEVE', 'DANGER',
        'OPEN', 'NEW', 'FAILED', 'CANCELLED', 'REJECTED' => 'status-pill--danger',
        'WARNING', 'MEDIUM', 'MOYEN', 'PENDING', 'IN_PROGRESS', 'INVESTIGATING',
        'PARTIALLY_RECEIVED', 'PARTIALLY_RESERVED', 'ASSIGNED', 'PARTIAL' => 'status-pill--warn',
        'LOW', 'FAIBLE', 'OK', 'DONE', 'RESOLVED', 'COMPLETED', 'CLOSED', 'DELIVERED' => 'status-pill--ok',
        default => 'status-pill--info',
    };
};

/** Rend une cellule selon son format déclaré. */
$cellule = static function (mixed $valeur, string $format) use ($pillClass): string {
    if ($valeur === null || $valeur === '') {
        return '<span class="text-3">—</span>';
    }

    return match ($format) {
        'money'   => htmlspecialchars(money((float) $valeur)),
        'int'     => htmlspecialchars(number_format((float) $valeur, 0, ',', ' ')),
        'percent' => htmlspecialchars(percent($valeur)),
        'jours'   => htmlspecialchars(number_format((float) $valeur, 1, ',', ' ') . ' j'),
        'minutes' => htmlspecialchars(number_format((float) $valeur, 0, ',', ' ') . ' min'),
        'score'   => htmlspecialchars(number_format((float) $valeur, 1, ',', ' ')),
        'date'    => htmlspecialchars(substr((string) $valeur, 0, 10)),
        'mono'    => '<span class="mono">' . htmlspecialchars((string) $valeur) . '</span>',
        'pill'    => '<span class="status-pill ' . $pillClass((string) $valeur) . '"><span class="dot"></span>'
                     . htmlspecialchars(str_replace('_', ' ', (string) $valeur)) . '</span>',
        default   => htmlspecialchars((string) $valeur),
    };
};

$tonKpi = static fn (string $tone): string => match ($tone) {
    'danger'  => 'role-kpi__value--danger',
    'warning' => 'role-kpi__value--warning',
    'success' => 'role-kpi__value--success',
    default   => '',
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
    <title><?php echo htmlspecialchars($titre); ?> — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <style>
        .role-alerts { display: flex; flex-direction: column; gap: var(--sp-8); margin-bottom: var(--sp-16); }
        .role-alert { display: flex; align-items: flex-start; gap: var(--sp-10); padding: var(--sp-12) var(--sp-16); border: 1px solid var(--border-1); border-left-width: 3px; border-radius: var(--r-md); background: var(--surface-1); }
        .role-alert--danger { border-left-color: var(--state-danger); }
        .role-alert--warn { border-left-color: var(--state-warning); }
        .role-alert__body { flex: 1; min-width: 0; }
        .role-alert__title { font-size: var(--fs-14); font-weight: var(--fw-semibold); color: var(--text-1); }
        .role-alert__message { font-size: var(--fs-13); color: var(--text-2); }
        .role-alert__meta { font-size: var(--fs-11); color: var(--text-3); margin-top: var(--sp-2); }
        .role-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: var(--sp-12); margin-bottom: var(--sp-20); }
        .role-kpi { display: flex; flex-direction: column; gap: var(--sp-4); padding: var(--sp-14) var(--sp-16); border: 1px solid var(--border-1); border-radius: var(--r-lg); background: var(--surface-1); }
        .role-kpi__label { font-size: var(--fs-11); font-weight: var(--fw-medium); color: var(--text-3); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .role-kpi__value { font-size: var(--fs-24); font-weight: var(--fw-semibold); color: var(--text-1); font-variant-numeric: var(--num-tabular); }
        .role-kpi__value--danger { color: var(--state-danger); }
        .role-kpi__value--warning { color: var(--state-warning); }
        .role-kpi__value--success { color: var(--state-success); }
        .role-kpi__hint { font-size: var(--fs-12); color: var(--text-3); }
        .role-note { padding: var(--sp-10) var(--sp-14); margin-bottom: var(--sp-16); border: 1px dashed var(--border-2); border-radius: var(--r-md); font-size: var(--fs-13); color: var(--text-2); background: var(--surface-2); }
        .role-actions { display: flex; flex-wrap: wrap; gap: var(--sp-8); margin-top: var(--sp-16); }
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
                    <?php $illu = 'tableau-de-bord'; $illuClass = 'page-head__art page-head__art--sm'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <div>
                        <h1><?php echo htmlspecialchars($titre); ?></h1>
                        <?php if ($sousTitre !== ''): ?><p class="text-2 text-3"><?php echo htmlspecialchars($sousTitre); ?></p><?php endif; ?>
                    </div>
                    <div class="page-head__actions">
                        <?php if ($pdfUrl !== null): ?>
                            <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($pdfUrl); ?>" title="Télécharger ce tableau de bord au format PDF">Télécharger le PDF</a>
                        <?php endif; ?>
                        <?php foreach (array_slice($actions, 0, 2) as $action): ?>
                            <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($action['href']); ?>"><?php echo htmlspecialchars($action['label']); ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if ($alertes !== []): ?>
                    <section aria-label="Alertes prioritaires">
                        <div class="section__header"><h2 class="section__title">À traiter en priorité</h2><a class="btn btn--sm btn--ghost" href="/alerts">Toutes les alertes</a></div>
                        <div class="role-alerts">
                            <?php foreach ($alertes as $alerte): ?>
                                <?php $niveau = in_array($alerte['severity'], ['CRITICAL', 'HIGH'], true) ? 'danger' : 'warn'; ?>
                                <div class="role-alert role-alert--<?php echo $niveau; ?>">
                                    <div class="role-alert__body">
                                        <div class="role-alert__title"><?php echo htmlspecialchars($alerte['title']); ?></div>
                                        <div class="role-alert__message"><?php echo htmlspecialchars($alerte['message']); ?></div>
                                        <div class="role-alert__meta"><?php echo htmlspecialchars($alerte['meta']); ?></div>
                                    </div>
                                    <a class="btn btn--sm btn--ghost" href="<?php echo htmlspecialchars($alerte['link']); ?>">Traiter</a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if ($note !== null): ?>
                    <div class="role-note"><?php echo htmlspecialchars($note); ?></div>
                <?php endif; ?>

                <section aria-label="Indicateurs clés">
                    <div class="role-kpis">
                        <?php foreach ($kpis as $kpi): ?>
                            <div class="role-kpi">
                                <div class="role-kpi__label"><?php echo htmlspecialchars($kpi['label']); ?></div>
                                <div class="role-kpi__value <?php echo $tonKpi($kpi['tone'] ?? 'neutral'); ?>"><?php echo htmlspecialchars($kpi['value']); ?></div>
                                <div class="role-kpi__hint"><?php echo htmlspecialchars($kpi['hint'] ?? ''); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php foreach ($tables as $table): ?>
                    <section class="section" aria-label="<?php echo htmlspecialchars($table['titre']); ?>">
                        <div class="section__header">
                            <h2 class="section__title"><?php echo htmlspecialchars($table['titre']); ?></h2>
                            <?php if (isset($table['lien'])): ?>
                                <a class="btn btn--sm btn--ghost" href="<?php echo htmlspecialchars($table['lien']['href']); ?>"><?php echo htmlspecialchars($table['lien']['label']); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if (($table['lignes'] ?? []) === []): ?>
                            <div class="empty-state"><?php $illu = 'tableau-de-bord'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p><?php echo htmlspecialchars($table['vide'] ?? 'Aucune donnée.'); ?></p></div>
                        <?php else: ?>
                            <div class="table-wrap">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <?php foreach ($table['colonnes'] as $colonne): ?>
                                                <th scope="col"><?php echo htmlspecialchars($colonne['label']); ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($table['lignes'] as $ligne): ?>
                                            <tr>
                                                <?php foreach ($table['colonnes'] as $colonne): ?>
                                                    <td><?php echo $cellule($ligne[$colonne['key']] ?? null, $colonne['format'] ?? 'text'); ?></td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>

                <?php if (count($actions) > 2): ?>
                    <div class="role-actions">
                        <?php foreach (array_slice($actions, 2) as $action): ?>
                            <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($action['href']); ?>"><?php echo htmlspecialchars($action['label']); ?></a>
                        <?php endforeach; ?>
                    </div>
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

