<?php
/**
 * Référentiels secondaires — écran générique de consultation et de saisie.
 *
 * Une seule vue sert les dix référentiels secondaires (lots, numéros de série,
 * sites, zones, racks, emplacements, variantes, conversions d'unités, contacts,
 * contrats fournisseurs) : leurs listes ne diffèrent que par les colonnes et le
 * libellé, décrits par la route. La requête, la recherche et la pagination sont
 * celles de l'API catalogue (CatalogController::listResource), donc identiques
 * à ce que renvoie /api/catalog/{ressource}.
 *
 * La page écrit par la même API : le formulaire de la modale est construit à
 * partir de $champs et les boutons n'apparaissent que si le rôle porte les
 * permissions correspondantes ($droits). L'API revérifie tout : masquer un
 * bouton est un confort d'interface, jamais un contrôle d'accès.
 *
 * Variables attendues :
 *   $titre, $description, $icone, $permission, $chemin, $ressource
 *   $recherchePlaceholder
 *   $colonnes ?? [{cle, libelle, format?, vrai?, faux?, libelles?, classe?}]
 *              format : text | code | date | datetime | money | qty | int | num | bool | pill | enum
 *   $champs ?? [{cle, libelle, type, requis, aide?, pas?, options[], depends_on?}]
 *              type : text | email | tel | number | date | textarea | json | select | checkbox
 *   $droits ?? ['creer' => bool, 'modifier' => bool, 'supprimer' => bool]
 *   $lignes, $meta, $recherche
 *   $state ('loading' | 'unauthorized' | 'forbidden' | 'error' | 'data'), $error
 */

$titre        = $titre ?? 'Référentiel';
$description  = $description ?? '';
$icone        = $icone ?? '📋';
$permission   = $permission ?? '';
$chemin       = $chemin ?? '/';
$ressource    = $ressource ?? '';
$recherchePlaceholder = $recherchePlaceholder ?? 'Rechercher…';
$colonnes     = $colonnes ?? [];
$lignes       = $lignes ?? [];
$meta         = $meta ?? [];
$recherche    = $recherche ?? '';
$state        = $state ?? 'data';
$error        = $error ?? null;
$champs       = $champs ?? [];
$droits       = $droits ?? ['creer' => false, 'modifier' => false, 'supprimer' => false];
$actions      = $actions ?? [];

// Un référentiel n'est un formulaire que si des champs sont décrits : une
// ressource sans champ éditable reste en consultation pure.
$modifiable = $champs !== [];
$droits['creer']     = $modifiable && $droits['creer'];
$droits['modifier']  = $modifiable && $droits['modifier'];
$droits['supprimer'] = $modifiable && $droits['supprimer'];
$aDesActions = $droits['modifier'] || $droits['supprimer'];

/** Sévérité d'affichage d'un statut ou d'un niveau : mêmes couleurs que les
 *  autres écrans (status-pill--ok / warn / danger / info). */
$severite = static function (?string $valeur): string {
    return match (strtoupper((string) $valeur)) {
        'COMPLETED', 'RECEIVED', 'DELIVERED', 'VALIDATED', 'APPROVED', 'RESOLVED', 'CLOSED',
        'ACCEPTED', 'EXECUTED', 'ACTIVE', 'AVAILABLE', 'OK', 'LOW', 'CONSUMED' => 'ok',
        'CANCELLED', 'REJECTED', 'BLOCKED', 'FAILED', 'EXPIRED', 'SCRAP', 'DAMAGED',
        'CRITICAL', 'HIGH', 'QUARANTINE' => 'danger',
        'PENDING', 'DRAFT', 'SUBMITTED', 'PENDING_APPROVAL', 'ON_HOLD', 'IN_PROGRESS',
        'PICKING', 'PACKING', 'REVIEW', 'PARTIAL', 'PARTIALLY_RECEIVED', 'MEDIUM', 'WARNING' => 'warn',
        default => 'info',
    };
};

/** Rend un contrôle de saisie décrit par `$champs`.
 *
 *  Le contrôle ne porte que des attributs de présentation : la valeur initiale
 *  et l'identifiant de l'enregistrement sont posés par le client à l'ouverture
 *  de la modale, à partir des lignes déjà chargées par la page. */
