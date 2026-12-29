<?php
/**
 * Matrice des rôles et permissions.
 *
 * Variables fournies par la route /roles (AdminController::matrix) :
 *   $roles       liste des rôles (id, code, name, level, is_system)
 *   $arbre       permissions groupées par module
 *   $role_perms  map role_id => [code => true]
 *
 * Les cases sont enregistrées par rôle via
 * PUT /api/admin/roles/{id}/permissions (public/assets/js/ui/admin-matrix.js).
 * Le serveur revérifie `users.manage_roles` : désactiver une case n'est qu'un
 * confort d'affichage, jamais un contrôle d'accès.
 */

$roles      = $roles ?? [];
$arbre      = $arbre ?? [];
$role_perms = $role_perms ?? [];

$peutModifier = \App\Core\Rbac::can('users.manage_roles');
$scope        = 'Rôles & permissions';
$totalPerms   = 0;
foreach ($arbre as $permissions) {
    $totalPerms += count($permissions);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
    <title>Rôles &amp; permissions — StockMind AI</title>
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
        .matrix-toolbar { display: flex; flex-wrap: wrap; gap: var(--sp-12); align-items: center; justify-content: space-between; margin-bottom: var(--sp-12); }
        .matrix-toolbar input, .matrix-toolbar select { padding: var(--sp-6) var(--sp-10); border: 1px solid var(--border-2); border-radius: var(--r-md); background: var(--surface-2); color: var(--text-1); font-size: var(--fs-13); }
        .matrix-wrap { overflow: auto; max-height: 70vh; border: 1px solid var(--border-1); border-radius: var(--r-lg); background: var(--surface-1); }
        .matrix { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .matrix thead th { position: sticky; top: 0; z-index: 2; background: var(--surface-2); border-bottom: 1px solid var(--border-1); padding: var(--sp-10) var(--sp-12); text-align: left; white-space: nowrap; }
        .matrix thead th:first-child { left: 0; z-index: 3; min-width: 280px; }
        .matrix thead th small { display: block; font-weight: var(--fw-regular); color: var(--text-3); font-size: var(--fs-11); }
        .matrix tbody th { position: sticky; left: 0; background: var(--surface-1); text-align: left; font-weight: var(--fw-regular); padding: var(--sp-8) var(--sp-12); border-bottom: 1px solid var(--border-subtle); min-width: 280px; }
        .matrix tbody td { padding: var(--sp-8) var(--sp-12); border-bottom: 1px solid var(--border-subtle); text-align: center; }
        .matrix tbody tr:hover th, .matrix tbody tr:hover td { background: var(--surface-2); }
        .matrix-module th { background: var(--surface-3) !important; font-weight: var(--fw-semibold) !important; font-size: var(--fs-12); text-transform: uppercase; letter-spacing: var(--ls-wide); color: var(--text-2); }
        .matrix-module__count { font-weight: var(--fw-regular); text-transform: none; letter-spacing: normal; color: var(--text-3); margin-left: var(--sp-6); }
        .matrix-perm__code { font-family: var(--font-mono); font-size: var(--fs-12); color: var(--text-1); }
        .matrix-perm__desc { display: block; color: var(--text-3); font-size: var(--fs-11); }
        .matrix input[type="checkbox"] { width: 16px; height: 16px; cursor: pointer; accent-color: var(--accent-1); }
        .matrix input[type="checkbox"]:disabled { cursor: not-allowed; opacity: .55; }
        .matrix tfoot td { position: sticky; bottom: 0; background: var(--surface-2); border-top: 1px solid var(--border-1); padding: var(--sp-10) var(--sp-12); text-align: center; }
        .matrix tfoot td:first-child { left: 0; text-align: left; color: var(--text-3); font-size: var(--fs-12); }
        .matrix-count { display: block; font-size: var(--fs-11); color: var(--text-3); margin-bottom: var(--sp-4); }
        .matrix-legend { display: flex; flex-wrap: wrap; gap: var(--sp-12); margin-top: var(--sp-12); color: var(--text-3); font-size: var(--fs-12); }
        .matrix-row--hidden { display: none; }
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
                        <h1>Rôles &amp; permissions</h1>
                        <p class="text-2 text-3"><?php echo count($roles); ?> rôle(s) · <?php echo $totalPerms; ?> permission(s)</p>
                    </div>
                </div>

                <?php if (!$peutModifier): ?>
                    <div class="empty-state">Consultation seule : la modification des permissions exige la permission <span class="mono">users.manage_roles</span>.</div>
                <?php endif; ?>

                <div class="matrix-toolbar">
                    <label class="text-13">
                        Filtrer
                        <input type="search" id="matrix-filter" placeholder="module, code ou description…" aria-label="Filtrer les permissions">
                    </label>
                    <span class="text-12 text-3">Le rôle ADMIN conserve toujours l'ensemble des permissions.</span>
                </div>

                <div class="matrix-wrap">
                    <table class="matrix" id="permission-matrix">
                        <thead>
                            <tr>
                                <th scope="col">Module / permission</th>
                                <?php foreach ($roles as $role): ?>
                                    <th scope="col">
                                        <?php echo htmlspecialchars($role['name']); ?>
                                        <small><?php echo htmlspecialchars($role['code']); ?></small>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($arbre as $module => $permissions): ?>
                                <tr class="matrix-module" data-module="<?php echo htmlspecialchars($module); ?>">
                                    <th colspan="<?php echo count($roles) + 1; ?>">
                                        <?php echo htmlspecialchars($module); ?>
                                        <span class="matrix-module__count"><?php echo count($permissions); ?> permission(s)</span>
                                    </th>
                                </tr>
                                <?php foreach ($permissions as $permission): ?>
                                    <tr data-perm-row data-code="<?php echo htmlspecialchars($permission['code']); ?>">
                                        <th scope="row">
                                            <span class="matrix-perm__code"><?php echo htmlspecialchars($permission['code']); ?></span>
                                            <span class="matrix-perm__desc"><?php echo htmlspecialchars((string) ($permission['description'] ?? '')); ?></span>
                                        </th>
                                        <?php foreach ($roles as $role): ?>
                                            <?php
                                            $roleId   = (int) $role['id'];
                                            $checked  = isset($role_perms[$roleId][$permission['code']]);
                                            $systeme  = (string) $role['code'] === 'ADMIN';
                                            ?>
                                            <td>
                                                <input type="checkbox"
                                                       data-role="<?php echo $roleId; ?>"
                                                       value="<?php echo htmlspecialchars($permission['code']); ?>"
                                                       aria-label="<?php echo htmlspecialchars($permission['code'] . ' — ' . $role['name']); ?>"
                                                       <?php echo ($checked || $systeme) ? 'checked' : ''; ?>
                                                       <?php echo ($systeme || !$peutModifier) ? 'disabled' : ''; ?>>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Permissions accordées</td>
                                <?php foreach ($roles as $role): ?>
                                    <?php $roleId = (int) $role['id']; ?>
                                    <td>
                                        <span class="matrix-count" data-role-count="<?php echo $roleId; ?>">—</span>
                                        <?php if ($peutModifier && (string) $role['code'] !== 'ADMIN'): ?>
                                            <button class="btn btn--sm btn--primary" type="button" data-save-role="<?php echo $roleId; ?>">Enregistrer</button>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="matrix-legend">
                    <span>Case cochée = permission accordée au rôle.</span>
                    <span>Les modifications sont journalisées dans l'audit.</span>
                </div>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/ui/admin-matrix.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
</script>
</body>
</html>