$controle = static function (array $champ): string {
    $cle     = (string) ($champ['cle'] ?? '');
    $type    = (string) ($champ['type'] ?? 'text');
    $ident   = 'ref-' . $cle;
    $requis  = (bool) ($champ['requis'] ?? false);
    $aide    = trim((string) ($champ['aide'] ?? ''));
    $options = is_array($champ['options'] ?? null) ? $champ['options'] : [];
    $depend  = trim((string) ($champ['depends_on'] ?? ''));
    $libelle = htmlspecialchars((string) ($champ['libelle'] ?? $cle));
    $marque  = $requis ? ' <span class="field__required">Obligatoire</span>' : '';

    $ouvrant = '<div class="field" data-champ="' . htmlspecialchars($cle) . '">';
    $erreur  = '<p class="field__error" data-erreur hidden></p>';

    if ($type === 'checkbox') {
        return $ouvrant
            . '<label class="checkbox" for="' . htmlspecialchars($ident) . '">'
            . '<input type="checkbox" id="' . htmlspecialchars($ident) . '" name="' . htmlspecialchars($cle) . '" value="1">'
            . '<span class="checkbox__text">' . $libelle
            . ($aide === '' ? '' : '<span class="checkbox__meta">' . htmlspecialchars($aide) . '</span>')
            . '</span></label>'
            . $erreur . '</div>';
    }

    $html = $ouvrant
        . '<label class="field__label" for="' . htmlspecialchars($ident) . '"><span>' . $libelle . $marque . '</span></label>';

    if ($type === 'select') {
        $html .= '<select class="input" id="' . htmlspecialchars($ident) . '" name="' . htmlspecialchars($cle) . '"'
            . ($depend === '' ? '' : ' data-depend-de="' . htmlspecialchars($depend) . '"') . '>';
        if (!$requis) {
            $html .= '<option value="">—</option>';
        }
        foreach ($options as $option) {
            $groupe = $option['groupe'] ?? null;
            $html .= '<option value="' . htmlspecialchars((string) ($option['valeur'] ?? '')) . '"'
                . ($groupe  ? '' : ' data-groupe="' . htmlspecialchars((string) $groupe) . '"') . '>'
                . htmlspecialchars((string) ($option['libelle'] ?? '')) . '</option>';
        }
        $html .= '</select>';
    } elseif ($type === 'textarea' || $type === 'json') {
        $html .= '<textarea class="textarea" id="' . htmlspecialchars($ident) . '" name="' . htmlspecialchars($cle) . '" rows="3"'
            . ($type === 'json' ? ' data-format="json"' : '') . '></textarea>';
    } else {
        $attribut = $type === 'number'
            ? ' type="number" step="' . htmlspecialchars((string) ($champ['pas'] ?? '0.01')) . '"'
            : ' type="' . htmlspecialchars($type) . '"';
        $html .= '<input class="input"' . $attribut . ' id="' . htmlspecialchars($ident) . '" name="' . htmlspecialchars($cle) . '">';
    }

    if ($aide !== '') {
        $html .= '<p class="field__hint">' . htmlspecialchars($aide) . '</p>';
    }

    return $html . $erreur . '</div>';
};

/** Rend une cellule selon le format décrit par la colonne. */
$cellule = static function (array $colonne, array $ligne) use ($severite): string {
    $cle     = (string) ($colonne['cle'] ?? '');
    $format  = (string) ($colonne['format'] ?? 'text');
    $valeur  = $ligne[$cle] ?? null;

    if ($valeur === null || $valeur === '') {
        return '<span class="text-3">—</span>';
    }

    switch ($format) {
        case 'code':
            return '<span class="mono">' . htmlspecialchars((string) $valeur) . '</span>';
        case 'date':
            return htmlspecialchars(dt((string) $valeur, false));
        case 'datetime':
            return htmlspecialchars(dt((string) $valeur));
        case 'money':
            return htmlspecialchars(money((float) $valeur, isset($ligne['currency']) && $ligne['currency'] !== null ? (string) $ligne['currency'] : null));
        case 'qty':
            return htmlspecialchars(qty((float) $valeur));
        case 'int':
            return htmlspecialchars(number_format((float) $valeur, 0, ',', ' '));
        case 'num':
            return htmlspecialchars(number_format((float) $valeur, 2, ',', ' '));
        case 'enum':
            // Énumération métier : le vocabulaire du domaine prime sur la
            // traduction générique (un type de zone n'est pas un statut).
            $libelles = is_array($colonne['libelles'] ?? null) ? $colonne['libelles'] : [];
            return htmlspecialchars((string) ($libelles[(string) $valeur] ?? humanize((string) $valeur)));
        case 'bool':
            $vrai = (bool) (int) $valeur;
            // Un booléen peut ne pas être un état d'activité (principal, bloqué,
            // contrôlé) : dès qu'un libellé est fourni, il remplace « Actif ».
            if (isset($colonne['vrai'])) {
                if ($vrai) {
                    return '<span class="status-pill status-pill--ok"><span class="dot"></span>' . htmlspecialchars((string) $colonne['vrai']) . '</span>';
                }
                $faux = $colonne['faux'] ?? null;

                return $faux === null || $faux === ''
                    ? '<span class="text-3">—</span>'
                    : '<span class="status-pill status-pill--info"><span class="dot"></span>' . htmlspecialchars((string) $faux) . '</span>';
            }
            return $vrai
                ? '<span class="status-pill status-pill--ok"><span class="dot"></span>Actif</span>'
                : '<span class="status-pill status-pill--info"><span class="dot"></span>Inactif</span>';
        case 'pill':
            // Pastille colorée. Le vocabulaire du domaine prime sur la traduction
            // générique : un type de zone n'est pas un statut de commande.
            $libellesPill = is_array($colonne['libelles'] ?? null) ? $colonne['libelles'] : [];
            $libellePill  = (string) ($libellesPill[(string) $valeur] ?? humanize((string) $valeur));

            return '<span class="status-pill status-pill--' . htmlspecialchars($severite((string) $valeur)) . '"><span class="dot"></span>'
                . htmlspecialchars($libellePill) . '</span>';
        default:
            return htmlspecialchars((string) $valeur);
    }
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = $titre; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1><?php echo htmlspecialchars($titre); ?></h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($lignes)); ?> enregistrement(s)</span>
                </div>

                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement…</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="alert alert--danger">Session expirée — redirection vers la connexion.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="alert alert--danger">Permission requise : <?php echo htmlspecialchars($permission); ?>.</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="alert alert--danger"><?php echo htmlspecialchars((string) ($error['message'] ?? 'Erreur serveur.')); ?></div>
                <?php else: ?>
                    <?php if ($description !== ''): ?>
                        <div class="alert alert--neutral" style="margin-bottom: var(--sp-12);">
                            <div class="alert__content"><p class="alert__text"><?php echo htmlspecialchars($description); ?></p></div>
                        </div>
                    <?php endif; ?>

                    <div class="toolbar" style="display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16);">
                        <form method="get" action="<?php echo htmlspecialchars($chemin); ?>" style="flex: 1 1 280px; display: flex; gap: var(--sp-6);">
                            <input class="input" type="search" name="search" placeholder="<?php echo htmlspecialchars($recherchePlaceholder); ?>" value="<?php echo htmlspecialchars($recherche); ?>" aria-label="Rechercher">
                            <button class="btn btn--secondary" type="submit">Rechercher</button>
                            <?php if ($recherche !== ''): ?>
                                <a class="btn btn--ghost" href="<?php echo htmlspecialchars($chemin); ?>">Réinitialiser</a>
                            <?php endif; ?>
                        </form>
                        <?php if ($ressource !== ''): ?>
                            <a class="btn btn--ghost" href="/api/catalog/<?php echo htmlspecialchars($ressource); ?>" title="Voir la réponse JSON de l'API">API</a>
                        <?php endif; ?>
                        <?php foreach ($actions as $lien): ?>
                            <a class="btn btn--secondary btn--sm" href="<?php echo htmlspecialchars((string) ($lien['href'] ?? '#')); ?>"<?php echo !empty($lien['download']) ? ' download' : ''; ?>><?php echo htmlspecialchars((string) ($lien['libelle'] ?? '')); ?></a>
                        <?php endforeach; ?>
                        <?php if ($droits['creer']): ?>
                            <button class="btn btn--primary" type="button" id="ref-create">Ajouter</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($modifiable && !$droits['creer'] && !$aDesActions): ?>
                        <div class="alert alert--neutral" style="margin-bottom: var(--sp-12);">
                            <div class="alert__content"><p class="alert__text">Consultation seule : votre rôle ne dispose pas des droits d'écriture sur ce référentiel.</p></div>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($lignes)): ?>
                        <div class="table-wrap">
                            <div class="empty-state">
                                <?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                <p><?php echo $recherche !== '' ? 'Aucun enregistrement ne correspond à « ' . htmlspecialchars($recherche) . ' ».' : 'Aucun enregistrement dans ce référentiel.'; ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <?php foreach ($colonnes as $colonne): ?>
                                            <th scope="col"><?php echo htmlspecialchars((string) ($colonne['libelle'] ?? $colonne['cle'] ?? '')); ?></th>
                                        <?php endforeach; ?>
                                        <?php if ($aDesActions): ?><th scope="col" class="col-actions">Actions</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($lignes as $ligne): ?>
                                        <?php
                                        // Libellé de l'enregistrement : première colonne affichée,
                                        // utilisée par la confirmation de suppression.
                                        $etiquette = (string) ($ligne[(string) ($colonnes[0]['cle'] ?? 'id')] ?? ('#' . ($ligne['id'] ?? '')));
                                        ?>
                                        <tr>
                                            <?php foreach ($colonnes as $colonne): ?>
                                                <td class="<?php echo htmlspecialchars((string) ($colonne['classe'] ?? '')); ?>"><?php echo $cellule($colonne, $ligne); ?></td>
                                            <?php endforeach; ?>
                                            <?php if ($aDesActions): ?>
                                                <td class="col-actions">
                                                    <div class="row-actions">
                                                        <?php if ($droits['modifier']): ?>
                                                            <button class="btn btn--sm btn--secondary" type="button" data-ref-edit="<?php echo (int) ($ligne['id'] ?? 0); ?>">Modifier</button>
                                                        <?php endif; ?>
                                                        <?php if ($droits['supprimer']): ?>
                                                            <button class="btn btn--sm btn--danger" type="button" data-ref-delete="<?php echo (int) ($ligne['id'] ?? 0); ?>" data-ref-libelle="<?php echo htmlspecialchars($etiquette); ?>">Supprimer</button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                            <?php
                            $lien = static function (int $page) use ($chemin, $recherche): string {
                                $requete = ['page' => $page];
                                if ($recherche !== '') {
                                    $requete['search'] = $recherche;
                                }
                                return $chemin . '?' . http_build_query($requete);
                            };
                            ?>
                            <div class="pagination">
                                <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?> · <?php echo (int) ($meta['total'] ?? 0); ?> enregistrement(s)</span>
                                <div class="pagination__nav">
                                    <?php if ((int) ($meta['page'] ?? 1) > 1): ?>
                                        <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lien((int) $meta['page'] - 1)); ?>">Précédent</a>
                                    <?php endif; ?>
                                    <?php if ((int) ($meta['page'] ?? 1) < (int) ($meta['total_pages'] ?? 1)): ?>
                                        <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lien((int) $meta['page'] + 1)); ?>">Suivant</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <?php if ($droits['creer'] || $droits['modifier']): ?>
        <div class="modal-scrim" id="modal-reference" hidden>
            <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="modal-reference-titre">
                <div class="modal__header">
                    <div class="modal__heading">
                        <h2 class="modal__title" id="modal-reference-titre">Ajouter un enregistrement</h2>
                        <p class="modal__subtitle"><?php echo htmlspecialchars($titre); ?> — les valeurs sont vérifiées par l'API avant enregistrement.</p>
                    </div>
                    <button class="btn btn--ghost btn--sm" type="button" data-overlay-close aria-label="Fermer">✕</button>
                </div>

                <form class="modal__body" id="ref-form" novalidate>
                    <div class="error-summary" id="ref-erreurs" hidden></div>
                    <div class="form-grid">
                        <?php foreach ($champs as $champ): ?>
                            <?php echo $controle($champ); ?>
                        <?php endforeach; ?>
                    </div>
                </form>

                <div class="modal__footer modal__footer--between">
                    <button class="btn btn--ghost" type="button" data-overlay-close>Annuler</button>
                    <button class="btn btn--primary" type="submit" form="ref-form" id="ref-submit">Enregistrer</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($droits['supprimer']): ?>
        <div class="modal-scrim" id="modal-suppression" hidden>
            <div class="modal modal--sm" role="dialog" aria-modal="true" aria-labelledby="modal-suppression-titre">
                <div class="modal__header">
                    <div class="modal__heading">
                        <h2 class="modal__title" id="modal-suppression-titre">Supprimer cet enregistrement ?</h2>
                        <p class="modal__subtitle" id="ref-suppression-libelle"></p>
                    </div>
                </div>
                <div class="modal__body">
                    <p class="text-13">L'opération est définitive. Les enregistrements déjà rattachés empêchent la suppression : l'API renvoie alors un refus qu'aucune confirmation ne peut contourner.</p>
                    <div class="error-summary" id="ref-suppression-erreur" hidden></div>
                </div>
                <div class="modal__footer modal__footer--between">
                    <button class="btn btn--ghost" type="button" data-overlay-close>Annuler</button>
                    <button class="btn btn--danger-solid" type="button" id="ref-supprimer-confirme">Supprimer</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script type="application/json" id="ref-config"><?php echo json_encode([
        'ressource' => $ressource,
        'chemin'    => $chemin,
        'droits'    => $droits,
        // Seuls le contrôle, le caractère obligatoire et le libellé sont utiles
        // au client : les listes de valeurs restent dans le HTML du formulaire.
        'champs'    => array_map(static fn (array $champ): array => [
            'cle'     => (string) $champ['cle'],
            'type'    => (string) $champ['type'],
            'libelle' => (string) $champ['libelle'],
            'requis'  => (bool) $champ['requis'],
        ], $champs),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
    <script type="application/json" id="ref-lignes"><?php echo json_encode($lignes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
    
</script>
<?php if ($modifiable): ?>
<script type="module">
    import { initReferenceCrud } from '/assets/js/ui/reference-crud.js';
    initReferenceCrud();
</script>
<?php endif; ?>
</body>
</html>

